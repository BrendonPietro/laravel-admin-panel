<?php

namespace BrendonPietro\AdminPanel\Dashboard;

/**
 * A Chart.js chart (line, bar or doughnut), optionally with a filter such as
 * the period, which reloads only this widget:
 *
 *     class SalesByMonth extends ChartWidget
 *     {
 *         protected static string $title = 'sales.by_month';
 *
 *         protected function filters(): array
 *         {
 *             return ['30d' => 'sales.last_30_days', '12m' => 'sales.last_12_months'];
 *         }
 *
 *         protected function chart(?string $filter): Chart
 *         {
 *             return Chart::line()->labels($months)->dataset(__('sales.title'), $totals)->money();
 *         }
 *     }
 *
 * The first filter is the default.
 */
abstract class ChartWidget extends Widget
{
    protected static int $columns = 6;

    /** The chosen filter (a key of filters()). */
    public string $filter = '';

    /**
     * Options of the filter shown in the header: value => translation key or text.
     *
     * @return array<string, string>
     */
    protected function filters(): array
    {
        return [];
    }

    abstract protected function chart(?string $filter): Chart;

    protected static function type(): string
    {
        return 'chart';
    }

    public function mount(): void
    {
        parent::mount();

        $this->filter = $this->validFilter($this->filter);
    }

    public function updatedFilter(): void
    {
        $this->filter = $this->validFilter($this->filter);
    }

    protected function load(): mixed
    {
        return $this->chart($this->filter === '' ? null : $this->filter);
    }

    protected function cacheVariant(): array
    {
        return ['filter' => $this->filter];
    }

    protected function viewData(mixed $data): array
    {
        /** @var Chart $data */
        return [
            'chart' => $data,
            'filters' => $this->filterOptions(),
        ];
    }

    protected function failedViewData(): array
    {
        return ['filters' => $this->filterOptions()];
    }

    /** The skeleton's header has the filter too (disabled), like the loaded widget. */
    protected function placeholderData(): array
    {
        return ['filters' => $this->filterOptions()];
    }

    /**
     * @return array<string, string>
     */
    private function filterOptions(): array
    {
        return array_map(fn (string $label) => (string) __($label), $this->filters());
    }

    private function validFilter(string $filter): string
    {
        $filters = array_map('strval', array_keys($this->filters()));

        return in_array($filter, $filters, true) ? $filter : ($filters[0] ?? '');
    }
}
