<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm;

use Bluenostrum\Composer\Project;
use Bluenostrum\Composer\Values;
use RuntimeException;

use function array_map;
use function is_file;
use function is_string;
use function json_encode;
use function sprintf;
use function str_starts_with;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/**
 * The Psalm stubs the installed bluenostrum packages declare under extra.psalm.stubs, each a file
 * inside the package, so a project analyses its code against what a package says of the libraries
 * it wraps without listing the stubs itself. Packages outside bluenostrum are left out.
 *
 * @internal Not part of the package's API; the psalm command is.
 */
final readonly class PackageStubs
{
    /** The vendor whose packages may declare stubs. */
    private const string VENDOR = 'bluenostrum/';

    private function __construct(
        private Project $project,
    ) {
    }

    /**
     * The stubs of the project's installed packages, as root-relative paths keyed to the package
     * declaring each, in the order Composer lists the packages; none before an install.
     *
     * @return array<string, string>
     *
     * @throws RuntimeException When installed.json is unreadable, or a declared stub is no file
     *                          inside the package or is missing.
     */
    public static function of(Project $project): array
    {
        return new self($project)->read();
    }

    /**
     * @return array<string, string>
     *
     * @throws RuntimeException
     */
    private function read(): array
    {
        $stubs = [];

        foreach ($this->project->installed() as $package) {
            $name = $package['name'] ?? null;

            if (! is_string($name) || ! str_starts_with($name, self::VENDOR)) {
                continue;
            }

            $psalm = Values::map(Values::map($package['extra'] ?? null)['psalm'] ?? null);

            $paths = array_map(
                fn (mixed $stub): string => $this->stub($name, $stub),
                Values::map($psalm['stubs'] ?? null),
            );

            foreach ($paths as $path) {
                $stubs[$path] = $name;
            }
        }

        return $stubs;
    }

    /**
     * One stub a package declares, as a path relative to the root.
     *
     * @throws RuntimeException When it is no file inside the package or is missing.
     */
    private function stub(string $name, mixed $stub): string
    {
        $relative = is_string($stub) ? Project::relative($stub) : null;

        if ($relative === null || $relative === '') {
            throw new RuntimeException(sprintf(
                '%s declares %s under extra.psalm.stubs, which is no file inside the package: update or reinstall it.',
                $name,
                json_encode($stub, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            ));
        }

        $path = sprintf('%s/%s/%s', $this->project->vendor(), $name, $relative);

        if (! is_file($this->project->root . '/' . $path)) {
            throw new RuntimeException(sprintf(
                '%s declares %s under extra.psalm.stubs, which does not exist: reinstall it.',
                $name,
                $path,
            ));
        }

        return $path;
    }
}
