<?php

namespace BrendonPietro\AdminPanel\Dashboard;

use InvalidArgumentException;

/**
 * The widgets of the panel home, declared by the app (AdminPanel::widgets()
 * or config admin-panel.dashboard.widgets).
 */
class WidgetRegistry
{
    /** @var list<class-string<Widget>> */
    protected array $widgets = [];

    /**
     * @param  class-string<Widget>  ...$widgets
     */
    public function add(string ...$widgets): static
    {
        foreach ($widgets as $widget) {
            if (! is_subclass_of($widget, Widget::class)) {
                throw new InvalidArgumentException("[{$widget}] is not a dashboard widget (it must extend ".Widget::class.').');
            }

            if (! in_array($widget, $this->widgets, true)) {
                $this->widgets[] = $widget;
            }
        }

        return $this;
    }

    /**
     * Every widget, config first, in order.
     *
     * @return list<class-string<Widget>>
     */
    public function all(): array
    {
        $widgets = array_values(array_unique([...(array) config('admin-panel.dashboard.widgets', []), ...$this->widgets]));

        foreach ($widgets as $widget) {
            if (! is_subclass_of($widget, Widget::class)) {
                throw new InvalidArgumentException("[{$widget}] is not a dashboard widget (it must extend ".Widget::class.').');
            }
        }

        // By order, then as declared.
        $positions = array_flip($widgets);
        usort($widgets, fn (string $a, string $b) => [$a::order(), $positions[$a]] <=> [$b::order(), $positions[$b]]);

        return $widgets;
    }

    /**
     * The widgets the signed-in user may see.
     *
     * @return list<class-string<Widget>>
     */
    public function visible(): array
    {
        return array_values(array_filter($this->all(), fn (string $widget) => $widget::canView()));
    }
}
