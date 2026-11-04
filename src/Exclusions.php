<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm;

use function addcslashes;
use function array_all;
use function array_diff;
use function array_filter;
use function array_is_list;
use function array_keys;
use function array_map;
use function glob;
use function in_array;
use function is_array;
use function is_dir;
use function is_string;
use function scandir;
use function sprintf;
use function strlen;
use function substr;
use function trim;

/**
 * The paths every bluenostrum tool leaves alone, under extra.bluenostrum.exclude: entries of the
 * paths, a * matching within one segment, and the reason they hold no code to check. Each path is
 * expanded against the root and must match something inside the project, never the whole project
 * nor a whole directory of the shared layout. Where the matches lie for Psalm is no concern here:
 * the key is shared by every tool.
 *
 * @internal Not part of the package's API; the psalm command is.
 */
final class Exclusions
{
    /** The key, under extra.bluenostrum, of the paths every tool leaves alone. */
    public const string KEY = 'exclude';

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    private const array FIELDS = ['paths', 'reason'];

    /** The directories of the shared layout, which no exclusion covers whole, in their order. */
    private const array LAYOUT = ['bin', 'public', 'src', 'tests'];

    /** @var list<string> the matched paths, relative to the root */
    public private(set) array $paths = [];

    /** @var list<string> */
    public private(set) array $problems = [];

    private function __construct(
        private readonly string $root,
    ) {
    }

    /**
     * Whether $matches cover the layout $directory whole: it is one of them, or every entry
     * directly inside it, dotfiles included, is.
     *
     * @param list<string> $matches
     */
    private function covers(string $directory, array $matches): bool
    {
        if (in_array($directory, $matches, true)) {
            return true;
        }

        $path = $this->root . '/' . $directory;

        $entries = is_dir($path) ? scandir($path) : false;

        if ($entries === false) {
            return false;
        }

        $inside = array_diff($entries, ['.', '..']);

        return $inside !== [] && array_all(
            $inside,
            static fn (string $entry): bool => in_array($directory . '/' . $entry, $matches, true),
        );
    }

    /** One exclusion: an object of the paths and the reason. */
    private function entry(string $at, mixed $entry): void
    {
        if (! is_array($entry) || array_is_list($entry)) {
            $this->problems[] = sprintf('%s must be an object of paths and reason.', $at);

            return;
        }

        foreach (array_keys($entry) as $field) {
            if (in_array($field, self::FIELDS, true)) {
                continue;
            }

            $this->problems[] = sprintf(
                '%s.%s is no setting: an exclusion holds paths and reason.',
                $at,
                $field,
            );
        }

        foreach ($this->strings($at, $entry['paths'] ?? null) as $path) {
            $this->path($at, $path);
        }

        $this->reason($at, $entry['reason'] ?? null);
    }

    /**
     * What $relative matches, relative to the root, sorted; only * is a wildcard.
     *
     * @return list<string>
     */
    private function matches(string $relative): array
    {
        $found = glob(addcslashes($this->root, '*?[') . '/' . addcslashes($relative, '?['));

        return array_map(
            fn (string $match): string => substr($match, strlen($this->root) + 1),
            $found === false ? [] : $found,
        );
    }

    /** The exclusions of the project, with every problem they hold. */
    public static function of(Project $project): self
    {
        $exclusions = new self($project->root);

        $value = $project->exclude();

        if ($value === null) {
            return $exclusions;
        }

        if (! is_array($value) || ! array_is_list($value)) {
            $exclusions->problems[] = sprintf(
                '%s must be a list of exclusions, each an object of paths and reason.',
                self::AT,
            );

            return $exclusions;
        }

        foreach (array_keys($value) as $index) {
            $exclusions->entry(sprintf('%s[%d]', self::AT, $index), $value[$index]);
        }

        return $exclusions;
    }

    /** One path of an exclusion, its matches taken unless it is refused. */
    private function path(string $at, string $path): void
    {
        $relative = Project::relative($path);

        if ($relative === null) {
            $this->problems[] = sprintf(
                '%s.paths holds "%s", which is no path inside the project: name one relative to the root,'
                . ' without "..".',
                $at,
                $path,
            );

            return;
        }

        if ($relative === '') {
            $this->problems[] = sprintf(
                '%s.paths holds "%s", which is the whole project: name the files or directories in it that hold'
                . ' no code to check.',
                $at,
                $path,
            );

            return;
        }

        $matches = $this->matches($relative);

        if ($matches === []) {
            $this->problems[] = sprintf('%s.paths holds "%s", which matches nothing.', $at, $path);
        }

        $covered = array_filter(
            self::LAYOUT,
            fn (string $directory): bool => $this->covers($directory, $matches),
        );

        foreach ($covered as $directory) {
            $this->problems[] = sprintf(
                '%s.paths holds "%s", which covers all of %s/: name the files or directories inside it that hold'
                . ' no code to check.',
                $at,
                $path,
                $directory,
            );
        }

        if ($covered !== []) {
            return;
        }

        $this->paths = [...$this->paths, ...$matches];
    }

    private function reason(string $at, mixed $reason): void
    {
        if (is_string($reason) && trim($reason) !== '') {
            return;
        }

        $this->problems[] = sprintf(
            '%s.reason must say why the paths hold no code to check: no exclusion goes without one.',
            $at,
        );
    }

    /**
     * The paths an exclusion lists; none, with a problem, when it lists no path or anything else.
     *
     * @return list<string>
     */
    private function strings(string $at, mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            $this->problems[] = sprintf('%s.paths must list at least one path.', $at);

            return [];
        }

        $strings = [];

        foreach ($value as $path) {
            if (! is_string($path) || trim($path) === '') {
                $this->problems[] = sprintf('%s.paths must hold paths only.', $at);

                return [];
            }

            $strings[] = $path;
        }

        return $strings;
    }
}
