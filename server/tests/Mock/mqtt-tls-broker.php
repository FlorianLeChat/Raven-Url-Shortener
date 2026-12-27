<?php

declare(strict_types=1);

/**
 * MQTT broker of PinnedMqttClientTest, run in its own process: it prints the port it listens on, on the loopback
 *  address, then accepts the TLS connections one after the other and acknowledges the MQTT connection of each.
 * Argument: path of the PEM file holding its certificate and its private key.
 *
 * @author Claude
 */
$context = stream_context_create(['ssl' => ['local_cert' => $argv[1]]]);
$server = stream_socket_server(
    'tls://127.0.0.1:0',
    $errorCode,
    $errorMessage,
    STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
    $context
);

echo substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1), PHP_EOL;

while (true) {
    $client = @stream_socket_accept($server, 30);

    if ($client === false) {
        continue;
    }

    fread($client, 1024);
    fwrite($client, "\x20\x02\x00\x00");
    fread($client, 1024);
    fclose($client);
}
