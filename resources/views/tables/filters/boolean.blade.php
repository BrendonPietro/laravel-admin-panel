{{-- Yes / no filter: $filter, $model (wire:model path), $id --}}
<x-admin-panel::select
    :name="'table_filter_'.$filter->name"
    :id="$id"
    :label="$filter->label()"
    :options="$filter->getOptions()"
    :placeholder="false"
    :value="null"
    wire:model.live="{{ $model }}"
/>
