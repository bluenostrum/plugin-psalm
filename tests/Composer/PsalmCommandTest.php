<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Tests\Composer;

use Bluenostrum\Psalm\Composer\PsalmCommand;
use Bluenostrum\Psalm\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use function dirname;
use function sprintf;
use function symlink;

use const PHP_BINARY;

/**
 * Each test lays a project out the way a consumer installs the package, borrowing this
 * repository's vendor/bin and autoloader, and runs the command from its root through
 * tests/Composer/run.php, as "composer psalm" runs it.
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

    private function psalm(TemporaryProject $project): Process
    {
        $process = new Process(
            [PHP_BINARY, __DIR__ . '/run.php', 'psalm', '--no-ansi'],
            $project->root,
            ['COMPOSER' => false, 'XDEBUG_MODE' => 'off'],
            timeout: null,
        );

        $process->run();

        return $process;
    }

    #[TestDox('passes a project whose settings suppress the issue for the file, and leaves var/psalm.xml in place')]
    public function testPassesWhenTheSettingsSuppressTheIssue(): void
    {
        $project = $this->project([
            'suppress' => [['issue' => 'MissingConstructor', 'paths' => ['src/A.php'], 'reason' => 'Kept.']],
        ]);

        $process = $this->psalm($project);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertFileExists($project->root . '/var/psalm.xml');
    }

    #[TestDox('fails without running Psalm, writing nothing, when the settings would weaken the configuration')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project([
            'suppress' => [['issue' => 'MissingConstructor', 'paths' => ['src'], 'reason' => 'All of it.']],
        ]);

        $process = $this->psalm($project);

        Assert::assertSame(2, $process->getExitCode());

        Assert::assertSame(
            $project->root . "/composer.json weakens the Psalm configuration:\n"
            . '- extra.bluenostrum.psalm.suppress[0].paths holds "src", which covers all of src/: name the files or'
            . " directories inside it that need the suppression.\n",
            $process->getErrorOutput(),
        );

        Assert::assertFileDoesNotExist($project->root . '/var/psalm.xml');
    }

    #[TestDox('reports the issues Psalm finds at level 1')]
    public function testReportsTheIssues(): void
    {
        $project = $this->project();

        $process = $this->psalm($project);

        Assert::assertSame(2, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString('MissingConstructor', $process->getOutput());
    }

    #[TestDox('fails naming the missing executable when Psalm is not installed')]
    public function testRequiresPsalmInstalled(): void
    {
        $project = $this->project(psalmInstalled: false);

        $process = $this->psalm($project);

        Assert::assertSame(1, $process->getExitCode());

        Assert::assertStringContainsString(
            'vendor/bin/psalm is missing: run composer install.',
            $process->getErrorOutput(),
        );

        Assert::assertFileExists($project->root . '/var/psalm.xml');
    }
}
