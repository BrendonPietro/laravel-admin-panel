<?php

namespace BrendonPietro\AdminPanel\Tests\Unit;

use BrendonPietro\AdminPanel\Dashboard\Chart;
use BrendonPietro\AdminPanel\Dashboard\Delta;
use BrendonPietro\AdminPanel\Dashboard\Stat;
use BrendonPietro\AdminPanel\Formatting\Format;
use BrendonPietro\AdminPanel\Tests\TestCase;
use InvalidArgumentException;

class DashboardValuesTest extends TestCase
{
    // Delta ------------------------------------------------------------------------------

    public function test_delta_is_the_change_in_percent_of_the_previous_value(): void
    {
        $delta = Delta::between(123456, 100000);

        $this->assertSame([Delta::UP, 23.5, false, 'success'], [$delta->direction, $delta->percent, $delta->isNew, $delta->tone()]);
        $this->assertSame('+23.5%', $delta->label());
        $this->assertSame('arrow-up', $delta->icon());
        $this->assertSame('Up 23.5% from the previous period', $delta->description());

        $delta = Delta::between(80, 100);
        $this->assertSame([Delta::DOWN, -20.0, 'danger', '−20%', 'arrow-down'], [$delta->direction, $delta->percent, $delta->tone(), $delta->label(), $delta->icon()]);
    }

    public function test_whether_going_up_is_good_sets_the_tone(): void
    {
        $this->assertSame('danger', Delta::between(120, 100, increaseIsGood: false)->tone());
        $this->assertSame('success', Delta::between(80, 100, increaseIsGood: false)->tone());
        $this->assertSame('neutral', Delta::between(100, 100, increaseIsGood: false)->tone());
    }

    public function test_no_change_is_flat(): void
    {
        $delta = Delta::between(100, 100);
        $this->assertSame([Delta::FLAT, 0.0, 'neutral', '0%', 'minus'], [$delta->direction, $delta->percent, $delta->tone(), $delta->label(), $delta->icon()]);

        // A change that rounds to 0.0% has no arrow either.
        $this->assertSame(Delta::FLAT, Delta::between(1000.4, 1000)->direction);
    }

    public function test_a_previous_value_of_zero_is_new_instead_of_a_division_by_zero(): void
    {
        $delta = Delta::between(5, 0);
        $this->assertSame([Delta::UP, null, true, 'success'], [$delta->direction, $delta->percent, $delta->isNew, $delta->tone()]);
        $this->assertSame('new', $delta->label());
        $this->assertSame('New: nothing in the previous period', $delta->description());

        $delta = Delta::between(-5, 0.0);
        $this->assertSame([Delta::DOWN, null, true, 'danger'], [$delta->direction, $delta->percent, $delta->isNew, $delta->tone()]);

        $delta = Delta::between(0, 0);
        $this->assertSame([Delta::FLAT, 0.0, false, '0%'], [$delta->direction, $delta->percent, $delta->isNew, $delta->label()]);
    }

    public function test_negative_values_compare_against_the_size_of_the_previous_one(): void
    {
        // A loss that shrank went up.
        $this->assertSame([Delta::UP, 50.0], [Delta::between(-50, -100)->direction, Delta::between(-50, -100)->percent]);
        $this->assertSame([Delta::DOWN, -50.0], [Delta::between(-150, -100)->direction, Delta::between(-150, -100)->percent]);
        $this->assertSame([Delta::UP, 150.0], [Delta::between(50, -100)->direction, Delta::between(50, -100)->percent]);
        $this->assertSame([Delta::DOWN, -200.0], [Delta::between(-100, 100)->direction, Delta::between(-100, 100)->percent]);
    }

    public function test_there_is_no_delta_without_both_values(): void
    {
        $this->assertNull(Delta::between(null, 100));
        $this->assertNull(Delta::between(100, null));
        $this->assertNull(Stat::make(100)->delta());
    }

    public function test_delta_labels_follow_the_locale(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame('+23,5%', Delta::between(123456, 100000)->label());
        $this->assertSame('novo', Delta::between(5, 0)->label());
        $this->assertSame('Caiu 20% em relação ao período anterior', Delta::between(80, 100)->description());
    }

    // Formats ----------------------------------------------------------------------------

    public function test_formats(): void
    {
        config(['admin-panel.forms.currency.symbol' => 'R$']);
        app()->setLocale('pt_BR');

        $this->assertSame('R$ 1.234,56', Format::money()->format(123456));
        $this->assertSame('R$ -5,00', Format::money()->format(-500));
        $this->assertSame('US$ 1.234,56', Format::money('US$')->format(123456));
        $this->assertSame('1,5 kg', Format::weight()->format(1500));
        $this->assertSame('0,35 kg', Format::weight()->format(350));
        $this->assertSame('1.500 g', Format::weight('g')->format(1500));
        $this->assertSame('12.346', Format::number()->format(12345.6));
        $this->assertSame('12.345,6', Format::number(1)->format(12345.6));
        $this->assertSame('12,5%', Format::percent()->format(12.5));
        $this->assertSame('12%', Format::percent()->format(12));
        $this->assertSame('-3,25%', Format::percent(2)->format(-3.25));
        $this->assertSame('', Format::money()->format(null));
        $this->assertSame('', Format::number()->format('abc'));

        app()->setLocale('en');
        $this->assertSame('R$ 1,234.56', Format::money()->format(123456));
        $this->assertSame('12.5%', Format::percent()->format(12.5));
    }

    public function test_formats_tell_the_browser_how_to_show_values(): void
    {
        config(['admin-panel.forms.currency.symbol' => 'R$']);

        $this->assertSame(['type' => 'money', 'scale' => 2, 'minDecimals' => 2, 'maxDecimals' => 2, 'prefix' => 'R$ ', 'suffix' => ''], Format::money()->toArray());
        $this->assertSame(['type' => 'weight', 'scale' => 3, 'minDecimals' => 0, 'maxDecimals' => 3, 'prefix' => '', 'suffix' => ' kg'], Format::weight()->toArray());
        $this->assertSame(['type' => 'weight', 'scale' => 0, 'minDecimals' => 0, 'maxDecimals' => 0, 'prefix' => '', 'suffix' => ' g'], Format::weight('g')->toArray());
        $this->assertSame(['type' => 'number', 'scale' => 0, 'minDecimals' => 1, 'maxDecimals' => 1, 'prefix' => '', 'suffix' => ''], Format::number(1)->toArray());
        $this->assertSame(['type' => 'percent', 'scale' => 0, 'minDecimals' => 0, 'maxDecimals' => 1, 'prefix' => '', 'suffix' => '%'], Format::percent()->toArray());
    }

    public function test_stats_format_their_value(): void
    {
        config(['admin-panel.forms.currency.symbol' => 'R$']);

        $this->assertSame('R$ 1,234.56', Stat::make(123456)->money()->formatted());
        $this->assertSame('1.5 kg', Stat::make(1500)->weight()->formatted());
        $this->assertSame('42', Stat::make(42)->formatted());
        $this->assertSame('—', Stat::make(null)->money()->formatted());
    }

    // Chart data -------------------------------------------------------------------------

    public function test_chart_data_has_a_documented_shape(): void
    {
        config(['admin-panel.forms.currency.symbol' => 'R$']);
        app()->setLocale('pt_BR');

        $chart = Chart::bar()->stacked()
            ->labels(collect(['jan', 'fev']))
            ->dataset('Bolos', [120000, '98000.0'])
            ->dataset('Doces', [null, 'x'], color: 'danger')
            ->dataset('Outros', [1, 2], color: 3)
            ->money();

        $this->assertSame([
            'type' => 'bar',
            'stacked' => true,
            'sparkline' => false,
            'locale' => 'pt-BR',
            'labels' => ['jan', 'fev'],
            'datasets' => [
                ['label' => 'Bolos', 'data' => [120000, 98000.0], 'color' => null],
                ['label' => 'Doces', 'data' => [null, null], 'color' => 'danger'],
                ['label' => 'Outros', 'data' => [1, 2], 'color' => '3'],
            ],
            'format' => ['type' => 'money', 'scale' => 2, 'minDecimals' => 2, 'maxDecimals' => 2, 'prefix' => 'R$ ', 'suffix' => ''],
        ], $chart->toArray());

        // The same thing as JSON, for the browser.
        $this->assertJson(json_encode($chart->toArray(), JSON_THROW_ON_ERROR));
        $this->assertFalse($chart->isEmpty());
        $this->assertTrue(Chart::line()->labels(['a'])->dataset('x', [null])->isEmpty());
        $this->assertTrue(Chart::doughnut()->isEmpty());
    }

    public function test_chart_colors_are_names_or_palette_positions_not_css(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Chart::line()->dataset('Sales', [1], color: '#ff0000');
    }

    public function test_a_sparkline_needs_two_points(): void
    {
        $this->assertNull(Stat::make(1)->sparkline([1])->sparklineChart('Sales'));

        $chart = Stat::make(1)->weight()->sparkline([1000, 1500])->sparklineChart('Sales')->toArray();
        $this->assertSame(['line', true, ['0', '1'], [1000, 1500], 'weight'], [$chart['type'], $chart['sparkline'], $chart['labels'], $chart['datasets'][0]['data'], $chart['format']['type']]);
    }
}
