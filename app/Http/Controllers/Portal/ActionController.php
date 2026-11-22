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

/**
 * What the agents did besides replying: handovers to a person, the alerts sent
 * to the team, messages received while paused and non-text messages.
 */
class ActionController extends PortalController
{
    private const int PER_PAGE = 30;

    public const array TYPES = [
        'derivacion' => 'Derivación a una persona',
        'aviso_email' => 'Aviso por email',
        'aviso_whatsapp' => 'Aviso por WhatsApp',
        'mensaje_en_pausa' => 'Mensaje durante la pausa',
        'no_texto' => 'Mensaje que no es texto',
    ];

    public function index(Request $request, AgentData $data): Response
    {
        /** @var User $user */
        $user = $request->user();
        $all = $this->access->grantsWith($user, AgentAbility::ViewActions);
        abort_if($all->isEmpty(), 403);

        $byNumber = $this->byPhoneNumberId($this->grants($request, AgentAbility::ViewActions));
        $type = array_key_exists((string) $request->query('type'), self::TYPES) ? (string) $request->query('type') : null;
        $page = max(1, $request->integer('page', 1));

        $result = $data->actions(array_keys($byNumber), ['type' => $type], self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        $rows = array_map(function (array $row) use ($byNumber): array {
            $grant = $byNumber[$row['pid']] ?? null;
            $canOpen = $grant !== null && $grant->allows(AgentAbility::ViewConversations);

            return [
                'type' => $row['tipo'],
                'type_label' => self::TYPES[$row['tipo']] ?? $row['tipo'],
                'agent' => $grant?->agent->name,
                'contact' => $row['nombre'],
                'phone' => $this->phone($row['telefono'], $grant),
                'at' => $row['creado'],
                'summary' => $row['datos']['resumen'] ?? null,
                'ok' => array_key_exists('ok', $row['datos']) ? (bool) $row['datos']['ok'] : null,
                'detail' => $row['datos']['error'] ?? ($row['datos']['tipo'] ?? null),
                'conversation_id' => $canOpen && $row['conversacion_id'] !== null ? (int) $row['conversacion_id'] : null,
            ];
        }, $result['rows']);

        return Inertia::render('actions/index', [
            'actions' => $this->paginate($request, $rows, $result['total'], self::PER_PAGE),
            'agents' => $this->agentOptions($all),
            'types' => collect(self::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'filters' => ['agent' => $request->integer('agent') ?: null, 'type' => $type],
            'canExport' => $all->contains(fn ($g) => $g->allows(AgentAbility::Export)),
        ]);
    }

    public function export(Request $request, AgentData $data, AuditLogger $audit): StreamedResponse
    {
        $grants = $this->grants($request, AgentAbility::Export)->filter(fn ($g) => $g->allows(AgentAbility::ViewActions));
        abort_if($grants->isEmpty(), 403);

        $byNumber = $this->byPhoneNumberId($grants);
        $days = in_array($request->integer('days'), [7, 30, 90, 365], true) ? $request->integer('days') : 30;
        $since = CarbonImmutable::now()->subDays($days);
        $timezone = $this->timezone($request);

        foreach ($grants as $grant) {
            $audit->record('actions.exported', $grant->agent, new: ['days' => $days]);
        }

        return response()->streamDownload(function () use ($data, $byNumber, $since, $timezone): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw new RuntimeException('No se pudo abrir la salida del CSV.');
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Fecha', 'Agente', 'Acción', 'Contacto', 'Teléfono', 'Resultado', 'Detalle']);

            $offset = 0;
            do {
                $rows = $data->actions(array_keys($byNumber), ['since' => $since], 500, $offset)['rows'];
                foreach ($rows as $row) {
                    $grant = $byNumber[$row['pid']] ?? null;
                    fputcsv($out, [
                        CarbonImmutable::parse($row['creado'])->setTimezone($timezone)->format('Y-m-d H:i'),
                        $grant?->agent->name,
                        self::TYPES[$row['tipo']] ?? $row['tipo'],
                        $row['nombre'],
                        $this->phone($row['telefono'], $grant),
                        array_key_exists('ok', $row['datos']) ? ($row['datos']['ok'] ? 'Enviado' : 'Falló') : '',
                        $row['datos']['resumen'] ?? $row['datos']['error'] ?? $row['datos']['tipo'] ?? '',
                    ]);
                }
                $offset += 500;
            } while (count($rows) === 500);

            fclose($out);
        }, 'acciones-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
