<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Export;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The signed-in user's queued exports and their downloads (each user sees only their own).
 */
class ExportController
{
    public function index(): View
    {
        return view('admin-panel::pages.exports.index', [
            'exports' => Export::query()
                ->where('user_id', $this->userId())
                ->latest('id')
                ->limit(30)
                ->get(),
            'keepDays' => (int) config('admin-panel.exports.keep_days', 7),
        ]);
    }

    public function download(Export $export): StreamedResponse
    {
        abort_unless($export->user_id !== null && $export->user_id === $this->userId(), 404);
        abort_unless($export->isReady(), 404);

        return Storage::disk($export->disk)->download((string) $export->path, $export->file_name);
    }

    private function userId(): ?string
    {
        $user = AdminPanel::user();

        return $user ? (string) $user->getAuthIdentifier() : null;
    }
}
