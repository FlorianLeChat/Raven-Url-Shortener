<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Contracts\Repository;
use PhpMqtt\Client\Exceptions\ProtocolNotSupportedException;
use PhpMqtt\Client\Exceptions\ConnectingToBrokerFailedException;

/**
 * MQTT client of the broker of a link, connected over TLS to an address already checked (see PublicHostChecker) instead
 *  of resolving the host again. The certificate of the broker is still verified against its host name.
 * Of the settings of the connection, it opens the socket with the timeouts and the certificate authority file: it never
 *  connects without TLS nor skips the verification of the certificate.
 *
 * @author Claude
 */
final class PinnedMqttClient extends MqttClient
{
    /**
     * Settings of the connection being opened, which the library keeps to itself.
     *
     * @author Claude
     */
    private ConnectionSettings $connectionSettings;

    /**
     * @param string $host Host name of the broker, expected in its certificate.
     * @param Repository $repository Where the client keeps the messages the broker has not acknowledged yet.
     * @param string $address IPv4 or IPv6 address to connect to.
     * @throws ProtocolNotSupportedException
     *
     * @author Claude
     */
    public function __construct(string $host, int $port, Repository $repository, private readonly string $address)
    {
        parent::__construct($host, $port, repository: $repository);

        $this->connectionSettings = new ConnectionSettings();
    }

    /**
     * Keeps the settings for establishSocketConnection(), then connects.
     *
     * @author Claude
     */
    public function connect(?ConnectionSettings $settings = null, bool $useCleanSession = false): void
    {
        $this->connectionSettings = $settings ?? $this->connectionSettings;

        parent::connect($this->connectionSettings, $useCleanSession);
    }

    /**
     * Opens the TLS connection to the address, within the timeout of the connection. PHP also reports a failure as a
     *  warning, silenced here since the exception tells it.
     * @throws ConnectingToBrokerFailedException When the broker cannot be reached or its certificate is refused.
     *
     * @author Claude
     */
    protected function establishSocketConnection(): void
    {
        $caFile = $this->connectionSettings->getTlsCertificateAuthorityFile();
        $context = stream_context_create(['ssl' => [
            'peer_name' => $this->getHost(),
            'verify_peer' => true,
            'verify_peer_name' => true
        ] + ($caFile !== null ? ['cafile' => $caFile] : [])]);

        $address = str_contains($this->address, ':') ? '[' . $this->address . ']' : $this->address;
        set_error_handler(static fn (): bool => true);

        try {
            $socket = stream_socket_client(
                sprintf('tls://%s:%d', $address, $this->getPort()),
                $errorCode,
                $errorMessage,
                $this->connectionSettings->getConnectTimeout(),
                STREAM_CLIENT_CONNECT,
                $context
            );
        } finally {
            restore_error_handler();
        }

        if ($socket === false) {
            throw new ConnectingToBrokerFailedException(
                ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_SOCKET_ERROR,
                sprintf('Socket error [%d]: %s', $errorCode, $errorMessage),
                (string) $errorCode,
                $errorMessage
            );
        }

        stream_set_timeout($socket, $this->connectionSettings->getSocketTimeout());
        stream_set_blocking($socket, false);

        $this->socket = $socket;
    }
}
