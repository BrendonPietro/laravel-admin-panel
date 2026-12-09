<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Audit\AuditPresenter;
use BrendonPietro\AdminPanel\Audit\AuditRegistry;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Settings\SettingsGroup;
use BrendonPietro\AdminPanel\Settings\SettingsRegistry;
use BrendonPietro\AdminPanel\Tests\Audit\CreatesInvoices;
use BrendonPietro\AdminPanel\Tests\Audit\Invoice;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Hash;
use Orchestra\Testbench\Attributes\DefineEnvironment;

class AuditLogTest extends TestCase
{
    use CreatesInvoices;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        $this->createInvoicesTable();
    }

    protected function disableAudit($app): void
    {
        $app['config']->set('admin-panel.audit.enabled', false);
    }

    private function lastLog(): AuditLog
    {
        return AuditLog::query()->latest('id')->firstOrFail();
    }

    // Model changes ---------------------------------------------------------------------

    public function test_created_models_are_logged_with_their_values(): void
    {
        $invoice = Invoice::query()->create(['number' => 'INV-1', 'total' => 1250, 'paid' => false, 'due_on' => '2026-12-20']);
        $log = $this->lastLog();

        $this->assertSame('created', $log->event);
        $this->assertSame(Invoice::class, $log->auditable_type);
        $this->assertSame((string) $invoice->id, $log->auditable_id);
        $this->assertNull($log->old_values);
        $this->assertSame('INV-1', $log->new_values['number']);
        $this->assertSame(1250, $log->new_values['total']);
        $this->assertFalse($log->new_values['paid']);
        $this->assertSame('2026-12-20 00:00:00', $log->new_values['due_on']);
        $this->assertArrayNotHasKey('created_at', $log->new_values);
        $this->assertTrue($log->auditable->is($invoice));
    }

    public function test_updates_keep_only_the_changed_fields_before_and_after(): void
    {
        $invoice = Invoice::query()->create(['number' => 'INV-1', 'total' => 1250]);

        $invoice->update(['total' => 1500, 'number' => 'INV-1']);
        $log = $this->lastLog();

        $this->assertSame('updated', $log->event);
        $this->assertSame(['total' => 1250], $log->old_values);
        $this->assertSame(['total' => 1500], $log->new_values);
    }

    public function test_saving_without_changes_writes_nothing(): void
    {
        $invoice = Invoice::query()->create(['number' => 'INV-1']);
        $count = AuditLog::query()->count();

        $invoice->update(['number' => 'INV-1']);
        $invoice->touch();

        $this->assertSame($count, AuditLog::query()->count());
    }

    public function test_deleted_and_restored_models_are_logged(): void
    {
        $invoice = Invoice::query()->create(['number' => 'INV-1', 'total' => 990]);

        $invoice->delete();
        $deleted = $this->lastLog();
        $this->assertSame('deleted', $deleted->event);
        $this->assertSame(990, $deleted->old_values['total']);
        $this->assertNull($deleted->new_values);

        $invoice->restore();
        $this->assertSame('restored', $this->lastLog()->event);
        $this->assertSame(3, AuditLog::query()->count());

        $invoice->forceDelete();
        $this->assertSame('deleted', $this->lastLog()->event);
    }

    public function test_sensitive_and_excluded_fields_never_go_to_the_log(): void
    {
        $invoice = Invoice::query()->create(['number' => 'INV-1', 'internal_notes' => 'secret', 'access_token' => 'tok']);
        $this->assertSame(['number'], array_keys($this->lastLog()->new_values));

        $count = AuditLog::query()->count();
        $invoice->update(['internal_notes' => 'other', 'access_token' => 'tok2']);
        $this->assertSame($count, AuditLog::query()->count());

        $user = $this->createUser();
        $created = $this->lastLog();
        $this->assertSame(User::class, $created->auditable_type);
        $this->assertEqualsCanonicalizing(['name', 'email'], array_keys($created->new_values));

        $user->forceFill([
            'password' => Hash::make('another-horse'),
            'remember_token' => 'token',
            'two_factor_secret' => 'secret',
            'two_factor_recovery_codes' => 'codes',
        ])->save();

        foreach (AuditLog::query()->get() as $log) {
            $json = json_encode([$log->old_values, $log->new_values, $log->properties]);
            $this->assertStringNotContainsString('password', $json);
            $this->assertStringNotContainsString('remember_token', $json);
            $this->assertStringNotContainsString('two_factor', $json);
            $this->assertStringNotContainsString('secret', $json);
        }

        $this->assertSame('password_changed', $this->lastLog()->event);
    }

    // Who, where -------------------------------------------------------------------------

    public function test_changes_outside_a_request_are_logged_as_the_system(): void
    {
        Invoice::query()->create(['number' => 'INV-1']);
        $log = $this->lastLog();

        $this->assertSame(AuditLog::ACTOR_SYSTEM, $log->actor_type);
        $this->assertNull($log->user_id);
        $this->assertNull($log->ip_address);
        $this->assertNull($log->url);
        $this->assertSame('Sistema', (function () use ($log) {
            $this->app->setLocale('pt_BR');

            return app(AuditPresenter::class)->actor($log);
        })());
    }

    public function test_changes_by_a_signed_in_user_keep_who_ip_browser_and_url(): void
    {
        $admin = $this->createUser();
        $admin->syncRoles([$this->createRole('Owner', superAdmin: true)]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeader('User-Agent', 'TestBrowser/1.0')
            ->actingAs($admin)
            ->post('/admin/logout');

        $log = AuditLog::query()->where('event', 'logout')->firstOrFail();

        $this->assertSame(AuditLog::ACTOR_USER, $log->actor_type);
        $this->assertSame((string) $admin->id, $log->user_id);
        $this->assertSame('Ada Lovelace', $log->user_name);
        $this->assertSame('203.0.113.9', $log->ip_address);
        $this->assertSame('TestBrowser/1.0', $log->user_agent);
        $this->assertStringEndsWith('/admin/logout', $log->url);
    }

    public function test_the_actor_name_is_kept_after_the_user_is_deleted(): void
    {
        $admin = $this->createUser();
        $this->actingAs($admin);

        AdminPanel::audit('invoice.sent', Invoice::query()->create(['number' => 'INV-1']));
        $admin->delete();

        $log = AuditLog::query()->where('event', 'invoice.sent')->firstOrFail();
        $this->assertSame('Ada Lovelace', app(AuditPresenter::class)->actor($log));
        $this->assertSame('Ada Lovelace', $log->user_name);
    }

    // Relations ------------------------------------------------------------------------

    public function test_role_changes_of_a_user_are_logged_with_names(): void
    {
        $user = $this->createUser();
        $editors = $this->createRole('Editors');
        $sales = $this->createRole('Sales');

        $user->syncRoles([$editors]);
        $log = $this->lastLog();
        $this->assertSame('updated', $log->event);
        $this->assertSame(['roles' => []], $log->old_values);
        $this->assertSame(['roles' => ['Editors']], $log->new_values);

        $user->syncRoles([$sales, $editors]);
        $this->assertSame(['roles' => ['Editors', 'Sales']], $this->lastLog()->new_values);

        $count = AuditLog::query()->count();
        $user->syncRoles([$editors, $sales]);
        $this->assertSame($count, AuditLog::query()->count());

        $user->syncRoles([$sales]);
        $changes = app(AuditPresenter::class)->changes($this->lastLog());
        $this->assertSame([], $changes[0]['added']);
        $this->assertSame(['Editors'], $changes[0]['removed']);
        $this->assertTrue($changes[0]['list']);
    }

    public function test_permission_changes_of_a_role_are_logged_and_shown_with_labels(): void
    {
        $this->app->setLocale('pt_BR');
        $role = $this->createRole('Editors', ['users.view']);

        $role->syncPermissionNames(['users.view', 'users.update', 'roles.view']);
        $log = $this->lastLog();

        $this->assertSame(Role::class, $log->auditable_type);
        $this->assertSame(['permissions' => ['users.view']], $log->old_values);
        $this->assertSame(['permissions' => ['roles.view', 'users.update', 'users.view']], $log->new_values);

        $changes = app(AuditPresenter::class)->changes($log);
        $this->assertSame('Permissões', $changes[0]['label']);
        $this->assertSame(['Ver · Perfis', 'Editar · Usuários'], $changes[0]['added']);
        $this->assertSame([], $changes[0]['removed']);
        $this->assertSame('Perfil · Editors', app(AuditPresenter::class)->subject($log));
    }

    public function test_permissions_given_to_a_role_without_any_are_shown(): void
    {
        $this->app->setLocale('pt_BR');
        $role = $this->createRole('Sales');

        $role->syncPermissionNames(['users.view']);
        $changes = app(AuditPresenter::class)->changes($this->lastLog());

        $this->assertSame('', $changes[0]['before']);
        $this->assertSame('Ver · Usuários', $changes[0]['after']);
        $this->assertSame(['Ver · Usuários'], $changes[0]['added']);
    }

    public function test_settings_changes_are_shown_in_the_declared_order(): void
    {
        AdminPanel::settings(fn (SettingsRegistry $settings) => $settings
            ->group('store', 'Store', function (SettingsGroup $group) {
                $group->text('a_very_long_setting_name', 'First');
                $group->money('fee', 'Second');
            }));

        settings()->setMany(['store.fee' => 100, 'store.a_very_long_setting_name' => 'x']);
        $changes = app(AuditPresenter::class)->changes($this->lastLog());

        $this->assertSame(['First', 'Second'], array_column($changes, 'label'));
    }

    // Manual events ---------------------------------------------------------------------

    public function test_apps_write_their_own_events(): void
    {
        $this->app->setLocale('pt_BR');
        AdminPanel::auditing(fn (AuditRegistry $audit) => $audit
            ->event('invoice.sent', 'Fatura enviada')
            ->model(Invoice::class, 'Faturas')
            ->title(fn (Invoice $invoice) => 'Nº '.$invoice->number)
            ->field('total', 'Valor', 'money'));

        $invoice = Invoice::query()->create(['number' => 'INV-7']);
        $log = AdminPanel::audit('invoice.sent', $invoice, ['total' => 4590, 'channel' => 'e-mail']);

        $this->assertSame('invoice.sent', $log->event);
        $this->assertSame('Nº INV-7', $log->auditable_label);
        $this->assertSame(['total' => 4590, 'channel' => 'e-mail'], $log->properties);

        $present = app(AuditPresenter::class);
        $this->assertSame('Fatura enviada', $present->event($log));
        $this->assertSame('Faturas · Nº INV-7', $present->subject($log));
        $this->assertSame([
            ['label' => 'Valor', 'value' => '$ 45,90'],
            ['label' => 'Channel', 'value' => 'e-mail'],
        ], $present->properties($log));

        $this->assertNotNull(AdminPanel::audit('backup.finished'));
        $this->assertNull($this->lastLog()->auditable_type);
    }

    public function test_apps_name_fields_and_format_values(): void
    {
        $this->app->setLocale('pt_BR');
        AdminPanel::auditing(fn (AuditRegistry $audit) => $audit->model(Invoice::class, 'Faturas')
            ->field('total', 'Valor', 'money')
            ->field('weight', 'Peso', 'weight')
            ->field('paid', 'Paga', 'boolean')
            ->field('due_on', 'Vencimento', 'date')
            ->field('number', null, fn (string $value) => strtolower($value)));

        $invoice = Invoice::query()->create(['number' => 'INV-1', 'total' => 1000, 'weight' => 500, 'paid' => false, 'due_on' => '2026-12-20']);
        $invoice->update(['number' => 'INV-2', 'total' => 123456, 'weight' => 2500, 'paid' => true, 'due_on' => '2026-12-31']);

        $changes = collect(app(AuditPresenter::class)->changes($this->lastLog()))->keyBy('field');

        $this->assertSame(['Valor', '$ 10,00', '$ 1.234,56'], [$changes['total']['label'], $changes['total']['before'], $changes['total']['after']]);
        $this->assertSame(['Peso', '0,5 kg', '2,5 kg'], [$changes['weight']['label'], $changes['weight']['before'], $changes['weight']['after']]);
        $this->assertSame(['Paga', 'Não', 'Sim'], [$changes['paid']['label'], $changes['paid']['before'], $changes['paid']['after']]);
        $this->assertSame(['Vencimento', '20/12/2026', '31/12/2026'], [$changes['due_on']['label'], $changes['due_on']['before'], $changes['due_on']['after']]);
        $this->assertSame(['Number', 'inv-1', 'inv-2'], [$changes['number']['label'], $changes['number']['before'], $changes['number']['after']]);
    }

    public function test_work_can_run_without_auditing(): void
    {
        $result = AdminPanel::withoutAuditing(function () {
            Invoice::query()->create(['number' => 'INV-1']);
            AdminPanel::audit('import.finished');

            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertSame(0, AuditLog::query()->count());

        Invoice::query()->create(['number' => 'INV-2']);
        $this->assertSame(1, AuditLog::query()->count());
    }

    #[DefineEnvironment('disableAudit')]
    public function test_audit_log_can_be_turned_off(): void
    {
        Invoice::query()->create(['number' => 'INV-1']);
        $this->createUser()->syncRoles([$this->createRole('Editors')]);

        $this->assertSame(0, AuditLog::query()->count());
        $this->assertNull(AdminPanel::audit('anything'));
        $this->assertFalse(AdminPanel::permissionRegistry()->has('audit.view'));
    }
}
