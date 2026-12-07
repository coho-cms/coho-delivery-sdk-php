<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * A refusal from the delivery API, or an answer the client could not read.
 *
 * Branch on `errorCode`, which is stable. The server's codes include `REF_NOT_FOUND`,
 * `KEY_REQUIRED`, `PROJECT_NOT_FOUND`, `INVALID_QUERY`, `RESOLUTION_LIMIT`,
 * `ARTIFACT_UNREADABLE` and `POOL_UNAVAILABLE`; the last two are the server's problem, not
 * the request's. A preview adds `UNAUTHENTICATED`, for a token that has expired or been
 * revoked, and `ACCOUNT_SUSPENDED`, `ACCOUNT_CLOSED` and `USER_SUSPENDED`. An answer that is
 * not a problem document, such as a proxy's error page, has the code `UNEXPECTED_RESPONSE`,
 * and a request that never got an answer `UNREACHABLE`.
 */
final class DeliveryException extends \RuntimeException
{
    /**
     * @param int $status The HTTP status, or 0 when there was no answer.
     * @param string $errorCode Coho's code. Named so because an exception's own `code` is an integer.
     * @param array<string, mixed>|null $problem The problem document as the server sent it, when there was one.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?array $problem = null,
        ?\Throwable $previous = null,
    )
    {
        parent::__construct($message, 0, $previous);
    }
}
