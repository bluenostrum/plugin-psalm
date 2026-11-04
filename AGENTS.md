# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared Psalm package (`bluenostrum/plugin-psalm`): a Composer plugin providing `composer psalm`, which writes a repository's `var/psalm.xml` from the shared settings and the repository's settings in `composer.json` and runs Psalm on it. It owns the Psalm toolchain, Psalm 7 (`vimeo/psalm` `^7.0`) and the PHPUnit plugin (`psalm/plugin-phpunit` `^0.21`), so its consumers, the bluenostrum plugin repositories, require neither; framework and the applications stay on Psalm 6 with their own `psalm.xml` and do not install it. It has no runtime dependency on any other bluenostrum package. `README.md` documents the consumer side and the settings.

## Commands

Every tool runs as a Composer command a sibling bluenostrum plugin provides, each owning its whole command line (no path or option narrows a run): `phpstan`, `phpunit`, `phpcs` (`--fix` runs phpcbf), `rector` (`--fix` rewrites), `fix` (rector then phpcs, both fixing), `lint`, `deps`, `coverage`, `infection` (whole tree, CI, 100% MSI; `--diff` the files changed against `origin/main`). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`. Composer never loads a root package as a plugin, so `psalm` here is this repository's own script, running the package's command on the repository itself through `tests/Composer/run.php` (Composer's application with the plugin's commands added): it writes `var/psalm.xml` as in a consumer. A scoped run by hand goes to the tool itself on the configuration the commands write under `var/`: `vendor/bin/psalm --config var/psalm.xml src/Settings.php`, `vendor/bin/phpstan analyse -c var/phpstan.neon src`, `vendor/bin/phpunit -c var/phpunit.xml tests/SettingsTest.php`, `vendor/bin/phpcbf --standard=var/phpcs.xml.dist src`.

The tools read this repository's additions from `extra.bluenostrum` in `composer.json` (`phpunit.ini`); the sibling plugins write their files under `var/` on every run, so the root holds no tool file. The pipelines and the git hooks come from `bluenostrum/plugin-captainhook`; `extra.bluenostrum.captainhook.verify` adds `composer psalm`, the own script, to `verify`.

Until the sibling plugins are tagged 2.0.0, `composer.json` cannot resolve them and the repository has no `composer.lock`: install and validate through a manifest under the ignored `var/dev/` (`COMPOSER=var/dev/composer.json composer update`, then every command with that variable set), which takes the siblings from exports of their branches.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `composer verify` | `doctor`, then every tool in parallel; prints only failed logs and a summary line (`VERIFY_VERBOSE=1` for all) | An answer without a stamp |
| `composer pre-commit` | `verify`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `composer pre-push` | `verify`, same stamp rule under its own stamp | Push hook |
| `composer ci` | Every tool serially, then full Infection | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

### Validation Loop

Iterate with scoped runs of the tools, then run `composer pre-commit` once. Every step passes with zero errors.

## Architecture

- `src/Composer/` — The Composer plugin (`Plugin`, `extra.class` in `composer.json`; the package's type is `composer-plugin`), its `Commands` capability and `PsalmCommand`: `composer psalm` writes `var/psalm.xml` through `Configuration` and runs `vendor/bin/psalm --config var/psalm.xml` with `XDEBUG_MODE=off`; no argument or option a project could narrow the run with. Refused settings exit with code 2 and the problems on stderr, a missing Psalm binary with 1. `Plugin` provides the command and nothing else. `extra.bluenostrum.plugin` in `composer.json` declares the command and the settings key to `bluenostrum/plugin-captainhook`, whose `verify` runs it. `composer/composer` is a dev requirement, for the analysis and the tests: Composer provides its own classes to a plugin at run time, along with `symfony/console`. `tests/Composer/PsalmCommandTest.php` lays a project out as a consumer installs the package and runs the command, and Psalm with it, through `tests/Composer/run.php`; `tests/Composer/PluginTest.php` covers the capability.
- `src/Configuration.php` — `Configuration::for()` is the XML of a project's `var/psalm.xml`, built with `DOMDocument`: a header comment saying it is generated, the shared attributes (`errorLevel="1"`, `resolveFromConfigFile="false"`, `findUnusedCode` and `findUnusedBaselineRecord` off, `cacheDirectory="var/psalm"`), `<projectFiles>` with `src` and `tests` where they exist and the settings' paths, `<ignoreFiles>` with `vendor` and the settings' files, `<plugins>` with the PHPUnit plugin (`Settings::PHPUNIT`) and the settings' plugins, then only the `<stubs>` and `<issueHandlers>` the settings add. A path is a `<file>` when it is one on disk, else a `<directory>`, wildcards included. Paths stay root-relative, since `resolveFromConfigFile="false"` resolves them against the root Psalm runs from. `write()` puts it under `var/`, creating the directory.
- `src/Settings.php`, `src/InvalidSettings.php` — `@internal`: validates `extra.bluenostrum.psalm` (`paths`, `ignoreFiles`, `suppress`, `stubs`, `plugins`) or throws `InvalidSettings` with every problem at once, one line each with its fix. The analysed paths are `src`, `tests` and the settings' `paths`, which must exist outside them. An ignore or suppression names a reason and paths; the non-wildcard prefix of each path must exist and lie strictly inside an analysed path, an ignore never covering one whole and a suppression never one but `tests`. A plugin must be a class name and not the PHPUnit plugin, which the shared configuration loads already. A suppression's issue must be a concrete `Psalm\Issue\` class spelled as Psalm spells it; `vimeo/psalm` is a runtime requirement for that check. The matches of `Exclusions` join `ignoreFiles` where they lie inside an analysed path, are one or lie around one (Psalm takes such an ignore and analyses nothing there); the others are left out, never refused, since the key is shared by every tool. Nothing a setting can say lowers the error level, adds a baseline or suppresses an issue everywhere. `tests/SettingsTest.php` asserts each refusal's whole message and what valid settings yield.
- `src/Exclusions.php` — `@internal`: validates `extra.bluenostrum.exclude`, the key every bluenostrum tool plugin shares with the same rules and messages: a list of objects of `paths` and a `reason`; each path normalised by `Project::relative()`, refused when outside the project or the whole project, expanded with `glob()` (only `*` a wildcard: `?` and `[` escaped in the path, `*`, `?` and `[` in the root; the output sorted), refused when it matches nothing or covers a layout directory (`bin`, `public`, `src`, `tests`), by matching it or every entry `scandir()` lists directly inside it, one problem per directory. Its problems follow those of `Settings`. `tests/ExclusionsTest.php` asserts each whole message and the matches.
- `src/Project.php` — `@internal`: the project's `composer.json` at a root, the settings under `extra.bluenostrum.psalm`, the exclusions under `extra.bluenostrum.exclude`, and `relative()`, which normalises a path or refuses one that is absolute or climbs with `..`. A missing, unreadable or invalid `composer.json` is refused with a `RuntimeException` naming the file. `tests/ProjectTest.php` covers it; `tests/TemporaryProject.php` lays a throwaway project out for the tests.

## Development Standards

- PHP 8.5, `declare(strict_types=1)` everywhere, final classes, Psalm level 1 and PHPStan level max with the shared bluenostrum rules, PHP_CodeSniffer on the Bluenostrum standard, 100% mutation score.
- A test asserts a refusal's whole message, not a fragment of it.
- Conventional Commits; no AI attribution lines.
