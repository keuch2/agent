<?php

namespace App\Domain\Leads\Actions;

use App\Domain\Agents\Data\PhoneFormatter;
use App\Domain\Agents\Models\Agent;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadTag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates leads from a CSV file (one per row, identified by its WhatsApp
 * number). A lead that already exists is never overwritten: only its empty
 * fields are filled in and the tags added; a deleted one comes back.
 *
 * The file may come from Excel: comma, semicolon or tab separated, in UTF-8
 * or Windows-1252, with a header row in Spanish or English.
 */
final class ImportLeads
{
    public const int MAX_ROWS = 5000;

    /** How many skipped rows are reported back in detail. */
    private const int REPORTED = 50;

    /** Column of the file => names its header may have (normalized). */
    private const array COLUMNS = [
        'telefono' => ['telefono', 'whatsapp', 'celular', 'movil', 'numero', 'phone', 'tel', 'telefonowhatsapp', 'numerodewhatsapp', 'numerodetelefono'],
        'name' => ['nombre', 'nombrecompleto', 'nombreyapellido', 'name', 'contacto', 'cliente'],
        'email' => ['email', 'correo', 'mail', 'correoelectronico'],
        'company' => ['empresa', 'company', 'compania', 'negocio'],
        'interest' => ['interes', 'serviciodeinteres', 'servicio', 'interest', 'producto'],
        'notes' => ['notas', 'nota', 'notes', 'observaciones', 'comentarios'],
        'tags' => ['etiquetas', 'etiqueta', 'tags', 'tag', 'grupo', 'grupos'],
    ];

    public function __construct(private readonly EnsureLeadStages $stages) {}

    /**
     * @param  list<string>  $tags  tags for every imported lead
     * @return array{created: int, existing: int, restored: int, skipped: int, details: list<array{line: int, value: string, reason: string}>}
     *
     * @throws InvalidArgumentException when the file cannot be read as a list of leads
     */
    public function handle(Agent $agent, string $contents, array $tags = []): array
    {
        [$columns, $rows] = $this->parse($contents);

        $result = ['created' => 0, 'existing' => 0, 'restored' => 0, 'skipped' => 0, 'details' => []];
        $skip = function (int $line, string $value, string $reason) use (&$result): void {
            $result['skipped']++;
            if (count($result['details']) < self::REPORTED) {
                $result['details'][] = ['line' => $line, 'value' => mb_substr($value, 0, 60), 'reason' => $reason];
            }
        };

        $valid = [];
        foreach ($rows as $line => $row) {
            $raw = trim((string) ($row[$columns['telefono']] ?? ''));
            $telefono = PhoneFormatter::normalize($raw);

            if ($telefono === null) {
                $skip($line, $raw, $raw === '' ? 'No tiene número de WhatsApp.' : 'El número no es válido: tiene que llevar código de país (595…) o ser un celular de Paraguay (09…).');
            } elseif (isset($valid[$telefono])) {
                $skip($line, $raw, 'Está repetido en el archivo.');
            } else {
                $valid[$telefono] = $this->values($row, $columns);
            }
        }

        if ($valid === []) {
            return $result;
        }

        $entry = $this->stages->handle(collect([$agent]))[$agent->id] ?? null;
        $common = LeadTag::idsFor($tags);
        $tagIds = [];
        $connection = DB::connection((new Lead)->getConnectionName());

        $connection->transaction(function () use ($agent, $valid, $entry, $common, &$tagIds, &$result, $connection): void {
            foreach (array_chunk($valid, 500, true) as $chunk) {
                $existing = Lead::withTrashed()->where('agent_id', $agent->id)
                    ->whereIn('telefono', array_map('strval', array_keys($chunk)))->get()->keyBy('telefono');
                $pivot = [];

                foreach ($chunk as $telefono => $values) {
                    $telefono = (string) $telefono;
                    $lead = $existing->get($telefono);
                    $fields = $values['fields'];

                    if ($lead === null) {
                        $lead = (new Lead)->forceFill(['agent_id' => $agent->id, 'telefono' => $telefono, 'source' => 'manual', 'lead_stage_id' => $entry])->fill($fields);
                        $result['created']++;
                    } else {
                        // What the team (or the agent) already has stays.
                        $lead->fill(array_filter($fields, fn (string $v, string $field) => blank($lead->getAttribute($field)), ARRAY_FILTER_USE_BOTH));
                        $lead->trashed() ? $result['restored']++ : $result['existing']++;
                        $lead->forceFill(['deleted_at' => null]);
                    }
                    $lead->save();

                    foreach ($values['tags'] as $name) {
                        $tagIds[$name] ??= LeadTag::idsFor([$name])[0] ?? null;
                    }
                    $ids = array_unique([...$common, ...array_filter(array_map(fn (string $n) => $tagIds[$n], $values['tags']))]);
                    foreach ($ids as $id) {
                        $pivot[] = ['tenant_id' => $lead->tenant_id, 'lead_id' => $lead->id, 'lead_tag_id' => $id];
                    }
                }

                foreach (array_chunk($pivot, 1000) as $rows) {
                    $connection->table('lead_lead_tag')->insertOrIgnore($rows);
                }
            }
        });

        return $result;
    }

    /**
     * @return array{0: array<string, int>, 1: array<int, list<string|null>>} column => index, file line => cells
     */
    private function parse(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? '';
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($contents, "\r\n");
        if ($firstLine === false || trim($firstLine) === '') {
            throw new InvalidArgumentException('El archivo está vacío.');
        }

        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $d) => substr_count($firstLine, $d))->first();
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new InvalidArgumentException('No se pudo leer el archivo.');
        }
        fwrite($stream, $contents);
        rewind($stream);

        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells !== [null] && implode('', array_map('strval', $cells)) !== '') {
                $rows[$line] = $cells;
            }
        }
        fclose($stream);

        $headerLine = array_key_first($rows);
        $header = $headerLine === null ? [] : $rows[$headerLine];
        $columns = [];
        foreach ($header as $index => $cell) {
            $key = preg_replace('/[^a-z0-9]/', '', Str::ascii(mb_strtolower((string) $cell))) ?? '';
            foreach (self::COLUMNS as $column => $names) {
                if (! isset($columns[$column]) && in_array($key, $names, true)) {
                    $columns[$column] = $index;
                }
            }
        }

        if (isset($columns['telefono'])) {
            unset($rows[$headerLine]);
        } elseif (PhoneFormatter::normalize((string) ($header[0] ?? '')) !== null) {
            // No header row: phone, name, email, company, in that order.
            $columns = ['telefono' => 0, 'name' => 1, 'email' => 2, 'company' => 3];
        } else {
            throw new InvalidArgumentException('No encontramos la columna del WhatsApp: la primera fila tiene que tener los títulos y uno debe ser "telefono" o "whatsapp".');
        }

        if (count($rows) > self::MAX_ROWS) {
            throw new InvalidArgumentException('El archivo tiene '.count($rows).' filas y se pueden importar hasta '.self::MAX_ROWS.' por vez: dividilo en varios archivos.');
        }

        return [$columns, $rows];
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $columns
     * @return array{fields: array<string, string>, tags: list<string>}
     */
    private function values(array $row, array $columns): array
    {
        $cell = function (string $column, int $max) use ($row, $columns): ?string {
            $value = isset($columns[$column]) ? trim((string) ($row[$columns[$column]] ?? '')) : '';

            return $value === '' ? null : mb_substr($value, 0, $max);
        };

        $email = $cell('email', 255);
        $tags = preg_split('/[|;,]/', (string) $cell('tags', 1000)) ?: [];

        return [
            'fields' => array_filter([
                'name' => $cell('name', 255),
                'email' => $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
                'company' => $cell('company', 255),
                'interest' => $cell('interest', 255),
                'notes' => $cell('notes', 5000),
            ], fn (?string $v) => $v !== null),
            'tags' => array_values(array_unique(array_filter(array_map(fn (string $t) => mb_substr(trim(preg_replace('/\s+/', ' ', $t) ?? ''), 0, 40), $tags), fn (string $t) => $t !== ''))),
        ];
    }
}
