<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Messaging;

use PhpMqtt\Client\MqttClient;
use PHPUnit\Framework\TestCase;
use PhpMqtt\Client\ConnectionSettings;
use Symfony\Component\Process\Process;
use Symfony\Component\Filesystem\Filesystem;
use PhpMqtt\Client\Repositories\MemoryRepository;
use Symfony\Component\Process\PhpExecutableFinder;
use App\Infrastructure\Messaging\MqttClientFactory;
use PhpMqtt\Client\Exceptions\ConnectingToBrokerFailedException;

/**
 * Tests of PinnedMqttClient against a broker of the loopback address (see `tests/Mock/mqtt-tls-broker.php`), whose
 *  certificate names a host that does not resolve.
 *
 * @author Claude
 */
final class PinnedMqttClientTest extends TestCase
{
    /**
     * Host of the certificate: the reserved `.invalid` domain never resolves.
     */
    private const string HOST = 'broker.invalid';

    private string $configFile;

    private string $pemFile;

    private string $caFile;

    protected function setUp(): void
    {
        $filesystem = new Filesystem();
        $this->pemFile = $filesystem->tempnam(sys_get_temp_dir(), 'raven');
        $this->caFile = $filesystem->tempnam(sys_get_temp_dir(), 'raven');
        $this->configFile = $filesystem->tempnam(sys_get_temp_dir(), 'raven');

        $filesystem->dumpFile($this->configFile, "[req]\ndistinguished_name = name\n[name]\n");

        $options = ['config' => $this->configFile, 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($options);
        $request = openssl_csr_new(['commonName' => self::HOST], $key, $options);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 1, $options), $publicPart);
        openssl_pkey_export($key, $privatePart, null, $options);

        $filesystem->dumpFile($this->caFile, $publicPart);
        $filesystem->dumpFile($this->pemFile, $publicPart . $privatePart);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove([$this->pemFile, $this->caFile, $this->configFile]);
    }

    public function testConnect(): void
    {
        $broker = new Process([
            (string) new PhpExecutableFinder()->find(),
            dirname(__DIR__, 2) . '/Mock/mqtt-tls-broker.php',
            $this->pemFile
        ]);
        $broker->start();
        $broker->waitUntil(static fn (string $type, string $output): bool => str_contains($output, "\n"));

        $port = (int) $broker->getOutput();
        $factory = new MqttClientFactory();
        $repository = new MemoryRepository();
        $settings = new ConnectionSettings()
            ->setConnectTimeout(3)
            ->setSocketTimeout(3)
            ->setUseTls(true)
            ->setTlsCertificateAuthorityFile($this->caFile);

        try {
            $client = $factory->create(self::HOST, $port, $repository, '127.0.0.1');
            $client->connect($settings, true);

            self::assertTrue($client->isConnected());

            $client->publish('home/raven/ping', '{}', MqttClient::QOS_AT_LEAST_ONCE);

            self::assertSame(1, $repository->countPendingOutgoingMessages());

            $client->disconnect();

            $this->expectException(ConnectingToBrokerFailedException::class);

            $factory->create('other.invalid', $port, $repository, '127.0.0.1')->connect($settings, true);
        } finally {
            $broker->stop(0);
        }
    }

    public function testConnectToClosedPort(): void
    {
        $this->expectException(ConnectingToBrokerFailedException::class);
        $this->expectExceptionMessage('Socket error');

        new MqttClientFactory()
            ->create(self::HOST, 1, new MemoryRepository(), '::1')
            ->connect(new ConnectionSettings()->setConnectTimeout(1));
    }
}
