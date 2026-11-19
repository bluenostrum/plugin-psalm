<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Tests;

use Bluenostrum\Composer\Project;
use Bluenostrum\Psalm\PackageStubs;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PackageStubs::class)]
final class PackageStubsTest extends TestCase
{
    /** Asserts that reading the installed packages' stubs is refused with exactly this message. */
    private function assertRefused(TemporaryProject $project, string $message): void
    {
        try {
            PackageStubs::of(Project::at($project->root));

            Assert::fail('No exception was thrown.');
        } catch (RuntimeException $runtimeException) {
            Assert::assertSame($message, $runtimeException->getMessage());
        }
    }

    /** @return iterable<string, array{mixed, string}> the stub and how the refusal quotes it */
    public static function provideRefusedStubs(): iterable
    {
        yield 'climbing out of the package' => ['../other/stub.php', '"../other/stub.php"'];

        yield 'absolute' => ['/tmp/stub.php', '"/tmp/stub.php"'];

        yield 'the package itself' => ['.', '"."'];

        yield 'no string' => [['stub.php'], '["stub.php"]'];
    }

    #[TestDox('A project without installed packages has no package stubs')]
    public function testHasNoneWithoutInstalledPackages(): void
    {
        $project = new TemporaryProject();

        $project->composer([]);

        Assert::assertSame([], PackageStubs::of(Project::at($project->root)));
    }

    #[TestDox('The stubs are what the bluenostrum packages declare, keyed to each')]
    public function testReadsTheStubs(): void
    {
        $project = new TemporaryProject();

        $project->composer([]);

        foreach (['framework/stubs/brick-math.php', 'framework/stubs/doctrine.php', 'utility/stub.phpstub'] as $file) {
            $project->write('vendor/bluenostrum/' . $file);
        }

        $project->installed([
            [
                'name' => 'bluenostrum/framework',
                'extra' => ['psalm' => ['stubs' => ['stubs/brick-math.php', 'stubs/doctrine.php']]],
            ],
            ['name' => 'vimeo/psalm', 'extra' => ['psalm' => ['stubs' => ['stubs/CoreGenericClasses.phpstub']]]],
            ['name' => 'bluenostrum/plugin-phpcs', 'extra' => ['psalm' => 'none']],
            ['name' => 'bluenostrum/plugin-rector'],
            ['extra' => ['psalm' => ['stubs' => ['stub.php']]]],
            ['name' => 1],
            ['name' => 'bluenostrum/utility', 'extra' => ['psalm' => ['stubs' => ['./stub.phpstub']]]],
        ]);

        Assert::assertSame(
            [
                'vendor/bluenostrum/framework/stubs/brick-math.php' => 'bluenostrum/framework',
                'vendor/bluenostrum/framework/stubs/doctrine.php' => 'bluenostrum/framework',
                'vendor/bluenostrum/utility/stub.phpstub' => 'bluenostrum/utility',
            ],
            PackageStubs::of(Project::at($project->root)),
        );
    }

    #[TestDox('The stubs lie in the vendor directory composer.json configures')]
    public function testReadsTheStubsFromTheConfiguredVendorDirectory(): void
    {
        $project = new TemporaryProject();

        $project->composer(['config' => ['vendor-dir' => 'lib']]);

        $project->write('lib/bluenostrum/framework/stub.php');

        $project->write(
            'lib/composer/installed.json',
            '{"packages": [{"name": "bluenostrum/framework", "extra": {"psalm": {"stubs": ["stub.php"]}}}]}',
        );

        Assert::assertSame(
            ['lib/bluenostrum/framework/stub.php' => 'bluenostrum/framework'],
            PackageStubs::of(Project::at($project->root)),
        );
    }

    #[TestDox('A stub that does not exist is refused')]
    public function testRefusesAMissingStub(): void
    {
        $project = new TemporaryProject();

        $project->composer([]);

        $project->write('vendor/bluenostrum/framework/resources/stubs/.keep');

        $project->installed([
            ['name' => 'bluenostrum/framework', 'extra' => ['psalm' => ['stubs' => ['resources/stubs']]]],
        ]);

        $this->assertRefused(
            $project,
            'bluenostrum/framework declares vendor/bluenostrum/framework/resources/stubs under extra.psalm.stubs,'
            . ' which does not exist: reinstall it.',
        );
    }

    #[DataProvider('provideRefusedStubs')]
    #[TestDox('A stub that is no file inside the package is refused: $_dataName')]
    public function testRefusesAStubOutsideThePackage(mixed $stub, string $quoted): void
    {
        $project = new TemporaryProject();

        $project->composer([]);

        $project->installed([
            ['name' => 'bluenostrum/framework', 'extra' => ['psalm' => ['stubs' => [$stub]]]],
        ]);

        $this->assertRefused(
            $project,
            'bluenostrum/framework declares ' . $quoted
            . ' under extra.psalm.stubs, which is no file inside the package: update or reinstall it.',
        );
    }
}
