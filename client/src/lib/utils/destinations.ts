import type { WebhookFormat } from "#lib/api/types.js";
import { findWebhookService } from "#lib/config/webhooks.js";

/**
 * Address of an MQTT broker the API accepts: it only publishes over TLS.
 *
 * @author Claude
 */
const MQTTS_PATTERN = /^mqtts:\/\/\S+$/i;

/**
 * Finds what the API would refuse in the address of a webhook: only HTTPS is accepted, at the service chosen.
 *
 * @param format Service the webhook belongs to.
 * @param url Address typed.
 * @returns The problem, or `null` when the address is fine.
 * @author Claude
 */
export const findWebhookProblem = ( format: WebhookFormat, url: string ): "https" | "service" | null =>
{
    const address = url.trim();

    if ( findWebhookService( format ).pattern.test( address ) )
    {
        return null;
    }

    return findWebhookService( "generic" ).pattern.test( address ) ? "service" : "https";
};

/**
 * Finds what the API would refuse in an MQTT broker: it needs a `mqtts://` address and a topic.
 *
 * @param url Address typed.
 * @param topic Topic typed.
 * @returns The problem, or `null` when both are fine.
 * @author Claude
 */
export const findMqttProblem = ( url: string, topic: string ): "url" | "topic" | null =>
{
    if ( !MQTTS_PATTERN.test( url.trim() ) )
    {
        return "url";
    }

    return topic.trim() === "" ? "topic" : null;
};
