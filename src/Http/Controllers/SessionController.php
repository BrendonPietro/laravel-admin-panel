<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Keeps an open panel signed in (resources/js/session.js): the request itself
 * extends the session, or signs the person in again with "remember me", and the
 * answer gives the page the CSRF token that goes with it.
 *
 * The route is a panel page like any other, so a deactivated user, a changed
 * password (account security) or a required second factor are refused here
 * too: renewing never keeps anyone in.
 */
class SessionController
{
    public function __invoke(Request $request): JsonResponse
    {
        return new JsonResponse(['token' => $request->session()->token()], headers: ['Cache-Control' => 'no-store, private']);
    }
}
