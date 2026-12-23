<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use BrendonPietro\AdminPanel\Audit\AuditPresenter;
use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Models\AuditLog;
use Illuminate\Contracts\View\View;

/**
 * Access → Audit: the list (a Livewire table) and the details of one entry.
 */
class AuditPageController
{
    public function index(): View
    {
        return view('admin-panel::pages.audit.index');
    }

    public function show(AuditLog $log, AuditPresenter $present): View
    {
        abort_if(AccountSecurity::enabled() && ! AccountSecurity::isSuperAdmin() && in_array($log->event, AccountSecurity::EVENTS, true), 403);

        return view('admin-panel::pages.audit.show', [
            'log' => $log,
            'present' => $present,
            'changes' => $present->changes($log),
            'properties' => $present->properties($log),
        ]);
    }
}
