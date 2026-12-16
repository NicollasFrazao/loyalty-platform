<?php

declare(strict_types=1);

namespace App\Infrastructure\Customer;

use SensitiveParameter;

/**
 * What {@see GatewayOtpSender} reads from the configuration: where message-gateway answers, the API
 * key of the platform's account there, and the app's name that the message names.
 */
final readonly class GatewaySettings
{
    /**
     * Holds the settings; the provider refuses to start without a URL or a key.
     *
     * @param  string  $url  The gateway's base URL, without `/v1` (`MESSAGE_GATEWAY_URL`).
     * @param  string  $apiKey  The account's API key, `mgw_...` (`MESSAGE_GATEWAY_API_KEY`).
     * @param  string  $appName  The name the message gives the app (`APP_NAME`).
     */
    public function __construct(
        public string $url,
        #[SensitiveParameter] public string $apiKey,
        public string $appName,
    ) {}
}
