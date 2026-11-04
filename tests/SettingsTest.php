<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm\Tests;

use Bluenostrum\Psalm\InvalidSettings;
use Bluenostrum\Psalm\Project;
use Bluenostrum\Psalm\Settings;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Psalm\Issue\MixedAssignment;
use Psalm\PhpUnitPlugin\Plugin;

use function implode;
use function json_encode;

use const JSON_THROW_ON_ERROR;

#[CoversClass(Settings::class)]
#[CoversClass(InvalidSettings::class)]
final class SettingsTest extends TestCase
{
    private const string AT = 'extra.bluenostrum.psalm';

    private const string KEYS = 'paths, ignoreFiles, suppress, stubs and plugins';

    private const string OUTSIDE = '", which is no path inside the project: name one relative to the root,'
        . ' without "..".';

    private const string IGNORE_REASON = '.reason must say why Psalm cannot analyse the code there: no ignore goes'
        . ' without one.';

    private const string SUPPRESS_REASON = '.reason must say why the issue cannot be fixed there: no suppression goes'
        . ' without one.';

    private const string STUB_SHAPE = ' must be a path, or an object of path and preloadClasses.';

    private const string LOADED = ', which the shared configuration loads already: remove it.';

    private const string EXCLUDE = 'extra.bluenostrum.exclude';

    private const string EXCLUDE_REASON = '.reason must say why the paths are no code to check: no exclusion goes'
        . ' without one.';

    private const string EXCLUDE_ENTRY = ' must be an object of paths and reason.';

    private const string NOTHING = '", which matches no file or directory.';

    /**
     * A project with src/, tests/, bin/, public/ and resources/migrations/, a docs/ directory and
     * the srcs/ and tes/ siblings of the analysed paths, two stub files and a root PHP file, whose
     * composer.json holds the settings and, unless null, the exclusions.
     */
    private function project(TemporaryProject $directory, mixed $settings, mixed $exclude = null): Project
    {
        $directory->settings($settings, $exclude);

        $files = [
            'src/A.php',
            'src/Entity/B.php',
            'src/Legacy/B.php',
            'src/Legacy/C.php',
            'tests/ATest.php',
            'tests/Fixture/D.php',
            'bin/console',
            'public/index.php',
            'resources/migrations/V1.php',
            'resources/stubs/php85.php',
            'resources/stubs/symfony.php',
            'docs/example.php',
            'srcs/E.php',
            'tes/F.php',
            'composer-dependency-analyser.php',
        ];

        foreach ($files as $file) {
            $directory->write($file);
        }

        return Project::at($directory->root);
    }

    /**
     * Exclusions and settings, and the ignored files they make.
     *
     * @return iterable<string, array{mixed, mixed, list<string>}>
     */
    public static function provideExclusions(): iterable
    {
        yield 'none' => [null, [], []];

        yield 'an empty list' => [[], null, []];

        yield 'a directory, a pattern and a file, after the ignored files' => [
            [
                ['paths' => ['./tests/Fixture/', 'src/Legacy/*'], 'reason' => 'Fixtures and generated code.'],
                ['paths' => ['src/*/B.php', 'src/A.php'], 'reason' => 'Generated.'],
            ],
            ['ignoreFiles' => [['paths' => ['src/Entity'], 'reason' => 'R.']]],
            [
                'src/Entity',
                'tests/Fixture',
                'src/Legacy/B.php',
                'src/Legacy/C.php',
                'src/Entity/B.php',
                'src/Legacy/B.php',
                'src/A.php',
            ],
        ];

        yield 'a path inside an analysed path the settings add' => [
            [['paths' => ['resources/migrations/V1.php', 'bin/*'], 'reason' => 'Generated.']],
            ['paths' => ['bin', 'resources/migrations']],
            ['resources/migrations/V1.php', 'bin/console'],
        ];
    }

    /**
     * Exclusions and settings, and the problems they are refused with.
     *
     * @return iterable<string, array{mixed, mixed, list<string>}>
     */
    public static function provideRefusedExclusions(): iterable
    {
        yield 'exclusions that are no list' => ['tests/Fixture', null, [self::EXCLUDE . ' must be a list.']];

        yield 'exclusions that are an object' => [
            ['paths' => ['tests/Fixture'], 'reason' => 'R.'],
            null,
            [self::EXCLUDE . ' must be a list.'],
        ];

        yield 'an exclusion that is no object' => [
            ['tests/Fixture', [], ['paths' => ['tests/Fixture'], 'reason' => 'R.']],
            null,
            [self::EXCLUDE . '[0]' . self::EXCLUDE_ENTRY, self::EXCLUDE . '[1]' . self::EXCLUDE_ENTRY],
        ];

        yield 'an exclusion with an unknown field, no paths and no reason' => [
            [
                ['path' => 'tests/Fixture'],
                ['paths' => ['tests/Fixture'], 'reason' => 'R.', 'tools' => ['psalm']],
            ],
            null,
            [
                self::EXCLUDE . '[0].path is no setting: an entry holds paths and reason.',
                self::EXCLUDE . '[0].paths must list at least one path.',
                self::EXCLUDE . '[0]' . self::EXCLUDE_REASON,
                self::EXCLUDE . '[1].tools is no setting: an entry holds paths and reason.',
            ],
        ];

        yield 'an exclusion with empty paths and a blank reason' => [
            [['paths' => [], 'reason' => ' '], ['paths' => 'tests/Fixture', 'reason' => 1]],
            null,
            [
                self::EXCLUDE . '[0].paths must list at least one path.',
                self::EXCLUDE . '[0]' . self::EXCLUDE_REASON,
                self::EXCLUDE . '[1].paths must list at least one path.',
                self::EXCLUDE . '[1]' . self::EXCLUDE_REASON,
            ],
        ];

        yield 'an exclusion with a blank path or a number' => [
            [['paths' => ['tests/Fixture', ''], 'reason' => 'R.'], ['paths' => [1], 'reason' => 'R.']],
            null,
            [self::EXCLUDE . '[0].paths must hold paths only.', self::EXCLUDE . '[1].paths must hold paths only.'],
        ];

        yield 'paths outside the project, climbing out or naming the root' => [
            [['paths' => ['/tmp/src', 'tests/../..', '.', './', 'tests/Fixture'], 'reason' => 'R.']],
            null,
            [
                self::EXCLUDE . '[0].paths holds "/tmp/src' . self::OUTSIDE,
                self::EXCLUDE . '[0].paths holds "tests/../..' . self::OUTSIDE,
                self::EXCLUDE . '[0].paths holds ".' . self::OUTSIDE,
                self::EXCLUDE . '[0].paths holds "./' . self::OUTSIDE,
            ],
        ];

        yield 'paths and patterns matching nothing, with ? and [ taken as they are' => [
            [
                [
                    'paths' => ['tests/Missing', 'tests/Fixture/*.txt', 'tests/Fixture/?.php', 'src/[AB].php'],
                    'reason' => 'R.',
                ],
            ],
            null,
            [
                self::EXCLUDE . '[0].paths holds "tests/Missing' . self::NOTHING,
                self::EXCLUDE . '[0].paths holds "tests/Fixture/*.txt' . self::NOTHING,
                self::EXCLUDE . '[0].paths holds "tests/Fixture/?.php' . self::NOTHING,
                self::EXCLUDE . '[0].paths holds "src/[AB].php' . self::NOTHING,
            ],
        ];

        yield 'paths and patterns covering a directory of the layout' => [
            [
                ['paths' => ['src', './tests/', 'bin', 'public/', '*', 'tests/Fixture'], 'reason' => 'R.'],
                ['paths' => ['s*'], 'reason' => 'R.'],
            ],
            null,
            [
                self::EXCLUDE . '[0].paths holds "src", which covers all of src/: name the files or directories'
                . ' inside it that need the exclusion.',
                self::EXCLUDE . '[0].paths holds "./tests/", which covers all of tests/: name the files or'
                . ' directories inside it that need the exclusion.',
                self::EXCLUDE . '[0].paths holds "bin", which covers all of bin/: name the files or directories'
                . ' inside it that need the exclusion.',
                self::EXCLUDE . '[0].paths holds "public/", which covers all of public/: name the files or'
                . ' directories inside it that need the exclusion.',
                self::EXCLUDE . '[0].paths holds "*", which covers all of bin/: name the files or directories'
                . ' inside it that need the exclusion.',
                self::EXCLUDE . '[1].paths holds "s*", which covers all of src/: name the files or directories'
                . ' inside it that need the exclusion.',
            ],
        ];

        yield 'paths in no analysed path, or covering one the settings add' => [
            [
                ['paths' => ['docs/example.php', 'tes', 'resources', 'resources/migrations'], 'reason' => 'R.'],
                ['paths' => ['resources/*'], 'reason' => 'R.'],
            ],
            ['paths' => ['resources/migrations']],
            [
                self::EXCLUDE . '[0].paths holds "docs/example.php", which lies in no path Psalm analyses'
                . ' (src, tests, resources/migrations): name one inside them.',
                self::EXCLUDE . '[0].paths holds "tes", which lies in no path Psalm analyses'
                . ' (src, tests, resources/migrations): name one inside them.',
                self::EXCLUDE . '[0].paths holds "resources", which covers all of resources/migrations/: name the'
                . ' files or directories inside it that need the exclusion.',
                self::EXCLUDE . '[0].paths holds "resources/migrations", which covers all of resources/migrations/:'
                . ' name the files or directories inside it that need the exclusion.',
                self::EXCLUDE . '[1].paths holds "resources/*", which covers all of resources/migrations/: name the'
                . ' files or directories inside it that need the exclusion.',
            ],
        ];

        yield 'exclusions refused after the settings' => [
            [['paths' => ['src'], 'reason' => 'R.']],
            ['errorLevel' => 3],
            [
                self::AT . '.errorLevel is no setting: the settings are ' . self::KEYS . '.',
                self::EXCLUDE . '[0].paths holds "src", which covers all of src/: name the files or directories'
                . ' inside it that need the exclusion.',
            ],
        ];
    }

    /**
     * Settings, and what they make.
     *
     * @return iterable<string, array{mixed, array<string, mixed>}>
     */
    public static function provideValidSettings(): iterable
    {
        $empty = ['paths' => [], 'ignoreFiles' => [], 'suppress' => [], 'stubs' => [], 'plugins' => []];

        yield 'none' => [null, $empty];

        yield 'empty' => [[], $empty];

        yield 'every setting' => [
            [
                'paths' => ['bin', './resources/migrations/', 'composer-dependency-analyser.php', 'srcs'],
                'ignoreFiles' => [
                    ['paths' => ['tests/Fixture', 'src/Legacy/*'], 'reason' => 'Fixtures and generated code.'],
                    ['paths' => ['resources/migrations/V1.php'], 'reason' => 'Generated.'],
                ],
                'suppress' => [
                    ['issue' => 'ClassMustBeFinal', 'paths' => ['src/Entity'], 'reason' => 'Doctrine proxies.'],
                    ['issue' => 'MixedAssignment', 'paths' => ['tests', 'bin/console'], 'reason' => 'R.'],
                    ['issue' => 'ClassMustBeFinal', 'paths' => ['src/Legacy/C.php', 'tests/*'], 'reason' => 'R.'],
                ],
                'stubs' => [
                    'resources/stubs/symfony.php',
                    ['path' => 'resources/stubs/php85.php', 'preloadClasses' => true],
                    ['path' => './resources/stubs/symfony.php', 'preloadClasses' => false],
                    ['path' => 'resources/stubs/php85.php'],
                ],
                'plugins' => ['Acme\\Psalm\\Plugin', '\\Acme\\Plugin', 'Acme_Plugin2'],
            ],
            [
                'paths' => ['bin', 'resources/migrations', 'composer-dependency-analyser.php', 'srcs'],
                'ignoreFiles' => ['tests/Fixture', 'src/Legacy/*', 'resources/migrations/V1.php'],
                'suppress' => [
                    'ClassMustBeFinal' => ['src/Entity', 'src/Legacy/C.php', 'tests/*'],
                    'MixedAssignment' => ['tests', 'bin/console'],
                ],
                'stubs' => [
                    ['path' => 'resources/stubs/symfony.php', 'preloadClasses' => false],
                    ['path' => 'resources/stubs/php85.php', 'preloadClasses' => true],
                    ['path' => 'resources/stubs/symfony.php', 'preloadClasses' => false],
                    ['path' => 'resources/stubs/php85.php', 'preloadClasses' => false],
                ],
                'plugins' => ['Acme\\Psalm\\Plugin', '\\Acme\\Plugin', 'Acme_Plugin2'],
            ],
        ];
    }

    /** @return iterable<string, array{mixed, list<string>}> */
    public static function provideWeakenedSettings(): iterable
    {
        yield 'settings that are no object' => ['max', [self::AT . ' must be an object of ' . self::KEYS . '.']];

        yield 'settings that are a list' => [['src'], [self::AT . ' must be an object of ' . self::KEYS . '.']];

        yield 'an unknown setting' => [
            ['errorLevel' => 3],
            [self::AT . '.errorLevel is no setting: the settings are ' . self::KEYS . '.'],
        ];

        yield 'an unknown setting after a known one' => [
            ['plugins' => ['Acme\\Plugin'], 'errorBaseline' => 'psalm-baseline.xml'],
            [self::AT . '.errorBaseline is no setting: the settings are ' . self::KEYS . '.'],
        ];

        foreach (['paths' => 'path', 'plugins' => 'plugin', 'stubs' => 'stub'] as $key => $item) {
            yield $key . ' that are no list' => [
                [$key => 'src'],
                [self::AT . '.' . $key . ' must list at least one ' . $item . '.'],
            ];

            yield $key . ' that are empty' => [
                [$key => []],
                [self::AT . '.' . $key . ' must list at least one ' . $item . '.'],
            ];

            yield $key . ' that are an object' => [
                [$key => ['a' => 'src']],
                [self::AT . '.' . $key . ' must list at least one ' . $item . '.'],
            ];
        }

        yield 'plugins with a blank name or a number' => [
            ['plugins' => [' ']],
            [self::AT . '.plugins must hold class names only.'],
        ];

        yield 'plugins with a number after a name' => [
            ['plugins' => ['Acme\\Plugin', 1]],
            [self::AT . '.plugins must hold class names only.'],
        ];

        yield 'paths with a number' => [['paths' => [1]], [self::AT . '.paths must hold paths only.']];

        yield 'plugins that are no class names' => [
            ['plugins' => ['Acme Plugin', '1Acme', 'Acme\\', 'Acme\\\\Plugin', 'Acme\\Plugin', ' Acme']],
            [
                self::AT . '.plugins holds "Acme Plugin", which is no class name.',
                self::AT . '.plugins holds "1Acme", which is no class name.',
                self::AT . '.plugins holds "Acme\\", which is no class name.',
                self::AT . '.plugins holds "Acme\\\\Plugin", which is no class name.',
                self::AT . '.plugins holds " Acme", which is no class name.',
            ],
        ];

        yield 'plugins naming the PHPUnit plugin the shared configuration loads' => [
            [
                'plugins' => [
                    'Acme\\Plugin',
                    Plugin::class,
                    '\\psalm\\phpunitplugin\\plugin',
                    'Psalm\\PhpUnitPlugin\\Plugins',
                ],
            ],
            [
                self::AT . '.plugins holds "Psalm\\PhpUnitPlugin\\Plugin"' . self::LOADED,
                self::AT . '.plugins holds "\\psalm\\phpunitplugin\\plugin"' . self::LOADED,
            ],
        ];

        yield 'plugins naming the PHPUnit plugin besides another refusal' => [
            ['plugins' => [Plugin::class, 'Acme Plugin']],
            [
                self::AT . '.plugins holds "Psalm\\PhpUnitPlugin\\Plugin"' . self::LOADED,
                self::AT . '.plugins holds "Acme Plugin", which is no class name.',
            ],
        ];

        foreach (['../shared', '/tmp/src', '.', 'src/..'] as $path) {
            yield 'the path ' . $path => [
                ['paths' => [$path], 'stubs' => [$path, ['path' => $path]]],
                [
                    self::AT . '.paths holds "' . $path . self::OUTSIDE,
                    self::AT . '.stubs[0] holds "' . $path . self::OUTSIDE,
                    self::AT . '.stubs[1].path holds "' . $path . self::OUTSIDE,
                ],
            ];
        }

        yield 'a missing path and stub, and a stub that is a directory' => [
            [
                'paths' => ['lib'],
                'stubs' => ['resources/stubs/doctrine.php', ['path' => 'resources/stubs'], 'resources/stubs'],
            ],
            [
                self::AT . '.paths holds "lib", which does not exist.',
                self::AT . '.stubs[0] holds "resources/stubs/doctrine.php", which does not exist.',
                self::AT . '.stubs[1].path holds "resources/stubs", which does not exist.',
                self::AT . '.stubs[2] holds "resources/stubs", which does not exist.',
            ],
        ];

        yield 'paths each refused after another' => [
            ['paths' => ['/tmp/src', 'lib', 'src', 'bin']],
            [
                self::AT . '.paths holds "/tmp/src' . self::OUTSIDE,
                self::AT . '.paths holds "lib", which does not exist.',
                self::AT . '.paths holds "src", which Psalm analyses already: remove it.',
            ],
        ];

        yield 'paths analysed already' => [
            ['paths' => ['src', 'tests/Fixture', 'bin', 'bin/']],
            [
                self::AT . '.paths holds "src", which Psalm analyses already: remove it.',
                self::AT . '.paths holds "tests/Fixture", which Psalm analyses already: remove it.',
                self::AT . '.paths holds "bin/", which Psalm analyses already: remove it.',
            ],
        ];

        yield 'stubs that are neither a path nor an object' => [
            ['stubs' => [1, ['resources/stubs/php85.php'], true, null]],
            [
                self::AT . '.stubs[0]' . self::STUB_SHAPE,
                self::AT . '.stubs[1]' . self::STUB_SHAPE,
                self::AT . '.stubs[2]' . self::STUB_SHAPE,
                self::AT . '.stubs[3]' . self::STUB_SHAPE,
            ],
        ];

        yield 'stub objects with an unknown field, no path, a blank one, and preloadClasses no boolean' => [
            [
                'stubs' => [
                    ['file' => 'resources/stubs/php85.php'],
                    ['path' => ' ', 'preloadClasses' => true],
                    ['path' => 'resources/stubs/php85.php', 'preloadClasses' => 'yes'],
                    ['path' => 'resources/stubs/missing.php', 'preloadClasses' => 1],
                    ['path' => 1],
                ],
            ],
            [
                self::AT . '.stubs[0].file is no setting: an entry holds path and preloadClasses.',
                self::AT . '.stubs[0].path must name the stub file.',
                self::AT . '.stubs[1].path must name the stub file.',
                self::AT . '.stubs[2].preloadClasses must be true or false.',
                self::AT . '.stubs[3].preloadClasses must be true or false.',
                self::AT . '.stubs[3].path holds "resources/stubs/missing.php", which does not exist.',
                self::AT . '.stubs[4].path must name the stub file.',
            ],
        ];

        yield 'ignoreFiles that are no list' => [
            ['ignoreFiles' => ['paths' => ['tests/Fixture'], 'reason' => 'R.']],
            [self::AT . '.ignoreFiles must be a list.'],
        ];

        yield 'an ignore that is no object' => [
            ['ignoreFiles' => ['tests/Fixture', []]],
            [
                self::AT . '.ignoreFiles[0] must be an object of paths and reason.',
                self::AT . '.ignoreFiles[1] must be an object of paths and reason.',
            ],
        ];

        yield 'an ignore with an unknown field, no paths and no reason' => [
            [
                'ignoreFiles' => [
                    ['path' => 'tests/Fixture'],
                    ['paths' => ['tests/Fixture'], 'reason' => 'R.', 'issue' => 'MixedAssignment'],
                ],
            ],
            [
                self::AT . '.ignoreFiles[0].path is no setting: an entry holds paths and reason.',
                self::AT . '.ignoreFiles[0].paths must list at least one path.',
                self::AT . '.ignoreFiles[0]' . self::IGNORE_REASON,
                self::AT . '.ignoreFiles[1].issue is no setting: an entry holds paths and reason.',
            ],
        ];

        foreach (['src' => 'src', './tests/' => 'tests', 'bin' => 'bin'] as $path => $covered) {
            yield 'an ignore covering ' . $path => [
                ['paths' => ['bin'], 'ignoreFiles' => [['paths' => [$path], 'reason' => 'R.']]],
                [
                    self::AT . '.ignoreFiles[0].paths holds "' . $path . '", which covers all of ' . $covered
                    . '/: name the files or directories inside it that need the ignore.',
                ],
            ];
        }

        yield 'an ignore whose pattern starts at all of tests' => [
            ['ignoreFiles' => [['paths' => ['tests/*/D.php'], 'reason' => 'R.']]],
            [
                self::AT . '.ignoreFiles[0].paths holds "tests/*/D.php", whose pattern starts at all of tests/: start'
                . ' it inside a directory of tests/, such as tests/Legacy/*.',
            ],
        ];

        yield 'ignores outside the project and the analysed paths, missing, and matching the whole project' => [
            [
                'ignoreFiles' => [
                    ['paths' => ['/tmp/src', 'docs/example.php', 'tes', 'src/Missing', '*Test.php'], 'reason' => 'R.'],
                ],
            ],
            [
                self::AT . '.ignoreFiles[0].paths holds "/tmp/src' . self::OUTSIDE,
                self::AT . '.ignoreFiles[0].paths holds "docs/example.php", which lies in no path Psalm analyses'
                . ' (src, tests): name one inside them.',
                self::AT . '.ignoreFiles[0].paths holds "tes", which lies in no path Psalm analyses (src, tests):'
                . ' name one inside them.',
                self::AT . '.ignoreFiles[0].paths holds "src/Missing", which does not exist.',
                self::AT . '.ignoreFiles[0].paths holds "*Test.php", which matches the whole project: start the'
                . ' pattern inside a path Psalm analyses, such as tests/Fixture/*.',
            ],
        ];

        yield 'ignores naming the analysed paths the settings add' => [
            ['paths' => ['bin', 'srcs'], 'ignoreFiles' => [['paths' => ['docs/example.php'], 'reason' => 'R.']]],
            [
                self::AT . '.ignoreFiles[0].paths holds "docs/example.php", which lies in no path Psalm analyses'
                . ' (src, tests, bin, srcs): name one inside them.',
            ],
        ];

        yield 'suppress that is no list' => [
            ['suppress' => ['issue' => 'MixedAssignment', 'paths' => ['tests'], 'reason' => 'R.']],
            [self::AT . '.suppress must be a list.'],
        ];

        yield 'a suppression that is no object' => [
            ['suppress' => ['MixedAssignment', ['issue' => 'NoSuchIssue', 'paths' => ['tests'], 'reason' => 'R.']]],
            [
                self::AT . '.suppress[0] must be an object of issue, paths and reason.',
                self::AT . '.suppress[1].issue holds "NoSuchIssue", which is no Psalm issue type.',
            ],
        ];

        yield 'a suppression with an unknown field, no issue, no paths and no reason' => [
            ['suppress' => [['type' => 'MixedAssignment']]],
            [
                self::AT . '.suppress[0].type is no setting: an entry holds issue, paths and reason.',
                self::AT . '.suppress[0].issue must name a Psalm issue type, such as MixedAssignment.',
                self::AT . '.suppress[0].paths must list at least one path.',
                self::AT . '.suppress[0]' . self::SUPPRESS_REASON,
            ],
        ];

        yield 'suppressions of what is no Psalm issue type' => [
            [
                'suppress' => [
                    ['issue' => 'MixedAssignment', 'paths' => ['tests'], 'reason' => 'Loads the class first.'],
                    ['issue' => ' ', 'paths' => ['tests'], 'reason' => 'R.'],
                    ['issue' => 1, 'paths' => ['tests'], 'reason' => 'R.'],
                    ['issue' => 'NoSuchIssue', 'paths' => ['tests'], 'reason' => 'R.'],
                    ['issue' => 'CodeIssue', 'paths' => ['tests'], 'reason' => 'R.'],
                    ['issue' => 'ArgumentIssue', 'paths' => ['tests'], 'reason' => 'R.'],
                    ['issue' => 'mixedAssignment', 'paths' => ['tests'], 'reason' => 'R.'],
                    ['issue' => MixedAssignment::class, 'paths' => ['tests'], 'reason' => 'R.'],
                    ['issue' => "MixedAssignment\n", 'paths' => ['tests'], 'reason' => 'R.'],
                    ['issue' => 'Config', 'paths' => ['tests'], 'reason' => 'R.'],
                ],
            ],
            [
                self::AT . '.suppress[1].issue must name a Psalm issue type, such as MixedAssignment.',
                self::AT . '.suppress[2].issue must name a Psalm issue type, such as MixedAssignment.',
                self::AT . '.suppress[3].issue holds "NoSuchIssue", which is no Psalm issue type.',
                self::AT . '.suppress[4].issue holds "CodeIssue", which is no Psalm issue type.',
                self::AT . '.suppress[5].issue holds "ArgumentIssue", which is no Psalm issue type.',
                self::AT . '.suppress[6].issue holds "mixedAssignment", which is no Psalm issue type.',
                self::AT . '.suppress[7].issue holds "Psalm\\Issue\\MixedAssignment", which is no Psalm issue type.',
                self::AT . ".suppress[8].issue holds \"MixedAssignment\n\", which is no Psalm issue type.",
                self::AT . '.suppress[9].issue holds "Config", which is no Psalm issue type.',
            ],
        ];

        yield 'suppressions covering all of src or an added path, by path and by pattern' => [
            [
                'paths' => ['bin'],
                'suppress' => [
                    ['issue' => 'MixedAssignment', 'paths' => ['src', 'src/*', 'bin', 'tests'], 'reason' => 'R.'],
                    ['issue' => 'MixedAssignment', 'paths' => ['src/A.php'], 'reason' => ' '],
                ],
            ],
            [
                self::AT . '.suppress[0].paths holds "src", which covers all of src/: name the files or directories'
                . ' inside it that need the suppression.',
                self::AT . '.suppress[0].paths holds "src/*", whose pattern starts at all of src/: start it inside a'
                . ' directory of src/, such as src/Legacy/*.',
                self::AT . '.suppress[0].paths holds "bin", which covers all of bin/: name the files or directories'
                . ' inside it that need the suppression.',
                self::AT . '.suppress[1]' . self::SUPPRESS_REASON,
            ],
        ];

        yield 'an ignore and a suppression with a blank reason' => [
            [
                'ignoreFiles' => [['paths' => ['tests/Fixture'], 'reason' => "\n"]],
                'suppress' => [['issue' => 'MixedAssignment', 'paths' => ['tests'], 'reason' => 1]],
            ],
            [self::AT . '.ignoreFiles[0]' . self::IGNORE_REASON, self::AT . '.suppress[0]' . self::SUPPRESS_REASON],
        ];
    }

    /** @param list<string> $problems */
    #[DataProvider('provideRefusedExclusions')]
    #[TestDox('Exclusions that are malformed or cover too much are refused with every problem: $_dataName')]
    public function testRefusesExclusions(mixed $exclude, mixed $settings, array $problems): void
    {
        $directory = new TemporaryProject();

        $project = $this->project($directory, $settings, $exclude);

        try {
            Settings::of($project);

            Assert::fail('The exclusions were taken.');
        } catch (InvalidSettings $invalidSettings) {
            Assert::assertSame(
                $project->file() . " weakens the Psalm configuration:\n- " . implode("\n- ", $problems),
                $invalidSettings->getMessage(),
            );
        }
    }

    /** @param list<string> $problems */
    #[DataProvider('provideWeakenedSettings')]
    #[TestDox('Settings that weaken the configuration are refused with every problem: $_dataName')]
    public function testRefusesWeakenedSettings(mixed $settings, array $problems): void
    {
        $directory = new TemporaryProject();

        $project = $this->project($directory, $settings);

        try {
            Settings::of($project);

            Assert::fail('The settings were taken.');
        } catch (InvalidSettings $invalidSettings) {
            Assert::assertSame(
                $project->file() . " weakens the Psalm configuration:\n- " . implode("\n- ", $problems),
                $invalidSettings->getMessage(),
            );
        }
    }

    /** @param list<string> $ignoreFiles */
    #[DataProvider('provideExclusions')]
    #[TestDox('Exclusions join the ignored files, patterns expanded: $_dataName')]
    public function testTakesExclusions(mixed $exclude, mixed $settings, array $ignoreFiles): void
    {
        $directory = new TemporaryProject();

        Assert::assertSame($ignoreFiles, Settings::of($this->project($directory, $settings, $exclude))->ignoreFiles);
    }

    #[TestDox('An exclusion is expanded in a project whose root holds pattern characters')]
    public function testTakesExclusionsUnderARootWithPatternCharacters(): void
    {
        $directory = new TemporaryProject();

        $directory->write('a[1]*/composer.json', json_encode(
            ['extra' => ['bluenostrum' => ['exclude' => [['paths' => ['tests/Fixture/*'], 'reason' => 'R.']]]]],
            JSON_THROW_ON_ERROR,
        ));

        $directory->write('a[1]*/tests/Fixture/D.php');

        $directory->write('a1x/tests/Fixture/E.php');

        Assert::assertSame(
            ['tests/Fixture/D.php'],
            Settings::of(Project::at($directory->root . '/a[1]*'))->ignoreFiles,
        );
    }

    /** @param array<string, mixed> $expected */
    #[DataProvider('provideValidSettings')]
    #[TestDox('Scoped additions with a reason are taken: $_dataName')]
    public function testTakesScopedAdditions(mixed $settings, array $expected): void
    {
        $directory = new TemporaryProject();

        $parsed = Settings::of($this->project($directory, $settings));

        Assert::assertSame($expected, [
            'paths' => $parsed->paths,
            'ignoreFiles' => $parsed->ignoreFiles,
            'suppress' => $parsed->suppress,
            'stubs' => $parsed->stubs,
            'plugins' => $parsed->plugins,
        ]);
    }
}
