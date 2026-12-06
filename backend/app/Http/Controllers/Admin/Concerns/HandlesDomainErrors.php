<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Support\Api\DomainException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Admin pages show domain refusals as a message on the same page instead of an error page. */
trait HandlesDomainErrors
{
    protected function attempt(Closure $action, string $successMessage): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withInput()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }

        return back()->with('status', $successMessage);
    }
}
