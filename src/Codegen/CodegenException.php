<?php

declare(strict_types=1);

namespace Coho\Codegen;

/** A type model, a configuration or a server answer the generator cannot use. Something to fix, not a bug: the message says what. */
final class CodegenException extends \RuntimeException
{
}
