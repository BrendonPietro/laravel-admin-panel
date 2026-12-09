<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Audit\AuditRegistry;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Livewire\Audit\AuditLogsTable;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Tests\Audit\CreatesInvoices;
use BrendonPietro\AdminPanel\Tests\Audit\Invoice;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Orchestra\Testbench\Attributes\DefineEnvironment;

class AuditScreenTest extends TestCase
{
    use CreatesInvoices;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        $this->createInvoicesTable();

        $this->admin = $this->createUser();
        $this->admin->syncRoles([$this->createRole('Owner', superAdmin: true)]);
    }

    protected function keepThirtyDays($app): void
    {
        $app['config']->set('admin-panel.audit.retention_days', 30);
    }

    protected function keepForever($app): void
    {
        $app['config']->set('admin-panel.audit.retention_days', null);
    }

    /**
     * Keys of the entries the table shows with its current filters, in order.
     *
     * @return list<int>
     */
    private function matching($component): array
    {
        $table = $component->instance();
        $query = (fn () => $this->filteredQuery())->call($table);

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function auditor(): User
    {
        $user = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
        $user->syncRoles([$this->createRole('Auditors', ['audit.view'])]);

        return $user;
    }

    public function test_audit_screen_needs_its_permission(): void
    {
        $this->actingAs($this->createUser(['email' => 'nobody@example.com']));

        $this->get('/admin/audit')->assertForbidden();
        $this->get('/admin/audit/'.AuditLog::query()->value('id'))->assertForbidden();

        $this->actingAs($this->auditor());
        $this->get('/admin/audit')->assertOk();
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_audit_screen_is_in_the_access_menu(): void
    {
        $this->app->setLocale('pt_BR');

        $this->actingAs($this->auditor())->get('/admin/audit')
            ->assertOk()
            ->assertSee('<title>Auditoria · Acme Admin</title>', false)
            ->assertSee('href="'.route('admin-panel.audit.index').'"', false)
            ->assertDontSee('href="'.route('admin-panel.users.index').'"', false);
    }

    public function test_entries_are_listed_newest_first_with_readable_texts(): void
    {
        $this->app->setLocale('pt_BR');
        Carbon::setTestNow('2026-12-01 10:00:00');
        Invoice::query()->create(['number' => 'INV-1']);
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->actingAs($this->admin);
        $this->createRole('Editors');
        Carbon::setTestNow();

        Livewire::test(AuditLogsTable::class)
            ->assertSeeInOrder(['Ada Lovelace', 'Criado', 'Perfil · Editors', 'Sistema', 'Criado', 'Invoice'])
            ->assertSee('02/12/2026');
    }

    public function test_entries_of_the_same_second_are_listed_newest_first(): void
    {
        AuditLog::query()->delete();
        Carbon::setTestNow('2026-12-03 10:00:00');
        AdminPanel::audit('first.event');
        AdminPanel::audit('second.event');
        AdminPanel::audit('third.event');
        Carbon::setTestNow();

        Livewire::test(AuditLogsTable::class)->assertSeeInOrder(['third.event', 'second.event', 'first.event']);
    }

    public function test_entries_are_filtered_by_user_type_event_and_period(): void
    {
        Carbon::setTestNow('2026-11-10 09:00:00');
        Invoice::query()->create(['number' => 'INV-OLD']);

        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->actingAs($this->admin);
        $invoice = Invoice::query()->create(['number' => 'INV-NEW']);
        $invoice->update(['total' => 100]);
        $this->createRole('Editors');
        Carbon::setTestNow();

        $component = Livewire::test(AuditLogsTable::class);

        $component->set('filters.actor', 'user:'.$this->admin->id);
        $this->assertEqualsCanonicalizing(
            AuditLog::query()->where('user_id', (string) $this->admin->id)->pluck('id')->all(),
            $this->matching($component),
        );

        $component->call('clearFilters')->set('filters.actor', AuditLog::ACTOR_SYSTEM);
        $this->assertEqualsCanonicalizing(
            AuditLog::query()->where('actor_type', AuditLog::ACTOR_SYSTEM)->pluck('id')->all(),
            $this->matching($component),
        );

        $component->call('clearFilters')->set('filters.type', Invoice::class);
        $this->assertCount(3, $this->matching($component));

        $component->call('clearFilters')->set('filters.event', 'updated');
        $this->assertCount(AuditLog::query()->where('event', 'updated')->count(), $this->matching($component));

        $component->call('clearFilters')->set('filters.created_at', ['from' => '2026-11-01', 'until' => '2026-11-30']);
        $this->assertSame([AuditLog::query()->where('auditable_label', null)->where('event', 'created')->oldest('id')->value('id')], $this->matching($component));

        $component->call('clearFilters')->set('filters.type', Invoice::class)->set('filters.event', 'created');
        $this->assertCount(2, $this->matching($component));

        // Options outside the list are ignored.
        $component->call('clearFilters')->set('filters.actor', 'user:999')->assertSet('filters', []);
    }

    public function test_details_show_each_field_before_and_after(): void
    {
        $this->app->setLocale('pt_BR');
        AdminPanel::auditing(fn (AuditRegistry $audit) => $audit->model(Invoice::class, 'Faturas')->field('total', 'Valor', 'money'));

        $this->actingAs($this->admin);
        $invoice = Invoice::query()->create(['number' => 'INV-1', 'total' => 1000]);
        $invoice->update(['total' => 2550, 'number' => 'INV-1A']);
        $log = AuditLog::query()->where('event', 'updated')->latest('id')->firstOrFail();

        $this->get('/admin/audit/'.$log->id)
            ->assertOk()
            ->assertSee('Registro de auditoria')
            ->assertSee('Alterado')
            ->assertSee('Ada Lovelace')
            ->assertSee('Faturas')
            ->assertSeeInOrder(['Campo', 'Antes', 'Depois'])
            ->assertSeeInOrder(['Valor', '$ 10,00', '$ 25,50'])
            ->assertSeeInOrder(['Number', 'INV-1', 'INV-1A'])
            ->assertSee('href="'.route('admin-panel.audit.index').'"', false);

        $this->get('/admin/audit/999999')->assertNotFound();
    }

    public function test_details_show_added_and_removed_roles(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->admin);
        $user = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
        $user->syncRoles([$this->createRole('Editors')]);
        $user->syncRoles([$this->createRole('Sales')]);
        $log = AuditLog::query()->where('event', 'updated')->where('auditable_id', (string) $user->id)->latest('id')->firstOrFail();

        $this->get('/admin/audit/'.$log->id)
            ->assertOk()
            ->assertSee('Usuário · Grace Hopper')
            ->assertSeeInOrder(['Perfis', 'Editors', 'Adicionado:', 'Sales', 'Removido:', 'Editors']);
    }

    #[DefineEnvironment('keepThirtyDays')]
    public function test_old_entries_are_pruned_by_the_command(): void
    {
        AuditLog::query()->delete();

        Carbon::setTestNow(now()->subDays(40));
        AdminPanel::audit('old.event');
        Carbon::setTestNow(now()->addDays(20));
        AdminPanel::audit('recent.event');
        Carbon::setTestNow();

        $this->artisan('admin-panel:audit-prune')
            ->expectsOutputToContain('Deleted 1 audit log entry older than 30 days.')
            ->assertSuccessful();

        $this->assertSame(['recent.event'], AuditLog::query()->pluck('event')->all());

        $this->artisan('admin-panel:audit-prune', ['--days' => 5])->assertSuccessful();
        $this->assertSame(0, AuditLog::query()->count());
    }

    #[DefineEnvironment('keepForever')]
    public function test_pruning_can_be_turned_off(): void
    {
        AuditLog::query()->delete();

        Carbon::setTestNow(now()->subYears(5));
        AdminPanel::audit('old.event');
        Carbon::setTestNow();

        $this->artisan('admin-panel:audit-prune')->expectsOutputToContain('retention is off')->assertSuccessful();
        $this->assertSame(1, AuditLog::query()->count());
    }
}
