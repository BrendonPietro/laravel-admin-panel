<?php

namespace BrendonPietro\AdminPanel\Tests\Livewire;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Livewire\Concerns\GuardsStaleRecords;
use BrendonPietro\AdminPanel\Tests\Audit\Invoice;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A form that edits an invoice's total; "quiet" saves without an audit entry,
 * "andNext" gives the later invoices the same total.
 */
class InvoiceForm extends Component
{
    use GuardsStaleRecords;

    #[Locked]
    public int $invoiceId;

    public int $total = 0;

    public bool $quiet = false;

    public bool $andNext = false;

    public function mount(int $invoiceId): void
    {
        $this->invoiceId = $invoiceId;
        $this->openRecord();
        $this->total = (int) Invoice::query()->findOrFail($invoiceId)->total;
    }

    public function save(): void
    {
        if ($this->refusesStaleRecord()) {
            return;
        }

        $write = function (): void {
            Invoice::query()->findOrFail($this->invoiceId)->update(['total' => $this->total]);

            foreach ($this->andNext ? $this->partRecords() : [] as $next) {
                $next->update(['total' => $this->total]);
            }
        };
        $saved = $this->saveUnlessStale(
            fn () => Invoice::query()->lockForUpdate()->find($this->invoiceId),
            fn () => $this->quiet ? app(Auditor::class)->withoutAuditing($write) : $write(),
        );

        if ($saved) {
            $this->openRecord();
        }
    }

    public function reloadRecord(): void
    {
        $this->openRecord();
        $this->total = (int) Invoice::query()->findOrFail($this->invoiceId)->total;
    }

    protected function recordState(): ?array
    {
        return Invoice::query()->find($this->invoiceId)?->only(['number', 'total']);
    }

    protected function guardedRecord(): array
    {
        return [(new Invoice)->forceFill(['id' => $this->invoiceId]), null];
    }

    protected function partStates(): array
    {
        return ['next' => Invoice::query()->where('id', '>', $this->invoiceId)->orderBy('id')->pluck('total', 'id')->all()];
    }

    protected function writtenParts(): array
    {
        return $this->andNext ? ['next'] : [];
    }

    protected function partRecords(): array
    {
        return Invoice::query()->where('id', '>', $this->invoiceId)->orderBy('id')->get()->all();
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-admin-panel::stale-notice :notice="$staleNotice" view-url="/invoices" />
                <p>total {{ $total }}</p>
            </div>
            BLADE;
    }
}
