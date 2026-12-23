<?php

namespace BrendonPietro\AdminPanel\Audit;

use BackedEnum;
use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\AuditLog;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use JsonSerializable;
use Livewire\Livewire;
use Stringable;
use Symfony\Component\HttpFoundation\IpUtils;
use UnitEnum;

/**
 * Writes audit log entries: who (the signed-in user, a visitor or the
 * system), what, to which record, and from where (IP, user agent, URL).
 */
class Auditor
{
    protected bool $paused = false;

    public function __construct(protected AuditRegistry $registry) {}

    public function enabled(): bool
    {
        return ! $this->paused && (bool) config('admin-panel.audit.enabled', true);
    }

    /**
     * Runs the callback without writing to the audit log (seeders, imports…).
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function withoutAuditing(Closure $callback): mixed
    {
        $paused = $this->paused;
        $this->paused = true;

        try {
            return $callback();
        } finally {
            $this->paused = $paused;
        }
    }

    /**
     * @param  array<string, mixed>  $old  Values before the change.
     * @param  array<string, mixed>  $new  Values after the change.
     * @param  array<string, mixed>  $properties  Anything else worth keeping.
     * @param  Authenticatable|null  $actor  Who did it; default: the signed-in panel user.
     * @param  string|null  $type  The record type when there is no model (e.g. settings).
     * @param  string|null  $label  The record title; default: from the model.
     * @param  array<string, mixed>  $origin  Where it came from, when that isn't the current request (a queued job).
     */
    public function record(
        string $event,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        array $properties = [],
        ?Authenticatable $actor = null,
        ?string $type = null,
        ?string $label = null,
        array $origin = [],
    ): ?AuditLog {
        if (! $this->enabled()) {
            return null;
        }

        $actor ??= AdminPanel::user();
        $request = $this->request();

        $entry = [
            'event' => $event,
            'auditable_type' => $type ?? $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey() === null ? null : (string) $subject->getKey(),
            'auditable_label' => $label ?? ($subject ? $this->registry->describe($subject) : null),
            'actor_type' => $actor ? AuditLog::ACTOR_USER : ($request || $origin !== [] ? AuditLog::ACTOR_GUEST : AuditLog::ACTOR_SYSTEM),
            'user_id' => $actor ? (string) $actor->getAuthIdentifier() : null,
            'user_name' => $actor ? $this->actorName($actor) : null,
            'old_values' => $old === [] ? null : $this->normalize($old),
            'new_values' => $new === [] ? null : $this->normalize($new),
            'properties' => $properties === [] ? null : $this->normalize($properties),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 1000) : null,
            'url' => $request ? $this->url($request) : null,
            'created_at' => now(),
            ...$origin,
        ];

        // "Where from", without the exact address.
        if ($entry['ip_address'] !== null && AccountSecurity::enabled() && config('admin-panel.account_security.anonymize_ip', true)) {
            $entry['ip_address'] = IpUtils::anonymize($entry['ip_address']);
        }

        return AuditLog::query()->create($entry);
    }

    /**
     * The current web request, or null for commands, jobs and other work
     * with no visitor (they are logged as "system").
     */
    public function request(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = app('request');

        return $request instanceof Request && $request->hasSession() ? $request : null;
    }

    protected function url(Request $request): string
    {
        // Livewire requests: the page the user was on, not the update endpoint.
        $url = class_exists(Livewire::class) && Livewire::isLivewireRequest() ? Livewire::originalUrl() : $request->fullUrl();

        return mb_substr((string) $url, 0, 2000);
    }

    protected function actorName(Authenticatable $actor): ?string
    {
        foreach (['name', 'email'] as $attribute) {
            $value = $actor instanceof Model ? $actor->getAttribute($attribute) : ($actor->{$attribute} ?? null);

            if (is_scalar($value) && $value !== '') {
                return mb_substr((string) $value, 0, 255);
            }
        }

        return null;
    }

    /**
     * Turns values into plain JSON data: dates as "Y-m-d H:i:s", enums as their value.
     */
    public function normalize(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map(fn ($item) => $this->normalize($item), $value),
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof Arrayable => $this->normalize($value->toArray()),
            $value instanceof JsonSerializable => $this->normalize($value->jsonSerialize()),
            $value instanceof Stringable => (string) $value,
            is_object($value) => get_class($value),
            default => $value,
        };
    }
}
