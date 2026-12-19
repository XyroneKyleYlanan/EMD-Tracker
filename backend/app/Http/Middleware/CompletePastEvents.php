<?php

namespace App\Http\Middleware;

use App\Models\Event;
use App\Services\Bookings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks events whose date has passed as completed, and bookings nobody
 * answered in time as expired, before any API request is
 * handled, so the historical-record lock never depends on which page was
 * opened first. Runs before route model binding so bound events are fresh.
 */
class CompletePastEvents
{
    public function handle(Request $request, Closure $next): Response
    {
        Event::completePastEvents();
        Bookings::expire();

        return $next($request);
    }
}
