@props([
    'title' => null,
    'description' => null,
])

<section {{ $attributes->class('ap-card') }}>
    @if ($title || isset($header))
        <header class="ap-card__header">
            <div>
                @if ($title)
                    <h2 class="ap-card__title">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="ap-card__description">{{ $description }}</p>
                @endif
            </div>

            {{ $header ?? '' }}
        </header>
    @endif

    <div class="ap-card__body">
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="ap-card__footer">{{ $footer }}</footer>
    @endisset
</section>
