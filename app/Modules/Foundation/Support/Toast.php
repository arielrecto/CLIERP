<?php

namespace App\Modules\Foundation\Support;

use Inertia\Inertia;

/** Flashes a message the frontend shows as a toast (same channel as the starter kit's settings pages). */
final class Toast
{
    public static function success(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
