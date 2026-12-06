<?php

declare(strict_types=1);

namespace BrowscapTest\Writer;

use Assert\AssertionFailedException;
use Browscap\Data\Factory\DataCollectionFactory;
use Browscap\Data\PlatformVersionSets;
use Browscap\Data\PropertyHolder;
use Browscap\Filter\FullFilter;
use Browscap\Writer\CompactIniWriter;
use Exception;
use InvalidArgumentException;
use JsonException;
use LogicException;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

use function assert;
use function base64_decode;
use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;
use function parse_ini_file;

use const INI_SCANNER_RAW;
use const JSON_THROW_ON_ERROR;

final class CompactIniWriterTest extends TestCase
{
    /** @throws AssertionFailedException|Exception|InvalidArgumentException|JsonException|LogicException|RuntimeException */
    public function testRecentPhoneAndTabletRulesAreWrittenWithAllowedAndroidVersions(): void
    {
        $resources = __DIR__ . '/../../../resources';
        $rules     = json_decode((string) file_get_contents($resources . '/device-rules.json'), true, 512, JSON_THROW_ON_ERROR);
        assert(is_array($rules));
        $platformVersions = new PlatformVersionSets($resources . '/platform-version-sets.json');
        foreach ($rules as &$rule) {
            if (! isset($rule['versionSet'])) {
                continue;
            }

            $rule['versions'] = $platformVersions->getVersions($rule['versionSet'], $rule['versionsMin']);
            unset($rule['versionSet'], $rule['versionsMin']);
        }

        unset($rule);

        $collection = (new DataCollectionFactory(new NullLogger()))->createDataCollection($resources);
        $root       = vfsStream::setup('compact');
        $path       = $root->url() . '/device-rules.ini';
        $writer     = new CompactIniWriter($path, new NullLogger());
        $writer->setFilter(new FullFilter(new PropertyHolder()));
        $writer->setDeviceRules($rules, $collection);
        $writer->renderDeviceRules();
        $writer->close();

        $sections = parse_ini_file($path, true, INI_SCANNER_RAW);
        assert(is_array($sections));
        /** @var array<string, array{match: string, versions: list<string>, properties: array<string, string>}> $written */
        $written = [];
        foreach ($sections as $section) {
            $encoded = $section['Rule'];
            assert(is_string($encoded));
            $decoded = base64_decode($encoded, true);
            assert(is_string($decoded));
            $rule = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
            assert(is_array($rule));
            assert(is_string($rule['match']));
            $written[$rule['match']] = $rule;
        }

        self::assertSame('Galaxy A16 5G', $written['SM-A166U']['properties']['Device_Name']);
        self::assertSame('Mobile Phone', $written['SM-A166U']['properties']['Device_Type']);
        self::assertSame(['15.0', '16.0', '17.0'], $written['SM-A166U']['versions']);
        self::assertSame('Fire HD 10 (2023)', $written['KFTUWI']['properties']['Device_Name']);
        self::assertSame('Tablet', $written['KFTUWI']['properties']['Device_Type']);
        self::assertSame(['11.0'], $written['KFTUWI']['versions']);
        self::assertSame('Galaxy Tab A9+', $written['SM-X210']['properties']['Device_Name']);
        self::assertSame('Tablet', $written['SM-X210']['properties']['Device_Type']);
        self::assertSame(['16.0'], $written['SM-X210']['versions']);
        self::assertSame('KaiOS', $written['T435D']['platform']);
        self::assertSame(['3.1'], $written['T435D']['versions']);
        self::assertSame('Flip 3', $written['T435D']['properties']['Device_Name']);
        self::assertSame('X200 Pro', $written['V2405A']['properties']['Device_Name']);
        self::assertSame(['15.0', '16.0'], $written['V2405A']['versions']);
        self::assertSame('iPhone 13', $written['iPhone14,5']['properties']['Device_Name']);
        self::assertContains('26.3', $written['iPhone14,5']['versions']);
        self::assertNotContains('14.0', $written['iPhone14,5']['versions']);
        self::assertSame('iPhone XR', $written['iPhone11,8']['properties']['Device_Name']);
        self::assertContains('18.7', $written['iPhone11,8']['versions']);
        self::assertSame('iPhone 14 Pro Max', $written['iPhone15,3']['properties']['Device_Name']);
        self::assertNotContains('15.0', $written['iPhone15,3']['versions']);
        self::assertSame('iPhone 16 Plus', $written['iPhone17,4']['properties']['Device_Name']);
        self::assertNotContains('17.0', $written['iPhone17,4']['versions']);
        self::assertSame('iPhone 17', $written['iPhone18,3']['properties']['Device_Name']);
        self::assertContains('26.6', $written['iPhone18,3']['versions']);
        self::assertNotContains('18.7', $written['iPhone18,3']['versions']);
        self::assertArrayNotHasKey('extractFrom', $written['SM-A166U']);
    }
}
