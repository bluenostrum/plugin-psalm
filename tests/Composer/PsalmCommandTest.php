<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Tests\Composer;

use Bluenostrum\Psalm\Composer\PsalmCommand;
use Bluenostrum\Psalm\Tests\TemporaryProject;
use Composer\Console\Application;
use Composer\Factory;
use Composer\IO\BufferIO;
use Composer\Util\Platform;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

use function chdir;
use function dirname;
use function getcwd;
use function sprintf;
use function symlink;

use const PHP_BINARY;

/**
 * Each test lays a project out the way a consumer installs the package, borrowing this
 * repository's vendor/bin and autoloader, and runs the command in this process from its root, as
 * "composer psalm" runs it, and Psalm with it in a child process.
 */
#[CoversClass(PsalmCommand::class)]
final class PsalmCommandTest extends TestCase
{
    /** A class whose public property no constructor sets, which Psalm reports at level 1. */
    private const string UNSET = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Acme;\n\nfinal class A\n{\n"
        . "    public int \$value;\n}\n";

    /**
     * A project with one class Psalm reports, Psalm installed as a consumer has it.
     *
     * @param array<string, mixed> $settings extra.bluenostrum.psalm
     */
    private function project(array $settings = [], bool $psalmInstalled = true): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->composer([
            'autoload' => ['psr-4' => ['Acme\\' => 'src/']],
            'extra' => ['bluenostrum' => ['psalm' => $settings]],
        ]);

        $project->write('src/A.php', self::UNSET);

        $project->write('vendor/composer/installed.json', '{"packages": []}');

        $repository = dirname(__DIR__, 2);

        $project->write(
            'vendor/autoload.php',
            sprintf("<?php\n\nreturn require '%s/vendor/autoload.php';\n", $repository),
        );

        if ($psalmInstalled) {
            symlink($repository . '/vendor/bin', $project->root . '/vendor/bin');
        }

        return $project;
    }

    /**
     * Runs the command from the project's root in this process, as Composer would with the plugin
     * installed, Psalm's output captured, and XDEBUG_MODE unset before it, so only the command sets
     * it, and restored after it.
     */
    private function psalm(TemporaryProject $project): Ran
    {
        $executor = new CapturingExecutor();

        $command = new PsalmCommand($executor);

        $io = new BufferIO();

        $command->setApplication(new Application());

        $command->setIO($io);

        $command->setComposer(Factory::create($io, $project->root . '/composer.json', true, true));

        $directory = getcwd();

        $mode = Platform::getEnv('XDEBUG_MODE');

        Platform::clearEnv('XDEBUG_MODE');

        chdir($project->root);

        try {
            $status = new CommandTester($command)->execute([]);
        } finally {
            chdir($directory === false ? '/' : $directory);

            $mode === false ? Platform::clearEnv('XDEBUG_MODE') : Platform::putEnv('XDEBUG_MODE', $mode);
        }

        return new Ran($status, $executor->runs, $executor->output, $io->getOutput());
    }

    #[TestDox('passes a project whose settings suppress the issue for the file, and leaves var/psalm.xml in place')]
    public function testPassesWhenTheSettingsSuppressTheIssue(): void
    {
        $project = $this->project([
            'suppress' => [['issue' => 'MissingConstructor', 'paths' => ['src/A.php'], 'reason' => 'Kept.']],
        ]);

        $ran = $this->psalm($project);

        Assert::assertSame(0, $ran->status, $ran->psalm . $ran->messages);

        Assert::assertSame(
            [
                [
                    'command' => [PHP_BINARY, $project->root . '/vendor/bin/psalm', '--config', 'var/psalm.xml'],
                    'XDEBUG_MODE' => 'off',
                ],
            ],
            $ran->runs,
        );

        Assert::assertMatchesRegularExpression('/No errors found!|^0 issues$/m', $ran->psalm);

        Assert::assertSame('', $ran->messages);

        Assert::assertFileExists($project->root . '/var/psalm.xml');
    }

    #[TestDox('fails without running Psalm, writing nothing, when the settings would weaken the configuration')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project([
            'suppress' => [['issue' => 'MissingConstructor', 'paths' => ['src'], 'reason' => 'All of it.']],
        ]);

        $ran = $this->psalm($project);

        Assert::assertSame(2, $ran->status);

        Assert::assertSame(
            $project->root . "/composer.json weakens the Psalm configuration:\n"
            . '- extra.bluenostrum.psalm.suppress[0].paths holds "src", which covers all of src/: name the files or'
            . " directories inside it that need the suppression.\n",
            $ran->messages,
        );

        Assert::assertSame([], $ran->runs);

        Assert::assertFileDoesNotExist($project->root . '/var/psalm.xml');
    }

    #[TestDox('reports the issues Psalm finds at level 1')]
    public function testReportsTheIssues(): void
    {
        $ran = $this->psalm($this->project());

        Assert::assertSame(2, $ran->status, $ran->psalm . $ran->messages);

        Assert::assertStringContainsString('MissingConstructor', $ran->psalm);
    }

    #[TestDox('fails naming the missing executable when Psalm is not installed')]
    public function testRequiresPsalmInstalled(): void
    {
        $project = $this->project(psalmInstalled: false);

        $ran = $this->psalm($project);

        Assert::assertSame(1, $ran->status);

        Assert::assertSame(
            $project->root . "/vendor/bin/psalm is missing: run composer install.\n",
            $ran->messages,
        );

        Assert::assertSame([], $ran->runs);

        Assert::assertFileExists($project->root . '/var/psalm.xml');
    }
}
