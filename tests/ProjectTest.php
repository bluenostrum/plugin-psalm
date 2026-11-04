<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Tests;

use Bluenostrum\Psalm\Project;
use JsonException;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function sprintf;

#[CoversClass(Project::class)]
final class ProjectTest extends TestCase
{
    /** @return iterable<string, array{string, string|null}> */
    public static function providePaths(): iterable
    {
        yield 'plain' => ['src', 'src'];

        yield 'dot prefix and trailing slash' => ['./src/', 'src'];

        yield 'dot segment inside' => ['src/./Legacy', 'src/Legacy'];

        yield 'backslashes' => ['src\\Legacy', 'src/Legacy'];

        yield 'the root' => ['.', ''];

        yield 'absolute' => ['/tmp/src', null];

        yield 'climbing out' => ['src/../..', null];
    }

    #[TestDox('The exclusions are what extra.bluenostrum.exclude holds, or null')]
    public function testReadsTheExclusions(): void
    {
        $project = new TemporaryProject();

        $project->settings(null, [['paths' => ['tests/Fixture'], 'reason' => 'R.']]);

        Assert::assertSame(
            [['paths' => ['tests/Fixture'], 'reason' => 'R.']],
            Project::at($project->root)->exclude(),
        );

        $project->settings(['paths' => ['bin']]);

        Assert::assertNull(Project::at($project->root)->exclude());

        $project->composer(['name' => 'acme/app']);

        Assert::assertNull(Project::at($project->root)->exclude());
    }

    #[TestDox('The settings are what extra.bluenostrum.psalm holds, or null')]
    public function testReadsTheSettings(): void
    {
        $project = new TemporaryProject();

        $project->settings(['paths' => ['bin']]);

        Assert::assertSame(['paths' => ['bin']], Project::at($project->root)->settings());

        Assert::assertSame($project->root . '/composer.json', Project::at($project->root)->file());

        $project->composer(['name' => 'acme/app']);

        Assert::assertNull(Project::at($project->root)->settings());
    }

    #[TestDox('A composer.json that is not valid JSON is refused, naming the file and keeping the cause')]
    public function testRefusesInvalidJson(): void
    {
        $project = new TemporaryProject();

        $project->write('composer.json', '{');

        try {
            Project::at($project->root);

            Assert::fail('No exception was thrown.');
        } catch (RuntimeException $runtimeException) {
            Assert::assertSame(
                sprintf('%s/composer.json is not valid JSON.', $project->root),
                $runtimeException->getMessage(),
            );

            Assert::assertInstanceOf(JsonException::class, $runtimeException->getPrevious());
        }
    }

    #[TestDox('A composer.json that is not a JSON object is refused')]
    public function testRefusesNonObjectJson(): void
    {
        $project = new TemporaryProject();

        $project->write('composer.json', '"text"');

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf('%s/composer.json is not a JSON object.', $project->root));

        Project::at($project->root);
    }

    #[DataProvider('providePaths')]
    #[TestDox('relative() normalises a path under the root and refuses one outside it: $_dataName')]
    public function testRelativeNormalisesPaths(string $path, string|null $relative): void
    {
        Assert::assertSame($relative, Project::relative($path));
    }

    #[TestDox('A project without a readable composer.json is refused')]
    public function testRequiresAComposerJson(): void
    {
        $project = new TemporaryProject();

        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessageIsOrContains(sprintf(
            'No readable composer.json in %s; run it from the project root.',
            $project->root,
        ));

        Project::at($project->root);
    }
}
