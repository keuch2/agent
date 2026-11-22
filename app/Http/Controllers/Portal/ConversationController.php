<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Audit\AuditLogger;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConversationController extends PortalController
{
    private const int PER_PAGE = 25;

    public function index(Request $request, AgentData $data): Response
    {
        $all = $this->access->grantsWith($this->user($request), AgentAbility::ViewConversations);
        abort_if($all->isEmpty(), 403);

        $grants = $this->grants($request, AgentAbility::ViewConversations);
        $byNumber = $this->byPhoneNumberId($grants);
        $fullPhoneIds = array_keys(array_filter($byNumber, fn ($g) => $g->allows(AgentAbility::ViewFullPhone)));
        $status = in_array($request->query('status'), ['handed_over', 'paused'], true) ? $request->query('status') : null;
        $page = max(1, $request->integer('page', 1));

        $result = $data->conversations(
            array_keys($byNumber),
            $fullPhoneIds,
            ['search' => $request->string('q')->limit(100, '')->toString(), 'status' => $status],
            self::PER_PAGE,
            ($page - 1) * self::PER_PAGE,
        );

        $rows = array_map(function (array $row) use ($byNumber): array {
            $grant = $byNumber[$row['pid']] ?? null;
            $preview = $row['ultimo_tipo'] === 'ai' ? AgentData::splitHandover((string) $row['ultimo_texto'])[0] : (string) $row['ultimo_texto'];

            return [
                'id' => (int) $row['id'],
                'agent' => $grant?->agent->name,
                'contact' => $row['nombre'],
                'phone' => $this->phone($row['telefono'], $grant),
                'messages' => (int) $row['mensajes'],
                'last_at' => $row['ultimo'],
                'last_author' => $row['ultimo_tipo'] === 'ai' ? 'agent' : 'contact',
                'preview' => mb_strimwidth($preview, 0, 140, '…'),
                'handed_over' => (bool) $row['derivada'],
                'paused_until' => $row['pausa_hasta'],
            ];
        }, $result['rows']);

        return Inertia::render('conversations/index', [
            'conversations' => $this->paginate($request, $rows, $result['total'], self::PER_PAGE),
            'agents' => $this->agentOptions($all),
            'filters' => ['agent' => $request->integer('agent') ?: null, 'q' => $request->query('q'), 'status' => $status],
            'canExport' => $all->contains(fn ($g) => $g->allows(AgentAbility::Export)),
        ]);
    }

    public function show(Request $request, int $conversation, AgentData $data, AuditLogger $audit): Response
    {
        $byNumber = $this->byPhoneNumberId($this->access->grantsWith($this->user($request), AgentAbility::ViewConversations));
        $found = $data->conversation($conversation, array_keys($byNumber));
        abort_if($found === null, 404);

        $grant = $byNumber[$found['pid']];
        $audit->record('conversation.viewed', $grant->agent, new: ['conversation' => $conversation]);

        $actions = $grant->allows(AgentAbility::ViewActions)
            ? $data->actions([$found['pid']], ['telefono' => $found['telefono']], 100, 0)['rows']
            : [];

        return Inertia::render('conversations/show', [
            'conversation' => [
                'id' => $conversation,
                'agent' => $grant->agent->name,
                'contact' => $found['nombre'],
                'phone' => $this->phone($found['telefono'], $grant),
                'paused_until' => $found['pausa_hasta'],
            ],
            'messages' => $data->messages($found['pid'], $found['telefono']),
            'events' => array_values(array_map(fn (array $a) => [
                'type' => $a['tipo'],
                'at' => $a['creado'],
                'data' => $a['datos'],
            ], array_filter($actions, fn (array $a) => $a['tipo'] !== 'derivacion'))),
        ]);
    }

    public function export(Request $request, AgentData $data, AuditLogger $audit): StreamedResponse
    {
        $grants = $this->grants($request, AgentAbility::Export)
            ->filter(fn ($g) => $g->allows(AgentAbility::ViewConversations));
        abort_if($grants->isEmpty(), 403);

        $byNumber = $this->byPhoneNumberId($grants);
        $days = in_array($request->integer('days'), [7, 30, 90, 365], true) ? $request->integer('days') : 30;
        $to = CarbonImmutable::now();
        $from = $to->subDays($days);

        foreach ($grants as $grant) {
            $audit->record('conversations.exported', $grant->agent, new: ['days' => $days]);
        }

        $timezone = $this->timezone($request);

        return response()->streamDownload(function () use ($data, $byNumber, $from, $to, $timezone): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw new RuntimeException('No se pudo abrir la salida del CSV.');
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Fecha', 'Agente', 'Contacto', 'Teléfono', 'Autor', 'Mensaje']);

            foreach ($data->exportMessages(array_keys($byNumber), $from, $to) as $row) {
                $grant = $byNumber[$row->pid] ?? null;
                $text = $row->tipo === 'ai' ? AgentData::splitHandover((string) $row->texto)[0] : (string) $row->texto;
                fputcsv($out, [
                    CarbonImmutable::parse($row->creado)->setTimezone($timezone)->format('Y-m-d H:i'),
                    $grant?->agent->name,
                    $row->nombre,
                    $this->phone($row->telefono, $grant),
                    $row->tipo === 'ai' ? 'Agente' : 'Cliente',
                    $text,
                ]);
            }

            fclose($out);
        }, 'conversaciones-'.$to->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
