<?php

namespace App\Domain\Broadcasts\Support;

use App\Domain\Broadcasts\Models\BroadcastRecipient;
use Illuminate\Database\Eloquent\Builder;

/**
 * Groups of leads by how they behaved across every broadcast they got, to
 * tag or clean the base: who always reads, who never does, who cannot be
 * reached. A reply counts as read (some contacts hide read receipts).
 */
final class LeadEngagement
{
    public const array KINDS = [
        'always_read' => 'Leyeron todas las difusiones (2 o más)',
        'never_read' => 'Nunca leyeron (2 o más entregadas)',
        'always_failed' => 'Nunca se les pudo entregar',
    ];

    /**
     * IDs of the leads of the group, to use in whereIn().
     *
     * @return Builder<BroadcastRecipient>
     */
    public static function leadIds(string $kind): Builder
    {
        $read = "(status = 'read' OR replied_at IS NOT NULL)";
        $having = match ($kind) {
            'always_read' => "count(*) >= 2 AND bool_and({$read})",
            'never_read' => "count(*) FILTER (WHERE status IN ('delivered', 'read')) >= 2 AND NOT bool_or({$read})",
            'always_failed' => "bool_and(status = 'failed')",
            default => 'false',
        };

        return BroadcastRecipient::query()->select('lead_id')
            ->whereNotNull('lead_id')->where('status', '!=', BroadcastRecipient::PENDING)
            ->groupBy('lead_id')->havingRaw($having);
    }
}
