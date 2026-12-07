<script lang="ts">
    /**
     * Umami tracker, loaded only when the build enables it and the visitor sends no opt-out signal that applies. The
     * tracker ignores Global Privacy Control, so honouring Do Not Track or GPC means never loading it. The signals are
     * read in `onMount`, since the prerender cannot read the preference of the browser: the prerendered page never
     * carries the script. Hashes and query strings stay out of the recorded addresses.
     *
     * The session recorder of Umami is left out: the site navigates on the client, so a recorder loaded on any page
     * keeps running on the shortener and the redirection page, whose fields hold passwords, API keys and email
     * addresses.
     *
     * Every payload passes through a hook named by `data-before-send`, which Umami looks up on `window`: it puts
     * the route pattern in place of the identifier of a redirection page, in the page address and in the referrer, so
     * the statistics never hold the slug or the UUID of a link, a password protected one included.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import {
        PUBLIC_VERSION,
        PUBLIC_ANALYTICS_ENABLED,
        PUBLIC_ANALYTICS_ENDPOINT,
        PUBLIC_ANALYTICS_PROJECT_ID,
        PUBLIC_ANALYTICS_RESPECT_DNT,
        PUBLIC_ANALYTICS_ENVIRONMENT
    } from "$app/env/public";

    const BEFORE_SEND_HOOK = "ravenAnalyticsBeforeSend";
    const REDIRECT_IDENTIFIER = /\/redirect\/[^/?#]+/;
    const REDIRECT_PATTERN = "/redirect/[identifier]";

    let canTrack = $state( false );

    /**
     * Hides the identifier of a redirection page in the addresses of a payload about to leave for Umami.
     *
     * @param _type Kind of payload (`event`, `identify`, `performance` or `error`), masked the same way.
     * @param payload Payload built by the tracker.
     * @returns The payload with its `url` and `referrer` stripped of the identifier.
     * @author Claude
     */
    const hideLinkIdentifier = ( _type: string, payload: Record<string, unknown> ): Record<string, unknown> =>
    {
        const masked = { ...payload };

        for ( const field of [ "url", "referrer" ] )
        {
            const address = masked[ field ];

            if ( typeof address === "string" )
            {
                masked[ field ] = address.replace( REDIRECT_IDENTIFIER, REDIRECT_PATTERN );
            }
        }

        return masked;
    };

    /**
     * Tells whether the analytics script may load for this visitor. The cast covers GPC, missing from the DOM
     * library of TypeScript.
     *
     * @returns `true` when the visitor sends no opt-out signal that applies.
     * @author Claude
     */
    const isTrackingAllowed = (): boolean =>
    {
        const privacyNavigator = navigator as Navigator & { globalPrivacyControl?: boolean };
        const dntRequested = [ "1", "yes" ].includes( privacyNavigator.doNotTrack ?? "" );
        const gpcRequested = privacyNavigator.globalPrivacyControl === true;
        const optedOut = dntRequested || gpcRequested;

        return !( PUBLIC_ANALYTICS_RESPECT_DNT && optedOut );
    };

    onMount( () =>
    {
        Object.assign( window, { [ BEFORE_SEND_HOOK ]: hideLinkIdentifier } );

        canTrack = isTrackingAllowed();
    } );
</script>

<svelte:head>
    {#if PUBLIC_ANALYTICS_ENABLED && canTrack}
        <script
            src={PUBLIC_ANALYTICS_ENDPOINT + "/script.js"}
            defer
            data-errors="true"
            data-release={PUBLIC_VERSION}
            data-website-id={PUBLIC_ANALYTICS_PROJECT_ID}
            data-performance="true"
            data-environment={PUBLIC_ANALYTICS_ENVIRONMENT}
            data-do-not-track={PUBLIC_ANALYTICS_RESPECT_DNT}
            data-exclude-hash="true"
            data-exclude-search="true"
            data-before-send={BEFORE_SEND_HOOK}
        ></script>
    {/if}
</svelte:head>
