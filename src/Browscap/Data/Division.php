<?php

declare(strict_types=1);

namespace Browscap\Data;

/**
 * Represents a useragent division as defined in the resources/user-agents directory
 *
 * @phpstan-import-type UserAgentData from UserAgent
 * @phpstan-type DivisionData array{division: string, versions?: array<int, int|string>, platformVersions?: array<int, int|string>, deviceVersions?: array<int, int|string>, versionSet?: string, versionsMin?: int, versionsMax?: int, platformVersionSet?: string, platformVersionsMin?: int, platformVersionsMax?: int, sortIndex: positive-int, lite: bool, standard: bool, userAgents: array<int, UserAgentData>}
 */
class Division
{
    /** @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion */
    private string $name = '';

    /** @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion */
    private string $fileName = '';

    /** @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion */
    private int $sortIndex = 0;

    /** @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion */
    private bool $lite = false;

    /** @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion */
    private bool $standard = false;

    /**
     * @var array<int, int|string>
     * @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion
     */
    private array $versions = [];

    /**
     * @var array<int, int|string>
     * @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion
     */
    private array $platformVersions = [];

    /**
     * @var array<int, int|string>
     * @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion
     */
    private array $deviceVersions = [];

    /**
     * @var UserAgent[]
     * @phpcsSuppress SlevomatCodingStandard.Classes.RequireConstructorPropertyPromotion.RequiredConstructorPropertyPromotion
     */
    private array $userAgents = [];

    /**
     * @param UserAgent[]            $userAgents
     * @param array<int, int|string> $versions
     * @param array<int, int|string> $platformVersions
     * @param array<int, int|string> $deviceVersions
     *
     * @throws void
     */
    public function __construct(
        string $name,
        int $sortIndex,
        array $userAgents,
        bool $lite,
        bool $standard,
        array $versions,
        string $fileName,
        array $platformVersions = [],
        array $deviceVersions = [],
    ) {
        $this->name             = $name;
        $this->sortIndex        = $sortIndex;
        $this->userAgents       = $userAgents;
        $this->lite             = $lite;
        $this->standard         = $standard;
        $this->versions         = $versions;
        $this->platformVersions = $platformVersions;
        $this->deviceVersions   = $deviceVersions;
        $this->fileName         = $fileName;
    }

    /** @throws void */
    public function isLite(): bool
    {
        return $this->lite;
    }

    /** @throws void */
    public function isStandard(): bool
    {
        return $this->standard;
    }

    /** @throws void */
    public function getName(): string
    {
        return $this->name;
    }

    /** @throws void */
    public function getSortIndex(): int
    {
        return $this->sortIndex;
    }

    /**
     * @return array<UserAgent>
     *
     * @throws void
     */
    public function getUserAgents(): array
    {
        return $this->userAgents;
    }

    /**
     * @return array<int, int|string>
     *
     * @throws void
     */
    public function getVersions(): array
    {
        return $this->versions;
    }

    /** @return array<int, int|string> */
    public function getPlatformVersions(): array
    {
        return $this->platformVersions;
    }

    /** @return array<int, int|string> */
    public function getDeviceVersions(): array
    {
        return $this->deviceVersions;
    }

    /** @throws void */
    public function getFileName(): string|null
    {
        return $this->fileName;
    }
}
