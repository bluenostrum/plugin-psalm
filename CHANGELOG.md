# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- The repository develops against the other bluenostrum plugins' latest releases.

## [2.2.0] - 2026-12-31

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.1`, and the repository develops against the other bluenostrum plugins' latest releases.
- Requires Psalm 7.60 (`vimeo/psalm` `^7.60.0`), up from `^7.55.0`, and the PHPUnit plugin 1.7.1 (`psalm/plugin-phpunit` `^1.7.1`), up from `^1.3.2`. Psalm may report new issues there.

## [2.1.0] - 2026-12-27

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.0`, and the repository develops against the other bluenostrum plugins' public releases.
- Requires Psalm 7.55 (`vimeo/psalm` `^7.55.0`), up from `^7.12.0`. A project on an older Psalm 7 moves to it, and Psalm may report new issues there.

### Security

- Requires PHP 8.6.1 (`^8.6.1`), up from `^8.6`, so the package no longer installs on PHP 8.6.0, whose security vulnerabilities 8.6.1 fixes.

## [2.0.0] - 2026-12-17

### Added

- The package metadata names its homepage, issue tracker, source and security policy, and keywords for Packagist search.

### Changed

- Released publicly on Packagist under the MIT licence; it was proprietary.
- Every dependency installs from Packagist: the bluenostrum.com Composer repository is gone, and CI needs no private access token.
- Requires `bluenostrum/plugin-composer` `^1.2.1 || ^2.0`: 2.0.0 is the same code as 1.2.1, released under the MIT licence.

### Removed

- The Psalm stubs installed `bluenostrum/*` packages declare under `extra.psalm.stubs` are no longer loaded on their own, and a stub a package declares is no longer refused in `extra.bluenostrum.psalm.stubs`. A project lists the stubs it wants there by their path under `vendor/`, such as `vendor/bluenostrum/framework/resources/stubs/doctrine.php`.

## [1.3.1] - 2026-12-11

### Changed

- Requires `bluenostrum/plugin-composer` `^1.2.0`, up from `^1.1.0`.
- The development requirements move to the bluenostrum plugins' PHP 8.6 releases (`bluenostrum/plugin-captainhook` `^2.4.0`, `bluenostrum/plugin-dependency-analyser` `^2.3.0`, `bluenostrum/plugin-infection` `^2.1.0`, `bluenostrum/plugin-phpcs` `^2.2.0`, `bluenostrum/plugin-phpstan` `^2.6.0`, `bluenostrum/plugin-phpunit` `^1.3.0`, `bluenostrum/plugin-rector` `^2.3.1`) and `symfony/console` `^8.2.1`.
- The lock resolves `vimeo/psalm` 7.36.0 and `psalm/plugin-phpunit` 1.3.9 within the unchanged constraints. Psalm 7.36 prints `0 issues` in place of `No errors found!` when it detects an AI agent environment; the command test accepts either.
- CI uses `actions/checkout` v7 and `actions/cache` v6.

### Security

- Requires `composer/composer` `^2.11.4`, a development requirement, for GHSA-9hpw-685q-356f and GHSA-374h-4mh9-7rpm.

## [1.3.0] - 2026-11-20

### Changed

- Requires PHP 8.6 (`^8.6`), up from 8.5.12; CI runs on 8.6.
- Requires Psalm 7.12 (`vimeo/psalm` `^7.12.0`), the first release that runs on PHP 8.6: 7.11 reads `SORT_LOCALE_STRING`, deprecated since 8.6, and its error handler turns the deprecation into a crash. It moves the PHPUnit plugin to `psalm/plugin-phpunit` `^1.3.2`, the first line that accepts the plugin API Psalm 7.12 requires.

## [1.2.1] - 2026-11-19

### Fixed

- `var/psalm.xml` sets `loadLibraryPlugins="false"`, so Psalm 7.11 no longer enables a bundled plugin of its own for each library `composer.json` requires: the Doctrine plugin, enabled for `doctrine/orm` or `doctrine/dbal`, reads DBAL 4 and ORM 3 calls against older stubs and reports errors in correct code. A project that wants a bundled plugin lists it under `plugins`.

## [1.2.0] - 2026-11-19

### Added

- Package stubs: `composer psalm` loads the Psalm stubs every installed `bluenostrum/*` package lists under `extra.psalm.stubs` in its `composer.json`, each a file relative to the package, before the project's own `stubs`, so a project need not register a package's stubs itself. It refuses a declared stub that is no file inside the package or is missing, and a project `stubs` entry naming a stub a package declares already.

### Changed

- The package requires `vimeo/psalm` at `^7.11.0`.

- `composer psalm` takes an optional `ProcessExecutor`, so a test runs it in process and reads Psalm's output; Composer's own runs Psalm otherwise. The package's command tests run in process, since coverage follows no child process, and the package itself is covered to the line under `bluenostrum/plugin-phpunit` 1.2's `composer coverage`, which `composer ci` runs.
- `var/psalm.xml` is built with PHP's `Dom\XMLDocument` in place of `DOMDocument`; the written file does not change.

## [1.1.2] - 2026-11-05

### Changed

- The package requires `bluenostrum/plugin-composer` and reads the project through it: `composer.json`, the settings problems and `extra.bluenostrum.exclude` come from the one copy every tool plugin shares, in place of this package's own `Project`, `InvalidSettings` and `Exclusions`. Every message stays as it was.

## [1.1.0] - 2026-11-04

### Added

- `extra.bluenostrum.exclude`, the paths every bluenostrum tool plugin leaves alone, listed once: each entry the `paths` and the `reason` they hold no code to check, only `*` a wildcard, matching within one path segment and expanded against the root. Every path or match Psalm analyses something of joins `<ignoreFiles>` in `var/psalm.xml` as an `ignoreFiles` path does; one in no analysed path is left out, never refused. The command refuses, after the problems of `extra.bluenostrum.psalm` and with every problem at once, exclusions that are no list, an entry that is no object of `paths` and `reason`, misses either or holds another field, and a path that is absolute, climbs out with `..`, is the whole project, matches nothing, or covers all of `bin`, `public`, `src` or `tests`, by naming it or matching everything directly inside it.

## [1.0.0] - 2026-11-04

### Added

- `composer psalm`, from a Composer plugin: it writes the repository's `var/psalm.xml` from the shared settings (`errorLevel="1"`, no baseline, no unused-code report, the cache in `var/psalm/`, `src/` and `tests/` analysed, `vendor/` ignored) and the settings under `extra.bluenostrum.psalm` in `composer.json`, and runs Psalm on it with `XDEBUG_MODE=off`. The command line is the package's, so nothing narrows the run; the root holds no tool file, and `.gitignore` needs no entry, since `var/` is ignored already. A repository deletes its `psalm.xml` and allows the plugin in `config.allow-plugins`.
- The settings: `paths` to analyse besides `src` and `tests`, `ignoreFiles` and `suppress` each scoped to paths with a reason, `stubs` with optional class preloading, and Psalm `plugins`. The command refuses, with every problem at once, settings that would weaken the shared configuration, and writes nothing: an ignore or suppression without a reason or paths, a suppression of anything but a concrete Psalm issue type, a path outside the project, missing, in no analysed path or covering one whole (a suppression may cover all of `tests`), a pattern starting at all of one or matching the whole project, a plugin that is no class name, a stub that is no existing file, and a field or setting it does not know.
- The package owns the Psalm toolchain: it requires `vimeo/psalm` at `^7.0` and `psalm/plugin-phpunit` at `^0.21`, the release line for Psalm 7, so a repository requires neither itself. Repositories still on Psalm 6 do not use it.
- The shared configuration loads the PHPUnit plugin in every project, since every repository with PHP code runs PHPUnit; `plugins` takes the project's other plugins and refuses the PHPUnit one.
- `extra.bluenostrum.plugin` declares the command and the settings key to `bluenostrum/plugin-captainhook`, whose `verify` runs `composer psalm`.

[Unreleased]: https://github.com/bluenostrum/plugin-psalm/compare/2.2.0...HEAD
[2.2.0]: https://github.com/bluenostrum/plugin-psalm/compare/2.1.0...2.2.0
[2.1.0]: https://github.com/bluenostrum/plugin-psalm/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/bluenostrum/plugin-psalm/compare/1.3.1...2.0.0
[1.3.1]: https://github.com/bluenostrum/plugin-psalm/compare/1.3.0...1.3.1
[1.3.0]: https://github.com/bluenostrum/plugin-psalm/compare/1.2.1...1.3.0
[1.2.1]: https://github.com/bluenostrum/plugin-psalm/compare/1.2.0...1.2.1
[1.2.0]: https://github.com/bluenostrum/plugin-psalm/compare/1.1.2...1.2.0
[1.1.2]: https://github.com/bluenostrum/plugin-psalm/compare/1.1.1...1.1.2
[1.1.0]: https://github.com/bluenostrum/plugin-psalm/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/bluenostrum/plugin-psalm/releases/tag/1.0.0
