{{-- Date range filter: $filter, $model (wire:model path), $id, $value --}}
<fieldset class="ap-table-date-range">
    <legend class="ap-label">{{ $filter->label() }}</legend>
    <div class="ap-table-date-range__inputs">
        <div class="ap-field">
            <div class="ap-control ap-control--date">
                <input type="date" class="ap-input" id="{{ $id }}-from" wire:model.live.blur="{{ $model }}.from">
            </div>
            <label class="ap-field__hint" for="{{ $id }}-from">{{ __('admin-panel::messages.table_date_from') }}</label>
        </div>
        <div class="ap-field">
            <div class="ap-control ap-control--date">
                <input type="date" class="ap-input" id="{{ $id }}-until" wire:model.live.blur="{{ $model }}.until">
            </div>
            <label class="ap-field__hint" for="{{ $id }}-until">{{ __('admin-panel::messages.table_date_until') }}</label>
        </div>
    </div>
    @if ($filter->getShortcuts() !== [])
        <div class="ap-table-date-range__shortcuts">
            @foreach ($filter->getShortcuts() as $shortcut => $range)
                <button
                    type="button"
                    class="ap-btn ap-btn--outline ap-btn--sm"
                    aria-pressed="{{ $value === $range ? 'true' : 'false' }}"
                    wire:click="applyFilterShortcut(@js($filter->name), @js($shortcut))"
                >{{ __('admin-panel::messages.table_date_shortcut_'.$shortcut) }}</button>
            @endforeach
        </div>
    @endif
</fieldset>
