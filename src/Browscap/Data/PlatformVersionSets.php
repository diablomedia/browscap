<?php

declare(strict_types=1);

namespace Browscap\Data;

use JsonException;
use LogicException;

use function array_reverse;
use function count;
use function explode;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function preg_match;
use function range;
use function usort;
use function version_compare;

use const JSON_THROW_ON_ERROR;

/** Shared platform-version allowlists for compact parsing rules and source divisions. */
final class PlatformVersionSets
{
    /** @var array<string, list<array{int, int}>> */
    private array $sets = [];

    /** @var array<string, list<string>> */
    private array $listedVersions = [];

    /** @throws LogicException */
    public function __construct(string $filename)
    {
        if (! is_file($filename)) {
            return;
        }

        try {
            $decoded = json_decode((string) file_get_contents($filename), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new LogicException('Invalid platform version sets in ' . $filename, previous: $exception);
        }

        if (! is_array($decoded)) {
            throw new LogicException('Invalid platform version sets in ' . $filename);
        }

        $derivedSets = [];
        foreach ($decoded as $name => $definition) {
            if (! is_array($definition)) {
                throw new LogicException('Invalid platform version set ' . $name . ' in ' . $filename);
            }

            if (isset($definition['majorSet'])) {
                $derivedSets[$name] = $definition;
                continue;
            }

            if (isset($definition['versions'])) {
                if (isset($definition['ranges']) || ! is_array($definition['versions']) || $definition['versions'] === []) {
                    throw new LogicException('Invalid platform version set ' . $name . ' in ' . $filename);
                }

                $versions = [];
                $previous = null;
                foreach ($definition['versions'] as $version) {
                    if (! is_string($version) || ! preg_match('/^[0-9]+\.[0-9]+$/', $version) || ($previous !== null && version_compare($version, $previous) <= 0)) {
                        throw new LogicException('Invalid version in platform version set ' . $name . ' in ' . $filename);
                    }

                    $versions[] = $version;
                    $previous   = $version;
                }

                $this->listedVersions[$name] = $versions;
                continue;
            }

            if (! isset($definition['ranges']) || ! is_array($definition['ranges']) || $definition['ranges'] === []) {
                throw new LogicException('Invalid platform version set ' . $name . ' in ' . $filename);
            }

            $ranges      = [];
            $lastMaximum = -1;
            foreach ($definition['ranges'] as $range) {
                if (! is_array($range) || ! isset($range[0], $range[1]) || ! is_int($range[0]) || ! is_int($range[1]) || $range[0] < 0 || $range[0] > $range[1] || $range[0] <= $lastMaximum) {
                    throw new LogicException('Invalid range in platform version set ' . $name . ' in ' . $filename);
                }

                $ranges[]    = [$range[0], $range[1]];
                $lastMaximum = $range[1];
            }

            $this->sets[$name] = $ranges;
        }

        foreach ($derivedSets as $name => $definition) {
            $majorSet   = $definition['majorSet'];
            $additional = $definition['additionalVersions'] ?? [];
            if (! is_string($majorSet) || ! isset($this->sets[$majorSet]) || ! is_array($additional) || isset($definition['ranges']) || isset($definition['versions'])) {
                throw new LogicException('Invalid derived platform version set ' . $name . ' in ' . $filename);
            }

            $versions = [];
            foreach ($this->sets[$majorSet] as [$first, $last]) {
                foreach (range($first, $last) as $major) {
                    $versions[] = $major . '.0';
                }
            }

            foreach ($additional as $version) {
                if (
                    ! is_string($version)
                    || ! preg_match('/^[0-9]+\.[0-9]+$/', $version)
                    || ! in_array(explode('.', $version, 2)[0] . '.0', $versions, true)
                    || in_array($version, $versions, true)
                ) {
                    throw new LogicException('Invalid extra version in platform version set ' . $name . ' in ' . $filename);
                }

                $versions[] = $version;
            }

            usort($versions, static fn (string $left, string $right): int => version_compare($left, $right));
            $this->listedVersions[$name] = $versions;
        }
    }

    /**
     * @return list<array{int, int}>
     *
     * @throws LogicException
     */
    public function getRanges(string $name): array
    {
        return $this->sets[$name] ?? throw new LogicException('Unknown platform version set ' . $name);
    }

    public function hasListedVersions(string $name): bool
    {
        return isset($this->listedVersions[$name]);
    }

    /**
     * @return list<int|string>
     *
     * @throws LogicException
     */
    public function getVersions(string $name, int|null $minimum = null, int|null $maximum = null): array
    {
        if (isset($this->listedVersions[$name])) {
            $listed    = $this->listedVersions[$name];
            $first     = (int) explode('.', $listed[0], 2)[0];
            $last      = (int) explode('.', $listed[count($listed) - 1], 2)[0];
            $minimum ??= $first;
            $maximum ??= $last;
            if ($minimum < $first || $maximum > $last || $minimum > $maximum) {
                throw new LogicException('Invalid bounds for platform version set ' . $name);
            }

            $versions = [];
            foreach ($listed as $version) {
                $major = (int) explode('.', $version, 2)[0];
                if ($major < $minimum || $major > $maximum) {
                    continue;
                }

                $versions[] = $version;
            }

            if ($versions === []) {
                throw new LogicException('No versions within bounds for platform version set ' . $name);
            }

            return array_reverse($versions);
        }

        $ranges    = $this->getRanges($name);
        $first     = $ranges[0][0];
        $last      = $ranges[count($ranges) - 1][1];
        $minimum ??= $first;
        $maximum ??= $last;
        if ($minimum < $first || $maximum > $last || $minimum > $maximum) {
            throw new LogicException('Invalid bounds for platform version set ' . $name);
        }

        $versions = [];
        foreach ($ranges as [$start, $end]) {
            foreach (range($start, $end) as $version) {
                if ($version < $minimum || $version > $maximum) {
                    continue;
                }

                $versions[] = $version;
            }
        }

        if ($versions === []) {
            throw new LogicException('No versions within bounds for platform version set ' . $name);
        }

        return array_reverse($versions);
    }
}
