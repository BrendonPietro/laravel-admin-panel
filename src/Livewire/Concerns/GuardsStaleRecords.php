<?php

namespace BrendonPietro\AdminPanel\Livewire\Concerns;

use BrendonPietro\AdminPanel\Audit\RecordChange;
use BrendonPietro\AdminPanel\Audit\RecordVersion;
use Closure;
use Illuminate\Database\Eloquent\Model;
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
 * A screen where some saves write more than others (the record alone, or the
 * record and the ones that follow it) names that in partStates() and says in
 * writtenParts() which the save being made writes: a change to a part the save
 * does not write doesn't block it.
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

    /** @var array<string, string> the same hash, of each of partStates() */
    #[Locked]
    public array $openedParts = [];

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
     * What only some saves write, by name.
     *
     * @return array<string, array<array-key, mixed>|null>
     */
    protected function partStates(): array
    {
        return [];
    }

    /**
     * Which of partStates() the save being made writes.
     *
     * @return list<string>
     */
    protected function writtenParts(): array
    {
        return [];
    }

    /**
     * Other records whose changes show in those parts, to say who made them.
     *
     * @return list<Model>
     */
    protected function partRecords(): array
    {
        return [];
    }

    /**
     * Remembers what is saved now. Call before reading the record to fill the
     * screen: a change in between is then reported, not missed.
     */
    protected function openRecord(): void
    {
        $version = RecordVersion::open(fn () => $this->recordState());

        $this->openedAtEntry = $version->entry;
        $this->openedState = $version->hash;
        $this->openedParts = array_map(RecordVersion::hash(...), $this->partStates());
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

        if ($state !== null && $this->isAsOpened($state)) {
            return false;
        }

        $this->refuseStaleRecord($state === null);

        return true;
    }

    /**
     * Saves unless the record changed, holding it with $hold: see
     * RecordVersion::saveIfCurrent().
     *
     * @return bool false when the save was refused
     */
    protected function saveUnlessStale(Closure $hold, Closure $save): bool
    {
        [$record, $label] = $this->guardedRecord();

        $saved = RecordVersion::saveIfCurrent($hold, $this->isAsOpened(...), fn () => $this->recordState(), $save, $record, $label);

        if ($saved !== true) {
            $this->refuseStaleRecord($saved === null);
        }

        return $saved === true;
    }

    /**
     * @param  array<array-key, mixed>  $state  what recordState() gives now
     */
    private function isAsOpened(array $state): bool
    {
        if (! (new RecordVersion($this->openedState, $this->openedAtEntry))->matches($state)) {
            return false;
        }

        $written = $this->writtenParts();
        $parts = $written === [] ? [] : $this->partStates();

        foreach ($written as $name) {
            if (RecordVersion::hash($parts[$name] ?? null) !== ($this->openedParts[$name] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function refuseStaleRecord(bool $gone): void
    {
        $subjects = [$this->guardedRecord()];

        foreach ($this->writtenParts() === [] ? [] : $this->partRecords() as $record) {
            $subjects[] = [$record, null];
        }

        $change = RecordChange::latestOf(array_map(fn (array $subject) => RecordChange::since($this->openedAtEntry, ...$subject), $subjects));

        $this->showStaleNotice([$change->sentence()], $gone);
    }
}
