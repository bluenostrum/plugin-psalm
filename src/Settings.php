<?php

declare(strict_types=1);

namespace Bluenostrum\Psalm;

use Psalm\Issue\CodeIssue;
use Psalm\PhpUnitPlugin\Plugin as PhpUnitPlugin;
use ReflectionClass;

use function addcslashes;
use function array_any;
use function array_is_list;
use function array_keys;
use function array_pop;
use function explode;
use function file_exists;
use function glob;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_file;
use function is_string;
use function is_subclass_of;
use function ltrim;
use function preg_match;
use function sprintf;
use function str_starts_with;
use function strcasecmp;
use function strlen;
use function strpbrk;
use function substr;
use function trim;

/**
 * The project's settings under extra.bluenostrum.psalm, refused with every problem at once when one
 * would weaken the shared configuration: paths to analyse besides src/ and tests/, ignored files
 * and suppressed issues scoped to paths inside the analysed ones with a reason, stub files, and
 * Psalm plugins. The paths extra.bluenostrum.exclude lists, which every tool leaves alone, join the
 * ignored files, refused as an ignore is. Nothing a setting can say lowers the error level, adds a
 * baseline or suppresses an issue everywhere.
 *
 * @internal Not part of the package's API; the psalm command is.
 */
final class Settings
{
    public const string KEY = 'psalm';

    /** The Psalm plugin the shared configuration loads in every project, which requires PHPUnit. */
    public const string PHPUNIT = PhpUnitPlugin::class;

    /** The key, under extra.bluenostrum, of the paths every tool leaves alone. */
    public const string EXCLUDE = 'exclude';

    private const string EXCLUDE_AT = 'extra.bluenostrum.' . self::EXCLUDE;

    private const string IGNORE_AT = self::AT . '.ignoreFiles';

    private const string COVERS = '%s.paths holds "%s", which covers all of %s/: '
        . 'name the files or directories inside it that need the %s.';

    /** Why the paths of an ignore are ignored. */
    private const string IGNORE = 'Psalm cannot analyse the code there';

    /** The directories of the shared layout, which no exclusion covers whole. */
    private const array LAYOUT = ['bin', 'public', 'src', 'tests'];

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    private const array KEYS = ['paths', 'ignoreFiles', 'suppress', 'stubs', 'plugins'];

    private const string KEY_LIST = 'paths, ignoreFiles, suppress, stubs and plugins';

    /** What the shared configuration analyses in every project. */
    private const array ANALYSED = ['src', 'tests'];

    /** The analysed path a suppression may cover whole. */
    private const array SUPPRESSIBLE = ['tests'];

    /** The namespace of Psalm's issue types. */
    private const string ISSUE = 'Psalm\\Issue\\';

    private const string CLASS_NAME = '/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D';

    /** @var list<string> */
    private array $problems = [];

    /** @var list<string> the analysed paths, relative to the root */
    private array $analysed = self::ANALYSED;

    /**
     * @param list<string>                                    $paths
     * @param list<string>                                    $ignoreFiles the ignored and the excluded paths
     * @param array<string, list<string>>                     $suppress    the paths of each issue type
     * @param list<array{path: string, preloadClasses: bool}> $stubs
     * @param list<string>                                    $plugins
     */
    public function __construct(
        public readonly array $paths,
        public readonly array $ignoreFiles,
        public readonly array $suppress,
        public readonly array $stubs,
        public readonly array $plugins,
        private readonly Project $project,
    ) {
    }

    /**
     * The analysed path $relative covers whole, itself or one below it, relative to the root; null
     * when it covers none.
     */
    private function covered(string $relative): string|null
    {
        foreach ($this->analysed as $analysed) {
            if (str_starts_with($analysed . '/', $relative . '/')) {
                return $analysed;
            }
        }

        return null;
    }

    /** The problem of $path covering all of $covered, which no $what may. */
    private function covers(string $at, string $path, string $covered, string $what): string
    {
        return sprintf(self::COVERS, $at, $path, $covered, $what);
    }

    /**
     * One entry of a list of objects, with its allowed fields checked; null when it is no object.
     *
     * @param list<string> $fields
     *
     * @return array<mixed>|null
     */
    private function entry(string $at, mixed $entry, array $fields): array|null
    {
        if (! is_array($entry) || array_is_list($entry)) {
            $this->problems[] = sprintf('%s must be an object of %s.', $at, $this->named($fields));

            return null;
        }

        foreach (array_keys($entry) as $field) {
            if (in_array($field, $fields, true)) {
                continue;
            }

            $this->problems[] = sprintf('%s.%s is no setting: an entry holds %s.', $at, $field, $this->named($fields));
        }

        return $entry;
    }

    /**
     * The paths an excluded $path, $relative to the root, matches, each strictly inside an analysed
     * path and never covering one or a directory of the shared layout whole; none, with a problem,
     * when it matches nothing or one match is refused.
     *
     * @return list<string>
     */
    private function expanded(string $at, string $path, string $relative): array
    {
        $matches = glob(addcslashes($this->project->root, '*?[') . '/' . addcslashes($relative, '?['));

        $expanded = [];

        foreach ($matches === false ? [] : $matches as $match) {
            $match = substr($match, strlen($this->project->root) + 1);

            $problem = in_array($match, self::LAYOUT, true)
                ? $this->covers($at, $path, $match, 'exclusion')
                : $this->scopeProblem($at, $path, $match, 'exclusion', []);

            if ($problem !== null) {
                $this->problems[] = $problem;

                return [];
            }

            $expanded[] = $match;
        }

        if ($expanded === []) {
            $this->problems[] = sprintf('%s.paths holds "%s", which matches no file or directory.', $at, $path);
        }

        return $expanded;
    }

    /** The value when it is a boolean, else null. */
    private function flag(mixed $value): bool|null
    {
        return is_bool($value) ? $value : null;
    }

    /**
     * The ignored files at $at, each a reason and the paths it covers: the paths of an ignore as
     * they are, those of an exclusion expanded.
     *
     * @return list<string>
     */
    private function ignores(string $at, mixed $value, string $why, string $what, bool $expand): array
    {
        $paths = [];

        $entries = $this->list($at, $value);

        foreach (array_keys($entries) as $index) {
            $entryAt = sprintf('%s[%d]', $at, $index);

            $entry = $this->entry($entryAt, $entries[$index], ['paths', 'reason']);

            if ($entry === null) {
                continue;
            }

            $paths = [...$paths, ...$this->scoped($entryAt, $entry['paths'] ?? null, $what, [], $expand)];

            $this->reason($entryAt, $entry['reason'] ?? null, $why, $what);
        }

        return $paths;
    }

    /** Whether $relative lies strictly inside an analysed path. */
    private function inside(string $relative): bool
    {
        return array_any(
            $this->analysed,
            static fn (string $analysed): bool => str_starts_with($relative . '/', $analysed . '/'),
        );
    }

    /** Whether $name is a concrete Psalm issue type, the class Psalm\Issue\<name>. */
    private function isIssue(string $name): bool
    {
        $class = self::ISSUE . $name;

        if (! is_subclass_of($class, CodeIssue::class)) {
            return false;
        }

        $reflection = new ReflectionClass($class);

        return ! $reflection->isAbstract() && $reflection->getShortName() === $name;
    }

    /**
     * The issue type an entry suppresses; null, with a problem, when it names none.
     *
     * @param array<mixed> $entry
     */
    private function issue(string $at, array $entry): string|null
    {
        $issue = $this->text($entry['issue'] ?? null);

        if ($issue === null) {
            $this->problems[] = sprintf('%s.issue must name a Psalm issue type, such as MixedAssignment.', $at);

            return null;
        }

        if ($this->isIssue($issue)) {
            return $issue;
        }

        $this->problems[] = sprintf('%s.issue holds "%s", which is no Psalm issue type.', $at, $issue);

        return null;
    }

    /**
     * The entries of a list setting; none, with a problem, when the setting is no list.
     *
     * @return array<int, mixed>
     */
    private function list(string $at, mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (is_array($value) && array_is_list($value)) {
            return $value;
        }

        $this->problems[] = sprintf('%s must be a list.', $at);

        return [];
    }

    /** @param list<string> $fields */
    private function named(array $fields): string
    {
        $last = array_pop($fields);

        if ($last === null) {
            return '';
        }

        return $fields === [] ? $last : implode(', ', $fields) . ' and ' . $last;
    }

    /** @throws InvalidSettings */
    public static function of(Project $project): self
    {
        $settings = new self([], [], [], [], [], $project);

        $parsed = $settings->parse($project->settings(), $project->exclude());

        if ($settings->problems !== []) {
            throw InvalidSettings::of($project->file(), $settings->problems);
        }

        return $parsed;
    }

    private function outside(string $at, string $path): string
    {
        return sprintf(
            '%s holds "%s", which is no path inside the project: name one relative to the root, without "..".',
            $at,
            $path,
        );
    }

    private function parse(mixed $settings, mixed $exclude): self
    {
        if ($settings !== null && (! is_array($settings) || ($settings !== [] && array_is_list($settings)))) {
            $this->problems[] = sprintf('%s must be an object of %s.', self::AT, self::KEY_LIST);

            $settings = [];
        }

        $settings = is_array($settings) ? $settings : [];

        foreach (array_keys($settings) as $key) {
            if (in_array($key, self::KEYS, true)) {
                continue;
            }

            $this->problems[] = sprintf('%s.%s is no setting: the settings are %s.', self::AT, $key, self::KEY_LIST);
        }

        $paths = $this->paths($settings['paths'] ?? null);

        $this->analysed = [...self::ANALYSED, ...$paths];

        return new self(
            $paths,
            [
                ...$this->ignores(self::IGNORE_AT, $settings['ignoreFiles'] ?? null, self::IGNORE, 'ignore', false),
                ...$this->ignores(self::EXCLUDE_AT, $exclude, 'the paths are no code to check', 'exclusion', true),
            ],
            $this->suppressions($settings['suppress'] ?? null),
            $this->stubs($settings['stubs'] ?? null),
            $this->plugins($settings['plugins'] ?? null),
            $this->project,
        );
    }

    /**
     * The paths analysed besides src/ and tests/: relative, existing, and not analysed already.
     *
     * @return list<string>
     */
    private function paths(mixed $value): array
    {
        $paths = [];

        foreach ($this->strings(self::AT, 'paths', $value, 'path') as $path) {
            $relative = Project::relative($path);

            if ($relative === null || $relative === '') {
                $this->problems[] = $this->outside(self::AT . '.paths', $path);

                continue;
            }

            if (! file_exists($this->project->root . '/' . $relative)) {
                $this->problems[] = sprintf('%s.paths holds "%s", which does not exist.', self::AT, $path);

                continue;
            }

            if ($this->inside($relative) || in_array($relative, $paths, true)) {
                $this->problems[] = sprintf(
                    '%s.paths holds "%s", which Psalm analyses already: remove it.',
                    self::AT,
                    $path,
                );

                continue;
            }

            $paths[] = $relative;
        }

        return $paths;
    }

    /**
     * The Psalm plugins to load, each a class name.
     *
     * @return list<string>
     */
    private function plugins(mixed $value): array
    {
        $plugins = [];

        foreach ($this->strings(self::AT, 'plugins', $value, 'plugin', 'class names') as $plugin) {
            if (preg_match(self::CLASS_NAME, $plugin) !== 1) {
                $this->problems[] = sprintf('%s.plugins holds "%s", which is no class name.', self::AT, $plugin);

                continue;
            }

            if (strcasecmp(ltrim($plugin, '\\'), self::PHPUNIT) === 0) {
                $this->problems[] = sprintf(
                    '%s.plugins holds "%s", which the shared configuration loads already: remove it.',
                    self::AT,
                    $plugin,
                );

                continue;
            }

            $plugins[] = $plugin;
        }

        return $plugins;
    }

    /** The segments of $relative before the first one holding a wildcard; "" when the first does. */
    private function prefix(string $relative): string
    {
        $segments = [];

        foreach (explode('/', $relative) as $segment) {
            if (strpbrk($segment, '*?[') !== false) {
                break;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    private function reason(string $at, mixed $reason, string $why, string $what): void
    {
        if (is_string($reason) && trim($reason) !== '') {
            return;
        }

        $this->problems[] = sprintf('%s.reason must say why %s: no %s goes without one.', $at, $why, $what);
    }

    /**
     * The paths $what is scoped to, relative to the root: each strictly inside an analysed path
     * that exists, never covering one whole, but for the $wholes it may.
     *
     * @param list<string> $wholes
     *
     * @return list<string>
     */
    private function scoped(string $at, mixed $value, string $what, array $wholes, bool $expand = false): array
    {
        $paths = [];

        foreach ($this->strings($at, 'paths', $value, 'path', required: true) as $path) {
            $relative = Project::relative($path);

            if ($relative === null || $relative === '') {
                $this->problems[] = $this->outside($at . '.paths', $path);

                continue;
            }

            if ($expand) {
                $paths = [...$paths, ...$this->expanded($at, $path, $relative)];

                continue;
            }

            $problem = $this->scopeProblem($at, $path, $relative, $what, $wholes);

            if ($problem !== null) {
                $this->problems[] = $problem;

                continue;
            }

            $paths[] = $relative;
        }

        return $paths;
    }

    /**
     * Why $path, $relative to the root, is no path to scope $what to: matching the whole project,
     * missing, covering an analysed path whole (but for the $wholes), or inside none; null when it
     * is one.
     *
     * @param list<string> $wholes
     */
    private function scopeProblem(string $at, string $path, string $relative, string $what, array $wholes): string|null
    {
        $prefix = $this->prefix($relative);

        if ($prefix === '') {
            return sprintf(
                '%s.paths holds "%s", which matches the whole project: '
                . 'start the pattern inside a path Psalm analyses, such as tests/Fixture/*.',
                $at,
                $path,
            );
        }

        if (! file_exists($this->project->root . '/' . $prefix)) {
            return sprintf('%s.paths holds "%s", which does not exist.', $at, $path);
        }

        $covered = $this->covered($prefix);

        if ($covered !== null && ! in_array($covered, $wholes, true)) {
            return $prefix === $relative
                ? $this->covers($at, $path, $covered, $what)
                : sprintf(
                    '%s.paths holds "%s", whose pattern starts at all of %s/: '
                    . 'start it inside a directory of %s/, such as %s/Legacy/*.',
                    $at,
                    $path,
                    $covered,
                    $covered,
                    $covered,
                );
        }

        if ($covered === null && ! $this->inside($prefix)) {
            return sprintf(
                '%s.paths holds "%s", which lies in no path Psalm analyses (%s): name one inside them.',
                $at,
                $path,
                implode(', ', $this->analysed),
            );
        }

        return null;
    }

    /**
     * The non-empty strings a field lists; none when the field is left out and not required, or
     * with a problem when it holds anything else.
     *
     * @return list<string>
     */
    private function strings(
        string $at,
        string $field,
        mixed $value,
        string $item,
        string $items = '',
        bool $required = false,
    ): array {
        if ($value === null && ! $required) {
            return [];
        }

        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            $this->problems[] = sprintf('%s.%s must list at least one %s.', $at, $field, $item);

            return [];
        }

        $strings = [];

        foreach ($value as $entry) {
            if (! is_string($entry) || trim($entry) === '') {
                $plural = $items === '' ? $item . 's' : $items;

                $this->problems[] = sprintf('%s.%s must hold %s only.', $at, $field, $plural);

                return [];
            }

            $strings[] = $entry;
        }

        return $strings;
    }

    /**
     * One stub file, relative to the root; null, with a problem, when it is outside the project or
     * missing.
     */
    private function stub(string $at, string $path): string|null
    {
        $relative = Project::relative($path);

        if ($relative === null || $relative === '') {
            $this->problems[] = $this->outside($at, $path);

            return null;
        }

        if (is_file($this->project->root . '/' . $relative)) {
            return $relative;
        }

        $this->problems[] = sprintf('%s holds "%s", which does not exist.', $at, $path);

        return null;
    }

    /**
     * One entry of the stubs list: a path, or an object of the path and preloadClasses.
     *
     * @return array{path: string, preloadClasses: bool}|null
     */
    private function stubEntry(string $at, mixed $value): array|null
    {
        if (is_string($value)) {
            $path = $this->stub($at, $value);

            return $path === null ? null : ['path' => $path, 'preloadClasses' => false];
        }

        $entry = is_array($value) && ! array_is_list($value)
            ? $this->entry($at, $value, ['path', 'preloadClasses'])
            : null;

        if ($entry === null) {
            $this->problems[] = sprintf('%s must be a path, or an object of path and preloadClasses.', $at);

            return null;
        }

        $preload = $this->flag($entry['preloadClasses'] ?? false);

        if ($preload === null) {
            $this->problems[] = sprintf('%s.preloadClasses must be true or false.', $at);
        }

        $text = $this->text($entry['path'] ?? null);

        if ($text === null) {
            $this->problems[] = sprintf('%s.path must name the stub file.', $at);
        }

        $path = $text === null ? null : $this->stub($at . '.path', $text);

        return $path === null ? null : ['path' => $path, 'preloadClasses' => $preload === true];
    }

    /**
     * The stub files, each a path, or an object of the path and whether Psalm preloads its classes.
     *
     * @return list<array{path: string, preloadClasses: bool}>
     */
    private function stubs(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            $this->problems[] = sprintf('%s.stubs must list at least one stub.', self::AT);

            return [];
        }

        $stubs = [];

        foreach (array_keys($value) as $index) {
            $stub = $this->stubEntry(sprintf('%s.stubs[%d]', self::AT, $index), $value[$index]);

            if ($stub === null) {
                continue;
            }

            $stubs[] = $stub;
        }

        return $stubs;
    }

    /**
     * The suppressed issues, each an issue type scoped to paths with a reason, as the paths of each
     * issue type.
     *
     * @return array<string, list<string>>
     */
    private function suppressions(mixed $value): array
    {
        $suppress = [];

        $entries = $this->list(self::AT . '.suppress', $value);

        foreach (array_keys($entries) as $index) {
            $at = sprintf('%s.suppress[%d]', self::AT, $index);

            $entry = $this->entry($at, $entries[$index], ['issue', 'paths', 'reason']);

            if ($entry === null) {
                continue;
            }

            $issue = $this->issue($at, $entry);

            $paths = $this->scoped($at, $entry['paths'] ?? null, 'suppression', self::SUPPRESSIBLE);

            $this->reason($at, $entry['reason'] ?? null, 'the issue cannot be fixed there', 'suppression');

            if ($issue === null || $paths === []) {
                continue;
            }

            $suppress[$issue] = [...$suppress[$issue] ?? [], ...$paths];
        }

        return $suppress;
    }

    /** The value when it is a non-blank string, else null. */
    private function text(mixed $value): string|null
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
