<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Exception\TooManyOutboundChecks;

/**
 * Limits the requests each client makes the API send to addresses of their choice, refused links included, so nobody
 *  uses it as a relay against another server nor tries passwords on an MQTT broker through it.
 *
 * @author Claude
 */
interface OutboundCheckLimiter
{
    /**
     * Counts the check of a target URL against the client of the request, before it is sent.
     * @throws TooManyOutboundChecks When the client has none left, with the seconds until the next one.
     *
     * @author Claude
     */
    public function consumeUrl(): void;

    /**
     * Counts the verification of a webhook or an MQTT broker against the client of the request, before it is sent.
     * @throws TooManyOutboundChecks When the client has none left, with the seconds until the next one.
     *
     * @author Claude
     */
    public function consumeDestination(): void;

    /**
     * Counts the DNS lookup of the domain of an email address against the client of the request, before it is sent,
     *  with the webhooks and the MQTT brokers. The administrator and the console are not counted.
     * @throws TooManyOutboundChecks When the client has none left, with the seconds until the next one.
     *
     * @author Claude
     */
    public function consumeEmailDomain(): void;
}
