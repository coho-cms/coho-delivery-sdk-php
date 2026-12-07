<?php

declare(strict_types=1);

namespace Coho\Codegen;

final class Generated
{
    /**
     * @param list<GeneratedFile> $files
     * @param list<string> $warnings Things to tell whoever ran the generator. Never fatal.
     */
    public function __construct(
        public readonly array $files,
        public readonly array $warnings,
    )
    {
    }
}
