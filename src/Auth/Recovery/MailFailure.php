<?php

namespace BrendonPietro\AdminPanel\Auth\Recovery;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Why an account e-mail did not go, without what the server answered: it may
 * have the address, and the e-mail itself has the link.
 */
final class MailFailure extends RuntimeException
{
    public static function ensureMailLeavesTheServer(): void
    {
        // These only write it down: the link would stay in a log file.
        if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
            throw new self('No mail server is set up.');
        }
    }

    public static function report(Throwable $exception): string
    {
        Log::warning('An account e-mail was not sent.', ['exception' => $exception::class, 'code' => $exception->getCode()]);

        return match (true) {
            $exception instanceof self => 'mail_not_set_up',
            $exception instanceof TransportExceptionInterface => 'mail_server',
            default => 'mail_other',
        };
    }
}
