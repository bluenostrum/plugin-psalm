# bluenostrum/plugin-psalm

The `composer psalm` command: Psalm on a strict shared configuration,
with the additions a repository needs, scoped and justified, and nothing that weakens it.

## Before you adopt it

The package is published under the MIT licence. It is opinionated by design:

- It owns the whole configuration, error level 1 included. A project adds paths, stubs, plugins
  and scoped suppressions under `extra.bluenostrum.psalm` in `composer.json`, each suppression
  with its reason, but no setting lowers the level, adds a baseline or suppresses an issue
  everywhere. An existing codebase should expect a long first report.
- It owns the toolchain: Psalm 7 and its PHPUnit plugin come with it.
- It works on its own: require it and run `composer psalm`. With `bluenostrum/plugin-captainhook`,
  it also runs in the shared `composer verify` pipeline and git hooks.
- It needs PHP 8.6 and Composer 2.6 or later.

## Installation

```bash
composer require --dev bluenostrum/plugin-psalm
```

The package is a Composer plugin; allow it in `config.allow-plugins`, through the `bluenostrum/plugin-*` pattern that covers every bluenostrum plugin, and delete the repository's
`psalm.xml` and its `psalm` script, which the command replaces. Nothing else changes: the command
writes its file under `var/`, which the project keeps out of git.

The package owns the Psalm toolchain: it requires Psalm 7 (`vimeo/psalm` `^7.12.0`) and the PHPUnit
plugin (`psalm/plugin-phpunit` `^1.3.2`), so a repository requires neither itself and drops both
from its `require-dev`. A repository still on Psalm 6 cannot install it.

```json
"config": {
    "allow-plugins": {
        "bluenostrum/plugin-*": true
    }
}
```

## Usage

```bash
composer psalm
```

The command writes `var/psalm.xml` from the shared settings and the project's settings in
`composer.json`, then runs Psalm on it from the root with `XDEBUG_MODE=off`. Nothing on the
command line is the project's, so nothing narrows the run. The root holds no tool file: the
generated file lives under `var/` and is rewritten on every run, so do not edit it; point an
editor's Psalm integration at `var/psalm.xml`, after one run of the command.

The command takes an optional `ProcessExecutor`, which runs Psalm; without one, as Composer creates
it, Composer's own runs it on the terminal. A test runs the command in process with one that
captures Psalm's output, since coverage follows no child process.

The shared settings: `errorLevel="1"`, no baseline, `findUnusedCode` and `findUnusedBaselineRecord`
off, `loadLibraryPlugins` off, the cache in `var/psalm/`, `src/` and `tests/` analysed where they
exist, `vendor/` ignored, and the PHPUnit plugin loaded, since every repository with PHP code runs
PHPUnit. Psalm 7.11 would otherwise enable a bundled plugin for each library `composer.json`
requires, such as the Doctrine plugin for `doctrine/orm`, whose stubs predate DBAL 4; a project
that wants one lists it under `plugins`.
The file sets `resolveFromConfigFile="false"`, so Psalm resolves every path against the root it
runs from, and the paths read as the settings give them.

## Settings

What a project adds goes under `extra.bluenostrum.psalm` in `composer.json`:

```json
"extra": {
    "bluenostrum": {
        "psalm": {
            "paths": ["bin", "public", "resources/migrations"],
            "ignoreFiles": [
                {
                    "paths": ["src/Bridge/Doctrine/Domain/mapping"],
                    "reason": "The Doctrine mapping files are generated."
                }
            ],
            "suppress": [
                {
                    "issue": "ClassMustBeFinal",
                    "paths": ["src/Entity"],
                    "reason": "Doctrine proxies extend the entities."
                }
            ],
            "stubs": [
                "resources/stubs/symfony.php",
                {"path": "resources/stubs/php85.php", "preloadClasses": true}
            ],
            "plugins": ["Acme\\Psalm\\Plugin"]
        }
    }
}
```

| Setting | Holds |
|---|---|
| `paths` | Paths analysed besides `src` and `tests`, relative to the root; each must exist and lie outside the paths analysed already |
| `ignoreFiles` | Files Psalm leaves alone, each the `paths` and the `reason` it cannot analyse the code there; a path or pattern starts strictly inside an analysed path (`tests/Fixture`, not `tests` or `tests/*`) |
| `suppress` | Suppressions, each a Psalm `issue` type, the `paths` it is scoped to and the `reason` the issue cannot be fixed there; a path may cover all of `tests`, never all of `src` or of a path the settings add |
| `stubs` | Stub files, each a path or an object of the `path` and `preloadClasses`; each must exist |
| `plugins` | Psalm plugin classes the project adds to `<plugins>`, besides the PHPUnit plugin the shared configuration loads |

The command refuses, with every problem at once, settings that would weaken the shared
configuration, and writes nothing:

- An ignore or suppression without `reason` or `paths`; a suppression of anything but a concrete
  Psalm issue type, spelled as Psalm spells it.
- A path that is absolute, climbs out with `..`, does not exist, lies in no analysed path or
  covers one whole; a pattern that starts at all of one (`src/*`) or matches the whole project
  (`*.php`).
- A plugin that is no class name, or the PHPUnit plugin, which the shared configuration loads
  already; a stub that is no existing file, or one an installed package declares.
- A field or setting it does not know, so the error level, a baseline or a suppression everywhere
  cannot be set at all.

### Package stubs

A bluenostrum package ships Psalm stubs to the projects that install it by listing them under
`extra.psalm.stubs` in its own `composer.json`, each a file relative to the package:

```json
"extra": {
    "psalm": {
        "stubs": ["resources/stubs/doctrine-collections.php"]
    }
}
```

`composer psalm` loads the stubs of every installed `bluenostrum/*` package, in the order Composer
lists them and before the project's own `stubs`, so a project lists none of them. It refuses a stub
that is no file inside the package or is missing; reinstalling the package restores it. Packages
outside bluenostrum are left alone.

### Paths no tool checks

A path that holds no code to check, such as fixtures, generated files or a test project, goes
once under `extra.bluenostrum.exclude`, which every bluenostrum tool plugin reads, instead of once
per tool:

```json
"extra": {
    "bluenostrum": {
        "exclude": [
            {
                "paths": ["tests/Fixture", "resources/generated/*.php"],
                "reason": "Fixtures and generated code hold nothing to check."
            }
        ]
    }
}
```

Each exclusion holds `paths`, relative to the root, and the `reason` they hold no code to check.
Only `*` is a wildcard, matching any characters within one path segment, never across `/`; a `?`
or `[` stands for itself. A directory excludes what lies below it, never a sibling sharing its
name: `tests/Fixture` leaves `tests/FixtureTest.php` and `tests/Fixtures/` alone.

Every path or match Psalm analyses something of, inside an analysed path, one, or one around a path
`paths` adds (Psalm then analyses nothing there), joins `<ignoreFiles>`, a `<directory>` or a
`<file>` as it is on disk, exactly as an `ignoreFiles` path does. A match in no path Psalm analyses
is left out of `var/psalm.xml`, never refused, since another tool may check it. `ignoreFiles` keeps
working, with its own rules, for what Psalm alone leaves alone.

The command refuses, after the problems of the other settings:

- An `exclude` that is no list, an exclusion that is no object of `paths` and `reason`, one
  without either or with a field it does not know, and a path or reason that is blank.
- A path that is absolute or climbs out with `..`, is the whole project (`.`), or matches nothing.
- A path that covers a layout directory, `bin`, `public`, `src` or `tests`, one problem each:
  one that is the directory, or matches every file and directory directly inside it, dotfiles
  included (`src/*`, or `src/*.php` when `src` holds PHP files only).

## With plugin-captainhook

`extra.bluenostrum.plugin` in this package's `composer.json` declares the command and the
settings key to `bluenostrum/plugin-captainhook`, whose `verify` runs `composer psalm`.
