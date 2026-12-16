<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Customer\OneTimeCodes;
use App\Domain\Customer\OtpSender;
use App\Infrastructure\Customer\GatewayOtpSender;
use App\Infrastructure\Customer\GatewaySettings;
use App\Infrastructure\Customer\HmacOneTimeCodes;
use App\Infrastructure\Customer\LogOtpSender;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

/**
 * The composition root of the one-time codes: how they are made and hashed, and how they reach a
 * phone: the log (`OTP_SENDER=log`, the default) or message-gateway (`OTP_SENDER=gateway`).
 */
final class OneTimeCodeServiceProvider extends ServiceProvider
{
    /**
     * Binds the codes, hashed under the application key, and the sender the configuration chooses.
     */
    public function register(): void
    {
        $this->app->singleton(OneTimeCodes::class, static function (Application $app): OneTimeCodes {
            $key = $app->make(Config::class)->get('app.key');

            if (
                ! is_string($key)
                || $key === ''
            ) {
                throw new MissingAppKeyException;
            }

            return new HmacOneTimeCodes($key);
        });
        $this->app->bind(OtpSender::class, static function (Application $app): OtpSender {
            $config = $app->make(Config::class);

            if (self::sender($config) === 'log') {
                return new LogOtpSender($app->make(LoggerInterface::class));
            }

            return new GatewayOtpSender(
                $app->make(HttpFactory::class),
                $app->make(Translator::class),
                $app->make(LoggerInterface::class),
                self::gatewaySettings($config),
            );
        });
    }

    /**
     * Refuses to start when the chosen sender is unknown, or is the gateway without its URL or key,
     * so a misconfigured deployment fails at once rather than at a customer's first code.
     *
     * @throws InvalidArgumentException when `OTP_SENDER` is neither `log` nor `gateway`, or is
     *                                  `gateway` without `MESSAGE_GATEWAY_URL` or
     *                                  `MESSAGE_GATEWAY_API_KEY`.
     */
    public function boot(Config $config): void
    {
        if (self::sender($config) === 'log') {
            return;
        }

        self::gatewaySettings($config);
    }

    /**
     * The sender `OTP_SENDER` chooses.
     *
     * @return 'log'|'gateway'
     *
     * @throws InvalidArgumentException when it is neither `log` nor `gateway`.
     */
    private static function sender(Config $config): string
    {
        return match ($config->get('services.otp.sender')) {
            'log' => 'log',
            'gateway' => 'gateway',
            default => throw new InvalidArgumentException('OTP_SENDER must be "log" or "gateway".'),
        };
    }

    /**
     * The gateway's settings from the configuration.
     *
     * @throws InvalidArgumentException when the URL or the API key is missing.
     */
    private static function gatewaySettings(Config $config): GatewaySettings
    {
        $url = $config->get('services.message_gateway.url');
        $apiKey = $config->get('services.message_gateway.key');
        $appName = $config->get('app.name');

        if (
            ! is_string($url)
            || $url === ''
        ) {
            throw new InvalidArgumentException('OTP_SENDER=gateway needs MESSAGE_GATEWAY_URL.');
        }

        if (
            ! is_string($apiKey)
            || $apiKey === ''
        ) {
            throw new InvalidArgumentException('OTP_SENDER=gateway needs MESSAGE_GATEWAY_API_KEY.');
        }

        return new GatewaySettings($url, $apiKey, is_string($appName) ? $appName : 'Loyalty Platform');
    }
}
