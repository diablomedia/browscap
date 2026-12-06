<?php

declare(strict_types=1);

namespace Browscap\Writer;

use Browscap\Data\DataCollection;
use Browscap\Data\Division;
use Browscap\Filter\FilterInterface;
use Exception;
use JsonException;
use OutOfBoundsException;
use UaDeviceType\Exception\NotFoundException;
use UaDeviceType\TypeLoader as DeviceTypeLoader;

use function array_keys;
use function array_unique;
use function array_values;
use function base64_encode;
use function fwrite;
use function implode;
use function in_array;
use function is_string;
use function json_encode;
use function preg_match;
use function preg_quote;
use function str_contains;
use function str_starts_with;

use const JSON_THROW_ON_ERROR;
use const PHP_EOL;

/** A PHP INI variant with one section per versioned user-agent template. */
final class CompactIniWriter extends IniWriter
{
    /** @var array<int, array{match: string, device: string, platform: string, platforms: array<int, string>, versions: array<int, string>, properties: array<string, bool|string>, extractFrom?: array<int, string>}> */
    private array $deviceRules = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $sharedParsingRules = [];

    /** @param array<string, array<int, array<string, mixed>>> $rules */
    public function setSharedParsingRules(array $rules): void
    {
        $this->sharedParsingRules = $rules;
    }

    /** @throws JsonException */
    public function renderSharedParsingRules(): void
    {
        if ($this->sharedParsingRules === []) {
            return;
        }

        fwrite($this->file, '[__SharedParsingRules]' . PHP_EOL);
        fwrite($this->file, 'Rule="' . base64_encode(json_encode($this->sharedParsingRules, JSON_THROW_ON_ERROR)) . '"' . PHP_EOL . PHP_EOL);
    }

    /**
     * @param array<int, array{match: string, device: string, platform: string, platforms: array<int, string>, extractFrom?: array<int, string>}> $rules
     *
     * @throws OutOfBoundsException
     * @throws NotFoundException
     * @throws Exception
     */
    public function setDeviceRules(array $rules, DataCollection $collection): void
    {
        $filterType = $this->getFilter()->getType();
        if ($filterType === FilterInterface::TYPE_LITE) {
            return;
        }

        foreach ($rules as $rule) {
            if ($rule['platform'] === 'iOS') {
                if ($rule['platforms'] !== ['iOS'] || ! in_array($rule['source'] ?? null, ['code', 'name'], true) || ($rule['versions'] ?? []) === [] || ! preg_match('/^iPhone[A-Za-z0-9 ,().-]+$/', $rule['match'])) {
                    throw new Exception('Shared iOS device rules require an allowlisted model, source, and release set');
                }
            } elseif (! in_array($rule['platform'], ['Android', 'KaiOS'], true) || $rule['platforms'] === [] || ! preg_match('/^[A-Za-z0-9 _().-]+\*?$/', $rule['match'])) {
                throw new Exception('Shared device rules require an Android or KaiOS platform and a literal model with an optional trailing wildcard');
            }

            $device = $collection->getDevice($rule['device']);
            if ($filterType === FilterInterface::TYPE_STANDARD && ! $device->isStandard()) {
                continue;
            }

            $type                         = (new DeviceTypeLoader())->load($device->getType());
            $properties                   = $device->getProperties();
            $properties['isMobileDevice'] = $type->isMobile();
            $properties['isTablet']       = $type->isTablet();
            $deviceType                   = $type->getName();
            $properties['Device_Type']    = match ($deviceType) {
                null => 'unknown',
                'TV' => 'TV Device',
                'Mobile Console' => 'Console',
                default => $deviceType,
            };
            if ($rule['platform'] === 'iOS') {
                $rule['properties']  = $properties;
                $this->deviceRules[] = $rule;

                continue;
            }

            $versions  = [];
            $platforms = [];
            foreach ($rule['platforms'] as $platformId) {
                if (! str_starts_with($platformId, $rule['platform'] . '_')) {
                    throw new Exception('Shared device rule platform IDs must match the rule platform');
                }

                $platform = $collection->getPlatform($platformId);
                if ($filterType === FilterInterface::TYPE_STANDARD && ! $platform->isStandard()) {
                    continue;
                }

                $version = $platform->getProperties()['Platform_Version'] ?? null;
                if (! is_string($version)) {
                    throw new Exception('Shared device rule requires a platform version: ' . $platformId);
                }

                $versions[]  = $version;
                $platforms[] = $platformId;
            }

            if ($platforms === []) {
                continue;
            }

            $rule['platforms']   = $platforms;
            $rule['versions']    = array_values(array_unique($versions));
            $rule['properties']  = $properties;
            $this->deviceRules[] = $rule;
        }
    }

    /** @throws JsonException */
    public function renderDeviceRules(): void
    {
        foreach ($this->deviceRules as $index => $rule) {
            unset($rule['extractFrom']);
            fwrite($this->file, '[__DeviceRule_' . $index . ']' . PHP_EOL);
            fwrite($this->file, 'Rule="' . base64_encode(json_encode($rule, JSON_THROW_ON_ERROR)) . '"' . PHP_EOL . PHP_EOL);
        }
    }

    /** @param array<string> $versionData */
    public function renderVersion(array $versionData = []): void
    {
        parent::renderVersion($versionData);

        fwrite($this->file, 'CompactFormat=1' . PHP_EOL . PHP_EOL);
    }

    /**
     * @param array<string, array<string, bool|int|string>> $sections
     *
     * @throws Exception
     */
    public function renderTemplates(Division $division, array $sections, DataCollection $collection, bool $collectPatternIds = false): void
    {
        $this->setSilent(! $this->getFilter()->isOutput($division));

        if ($this->isSilent()) {
            return;
        }

        $versions = $division->getVersions();

        foreach (array_keys($sections) as $sectionName) {
            $section = $sections[$sectionName];
            foreach ($this->deviceRules as $rule) {
                $patternId = $section['PatternId'] ?? '';
                if (! is_string($patternId) || ! preg_match('/::d' . preg_quote($rule['match'], '/') . '::p([^:]+)$/', $patternId, $matches)) {
                    continue;
                }

                if (! in_array($matches[1], $rule['platforms'], true)) {
                    continue;
                }

                foreach ($rule['extractFrom'] ?? [] as $prefix) {
                    if ($prefix === '*' || str_starts_with($patternId, $prefix)) {
                        continue 3;
                    }
                }
            }

            if (! $collectPatternIds) {
                unset($section['PatternId']);
            }

            $isCore = $sectionName === 'DefaultProperties' || $sectionName === '*';
            $this->setSilent(! $isCore && ! $this->getFilter()->isOutputSection($section));

            if ($this->isSilent()) {
                continue;
            }

            $this->renderSectionHeader((string) $sectionName);
            $this->renderSectionBody($section, $collection, $sections, (string) $sectionName);

            $hasVersion = str_contains((string) $sectionName, '#MAJORVER#') || str_contains((string) $sectionName, '#MINORVER#');
            foreach ($section as $value) {
                if (is_string($value) && (str_contains($value, '#MAJORVER#') || str_contains($value, '#MINORVER#'))) {
                    $hasVersion = true;
                    break;
                }
            }

            if ($hasVersion) {
                fwrite($this->file, 'BrowserVersions="' . implode(',', $versions) . '"' . PHP_EOL);
            }

            foreach (
                [
                    '#PLATFORMVER#' => ['PlatformVersions', $division->getPlatformVersions()],
                    '#DEVICEVER#' => ['DeviceVersions', $division->getDeviceVersions()],
                ] as $token => [$field, $allowed]
            ) {
                $hasToken = str_contains((string) $sectionName, $token);
                foreach ($section as $value) {
                    if (is_string($value) && str_contains($value, $token)) {
                        $hasToken = true;
                        break;
                    }
                }

                if (! $hasToken) {
                    if ($field === 'PlatformVersions') {
                        $hasToken = str_contains((string) $sectionName, '#PLATFORMMAJORVER#') || str_contains((string) $sectionName, '#PLATFORMMINORVER#');
                        foreach ($section as $value) {
                            if (is_string($value) && (str_contains($value, '#PLATFORMMAJORVER#') || str_contains($value, '#PLATFORMMINORVER#'))) {
                                $hasToken = true;
                                break;
                            }
                        }
                    }
                }

                if (! $hasToken) {
                    continue;
                }

                fwrite($this->file, $field . '="' . implode(',', $allowed) . '"' . PHP_EOL);
            }

            $this->renderSectionFooter((string) $sectionName);
        }
    }
}
