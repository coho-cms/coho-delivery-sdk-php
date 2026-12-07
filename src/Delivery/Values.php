<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * An entry's or an item's values, as a generated class reads them in its constructor: one
 * call per field, named for the field's kind.
 *
 * Each reader checks what it finds. A value of the wrong kind throws {@see InvalidValue},
 * which hydration reports, leaving the entry or item out. A field that is absent is never an
 * error: a reader ending `OrNull` answers null, and any other answers its kind's empty value,
 * `''`, `0`, `false`, year 1, or an empty list, so a property is never left unset.
 *
 * Hydration has already followed references and built repeater items by the time a class
 * reads them, so `link` and `items` find objects.
 */
final class Values
{
    /**
     * @param array<string, mixed> $data By field id, with the system values under `_id`, `_type`, `_slug` and `_locale`.
     */
    public function __construct(private readonly array $data)
    {
    }

    public function has(string $name): bool
    {
        return isset($this->data[$name]);
    }

    /** The value as it is, unchecked. Null when absent. */
    public function any(string $name): mixed
    {
        return $this->data[$name] ?? null;
    }

    /**
     * Every value that is not a system value, by field id.
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        return array_filter($this->data, static fn (string $name): bool => !str_starts_with($name, '_'), ARRAY_FILTER_USE_KEY);
    }

    public function text(string $name): string
    {
        return $this->textOrNull($name) ?? '';
    }

    public function textOrNull(string $name): ?string
    {
        $value = $this->data[$name] ?? null;
        return $value === null ? null : self::asText($name, $value);
    }

    public function integer(string $name): int
    {
        return $this->integerOrNull($name) ?? 0;
    }

    public function integerOrNull(string $name): ?int
    {
        $value = $this->data[$name] ?? null;
        return $value === null ? null : self::asInteger($name, $value);
    }

    public function number(string $name): float
    {
        return $this->numberOrNull($name) ?? 0.0;
    }

    public function numberOrNull(string $name): ?float
    {
        $value = $this->data[$name] ?? null;
        return $value === null ? null : self::asNumber($name, $value);
    }

    public function boolean(string $name): bool
    {
        return $this->booleanOrNull($name) ?? false;
    }

    public function booleanOrNull(string $name): ?bool
    {
        $value = $this->data[$name] ?? null;
        if ($value !== null && !is_bool($value))
        {
            throw new InvalidValue($name, 'is not true or false');
        }
        return $value;
    }

    public function datetime(string $name): \DateTimeImmutable
    {
        return $this->datetimeOrNull($name) ?? new \DateTimeImmutable('0001-01-01T00:00:00Z');
    }

    public function datetimeOrNull(string $name): ?\DateTimeImmutable
    {
        $value = $this->data[$name] ?? null;
        return $value === null ? null : self::asDatetime($name, $value);
    }

    /**
     * A list of text: a `multichoice`, or a `list` of text. Empty when absent.
     *
     * @return list<string>
     */
    public function texts(string $name): array
    {
        return $this->textsOrNull($name) ?? [];
    }

    /**
     * @return list<string>|null
     */
    public function textsOrNull(string $name): ?array
    {
        return $this->each($name, self::asText(...));
    }

    /**
     * @return list<int>
     */
    public function integers(string $name): array
    {
        return $this->integersOrNull($name) ?? [];
    }

    /**
     * @return list<int>|null
     */
    public function integersOrNull(string $name): ?array
    {
        return $this->each($name, self::asInteger(...));
    }

    /**
     * @return list<float>
     */
    public function numbers(string $name): array
    {
        return $this->numbersOrNull($name) ?? [];
    }

    /**
     * @return list<float>|null
     */
    public function numbersOrNull(string $name): ?array
    {
        return $this->each($name, self::asNumber(...));
    }

    /**
     * @return list<\DateTimeImmutable>
     */
    public function datetimes(string $name): array
    {
        return $this->datetimesOrNull($name) ?? [];
    }

    /**
     * @return list<\DateTimeImmutable>|null
     */
    public function datetimesOrNull(string $name): ?array
    {
        return $this->each($name, self::asDatetime(...));
    }

    /**
     * A list whose values are kept as they are: one of a kind the generator did not know.
     *
     * @return list<mixed>
     */
    public function values(string $name): array
    {
        return $this->valuesOrNull($name) ?? [];
    }

    /**
     * @return list<mixed>|null
     */
    public function valuesOrNull(string $name): ?array
    {
        return $this->each($name, static fn (string $name, mixed $value): mixed => $value);
    }

    /**
     * A reference delivery always includes: its target, or a stub saying why the target is
     * not here. The classes are the ones a target may be.
     *
     * @template T of Entry
     * @param class-string<T> $class
     * @param class-string<T> ...$more
     * @return T|Unresolved
     */
    public function link(string $name, string $class = Entry::class, string ...$more): Entry|Unresolved
    {
        return $this->linkOrNull($name, $class, ...$more) ?? new Unresolved('', 'absent');
    }

    /**
     * @template T of Entry
     * @param class-string<T> $class
     * @param class-string<T> ...$more
     * @return T|Unresolved|null
     */
    public function linkOrNull(string $name, string $class = Entry::class, string ...$more): Entry|Unresolved|null
    {
        $value = $this->data[$name] ?? null;
        return $value === null ? null : self::asLink($name, $value, [$class, ...$more]);
    }

    /**
     * @template T of Entry
     * @param class-string<T> $class
     * @param class-string<T> ...$more
     * @return list<T|Unresolved>
     */
    public function links(string $name, string $class = Entry::class, string ...$more): array
    {
        $classes = [$class, ...$more];
        return $this->each($name, static fn (string $name, mixed $value): Entry|Unresolved => self::asLink($name, $value, $classes)) ?? [];
    }

    /** An asset, which is null wherever the one it linked is gone, required or not. */
    public function asset(string $name): ?Asset
    {
        $value = $this->data[$name] ?? null;
        return $value === null ? null : self::asAsset($name, $value);
    }

    /**
     * @return list<Asset>
     */
    public function assets(string $name): array
    {
        return $this->each($name, self::asAsset(...)) ?? [];
    }

    /** An asset of a field that accepts only raster images. */
    public function image(string $name): ?ImageAsset
    {
        $value = $this->data[$name] ?? null;
        return $value === null ? null : self::asImage($name, $value);
    }

    /**
     * @return list<ImageAsset>
     */
    public function images(string $name): array
    {
        return $this->each($name, self::asImage(...)) ?? [];
    }

    /**
     * A repeater's items, each one of the classes named. Hydration built the ones whose
     * component it has a class for, and left out the ones it has none for; where the
     * repeater's components are not on the ref at all, each is an untyped {@see RepeaterItem}.
     *
     * @template T of Item
     * @param class-string<T> $class
     * @param class-string<T> ...$more
     * @return list<T>
     */
    public function items(string $name, string $class = RepeaterItem::class, string ...$more): array
    {
        $classes = [$class, ...$more];
        return $this->each($name, static function (string $name, mixed $value) use ($classes): Item
        {
            if (is_array($value) && !array_is_list($value))
            {
                $value = new RepeaterItem(new Values($value));
            }
            foreach ($classes as $each)
            {
                if ($value instanceof $each)
                {
                    return $value;
                }
            }
            throw new InvalidValue($name, 'holds something that is not an item of its components');
        }) ?? [];
    }

    /**
     * @template T
     * @param callable(string, mixed): T $read
     * @return list<T>|null
     */
    private function each(string $name, callable $read): ?array
    {
        $value = $this->data[$name] ?? null;
        if ($value === null)
        {
            return null;
        }
        if (!is_array($value) || !array_is_list($value))
        {
            throw new InvalidValue($name, 'is not a list');
        }
        return array_map(static fn (mixed $each): mixed => $read($name, $each), $value);
    }

    private static function asText(string $name, mixed $value): string
    {
        if (!is_string($value))
        {
            throw new InvalidValue($name, 'is not text');
        }
        return $value;
    }

    private static function asInteger(string $name, mixed $value): int
    {
        if (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX)
        {
            return (int) $value;
        }
        if (!is_int($value))
        {
            throw new InvalidValue($name, 'is not a whole number');
        }
        return $value;
    }

    private static function asNumber(string $name, mixed $value): float
    {
        if (!is_int($value) && !is_float($value))
        {
            throw new InvalidValue($name, 'is not a number');
        }
        return (float) $value;
    }

    private static function asDatetime(string $name, mixed $value): \DateTimeImmutable
    {
        if ($value instanceof \DateTimeImmutable)
        {
            return $value;
        }
        if (is_string($value) && $value !== '')
        {
            try
            {
                return new \DateTimeImmutable($value);
            }
            catch (\Exception)
            {
                // Falls through to the refusal: the text is not a date.
            }
        }
        throw new InvalidValue($name, 'is not a date and time');
    }

    /**
     * @param list<class-string<Entry>> $classes
     */
    private static function asLink(string $name, mixed $value, array $classes): Entry|Unresolved
    {
        if ($value instanceof Unresolved)
        {
            return $value;
        }
        foreach ($classes as $class)
        {
            if ($value instanceof $class)
            {
                return $value;
            }
        }
        throw new InvalidValue($name, $value instanceof Entry ? "links a {$value->type}, which it does not link to" : 'is not a reference that was followed');
    }

    private static function asAsset(string $name, mixed $value): Asset
    {
        if ($value instanceof Asset)
        {
            return $value;
        }
        if (!is_array($value) || array_is_list($value))
        {
            throw new InvalidValue($name, 'is not an asset');
        }
        return new Asset($value);
    }

    private static function asImage(string $name, mixed $value): ImageAsset
    {
        if ($value instanceof ImageAsset)
        {
            return $value;
        }
        if (!is_array($value) || array_is_list($value))
        {
            throw new InvalidValue($name, 'is not an asset');
        }
        try
        {
            return new ImageAsset($value);
        }
        catch (InvalidValue $error)
        {
            throw new InvalidValue($name, 'is ' . $error->what);
        }
    }
}
