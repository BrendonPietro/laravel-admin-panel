<?php

namespace BrendonPietro\AdminPanel\Settings;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reads and writes settings. All stored values are cached together (one
 * cache entry per version, a new version on every write); every change goes to
 * the audit log.
 *
 *     settings('store.whatsapp');
 *     settings()->set('store.whatsapp', '+55 19 99999-0000');
 */
class SettingsRepository
{
    /** Prefix of the cache entries: one per version of the values. */
    public const CACHE_KEY = 'admin-panel.settings';

    protected const VERSION_KEY = 'admin-panel.settings.version';

    /** @var array<string, mixed>|null */
    protected ?array $values = null;

    public function __construct(protected SettingsRegistry $registry, protected Auditor $auditor) {}

    /**
     * The value with its declared type; the declared default (or $default) when nothing was saved.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $definition = $this->registry->find($key);
        $stored = $this->stored();

        if (! array_key_exists($key, $stored)) {
            $fallback = $definition?->getDefault() ?? $default;

            return $definition ? $definition->cast($fallback) : $fallback;
        }

        return $definition ? $definition->cast($stored[$key]) : $stored[$key];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->stored());
    }

    /**
     * The stored value (cents, grams, "Y-m-d", arrays…) or the declared default.
     */
    public function raw(string $key): mixed
    {
        $stored = $this->stored();

        return array_key_exists($key, $stored) ? $stored[$key] : $this->registry->find($key)?->getDefault();
    }

    public function set(string $key, mixed $value): void
    {
        $this->setMany([$key => $value]);
    }

    /**
     * Saves several values at once (one audit log entry for all the changes).
     *
     * @param  array<string, mixed>  $values  key => value
     */
    public function setMany(array $values): void
    {
        $old = [];
        $new = [];

        foreach ($values as $key => $value) {
            $definition = $this->registry->find($key);
            $value = $definition ? $definition->toStored($value) : $this->auditor->normalize($value);
            $before = $this->raw($key);

            if ($this->has($key) && $before === $value) {
                continue;
            }

            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);

            if ($before !== $value) {
                $old[$key] = $before;
                $new[$key] = $value;
            }
        }

        $this->flush();

        if ($new !== []) {
            $this->auditor->record('settings_updated', old: $old, new: $new, type: AuditLog::SETTINGS, label: $this->groupLabels(array_keys($new)));
        }
    }

    /**
     * Forgets the cached values (after changing the table directly).
     *
     * Inside a transaction, again when it ends: until the commit another request
     * still reads the old values, and may cache them under the version just
     * made; after a rollback, this one may have cached what was never saved.
     */
    public function flush(): void
    {
        $this->newVersion();

        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => $this->newVersion());
            DB::afterRollBack(fn () => $this->newVersion());
        }
    }

    /**
     * @return array<string, mixed> key => stored value
     */
    public function stored(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        try {
            // A day: entries of old versions, never read again, expire by themselves.
            return $this->values = Cache::remember($this->cacheKey(), now()->addDay(), fn () => Setting::query()->pluck('value', 'key')->all());
        } catch (QueryException) {
            // No settings table yet (e.g. before the migrations ran).
            return [];
        }
    }

    /**
     * Where the current version of the values is cached.
     */
    public function cacheKey(): string
    {
        $version = Cache::get(self::VERSION_KEY);

        if ($version === null) {
            // Parallel first requests agree on one version: add() only writes
            // when no other request did, the rest read the winner's.
            $candidate = Str::random(12);
            Cache::add(self::VERSION_KEY, $candidate, now()->addYear());
            $version = Cache::get(self::VERSION_KEY) ?? $candidate;
        }

        return self::CACHE_KEY.'.'.$version;
    }

    protected function newVersion(): void
    {
        $this->values = null;

        Cache::forever(self::VERSION_KEY, Str::random(12));
    }

    /**
     * @param  list<string>  $keys
     */
    protected function groupLabels(array $keys): ?string
    {
        $groups = $this->registry->groups();
        $labels = [];

        foreach ($keys as $key) {
            $group = explode('.', $key, 2)[0];
            $labels[$group] = isset($groups[$group]) ? $groups[$group]->label() : $group;
        }

        return mb_substr(implode(', ', $labels), 0, 255);
    }
}
