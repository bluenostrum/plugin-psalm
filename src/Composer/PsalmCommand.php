<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Composer;

use Bluenostrum\Composer\Project;
use Bluenostrum\Psalm\Configuration;
use Composer\Command\BaseCommand;
use Composer\Util\Platform;
use Composer\Util\ProcessExecutor;
use Override;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function getcwd;
use function is_file;
use function is_string;
use function sprintf;

use const PHP_BINARY;

/**
 * composer psalm: writes the project's var/psalm.xml from the shared settings and
 * extra.bluenostrum.psalm, then runs Psalm on it; the root holds no tool file. The command line is
 * the package's: the project adds nothing to it, so nothing narrows the run; what a project adds
 * goes in its composer.json, where Settings refuses anything that would weaken the analysis.
 */
#[AsCommand(
    name: 'psalm',
    description: 'Writes var/psalm.xml from the shared configuration and composer.json, and runs Psalm on it',
)]
final class PsalmCommand extends BaseCommand
{
    /** @param ProcessExecutor|null $executor What runs Psalm; Composer's own, writing to the IO, when null. */
    public function __construct(private readonly ProcessExecutor|null $executor = null)
    {
        parent::__construct();
    }

    /** The Psalm executable under Composer's bin directory. */
    private function binary(mixed $binDir): string
    {
        return (is_string($binDir) ? $binDir : 'vendor/bin') . '/psalm';
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $root = getcwd();

        try {
            Configuration::write(Project::at($root === false ? '.' : $root));
        } catch (RuntimeException $runtimeException) {
            $this->getIO()->writeError($runtimeException->getMessage());

            return Command::INVALID;
        }

        $psalm = $this->binary($this->requireComposer()->getConfig()->get('bin-dir'));

        if (! is_file($psalm)) {
            $this->getIO()->writeError(sprintf('<error>%s is missing: run composer install.</error>', $psalm));

            return Command::FAILURE;
        }

        Platform::putEnv('XDEBUG_MODE', 'off');

        return ($this->executor ?? new ProcessExecutor($this->getIO()))->executeTty([
            PHP_BINARY,
            $psalm,
            '--config',
            Configuration::FILE,
        ]);
    }
}
