<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Receiving Coho's webhooks: `verify` checks that a request is Coho's, signed as Standard
 * Webhooks signs, and answers its event.
 *
 *     $event = Webhooks::verify($request->getContent(), $request->headers->all(), $secret);
 */
final class Webhooks
{
    /** How far `webhook-timestamp` may be from the receiver's clock, either way, by default. */
    public const TOLERANCE_SECONDS = 300;

    private const HEADERS = ['webhook-id', 'webhook-timestamp', 'webhook-signature'];

    /**
     * Checks that a webhook request is Coho's, and answers its event:
     * `['id', 'type', 'created_at', 'project' => ['id', 'name'], 'actor' => ['kind', 'id'], 'data' => […]]`.
     * `id` is the `webhook-id` header too, the same on every attempt and redelivery, so drop
     * an event already handled. `data` holds identifiers and counts only, never content.
     *
     * Pass the body exactly as it was received. A body parsed and serialized again is not the
     * body that was signed, and is refused. Header names are matched whatever their case, and
     * a value may be a string or a list of them, as Symfony's and Laravel's requests give.
     *
     * @param array<string, string|list<string|null>|null> $headers
     * @param string|list<string> $secret The endpoint's, `whsec_…`; while one is being rotated,
     *     pass both, and a request signed with either is accepted.
     * @param int|null $now The receiver's time, in seconds since the epoch; the clock's when
     *     none is given. Pass one for tests.
     * @param int $toleranceSeconds A `webhook-timestamp` further than this from `$now`, before
     *     or after, is refused, so a captured request cannot be replayed.
     * @return array<string, mixed>
     *
     * @throws WebhookException With its `reason`, when the request is refused.
     * @throws \InvalidArgumentException When a secret is not a webhook secret, which is a
     *     mistake in the receiver, not in the request.
     */
    public static function verify(
        string $body,
        array $headers,
        #[\SensitiveParameter]
        string|array $secret,
        ?int $now = null,
        int $toleranceSeconds = self::TOLERANCE_SECONDS,
    ): array
    {
        $keys = array_map(self::secretKey(...), is_string($secret) ? [$secret] : $secret);
        if ($keys === [])
        {
            throw new \InvalidArgumentException('Coho: Webhooks::verify needs a secret');
        }

        $found = self::find($headers);
        $missing = array_values(array_filter(self::HEADERS, static fn (string $name): bool => !isset($found[$name])));
        if ($missing !== [])
        {
            throw new WebhookException('headers', 'Coho: the webhook request has no ' . implode(' or ', $missing) . ' header');
        }
        [$id, $timestamp, $signatures] = [$found['webhook-id'], $found['webhook-timestamp'], $found['webhook-signature']];

        $current = $now ?? time();
        if (!ctype_digit($timestamp) || abs($current - (int) $timestamp) > $toleranceSeconds)
        {
            throw new WebhookException(
                'timestamp',
                "Coho: the webhook request was signed at {$timestamp}, more than {$toleranceSeconds} seconds from now ({$current})",
            );
        }

        $message = "{$id}.{$timestamp}.{$body}";
        $offered = [];
        foreach (explode(' ', $signatures) as $signature)
        {
            if (str_starts_with($signature, 'v1,'))
            {
                $offered[] = substr($signature, 3);
            }
        }
        foreach ($keys as $key)
        {
            $expected = base64_encode(hash_hmac('sha256', $message, $key, true));
            foreach ($offered as $signature)
            {
                if (hash_equals($expected, $signature))
                {
                    $event = json_decode($body, true);
                    return is_array($event) ? $event : [];
                }
            }
        }
        throw new WebhookException('signature', 'Coho: no signature on the webhook request matches its secret');
    }

    /** The HMAC key a `whsec_` secret holds, in base64. */
    private static function secretKey(#[\SensitiveParameter] string $secret): string
    {
        $key = preg_match('~^whsec_([A-Za-z0-9+/]+={0,2})$~D', $secret, $matched) === 1
            ? base64_decode($matched[1], true)
            : false;
        if ($key === false)
        {
            throw new \InvalidArgumentException('Coho: a webhook secret is whsec_ and its key in base64');
        }
        return $key;
    }

    /**
     * The webhook headers, by their names in lower case, leaving out an empty one. A header
     * sent twice has its values joined with a space.
     *
     * @param array<string, string|list<string|null>|null> $headers
     * @return array<string, string>
     */
    private static function find(array $headers): array
    {
        $found = [];
        foreach ($headers as $name => $values)
        {
            $lower = strtolower((string) $name);
            if (!in_array($lower, self::HEADERS, true))
            {
                continue;
            }
            foreach ((array) $values as $value)
            {
                if (is_string($value) && $value !== '')
                {
                    $found[$lower] = isset($found[$lower]) ? "{$found[$lower]} {$value}" : $value;
                }
            }
        }
        return $found;
    }
}
