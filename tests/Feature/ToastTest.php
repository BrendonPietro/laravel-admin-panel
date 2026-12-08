<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Feedback\Toast;
use BrendonPietro\AdminPanel\Feedback\ToastManager;
use BrendonPietro\AdminPanel\Tests\TestCase;
use InvalidArgumentException;

class ToastTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn();
    }

    protected function defineRoutes($router): void
    {
        $router->middleware('web')->post('/admin/orders', function () {
            AdminPanel::toast()->success('Order saved.')->warning('Stock is low.', title: 'Heads up', duration: 0);

            return redirect('/admin');
        });

        $router->middleware('web')->post('/admin/legacy', fn () => redirect('/admin')->with('status', 'Password updated.'));
    }

    public function test_helper_flashes_toasts_to_the_session(): void
    {
        AdminPanel::toast()->success('Saved.')->error('Could not send the e-mail.', title: 'E-mail');

        $this->assertSame([
            ['type' => 'success', 'message' => 'Saved.'],
            ['type' => 'error', 'message' => 'Could not send the e-mail.', 'title' => 'E-mail'],
        ], session(ToastManager::SESSION_KEY));

        $this->assertContains(ToastManager::SESSION_KEY, session('_flash.new'));
    }

    public function test_every_type_has_a_shortcut(): void
    {
        AdminPanel::toast()->success('a')->error('b')->warning('c')->info('d', duration: 1500);

        $this->assertSame(
            ['success', 'error', 'warning', 'info'],
            array_column(session(ToastManager::SESSION_KEY), 'type'),
        );
        $this->assertSame(1500, session(ToastManager::SESSION_KEY)[3]['duration']);
    }

    public function test_unknown_types_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Toast('fatal', 'Nope');
    }

    public function test_pull_returns_flashed_toasts_once_and_maps_laravel_flash_keys(): void
    {
        session()->flash('success', 'Created.');
        session()->flash('status', 'Link sent.');
        session()->flash('error', ['not', 'a', 'string']);
        AdminPanel::toast()->info('Imported 10 rows.');

        $manager = $this->app->make(ToastManager::class);

        $this->assertSame([
            ['type' => 'info', 'message' => 'Imported 10 rows.'],
            ['type' => 'success', 'message' => 'Created.'],
            ['type' => 'success', 'message' => 'Link sent.'],
        ], $manager->pull());

        $this->assertSame([], $manager->pending());
    }

    public function test_flashed_toasts_are_shown_after_a_redirect(): void
    {
        $this->followingRedirects()
            ->post('/admin/orders')
            ->assertOk()
            ->assertSee('Order saved.')
            ->assertSee('Stock is low.')
            ->assertSee('Heads up');

        // Shown once only.
        $this->get('/admin')->assertOk()->assertDontSee('Order saved.');
    }

    public function test_plain_laravel_flash_messages_become_toasts(): void
    {
        $this->followingRedirects()
            ->post('/admin/legacy')
            ->assertOk()
            ->assertSee('Password updated.');
    }

    public function test_session_key_mapping_can_be_turned_off(): void
    {
        config(['admin-panel.toasts.session_keys' => []]);
        session()->flash('success', 'Created.');

        $this->assertSame([], $this->app->make(ToastManager::class)->pull());
    }

    public function test_toast_messages_are_escaped(): void
    {
        AdminPanel::toast()->error('<script>alert(1)</script>');

        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
