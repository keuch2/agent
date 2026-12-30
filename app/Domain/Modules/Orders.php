<?php

namespace App\Domain\Modules;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/**
 * Orders and quotes the agents took (`modulos.pedidos` in the n8n database).
 * Read only: the agent writes them when the contact confirms the summary.
 *
 * @phpstan-type Item array{description: string, code: string|null, quantity: float, price: float|null, out_of_stock: bool}
 * @phpstan-type Order array{id: int, number: int|null, status: string, total: float|null, currency: string, notes: string, phone_number_id: string, telefono: string, at: string, items: list<Item>}
 */
final class Orders
{
    public const string MODULE = 'pedidos';

    public const array STATUSES = ['confirmado' => 'Tomados', 'borrador' => 'Sin confirmar', 'cancelado' => 'Descartados'];

    public function __construct(private readonly ModuleStore $store) {}

    /**
     * What the tenant calls them: "pedido", "presupuesto", "reserva"…
     */
    public function label(Tenant $tenant): string
    {
        return $this->store->scoped($tenant, function (Connection $db): string {
            $config = $db->table('modulos.modulos_activos')->where('modulo', self::MODULE)->value('config');
            $name = trim((string) (json_decode((string) $config, true)['nombre'] ?? ''));

            return $name === '' ? 'pedido' : $name;
        });
    }

    /**
     * @param  list<string>  $phoneNumberIds
     * @param  array{numbers: list<string>, contacts: array<string, true>}|null  $own  where only some contacts may be seen
     * @return array{rows: list<Order>, total: int}
     */
    public function page(Tenant $tenant, array $phoneNumberIds, string $status, int $perPage, int $page, ?array $own = null): array
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($phoneNumberIds, $status, $perPage, $page, $own): array {
            $query = $this->visible($db, $phoneNumberIds, $own)->where('estado', $status);

            return [
                'total' => (clone $query)->count(),
                'rows' => $this->withItems($db, $query->orderByDesc('id')->forPage($page, $perPage)),
            ];
        });
    }

    /**
     * Orders taken from a contact, newest first.
     *
     * @param  list<string>  $phoneNumberIds
     * @return list<Order>
     */
    public function ofContact(Tenant $tenant, array $phoneNumberIds, string $telefono): array
    {
        return $this->store->scoped($tenant, fn (Connection $db): array => $this->withItems(
            $db,
            $db->table('modulos.pedidos')->whereIn('phone_number_id', $phoneNumberIds)->where('telefono', $telefono)->where('estado', 'confirmado')->orderByDesc('id')->limit(20),
        ));
    }

    /**
     * Every order taken, oldest first, for the export.
     *
     * @param  list<string>  $phoneNumberIds
     * @param  array{numbers: list<string>, contacts: array<string, true>}|null  $own
     * @return list<Order>
     */
    public function taken(Tenant $tenant, array $phoneNumberIds, ?array $own = null, int $limit = 20000): array
    {
        return $this->store->scoped($tenant, fn (Connection $db): array => $this->withItems(
            $db,
            $this->visible($db, $phoneNumberIds, $own)->where('estado', 'confirmado')->orderBy('id')->limit($limit),
        ));
    }

    /**
     * @param  list<string>  $phoneNumberIds
     * @param  array{numbers: list<string>, contacts: array<string, true>}|null  $own
     */
    private function visible(Connection $db, array $phoneNumberIds, ?array $own): Builder
    {
        $query = $db->table('modulos.pedidos')->whereIn('phone_number_id', $phoneNumberIds);

        return $own === null ? $query : $query->where(fn (Builder $w) => $w
            ->whereNotIn('phone_number_id', $own['numbers'])
            ->orWhereIn($db->raw("phone_number_id || ':' || telefono"), array_keys($own['contacts'])));
    }

    /**
     * @return list<Order>
     */
    private function withItems(Connection $db, Builder $query): array
    {
        $orders = $query->get();
        $items = $db->table('modulos.pedido_items')->whereIn('pedido_id', $orders->pluck('id'))->orderBy('id')->get()->groupBy('pedido_id');

        return array_values($orders->map(fn (stdClass $order): array => [
            'id' => (int) $order->id,
            'number' => $order->numero === null ? null : (int) $order->numero,
            'status' => $order->estado,
            'total' => $order->total === null ? null : (float) $order->total,
            'currency' => $order->moneda,
            'notes' => $order->notas,
            'phone_number_id' => $order->phone_number_id,
            'telefono' => $order->telefono,
            'at' => (string) ($order->confirmado ?? $order->actualizado),
            'items' => array_values(($items[$order->id] ?? collect())->map(fn (stdClass $item): array => [
                'description' => $item->descripcion,
                'code' => $item->codigo,
                'quantity' => (float) $item->cantidad,
                'price' => $item->precio === null ? null : (float) $item->precio,
                'out_of_stock' => (bool) $item->sin_stock,
            ])->all()),
        ])->all());
    }
}
