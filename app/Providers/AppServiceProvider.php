<?php

namespace App\Providers;

use App\Events\SellerLeadConverted;
use App\Listeners\RecordSellerConversionListener;
use App\Policies\SellerOutreachPolicy;
use App\Services\IntegrationSettingsService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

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
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        if (! app()->runningInConsole() || ! app()->runningUnitTests()) {
            app(IntegrationSettingsService::class)->applyStoredMailConfigIfAvailable();
        }

        $limitResponse = function (string $label) {
            return function (Request $request, array $headers) use ($label) {
                $retryAfter = (int) ($headers['Retry-After'] ?? 60);
                if ($request->is('api/*') || $request->expectsJson()) {
                    return response()->json([
                        'message' => "Rate limit exceeded for {$label}. Please wait {$retryAfter} seconds before trying again.",
                        'retry_after' => $retryAfter,
                        'limit_scope' => $label,
                    ], 429, $headers);
                }

                return response("Too many requests ({$label}). Please try again in {$retryAfter} seconds.", 429, $headers);
            };
        };

        $userOrIpKey = fn (Request $request, string $scope): string =>
            $scope . ':' . ($request->user()?->id ? 'u:' . $request->user()->id : 'ip:' . $request->ip());

        $identifierOrIpKey = function (Request $request, string $scope): string {
            $id = strtolower(trim((string) ($request->input('identifier') ?? $request->input('email') ?? $request->input('phone') ?? '')));
            return $scope . ':' . $request->ip() . ':' . ($id !== '' ? sha1($id) : 'anon');
        };

        RateLimiter::for('api-public-browse', fn (Request $request) =>
            Limit::perMinute(180)->by('pub-browse:' . $request->ip())->response($limitResponse('public browsing'))
        );

        RateLimiter::for('api-public-action', fn (Request $request) =>
            Limit::perMinute(25)->by('pub-act:' . $request->ip())->response($limitResponse('public action'))
        );

        RateLimiter::for('api-auth-login', fn (Request $request) =>
            Limit::perMinute(12)->by($identifierOrIpKey($request, 'login'))->response($limitResponse('sign-in attempts'))
        );

        RateLimiter::for('api-auth-otp', fn (Request $request) => [
            Limit::perMinute(6)->by($identifierOrIpKey($request, 'otp-min'))->response($limitResponse('OTP / registration')),
            Limit::perHour(20)->by($identifierOrIpKey($request, 'otp-hr'))->response($limitResponse('hourly OTP / registration')),
        ]);

        RateLimiter::for('api-customer', fn (Request $request) =>
            Limit::perMinute(90)->by($userOrIpKey($request, 'cust'))->response($limitResponse('customer portal'))
        );

        RateLimiter::for('api-customer-sensitive', fn (Request $request) =>
            Limit::perMinute(15)->by($userOrIpKey($request, 'cust-sens'))->response($limitResponse('checkout / order actions'))
        );

        RateLimiter::for('api-guest-checkout', fn (Request $request) => [
            Limit::perMinute(5)->by('guest-chk-min:' . $request->ip())->response($limitResponse('guest checkout')),
            Limit::perHour(15)->by('guest-chk-hr:' . $request->ip())->response($limitResponse('hourly guest checkout')),
        ]);

        RateLimiter::for('api-vendor', fn (Request $request) =>
            Limit::perMinute(120)->by($userOrIpKey($request, 'vend'))->response($limitResponse('vendor dashboard'))
        );

        RateLimiter::for('api-vendor-heavy', fn (Request $request) =>
            Limit::perMinute(15)->by($userOrIpKey($request, 'vend-heavy'))->response($limitResponse('vendor bulk / courier / payout actions'))
        );

        RateLimiter::for('api-admin', fn (Request $request) =>
            Limit::perMinute(180)->by($userOrIpKey($request, 'adm'))->response($limitResponse('admin portal'))
        );

        RateLimiter::for('api-admin-sensitive', fn (Request $request) =>
            Limit::perMinute(20)->by($userOrIpKey($request, 'adm-sens'))->response($limitResponse('admin sensitive operations'))
        );

        RateLimiter::for('api-webhooks', fn (Request $request) =>
            Limit::perMinute(120)->by('wh:' . $request->ip())->response($limitResponse('webhook delivery'))
        );

        RateLimiter::for('api-seller-discovery', fn (Request $request) =>
            Limit::perMinute(15)->by($userOrIpKey($request, 'seller-disc'))->response($limitResponse('seller discovery search'))
        );

        Gate::define('manage-outreach', [SellerOutreachPolicy::class, 'manageOutreach']);
        Gate::define('approve-outreach-campaigns', [SellerOutreachPolicy::class, 'approveCampaigns']);

        Event::listen(SellerLeadConverted::class, RecordSellerConversionListener::class);
    }
}
