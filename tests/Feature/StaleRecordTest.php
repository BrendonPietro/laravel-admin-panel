<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Audit\RecordVersion;
use BrendonPietro\AdminPanel\Forms\StaleForm;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Tests\Audit\CreatesInvoices;
use BrendonPietro\AdminPanel\Tests\Audit\Invoice;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\Livewire\InvoiceForm;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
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
            ->assertSee('You changed this record on 03/10/2026 at 14:32, in another tab or device.');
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

    public function test_a_change_to_a_part_blocks_only_the_saves_that_write_it(): void
    {
        $next = Invoice::create(['number' => '2', 'total' => 100]);
        $alone = $this->opened($this->grace);
        $both = $this->opened($this->grace)->set('andNext', true);

        $this->actingAs($this->ada);
        $next->update(['total' => 150]);

        $this->actingAs($this->grace);
        $both->set('total', 300)->call('save')
            ->assertSee('Ada Lovelace changed this record today at 14:32.');
        $this->assertSame([100, 150], [(int) $this->invoice->fresh()->total, (int) $next->fresh()->total]);

        $alone->set('total', 200)->call('save')->assertSet('staleNotice', null);
        $this->assertSame(200, (int) $this->invoice->fresh()->total);
    }

    public function test_a_regular_form_goes_back_with_what_was_typed_and_who_changed_it(): void
    {
        $this->editRoutes();

        $version = $this->versionOn($this->get('forms/invoices/'.$this->invoice->id)->assertOk()->getContent());
        $this->actingAs($this->grace);
        $this->invoice->update(['total' => 200]);
        $this->actingAs($this->ada);

        // Twice: going back doesn't take the newer version.
        foreach ([1, 2] as $attempt) {
            $page = $this->followingRedirects()
                ->put('forms/invoices/'.$this->invoice->id, [...$version, 'total' => 300])
                ->assertOk()
                ->assertSee('Nothing was saved')
                ->assertSee('Grace Hopper changed this record today at 14:32.')
                ->assertSee('kept by hand')
                ->assertSee('href="/forms/invoices/'.$this->invoice->id.'"', false)
                ->assertSee('value="300"', false)
                ->getContent();

            $this->assertSame($version, $this->versionOn($page), "attempt {$attempt}");
        }

        $this->assertSame(200, (int) $this->invoice->fresh()->total);

        $opened = $this->versionOn($this->get('forms/invoices/'.$this->invoice->id)->getContent());
        $this->followingRedirects()->put('forms/invoices/'.$this->invoice->id, [...$opened, 'total' => 300])->assertSee('saved');
        $this->assertSame(300, (int) $this->invoice->fresh()->total);
    }

    public function test_a_regular_form_sent_without_its_version_saves_nothing(): void
    {
        $this->editRoutes();

        $this->put('forms/invoices/'.$this->invoice->id, ['total' => 300])->assertRedirect();

        $this->assertSame(100, (int) $this->invoice->fresh()->total);
    }

    /**
     * An edit form and its update, as a controller would have them.
     */
    private function editRoutes(): void
    {
        $state = fn (int $id) => fn () => Invoice::query()->find($id)?->only(['number', 'total']);

        Route::middleware('web')->get('forms/invoices/{id}', fn (int $id) => Blade::render(
            <<<'BLADE'
                <x-admin-panel::stale-notice :notice="session('admin-panel.stale')" :reload-url="'/forms/invoices/'.$id">
                    <p>kept by hand</p>
                </x-admin-panel::stale-notice>
                <form>
                    <x-admin-panel::record-version :version="$version" />
                    <input name="total" value="{{ old('total', $total) }}">
                </form>
                BLADE,
            ['version' => RecordVersion::open($state($id)), 'id' => $id, 'total' => (int) Invoice::query()->findOrFail($id)->total],
        ));

        Route::middleware('web')->put('forms/invoices/{id}', function (Request $request, int $id) use ($state) {
            $invoice = Invoice::query()->findOrFail($id);
            $saved = RecordVersion::saveIfCurrent(
                fn () => Invoice::query()->lockForUpdate()->find($id),
                StaleForm::version($request)->matches(...),
                $state($id),
                fn () => $invoice->update(['total' => $request->integer('total')]),
                $invoice,
            );

            return $saved === true
                ? 'saved'
                : redirect('forms/invoices/'.$id)->withInput()->with(StaleForm::NOTICE, StaleForm::refuse($request, $invoice, $saved === null));
        });
    }

    /**
     * @return array<string, string> the hidden fields of the form in a page
     */
    private function versionOn(string $page): array
    {
        preg_match_all('/name="(_record_\w+)" value="([^"]*)"/', $page, $fields);

        return array_combine($fields[1], $fields[2]);
    }

    private function opened(User $user): Testable
    {
        $this->actingAs($user);

        return Livewire::test(InvoiceForm::class, ['invoiceId' => $this->invoice->id]);
    }
}
