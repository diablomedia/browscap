# Diablo Media Browscap Fork

[![Continuous Integration](https://github.com/diablomedia/browscap/actions/workflows/continuous-integration.yml/badge.svg)](https://github.com/diablomedia/browscap/actions/workflows/continuous-integration.yml)

This tool is used to build and maintain browscap files.

## Installation

```
$ git clone https://github.com/diablomedia/browscap.git
$ cd browscap
$ curl -s https://getcomposer.org/installer | php
$ php composer.phar install
```

## What's changed in version 6048
* https://github.com/browscap/browscap/pull/2535 Added recent new Apple platforms (Mac OS, iOS and iPadOS)

## What's changed in version 6028

### BC breaks listed

 * Interface changed for class \Browscap\Data\Factory\UserAgentFactory

## What's changed in version 6027

### BC breaks listed

 * Strict type hints have been added throughout. This may break some type assumptions made in earlier versions.
 * In many classes Setters and Getters have been removed, the parameters have been moved to the class constructor
 * Some classes are now `final` - use composition instead of inheritance

## What's changed in version 6025

### BC breaks listed

 * The `grep` command and the `diff` command were removed

### Changes

 * The tests for integration testing the source files are split from the other tests
 * Tests on travis use the build pipeline now

## Directory Structure

* `bin` - Contains executable files
* `build` - Contains various builds
* `resources` - Files needed to build the various files, also used to validate the capabilities
* `src` - The code of this project lives here
* `tests` - The testing code of this project lives here

## Compact PHP INI files

The `build` command also writes `compact_php_browscap.ini`,
`compact_full_php_browscap.ini`, and `compact_lite_php_browscap.ini`. These files
keep one user-agent template for a division's browser versions and store the
allowed versions in `BrowserVersions`. They are additional files; the existing
INI files keep their current format. browscap-php can convert a compact file
with `vendor/bin/browscap-php browscap:convert /path/to/compact_php_browscap.ini`.

For platform or device version families, a source division can declare
`platformVersions` or `deviceVersions` arrays and use `#PLATFORMVER#` or
`#DEVICEVER#` in a user-agent match or property. The regular builder expands
their combinations; the compact files keep those placeholders with
`PlatformVersions` and `DeviceVersions` allowlists. Platform versions can also
use `#PLATFORMMAJORVER#` and `#PLATFORMMINORVER#` when a user agent writes a
major and minor version with an underscore, while the `Platform_Version`
property uses a dot.

`resources/platform-version-sets.json` centralizes supported platform
releases. `AndroidReleases` derives its `.0` versions from `AndroidMajor` and
lists only the additional supported minors; raising the Android major maximum
enables the new `.0` release in both source templates and shared parsing rules.
iOS, macOS, and KaiOS use exact release lists. A division can use
`platformVersionSet` with optional `platformVersionsMin` or
`platformVersionsMax` bounds instead of repeating an array. Generic Chrome,
Firefox, Android WebView, Samsung Browser, and Edge Android divisions use the
Android set; Chrome, Firefox, and Edge iOS divisions use the iOS release set.
The shared platform parsing rules use the exact release sets, so unlisted
minor versions are unavailable. Add a fractional Android release or another
iOS, macOS, or KaiOS release here when needed.
Other source families still have explicit platform IDs and can be migrated as
their patterns are checked.

Shared device matching is defined in `resources/device-rules.json`. Each rule
names a device, a model token, and the exact platform IDs where it is allowed.
The compact full INI stores one copy of each rule and omits selected
device-specific sections. The compact standard INI does the same for devices
and platforms marked as standard. The parser can then identify the device in
another browser or app family on an allowed platform. Legacy INI files retain
their existing sections. The rules include recent Samsung, Motorola, Pixel,
and Amazon Fire tablet models.

For example, `SM-A202*` maps to Samsung SM-A202 on `Android_11_0`. A rule
may list several platform IDs and optional model prefixes, such as
`SAMSUNG`. The current shared matcher supports Android model tokens inside
the platform portion of a user-agent string. `extractFrom` lists resource
families where the compact writer can omit the old device-specific pattern.
The current set extracts from selected Chrome families; Samsung Browser
patterns remain because some also determine the browser identity. The shared
rule can still identify that device in other families.

Older Android models seen in the 2017–2018 comparison lists also have shared
rules when their exact model codes exist in the device catalog. Each rule lists
only the Android releases observed for that model; add further releases after
verifying the model and release combination. These rules leave existing source
patterns in place (`extractFrom` is empty) while allowing other browser and app
families to identify the same device.

`resources/shared-parsing-rules.json` defines browser and platform identity
tokens and bounded version ranges for compact files. These rules apply after
a browser and platform family has matched, so one version range can serve
multiple user-agent families. Update a range when a new supported version is
released; versions outside it remain unavailable. Legacy INI files retain
their existing behavior.

Version sets can be shared by resource divisions. `resources/version-sets.json`
contains the range for `ChromeMajor`. A division can use `versionSet` and
`versionsMin` or `versionsMax` instead of repeating the list. Raising the set's
maximum makes the new version available to every division whose bounds include
it; divisions with a maximum remain capped. The Chrome and Android WebView
shared browser rules use this same set, so the range has one source of truth.

The compact parity check compares the local browscap-php parser on the full
legacy and compact files using all full fixtures and the historical top-agent
lists. It fails on any new or changed difference in browser, version, platform,
platform version, device name, or device type. Current differences are recorded
in `tests/compact-parity-baseline.json` and remain visible in its summary. The
baseline controls drift; it does not certify that every existing difference is
correct. Run:

```sh
php bin/browscap build 9001 --no-zip --output=/tmp/browscap-parity
php -d memory_limit=2G bin/compact-parity /tmp/browscap-parity ../browscap-php \
  tests/corpus/top-1000-201708.txt tests/corpus/top-1000-202604.txt \
  tests/corpus/top-1000-202605.txt \
  tests/corpus/top-1000-202606.txt \
  tests/corpus/top-1000-202607.txt tests/corpus/top-1000-202608.txt \
  tests/corpus/top-1000-202609.txt tests/corpus/top-1000-202610.txt \
  tests/corpus/top-1000-202611.txt \
  --baseline=tests/compact-parity-baseline.json
```

Create the output directory first. To review and accept intentional changes,
use `--write-baseline=tests/compact-parity-baseline.json` and inspect the diff.
CI runs the same check against browscap-php's `7.8.x` branch.

## Publishing INI releases

The **Publish INI release** GitHub Actions workflow builds and publishes the
three compact PHP INI files and their three legacy equivalents as GitHub Release
assets. It runs in `diablomedia/browscap` when a `data-*` tag is pushed.

`data-version.json` records the upstream release incorporated into this fork
and our revision of that data:

```json
{
  "upstream": 6001008,
  "revision": 1
}
```

Increment `revision` in each maintenance PR that changes the published data.
When incorporating a newer upstream release, update `upstream` to that release
and reset `revision` to `1`. Do not advance the upstream number merely because
browscap.org publishes a new release. Retrying a failed build keeps the same
version. Any correction to already published files needs a new revision.

After merging and validating the changes to release, tag the intended commit
with the matching `data-<upstream>.<revision>` value:

```sh
git tag -a data-6001008.1 -m "Browscap data 6001008.1"
git push origin data-6001008.1
```

The workflow reads the version file from the tagged commit and rejects tags
that do not match it. It calculates the INI version as `upstream * 10000 + revision`:

| Release tag | INI version |
| --- | ---: |
| `data-6001008.1` | `60010080001` |
| `data-6001008.2` | `60010080002` |
| `data-6001009.1` | `60010090001` |

Upstream must be an integer from `1` to `99999999`; revision must be an integer
from `1` to `9999`. This reserves four decimal digits for fork revisions and
preserves numeric ordering when the upstream version increases. These INI
versions require 64-bit PHP. The dotted version belongs in the release tag;
the parser's INI version remains an integer. Data tags are separate from
Composer package version tags.

The workflow checks out the tagged source, installs locked dependencies, runs
the unit tests, and builds both formats. It uses the tagged commit date as the
generation date. It attaches six INI files, `manifest.json` with the source
commit, readable release version, upstream version, fork revision, and integer
INI version, and `SHA256SUMS` covering all assets. It also publishes
`version-number` (the integer INI version) and `version` (the generation date
in RFC 2822 format) for browscap-php's download and update checks. It
uploads everything to a draft release before publishing it as **Latest**, so a
failed build or upload leaves the previous Latest release available. This also
supports GitHub's immutable releases setting.

To retry a failed run, rerun it in Actions or choose **Run workflow** and enter
the existing data tag. A draft can be resumed; published assets are never
replaced. A published release with no assets can also be completed if GitHub
has not made it immutable. Every successful publication is marked Latest,
including a manual run
for an older tag, so use increasing data versions for normal releases.

The workflow uses GitHub's built-in token with `contents: write`; no custom
release token or signing secrets are required. The workflow must be on the
default branch for the manual **Run workflow** option to appear.

Application builds can download the latest compact standard file with:

```sh
curl --fail --location --retry 3 \
  https://github.com/diablomedia/browscap/releases/latest/download/compact_php_browscap.ini \
  --output compact_php_browscap.ini
```

Replace the filename with `compact_full_php_browscap.ini` or
`compact_lite_php_browscap.ini` for the other compact variants. For a fixed data
release, replace `latest/download` with `download/data-6001008.1`. When
verifying checksums, resolve Latest to a specific tag first and download both
the INI file and `SHA256SUMS` from that tag. Ensure container build caching does
not skip the download when a fresh application build should fetch Latest.

## the CLI commands

There is actually only one cli command available.

### build

This command is used to build a set of defined browscap files.

```php
bin/browscap build [version]
```

#### options

- `version` (required) the name of the version that should be built
- `output` (optional) the directory where the files should be created
- `resources` (optional) the directory where the sources for the build are located
- `coverage` (optional) if this option is set, during the build information is added which can be used to generate a coverage report
- `no-zip` (optional) if this option is set, no zip file is generated during the build

For further documentation on the `build` command, [see here](https://github.com/browscap/browscap/wiki/Build-Command).

## CLI Examples

You can export a new set of browscap files:

```
$ bin/browscap build 5020-test
Resource folder: <your source dir>
Build folder: <your target dir>
Generating full_asp_browscap.ini [ASP/FULL]
Generating full_php_browscap.ini [PHP/FULL]
Generating browscap.ini [ASP]
Generating php_browscap.ini [PHP]
...
All done.
$
```

Now you if you look at `browscap/browscap.ini` you will see a new INI file has been generated.

## Usage Examples

### How to build a standard set of browscap files

This example assumes that you want to build all *php_browscap.ini files.

```php
$logger = new \Monolog\Logger('browscap'); // or maybe any other PSR-3 compatible Logger

$format = \Browscap\Formatter\FormatterInterface::TYPE_PHP; // you may choose the output format you want, the format must be already supported

$resourceFolder = 'resources/'; // please point to the resources directory inside the project
$buildFolder = ''; // choose the directory where the generated file should be written to

// If you are using one of the predefined WriterFactories, you may not choose the file names
$writerCollection = (new \Browscap\Writer\Factory\PhpWriterFactory())->createCollection($logger, $buildFolder);

$dataCollectionFactory = new \Browscap\Data\Factory\DataCollectionFactory($logger);

$buildGenerator = new BuildGenerator(
    $resourceFolder,
    $buildFolder,
    $logger,
    $writerCollection,
    $dataCollectionFactory
);

$version       = '';    // what you want to be written into the generated file
$createZipFile = false; // It is not possible yet to create a zipped version of a custom named browscap file

$buildGenerator->run($version, $createZipFile);
```

### How to build a custom set of browscap files

If you want to build a custom set of browscap files, you may not use the predefined WriterFactories.

```php
$logger = new \Monolog\Logger('browscap'); // or maybe any other PSR-3 compatible Logger

$format = \Browscap\Formatter\FormatterInterface::TYPE_PHP; // you may choose the output format you want, the format must be already supported

$resourceFolder = 'resources/'; // please point to the resources directory inside the project
$buildFolder = ''; // choose the directory where the generated file should be written to

$propertyHolder = new \Browscap\Data\PropertyHolder();

// build a standard version browscap.json file
$jsonFormatter = new \Browscap\Formatter\JsonFormatter($propertyHolder);
$jsonFilter    = new \Browscap\Filter\StandardFilter($propertyHolder);

$jsonWriter = new \Browscap\Writer\JsonWriter('relative path or name of the target file', $logger);
$jsonWriter->setFormatter($jsonFormatter);
$jsonWriter->setFilter($jsonFilter);

// build a lite version browscap.xml file
$xmlFormatter = new \Browscap\Formatter\XmlFormatter($propertyHolder);
$xmlFilter    = new \Browscap\Filter\LiteFilter($propertyHolder);

$xmlWriter = new \Browscap\Writer\XmlWriter('relative path or name of the target file', $logger);
$xmlWriter->setFormatter($xmlFormatter);
$xmlWriter->setFilter($xmlFilter);

$writerCollection = new \Browscap\Writer\WriterCollection();
$writerCollection->addWriter($jsonWriter);
$writerCollection->addWriter($xmlWriter);

$dataCollectionFactory = new \Browscap\Data\Factory\DataCollectionFactory($logger);

$buildGenerator = new BuildGenerator(
    $resourceFolder,
    $buildFolder,
    $logger,
    $writerCollection,
    $dataCollectionFactory
);

$version       = '';    // what you want to be written into the generated file
$createZipFile = false; // It is not possible yet to create a zipped version of a custom named browscap file

$buildGenerator->run($version, $createZipFile);
```

### How to build a custom browscap.ini

If you want to build a custom browscap file you may choose the file name and the fields which are included.

Note: It is not possible to build a custom browscap.ini file with the CLI command.

```php
$logger = new \Monolog\Logger('browscap'); // or maybe any other PSR-3 compatible Logger
// If using Monolog, you need specify a log handler, e.g. for STDOUT: $logger->pushHandler(new \Monolog\Handler\ErrorLogHandler());

$format = \Browscap\Formatter\FormatterInterface::TYPE_PHP; // you may choose the output format you want, the format must be already supported
$file   = null; // you may set a custom file name here
$fields = []; // choose the fields you want inside of your browscap file

$resourceFolder = 'resources/'; // please point to the resources directory inside the project
$buildFolder = ''; // choose the directory where the generated file should be written to

$writerCollection = (new \Browscap\Writer\Factory\CustomWriterFactory())->createCollection($logger, $buildFolder, $file, $fields, $format);

$dataCollectionFactory = new \Browscap\Data\Factory\DataCollectionFactory($logger);

$buildGenerator = new BuildGenerator(
    $resourceFolder,
    $buildFolder,
    $logger,
    $writerCollection,
    $dataCollectionFactory
);

$version       = ''; // version you want to be written into the generated file
$dateTime      = new \DateTimeImmutable(); // date you want to be written into the generated file
$createZipFile = false; // It is not possible yet to create a zipped version of a custom named browscap file

$buildGenerator->run($version, $dateTime, $createZipFile);
```

## Issues and feature requests

Please report issues and request new features for this fork at https://github.com/diablomedia/browscap/issues

### Contributing

For instructions on how to contribute see the [CONTRIBUTE.md](https://github.com/browscap/browscap/blob/master/CONTRIBUTING.md) file.

### License

See the [LICENSE](https://github.com/browscap/browscap/blob/master/LICENSE) file.
