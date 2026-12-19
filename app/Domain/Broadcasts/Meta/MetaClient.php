<?php

namespace App\Domain\Broadcasts\Meta;

use App\Domain\Agents\Models\Agent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Management and Cloud API calls made with one agent's
 * WhatsApp Business Account and token: its templates and template messages.
 */
final class MetaClient
{
    private const string TEMPLATE_FIELDS = 'id,name,language,status,category,components,rejected_reason';

    /**
     * Every template of the account (follows Meta's paging).
     *
     * @return list<array<string, mixed>>
     */
    public function templates(Agent $agent): array
    {
        $templates = [];
        $after = null;

        do {
            $page = $this->call($agent, fn (PendingRequest $http) => $http->get($agent->waba_id.'/message_templates', array_filter([
                'fields' => self::TEMPLATE_FIELDS,
                'limit' => 100,
                'after' => $after,
            ])));

            array_push($templates, ...array_values((array) ($page['data'] ?? [])));
            $after = isset($page['paging']['next']) ? ($page['paging']['cursors']['after'] ?? null) : null;
        } while ($after !== null && count($templates) < 2000);

        return $templates;
    }

    /**
     * Submits a template for Meta's review.
     *
     * @param  list<array<string, mixed>>  $components
     * @return array{id: string, status: string, category: string}
     */
    public function createTemplate(Agent $agent, string $name, string $language, string $category, array $components): array
    {
        $created = $this->call($agent, fn (PendingRequest $http) => $http->post($agent->waba_id.'/message_templates', [
            'name' => $name,
            'language' => $language,
            'category' => $category,
            'components' => $components,
        ]));

        return [
            'id' => (string) ($created['id'] ?? ''),
            'status' => (string) ($created['status'] ?? 'PENDING'),
            'category' => (string) ($created['category'] ?? $category),
        ];
    }

    public function deleteTemplate(Agent $agent, string $name, ?string $metaId): void
    {
        $this->call($agent, fn (PendingRequest $http) => $http->delete($agent->waba_id.'/message_templates', array_filter([
            'name' => $name,
            'hsm_id' => $metaId,
        ])));
    }

    /**
     * Sends a template message; returns Meta's message ID (wamid).
     *
     * @param  list<array<string, mixed>>  $components
     */
    public function sendTemplate(Agent $agent, string $phoneNumberId, string $to, string $name, string $language, array $components): string
    {
        $sent = $this->call($agent, fn (PendingRequest $http) => $http->post($phoneNumberId.'/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => array_filter([
                'name' => $name,
                'language' => ['code' => $language],
                'components' => $components,
            ]),
        ]));

        $wamid = (string) ($sent['messages'][0]['id'] ?? '');
        if ($wamid === '') {
            throw new MetaException('Meta no devolvió el identificador del mensaje.');
        }

        return $wamid;
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function call(Agent $agent, callable $request): array
    {
        if (! $agent->canBroadcast()) {
            throw new MetaException('El agente no tiene configurada la cuenta de WhatsApp Business (WABA ID y token).');
        }

        $http = Http::baseUrl('https://graph.facebook.com/'.config('services.meta.graph_version'))
            ->withToken((string) $agent->meta_token)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(20);

        try {
            $response = $request($http);
        } catch (ConnectionException $e) {
            throw new MetaException('No se pudo conectar con Meta: '.$e->getMessage());
        }

        if ($response->failed()) {
            $error = (array) $response->json('error', []);
            $detail = $error['error_data']['details'] ?? null;

            throw new MetaException(
                (string) ($detail ?? $error['message'] ?? 'Meta respondió con el error HTTP '.$response->status()),
                (int) ($error['code'] ?? 0),
                isset($error['error_user_msg']) ? trim(($error['error_user_title'] ?? '').': '.$error['error_user_msg'], ': ') : null,
            );
        }

        return (array) $response->json();
    }
}
