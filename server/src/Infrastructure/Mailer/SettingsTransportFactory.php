<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use Symfony\Component\Mailer\Transport\Dsn;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mailer\Transport\TransportFactoryInterface;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;

/**
 * Builds the SettingsTransport for the `raven://` DSN of the mailer (see `config/packages/mailer.php`).
 *
 * @author Claude
 */
final readonly class SettingsTransportFactory implements TransportFactoryInterface
{
    /**
     * Scheme of the DSN of the mailer.
     *
     * @author Claude
     */
    public const string SCHEME = 'raven';

    /**
     * @param TransportFactoryInterface $smtpFactory Factory of the SMTP transports of the mailer
     *  (`mailer.transport_factory.smtp`).
     */
    public function __construct(
        private InstanceSettingsRepository $settings,
        private TransportFactoryInterface $smtpFactory
    ) {
    }

    /**
     * @throws UnsupportedSchemeException When the DSN is not a `raven://` one.
     *
     * @author Claude
     */
    public function create(Dsn $dsn): TransportInterface
    {
        if (!$this->supports($dsn)) {
            throw new UnsupportedSchemeException($dsn, self::SCHEME, [self::SCHEME]);
        }

        return new SettingsTransport($this->settings, $this->smtpFactory);
    }

    public function supports(Dsn $dsn): bool
    {
        return $dsn->getScheme() === self::SCHEME;
    }
}
