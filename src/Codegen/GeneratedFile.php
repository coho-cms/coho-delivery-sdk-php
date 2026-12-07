<?php

declare(strict_types=1);

namespace Coho\Codegen;

final class GeneratedFile
{
    /**
     * @param string $path Relative to the output directory.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $contents,
    )
    {
    }
}
