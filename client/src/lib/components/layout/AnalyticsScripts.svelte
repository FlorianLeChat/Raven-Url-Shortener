<script lang="ts">
    /**
     * Umami tracker, loaded only when the administrator turned the analytics on (read from `GET /v1/instance`, see
     * `access`), their address is an `http:` or `https:` one, and the visitor sends no opt-out signal that applies. The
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
     * the statistics never hold the slug or the UUID of a link, a password protected one included. A referrer from
     * another site keeps its origin only.
     *
     * The management and setup pages never carry the tracker, since they hold access keys and the administrator key. A
     * tracker runs until the document is loaded again, so the links leading there load it again once one started
     * (`tracker.hasStarted`), and so does this component for any other way in, such as the back button. The other way
     * round, no tracker starts on any page while the management page keeps a key in memory.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { page } from "$app/state";
    import { isHttpUrl } from "#lib/utils/url.js";
    import { access } from "#lib/state/access.svelte.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { tracker } from "#lib/state/tracker.svelte.js";

    const BEFORE_SEND_HOOK = "ravenAnalyticsBeforeSend";
    const REDIRECT_IDENTIFIER = /\/redirect\/[^/?#]+/;
    const REDIRECT_PATTERN = "/redirect/[identifier]";
    const TRAILING_SLASH = /\/$/;
    const PRIVATE_ROUTES = [ "/manage", "/setup" ];

    let optedOut = $state<boolean | null>( null );

    const analytics = $derived( access.analytics );
    const hasEndpoint = $derived( analytics !== null && isHttpUrl( analytics.endpoint ) );
    const honoursOptOut = $derived( analytics?.respectDnt === true && optedOut === true );
    const isPrivatePage = $derived( PRIVATE_ROUTES.includes( page.route.id ?? "" ) );
    const holdsKey = $derived( manager.role !== null );
    const canTrack = $derived(
        analytics?.enabled === true && hasEndpoint && optedOut !== null && !honoursOptOut && !isPrivatePage && !holdsKey
    );

    $effect( () =>
    {
        if ( canTrack )
        {
            tracker.hasStarted = true;
        }
        else if ( isPrivatePage && tracker.hasStarted )
        {
            window.location.reload();
        }
    } );

    /**
     * Reduces an address of another site to its origin, since its path and query may name the visitor or what they
     * read, and hides the identifier of a redirection page in an address of this site.
     *
     * @param address Address read from a payload.
     * @returns The masked address, or the address unchanged when it cannot be parsed.
     * @author Claude
     */
    const maskAddress = ( address: string ): string =>
    {
        if ( !URL.canParse( address ) )
        {
            return address.replace( REDIRECT_IDENTIFIER, REDIRECT_PATTERN );
        }

        const url = new URL( address );
        const isOtherSite = url.origin !== window.location.origin;

        return isOtherSite ? `${ url.origin }/` : address.replace( REDIRECT_IDENTIFIER, REDIRECT_PATTERN );
    };

    /**
     * Masks the addresses of a payload about to leave for Umami (see maskAddress()).
     *
     * @param _type Kind of payload (`event`, `identify`, `performance` or `error`), masked the same way.
     * @param payload Payload built by the tracker.
     * @returns The payload with its `url` and `referrer` masked.
     * @author Claude
     */
    const maskPayload = ( _type: string, payload: Record<string, unknown> ): Record<string, unknown> =>
    {
        const masked = { ...payload };

        for ( const field of [ "url", "referrer" ] )
        {
            const address = masked[ field ];

            if ( typeof address === "string" )
            {
                masked[ field ] = maskAddress( address );
            }
        }

        return masked;
    };

    /**
     * Tells whether the visitor sends Do Not Track or Global Privacy Control. The cast covers GPC, missing from the DOM
     * library of TypeScript.
     *
     * @returns `true` when the visitor asks not to be tracked.
     * @author Claude
     */
    const readOptOut = (): boolean =>
    {
        const privacyNavigator = navigator as Navigator & { globalPrivacyControl?: boolean };
        const dntRequested = [ "1", "yes" ].includes( privacyNavigator.doNotTrack ?? "" );
        const gpcRequested = privacyNavigator.globalPrivacyControl === true;

        return dntRequested || gpcRequested;
    };

    onMount( () =>
    {
        Object.assign( window, { [ BEFORE_SEND_HOOK ]: maskPayload } );

        optedOut = readOptOut();
    } );
</script>

<svelte:head>
    {#if analytics && canTrack}
        <script
            src={`${ analytics.endpoint.replace( TRAILING_SLASH, "" ) }/script.js`}
            defer
            data-errors="true"
            data-release={access.version}
            data-website-id={analytics.projectId}
            data-performance="true"
            data-environment={analytics.environment}
            data-do-not-track={analytics.respectDnt}
            data-exclude-hash="true"
            data-exclude-search="true"
            data-before-send={BEFORE_SEND_HOOK}
        ></script>
    {/if}
</svelte:head>
