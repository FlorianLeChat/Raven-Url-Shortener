import * as m from "#lib/locales/messages.js";
import type { InstanceFeatures } from "#lib/api/types.js";

/**
 * Feature of the instance the administrator opens or closes, with its title and the description of what it changes.
 *
 * @author Claude
 */
type Feature = { key: keyof InstanceFeatures; title: () => string; description: () => string };

/**
 * Features of a new instance: every one open.
 *
 * @author Claude
 */
export const DEFAULT_FEATURES: InstanceFeatures = { linkCreation: true, webhooks: true, mqtt: true, expiration: true };

/**
 * Features of the instance, in the order the setup page and the Settings tab of the administrator list them.
 *
 * @author Claude
 */
export const FEATURES: Feature[] = [
    { key: "linkCreation", title: m.manage_settings_creation, description: m.manage_settings_creation_description },
    { key: "expiration", title: m.manage_settings_expiration, description: m.manage_settings_expiration_description },
    { key: "webhooks", title: m.manage_settings_webhooks, description: m.manage_settings_webhooks_description },
    { key: "mqtt", title: m.manage_settings_mqtt, description: m.manage_settings_mqtt_description }
];
