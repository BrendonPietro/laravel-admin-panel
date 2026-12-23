<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Tests\Audit\CreatesInvoices;
use BrendonPietro\AdminPanel\Tests\Audit\Invoice;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\Livewire\InvoiceForm;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

class StaleRecordTest extends TestCase
{
    use CreatesInvoices;

    private User $ada;

    private User $grace;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        $this->createInvoicesTable();
        $this->travelTo(Carbon::parse('2026-03-10 14:32'));

        $this->ada = $this->createUser();
        $this->grace = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
        $this->actingAs($this->ada);
        $this->invoice = Invoice::create(['number' => '1', 'total' => 100]);
    }

    public function test_a_change_made_meanwhile_is_not_saved_over_and_says_who_and_when(): void
    {
        $grace = $this->opened($this->grace);
        $this->opened($this->ada)->set('total', 200)->call('save')->assertSet('staleNotice', null);

        $this->actingAs($this->grace);
        $grace->set('total', 300)->call('save')
            ->assertSet('total', 300)
            ->assertSee('Nothing was saved')
            ->assertSee('Ada Lovelace changed this record today at 14:32.')
            ->assertSee('Reload (drops what I typed)')
            ->assertSee('See the current version in another tab')
            ->assertDispatched('toast', type: 'error', duration: 10000);

        $this->assertSame(200, (int) $this->invoice->fresh()->total);

        $grace->call('reloadRecord')->assertSet('total', 200)->assertSet('staleNotice', null)
            ->set('total', 300)->call('save')->assertSet('staleNotice', null);
        $this->assertSame(300, (int) $this->invoice->fresh()->total);
    }

    public function test_the_screen_saves_twice_in_a_row_and_a_save_without_changes_blocks_nobody(): void
    {
        $grace = $this->opened($this->grace);
        $this->opened($this->ada)->call('save');

        $this->actingAs($this->grace);
        $grace->set('total', 300)->call('save')->set('total', 400)->call('save')->assertSet('staleNotice', null);

        $this->assertSame(400, (int) $this->invoice->fresh()->total);
    }

    public function test_your_own_change_and_an_older_day_are_said_so(): void
    {
        $first = $this->opened($this->ada);
        $this->opened($this->ada)->set('total', 200)->call('save');
        $this->travel(2)->days();

        $first->set('total', 300)->call('save')
            ->assertSee('You changed this record yourself on 03/10/2026 at 14:32, in another tab or device.');
    }

    public function test_a_save_without_its_own_audit_entry_gets_one(): void
    {
        $grace = $this->opened($this->grace);
        $this->opened($this->ada)->set('quiet', true)->set('total', 200)->call('save');

        $this->assertSame(['updated', (string) $this->ada->id], [
            AuditLog::query()->latest('id')->firstOrFail()->event,
            AuditLog::query()->latest('id')->firstOrFail()->user_id,
        ]);

        $this->actingAs($this->grace);
        $grace->set('total', 300)->call('save')->assertSee('Ada Lovelace changed this record');
    }

    public function test_a_change_nothing_recorded_is_still_refused(): void
    {
        $grace = $this->opened($this->grace);
        app(Auditor::class)->withoutAuditing(fn () => $this->invoice->update(['total' => 200]));

        $this->actingAs($this->grace);
        $grace->set('total', 300)->call('save')->assertSee("the history doesn't say by whom");

        $this->assertSame(200, (int) $this->invoice->fresh()->total);
    }

    public function test_a_deleted_record_is_reported_and_stays_deleted(): void
    {
        $grace = $this->opened($this->grace)->set('total', 300);
        $this->actingAs($this->ada);
        $this->invoice->delete();

        $this->actingAs($this->grace);
        $grace->call('save')->assertDispatched('toast', function (string $event, array $params) {
            return $params['duration'] === 0 && str_contains($params['message'], 'Ada Lovelace deleted this record');
        });

        $this->assertNull(Invoice::query()->find($this->invoice->id));
    }

    private function opened(User $user): Testable
    {
        $this->actingAs($user);

        return Livewire::test(InvoiceForm::class, ['invoiceId' => $this->invoice->id]);
    }
}
