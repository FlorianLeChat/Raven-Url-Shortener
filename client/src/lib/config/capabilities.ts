import * as m from "#lib/locales/messages.js";

/**
 * Capability an access key may grant, as the API names it, with its label and what it lets the holder do.
 *
 * @author Claude
 */
type Capability = { value: string; label: () => string; description: () => string };

/**
 * Capabilities of an access key, in the order the Keys tab of the administrator lists them, the administrator one
 * first since it covers all the others.
 *
 * @author Claude
 */
export const CAPABILITIES: Capability[] = [
    { value: "admin", label: m.keys_capability_admin, description: m.keys_capability_admin_help },
    { value: "private_api", label: m.keys_capability_private_api, description: m.keys_capability_private_api_help },
    { value: "trusted_links", label: m.keys_capability_trusted_links, description: m.keys_capability_trusted_links_help },
    { value: "reserved_slugs", label: m.keys_capability_reserved_slugs, description: m.keys_capability_reserved_slugs_help },
    {
        value: "unreachable_urls",
        label: m.keys_capability_unreachable_urls,
        description: m.keys_capability_unreachable_urls_help
    },
    { value: "captcha_bypass", label: m.keys_capability_captcha_bypass, description: m.keys_capability_captcha_bypass_help },
    {
        value: "rate_limit_bypass",
        label: m.keys_capability_rate_limit_bypass,
        description: m.keys_capability_rate_limit_bypass_help
    }
];

/**
 * Capability of the administrators, which covers all the others.
 *
 * @author Claude
 */
export const ADMIN_CAPABILITY = "admin";

/**
 * Label of a capability, or its raw name when the API sends one the site does not know yet.
 *
 * @param value Name of the capability, as the API sends it.
 * @author Claude
 */
export const capabilityLabel = ( value: string ): string =>
    CAPABILITIES.find( ( capability ) => capability.value === value )?.label() ?? value;
