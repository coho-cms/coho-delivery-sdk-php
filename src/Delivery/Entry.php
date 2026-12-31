<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * The system values on every entry, and the base of every generated content type's class.
 *
 * Immutable, since a read may share one entry between every link to it.
 */
abstract class Entry extends Fields
{
    public readonly string $id;

    /** The content type's slug. To tell types apart, check the class: `$entry instanceof BlogPost`. */
    public readonly string $type;

    /** Unique on its ref. */
    public readonly string $slug;

    /** The locale the entry was projected for. Null when none was requested. */
    public readonly ?string $locale;

    /**
     * The assets this entry's prose points at, since delivery 2.3.0.
     *
     * A Markdown or HTML field names an asset by slug, `asset:bridge-at-dusk`, and Coho
     * records what the prose named on every save. Delivered embedded, like any asset field,
     * so a page can turn a reference back into a URL without a second request: see
     * {@see Entry::prose()}. Empty on an entry whose prose names nothing.
     *
     * @var list<Asset>
     */
    public readonly array $bodyAssets;

    public function __construct(Values $values)
    {
        $this->id = $values->text('_id');
        $this->type = $values->text('_type');
        $this->slug = $values->text('_slug');
        $this->locale = $values->textOrNull('_locale');
        $this->bodyAssets = $values->assets(Prose::BODY_ASSETS_FIELD);
    }

    /**
     * A Markdown or HTML field of this entry, or of an item it holds, with each `asset:`
     * reference replaced by the URL of the asset it names: what to hand a renderer. A
     * reference to an asset the entry does not carry is left as written. Null stays null.
     *
     *     {!! Str::markdown($post->prose($post->body)) !!}
     *
     * For showing, never for saving: a resolved body holds URLs, and writing one back
     * destroys the reference. A linked entry carries its own assets, so resolve its prose
     * through it, not through the entry that links it.
     *
     * @return ($text is null ? null : string)
     */
    public function prose(?string $text): ?string
    {
        return $text === null ? null : Prose::resolve($text, $this->bodyAssets);
    }
}
