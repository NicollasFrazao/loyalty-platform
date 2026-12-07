<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The composition root: binds the ports of the domain to their implementations as the phases add them.
 *
 * The providers in app/Providers are the only classes that may depend on every layer
 * (.context/docs/adr/0001-layered-architecture.md).
 */
final class AppServiceProvider extends ServiceProvider
{
    /**
     * Requests a minute an address may make to the sign-in routes: each code costs an SMS.
     */
    private const int AUTH_PER_MINUTE = 10;

    /**
     * Requests a minute a signed-in customer may make.
     */
    private const int CUSTOMER_PER_MINUTE = 60;

    /**
     * Names the customer API's rate limits, so the `RateLimit` headers can name their policy.
     */
    public function boot(): void
    {
        RateLimiter::for('auth', static fn (Request $request): Limit => Limit::perMinute(self::AUTH_PER_MINUTE)
            ->by((string) $request->ip()));
        RateLimiter::for('customer', static function (Request $request): Limit {
            $customer = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(self::CUSTOMER_PER_MINUTE)
                ->by(is_int($customer) ? "customer:{$customer}" : (string) $request->ip());
        });
    }
}
