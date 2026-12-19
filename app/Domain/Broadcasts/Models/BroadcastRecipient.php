<?php

namespace App\Domain\Broadcasts\Models;

use App\Domain\Leads\Models\Lead;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One lead of a broadcast and what happened with its message. The status
 * only moves forward (sent, delivered, read) or to failed.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $broadcast_id
 * @property int|null $lead_id
 * @property string $telefono
 * @property string|null $name
 * @property string $status
 * @property string|null $wamid
 * @property int|null $error_code
 * @property string|null $error
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $failed_at
 * @property CarbonImmutable|null $replied_at
 * @property string|null $reply
 * @property string|null $sentiment
 */
#[Fillable(['broadcast_id', 'lead_id', 'telefono', 'name', 'status', 'wamid', 'error_code', 'error', 'sent_at', 'delivered_at', 'read_at', 'failed_at', 'replied_at', 'reply', 'sentiment'])]
class BroadcastRecipient extends Model
{
    use BelongsToTenant;

    public const string PENDING = 'pending';

    public const string SENT = 'sent';

    public const string DELIVERED = 'delivered';

    public const string READ = 'read';

    public const string FAILED = 'failed';

    /** Groups of recipients by result, as the portal filters them. */
    public const array RESULTS = [
        'failed' => 'No se pudo entregar',
        'delivered' => 'Entregado',
        'read' => 'Leído',
        'unread' => 'Entregado sin leer',
        'replied' => 'Respondió',
        'no_reply' => 'Sin respuesta',
        'positive' => 'Respuesta positiva',
        'neutral' => 'Respuesta neutra',
        'negative' => 'Respuesta negativa',
    ];

    protected function casts(): array
    {
        return [
            'error_code' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
            'replied_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Broadcast, $this>
     */
    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * Recipients with the given result (a key of RESULTS). A reply counts as
     * delivered and read: some contacts hide their read receipts.
     *
     * @param  Builder<self>  $query
     */
    public static function applyResult(Builder $query, string $result): void
    {
        match ($result) {
            'failed' => $query->where('status', self::FAILED),
            'delivered' => $query->where(fn (Builder $w) => $w->whereIn('status', [self::DELIVERED, self::READ])->orWhereNotNull('replied_at')),
            'read' => $query->where(fn (Builder $w) => $w->where('status', self::READ)->orWhereNotNull('replied_at')),
            'unread' => $query->where('status', self::DELIVERED)->whereNull('replied_at'),
            'replied' => $query->whereNotNull('replied_at'),
            'no_reply' => $query->whereIn('status', [self::SENT, self::DELIVERED, self::READ])->whereNull('replied_at'),
            'positive', 'neutral', 'negative' => $query->where('sentiment', $result),
            default => $query->whereRaw('false'),
        };
    }
}
