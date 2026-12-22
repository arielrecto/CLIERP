<?php

namespace App\Modules\Foundation\Listeners;

use App\Models\User;
use App\Modules\Foundation\Services\ActivityLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/** Records sign-ins, failed sign-ins and lockouts in the activity log. */
class LogAuthEvents
{
    public function __construct(private ActivityLogger $log) {}

    public function onLogin(Login $e): void
    {
        if ($e->user instanceof User) {
            $this->log->log('auth.login', "{$e->user->email} signed in", userId: $e->user->id);
        }
    }

    public function onLogout(Logout $e): void
    {
        if ($e->user instanceof User) {
            $this->log->log('auth.logout', "{$e->user->email} signed out", userId: $e->user->id);
        }
    }

    public function onFailed(Failed $e): void
    {
        $email = $e->credentials['email'] ?? 'unknown';
        $this->log->log('auth.failed', "Failed sign-in for {$email}", properties: ['email' => $email], userId: $e->user instanceof User ? $e->user->id : null);
    }

    public function onLockout(Lockout $e): void
    {
        $email = (string) $e->request->input('email');
        $this->log->log('auth.lockout', "Account locked after too many attempts: {$email}", properties: ['email' => $email]);
    }
}
