<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\AgentGrant;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Audit\AuditLogger;
use App\Domain\Leads\Actions\SyncLeads;
use App\Domain\Leads\Models\Lead;
use App\Domain\Modules\ModuleStore;
use App\Domain\Modules\Orders;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Orders and quotes the tenant's agents took, for the agents the user can
 * see the conversations of.
 */
class OrderController extends PortalController
{
    private const int PER_PAGE = 30;

    public function index(Request $request, Orders $orders, ModuleStore $modules, SyncLeads $sync): Response
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant && $modules->isEnabled($tenant, Orders::MODULE), 404);

        $grants = $this->grants($request, AgentAbility::ViewConversations);
        abort_if($grants->isEmpty(), 403);

        $status = array_key_exists((string) $request->query('status'), Orders::STATUSES) ? (string) $request->query('status') : 'confirmado';
        /** @var User $user */
        $user = $request->user();
        $sync->handle($grants->map(fn (AgentGrant $grant) => $grant->agent));   // who ordered is a lead, with its name
        $result = $orders->page($tenant, $this->phoneNumberIds($grants), $status, self::PER_PAGE, max(1, $request->integer('page', 1)), $this->ownContacts($grants, $user));
        $byNumber = $this->byPhoneNumberId($grants);
        $leads = Lead::query()->whereIn('telefono', array_column($result['rows'], 'telefono'))->get()
            ->keyBy(fn (Lead $lead) => "{$lead->agent_id}:{$lead->telefono}");

        $rows = array_map(function (array $order) use ($byNumber, $leads): array {
            $grant = $byNumber[$order['phone_number_id']] ?? null;
            $lead = $grant === null ? null : $leads->get("{$grant->agent->id}:{$order['telefono']}");

            return [
                ...array_diff_key($order, ['phone_number_id' => true, 'telefono' => true]),
                'contact' => $lead?->displayName() ?? $this->phone($order['telefono'], $grant),
                'lead_id' => $lead?->id,
                'agent' => $grant?->agent->name,
            ];
        }, $result['rows']);

        return Inertia::render('orders/index', [
            'orders' => $this->paginate($request, $rows, $result['total'], self::PER_PAGE),
            'label' => $orders->label($tenant),
            'status' => $status,
            'statuses' => collect(Orders::STATUSES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'agents' => $this->agentOptions($this->grants($request->duplicate(['agent' => null]), AgentAbility::ViewConversations)),
            'agent' => $request->integer('agent') ?: null,
            'canExport' => $grants->contains(fn (AgentGrant $g) => $g->allows(AgentAbility::Export)),
        ]);
    }

    /**
     * Orders taken, one row per item, as a CSV that Excel opens.
     */
    public function export(Request $request, Orders $orders, ModuleStore $modules, AuditLogger $audit): StreamedResponse
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant && $modules->isEnabled($tenant, Orders::MODULE), 404);

        $grants = $this->grants($request, AgentAbility::Export)->filter(fn (AgentGrant $g) => $g->allows(AgentAbility::ViewConversations));
        abort_if($grants->isEmpty(), 403);

        /** @var User $user */
        $user = $request->user();
        $rows = $orders->taken($tenant, $this->phoneNumberIds($grants), $this->ownContacts($grants, $user));
        $byNumber = $this->byPhoneNumberId($grants);
        $names = Lead::query()->whereIn('telefono', array_unique(array_column($rows, 'telefono')))->get()
            ->mapWithKeys(fn (Lead $lead) => ["{$lead->agent_id}:{$lead->telefono}" => $lead->displayName()]);
        $timezone = $this->timezone($request);

        foreach ($grants as $grant) {
            $audit->record('orders.exported', $grant->agent);
        }

        return response()->streamDownload(function () use ($rows, $byNumber, $names, $timezone): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw new RuntimeException('No se pudo abrir la salida del CSV.');
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Número', 'Fecha', 'Agente', 'Contacto', 'Teléfono', 'Código', 'Descripción', 'Cantidad', 'Precio', 'Subtotal', 'Total', 'Moneda', 'Datos']);

            foreach ($rows as $order) {
                $grant = $byNumber[$order['phone_number_id']] ?? null;

                foreach ($order['items'] as $item) {
                    fputcsv($out, [
                        $order['number'],
                        CarbonImmutable::parse($order['at'])->setTimezone($timezone)->format('Y-m-d H:i'),
                        $grant?->agent->name,
                        $grant === null ? null : ($names["{$grant->agent->id}:{$order['telefono']}"] ?? null),
                        $this->phone($order['telefono'], $grant),
                        $item['code'],
                        $item['description'],
                        $item['quantity'],
                        $item['price'],
                        $item['price'] === null ? null : $item['price'] * $item['quantity'],
                        $order['total'],
                        $order['currency'],
                        $order['notes'],
                    ]);
                }
            }

            fclose($out);
        }, 'pedidos-'.CarbonImmutable::now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
