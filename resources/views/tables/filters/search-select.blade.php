{{-- Search-on-the-server filter: $filter, $model (wire:model path), $id, $value --}}
<x-admin-panel::select
    :name="'table_filter_'.$filter->name"
    :id="$id"
    :label="$filter->label()"
    :options="$filter->selectedOptions($value)"
    searchable
    :remote-search="['searchFilterOptions', $filter->name]"
    :placeholder="__('admin-panel::messages.table_filter_all')"
    :value="null"
    wire:model.live="{{ $model }}"
/>
