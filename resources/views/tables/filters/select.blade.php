{{-- Select filter: $filter, $model (wire:model path), $id --}}
<x-admin-panel::select
    :name="'table_filter_'.$filter->name"
    :id="$id"
    :label="$filter->label()"
    :options="$filter->getOptions()"
    :multiple="$filter->isMultiple()"
    :searchable="$filter->isSearchable()"
    :placeholder="__('admin-panel::messages.table_filter_all')"
    :value="null"
    wire:model.live="{{ $model }}"
/>
