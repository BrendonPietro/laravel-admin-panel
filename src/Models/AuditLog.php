<?php

namespace BrendonPietro\AdminPanel\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One entry of the audit log: who did what to which record, and when.
 *
 * @property string $event
 * @property string|null $auditable_type
 * @property string|null $auditable_id
 * @property string|null $auditable_label
 * @property string $actor_type user | guest | system
 * @property string|null $user_id
 * @property string|null $user_name
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property array<string, mixed>|null $properties
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $url
 * @property Carbon $created_at
 */
class AuditLog extends Model
{
    public const ACTOR_USER = 'user';

    public const ACTOR_GUEST = 'guest';

    public const ACTOR_SYSTEM = 'system';

    /** auditable_type of the settings changes. */
    public const SETTINGS = 'admin-panel.settings';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<AuditLog>  $query
     */
    public function scopeOlderThan(Builder $query, int $days): void
    {
        $query->where('created_at', '<', now()->subDays($days));
    }
}
