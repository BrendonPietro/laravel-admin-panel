<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuGroup;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Orchestra\Testbench\Attributes\DefineEnvironment;

class OwnMenuPlacementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    private function superAdmin(): User
    {
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Owner', superAdmin: true)]);

        return $user;
    }

    /** The app's own entry first, then the panel's, in one section. */
    private function placeInSetup(): void
    {
        AdminPanel::placeOwnMenuItems(function (Menu $menu, array $items): void {
            $menu->add(MenuGroup::make('Setup')->add(MenuItem::make('Units')->url('/units'), ...array_values($items)));
        }, section: 'Setup');
    }

    /**
     * The menu's links and section titles, in the order they show.
     *
     * @return list<string>
     */
    private function menu(): array
    {
        $html = $this->get('/admin')->assertOk()->getContent();
        preg_match('#<aside id="ap-sidebar".*?</aside>#s', $html, $sidebar);
        preg_match_all('#<span class="ap-nav__label">([^<]+)</span>#', $sidebar[0], $labels);

        return array_map(trim(...), $labels[1]);
    }

    /**
     * @return list<string>
     */
    private function trail(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();

        if (! preg_match('#<nav class="ap-breadcrumbs".*?</nav>#s', $html, $nav)) {
            return [];
        }

        preg_match_all('#<li[^>]*>(.*?)</li>#s', $nav[0], $crumbs);

        return array_values(array_filter(array_map(fn (string $crumb) => trim(html_entity_decode(strip_tags($crumb))), $crumbs[1])));
    }

    public function test_without_the_option_the_menu_and_the_trails_are_as_before(): void
    {
        $this->actingAs($this->superAdmin());

        $this->assertSame(['Dashboard', 'Access', 'Users', 'Roles', 'Audit', 'Settings'], $this->menu());
        $this->assertSame(['Home', 'Access', 'Users'], $this->trail('/admin/users'));
        $this->assertSame([], $this->trail('/admin/settings'));
    }

    public function test_the_app_places_the_entries_and_their_screens_say_so(): void
    {
        $this->placeInSetup();
        $this->actingAs($this->superAdmin());

        $this->assertSame(['Dashboard', 'Setup', 'Units', 'Users', 'Roles', 'Audit', 'Settings'], $this->menu());

        foreach (['/admin/users' => 'Users', '/admin/roles' => 'Roles', '/admin/audit' => 'Audit', '/admin/settings' => 'Settings'] as $url => $title) {
            $this->assertSame(['Home', 'Setup', $title], $this->trail($url), $url);
        }

        $this->assertSame(['Home', 'Setup', 'Users', 'New user'], $this->trail('/admin/users/create'));
        $this->assertSame(['Home', 'Setup', 'Roles', 'New role'], $this->trail('/admin/roles/create'));
    }

    public function test_placed_entries_still_ask_for_their_permission(): void
    {
        $this->placeInSetup();
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Auditors', ['audit.view'])]);
        $this->actingAs($user);

        $this->assertSame(['Dashboard', 'Setup', 'Units', 'Audit'], $this->menu());
    }

    /** Its route exists only when the mode is on as the app boots. */
    protected function accountSecurity($app): void
    {
        $app['config']->set('admin-panel.account_security.enabled', true);
    }

    #[DefineEnvironment('accountSecurity')]
    public function test_the_security_entry_is_placed_after_the_audit_log_for_who_already_saw_it(): void
    {
        $this->placeInSetup();
        $this->actingAs($this->superAdmin());

        $this->assertSame(['Dashboard', 'Setup', 'Units', 'Users', 'Roles', 'Audit', 'Sign-ins and passwords', 'Settings'], $this->menu());

        $other = $this->createUser(['email' => 'grace@example.com']);
        $other->syncRoles([$this->createRole('Readers', ['audit.view'])]);
        $this->actingAs($other);

        $this->assertNotContains('Sign-ins and passwords', $this->menu());
    }
}
