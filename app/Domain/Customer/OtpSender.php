<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use SensitiveParameter;

/**
 * The channel that delivers a one-time code to a phone (port; the development adapter writes it to
 * the log, the production one sends an SMS through message-gateway).
 *
 * The code is a secret: an adapter never logs it, never puts it in metadata and never in an
 * exception's message.
 */
interface OtpSender
{
    /**
     * Sends the code to the phone, to be dropped rather than delivered once it expired; delivering
     * the same challenge again never sends a second message.
     *
     * @throws InvalidCustomerData when the phone cannot receive codes (it opted out, or the channel
     *                             refuses it as a recipient).
     * @throws CodeDeliveryThrottled when the channel refuses more codes for now.
     * @throws CodeDeliveryUnavailable when the channel cannot be reached or fails.
     */
    public function send(PhoneNumber $phone, #[SensitiveParameter] string $code, CodeDelivery $delivery): void;
}
