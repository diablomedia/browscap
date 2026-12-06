<?php

declare(strict_types=1);

namespace BrowscapTest\Data\Factory;

use Assert\AssertionFailedException;
use Browscap\Data\BrowserVersionSets;
use Browscap\Data\Factory\DataCollectionFactory;
use Browscap\Data\PlatformVersionSets;
use JsonException;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

use function count;
use function file_get_contents;
use function in_array;
use function json_decode;
use function str_ends_with;

use const JSON_THROW_ON_ERROR;

final class VersionSetTest extends TestCase
{
    /** @throws JsonException|LogicException */
    public function testCompactChromeRulesUseTheDivisionVersionSet(): void
    {
        $resources = __DIR__ . '/../../../../resources';
        $sets      = new BrowserVersionSets($resources . '/version-sets.json');
        $rules     = json_decode((string) file_get_contents($resources . '/shared-parsing-rules.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($rules);

        $found = [];
        foreach ($rules['browserVersions'] as $rule) {
            if (! in_array($rule['browsers'][0] ?? null, ['Chrome', 'Android WebView'], true)) {
                continue;
            }

            self::assertArrayNotHasKey('ranges', $rule);
            $found[$rule['browsers'][0]] = $rule['versionSet'];
        }

        self::assertSame(['Chrome' => 'ChromeMajor', 'Android WebView' => 'ChromeMajor'], $found);
        [$min, $max] = $sets->getRange('ChromeMajor');
        self::assertSame($max, $sets->getVersions('ChromeMajor')[0]);
        self::assertSame($min, $sets->getVersions('ChromeMajor')[count($sets->getVersions('ChromeMajor')) - 1]);
    }

    /** @throws LogicException */
    public function testPlatformReleaseSetsContainKnownMinorsButExcludeInventedOnes(): void
    {
        $sets = new PlatformVersionSets(__DIR__ . '/../../../../resources/platform-version-sets.json');

        self::assertContains('16.1', $sets->getVersions('AndroidReleases'));
        self::assertSame('17.0', $sets->getVersions('AndroidReleases')[0]);
        self::assertNotContains('16.99', $sets->getVersions('AndroidReleases'));
        self::assertContains('26.7', $sets->getVersions('IOSReleases'));
        self::assertContains('27.2', $sets->getVersions('IOSReleases'));
        self::assertContains('27.3', $sets->getVersions('IOSReleases'));
        self::assertNotContains('27.4', $sets->getVersions('IOSReleases'));
        self::assertContains('15.8', $sets->getVersions('MacOSReleases'));
        self::assertNotContains('15.99', $sets->getVersions('MacOSReleases'));
        self::assertContains('3.1', $sets->getVersions('KaiOSReleases'));
        self::assertNotContains('3.99', $sets->getVersions('KaiOSReleases'));
        self::assertContains('14816.131', $sets->getVersions('ChromeOSReleases'));
        self::assertNotContains('14541.0', $sets->getVersions('ChromeOSReleases'));
    }

    /** @throws AssertionFailedException|JsonException|LogicException|RuntimeException */
    public function testChromeFamiliesShareTheVersionSet(): void
    {
        $resources = __DIR__ . '/../../../../resources';
        /** @var array<string, array{min: int, max: int}> $sets */
        $sets       = json_decode((string) file_get_contents($resources . '/version-sets.json'), true);
        $collection = (new DataCollectionFactory(new NullLogger()))->createDataCollection($resources);
        $found      = [];

        foreach ($collection->getDivisions() as $division) {
            foreach (['chrome-66-on.json', 'chrome-ios-73-on.json', 'headless-chrome-60-on.json'] as $filename) {
                if (! str_ends_with((string) $division->getFileName(), $filename)) {
                    continue;
                }

                $found[$filename] = $division->getVersions()[0];
            }
        }

        self::assertCount(3, $found);
        foreach ($found as $version) {
            self::assertSame($sets['ChromeMajor']['max'], $version);
        }
    }

    /** @throws AssertionFailedException|JsonException|LogicException|RuntimeException */
    public function testAndroidGenericFamiliesSharePlatformVersions(): void
    {
        $resources = __DIR__ . '/../../../../resources';
        /** @var array<string, array{ranges: list<array{int, int}>}> $sets */
        $sets       = json_decode((string) file_get_contents($resources . '/platform-version-sets.json'), true);
        $collection = (new DataCollectionFactory(new NullLogger()))->createDataCollection($resources);
        $found      = [];

        foreach ($collection->getDivisions() as $division) {
            foreach (
                [
                    'chrome-android-generic-83-on.json',
                    'firefox-android-major-generic.json',
                    'android-webview-83-on.json',
                    'android-webview-generic.json',
                    'samsung-android-browser-generic.json',
                    'edge-android.json',
                ] as $filename
            ) {
                if (! str_ends_with((string) $division->getFileName(), $filename)) {
                    continue;
                }

                $found[$filename] = $division->getPlatformVersions();
            }
        }

        self::assertCount(6, $found);
        foreach ($found as $versions) {
            self::assertSame($sets['AndroidMajor']['ranges'][0][1], $versions[0]);
        }

        self::assertSame(5, $found['chrome-android-generic-83-on.json'][count($found['chrome-android-generic-83-on.json']) - 1]);
        self::assertSame(4, $found['firefox-android-major-generic.json'][count($found['firefox-android-major-generic.json']) - 1]);
        self::assertSame(5, $found['android-webview-83-on.json'][count($found['android-webview-83-on.json']) - 1]);
        self::assertSame(5, $found['android-webview-generic.json'][count($found['android-webview-generic.json']) - 1]);
        self::assertSame(5, $found['samsung-android-browser-generic.json'][count($found['samsung-android-browser-generic.json']) - 1]);
        self::assertSame(5, $found['edge-android.json'][count($found['edge-android.json']) - 1]);
    }

    /** @throws AssertionFailedException|JsonException|LogicException|RuntimeException */
    public function testChromeIphoneUsesTheExplicitIosReleaseList(): void
    {
        $resources  = __DIR__ . '/../../../../resources';
        $sets       = new PlatformVersionSets($resources . '/platform-version-sets.json');
        $collection = (new DataCollectionFactory(new NullLogger()))->createDataCollection($resources);
        $found      = [];

        foreach ($collection->getDivisions() as $division) {
            foreach (
                [
                    'chrome-ios-iphone-versions-73-on.json',
                    'chrome-ios-ipad-versions-73-on.json',
                    'firefox-ios-15-on.json',
                    'firefox-ios-ipad-versions-15-on.json',
                    'edge-ios.json',
                ] as $filename
            ) {
                if (! str_ends_with((string) $division->getFileName(), $filename)) {
                    continue;
                }

                $found[$filename] = $division->getPlatformVersions();
            }
        }

        self::assertCount(5, $found);
        self::assertSame($sets->getVersions('IOSReleases'), $found['chrome-ios-iphone-versions-73-on.json']);
        self::assertSame($sets->getVersions('IOSReleases', 13), $found['chrome-ios-ipad-versions-73-on.json']);
        self::assertSame($sets->getVersions('IOSReleases'), $found['firefox-ios-15-on.json']);
        self::assertSame($sets->getVersions('IOSReleases', 13), $found['firefox-ios-ipad-versions-15-on.json']);
        self::assertSame($sets->getVersions('IOSReleases'), $found['edge-ios.json']);
        self::assertSame('27.3', $found['chrome-ios-iphone-versions-73-on.json'][0]);
    }
}
