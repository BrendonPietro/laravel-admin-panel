<?php

namespace BrendonPietro\AdminPanel\Livewire\Concerns;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Audit\RecordChange;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A screen that edits a record refuses to save over a change made after it
 * was opened: it says who made it and when, keeps what was typed and offers
 * to reload.
 *
 *     use GuardsStaleRecords;
 *
 *     public function mount(int $productId): void
 *     {
 *         $this->productId = $productId;
 *         $this->openRecord();                  // before filling the form
 *         $this->name = Product::query()->findOrFail($productId)->name;
 *     }
 *
 *     public function save(): void
 *     {
 *         if ($this->refusesStaleRecord()) {    // before validating
 *             return;
 *         }
 *
 *         $this->validate([...]);
 *
 *         $saved = $this->saveUnlessStale(
 *             hold: fn () => Product::query()->lockForUpdate()->find($this->productId),
 *             save: fn () => ...,
 *         );
 *     }
 *
 *     protected function recordState(): ?array
 *     {
 *         return Product::query()->find($this->productId)?->only('name');
 *     }
 *
 *     protected function guardedRecord(): array
 *     {
 *         return [(new Product)->forceFill(['id' => $this->productId]), null];
 *     }
 *
 *     public function reloadRecord(): void
 *     {
 *         $this->redirectRoute('products.edit', $this->productId);
 *     }
 *
 * and, in the view: <x-admin-panel::stale-notice :notice="$staleNotice" />
 *
 * @mixin Component
 */
trait GuardsStaleRecords
{
    use ShowsStaleNotice;

    /** A hash of what the screen was opened with. */
    #[Locked]
    public string $openedState = '';

    /** The last audit entry there was then. */
    #[Locked]
    public int $openedAtEntry = 0;

    /**
     * What the record holds now, as this screen writes it (columns and child
     * rows, straight from the database); null when it no longer exists.
     *
     * @return array<array-key, mixed>|null
     */
    abstract protected function recordState(): ?array;

    /**
     * How the audit log knows the record: a model (only its type and key are
     * used) or a type, and the label when the type has no key.
     *
     * @return array{0: Model|string, 1: ?string}
     */
    abstract protected function guardedRecord(): array;

    /**
     * Remembers what is saved now. Call before reading the record to fill the
     * screen: a change in between is then reported, not missed.
     */
    protected function openRecord(): void
    {
        $this->openedAtEntry = RecordChange::mark();
        $this->openedState = self::stateHash($this->recordState());
        $this->staleNotice = null;
    }

    /**
     * True, and the screen says why, when the record changed since it was
     * opened. A quick look before validating; saveUnlessStale() is the one that
     * holds.
     */
    protected function refusesStaleRecord(): bool
    {
        $state = $this->recordState();

        if ($state !== null && self::stateHash($state) === $this->openedState) {
            return false;
        }

        $this->refuseStaleRecord($state === null);

        return true;
    }

    /**
     * Runs $save in a transaction that first holds the record and checks it,
     * so that two saves at once don't both pass. $hold must be a locking read
     * (lockForUpdate) and nothing may be read before it in the transaction:
     * MySQL would keep showing what was there at that first read.
     *
     * A change the save made without an audit entry of its own (a photo, say)
     * gets one, so the next screen can say who made it.
     *
     * @return bool false when the save was refused
     */
    protected function saveUnlessStale(Closure $hold, Closure $save): bool
    {
        $gone = false;

        $saved = DB::transaction(function () use ($hold, $save, &$gone): bool {
            $hold();
            $state = $this->recordState();

            if ($state === null || self::stateHash($state) !== $this->openedState) {
                $gone = $state === null;

                return false;
            }

            $mark = RecordChange::mark();
            $save();
            $this->auditUnrecordedChange($mark);

            return true;
        });

        if (! $saved) {
            $this->refuseStaleRecord($gone);
        }

        return $saved;
    }

    private function auditUnrecordedChange(int $mark): void
    {
        [$record, $label] = $this->guardedRecord();

        if (! $record instanceof Model || RecordChange::since($mark, $record, $label)->log !== null) {
            return;
        }

        $state = $this->recordState();

        if ($state !== null && self::stateHash($state) !== $this->openedState) {
            app(Auditor::class)->record('updated', $record->newQuery()->findOrFail($record->getKey()));
        }
    }

    private function refuseStaleRecord(bool $gone): void
    {
        [$record, $label] = $this->guardedRecord();

        $this->showStaleNotice([RecordChange::since($this->openedAtEntry, $record, $label)->sentence()], $gone);
    }

    /**
     * @param  array<array-key, mixed>|null  $state
     */
    private static function stateHash(?array $state): string
    {
        return hash('sha256', (string) json_encode($state));
    }
}
