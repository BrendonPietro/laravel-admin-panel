{{-- Date range filter: $filter, $model (wire:model path), $id --}}
<fieldset class="ap-table-date-range">
    <legend class="ap-label">{{ $filter->label() }}</legend>
    <div class="ap-table-date-range__inputs">
        <div class="ap-field">
            <label class="ap-field__hint" for="{{ $id }}-from">{{ __('admin-panel::messages.table_date_from') }}</label>
            <input type="date" class="ap-input" id="{{ $id }}-from" wire:model.live.blur="{{ $model }}.from">
        </div>
        <div class="ap-field">
            <label class="ap-field__hint" for="{{ $id }}-until">{{ __('admin-panel::messages.table_date_until') }}</label>
            <input type="date" class="ap-input" id="{{ $id }}-until" wire:model.live.blur="{{ $model }}.until">
        </div>
    </div>
</fieldset>
