<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * What an entry and a repeater item have in common: fields, which are properties of the
 * generated class.
 */
abstract class Fields
{
    /**
     * Whether there is a property no class declares, which there never is: PHP's own answer,
     * and it changes nothing at runtime. It is written down for PHPStan, which believes the
     * `@property-read` tags on a trait's interface only where a class has a magic method.
     */
    public function __isset(string $name): bool
    {
        return false;
    }
}
