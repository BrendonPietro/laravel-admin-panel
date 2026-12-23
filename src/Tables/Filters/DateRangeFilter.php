<?php

namespace BrendonPietro\AdminPanel\Tables\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * From / until dates (either may be empty), inclusive.
 *
 *     DateRangeFilter::make('delivery_date', __('orders.delivery_date'))->shortcuts(),
 */
class DateRangeFilter extends Filter
{
    public const SHORTCUTS = ['today', 'week', 'month'];

    /** @var list<string> */
    protected array $shortcuts = [];

    protected int $weekStartsOn = Carbon::MONDAY;

    /**
     * Buttons that fill the range with today, this week or this month (in the
     * app's time zone).
     *
     * @param  list<string>  $shortcuts  of SHORTCUTS, in the order shown
     * @param  int  $weekStartsOn  Carbon::MONDAY by default
     */
    public function shortcuts(array $shortcuts = self::SHORTCUTS, int $weekStartsOn = Carbon::MONDAY): static
    {
        $this->shortcuts = array_values(array_intersect($shortcuts, self::SHORTCUTS));
        $this->weekStartsOn = $weekStartsOn;

        return $this;
    }

    /**
     * @return array<string, array{from: string, until: string}>
     */
    public function getShortcuts(): array
    {
        $ranges = [];

        foreach ($this->shortcuts as $shortcut) {
            $today = Carbon::today();

            [$from, $until] = match ($shortcut) {
                'today' => [$today, $today],
                'week' => [$today->copy()->startOfWeek($this->weekStartsOn), $today->copy()->endOfWeek(($this->weekStartsOn + 6) % 7)],
                'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            };

            $ranges[$shortcut] = ['from' => $from->format('Y-m-d'), 'until' => $until->format('Y-m-d')];
        }

        return $ranges;
    }

    /**
     * @return array{from: string, until: string}
     */
    public function normalize(mixed $value): array
    {
        $value = is_array($value) ? $value : [];

        return [
            'from' => $this->date($value['from'] ?? null),
            'until' => $this->date($value['until'] ?? null),
        ];
    }

    public function isActive(mixed $value): bool
    {
        return is_array($value) && (($value['from'] ?? '') !== '' || ($value['until'] ?? '') !== '');
    }

    protected function applyDefault(Builder $query, mixed $value): void
    {
        $column = $this->qualifiedColumn($query);

        if ($value['from'] !== '') {
            $query->whereDate($column, '>=', $value['from']);
        }

        if ($value['until'] !== '') {
            $query->whereDate($column, '<=', $value['until']);
        }
    }

    public function view(): string
    {
        return 'admin-panel::tables.filters.date-range';
    }

    public function describe(mixed $value): string
    {
        $format = (string) __('admin-panel::messages.date_format');
        $from = $value['from'] !== '' ? Carbon::parse($value['from'])->translatedFormat($format) : null;
        $until = $value['until'] !== '' ? Carbon::parse($value['until'])->translatedFormat($format) : null;

        return match (true) {
            $from !== null && $until !== null => $from.' – '.$until,
            $from !== null => __('admin-panel::messages.table_date_from_value', ['date' => $from]),
            default => __('admin-panel::messages.table_date_until_value', ['date' => $until]),
        };
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value);

        return $date !== null && $date->format('Y-m-d') === $value ? $value : '';
    }
}
