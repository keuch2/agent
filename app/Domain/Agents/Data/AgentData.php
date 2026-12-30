<?php

namespace App\Domain\Agents\Data;

use App\Domain\Tenancy\Support\BusinessHours;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Access to the n8n "agentes" database (connection `agentes`), read-only
 * except for the broadcast messages written into the agents' memory:
 *
 *  - n8n_chat_histories: agent memory, one row per message; session_id is
 *    "phone_number_id:telefono" and message->>'type' is human or ai.
 *  - pausas: contacts handed over to a person (agent silent until `hasta`).
 *  - contactos: WhatsApp profile name of each contact.
 *  - eventos: replies (with delay), handover alerts, messages while paused.
 *  - estados_mensaje: delivery statuses of the messages sent (sent, delivered,
 *    read, failed), by Meta message ID.
 *
 * Handovers are read from the ##DERIVAR## marker that the agent writes at the
 * end of its reply, which the memory keeps; that covers the whole history.
 *
 * The n8n database has no tenants: every method receives the phone number
 * IDs the caller may read (see AgentAccess) and never reads outside them.
 */
final class AgentData
{
    public const string CONNECTION = 'agentes';

    public const string HANDOVER_MARKER = '##DERIVAR##';

    /** Message text: n8n stores it in content (older versions in data.content). */
    private const string TEXT = "COALESCE(h.message->>'content', h.message->'data'->>'content')";

    /** Messages the portal wrote for a broadcast are not part of the agent's work. */
    private const string NOT_BROADCAST = "COALESCE(h.message->'additional_kwargs'->>'difusion', '') = ''";

    /** Event types shown as actions, besides handovers. */
    public const array ACTION_EVENTS = ['aviso_email', 'aviso_whatsapp', 'mensaje_en_pausa', 'no_texto'];

    /**
     * A conversation by its key (the ID of its first message), only if it
     * belongs to one of the given numbers.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array{id: int, pid: string, telefono: string, nombre: string|null, pausa_hasta: string|null}|null
     */
    public function conversation(int $id, array $phoneNumberIds): ?array
    {
        if ($phoneNumberIds === []) {
            return null;
        }

        $row = $this->db()->selectOne("
            SELECT h.id, split_part(h.session_id, ':', 1) AS pid, split_part(h.session_id, ':', 2) AS telefono,
                   c.nombre, pa.hasta AS pausa_hasta
              FROM n8n_chat_histories h
              LEFT JOIN contactos c ON c.phone_number_id = split_part(h.session_id, ':', 1) AND c.telefono = split_part(h.session_id, ':', 2)
              LEFT JOIN pausas pa ON pa.phone_number_id = split_part(h.session_id, ':', 1) AND pa.telefono = split_part(h.session_id, ':', 2) AND pa.hasta > now()
             WHERE h.id = ?
               AND split_part(h.session_id, ':', 1) = ANY(CAST(? AS text[]))
               AND h.id = (SELECT min(x.id) FROM n8n_chat_histories x WHERE x.session_id = h.session_id)
        ", [$id, $this->pgArray($phoneNumberIds)]);

        /** @var array{id: int, pid: string, telefono: string, nombre: string|null, pausa_hasta: string|null}|null */
        return $row === null ? null : (array) $row;
    }

    /**
     * Messages of a contact with an agent, in order: the sessions of every
     * number of the agent. Agent replies are split at the handover marker:
     * `text` is what the contact saw, `handover` the summary the team
     * received (null if the reply did not hand over).
     *
     * @param  list<string>  $phoneNumberIds  the numbers of one agent
     * @return list<array{id: int, author: string, text: string, handover: string|null, broadcast: bool, at: string|null}>
     */
    public function messages(array $phoneNumberIds, string $telefono): array
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        $sessions = array_map(fn (string $pid) => $pid.':'.$telefono, $phoneNumberIds);
        $rows = $this->db()->select('
            SELECT h.id, h.message->>\'type\' AS tipo, '.self::TEXT.' AS texto, h.creado,
                   h.message->\'additional_kwargs\'->>\'difusion\' AS difusion
              FROM n8n_chat_histories h
             WHERE h.session_id = ANY(CAST(? AS text[]))
             ORDER BY h.creado, h.id
        ', [$this->pgArray($sessions)]);

        return array_values(array_map(function ($row): array {
            [$text, $handover] = $row->tipo === 'ai' ? self::splitHandover((string) $row->texto) : [(string) $row->texto, null];

            return [
                'id' => (int) $row->id,
                'author' => $row->tipo === 'ai' ? 'agent' : 'contact',
                'text' => $text,
                'handover' => $handover,
                'broadcast' => $row->difusion !== null && $row->difusion !== '',
                'at' => $row->creado === null ? null : (string) $row->creado,
            ];
        }, $rows));
    }

    /**
     * The clock of n8n's database, which dates every message.
     */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->db()->scalar('SELECT now()'));
    }

    /**
     * One row per contact of the given numbers (session), to keep the leads
     * up to date: first message ID and time, last time, number of messages,
     * whether it was handed over and the profile name.
     *
     * With `$since`, only the contacts with a message after that time (each
     * of them with its whole conversation summed up).
     *
     * @param  list<string>  $phoneNumberIds
     * @return list<array{pid: string, telefono: string, id: int, primero: string|null, ultimo: string|null, mensajes: int, derivada: bool, nombre: string|null}>
     */
    public function contactSummaries(array $phoneNumberIds, ?CarbonImmutable $since = null): array
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        $marker = $this->escapeLike(self::HANDOVER_MARKER);
        $pids = $this->pgArray($phoneNumberIds);
        $recent = $since === null ? '' : "
                       AND h.session_id IN (SELECT x.session_id FROM n8n_chat_histories x
                                             WHERE split_part(x.session_id, ':', 1) = ANY(CAST(? AS text[])) AND x.creado > ?)";
        $rows = $this->db()->select("
            SELECT s.*, c.nombre
              FROM (
                    SELECT split_part(h.session_id, ':', 1) AS pid,
                           split_part(h.session_id, ':', 2) AS telefono,
                           min(h.id) AS id, min(h.creado) AS primero, max(h.creado) AS ultimo, count(*) AS mensajes,
                           bool_or(h.message->>'type' = 'ai' AND ".self::TEXT." LIKE '%{$marker}%') AS derivada
                      FROM n8n_chat_histories h
                     WHERE split_part(h.session_id, ':', 1) = ANY(CAST(? AS text[])){$recent}
                     GROUP BY h.session_id
                   ) s
              LEFT JOIN contactos c ON c.phone_number_id = s.pid AND c.telefono = s.telefono
        ", $since === null ? [$pids] : [$pids, $pids, $since->toIso8601String()]);

        return array_values(array_map(fn ($r) => [
            'pid' => (string) $r->pid,
            'telefono' => (string) $r->telefono,
            'id' => (int) $r->id,
            'primero' => $r->primero === null ? null : (string) $r->primero,
            'ultimo' => $r->ultimo === null ? null : (string) $r->ultimo,
            'mensajes' => (int) $r->mensajes,
            'derivada' => (bool) $r->derivada,
            'nombre' => $r->nombre === null ? null : (string) $r->nombre,
        ], $rows));
    }

    /**
     * Contacts whose messages contain the text.
     *
     * @param  list<string>  $phoneNumberIds
     * @return list<array{pid: string, telefono: string}>
     */
    public function contactsMentioning(array $phoneNumberIds, string $text): array
    {
        if ($phoneNumberIds === [] || trim($text) === '') {
            return [];
        }

        $rows = $this->db()->select("
            SELECT DISTINCT split_part(h.session_id, ':', 1) AS pid, split_part(h.session_id, ':', 2) AS telefono
              FROM n8n_chat_histories h
             WHERE split_part(h.session_id, ':', 1) = ANY(CAST(? AS text[]))
               AND ".self::TEXT.' ILIKE ?
        ', [$this->pgArray($phoneNumberIds), '%'.$this->escapeLike(trim($text)).'%']);

        return array_values(array_map(fn ($r) => ['pid' => (string) $r->pid, 'telefono' => (string) $r->telefono], $rows));
    }

    /**
     * Contacts handed over to a person right now (the agent is silent until `hasta`).
     *
     * @param  list<string>  $phoneNumberIds
     * @return list<array{pid: string, telefono: string, hasta: string}>
     */
    public function activePauses(array $phoneNumberIds): array
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        $rows = $this->db()->select('
            SELECT phone_number_id AS pid, telefono, hasta
              FROM pausas
             WHERE phone_number_id = ANY(CAST(? AS text[])) AND hasta > now()
        ', [$this->pgArray($phoneNumberIds)]);

        return array_values(array_map(fn ($r) => ['pid' => (string) $r->pid, 'telefono' => (string) $r->telefono, 'hasta' => (string) $r->hasta], $rows));
    }

    /**
     * Events of the given types written after an event id, oldest first.
     *
     * @param  list<string>  $phoneNumberIds
     * @param  list<string>  $types
     * @return list<array{id: int, telefono: string, tipo: string, datos: array<string, mixed>, creado: string}>
     */
    public function eventsAfter(array $phoneNumberIds, int $afterId, array $types, int $limit): array
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        return array_values(array_map(fn ($row): array => [
            'id' => (int) $row->id,
            'telefono' => (string) $row->telefono,
            'tipo' => (string) $row->tipo,
            'datos' => (array) json_decode((string) $row->datos, true),
            'creado' => (string) $row->creado,
        ], $this->db()->select('
            SELECT id, telefono, tipo, datos, creado
              FROM eventos
             WHERE phone_number_id = ANY(CAST(? AS text[])) AND id > ? AND tipo = ANY(CAST(? AS text[]))
             ORDER BY id
             LIMIT ?
        ', [$this->pgArray($phoneNumberIds), $afterId, $this->pgArray($types), $limit])));
    }

    /**
     * Actions: handovers (from the memory) and the events of ACTION_EVENTS,
     * most recent first.
     *
     * @param  list<string>  $phoneNumberIds
     * @param  array{type?: string|null, telefono?: string|null, since?: CarbonImmutable|null}  $filters
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    public function actions(array $phoneNumberIds, array $filters, int $limit, int $offset): array
    {
        if ($phoneNumberIds === []) {
            return ['total' => 0, 'rows' => []];
        }

        $marker = self::HANDOVER_MARKER;
        $likeMarker = $this->escapeLike($marker);
        $pids = $this->pgArray($phoneNumberIds);

        $sql = "
            SELECT a.*, c.nombre,
                   (SELECT min(x.id) FROM n8n_chat_histories x WHERE x.session_id = a.pid || ':' || a.telefono) AS conversacion_id
              FROM (
                    SELECT 'derivacion' AS tipo,
                           split_part(h.session_id, ':', 1) AS pid,
                           split_part(h.session_id, ':', 2) AS telefono,
                           jsonb_build_object('resumen', btrim(split_part(".self::TEXT.", '{$marker}', 2))) AS datos,
                           h.creado
                      FROM n8n_chat_histories h
                     WHERE split_part(h.session_id, ':', 1) = ANY(CAST(? AS text[]))
                       AND h.message->>'type' = 'ai'
                       AND ".self::TEXT." LIKE '%{$likeMarker}%'
                    UNION ALL
                    SELECT e.tipo, e.phone_number_id, e.telefono, e.datos, e.creado
                      FROM eventos e
                     WHERE e.phone_number_id = ANY(CAST(? AS text[]))
                       AND e.tipo = ANY(CAST(? AS text[]))
                   ) a
              LEFT JOIN contactos c ON c.phone_number_id = a.pid AND c.telefono = a.telefono
        ";
        $bindings = [$pids, $pids, $this->pgArray(self::ACTION_EVENTS)];
        $where = [];

        if (($filters['type'] ?? null) !== null) {
            $where[] = 'a.tipo = ?';
            $bindings[] = $filters['type'];
        }

        if (($filters['telefono'] ?? null) !== null) {
            $where[] = 'a.telefono = ?';
            $bindings[] = $filters['telefono'];
        }

        if (($filters['since'] ?? null) instanceof CarbonImmutable) {
            $where[] = 'a.creado >= ?';
            $bindings[] = $filters['since']->toIso8601String();
        }

        $sql .= $where === [] ? '' : ' WHERE '.implode(' AND ', $where);

        $total = (int) $this->db()->scalar("SELECT count(*) FROM ({$sql}) q", $bindings);
        $rows = $this->db()->select("{$sql} ORDER BY a.creado DESC LIMIT {$limit} OFFSET {$offset}", $bindings);

        return ['total' => $total, 'rows' => array_values(array_map(function ($row): array {
            $row = (array) $row;
            $row['datos'] = json_decode((string) $row['datos'], true) ?: [];

            return $row;
        }, $rows))];
    }

    /**
     * Statistics of [from, to) in the tenant's time zone.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array{
     *     totals: array{conversations: int, new_contacts: int, received: int, replies: int, handovers: int, handed_over_conversations: int, outside_hours: int, avg_delay_ms: float|null, failed_alerts: int},
     *     daily: list<array{date: string, conversations: int, received: int, handovers: int}>,
     *     heatmap: list<array{weekday: int, hour: int, count: int}>
     * }
     */
    public function stats(array $phoneNumberIds, CarbonImmutable $from, CarbonImmutable $to, string $timezone, BusinessHours $hours): array
    {
        $empty = ['conversations' => 0, 'new_contacts' => 0, 'received' => 0, 'replies' => 0, 'handovers' => 0, 'handed_over_conversations' => 0, 'outside_hours' => 0, 'avg_delay_ms' => null, 'failed_alerts' => 0];

        if ($phoneNumberIds === []) {
            return ['totals' => $empty, 'daily' => [], 'heatmap' => []];
        }

        $marker = $this->escapeLike(self::HANDOVER_MARKER);
        $params = 'WITH p AS (SELECT CAST(? AS text[]) AS pids, CAST(? AS timestamptz) AS desde, CAST(? AS timestamptz) AS hasta, CAST(? AS text) AS tz)';
        $bindings = [$this->pgArray($phoneNumberIds), $from->toIso8601String(), $to->toIso8601String(), $timezone];
        $messages = "
            , m AS (
                SELECT h.session_id, h.message->>'type' AS tipo, ".self::TEXT." AS texto, h.creado,
                       (h.creado AT TIME ZONE p.tz) AS local
                  FROM n8n_chat_histories h, p
                 WHERE split_part(h.session_id, ':', 1) = ANY(p.pids)
                   AND h.creado >= p.desde AND h.creado < p.hasta
                   AND ".self::NOT_BROADCAST.'
            )';

        $totals = (array) $this->db()->selectOne("{$params}{$messages}
            SELECT count(DISTINCT session_id) AS conversations,
                   count(*) FILTER (WHERE tipo = 'human') AS received,
                   count(*) FILTER (WHERE tipo = 'ai') AS replies,
                   count(*) FILTER (WHERE tipo = 'ai' AND texto LIKE '%{$marker}%') AS handovers,
                   count(DISTINCT session_id) FILTER (WHERE tipo = 'ai' AND texto LIKE '%{$marker}%') AS handed_over_conversations,
                   count(*) FILTER (WHERE tipo = 'human' AND NOT (
                       extract(isodow FROM local) = ANY(CAST(? AS int[]))
                       AND local::time >= CAST(? AS time) AND local::time < CAST(? AS time)
                   )) AS outside_hours
              FROM m
        ", [...$bindings, '{'.implode(',', $hours->days).'}', $hours->start, $hours->end]);

        $newContacts = (int) $this->db()->scalar("{$params}
            SELECT count(*) FROM (
                SELECT min(h.creado) AS primero
                  FROM n8n_chat_histories h, p
                 WHERE split_part(h.session_id, ':', 1) = ANY(p.pids)
                 GROUP BY h.session_id
            ) s, p
             WHERE s.primero >= p.desde AND s.primero < p.hasta
        ", $bindings);

        $events = (array) $this->db()->selectOne("{$params}
            SELECT avg((e.datos->>'demora_ms')::numeric) FILTER (WHERE e.tipo = 'respuesta') AS avg_delay_ms,
                   count(*) FILTER (WHERE e.tipo IN ('aviso_email', 'aviso_whatsapp') AND (e.datos->>'ok') = 'false') AS failed_alerts
              FROM eventos e, p
             WHERE e.phone_number_id = ANY(p.pids) AND e.creado >= p.desde AND e.creado < p.hasta
        ", $bindings);

        $daily = $this->db()->select("{$params}{$messages}
            SELECT CAST(local AS date)::text AS date,
                   count(DISTINCT session_id) AS conversations,
                   count(*) FILTER (WHERE tipo = 'human') AS received,
                   count(*) FILTER (WHERE tipo = 'ai' AND texto LIKE '%{$marker}%') AS handovers
              FROM m GROUP BY 1 ORDER BY 1
        ", $bindings);

        $heatmap = $this->db()->select("{$params}{$messages}
            SELECT extract(isodow FROM local)::int AS weekday, extract(hour FROM local)::int AS hour, count(*) AS count
              FROM m WHERE tipo = 'human' GROUP BY 1, 2
        ", $bindings);

        return [
            'totals' => [
                'conversations' => (int) $totals['conversations'],
                'new_contacts' => $newContacts,
                'received' => (int) $totals['received'],
                'replies' => (int) $totals['replies'],
                'handovers' => (int) $totals['handovers'],
                'handed_over_conversations' => (int) $totals['handed_over_conversations'],
                'outside_hours' => (int) $totals['outside_hours'],
                'avg_delay_ms' => $events['avg_delay_ms'] === null ? null : (float) $events['avg_delay_ms'],
                'failed_alerts' => (int) $events['failed_alerts'],
            ],
            'daily' => array_values(array_map(fn ($r) => ['date' => (string) $r->date, 'conversations' => (int) $r->conversations, 'received' => (int) $r->received, 'handovers' => (int) $r->handovers], $daily)),
            'heatmap' => array_values(array_map(fn ($r) => ['weekday' => (int) $r->weekday, 'hour' => (int) $r->hour, 'count' => (int) $r->count], $heatmap)),
        ];
    }

    /**
     * Contacts whose first message ever falls in the period.
     *
     * @param  list<string>  $phoneNumberIds
     * @return list<array{telefono: string, primero: string}> each with the time of that first message
     */
    public function newContacts(array $phoneNumberIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        $rows = $this->db()->select("
            SELECT split_part(h.session_id, ':', 2) AS telefono, min(h.creado) AS primero
              FROM n8n_chat_histories h
             WHERE split_part(h.session_id, ':', 1) = ANY(CAST(? AS text[]))
             GROUP BY h.session_id
            HAVING min(h.creado) >= ? AND min(h.creado) < ?
        ", [$this->pgArray($phoneNumberIds), $from->toIso8601String(), $to->toIso8601String()]);

        return array_values(array_map(fn ($row): array => ['telefono' => (string) $row->telefono, 'primero' => (string) $row->primero], $rows));
    }

    /**
     * Conversations of the last week whose last message is the contact's and
     * has been waiting for more than 15 minutes.
     *
     * @param  list<string>  $phoneNumberIds
     */
    public function unanswered(array $phoneNumberIds): int
    {
        if ($phoneNumberIds === []) {
            return 0;
        }

        return (int) $this->db()->scalar("
            SELECT count(*)
              FROM (SELECT DISTINCT ON (h.session_id) h.message->>'type' AS tipo, h.creado
                      FROM n8n_chat_histories h
                     WHERE split_part(h.session_id, ':', 1) = ANY(CAST(? AS text[])) AND h.creado > now() - interval '7 days'
                     ORDER BY h.session_id, h.id DESC) u
             WHERE u.tipo = 'human' AND u.creado < now() - interval '15 minutes'
        ", [$this->pgArray($phoneNumberIds)]);
    }

    /**
     * Contacts the agent assigned to each seller in the period (module "reparto").
     *
     * @param  list<string>  $phoneNumberIds
     * @return array<string, int> seller name => contacts
     */
    public function assignedBySeller(array $phoneNumberIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        $rows = $this->db()->select("
            SELECT datos->>'nombre' AS nombre, count(DISTINCT telefono) AS n
              FROM eventos
             WHERE phone_number_id = ANY(CAST(? AS text[])) AND tipo = 'asignado' AND creado >= ? AND creado < ? AND datos->>'nombre' IS NOT NULL
             GROUP BY 1
        ", [$this->pgArray($phoneNumberIds), $from->toIso8601String(), $to->toIso8601String()]);

        return array_column(array_map(fn ($r) => ['nombre' => (string) $r->nombre, 'n' => (int) $r->n], $rows), 'n', 'nombre');
    }

    /**
     * AI credits consumed in [from, to), per phone number ID (table consumos,
     * written by n8n). Missing IDs consumed nothing.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array<string, float>
     */
    public function creditsUsed(array $phoneNumberIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        $used = [];
        foreach ($this->db()->select('
            SELECT phone_number_id AS pid, sum(creditos) AS creditos
              FROM consumos
             WHERE phone_number_id = ANY(CAST(? AS text[])) AND creado >= ? AND creado < ?
             GROUP BY 1
        ', [$this->pgArray($phoneNumberIds), $from->toIso8601String(), $to->toIso8601String()]) as $row) {
            $used[(string) $row->pid] = (float) $row->creditos;
        }

        return $used;
    }

    /**
     * Messages of [from, to) for export, oldest first.
     *
     * @param  list<string>  $phoneNumberIds
     * @return iterable<object{pid: string, telefono: string, nombre: string|null, tipo: string, texto: string|null, creado: string}>
     */
    public function exportMessages(array $phoneNumberIds, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        return $this->db()->cursor('
            SELECT split_part(h.session_id, \':\', 1) AS pid, split_part(h.session_id, \':\', 2) AS telefono,
                   c.nombre, h.message->>\'type\' AS tipo, '.self::TEXT.' AS texto, h.creado
              FROM n8n_chat_histories h
              LEFT JOIN contactos c ON c.phone_number_id = split_part(h.session_id, \':\', 1) AND c.telefono = split_part(h.session_id, \':\', 2)
             WHERE split_part(h.session_id, \':\', 1) = ANY(CAST(? AS text[]))
               AND h.creado >= ? AND h.creado < ?
             ORDER BY h.creado, h.id
        ', [$this->pgArray($phoneNumberIds), $from->toIso8601String(), $to->toIso8601String()]);
    }

    /**
     * Superadmin health check: last message and failed alerts of the last 24
     * hours, per phone number ID.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array<string, array{last_message: string|null, failed_alerts_24h: int}>
     */
    public function health(array $phoneNumberIds): array
    {
        if ($phoneNumberIds === []) {
            return [];
        }

        $pids = $this->pgArray($phoneNumberIds);
        $lastMessages = [];
        $failed = [];

        foreach ($this->db()->select("
            SELECT split_part(session_id, ':', 1) AS pid, max(creado) AS ultimo
              FROM n8n_chat_histories WHERE split_part(session_id, ':', 1) = ANY(CAST(? AS text[])) GROUP BY 1
        ", [$pids]) as $row) {
            $lastMessages[(string) $row->pid] = (string) $row->ultimo;
        }

        foreach ($this->db()->select("
            SELECT phone_number_id AS pid, count(*) AS fallidos
              FROM eventos
             WHERE phone_number_id = ANY(CAST(? AS text[])) AND creado > now() - interval '24 hours'
               AND tipo IN ('aviso_email', 'aviso_whatsapp') AND (datos->>'ok') = 'false'
             GROUP BY 1
        ", [$pids]) as $row) {
            $failed[(string) $row->pid] = (int) $row->fallidos;
        }

        $result = [];
        foreach ($phoneNumberIds as $id) {
            $result[$id] = ['last_message' => $lastMessages[$id] ?? null, 'failed_alerts_24h' => $failed[$id] ?? 0];
        }

        return $result;
    }

    /**
     * Phone number IDs with conversations that are not registered on any agent.
     *
     * @param  list<string>  $known
     * @return list<array{phone_number_id: string, conversations: int, last_message: string}>
     */
    public function unknownPhoneNumbers(array $known): array
    {
        $rows = $this->db()->select("
            SELECT split_part(session_id, ':', 1) AS pid, count(DISTINCT session_id) AS conversaciones, max(creado) AS ultimo
              FROM n8n_chat_histories
             WHERE NOT (split_part(session_id, ':', 1) = ANY(CAST(? AS text[])))
             GROUP BY 1 ORDER BY 3 DESC
        ", [$this->pgArray($known)]);

        return array_values(array_map(fn ($r) => ['phone_number_id' => (string) $r->pid, 'conversations' => (int) $r->conversaciones, 'last_message' => (string) $r->ultimo], $rows));
    }

    /**
     * Writes a broadcast message into the agent's memory, so the agent has
     * the context when the contact replies and the lead's history shows it.
     * Needs INSERT on n8n_chat_histories for the portal's role.
     */
    public function recordBroadcastMessage(string $phoneNumberId, string $telefono, string $text, int $broadcastId): void
    {
        $this->db()->statement("
            INSERT INTO n8n_chat_histories (session_id, message)
            VALUES (?, jsonb_build_object('type', 'ai', 'content', CAST(? AS text), 'tool_calls', '[]'::jsonb,
                    'additional_kwargs', jsonb_build_object('difusion', CAST(? AS text)),
                    'response_metadata', '{}'::jsonb, 'invalid_tool_calls', '[]'::jsonb))
        ", [$phoneNumberId.':'.$telefono, $text, (string) $broadcastId]);
    }

    /**
     * Delivery statuses Meta reported for the given message IDs (table
     * estados_mensaje, written by n8n's WhatsApp entry workflow).
     *
     * @param  list<string>  $wamids
     * @return list<array{wamid: string, estado: string, momento: string, codigo: int|null, error: string|null}>
     */
    public function messageStatuses(array $wamids): array
    {
        if ($wamids === []) {
            return [];
        }

        $rows = $this->db()->select("
            SELECT wamid, estado, momento, (error->>'code')::int AS codigo,
                   COALESCE(error->'error_data'->>'details', error->>'message', error->>'title') AS error
              FROM estados_mensaje
             WHERE wamid = ANY(CAST(? AS text[]))
        ", [$this->pgArray($wamids)]);

        return array_values(array_map(fn ($r) => [
            'wamid' => (string) $r->wamid,
            'estado' => (string) $r->estado,
            'momento' => (string) $r->momento,
            'codigo' => $r->codigo === null ? null : (int) $r->codigo,
            'error' => $r->error === null ? null : (string) $r->error,
        ], $rows));
    }

    /**
     * First message each contact wrote after the given time, keyed by
     * "phone_number_id:telefono" (the n8n session).
     *
     * @param  array<string, string>  $since  session => ISO time
     * @return array<string, array{texto: string, creado: string}>
     */
    public function firstRepliesAfter(array $since): array
    {
        if ($since === []) {
            return [];
        }

        $rows = $this->db()->select('
            SELECT DISTINCT ON (h.session_id) h.session_id, '.self::TEXT." AS texto, h.creado
              FROM n8n_chat_histories h
              JOIN unnest(CAST(? AS text[]), CAST(? AS timestamptz[])) AS s(session_id, desde) ON s.session_id = h.session_id
             WHERE h.message->>'type' = 'human' AND h.creado > s.desde
             ORDER BY h.session_id, h.creado, h.id
        ", [$this->pgArray(array_keys($since)), $this->pgArray(array_values($since))]);

        $replies = [];
        foreach ($rows as $row) {
            $replies[(string) $row->session_id] = ['texto' => (string) $row->texto, 'creado' => (string) $row->creado];
        }

        return $replies;
    }

    /**
     * @return array{0: string, 1: string|null} text the contact saw, handover summary
     */
    public static function splitHandover(string $reply): array
    {
        $position = strpos($reply, self::HANDOVER_MARKER);

        if ($position === false) {
            return [trim($reply), null];
        }

        return [trim(substr($reply, 0, $position)), trim(substr($reply, $position + strlen(self::HANDOVER_MARKER)))];
    }

    private function db(): ConnectionInterface
    {
        return DB::connection(self::CONNECTION);
    }

    /**
     * @param  list<string>  $values
     */
    private function pgArray(array $values): string
    {
        return '{'.implode(',', array_map(
            fn (string $v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $v).'"',
            $values,
        )).'}';
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
