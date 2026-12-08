<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\TestCase;
use Orchestra\Testbench\Attributes\DefineEnvironment;

class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    protected function defineRoutes($router): void
    {
        $router->middleware('admin-panel')->get('/admin/orders', fn () => abort(403));
        $router->middleware('web')->get('/shop', fn () => abort(404));
    }

    protected function disableErrorPages($app): void
    {
        $app['config']->set('admin-panel.error_pages', false);
    }

    public function test_forbidden_panel_pages_use_the_panel_layout(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->createUser());

        $this->get('/admin/users')
            ->assertForbidden()
            ->assertSee('<title>Acesso negado · Acme Admin</title>', false)
            ->assertSee('Erro 403')
            ->assertSee('Você não tem permissão para ver esta página.')
            ->assertSee('Voltar ao início')
            ->assertSee('ap-sidebar', false)
            ->assertDontSee('This action is unauthorized.');

        $this->get('/admin/orders')->assertForbidden()->assertSee('Acesso negado');
    }

    public function test_unknown_panel_pages_use_the_panel_layout(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->createUser());

        $this->get('/admin/does-not-exist')
            ->assertNotFound()
            ->assertSee('Página não encontrada')
            ->assertSee('Erro 404')
            ->assertSee('ap-sidebar', false);
    }

    public function test_missing_records_use_the_panel_404_page(): void
    {
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Owner', superAdmin: true)]);
        $this->actingAs($user);

        $this->get('/admin/users/999/edit')->assertNotFound()->assertSee('Page not found');
    }

    public function test_guests_on_unknown_panel_pages_go_to_the_login(): void
    {
        $this->get('/admin/does-not-exist')->assertRedirect('/admin/login');
    }

    public function test_app_pages_and_json_requests_keep_their_own_errors(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/shop')->assertNotFound()->assertDontSee('Back to home');
        $this->getJson('/admin/users')->assertForbidden()->assertJsonStructure(['message']);
    }

    #[DefineEnvironment('disableErrorPages')]
    public function test_error_pages_can_be_turned_off(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/admin/users')->assertForbidden()->assertDontSee('Access denied');
        $this->get('/admin/does-not-exist')->assertNotFound()->assertDontSee('Back to home');
    }
}
