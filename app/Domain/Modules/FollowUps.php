<?php

namespace App\Domain\Modules;

use App\Domain\Agents\Data\PhoneFormatter;
use App\Domain\Modules\Support\Csv;
use App\Domain\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use stdClass;
use Throwable;

/**
 * What n8n sends without the contact having written: the follow-up steps of
 * the tenant (`modulos.seguimiento_pasos`) and the purchases that time the
 * repurchase reminders (`modulos.compras`). n8n does the sending.
 *
 * @phpstan-type Step array{id: int, orden: int, horas: float, mensaje: string, plantilla: string, idioma: string, activo: bool}
 */
final class FollowUps
{
    public const string MODULE = 'seguimiento';

    public const string REPURCHASE_MODULE = 'recompra';

    public const int MAX_STEPS = 10;

    public const int MAX_ROWS = 5000;

    private const int REPORTED = 50;

    private const array COLUMNS = [
        'telefono' => ['telefono', 'whatsapp', 'celular', 'movil', 'numero', 'phone', 'tel'],
        'fecha' => ['fecha', 'fechadecompra', 'date', 'dia'],
        'monto' => ['monto', 'importe', 'total', 'amount', 'valor'],
        'detalle' => ['detalle', 'producto', 'productos', 'descripcion', 'compra', 'concepto'],
    ];

    public function __construct(private readonly ModuleStore $store) {}

    /**
     * @return list<Step>
     */
    public function steps(Tenant $tenant): array
    {
        return $this->store->scoped($tenant, fn (Connection $db): array => array_values(
            $db->table('modulos.seguimiento_pasos')->orderBy('orden')->orderBy('id')->get()->map(fn (stdClass $row): array => [
                'id' => (int) $row->id,
                'orden' => (int) $row->orden,
                'horas' => (float) $row->horas,
                'mensaje' => $row->mensaje,
                'plantilla' => $row->plantilla,
                'idioma' => $row->idioma,
                'activo' => (bool) $row->activo,
            ])->all(),
        ));
    }

    /**
     * @param  array{orden: int, horas: float, mensaje: string, plantilla: string, idioma: string, activo: bool}  $values
     */
    public function saveStep(Tenant $tenant, ?int $id, array $values): bool
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($tenant, $id, $values): bool {
            if ($id !== null) {
                return $db->table('modulos.seguimiento_pasos')->where('id', $id)->update($values) > 0;
            }

            return $db->table('modulos.seguimiento_pasos')->count() < self::MAX_STEPS
                && $db->table('modulos.seguimiento_pasos')->insert([...$values, 'empresa_id' => $tenant->id]);
        });
    }

    public function deleteStep(Tenant $tenant, int $id): void
    {
        $this->store->scoped($tenant, fn (Connection $db) => $db->table('modulos.seguimiento_pasos')->where('id', $id)->delete());
    }

    /**
     * A sale marked in the portal counts as a purchase for the repurchase
     * reminders. Never fails the sale.
     */
    public function recordPurchase(Tenant $tenant, string $phoneNumberId, string $telefono, float $amount, string $detail): void
    {
        try {
            $this->store->scoped($tenant, fn (Connection $db) => $db->table('modulos.compras')->insertOrIgnore([
                'empresa_id' => $tenant->id, 'phone_number_id' => $phoneNumberId, 'telefono' => $telefono,
                'fecha' => CarbonImmutable::now($tenant->timezone)->toDateString(), 'monto' => $amount, 'detalle' => mb_substr($detail, 0, 200), 'origen' => 'venta',
            ]));
        } catch (Throwable) {
            // n8n unreachable: the sale stays in the portal.
        }
    }

    /**
     * Contacts whose next purchase is due within the given days (or overdue),
     * soonest first.
     *
     * @param  list<string>  $phoneNumberIds
     * @return list<array{phone_number_id: string, telefono: string, last: string, due: string, detail: string}>
     */
    public function upcoming(Tenant $tenant, array $phoneNumberIds, int $withinDays, int $limit = 100): array
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($tenant, $phoneNumberIds, $withinDays, $limit): array {
            $config = (array) json_decode((string) $db->table('modulos.modulos_activos')->where('modulo', self::REPURCHASE_MODULE)->value('config'), true);
            $days = (int) ($config['dias'] ?? 30);

            return array_values(array_map(fn (stdClass $row): array => [
                'phone_number_id' => $row->phone_number_id, 'telefono' => $row->telefono, 'last' => (string) $row->fecha, 'due' => (string) $row->vence, 'detail' => (string) $row->detalle,
            ], $db->select('
                SELECT u.phone_number_id, u.telefono, u.fecha, u.detalle, u.fecha + CAST(? AS integer) AS vence
                  FROM modulos.ultimas_compras(?) u
                 WHERE u.phone_number_id = ANY(CAST(? AS text[])) AND u.fecha + CAST(? AS integer) <= CURRENT_DATE + CAST(? AS integer)
                 ORDER BY vence, u.telefono
                 LIMIT ?
            ', [$days, $tenant->id, '{'.implode(',', $phoneNumberIds).'}', $days, $withinDays, $limit])));
        });
    }

    /**
     * Imports past purchases from a spreadsheet saved as CSV (phone, date,
     * amount, detail). A row already imported is not repeated.
     *
     * @return array{created: int, existing: int, skipped: int, details: list<array{line: int, value: string, reason: string}>}
     *
     * @throws InvalidArgumentException
     */
    public function importPurchases(Tenant $tenant, string $phoneNumberId, string $contents): array
    {
        [$columns, $rows] = Csv::read($contents, self::COLUMNS, self::MAX_ROWS);

        if (! isset($columns['telefono'], $columns['fecha'])) {
            throw new InvalidArgumentException('La primera fila tiene que tener los títulos, y dos de ellos deben ser "telefono" y "fecha".');
        }

        $result = ['created' => 0, 'existing' => 0, 'skipped' => 0, 'details' => []];
        $valid = [];

        foreach ($rows as $line => $row) {
            $cell = fn (string $column): string => isset($columns[$column]) ? trim((string) ($row[$columns[$column]] ?? '')) : '';
            $phone = PhoneFormatter::normalize($cell('telefono'));
            $date = self::date($cell('fecha'));
            $amount = preg_replace('/[^0-9,.]/', '', $cell('monto')) ?? '';

            $reason = match (true) {
                $phone === null => 'El teléfono no es válido: va con código de país.',
                $date === null => 'La fecha no se entiende: usá día/mes/año o año-mes-día.',
                $date > CarbonImmutable::now()->addDay()->toDateString() => 'La fecha está en el futuro.',
                default => null,
            };

            if ($reason !== null) {
                $result['skipped']++;
                if (count($result['details']) < self::REPORTED) {
                    $result['details'][] = ['line' => $line, 'value' => $cell('telefono').' '.$cell('fecha'), 'reason' => $reason];
                }

                continue;
            }

            $valid[] = [
                'empresa_id' => $tenant->id, 'phone_number_id' => $phoneNumberId, 'telefono' => $phone, 'fecha' => $date,
                'monto' => $amount === '' ? null : (float) str_replace(',', '.', str_replace('.', '', $amount)),
                'detalle' => mb_substr($cell('detalle'), 0, 200), 'origen' => 'importado',
            ];
        }

        $result['created'] = $this->store->scoped($tenant, function (Connection $db) use ($valid): int {
            $created = 0;
            foreach (array_chunk($valid, 500) as $chunk) {
                $created += $db->table('modulos.compras')->insertOrIgnore($chunk);
            }

            return $created;
        });
        $result['existing'] = count($valid) - $result['created'];

        return $result;
    }

    private static function date(string $text): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y'] as $format) {
            if (CarbonImmutable::hasFormat($text, $format)) {
                return CarbonImmutable::createFromFormat('!'.$format, $text)?->toDateString();
            }
        }

        return null;
    }
}
