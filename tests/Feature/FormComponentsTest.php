<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

class FormComponentsTest extends TestCase
{
    private function render(string $template, array $errors = [], array $old = []): string
    {
        // What the web middleware does: old input in the session, errors shared with every view.
        request()->setLaravelSession($session = app('session')->driver());
        $session->flashInput($old);
        view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag($errors)));

        return Blade::render($template);
    }

    private function squish(string $html): string
    {
        return preg_replace('/\s+/', ' ', $html);
    }

    public function test_input_has_label_hint_and_passes_attributes_to_the_control(): void
    {
        $html = $this->squish($this->render(
            '<x-admin-panel::input name="customer[name]" label="Name" hint="As on the invoice" required class="ap-col-6" wire:model="name" placeholder="Jane" />',
        ));

        $this->assertStringContainsString('<div class="ap-field ap-col-6" >', $html);
        $this->assertStringContainsString('<label class="ap-label" for="ap-field-customer-name" > Name <span class="ap-label__required" title="required" aria-hidden="true">*</span>', $html);
        $this->assertStringContainsString('<input class="ap-input" type="text" required="required" name="customer[name]" id="ap-field-customer-name" aria-describedby="ap-field-customer-name-hint" wire:model="name" placeholder="Jane" >', $html);
        $this->assertStringContainsString('<p class="ap-field__hint" id="ap-field-customer-name-hint" >As on the invoice</p>', $html);
    }

    public function test_input_shows_the_validation_error_and_old_value(): void
    {
        $html = $this->squish($this->render(
            '<x-admin-panel::input name="email" type="email" label="E-mail" value="old@example.com" />',
            ['email' => ['The e-mail is invalid.']],
            ['email' => 'typed@example'],
        ));

        $this->assertStringContainsString('class="ap-field ap-field--invalid"', $html);
        $this->assertStringContainsString('aria-invalid="true" aria-describedby="ap-field-email-error"', $html);
        $this->assertStringContainsString('value="typed@example"', $html);
        $this->assertStringContainsString('<p class="ap-field__error" id="ap-field-email-error">The e-mail is invalid.</p>', $html);
    }

    public function test_input_supports_prefix_suffix_dates_and_masks(): void
    {
        $html = $this->squish($this->render(<<<'BLADE'
            <x-admin-panel::input name="site" prefix="https://" suffix=".com" />
            <x-admin-panel::input name="delivery" type="date" :value="\Illuminate\Support\Carbon::parse('2026-12-24 15:30')" />
            <x-admin-panel::input name="at" type="datetime-local" :value="\Illuminate\Support\Carbon::parse('2026-12-24 15:30')" />
            <x-admin-panel::input name="phone" mask="phone" />
            <x-admin-panel::input name="zip" mask="cep" />
            <x-admin-panel::input name="code" mask="aa-999" />
            <x-admin-panel::input name="document" mask="cpf-cnpj" />
            BLADE));

        $this->assertStringContainsString('<div class="ap-input-group"> <span class="ap-input-group__addon">https://</span>', $html);
        $this->assertStringContainsString('<span class="ap-input-group__addon">.com</span>', $html);
        $this->assertStringContainsString('type="date" name="delivery" id="ap-field-delivery" value="2026-12-24"', $html);
        $this->assertStringContainsString('value="2026-12-24T15:30"', $html);
        // Phones drop +55 or a trunk 0 before the mask; CNPJs may have letters, so no numeric keyboard.
        $this->assertStringContainsString('inputmode="tel" data-ap-normalize="phone" x-mask:dynamic="AdminPanel.mask(&#039;phone&#039;, $input)"', $html);
        $this->assertStringContainsString('<input class="ap-input" type="text" data-ap-normalize="uppercase" x-mask:dynamic="AdminPanel.mask(&#039;cpf-cnpj&#039;, $input)" name="document"', $html);
        $this->assertStringContainsString('inputmode="numeric" x-mask:dynamic="AdminPanel.mask(&#039;cep&#039;, $input)"', $html);
        $this->assertStringContainsString('<input class="ap-input" type="text" x-mask:dynamic="AdminPanel.mask(&#039;aa-999&#039;, $input)"', $html);
    }

    public function test_password_inputs_never_echo_a_value(): void
    {
        $html = $this->render('<x-admin-panel::input name="password" type="password" />', old: ['password' => 'secret']);

        $this->assertStringNotContainsString('secret', $html);
    }

    public function test_textarea_with_counter_and_autosize(): void
    {
        $html = $this->squish($this->render('<x-admin-panel::textarea name="notes" label="Notes" maxlength="200" counter autosize value="Hello" />'));

        $this->assertStringContainsString('x-data="apTextarea(true)"', $html);
        $this->assertStringContainsString('class="ap-input ap-textarea ap-textarea--autosize" rows="3" x-ref="textarea" x-on:input="update()" name="notes" id="ap-field-notes" maxlength="200">Hello</textarea>', $html);
        $this->assertStringContainsString('>5/200</span>', $html);
    }

    public function test_toggle_is_a_switch_and_always_sends_a_value(): void
    {
        $html = $this->squish($this->render('<x-admin-panel::toggle name="active" label="Active" hint="Shown on the site" :checked="true" />'));

        $this->assertStringContainsString('<input type="hidden" value="0" name="active" >', $html);
        $this->assertStringContainsString('<input class="ap-switch__input" type="checkbox" role="switch" value="1" name="active" id="ap-field-active" aria-describedby="ap-field-active-hint" checked>', $html);
        $this->assertStringContainsString('<label class="ap-switch__label" for="ap-field-active" >Active</label>', $html);
    }

    public function test_toggle_follows_the_old_input(): void
    {
        $html = $this->render('<x-admin-panel::toggle name="active" :checked="true" />', old: ['active' => '0']);

        $this->assertStringNotContainsString(' checked>', $html);
    }

    public function test_native_select_marks_the_selected_option(): void
    {
        $html = $this->squish($this->render(
            '<x-admin-panel::select name="status" label="Status" :options="[\'draft\' => \'Draft\', \'paid\' => \'Paid\']" value="paid" />',
        ));

        $this->assertStringContainsString('<select class="ap-input ap-select" name="status" id="ap-field-status" >', $html);
        $this->assertStringContainsString('<option value="">Select…</option>', $html);
        $this->assertStringContainsString('<option value="paid" selected >Paid</option>', $html);
    }

    public function test_searchable_multiple_select_is_an_accessible_combobox(): void
    {
        $html = $this->squish($this->render(
            '<x-admin-panel::select name="tags" label="Tags" multiple :options="[\'a\' => \'Alpha\', \'b\' => \'Beta\']" wire:model="tags" />',
            old: ['tags' => ['b']],
        ));

        $this->assertStringContainsString('x-data="apSelect({', $html);
        $this->assertStringContainsString('<select x-ref="select" hidden tabindex="-1" aria-hidden="true" multiple name="tags[]" wire:model="tags" >', $html);
        $this->assertStringContainsString('<option value="b" selected>Beta</option>', $html);
        $this->assertStringContainsString('role="combobox"', $html);
        $this->assertStringContainsString('aria-autocomplete="list"', $html);
        $this->assertStringContainsString('id="ap-field-tags"', $html);
        $this->assertStringContainsString('role="listbox"', $html);
        $this->assertStringContainsString('aria-multiselectable="true"', $html);
        $this->assertStringContainsString('role="option"', $html);
        $this->assertStringContainsString('No results', $html);
        // wire:model goes to the hidden select, not to the search box.
        $this->assertSame(1, substr_count($html, 'wire:model'));
    }

    public function test_currency_shows_formatted_amount_and_submits_cents(): void
    {
        config(['admin-panel.forms.currency.symbol' => '€']);

        $html = $this->squish($this->render('<x-admin-panel::currency name="price" label="Price" :value="123456" wire:model="price" />'));

        $this->assertStringContainsString('<span class="ap-input-group__addon">€</span>', $html);
        $this->assertStringContainsString("'1,234.56')", $html);
        $this->assertStringContainsString('inputmode="decimal"', $html);
        $this->assertStringContainsString('class="ap-input" id="ap-field-price"', $html);
        $this->assertStringContainsString('<input type="hidden" x-ref="value" name="price" value="123456" wire:model="price" >', $html);
    }

    public function test_weight_submits_grams(): void
    {
        $this->app->setLocale('pt_BR');

        $kg = $this->squish($this->render('<x-admin-panel::weight name="weight" :value="1500" />'));
        $grams = $this->squish($this->render('<x-admin-panel::weight name="filling" unit="g" :value="350" />'));

        $this->assertStringContainsString("'1,5')", $kg);
        $this->assertStringContainsString('<span class="ap-input-group__addon">kg</span>', $kg);
        $this->assertStringContainsString('name="weight" value="1500"', $kg);
        $this->assertStringContainsString("'350')", $grams);
        $this->assertStringContainsString('<span class="ap-input-group__addon">g</span>', $grams);

        // The typed text is previewed under the field, with the unit, in the panel language.
        $this->assertStringContainsString('<p class="ap-field__hint ap-field__preview" x-cloak x-show="preview()" x-text="preview()" aria-live="polite"></p>', $kg);
        $this->assertStringContainsString('\u0022suffix\u0022:\u0022kg\u0022,\u0022preview\u0022:\u0022= :value\u0022', $kg);
    }

    public function test_image_upload_lists_saved_images_and_keeps_choices_after_a_failed_validation(): void
    {
        $html = $this->squish($this->render(
            '<x-admin-panel::image-upload name="photos" label="Photos" :existing="[[\'id\' => 1, \'url\' => \'/1.jpg\']]" :max="6" />',
            ['photos.0' => ['The file must be an image.']],
            ['photos_removed' => ['2'], 'photos_order' => ['existing:3', 'existing:1']],
        ));

        $this->assertStringContainsString('<input type="file" x-ref="files" name="photos[]" accept="image/*" multiple hidden', $html);
        $this->assertStringContainsString('name="photos_order[]"', $html);
        $this->assertStringContainsString('name="photos_removed[]"', $html);
        $this->assertStringContainsString('<p class="ap-field__error" id="ap-field-photos-error">The file must be an image.</p>', $html);
        $this->assertStringContainsString('aria-describedby="ap-field-photos-error"', $html);
        $this->assertStringContainsString('Up to 6 images', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
    }

    public function test_image_upload_existing_images_follow_the_old_order(): void
    {
        $html = $this->render(
            '<x-admin-panel::image-upload name="photos" :existing="[[\'id\' => 1, \'url\' => \'/1.jpg\'], [\'id\' => 2, \'url\' => \'/2.jpg\'], [\'id\' => 3, \'url\' => \'/3.jpg\']]" />',
            old: ['photos_removed' => ['2'], 'photos_order' => ['existing:3', 'existing:1']],
        );

        preg_match("/existing: JSON\.parse\('(.*?)'\)/", $html, $match);
        // Unescape the JS string literal, then decode the JSON inside it.
        $existing = json_decode(json_decode('"'.$match[1].'"'), true);

        $this->assertSame(['3', '1'], array_column($existing, 'id'));
    }

    public function test_repeater_renders_rows_from_old_input_with_their_errors(): void
    {
        $html = $this->squish($this->render(<<<'BLADE'
            <x-admin-panel::repeater name="items" label="Items" :items="[['product' => 'Saved']]" :blank="['product' => '', 'qty' => 1]" :min="1" :max="10">
                <x-admin-panel::input row="product" label="Product" />
                <x-admin-panel::input row="qty" label="Qty" type="number" />
            </x-admin-panel::repeater>
            BLADE,
            ['items' => ['Too many items.'], 'items.1.qty' => ['The quantity is required.']],
            ['items' => [['product' => 'Cake', 'qty' => '2'], ['product' => 'Pie', 'qty' => '']]],
        ));

        $this->assertStringContainsString('<span class="ap-label" id="ap-field-items-label"> Items </span>', $html);
        $this->assertStringContainsString('role="group" aria-labelledby="ap-field-items-label"', $html);
        $this->assertStringContainsString("name: 'items'", $html);
        $this->assertStringContainsString('Cake', $html);
        $this->assertStringNotContainsString('Saved', $html);
        $this->assertStringContainsString('The quantity is required.', $html);
        $this->assertStringContainsString('min: 1', $html);
        $this->assertStringContainsString('max: 10', $html);
        $this->assertStringContainsString('<p class="ap-field__error" id="ap-field-items-error">Too many items.</p>', $html);
        $this->assertStringContainsString('<template x-for="(row, index) in rows" :key="row._key">', $html);
        $this->assertStringContainsString('x-sort="sort($key, $position)"', $html);
        $this->assertStringContainsString('x-bind:name="fieldName(index, &#039;qty&#039;)"', $html);
        $this->assertStringContainsString('x-model="row[&#039;qty&#039;]"', $html);
        $this->assertStringContainsString('x-bind:for="fieldId(index, \'product\')"', $html);
        $this->assertStringContainsString('Add item', $html);
    }

    public function test_repeater_texts_name_the_rows(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-admin-panel::repeater
                name="addresses"
                :labels="[
                    'item' => 'Address :number',
                    'add' => 'Add address',
                    'remove' => 'Remove address :number',
                    'up' => 'Move address :number up',
                    'down' => 'Move address :number down',
                    'empty' => 'No addresses yet.',
                    'added' => 'Address added',
                    'removed' => 'Address removed',
                ]"
            ><x-admin-panel::input row="street" /></x-admin-panel::repeater>
            BLADE);

        foreach (['Add address', 'No addresses yet.', 'Address :number', 'Remove address :number', 'Move address :number up', 'Move address :number down', 'Address added', 'Address removed'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $this->assertStringNotContainsString('Add item', $html);
        $this->assertStringNotContainsString('No items yet.', $html);
        // Texts not given keep the defaults; item-label and add-label still work.
        $this->assertStringContainsString('Moved to position :position', $html);

        $html = $this->render('<x-admin-panel::repeater name="items" item-label="Line :number" add-label="New line" :labels="[\'remove\' => \'Drop line :number\']"><x-admin-panel::input row="name" /></x-admin-panel::repeater>');

        $this->assertStringContainsString('Line :number', $html);
        $this->assertStringContainsString('New line', $html);
        $this->assertStringContainsString('Drop line :number', $html);
        $this->assertStringContainsString('Move item :number up', $html);
    }

    public function test_searchable_select_options_carry_their_keywords(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-admin-panel::select name="customer_id" searchable :options="[['value' => 7, 'label' => 'Ana · (19) 99876-5432', 'keywords' => ['Aninha', '19998765432']]]" />
            BLADE);

        preg_match("/JSON\\.parse\\('(.*?)'\\)/", $html, $json);
        $options = json_decode(json_decode('"'.$json[1].'"'), true);
        $this->assertSame([['value' => '7', 'label' => 'Ana · (19) 99876-5432', 'disabled' => false, 'keywords' => ['Aninha', '19998765432']]], $options);
        // The native option shows the label only.
        $this->assertStringContainsString('<option value="7" >Ana · (19) 99876-5432</option>', $html);
    }

    public function test_form_texts_are_translated(): void
    {
        $this->app->setLocale('pt_BR');

        $html = $this->render(<<<'BLADE'
            <x-admin-panel::select name="flavor" searchable :options="['a' => 'A']" />
            <x-admin-panel::image-upload name="photos" />
            <x-admin-panel::repeater name="items"><x-admin-panel::input row="name" /></x-admin-panel::repeater>
            BLADE);

        foreach (['Selecione…', 'Nenhum resultado', 'Limpar seleção', 'Escolher imagens', 'ou arraste para cá', 'Capa', 'Adicionar item', 'Nenhum item ainda.', 'Arraste para reordenar'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_components_work_in_a_real_form_request(): void
    {
        Route::middleware('web')->get('/form', fn () => Blade::render(<<<'BLADE'
            <x-admin-panel::input name="name" label="Name" />
            <x-admin-panel::currency name="price" label="Price" />
            BLADE));

        $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['name' => ['Required.']])), '_old_input' => ['name' => 'Ann', 'price' => '990']])
            ->get('/form')
            ->assertOk()
            ->assertSee('value="Ann"', false)
            ->assertSee('Required.')
            ->assertSee('value="990"', false)
            ->assertSee("'9.90'", false);
    }
}
