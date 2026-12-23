<?php

namespace BrendonPietro\AdminPanel\Forms;

use BrendonPietro\AdminPanel\Audit\RecordChange;
use BrendonPietro\AdminPanel\Audit\RecordVersion;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * What GuardsStaleRecords does, for a regular (not Livewire) edit form: the
 * form carries the version it was opened with
 * (<x-admin-panel::record-version :version="…" />), the controller saves with
 * RecordVersion::saveIfCurrent() and a refused save goes back to the form with
 * what was typed:
 *
 *     return redirect()->route('products.edit', $product)
 *         ->withInput()
 *         ->with(StaleForm::NOTICE, StaleForm::refuse($request, $product));
 *
 * where the view has <x-admin-panel::stale-notice :notice="session(StaleForm::NOTICE)" … />
 */
final class StaleForm
{
    public const HASH = '_record_version';

    public const ENTRY = '_record_entry';

    /** Session key of the notice. */
    public const NOTICE = 'admin-panel.stale';

    /**
     * The version the form was sent with; one sent without it matches nothing.
     */
    public static function version(Request $request): RecordVersion
    {
        return new RecordVersion((string) $request->input(self::HASH), (int) $request->input(self::ENTRY));
    }

    /**
     * Says who changed the record: a toast, and the notice for the form.
     *
     * @param  bool  $gone  the record no longer exists
     * @return array{messages: list<string>, attempt: int, gone: bool}
     */
    public static function refuse(Request $request, Model|string $record, bool $gone = false, ?string $label = null): array
    {
        $sentence = RecordChange::since(self::version($request)->entry, $record, $label)->sentence();

        AdminPanel::toast()->error($sentence.' '.__('admin-panel::messages.stale_nothing_saved'));

        return ['messages' => [$sentence], 'attempt' => 1, 'gone' => $gone];
    }
}
