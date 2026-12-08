<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Icons\IconRegistry;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

class IconTest extends TestCase
{
    public function test_it_renders_a_decorative_inline_svg(): void
    {
        $html = Blade::render('<x-admin-panel::icon name="house" size="sm" class="extra" />');

        $this->assertStringStartsWith('<svg', $html);
        $this->assertStringContainsString('class="ap-icon ap-icon--sm extra"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('focusable="false"', $html);
        $this->assertStringContainsString('viewBox="0 0 24 24"', $html);
        $this->assertStringNotContainsString('width="24"', $html);
    }

    public function test_labelled_icon_is_announced(): void
    {
        $html = Blade::render('<x-admin-panel::icon name="menu" label="Open menu" />');

        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString('aria-label="Open menu"', $html);
        $this->assertStringNotContainsString('aria-hidden', $html);
    }

    public function test_every_bundled_icon_is_a_valid_svg(): void
    {
        $files = glob(__DIR__.'/../../resources/icons/*.svg');

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $svg = file_get_contents($file);

            $this->assertStringStartsWith('<svg', trim($svg), basename($file));
            $this->assertStringContainsString('viewBox="0 0 24 24"', $svg, basename($file));
        }
    }

    public function test_unknown_icon_throws_in_debug_mode(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('Admin panel icon [does-not-exist] not found.');

        Blade::render('<x-admin-panel::icon name="does-not-exist" />');
    }

    public function test_unknown_icon_renders_nothing_in_production(): void
    {
        config(['app.debug' => false]);

        $this->assertSame('', trim(Blade::render('<x-admin-panel::icon name="does-not-exist" />')));
    }

    public function test_icon_names_cannot_leave_the_icon_directory(): void
    {
        $registry = $this->app->make(IconRegistry::class);

        $this->assertNull($registry->svg('../composer'));
        $this->assertNull($registry->svg('..\\composer'));
        $this->assertNull($registry->svg('House'));
    }

    public function test_apps_can_add_and_override_icons(): void
    {
        $directory = sys_get_temp_dir().'/admin-panel-icons-'.uniqid();
        mkdir($directory);
        file_put_contents($directory.'/house.svg', '<svg viewBox="0 0 24 24"><path d="M1 1"/></svg>');
        file_put_contents($directory.'/cake.svg', '<svg viewBox="0 0 24 24"><path d="M2 2"/></svg>');

        try {
            AdminPanel::icons($directory);
            $registry = $this->app->make(IconRegistry::class);

            $this->assertStringContainsString('M1 1', $registry->svg('house'));
            $this->assertStringContainsString('M2 2', $registry->svg('cake'));
            $this->assertTrue($registry->has('menu'));
        } finally {
            array_map('unlink', glob($directory.'/*.svg'));
            rmdir($directory);
        }
    }
}
