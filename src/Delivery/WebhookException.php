<?php

declare(strict_types=1);

namespace Coho\Delivery;

/** A webhook request that did not come from Coho, or not recently. Answer it `400`. */
final class WebhookException extends \RuntimeException
{
    /**
     * @param 'signature'|'timestamp'|'headers' $reason `headers` when `webhook-id`,
     *     `webhook-timestamp`, or `webhook-signature` is missing; `timestamp` when it was
     *     signed too long before or after now; `signature` when no signature matches any secret.
     */
    public function __construct(
        public readonly string $reason,
        string $message,
    )
    {
        parent::__construct($message);
    }
}
