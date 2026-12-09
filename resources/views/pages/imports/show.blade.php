@php
    $title = __('admin-panel::messages.import_title', ['name' => $importer->label()]);
@endphp

<x-admin-panel::layout :title="$title" :breadcrumbs="[$title]">
    <livewire:admin-panel.imports.wizard :importer="$importer::key()" />
</x-admin-panel::layout>
