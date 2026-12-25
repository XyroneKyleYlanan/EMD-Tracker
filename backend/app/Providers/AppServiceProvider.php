<?php

namespace App\Providers;

use App\Ai\Assistant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Ai\Events\AgentFailedOver;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tokens belonging to deactivated accounts are rejected on every route.
        Sanctum::authenticateAccessTokensUsing(
            fn ($accessToken, bool $isValid) => $isValid && $accessToken->tokenable?->is_active
        );

        // A link typed into a booking's name or reason stays plain text in the emails.
        Markdown::withSecuredEncoding();

        Event::listen(fn (AgentFailedOver $failed) => Assistant::askLast($failed->provider->name()));

        // Ten tries a minute for each account on each device, so one person's
        // typos (or someone guessing one password) never lock everyone else out.
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');

            return Limit::perMinute(10)
                ->by(Str::lower(is_string($email) ? $email : '').'|'.$request->ip())
                ->response(fn (Request $request, array $headers) => response()->json([
                    'message' => 'Too many login attempts. Wait a minute, then try again.',
                ], 429, $headers));
        });

        // "Forgot password" sends emails, so one device can't keep asking.
        $tooMany = fn (Request $request, array $headers) => response()->json(['message' => 'Too many tries. Wait a minute, then try again.'], 429, $headers);
        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(10)->by($request->ip())->response($tooMany));

        // Bookings send emails too. Far more than a person needs.
        RateLimiter::for('booking', fn (Request $request) => Limit::perMinute(30)->by($request->user()->id)->response($tooMany));

        // The AI service's free questions are shared by everyone, so nobody can use them all.
        RateLimiter::for('assistant', fn (Request $request) => [
            Limit::perMinute(10)->by("minute:{$request->user()->id}")->response($tooMany),
            Limit::perDay(config('ai.daily_questions'))->by("day:{$request->user()->id}")->response(fn (Request $request, array $headers) => response()->json([
                'message' => 'You\'ve asked '.config('ai.daily_questions').' questions today, which is the limit. Try again tomorrow.',
            ], 429, $headers)),
        ]);
    }
}
