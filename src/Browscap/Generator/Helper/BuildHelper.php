<?php

declare(strict_types=1);

namespace Browscap\Generator\Helper;

use Assert\AssertionFailedException;
use Browscap\Data\BrowserVersionSets;
use Browscap\Data\Division;
use Browscap\Data\Expander;
use Browscap\Data\Factory\DataCollectionFactory;
use Browscap\Data\Helper\SplitVersion;
use Browscap\Data\Helper\VersionNumber;
use Browscap\Data\PlatformVersionSets;
use Browscap\Data\Validator\PropertiesValidator;
use Browscap\Writer\CompactIniWriter;
use Browscap\Writer\WriterCollection;
use DateTimeImmutable;
use Exception;
use LogicException;
use Psr\Log\LoggerInterface;

use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function assert;
use function current;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function str_contains;
use function str_replace;

use const JSON_THROW_ON_ERROR;

final class BuildHelper
{
    /**
     * @param CompactIniWriter[] $compactWriters
     *
     * @throws Exception
     * @throws AssertionFailedException
     */
    public static function run(
        string $buildVersion,
        DateTimeImmutable $generationDate,
        string $resourceFolder,
        LoggerInterface $logger,
        WriterCollection $writerCollection,
        DataCollectionFactory $dataCollectionFactory,
        bool $collectPatternIds = false,
        array $compactWriters = [],
    ): void {
        $logger->info('started creating a data collection');

        $collection = $dataCollectionFactory->createDataCollection($resourceFolder);

        $platformVersionSets = new PlatformVersionSets($resourceFolder . '/platform-version-sets.json');
        $deviceRules         = [];
        if (is_file($resourceFolder . '/device-rules.json')) {
            $deviceRulesJson = file_get_contents($resourceFolder . '/device-rules.json');
            if ($deviceRulesJson === false) {
                throw new LogicException('Could not read shared device rules');
            }

            $deviceRules = json_decode($deviceRulesJson, true, 512, JSON_THROW_ON_ERROR);
            assert(is_array($deviceRules));

            foreach ($deviceRules as &$rule) {
                if (! isset($rule['versionSet'])) {
                    continue;
                }

                if (! is_array($rule) || $rule['platform'] !== 'iOS' || $rule['versionSet'] !== 'IOSReleases' || ! is_int($rule['versionsMin'] ?? null) || isset($rule['versions'])) {
                    throw new LogicException('Invalid shared iOS device version set rule');
                }

                $rule['versions'] = array_map('strval', $platformVersionSets->getVersions($rule['versionSet'], $rule['versionsMin']));
                unset($rule['versionSet'], $rule['versionsMin']);
            }

            unset($rule);
        }

        $sharedParsingRules = [];
        if (is_file($resourceFolder . '/shared-parsing-rules.json')) {
            $sharedParsingRulesJson = file_get_contents($resourceFolder . '/shared-parsing-rules.json');
            if ($sharedParsingRulesJson === false) {
                throw new LogicException('Could not read shared parsing rules');
            }

            $sharedParsingRules = json_decode($sharedParsingRulesJson, true, 512, JSON_THROW_ON_ERROR);
            assert(is_array($sharedParsingRules));

            $browserVersionSets = new BrowserVersionSets($resourceFolder . '/version-sets.json');
            if (isset($sharedParsingRules['browserVersions'])) {
                foreach ($sharedParsingRules['browserVersions'] as &$rule) {
                    if (! isset($rule['versionSet'])) {
                        continue;
                    }

                    if (! is_array($rule) || ! is_string($rule['versionSet']) || isset($rule['ranges']) || isset($rule['versions'])) {
                        throw new LogicException('Invalid shared browser version set rule');
                    }

                    $min = $rule['versionsMin'] ?? null;
                    $max = $rule['versionsMax'] ?? null;
                    if (($min !== null && ! is_int($min)) || ($max !== null && ! is_int($max))) {
                        throw new LogicException('Invalid shared browser version bounds');
                    }

                    $rule['ranges'] = [$browserVersionSets->getRange($rule['versionSet'], $min, $max)];
                    unset($rule['versionSet'], $rule['versionsMin'], $rule['versionsMax']);
                }

                unset($rule);
            }

            if (isset($sharedParsingRules['platformVersions'])) {
                foreach ($sharedParsingRules['platformVersions'] as &$rule) {
                    if (! isset($rule['versionSet'])) {
                        continue;
                    }

                    if (! is_array($rule) || ! is_string($rule['versionSet']) || isset($rule['ranges']) || isset($rule['versions'])) {
                        throw new LogicException('Invalid shared platform version set rule');
                    }

                    if ($platformVersionSets->hasListedVersions($rule['versionSet'])) {
                        $rule['versions'] = $platformVersionSets->getVersions($rule['versionSet']);
                    } else {
                        $rule['ranges'] = $platformVersionSets->getRanges($rule['versionSet']);
                    }

                    unset($rule['versionSet']);
                }

                unset($rule);
            }
        }

        foreach ($compactWriters as $writer) {
            $writer->setDeviceRules($deviceRules, $collection);
            $writer->setSharedParsingRules($sharedParsingRules);
        }

        $logger->info('finished creating a data collection');

        $logger->info('started initialisation of writers');

        $expander = new Expander($logger, $collection);

        $logger->info('finished initialisation of writers');

        $logger->info('started output of header and version');

        $comments = [
            'Provided courtesy of http://browscap.org/',
            'Created on ' . $generationDate->format('l, F j, Y \a\t h:i A T'),
            'Keep up with the latest goings-on with the project:',
            'Follow us on Twitter <https://twitter.com/browscap>, or...',
            'Like us on Facebook <https://facebook.com/browscap>, or...',
            'Collaborate on GitHub <https://github.com/browscap>.',
        ];

        $writerCollection->fileStart();
        $writerCollection->renderHeader($comments);
        $writerCollection->renderVersion($buildVersion, $generationDate, $collection);

        foreach ($compactWriters as $writer) {
            $writer->renderVersion([
                'version' => $buildVersion,
                'released' => $generationDate->format('r'),
                'format' => $writer->getFormatter()->getType(),
                'type' => $writer->getFilter()->getType(),
            ]);
        }

        $logger->info('finished output of header and version');

        $allSections = [];

        $logger->info('started output of divisions');

        $defaultProperties = $collection->getDefaultProperties();

        $logger->info('handle division ' . $defaultProperties->getName());

        $writerCollection->renderAllDivisionsHeader($collection);
        $writerCollection->renderDivisionHeader($defaultProperties->getName());

        $ua          = $defaultProperties->getUserAgents()[0];
        $sectionName = $ua->getUserAgent();
        $section     = $ua->getProperties();

        if (! $collectPatternIds) {
            unset($section['PatternId']);
        }

        $writerCollection->setSilent($defaultProperties);
        $writerCollection->renderSectionHeader($sectionName);
        $writerCollection->renderSectionBody($section, $collection, [$sectionName => $section], $sectionName);
        $writerCollection->renderSectionFooter($sectionName);
        $writerCollection->renderDivisionFooter();

        foreach ($compactWriters as $writer) {
            $writer->renderTemplates($defaultProperties, [$sectionName => $section], $collection);
        }

        foreach ($collection->getDivisions() as $division) {
            assert($division instanceof Division);

            // run checks on division before expanding versions because the checked properties do not change between
            // versions
            $sections = $expander->expand($division, $division->getName());

            $sectionTemplates = json_encode($sections, JSON_THROW_ON_ERROR);
            if (
                $division->getPlatformVersions() === []
                && (str_contains($sectionTemplates, '#PLATFORMVER#') || str_contains($sectionTemplates, '#PLATFORMMAJORVER#') || str_contains($sectionTemplates, '#PLATFORMMINORVER#'))
            ) {
                throw new LogicException('platform versions are missing for division ' . $division->getName());
            }

            if ($division->getDeviceVersions() === [] && str_contains($sectionTemplates, '#DEVICEVER#')) {
                throw new LogicException('device versions are missing for division ' . $division->getName());
            }

            /** @var array<string, array<string, bool|int|string>> $compactSections */
            $compactSections = $sections;
            foreach ($compactWriters as $writer) {
                $writer->renderTemplates($division, $compactSections, $collection, $collectPatternIds);
            }

            $logger->info('checking division ' . $division->getName());

            $templatePlaceholders = [];

            foreach (array_keys($sections) as $sectionName) {
                $section = $sections[$sectionName];

                (new PropertiesValidator())->validate($section, $sectionName);
                $encodedTemplate        = json_encode([$sectionName => $section], JSON_THROW_ON_ERROR);
                $templatePlaceholders[] = [
                    'platform' => str_contains($encodedTemplate, '#PLATFORMVER#') || str_contains($encodedTemplate, '#PLATFORMMAJORVER#') || str_contains($encodedTemplate, '#PLATFORMMINORVER#'),
                    'device' => str_contains($encodedTemplate, '#DEVICEVER#'),
                ];
            }

            $writerCollection->setSilent($division);

            $platformVersions    = $division->getPlatformVersions() ?: [''];
            $deviceVersions      = $division->getDeviceVersions() ?: [''];
            $versionCombinations = [];
            foreach ($division->getVersions() as $version) {
                foreach ($platformVersions as $platformVersion) {
                    foreach ($deviceVersions as $deviceVersion) {
                        $versionCombinations[] = [$version, $platformVersion, $deviceVersion];
                    }
                }
            }

            foreach ($versionCombinations as [$version, $platformVersion, $deviceVersion]) {
                [$majorVer, $minorVer]           = (new SplitVersion())->getVersionParts((string) $version);
                [$platformMajor, $platformMinor] = (new SplitVersion())->getVersionParts((string) $platformVersion);

                $divisionName = (new VersionNumber())->replace($division->getName(), $majorVer, $minorVer);
                $divisionName = str_replace(
                    ['#PLATFORMVER#', '#PLATFORMMAJORVER#', '#PLATFORMMINORVER#', '#DEVICEVER#'],
                    [(string) $platformVersion, $platformMajor, $platformMinor, (string) $deviceVersion],
                    $divisionName,
                );

                $logger->info('handle division ' . $divisionName);

                $encodedSections = $sectionTemplates;
                $encodedSections = (new VersionNumber())->replace($encodedSections, $majorVer, $minorVer);
                $encodedSections = str_replace(
                    ['#PLATFORMVER#', '#PLATFORMMAJORVER#', '#PLATFORMMINORVER#', '#DEVICEVER#'],
                    [(string) $platformVersion, $platformMajor, $platformMinor, (string) $deviceVersion],
                    $encodedSections,
                );

                $sectionsWithVersion = json_decode($encodedSections, true, 512, JSON_THROW_ON_ERROR);
                assert(is_array($sectionsWithVersion));
                $firstElement = current($sectionsWithVersion);

                $renderDivisionHeader = ($platformVersion === $platformVersions[0] && $deviceVersion === $deviceVersions[0])
                    || str_contains($division->getName(), '#PLATFORMVER#')
                    || str_contains($division->getName(), '#PLATFORMMAJORVER#')
                    || str_contains($division->getName(), '#PLATFORMMINORVER#')
                    || str_contains($division->getName(), '#DEVICEVER#');
                if ($renderDivisionHeader) {
                    $writerCollection->renderDivisionHeader($divisionName, $firstElement['Parent']);
                }

                foreach (array_keys($sectionsWithVersion) as $sectionIndex => $sectionName) {
                    $sectionName = (string) $sectionName;

                    if (
                        $platformVersion !== $platformVersions[0]
                        && ! $templatePlaceholders[$sectionIndex]['platform']
                        && ! str_contains($division->getName(), '#PLATFORMVER#')
                        && ! str_contains($division->getName(), '#PLATFORMMAJORVER#')
                        && ! str_contains($division->getName(), '#PLATFORMMINORVER#')
                    ) {
                        continue;
                    }

                    if (
                        $deviceVersion !== $deviceVersions[0]
                        && ! $templatePlaceholders[$sectionIndex]['device']
                        && ! str_contains($division->getName(), '#DEVICEVER#')
                    ) {
                        continue;
                    }

                    if (array_key_exists($sectionName, $allSections)) {
                        $logger->error(
                            'tried to add section "' . $sectionName . '" from "' . $division->getName() . '" more than once -> skipped',
                        );

                        continue;
                    }

                    $section = $sectionsWithVersion[$sectionName];

                    if (! $collectPatternIds) {
                        unset($section['PatternId']);
                    }

                    $writerCollection->setSilentSection($section);

                    $writerCollection->renderSectionHeader($sectionName);
                    $writerCollection->renderSectionBody($section, $collection, $sectionsWithVersion, $sectionName);
                    $writerCollection->renderSectionFooter($sectionName);

                    $allSections[$sectionName] = 1;
                }

                if ($renderDivisionHeader) {
                    $writerCollection->renderDivisionFooter();
                }

                unset($divisionName, $majorVer, $minorVer);
            }
        }

        $defaultBrowser = $collection->getDefaultBrowser();

        $logger->info('handle division ' . $defaultBrowser->getName());

        $writerCollection->renderDivisionHeader($defaultBrowser->getName());

        $ua          = $defaultBrowser->getUserAgents()[0];
        $sectionName = $ua->getUserAgent();
        $section     = array_merge(
            ['Parent' => 'DefaultProperties'],
            $ua->getProperties(),
        );

        if (! $collectPatternIds) {
            unset($section['PatternId']);
        }

        $writerCollection->setSilent($defaultBrowser);
        $writerCollection->renderSectionHeader($sectionName);
        $writerCollection->renderSectionBody($section, $collection, [$sectionName => $section], $sectionName);
        $writerCollection->renderSectionFooter($sectionName);

        $writerCollection->renderDivisionFooter();
        $writerCollection->renderAllDivisionsFooter();

        foreach ($compactWriters as $writer) {
            $writer->renderTemplates($defaultBrowser, [$sectionName => $section], $collection);
            $writer->renderDeviceRules();
            $writer->renderSharedParsingRules();
            $writer->close();
        }

        $logger->info('finished output of divisions');

        $logger->info('started closing writers');

        $writerCollection->fileEnd();
        $writerCollection->close();

        $logger->info('finished closing writers');
    }
}
