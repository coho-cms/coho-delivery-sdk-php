<?php

declare(strict_types=1);

namespace Coho\Tests\Codegen;

use Coho\Delivery\Entry;
use Golden\Traits\Publishing;
use Golden\Traits\Seo;

/**
 * What an app writes when it takes an entry by its trait and not by its type. PHPStan analyses
 * this file, so a trait whose fields it cannot see fails the check.
 */
final class ThroughTraits
{
    public static function heading(Seo $entry): string
    {
        return $entry->metaTitle ?? $entry->slug;
    }

    public static function published(Publishing $entry): string
    {
        return $entry->publishedAt->format(DATE_ATOM);
    }

    public static function headingOfAny(Entry $entry): ?string
    {
        return $entry instanceof Seo ? $entry->metaTitle : null;
    }
}
