<?php

namespace App\Domain\Modules;

use App\Domain\Agents\AgentGrant;
use App\Domain\Agents\Data\AgentData;
use App\Domain\Leads\Models\LeadSale;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Sales board of the dashboard (module "tablero"): new contacts by country,
 * type and origin, what each seller did, what is waiting, and the month's
 * conversations at the price agreed with the tenant. Each block needs the
 * module that feeds it; without it, the block is null.
 */
final class SalesBoard
{
    public const string MODULE = 'tablero';

    /** Country calling codes, longest first when they share a prefix. */
    private const array COUNTRIES = [
        '595' => 'Paraguay', '598' => 'Uruguay', '591' => 'Bolivia', '593' => 'Ecuador', '54' => 'Argentina', '55' => 'Brasil', '56' => 'Chile',
        '57' => 'Colombia', '58' => 'Venezuela', '51' => 'Perú', '52' => 'México', '34' => 'España', '1' => 'Estados Unidos o Canadá',
    ];

    public function __construct(
        private readonly ModuleStore $store,
        private readonly AgentData $data,
    ) {}

    /**
     * @param  Collection<int, AgentGrant>  $grants  agents whose statistics the user may see
     * @return array<string, mixed>|null null when the tenant does not have the board
     */
    public function build(Tenant $tenant, Collection $grants, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $enabled = $this->store->enabled($tenant);
        if (! in_array(self::MODULE, $enabled, true)) {
            return null;
        }

        // The period ends now: whatever happened this very second still counts.
        $to = $to->addMinute();
        $numbers = array_values($grants->flatMap(fn (AgentGrant $g) => $g->phoneNumberIds())->all());
        $agentIds = array_values($grants->keys()->all());
        $has = fn (string ...$modules): bool => array_intersect($modules, $enabled) !== [];
        $firsts = $this->data->newContacts($numbers, $from, $to);
        $new = array_column($firsts, 'telefono');
        $perDay = array_count_values(array_map(fn (array $c): string => CarbonImmutable::parse($c['primero'])->setTimezone($tenant->timezone)->toDateString(), $firsts));
        $days = [];
        for ($day = $from->setTimezone($tenant->timezone)->startOfDay(); $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $days[] = ['date' => $day->toDateString(), 'count' => $perDay[$day->toDateString()] ?? 0];
        }

        return $this->store->scoped($tenant, function (Connection $db) use ($tenant, $numbers, $agentIds, $from, $to, $new, $days, $has): array {
            $config = (array) json_decode((string) $db->table('modulos.modulos_activos')->where('modulo', self::MODULE)->value('config'), true);
            $profiles = $new === [] ? collect() : $db->table('modulos.fichas')->whereIn('phone_number_id', $numbers)->whereIn('telefono', $new)->get(['telefono', 'datos', 'origen']);

            return [
                'new' => [
                    'total' => count($new),
                    'by_day' => $days,
                    'by_country' => $this->tally(array_map(self::country(...), $new)),
                    'by_origin' => $this->tally([
                        ...$profiles->map(fn (stdClass $p): ?string => self::origin($p->origen))->filter()->values()->all(),
                        ...array_fill(0, max(0, count($new) - $profiles->filter(fn (stdClass $p) => self::origin($p->origen) !== null)->count()), 'Escribió directo'),
                    ]),
                    'by_type' => $has(ProfileFields::MODULE) ? $this->byType($db, $profiles, count($new)) : null,
                ],
                'sellers' => $has(Routing::MODULE, 'crm') ? $this->sellers($db, $numbers, $agentIds, $from, $to, $has(Orders::MODULE)) : null,
                'with_orders' => $has(Orders::MODULE),
                'pending' => [
                    'unanswered' => $this->data->unanswered($numbers),
                    'follow_ups' => $has(FollowUps::MODULE) ? $db->table('modulos.seguimientos')->whereIn('phone_number_id', $numbers)->where('estado', 'activo')->count() : null,
                    'repurchases' => $has(FollowUps::REPURCHASE_MODULE) ? count(app(FollowUps::class)->upcoming($tenant, $numbers, 14, 1000)) : null,
                ],
                'usage' => $this->usage($db, $tenant, (float) ($config['precio_conversacion'] ?? 0), (string) ($config['moneda_precio'] ?? 'USD')),
            ];
        });
    }

    /**
     * Conversations of the current month and what they cost the tenant at the
     * agreed price. Not the internal AI credits.
     *
     * @return array{conversations: int, price: float, currency: string, total: float, month_start: string}
     */
    private function usage(Connection $db, Tenant $tenant, float $price, string $currency): array
    {
        $start = CarbonImmutable::now($tenant->timezone)->startOfMonth();
        $count = (int) $db->scalar('SELECT modulos.conversaciones(?, ?)', [$start->toIso8601String(), $start->addMonth()->toIso8601String()]);

        return ['conversations' => $count, 'price' => $price, 'currency' => $currency, 'total' => round($count * $price, 2), 'month_start' => $start->toDateString()];
    }

    /**
     * New contacts by the first "one option" field the tenant asks for.
     *
     * @param  Collection<int, stdClass>  $profiles
     * @return array{label: string, rows: list<array{label: string, count: int}>}|null
     */
    private function byType(Connection $db, Collection $profiles, int $total): ?array
    {
        $field = $db->table('modulos.campos')->where('activo', true)->where('tipo', 'opcion')->orderBy('orden')->orderBy('clave')->first(['clave', 'etiqueta']);
        if ($field === null) {
            return null;
        }

        $values = $profiles->map(fn (stdClass $p): ?string => ((array) json_decode($p->datos, true))[$field->clave] ?? null)->filter()->values()->all();

        return ['label' => $field->etiqueta, 'rows' => $this->tally([...$values, ...array_fill(0, max(0, $total - count($values)), 'Sin dato todavía')])];
    }

    /**
     * What each seller got and closed in the period.
     *
     * @param  list<string>  $numbers
     * @param  list<int>  $agentIds
     * @return list<array{name: string, assigned: int, orders: int, order_total: float, sales: int, sales_total: float, conversion: float|null}>
     */
    private function sellers(Connection $db, array $numbers, array $agentIds, CarbonImmutable $from, CarbonImmutable $to, bool $withOrders): array
    {
        $rows = [];

        foreach ($this->data->assignedBySeller($numbers, $from, $to) as $name => $count) {
            $rows[$name] = [...($rows[$name] ?? self::blank($name)), 'assigned' => $count];
        }

        if ($withOrders) {
            $orders = $db->table('modulos.pedidos as p')
                ->join('modulos.asignaciones as a', fn ($j) => $j->on('a.phone_number_id', '=', 'p.phone_number_id')->on('a.telefono', '=', 'p.telefono'))
                ->join('modulos.vendedores as v', 'v.id', '=', 'a.vendedor_id')
                ->whereIn('p.phone_number_id', $numbers)->where('p.estado', 'confirmado')->whereBetween('p.confirmado', [$from->toIso8601String(), $to->toIso8601String()])
                ->groupBy('v.nombre')->selectRaw('v.nombre, count(*) AS n, coalesce(sum(p.total), 0) AS total')->get();

            foreach ($orders as $order) {
                $name = (string) $order->nombre;
                $rows[$name] = [...($rows[$name] ?? self::blank($name)), 'orders' => (int) $order->n, 'order_total' => (float) $order->total];
            }
        }

        $sellerOf = $db->table('modulos.vendedores')->whereNotNull('usuario_id')->pluck('nombre', 'usuario_id');
        $users = User::query()->pluck('name', 'id');
        $sales = LeadSale::query()->whereIn('agent_id', $agentIds)->whereBetween('created_at', [$from->toIso8601String(), $to->toIso8601String()])
            ->groupBy('user_id')->selectRaw('user_id, count(DISTINCT lead_id) AS n, sum(amount) AS total')->toBase()->get();

        foreach ($sales as $sale) {
            $name = (string) ($sellerOf[$sale->user_id] ?? $users[$sale->user_id] ?? 'Sin vendedor');
            $current = $rows[$name] ?? self::blank($name);
            $rows[$name] = [...$current, 'sales' => $current['sales'] + (int) $sale->n, 'sales_total' => $current['sales_total'] + (float) $sale->total];
        }

        $rows = array_map(fn (array $r): array => [...$r, 'conversion' => $r['assigned'] > 0 ? round(min(100, $r['sales'] / $r['assigned'] * 100), 1) : null], array_values($rows));

        usort($rows, fn (array $a, array $b) => [$b['sales_total'], $b['assigned']] <=> [$a['sales_total'], $a['assigned']]);

        return $rows;
    }

    /**
     * @return array{name: string, assigned: int, orders: int, order_total: float, sales: int, sales_total: float, conversion: float|null}
     */
    private static function blank(string $name): array
    {
        return ['name' => $name, 'assigned' => 0, 'orders' => 0, 'order_total' => 0.0, 'sales' => 0, 'sales_total' => 0.0, 'conversion' => null];
    }

    /**
     * @param  list<string>  $values
     * @return list<array{label: string, count: int}>
     */
    private function tally(array $values): array
    {
        $counts = array_count_values($values);
        arsort($counts);

        return array_map(fn (string $label, int $count) => ['label' => $label, 'count' => $count], array_keys($counts), array_values($counts));
    }

    private static function country(string $telefono): string
    {
        if (! ctype_digit($telefono)) {
            return str_starts_with($telefono, 'fb-') || str_starts_with($telefono, 'ig-') ? 'Redes sociales' : 'Sin teléfono visible';
        }

        foreach (self::COUNTRIES as $code => $name) {
            if (str_starts_with($telefono, (string) $code)) {
                return $name;
            }
        }

        return 'Otros países';
    }

    private static function origin(?string $json): ?string
    {
        $type = ((array) json_decode((string) $json, true))['tipo'] ?? null;

        return match ($type) {
            null => null,
            'anuncio' => 'Anuncio',
            'publicacion' => 'Publicación',
            default => 'Enlace',
        };
    }
}
