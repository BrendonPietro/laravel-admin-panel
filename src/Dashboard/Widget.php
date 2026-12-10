<?php

namespace BrendonPietro\AdminPanel\Dashboard;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Component;
use Throwable;

/**
 * A card of the panel home. Extend StatWidget, ListWidget or ChartWidget and
 * register it with AdminPanel::widgets([...]) (or config admin-panel.dashboard.widgets):
 *
 *     class OrdersThisWeek extends StatWidget
 *     {
 *         protected static string $title = 'orders.this_week';   // translation key or text
 *         protected static ?string $permission = 'orders.view';
 *         protected static int $columns = 3;                     // of 12, on large screens
 *         protected static ?int $cacheFor = 300;                 // seconds
 *
 *         protected function stat(): Stat { ... }
 *     }
 *
 * Widgets load after the page (Livewire lazy loading, with a skeleton), each in
 * its own request, so a slow one doesn't hold the others. An exception while
 * loading shows an error state (and is reported) instead of breaking the page.
 */
abstract class Widget extends Component
{
    /** Translation key or text. */
    protected static string $title = '';

    /** Gate ability needed to see the widget (e.g. "orders.view"); null: everyone in the panel. */
    protected static ?string $permission = null;

    /** Width on large screens, in columns of 12. On phones widgets take the full width. */
    protected static int $columns = 4;

    /** Position on the dashboard: lower first; widgets with the same order keep the registration order. */
    protected static int $order = 0;

    /** Load after the page, showing a skeleton (false: render with the page). */
    protected static bool $lazy = true;

    /** Seconds to keep the data in the cache (null: no cache). */
    protected static ?int $cacheFor = null;

    /** Seconds between refreshes while the page is open (null: no polling). */
    protected static ?int $pollEvery = null;

    /** The widget's type, for its view and skeleton: stat, list or chart. */
    abstract protected static function type(): string;

    /**
     * Loads what the widget shows (a Stat, list items or a Chart).
     */
    abstract protected function load(): mixed;

    // Definition ----------------------------------------------------------------------

    /** Unique name of the widget (its cache key and HTML id). */
    public static function key(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public static function title(): string
    {
        return static::$title === '' ? '' : (string) __(static::$title);
    }

    public static function permission(): ?string
    {
        return static::$permission;
    }

    public static function columns(): int
    {
        return max(1, min(12, static::$columns));
    }

    public static function order(): int
    {
        return static::$order;
    }

    public static function isLazy(): bool
    {
        return static::$lazy;
    }

    public static function canView(): bool
    {
        return static::permission() === null || Gate::allows(static::permission());
    }

    /**
     * Grid classes of the widget's cell: full width on phones, half (or full) on
     * tablets, its columns from large screens up; narrow widgets (3 columns or
     * fewer) take half the row until extra-large screens, where the sidebar
     * leaves room for them.
     */
    public static function gridClasses(): string
    {
        $columns = static::columns();

        return implode(' ', [
            'ap-col-12',
            'ap-col-md-'.($columns <= 6 ? 6 : 12),
            'ap-col-lg-'.($columns <= 3 ? 6 : $columns),
            'ap-col-xl-'.$columns,
        ]);
    }

    // Livewire -------------------------------------------------------------------------

    public function mount(): void
    {
        if (! static::canView()) {
            abort(403);
        }
    }

    public function render(): View
    {
        $data = null;
        $failed = false;

        try {
            $data = $this->cachedData();
        } catch (Throwable $exception) {
            report($exception);
            $failed = true;
        }

        return view('admin-panel::dashboard.'.static::type(), array_merge([
            'widgetKey' => static::key(),
            'title' => static::title(),
            'pollEvery' => static::$pollEvery,
            'failed' => $failed,
        ], $failed ? $this->failedViewData() : $this->viewData($data)));
    }

    /**
     * Skeleton shown until the widget loads.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('admin-panel::dashboard.placeholder', [
            'widgetKey' => static::key(),
            'title' => static::title(),
            'type' => static::type(),
            ...$this->placeholderData(),
        ]);
    }

    /**
     * Extra variables of the skeleton, so it takes about the loaded widget's height.
     *
     * @return array<string, mixed>
     */
    protected function placeholderData(): array
    {
        return [];
    }

    /**
     * Variables of the widget's view from the loaded data.
     *
     * @return array<string, mixed>
     */
    abstract protected function viewData(mixed $data): array;

    /**
     * Variables the view needs when loading failed (e.g. the chart's filters).
     *
     * @return array<string, mixed>
     */
    protected function failedViewData(): array
    {
        return [];
    }

    // Cache ----------------------------------------------------------------------------

    protected function cachedData(): mixed
    {
        if (static::$cacheFor === null || static::$cacheFor <= 0) {
            return $this->load();
        }

        return Cache::remember($this->cacheKey(), static::$cacheFor, fn () => $this->load());
    }

    /**
     * The data is shared by everyone who sees the widget; add the user to the
     * variant when it depends on who is looking.
     */
    protected function cacheKey(): string
    {
        return 'admin-panel:widget:'.static::key().':'.app()->getLocale().':'.md5((string) json_encode($this->cacheVariant()));
    }

    /**
     * What changes the data besides the widget itself (e.g. the chart's filter).
     *
     * @return array<string, mixed>
     */
    protected function cacheVariant(): array
    {
        return [];
    }
}
