<?php

namespace BrendonPietro\AdminPanel\View\Components;

use BrendonPietro\AdminPanel\Icons\IconRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;

/**
 * Inline SVG icon: <x-admin-panel::icon name="house" size="sm" />.
 *
 * Decorative by default (aria-hidden). Pass a `label` when the icon is the
 * only content of a control and must be announced.
 */
class Icon extends Component
{
    public function __construct(
        public string $name,
        public ?string $label = null,
        public ?string $size = null,
    ) {}

    public function render(): View
    {
        return view('admin-panel::components.icon');
    }

    public function svg(ComponentAttributeBag $attributes): string
    {
        $svg = app(IconRegistry::class)->svg($this->name);

        if ($svg === null) {
            if (config('app.debug')) {
                throw new InvalidArgumentException("Admin panel icon [{$this->name}] not found.");
            }

            return '';
        }

        $classes = 'ap-icon'.($this->size !== null ? ' ap-icon--'.$this->size : '');

        $accessibility = $this->label !== null
            ? ['role' => 'img', 'aria-label' => $this->label]
            : ['aria-hidden' => 'true'];

        $extra = $attributes
            ->merge(['class' => $classes, 'focusable' => 'false', ...$accessibility])
            ->toHtml();

        return (string) preg_replace_callback(
            '/^<svg\b([^>]*)>/',
            function (array $match) use ($extra): string {
                // The sizing comes from CSS, and the class from the component.
                $own = preg_replace('/\s+(?:width|height|class)="[^"]*"/', '', $match[1]);

                return '<svg'.rtrim((string) $own).' '.$extra.'>';
            },
            $svg,
        );
    }
}
