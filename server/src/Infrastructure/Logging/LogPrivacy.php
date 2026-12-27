<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Doctrine\DBAL\Exception as DBALException;
use App\Domain\Instance\Entity\PrivacySettings;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Privacy settings the logs of a request follow, kept in its attributes: RequestLogSubscriber reads them once, when the
 *  request arrives, so writing a record never queries the database. A change applies from the next request.
 * A record written outside a request, by a console command or the worker, or before they are read, follows the
 *  protective defaults.
 *
 * @author Claude
 */
final readonly class LogPrivacy
{
    /**
     * Attribute of the request holding the settings.
     *
     * @author Claude
     */
    private const string ATTRIBUTE = '_log_privacy';

    public function __construct(private InstanceSettingsRepository $repository)
    {
    }

    /**
     * Reads the settings the logs of the request follow. While the database is down, they keep the protective defaults,
     *  and the request fails later, on its own query.
     *
     * @author Claude
     */
    public function read(Request $request): void
    {
        try {
            $request->attributes->set(self::ATTRIBUTE, $this->repository->get()->website->privacy);
        } catch (DBALException) {
            $request->attributes->remove(self::ATTRIBUTE);
        }
    }

    /**
     * Makes the logs of a sub-request follow the settings read for its main request.
     *
     * @author Claude
     */
    public static function copy(Request $from, Request $to): void
    {
        $to->attributes->set(self::ATTRIBUTE, $from->attributes->get(self::ATTRIBUTE));
    }

    /**
     * Settings the logs of the request follow, the protective defaults when none were read.
     *
     * @author Claude
     */
    public static function fromRequest(?Request $request): PrivacySettings
    {
        $settings = $request?->attributes->get(self::ATTRIBUTE);

        return $settings instanceof PrivacySettings ? $settings : new PrivacySettings();
    }

    /**
     * IP address of the client as the logs may hold it, anonymized unless the administrator wants it whole, null when
     *  the request comes from no address.
     *
     * @author Claude
     */
    public static function describeAddress(Request $request): ?string
    {
        $ipAddress = $request->getClientIp();

        if ($ipAddress === null || self::fromRequest($request)->fullIpAddresses) {
            return $ipAddress;
        }

        return IpUtils::anonymize($ipAddress);
    }
}
