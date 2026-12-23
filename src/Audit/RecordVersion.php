<?php

namespace BrendonPietro\AdminPanel\Audit;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * What a record held when a screen was opened, to refuse a save made over a
 * later change. The Livewire trait GuardsStaleRecords and the regular forms
 * (Forms\StaleForm) are built on it.
 */
final class RecordVersion
{
    /**
     * @param  string  $hash  of what the screen was opened with
     * @param  int  $entry  the last audit entry there was then
     */
    public function __construct(public readonly string $hash, public readonly int $entry) {}

    /**
     * The version there is now. Call before reading the record to fill the
     * screen: a change in between is then reported, not missed.
     *
     * @param  Closure(): (array<array-key, mixed>|null)  $state  what the screen writes; null when the record is gone
     */
    public static function open(Closure $state): self
    {
        $entry = RecordChange::mark();

        return new self(self::hash($state()), $entry);
    }

    /**
     * @param  array<array-key, mixed>|null  $state
     */
    public function matches(?array $state): bool
    {
        return $state !== null && hash_equals(self::hash($state), $this->hash);
    }

    /**
     * @param  array<array-key, mixed>|null  $state
     */
    public static function hash(?array $state): string
    {
        return hash('sha256', (string) json_encode($state));
    }

    /**
     * Runs $save in a transaction that first holds the record and checks it,
     * so that two saves at once don't both pass. $hold must be a locking read
     * (lockForUpdate) and nothing may be read before it in the transaction:
     * MySQL would keep showing what was there at that first read.
     *
     * A change the save made without an audit entry of its own (a photo or a
     * child row, say) gets one, so the next screen can say who made it.
     *
     * @param  Closure(array<array-key, mixed>): bool  $asOpened  whether what is there now is what the screen was opened with
     * @param  Closure(): (array<array-key, mixed>|null)  $state
     * @return ?bool true when saved, false when it changed meanwhile, null when it is gone
     */
    public static function saveIfCurrent(Closure $hold, Closure $asOpened, Closure $state, Closure $save, Model|string $record, ?string $label = null): ?bool
    {
        return DB::transaction(function () use ($hold, $asOpened, $state, $save, $record, $label): ?bool {
            $hold();
            $before = $state();

            if ($before === null) {
                return null;
            }

            if (! $asOpened($before)) {
                return false;
            }

            $mark = RecordChange::mark();
            $save();

            if ($record instanceof Model && RecordChange::since($mark, $record, $label)->log === null) {
                $after = $state();

                if ($after !== null && self::hash($after) !== self::hash($before)) {
                    app(Auditor::class)->record('updated', $record->newQuery()->findOrFail($record->getKey()));
                }
            }

            return true;
        });
    }
}
