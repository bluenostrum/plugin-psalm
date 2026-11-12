<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Tests\Composer;

use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;

use function is_string;

/**
 * Runs what a command hands executeTty() without a terminal, keeping each command with the
 * XDEBUG_MODE it ran under and its standard output, so a test running the command in process reads
 * what it ran and what Psalm printed.
 */
final class CapturingExecutor extends ProcessExecutor
{
    /** @var list<array{command: string|non-empty-list<string>, XDEBUG_MODE: string|false}> */
    public array $runs = [];

    public string $output = '';

    /** @param string|non-empty-list<string> $command */
    #[Override]
    public function executeTty($command, string|null $cwd = null): int
    {
        $this->runs[] = ['command' => $command, 'XDEBUG_MODE' => Platform::getEnv('XDEBUG_MODE')];

        $output = '';

        $status = $this->execute($command, $output, $cwd);

        $this->output .= is_string($output) ? $output : '';

        return $status;
    }
}
