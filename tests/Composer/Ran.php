<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Tests\Composer;

/**
 * What a command run in process left: its status, the commands it ran with the XDEBUG_MODE each ran
 * under, Psalm's output, and what the command wrote.
 */
final readonly class Ran
{
    /** @param list<array{command: string|non-empty-list<string>, XDEBUG_MODE: string|false}> $runs */
    public function __construct(public int $status, public array $runs, public string $psalm, public string $messages)
    {
    }
}
