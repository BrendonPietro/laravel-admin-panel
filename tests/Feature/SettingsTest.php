<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Audit\AuditPresenter;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Livewire\Settings\SettingsForm;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Models\Setting;
use BrendonPietro\AdminPanel\Settings\SettingsGroup;
use BrendonPietro\AdminPanel\Settings\SettingsRegistry;
use BrendonPietro\AdminPanel\Settings\SettingsRepository;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use RuntimeException;

class SettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();

        AdminPanel::settings(function (SettingsRegistry $settings) {
            $settings->group('store', 'Store', function (SettingsGroup $group) {
                $group->description('How the store talks to customers.');
                $group->text('whatsapp', 'WhatsApp')->rules(['required', 'max:20'])->hint('With area code.');
                $group->boolean('open', 'Open for orders')->default(true);
                $group->select('channel', 'Main channel', ['whatsapp' => 'WhatsApp', 'email' => 'E-mail'])->default('whatsapp');
                $group->text('footer', 'Footer')->multiline();
                $group->phone('phone', 'Phone');
            });

            $settings->group('pricing', 'Pricing', function (SettingsGroup $group) {
                $group->money('hourly_rate', 'Hourly rate')->default(5000)->rules(['min:0']);
                $group->weight('max_weight', 'Max weight')->default(10000);
                $group->number('margin', 'Margin')->default(1.5);
                $group->date('price_review', 'Price review');
                $group->list('cities', 'Cities')->default(['Springfield']);
                $group->json('extra', 'Extra');
            });
        });
    }

    private function editor(array $permissions = ['settings.view', 'settings.edit']): User
    {
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Staff', $permissions)]);

        return $user;
    }

    // Reading and writing ----------------------------------------------------------------

    public function test_settings_read_their_defaults_with_the_declared_type(): void
    {
        $this->assertNull(settings('store.whatsapp'));
        $this->assertTrue(settings('store.open'));
        $this->assertSame('whatsapp', settings('store.channel'));
        $this->assertSame(5000, settings('pricing.hourly_rate'));
        $this->assertSame(10000, settings('pricing.max_weight'));
        $this->assertSame(1.5, settings('pricing.margin'));
        $this->assertNull(settings('pricing.price_review'));
        $this->assertSame(['Springfield'], settings('pricing.cities'));
        $this->assertNull(settings('pricing.extra'));
        $this->assertSame('fallback', settings('unknown.key', 'fallback'));
        $this->assertInstanceOf(SettingsRepository::class, settings());
    }

    public function test_saved_values_are_read_back_typed(): void
    {
        settings()->setMany([
            'store.whatsapp' => '+1 555 0100',
            'store.open' => '0',
            'pricing.hourly_rate' => '7250',
            'pricing.margin' => '2',
            'pricing.price_review' => '2027-01-15',
            'pricing.cities' => "Shelbyville\n  Capital City \n\n",
            'pricing.extra' => '{"a": [1, 2]}',
        ]);

        $this->assertSame('+1 555 0100', settings('store.whatsapp'));
        $this->assertFalse(settings('store.open'));
        $this->assertSame(7250, settings('pricing.hourly_rate'));
        $this->assertSame(2, settings('pricing.margin'));
        $this->assertInstanceOf(CarbonImmutable::class, settings('pricing.price_review'));
        $this->assertSame('2027-01-15', settings('pricing.price_review')->format('Y-m-d'));
        $this->assertSame(['Shelbyville', 'Capital City'], settings('pricing.cities'));
        $this->assertSame(['a' => [1, 2]], settings('pricing.extra'));
        $this->assertSame(7250, Setting::query()->where('key', 'pricing.hourly_rate')->value('value'));
    }

    public function test_values_are_cached_and_the_cache_is_refreshed_on_write(): void
    {
        settings()->set('store.whatsapp', '111');
        app()->forgetScopedInstances();

        DB::enableQueryLog();
        $this->assertSame('111', settings('store.whatsapp'));
        app()->forgetScopedInstances();
        $this->assertSame('111', settings('store.whatsapp'));
        $this->assertSame(true, settings('store.open'));
        $this->assertCount(1, DB::getQueryLog());
        $this->assertTrue(Cache::has(settings()->cacheKey()));

        settings()->set('store.whatsapp', '222');
        app()->forgetScopedInstances();
        $this->assertSame('222', settings('store.whatsapp'));

        // Changes made straight in the table show after a flush.
        Setting::query()->where('key', 'store.whatsapp')->update(['value' => json_encode('333')]);
        $this->assertSame('222', settings('store.whatsapp'));
        settings()->flush();
        $this->assertSame('333', settings('store.whatsapp'));
    }

    public function test_a_change_inside_a_transaction_is_cleared_again_after_the_commit(): void
    {
        settings()->set('store.whatsapp', '111');

        DB::transaction(function (): void {
            settings()->set('store.whatsapp', '222');

            // Another request, before the commit: it still reads the old value
            // and caches it under the new version.
            Cache::put(settings()->cacheKey(), ['store.whatsapp' => '111'], 3600);
        });

        app()->forgetScopedInstances();
        $this->assertSame('222', settings('store.whatsapp'));
    }

    public function test_what_was_read_in_a_rolled_back_transaction_is_not_kept(): void
    {
        settings()->set('store.whatsapp', '111');

        try {
            DB::transaction(function (): void {
                settings()->set('store.whatsapp', '222');
                $this->assertSame('222', settings('store.whatsapp'));

                throw new RuntimeException('Undo.');
            });
        } catch (RuntimeException) {
            // Rolled back.
        }

        $this->assertSame('111', settings('store.whatsapp'));
        app()->forgetScopedInstances();
        $this->assertSame('111', settings('store.whatsapp'));
    }

    public function test_changes_go_to_the_audit_log_in_one_entry(): void
    {
        $this->actingAs($this->createUser());

        settings()->setMany(['store.whatsapp' => '111', 'pricing.hourly_rate' => 6000, 'pricing.max_weight' => 10000]);

        $log = AuditLog::query()->where('event', 'settings_updated')->sole();
        $this->assertSame(AuditLog::SETTINGS, $log->auditable_type);
        $this->assertSame(['store.whatsapp' => null, 'pricing.hourly_rate' => 5000], $log->old_values);
        $this->assertSame(['store.whatsapp' => '111', 'pricing.hourly_rate' => 6000], $log->new_values);
        $this->assertSame('Store, Pricing', $log->auditable_label);
        $this->assertSame('Ada Lovelace', $log->user_name);

        // Saving the same values writes nothing.
        settings()->setMany(['store.whatsapp' => '111', 'pricing.hourly_rate' => 6000]);
        $this->assertSame(1, AuditLog::query()->where('event', 'settings_updated')->count());
    }

    public function test_phone_settings_are_stored_as_digits_and_shown_with_the_mask(): void
    {
        $this->actingAs($this->editor());

        $component = Livewire::test(SettingsForm::class)
            ->assertSeeHtml('x-mask:dynamic="AdminPanel.mask(&#039;phone&#039;, $input)" name="values[store][phone]"')
            ->set('values.store.whatsapp', '1')
            ->set('values.store.phone', '(19) 9999-999')
            ->call('save')
            ->assertHasErrors('values.store.phone');

        $component->set('values.store.phone', '(19) 99999-0000')->call('save')->assertHasNoErrors()
            ->assertSet('values.store.phone', '(19) 99999-0000');

        $this->assertSame('19999990000', settings('store.phone'));

        // Pasted with the country code or a trunk 0, as WhatsApp shares numbers.
        foreach ([['+55 19 97119-3794', '19971193794'], ['5519971193794', '19971193794'], ['019 97119-3794', '19971193794'], ['(19) 3234-5678', '1932345678']] as [$typed, $stored]) {
            $component->set('values.store.phone', $typed)->call('save')->assertHasNoErrors();
            $this->assertSame($stored, settings('store.phone'), $typed);
        }

        $component->set('values.store.phone', '+55 19 9711-937')->call('save')->assertHasErrors('values.store.phone');

        settings()->set('store.phone', '1933334444');
        $this->assertSame('1933334444', settings('store.phone'));
        Livewire::test(SettingsForm::class)->assertSet('values.store.phone', '(19) 3333-4444');

        $changes = app(AuditPresenter::class)->changes(AuditLog::query()->latest('id')->first());
        $this->assertSame(['(19) 3234-5678', '(19) 3333-4444'], [$changes[0]['before'], $changes[0]['after']]);
    }

    public function test_setting_names_and_types_are_checked(): void
    {
        $group = new SettingsGroup('store', 'Store');

        $this->expectException(InvalidArgumentException::class);
        $group->text('bad.name', 'Bad');
    }

    // Screen ------------------------------------------------------------------------------

    public function test_settings_screen_needs_its_permission(): void
    {
        $this->actingAs($this->createUser(['email' => 'nobody@example.com']));
        $this->get('/admin/settings')->assertForbidden();

        $this->actingAs($this->editor(['settings.view']));
        $this->get('/admin/settings')->assertOk();
    }

    public function test_settings_screen_shows_one_section_per_group(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->editor());

        $this->get('/admin/settings')
            ->assertOk()
            ->assertSee('<title>Configurações · Acme Admin</title>', false)
            ->assertSee('href="'.route('admin-panel.settings').'"', false)
            ->assertSeeInOrder(['Store', 'How the store talks to customers.', 'WhatsApp', 'With area code.', 'Pricing', 'Hourly rate', 'Cities', 'Um item por linha.'])
            ->assertSee('name="values[store][whatsapp]"', false)
            ->assertSee('href="#settings-pricing"', false)
            ->assertSee('Salvar')
            ->assertSee('class="ap-settings__actions"', false);
    }

    public function test_the_screen_saves_typed_values(): void
    {
        $this->actingAs($this->editor());

        Livewire::test(SettingsForm::class)
            ->assertSet('values.pricing.hourly_rate', 5000)
            ->assertSet('values.pricing.cities', 'Springfield')
            ->assertSet('values.store.open', true)
            ->set('values.store.whatsapp', '+1 555 0100')
            ->set('values.store.open', false)
            ->set('values.pricing.hourly_rate', 8000)
            ->set('values.pricing.cities', "Springfield\nShelbyville")
            ->set('values.pricing.price_review', '2027-03-01')
            ->set('values.pricing.extra', '{"b":true}')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('toast')
            ->assertSet('values.pricing.extra', "{\n    \"b\": true\n}");

        $this->assertSame('+1 555 0100', settings('store.whatsapp'));
        $this->assertFalse(settings('store.open'));
        $this->assertSame(8000, settings('pricing.hourly_rate'));
        $this->assertSame(['Springfield', 'Shelbyville'], settings('pricing.cities'));
        $this->assertSame(['b' => true], settings('pricing.extra'));
        $this->assertSame(1, AuditLog::query()->where('event', 'settings_updated')->count());
    }

    public function test_values_are_validated_by_type_and_rules(): void
    {
        $this->actingAs($this->editor());

        Livewire::test(SettingsForm::class)
            ->set('values.store.whatsapp', '')
            ->set('values.store.channel', 'fax')
            ->set('values.pricing.hourly_rate', -5)
            ->set('values.pricing.max_weight', 'heavy')
            ->set('values.pricing.margin', 'lots')
            ->set('values.pricing.price_review', '31/12/2027')
            ->set('values.pricing.extra', '{not json')
            ->call('save')
            ->assertHasErrors([
                'values.store.whatsapp' => 'required',
                'values.store.channel',
                'values.pricing.hourly_rate' => 'min',
                'values.pricing.max_weight' => 'integer',
                'values.pricing.margin' => 'numeric',
                'values.pricing.price_review' => 'date_format',
                'values.pricing.extra' => 'json',
            ]);

        $this->assertSame(0, Setting::query()->count());
        $this->assertSame(0, AuditLog::query()->where('event', 'settings_updated')->count());
    }

    public function test_viewing_without_edit_permission_is_read_only(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->editor(['settings.view']));

        Livewire::test(SettingsForm::class)
            ->assertSee('Você pode ver estas configurações, mas não alterá-las.')
            ->assertDontSee('Salvar')
            ->set('values.store.whatsapp', '999')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, Setting::query()->count());
    }

    public function test_settings_permissions_are_declared(): void
    {
        $this->app->setLocale('pt_BR');
        $module = AdminPanel::permissionRegistry()->modules()['settings'];

        $this->assertSame('Configurações', $module->label());
        $this->assertSame(['settings.view' => 'Ver', 'settings.edit' => 'Editar'], $module->permissions());
        $this->assertSame(['audit.view' => 'Ver'], AdminPanel::permissionRegistry()->modules()['audit']->permissions());
    }
}
