<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm;

use RuntimeException;

use function implode;
use function sprintf;

/**
 * Thrown when the project's composer.json would weaken the shared Psalm configuration, with every
 * problem at once, one line each with its fix. The psalm command stops with it before it writes
 * var/psalm.xml.
 */
final class InvalidSettings extends RuntimeException
{
    /** @param non-empty-list<string> $problems */
    public static function of(string $file, array $problems): self
    {
        return new self(sprintf(
            "%s weakens the Psalm configuration:\n- %s",
            $file,
            implode("\n- ", $problems),
        ));
    }
}
