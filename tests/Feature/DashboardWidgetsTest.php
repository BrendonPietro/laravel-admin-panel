<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Dashboard\ListItem;
use BrendonPietro\AdminPanel\Dashboard\WidgetRegistry;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\Dashboard\AmountList;
use BrendonPietro\AdminPanel\Tests\Dashboard\BrokenList;
use BrendonPietro\AdminPanel\Tests\Dashboard\ReportsStat;
use BrendonPietro\AdminPanel\Tests\Dashboard\SalesChart;
use BrendonPietro\AdminPanel\Tests\Dashboard\SalesChartWide;
use BrendonPietro\AdminPanel\Tests\Dashboard\SalesStat;
use BrendonPietro\AdminPanel\Tests\Dashboard\SalesStatWithSparkline;
use BrendonPietro\AdminPanel\Tests\Dashboard\TeamList;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Exceptions;
use InvalidArgumentException;
use Livewire\Livewire;
use RuntimeException;
use stdClass;

class DashboardWidgetsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        config(['admin-panel.forms.currency.symbol' => 'R$']);
        app('translator')->addLines(['dashboard-test.sales_title' => 'Sales this month'], 'en');
        app('translator')->addLines(['dashboard-test.sales_title' => 'Vendas do mês'], 'pt_BR');
        AdminPanel::permissions(fn (PermissionRegistry $permissions) => $permissions->module('reports')->action('view'));

        TeamList::$items = [];
        SalesChart::$loads = 0;
        SalesChart::$empty = false;
    }

    private function staff(array $permissions = []): User
    {
        static $count = 0;
        $count++;

        $user = $this->createUser(['email' => "staff{$count}@example.com"]);
        $user->syncRoles([$this->createRole("Staff {$count}", $permissions)]);

        return $user;
    }

    // Registry ---------------------------------------------------------------------------

    public function test_widgets_come_in_their_order_then_as_declared_and_filtered_by_permission(): void
    {
        config(['admin-panel.dashboard.widgets' => [SalesChart::class]]);
        AdminPanel::widgets([SalesStat::class, TeamList::class]);
        AdminPanel::widgets(ReportsStat::class);
        AdminPanel::widgets(SalesStat::class); // twice is once

        $registry = app(WidgetRegistry::class);

        // ReportsStat -5, then order 0 as declared (config first), then SalesStat 10.
        $this->assertSame([ReportsStat::class, SalesChart::class, TeamList::class, SalesStat::class], $registry->all());

        $this->actingAs($this->staff());
        $this->assertSame([SalesChart::class, TeamList::class, SalesStat::class], $registry->visible());

        $this->actingAs($this->staff(['reports.view']));
        $this->assertSame([ReportsStat::class, SalesChart::class, TeamList::class, SalesStat::class], $registry->visible());
    }

    public function test_only_widgets_can_be_registered(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AdminPanel::widgets(stdClass::class);
    }

    public function test_widgets_define_their_grid_width(): void
    {
        $this->assertSame('ap-col-12 ap-col-md-6 ap-col-lg-6 ap-col-xl-3', SalesStat::gridClasses());
        $this->assertSame('ap-col-12 ap-col-md-6 ap-col-lg-6 ap-col-xl-6', SalesChart::gridClasses());
        $this->assertSame('ap-col-12 ap-col-md-12 ap-col-lg-8 ap-col-xl-8', SalesChartWide::gridClasses());
        $this->assertSame('sales-chart', SalesChart::key());
        $this->assertSame('Sales by month', SalesChart::title());
    }

    // Dashboard page ---------------------------------------------------------------------

    public function test_the_dashboard_without_widgets_shows_a_friendly_empty_state(): void
    {
        $this->actingAs($this->staff())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Indicators show up here once the system adds them');

        AdminPanel::widgets(ReportsStat::class);

        $this->get('/admin')->assertOk()->assertSee('There are no indicators for your role yet.');
    }

    public function test_the_dashboard_renders_the_visible_widgets_in_a_grid_lazily(): void
    {
        AdminPanel::widgets([SalesStat::class, SalesChart::class, ReportsStat::class]);

        $response = $this->actingAs($this->staff(['reports.view']))->get('/admin')->assertOk();

        $response->assertSeeInOrder(['ap-col-12 ap-col-md-6 ap-col-lg-6 ap-col-xl-3', 'Late payments', 'Sales by month', 'Sales this month'], false);

        // Lazy widgets: a skeleton that loads when it comes into view.
        $response->assertSee('aria-busy="true"', false);
        $response->assertSee('x-intersect="$wire.__lazyLoad', false);
        $response->assertSee('ap-chart-skeleton', false);
        $this->assertSame(0, SalesChart::$loads);

        // Not lazy: rendered with the page.
        $response->assertSee('ap-stat__value', false);
        $response->assertSee('new');
    }

    public function test_widgets_the_user_may_not_see_are_left_out_and_refuse_to_load(): void
    {
        AdminPanel::widgets([SalesStat::class, ReportsStat::class]);
        $user = $this->staff();

        $this->actingAs($user)->get('/admin')->assertOk()->assertSee('Sales this month')->assertDontSee('Late payments');

        Livewire::actingAs($user)->test(ReportsStat::class)->assertForbidden();
    }

    // Stat -------------------------------------------------------------------------------

    public function test_stat_widget_shows_the_value_the_change_and_the_extras(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(SalesStat::class)
            ->assertSee('R$ 1,234.56')
            ->assertSee('+23.5%')
            ->assertSee('Up 23.5% from the previous period (previously R$ 1,000.00)')
            ->assertSee('vs. last month')
            ->assertSeeHtml('ap-stat__delta--success')
            ->assertSeeHtml('href="/admin/orders"')
            ->assertSeeHtml('wire:poll.30s')
            ->assertSeeHtml('x-data="apChart(')
            ->assertSeeHtml('ap-chart--sparkline');
    }

    public function test_stat_widget_compared_with_zero_is_new_and_rising_can_be_bad(): void
    {
        $this->actingAs($this->staff(['reports.view']));

        Livewire::test(ReportsStat::class)
            ->assertSee('new')
            ->assertSee('New: nothing in the previous period')
            ->assertSeeHtml('ap-stat__delta--danger')
            ->assertDontSeeHtml('wire:poll')
            ->assertDontSeeHtml('apChart');
    }

    // List -------------------------------------------------------------------------------

    public function test_list_widget_shows_up_to_its_limit_and_a_link_to_all(): void
    {
        $this->actingAs($this->staff());
        TeamList::$items = [
            ListItem::make('Ada Lovelace')->subtitle('Engineering')->meta('Today')->badge('Admin', 'primary')->url('/admin/users/1'),
            ListItem::make('Grace Hopper')->meta('Yesterday'),
            ListItem::make('Alan Turing'),
            ListItem::make('Katherine Johnson'),
        ];

        Livewire::test(TeamList::class)
            ->assertSeeInOrder(['Ada Lovelace', 'Engineering', 'Today', 'Admin', 'Grace Hopper', 'Yesterday', 'Alan Turing'])
            ->assertDontSee('Katherine Johnson')
            ->assertSeeHtml('class="ap-badge ap-badge--primary"')
            ->assertSeeHtml('href="/admin/users/1"')
            ->assertSeeHtml('href="/admin/users"')
            ->assertSee('View all');
    }

    public function test_a_list_widget_can_name_its_figures_once(): void
    {
        $this->actingAs($this->staff());
        AmountList::$items = [ListItem::make('Ada Lovelace')->meta('$ 10'), ListItem::make('Grace Hopper')->meta('$ 20')];

        // Without the comments Livewire leaves around each @if.
        $html = preg_replace('~<!--.*?-->~s', '', Livewire::test(AmountList::class)->html());

        // Once on screen, in the header; and with each figure for screen readers.
        $this->assertSame(1, substr_count($html, 'ap-widget__meta-label'));
        $this->assertSame(2, preg_match_all('~<span class="ap-sr-only">To receive</span>\s*\$ \d+~', $html));

        AmountList::$items = [ListItem::make('Alan Turing')];
        Livewire::test(AmountList::class)->assertDontSeeHtml('ap-widget__meta-label');
    }

    public function test_an_empty_list_widget_shows_the_empty_state(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(TeamList::class)->assertSee('Nothing here yet')->assertDontSeeHtml('ap-widget-list"');
    }

    public function test_a_widget_that_fails_shows_an_error_state_and_reports_it(): void
    {
        Exceptions::fake();
        $this->actingAs($this->staff());

        Livewire::test(BrokenList::class)
            ->assertOk()
            ->assertSee('Couldn’t load this')
            ->assertSee('Try again')
            ->assertSeeHtml('wire:click="$refresh"');

        Exceptions::assertReported(RuntimeException::class);
    }

    // Chart ------------------------------------------------------------------------------

    public function test_chart_widget_sends_its_data_and_an_accessible_table(): void
    {
        $this->actingAs($this->staff());

        $component = Livewire::test(SalesChart::class)
            ->assertSet('filter', '3m')
            ->assertSeeHtml('x-data="apChart(')
            ->assertSeeHtml('role="img"')
            ->assertSeeHtml('aria-label="Sales by month — line chart; the data is in the table that follows"')
            ->assertSeeHtml('<div class="ap-sr-only">')
            ->assertSeeInOrder(['<caption>Sales by month</caption>', 'M1', 'M2', 'M3', 'Sales', 'R$ 100.00', 'R$ 200.00', 'R$ 300.00'], false)
            ->assertSeeHtml('<option value="12m">Last 12 months</option>');

        // The payload Alpine receives (@js renders it as JSON.parse('…')).
        $this->assertMatchesRegularExpression('/apChart\(JSON\.parse\(.*\\\\u0022type\\\\u0022:\\\\u0022line\\\\u0022/', $component->html());
    }

    public function test_chart_filter_reloads_the_widget_and_falls_back_to_the_default(): void
    {
        $this->actingAs($this->staff());

        $component = Livewire::test(SalesChart::class)
            ->set('filter', '12m')
            ->assertSee('M12');

        $component->set('filter', 'everything')->assertSet('filter', '3m')->assertDontSee('M12');
    }

    public function test_chart_data_is_cached_per_filter(): void
    {
        $this->actingAs($this->staff());

        $component = Livewire::test(SalesChart::class);
        $this->assertSame(1, SalesChart::$loads);

        $component->call('$refresh');
        $this->assertSame(1, SalesChart::$loads);

        $component->set('filter', '12m');
        $this->assertSame(2, SalesChart::$loads);

        $component->set('filter', '3m');
        Livewire::test(SalesChart::class);
        $this->assertSame(2, SalesChart::$loads);

        // Per language too: labels and texts may be translated.
        app()->setLocale('pt_BR');
        Livewire::test(SalesChart::class);
        $this->assertSame(3, SalesChart::$loads);
    }

    public function test_a_chart_without_values_shows_the_empty_state(): void
    {
        $this->actingAs($this->staff());
        SalesChart::$empty = true;

        Livewire::test(SalesChart::class)
            ->assertSee('No data to show')
            ->assertDontSeeHtml('apChart')
            ->assertSeeHtml('wire:model.live="filter"');
    }

    public function test_the_skeleton_matches_the_widget_type(): void
    {
        $skeletons = [
            'stat' => (new SalesStat)->placeholder()->render(),
            'list' => (new TeamList)->placeholder()->render(),
            'chart' => (new SalesChart)->placeholder()->render(),
        ];

        foreach ($skeletons as $type => $html) {
            $this->assertStringContainsString('ap-widget--'.$type, $html);
            $this->assertStringContainsString('aria-busy="true"', $html);
            $this->assertStringContainsString('Loading…', $html);
            $this->assertStringNotContainsString('wire:poll', $html);
        }

        $this->assertStringContainsString('Sales this month', $skeletons['stat']);
        $this->assertStringContainsString('ap-chart-skeleton', $skeletons['chart']);

        // The list's skeleton is as tall as the list: one row per item it can show, and the footer.
        $this->assertSame(3, substr_count($skeletons['list'], 'class="ap-widget-list__item"'));
        $this->assertStringContainsString('ap-widget__view-all', $skeletons['list']);
        $this->assertStringNotContainsString('ap-widget__view-all', $skeletons['stat']);

        // The chart's header has its filter (disabled), as tall as the loaded one.
        $this->assertMatchesRegularExpression('/<select class="[^"]*ap-widget__filter" disabled[^>]*>\s*<option>Last 30 days<\/option>/', $skeletons['chart']);

        // A stat keeps its sparkline's room only when it says it has one.
        $this->assertStringNotContainsString('ap-chart--sparkline', $skeletons['stat']);
        $this->assertStringContainsString('ap-chart--sparkline', (new SalesStatWithSparkline)->placeholder()->render());
    }

    public function test_the_skeleton_carries_the_error_state_for_a_failed_lazy_request(): void
    {
        foreach ([new SalesStat, new TeamList, new SalesChart] as $widget) {
            $html = $widget->placeholder()->render();

            $this->assertMatchesRegularExpression('/<template data-ap-widget-failed>.*role="alert".*<\/template>/s', $html);
            $this->assertStringContainsString('Couldn’t load this', $html);
            $this->assertStringContainsString('Try again', $html);
            // Its button repeats the lazy load (the script), not a Livewire $refresh.
            $this->assertStringContainsString('data-ap-widget-retry', $html);
            $this->assertStringNotContainsString('wire:click', $html);
        }

        // A widget that loaded and failed on the server retries with $refresh.
        AdminPanel::widgets(BrokenList::class);
        Exceptions::fake();

        Livewire::actingAs($this->staff())->test(BrokenList::class)
            ->assertSeeHtml('wire:click="$refresh"')
            ->assertDontSeeHtml('data-ap-widget-retry');
    }

    public function test_titles_are_translation_keys(): void
    {
        $this->assertSame('Sales this month', SalesStat::title());

        App::setLocale('pt_BR');

        $this->assertSame('Vendas do mês', SalesStat::title());
        $this->assertStringContainsString('Vendas do mês', (new SalesStat)->placeholder()->render());
    }

    public function test_the_panel_has_its_own_expired_session_notice(): void
    {
        App::setLocale('pt_BR');

        $this->actingAs($this->staff())->get('/admin')->assertOk()
            ->assertSee("x-data=\"apModal('admin-panel-session-expired'", false)
            ->assertSee('Sua sessão terminou')
            ->assertSee('Entrar em outra aba');
    }
}
