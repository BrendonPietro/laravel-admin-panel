{{-- The version a regular edit form was opened with (Forms\StaleForm). Inside the <form>. --}}
@props([
    // A BrendonPietro\AdminPanel\Audit\RecordVersion, opened before the form was filled.
    'version',
])

@use('BrendonPietro\AdminPanel\Forms\StaleForm')

{{-- Old input wins: after a refusal or a validation error it is still the version first opened. --}}
<input type="hidden" name="{{ StaleForm::HASH }}" value="{{ old(StaleForm::HASH, $version->hash) }}">
<input type="hidden" name="{{ StaleForm::ENTRY }}" value="{{ old(StaleForm::ENTRY, $version->entry) }}">
