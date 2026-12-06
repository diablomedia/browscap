<?php

declare(strict_types=1);

namespace Browscap\Data;

use JsonException;
use LogicException;

use function file_get_contents;
use function is_array;
use function is_file;
use function is_int;
use function json_decode;
use function range;

use const JSON_THROW_ON_ERROR;

/** Shared browser-version bounds for divisions and compact parsing rules. */
final class BrowserVersionSets
{
    /** @var array<string, array{min: int, max: int}> */
    private array $sets = [];

    /** @throws LogicException */
    public function __construct(string $filename)
    {
        if (! is_file($filename)) {
            return;
        }

        try {
            $sets = json_decode((string) file_get_contents($filename), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new LogicException('Invalid browser version sets in ' . $filename, 0, $e);
        }

        if (! is_array($sets)) {
            throw new LogicException('Invalid browser version sets in ' . $filename);
        }

        foreach ($sets as $name => $set) {
            if (! is_array($set) || ! isset($set['min'], $set['max']) || ! is_int($set['min']) || ! is_int($set['max']) || $set['min'] > $set['max']) {
                throw new LogicException('Invalid browser version set ' . $name . ' in ' . $filename);
            }

            $this->sets[$name] = ['min' => $set['min'], 'max' => $set['max']];
        }
    }

    /**
     * @return array{int, int}
     *
     * @throws LogicException
     */
    public function getRange(string $name, int|null $min = null, int|null $max = null): array
    {
        $set = $this->sets[$name] ?? null;
        if ($set === null) {
            throw new LogicException('Unknown browser version set ' . $name);
        }

        $min ??= $set['min'];
        $max ??= $set['max'];
        if ($min < $set['min'] || $max > $set['max'] || $min > $max) {
            throw new LogicException('Invalid browser version bounds for ' . $name);
        }

        return [$min, $max];
    }

    /**
     * @return list<int>
     *
     * @throws LogicException
     */
    public function getVersions(string $name, int|null $min = null, int|null $max = null): array
    {
        [$min, $max] = $this->getRange($name, $min, $max);

        return range($max, $min);
    }
}
