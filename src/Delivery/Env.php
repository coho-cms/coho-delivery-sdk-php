<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * A content config from environment variables, so whether an app reads released content or
 * previews unreleased content is a deployment's choice, not a code change.
 *
 * | Variable | |
 * |---|---|
 * | `COHO_PROJECT`, `COHO_REF` | Always. The ref is a tag or an environment, or with a preview token, a branch or `dev` |
 * | `COHO_LOCALE` | Optional |
 * | `COHO_DELIVERY_URL`, `COHO_DELIVERY_KEY` | Released content, from delivery. The key may be left out for a public environment |
 * | `COHO_PREVIEW_TOKEN`, `COHO_URL`, `COHO_ACCOUNT` | Unreleased content, live through Coho: a project token, Coho's URL, and the project's account |
 *
 * The names are the same in every Coho SDK, so one deployment's variables serve an app in
 * any language. A preview token selects a preview. Setting it and a delivery key is refused
 * rather than one quietly winning, since the two read different content. An empty variable,
 * such as `COHO_DELIVERY_KEY=` in a `.env` file, counts as unset.
 */
final class Env
{
    /**
     * @param array<string, mixed> $env The environment, such as `getenv()` or `$_ENV`. It is
     *     handed one rather than reading one, so a library built on it reads no environment
     *     of its own. In Laravel, the service provider passes `config('coho')`'s values.
     */
    public static function config(#[\SensitiveParameter] array $env): ContentConfig
    {
        $value = static function (string $name) use ($env): ?string
        {
            $set = is_string($env[$name] ?? null) ? trim($env[$name]) : '';
            return $set === '' ? null : $set;
        };

        $token = $value('COHO_PREVIEW_TOKEN');
        $key = $value('COHO_DELIVERY_KEY');
        if ($token !== null && $key !== null)
        {
            throw new \InvalidArgumentException(
                'Coho: set COHO_PREVIEW_TOKEN to preview unreleased content, or COHO_DELIVERY_KEY to read released content, not both'
            );
        }

        $needed = $token !== null
            ? ['COHO_URL', 'COHO_ACCOUNT', 'COHO_PROJECT', 'COHO_REF']
            : ['COHO_DELIVERY_URL', 'COHO_PROJECT', 'COHO_REF'];
        $missing = array_values(array_filter($needed, static fn (string $name): bool => $value($name) === null));
        if ($missing !== [])
        {
            $reading = $token !== null ? 'a preview, since COHO_PREVIEW_TOKEN is set' : 'released content';
            $verb = count($missing) === 1 ? 'is' : 'are';
            throw new \InvalidArgumentException('Coho: ' . implode(', ', $missing) . " {$verb} needed to read {$reading}");
        }

        $delivery = $token !== null
            ? new PreviewConfig((string) $value('COHO_URL'), (string) $value('COHO_ACCOUNT'), (string) $value('COHO_PROJECT'), $token)
            : new ReleasedConfig((string) $value('COHO_DELIVERY_URL'), (string) $value('COHO_PROJECT'), $key);
        return new ContentConfig($delivery, (string) $value('COHO_REF'), $value('COHO_LOCALE'));
    }
}
