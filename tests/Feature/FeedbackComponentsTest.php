<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

class FeedbackComponentsTest extends TestCase
{
    public function test_modal_is_an_accessible_dialog(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-admin-panel::modal name="edit-order" title="Edit order" description="Change the delivery date." size="lg">
                <p>Body</p>
                <x-slot:footer><button>Save</button></x-slot:footer>
            </x-admin-panel::modal>
            BLADE);

        $this->assertStringContainsString('x-data="apModal(\'edit-order\', false, true)"', $html);
        $this->assertStringContainsString('x-on:open-modal.window="handleOpen($event)"', $html);
        $this->assertStringContainsString('x-on:close-modal.window="handleClose($event)"', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);
        $this->assertStringContainsString('aria-labelledby="ap-modal-edit-order-title"', $html);
        $this->assertStringContainsString('<h2 id="ap-modal-edit-order-title" class="ap-modal__title">Edit order</h2>', $html);
        $this->assertStringContainsString('aria-describedby="ap-modal-edit-order-description"', $html);
        $this->assertStringContainsString('x-trap.inert.noscroll="isOpen"', $html);
        $this->assertStringContainsString('x-on:keydown.escape.stop="close()"', $html);
        $this->assertStringContainsString('ap-modal__panel--lg', $html);
        $this->assertStringContainsString('<p>Body</p>', $html);
        $this->assertStringContainsString('<footer class="ap-modal__footer"><button>Save</button></footer>', $html);
        $this->assertStringContainsString('aria-label="Close"', $html);
        $this->assertStringContainsString('x-cloak', $html);
    }

    public function test_modal_can_start_open_and_not_be_closeable(): void
    {
        $html = Blade::render('<x-admin-panel::modal name="terms" :open="true" :closeable="false">Body</x-admin-panel::modal>');

        $this->assertStringContainsString('apModal(\'terms\', true, false)', $html);
        $this->assertStringNotContainsString('ap-modal__close', $html);
        $this->assertStringNotContainsString('aria-labelledby', $html);
        $this->assertStringNotContainsString('x-cloak', $html);
    }

    public function test_confirm_dialog_is_an_alertdialog_with_translated_defaults(): void
    {
        $this->app->setLocale('pt_BR');

        $html = Blade::render('<x-admin-panel::confirm-dialog />');

        $this->assertStringContainsString('role="alertdialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);
        $this->assertStringContainsString('aria-labelledby="ap-confirm-title"', $html);
        $this->assertStringContainsString('aria-describedby="ap-confirm-message"', $html);
        $this->assertStringContainsString('x-on:confirm-action.window="ask($event.detail)"', $html);

        $defaults = $this->alpineArgument($html, 'apConfirm');
        $this->assertSame('Tem certeza?', $defaults['title']);
        $this->assertSame('Cancelar', $defaults['cancelText']);
        $this->assertSame('Confirmar', $defaults['confirmText']);
        $this->assertSame('Excluir este item?', $defaults['dangerTitle']);
        $this->assertSame('Excluir', $defaults['dangerConfirmText']);
    }

    public function test_toast_stack_is_a_live_region(): void
    {
        config(['admin-panel.toasts.durations' => ['success' => 3000, 'error' => null]]);

        $html = Blade::render('<x-admin-panel::toasts />');

        $this->assertStringContainsString('aria-label="Notifications"', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
        $this->assertStringContainsString('x-bind:role="toast.type === \'error\' ? \'alert\' : null"', $html);
        $this->assertStringContainsString('x-on:toast.window="add($event.detail)"', $html);
        $this->assertStringContainsString('aria-label="Dismiss notification"', $html);
        $json = str_replace('"', '\u0022', json_encode(['success' => 3000, 'error' => null]));
        $this->assertStringContainsString("apToasts([], JSON.parse('{$json}'), 5)", $html);
    }

    public function test_empty_state_has_a_translated_default_title(): void
    {
        $this->app->setLocale('pt_BR');

        $html = Blade::render('<x-admin-panel::empty-state />');

        $this->assertStringContainsString('<h3 class="ap-empty-state__title">Nada por aqui ainda</h3>', $html);
        $this->assertStringContainsString('ap-empty-state__icon', $html);
    }

    public function test_empty_state_with_icon_text_and_action(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-admin-panel::empty-state icon="package" title="No orders yet">
                Orders you add show up here.
                <x-slot:actions><a href="/orders/new" class="ap-btn ap-btn--primary">New order</a></x-slot:actions>
            </x-admin-panel::empty-state>
            BLADE);

        $this->assertStringContainsString('No orders yet', $html);
        $this->assertStringContainsString('Orders you add show up here.', $html);
        $this->assertStringContainsString('<div class="ap-empty-state__actions"><a href="/orders/new"', $html);
    }

    public function test_spinner_announces_loading(): void
    {
        $this->app->setLocale('pt_BR');

        $html = Blade::render('<x-admin-panel::spinner size="lg" />');

        $this->assertStringContainsString('class="ap-spinner ap-spinner--lg" role="status"', $html);
        $this->assertStringContainsString('<span class="ap-sr-only">Carregando…</span>', $html);

        $decorative = Blade::render('<x-admin-panel::spinner decorative />');

        $this->assertStringContainsString('aria-hidden="true"', $decorative);
        $this->assertStringNotContainsString('role="status"', $decorative);
    }

    public function test_skeleton_renders_hidden_placeholders(): void
    {
        $lines = Blade::render('<x-admin-panel::skeleton :lines="3" />');

        $this->assertSame(3, substr_count($lines, 'ap-skeleton ap-skeleton--text'));
        $this->assertStringContainsString('aria-hidden="true"', $lines);

        $circle = Blade::render('<x-admin-panel::skeleton shape="circle" width="3rem" height="3rem" />');

        $this->assertStringContainsString('ap-skeleton--circle', $circle);
        $this->assertStringContainsString('style="width: 3rem; height: 3rem"', $circle);
    }

    public function test_button_shows_a_loading_state_for_its_livewire_action(): void
    {
        $html = $this->squish(Blade::render('<x-admin-panel::button variant="danger" icon="trash" wire:click="delete(5)">Delete</x-admin-panel::button>'));

        $this->assertStringContainsString('class="ap-btn ap-btn--danger"', $html);
        $this->assertStringContainsString('type="button"', $html);
        $this->assertStringContainsString('wire:loading.attr="disabled"', $html);
        $this->assertStringContainsString('wire:target="delete"', $html);
        $this->assertStringContainsString('wire:loading.inline-flex wire:target="delete" aria-hidden="true"', $html);
        $this->assertStringContainsString('wire:loading.remove wire:target="delete"', $html);
        $this->assertStringContainsString('Delete', $html);
    }

    public function test_plain_buttons_and_links_have_no_loading_markup(): void
    {
        $button = Blade::render('<x-admin-panel::button variant="outline">Cancel</x-admin-panel::button>');
        $this->assertStringNotContainsString('wire:loading', $button);

        $link = Blade::render('<x-admin-panel::button href="/orders" icon="plus">New</x-admin-panel::button>');
        $this->assertStringContainsString('<a href="/orders" class="ap-btn ap-btn--primary">', $link);
        $this->assertStringNotContainsString('wire:loading', $link);

        $iconOnly = Blade::render('<x-admin-panel::button icon="pencil" variant="ghost" aria-label="Edit" />');
        $this->assertStringContainsString('ap-btn--icon', $iconOnly);
        $this->assertStringContainsString('aria-label="Edit"', $iconOnly);
    }

    public function test_submit_button_shows_loading_for_any_request(): void
    {
        $html = Blade::render('<x-admin-panel::button type="submit">Save</x-admin-panel::button>');

        $this->assertStringContainsString('type="submit"', $html);
        $this->assertStringContainsString('wire:loading.attr="disabled"', $html);
        $this->assertStringNotContainsString('wire:target', $html);
    }

    public function test_layout_includes_the_toast_stack_and_the_confirm_dialog(): void
    {
        $this->signIn();

        $this->get('/admin')
            ->assertOk()
            ->assertSee('class="ap-toasts"', false)
            ->assertSee('role="alertdialog"', false);
    }

    private function squish(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', $html);
    }

    /**
     * Decodes the JSON argument passed to an Alpine component in x-data="name(...)".
     *
     * @return array<string, mixed>
     */
    private function alpineArgument(string $html, string $component): array
    {
        // @js() renders objects as JSON.parse('…') with \uXXXX escapes.
        preg_match("/x-data=\"{$component}\(JSON\.parse\('(.*?)'\)/s", $html, $match);

        $json = json_decode('"'.($match[1] ?? '').'"');

        return json_decode((string) $json, true) ?? [];
    }
}
