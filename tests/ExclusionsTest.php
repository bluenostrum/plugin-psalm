<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Tests;

use Bluenostrum\Psalm\Exclusions;
use Bluenostrum\Psalm\Project;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function json_encode;
use function mkdir;

use const JSON_THROW_ON_ERROR;

#[CoversClass(Exclusions::class)]
final class ExclusionsTest extends TestCase
{
    private const string AT = 'extra.bluenostrum.exclude';

    private const string SHAPE = ' must be a list of exclusions, each an object of paths and reason.';

    private const string ENTRY = ' must be an object of paths and reason.';

    private const string FIELD = ' is no setting: an exclusion holds paths and reason.';

    private const string NO_PATHS = '.paths must list at least one path.';

    private const string REASON = '.reason must say why the paths hold no code to check: no exclusion goes'
        . ' without one.';

    private const string OUTSIDE = '", which is no path inside the project: name one relative to the root,'
        . ' without "..".';

    private const string WHOLE = '", which is the whole project: name the files or directories in it that hold'
        . ' no code to check.';

    private const string NOTHING = '", which matches nothing.';

    private const string COVERS = '/: name the files or directories inside it that hold no code to check.';

    /**
     * A project with every layout directory, bin/ and public/ holding one file each, src/ files and
     * a directory, tests/ files, directories sharing a prefix and a dotfile, and docs/, whose
     * composer.json holds the exclusions.
     */
    private function project(TemporaryProject $directory, mixed $exclude): Project
    {
        $directory->settings(null, $exclude);

        $files = [
            'bin/console',
            'public/index.php',
            'src/A.php',
            'src/Legacy/B.php',
            'src/Legacy/C.php',
            'tests/.phpunit.cache',
            'tests/ATest.php',
            'tests/Fixture/D.php',
            'tests/FixtureTest.php',
            'tests/Fixtures/E.php',
            'docs/example.php',
        ];

        foreach ($files as $file) {
            $directory->write($file);
        }

        return Project::at($directory->root);
    }

    /**
     * Exclusions, and the paths and problems they make.
     *
     * @return iterable<string, array{mixed, list<string>, list<string>}>
     */
    public static function provideExclusions(): iterable
    {
        yield 'none' => [null, [], []];

        yield 'an empty list' => [[], [], []];

        yield 'a directory, patterns within one segment and a file' => [
            [
                ['paths' => ['./tests/Fixture/', 'src/Legacy/*'], 'reason' => 'Fixtures and generated code.'],
                ['paths' => ['docs/example.php', 'src/*.php', 'tests/*'], 'reason' => 'R.'],
            ],
            [
                'tests/Fixture',
                'src/Legacy/B.php',
                'src/Legacy/C.php',
                'docs/example.php',
                'src/A.php',
                'tests/ATest.php',
                'tests/Fixture',
                'tests/FixtureTest.php',
                'tests/Fixtures',
            ],
            [],
        ];

        yield 'exclusions that are no list' => ['tests/Fixture', [], [self::AT . self::SHAPE]];

        yield 'exclusions that are an object' => [
            ['paths' => ['tests/Fixture'], 'reason' => 'R.'],
            [],
            [self::AT . self::SHAPE],
        ];

        yield 'exclusions that are no object' => [
            ['tests/Fixture', [], 1, ['paths' => ['tests/Fixture'], 'reason' => 'R.']],
            ['tests/Fixture'],
            [self::AT . '[0]' . self::ENTRY, self::AT . '[1]' . self::ENTRY, self::AT . '[2]' . self::ENTRY],
        ];

        yield 'exclusions with an unknown field, no paths and no reason' => [
            [
                ['path' => 'tests/Fixture'],
                ['paths' => ['tests/Fixture'], 'tools' => ['psalm'], 'reason' => 'R.', 'why' => 'R.'],
            ],
            ['tests/Fixture'],
            [
                self::AT . '[0].path' . self::FIELD,
                self::AT . '[0]' . self::NO_PATHS,
                self::AT . '[0]' . self::REASON,
                self::AT . '[1].tools' . self::FIELD,
                self::AT . '[1].why' . self::FIELD,
            ],
        ];

        yield 'exclusions with empty paths, paths that are no list and a blank reason' => [
            [
                ['paths' => [], 'reason' => ' '],
                ['paths' => 'tests/Fixture', 'reason' => 1],
                ['paths' => ['a' => 'tests/Fixture'], 'reason' => 'R.'],
            ],
            [],
            [
                self::AT . '[0]' . self::NO_PATHS,
                self::AT . '[0]' . self::REASON,
                self::AT . '[1]' . self::NO_PATHS,
                self::AT . '[1]' . self::REASON,
                self::AT . '[2]' . self::NO_PATHS,
            ],
        ];

        yield 'exclusions with a blank path or a number' => [
            [['paths' => ['tests/Fixture', ' '], 'reason' => 'R.'], ['paths' => [1], 'reason' => 'R.']],
            [],
            [self::AT . '[0].paths must hold paths only.', self::AT . '[1].paths must hold paths only.'],
        ];

        yield 'paths outside the project, and the whole project' => [
            [['paths' => ['/tmp/src', 'tests/../..', '../shared', '.', './', 'tests/Fixture'], 'reason' => 'R.']],
            ['tests/Fixture'],
            [
                self::AT . '[0].paths holds "/tmp/src' . self::OUTSIDE,
                self::AT . '[0].paths holds "tests/../..' . self::OUTSIDE,
                self::AT . '[0].paths holds "../shared' . self::OUTSIDE,
                self::AT . '[0].paths holds ".' . self::WHOLE,
                self::AT . '[0].paths holds "./' . self::WHOLE,
            ],
        ];

        yield 'paths and patterns matching nothing, ? and [ matching themselves' => [
            [
                [
                    'paths' => ['tests/Missing', 'tests/Fixture/*.txt', 'tests/Fixture/?.php', 'src/[AB].php'],
                    'reason' => 'R.',
                ],
            ],
            [],
            [
                self::AT . '[0].paths holds "tests/Missing' . self::NOTHING,
                self::AT . '[0].paths holds "tests/Fixture/*.txt' . self::NOTHING,
                self::AT . '[0].paths holds "tests/Fixture/?.php' . self::NOTHING,
                self::AT . '[0].paths holds "src/[AB].php' . self::NOTHING,
            ],
        ];

        yield 'paths and patterns covering a layout directory, a line for each' => [
            [
                ['paths' => ['src', './tests/', 'bin', 'public/', 'docs'], 'reason' => 'R.'],
                ['paths' => ['bin/*', 'public/*.php', 'src/*', '*'], 'reason' => 'R.'],
            ],
            ['docs'],
            [
                self::AT . '[0].paths holds "src", which covers all of src' . self::COVERS,
                self::AT . '[0].paths holds "./tests/", which covers all of tests' . self::COVERS,
                self::AT . '[0].paths holds "bin", which covers all of bin' . self::COVERS,
                self::AT . '[0].paths holds "public/", which covers all of public' . self::COVERS,
                self::AT . '[1].paths holds "bin/*", which covers all of bin' . self::COVERS,
                self::AT . '[1].paths holds "public/*.php", which covers all of public' . self::COVERS,
                self::AT . '[1].paths holds "src/*", which covers all of src' . self::COVERS,
                self::AT . '[1].paths holds "*", which covers all of bin' . self::COVERS,
                self::AT . '[1].paths holds "*", which covers all of public' . self::COVERS,
                self::AT . '[1].paths holds "*", which covers all of src' . self::COVERS,
                self::AT . '[1].paths holds "*", which covers all of tests' . self::COVERS,
            ],
        ];
    }

    /**
     * @param list<string> $paths
     * @param list<string> $problems
     */
    #[DataProvider('provideExclusions')]
    #[TestDox('Exclusions are expanded, or refused with every problem: $_dataName')]
    public function testExpandsOrRefusesExclusions(mixed $exclude, array $paths, array $problems): void
    {
        $directory = new TemporaryProject();

        $exclusions = Exclusions::of($this->project($directory, $exclude));

        Assert::assertSame(['paths' => $paths, 'problems' => $problems], [
            'paths' => $exclusions->paths,
            'problems' => $exclusions->problems,
        ]);
    }

    #[TestDox('An empty layout directory is covered by nothing but its own path')]
    public function testLeavesAnEmptyLayoutDirectoryUncovered(): void
    {
        $directory = new TemporaryProject();

        $directory->settings(null, [['paths' => ['tests/Fixture/*'], 'reason' => 'R.']]);

        $directory->write('tests/Fixture/D.php');

        mkdir($directory->root . '/public');

        $exclusions = Exclusions::of(Project::at($directory->root));

        Assert::assertSame([[], ['tests/Fixture/D.php']], [$exclusions->problems, $exclusions->paths]);
    }

    #[TestDox('A project root holding pattern characters is taken as it is')]
    public function testTakesARootWithPatternCharacters(): void
    {
        $directory = new TemporaryProject();

        $directory->write('a[1]*/composer.json', json_encode(
            ['extra' => ['bluenostrum' => ['exclude' => [['paths' => ['tests/Fixture/*'], 'reason' => 'R.']]]]],
            JSON_THROW_ON_ERROR,
        ));

        $directory->write('a[1]*/tests/Fixture/D.php');

        $directory->write('a1x/tests/Fixture/E.php');

        $exclusions = Exclusions::of(Project::at($directory->root . '/a[1]*'));

        Assert::assertSame([[], ['tests/Fixture/D.php']], [$exclusions->problems, $exclusions->paths]);
    }
}
