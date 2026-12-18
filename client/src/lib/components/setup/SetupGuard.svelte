<script lang="ts">
    /**
     * Sends the home page, the shortener and the management page of an instance not set up yet to the setup page,
     * once the API says so (the layout reads the instance on every page, see `access`): until its first administrator
     * API key exists, nobody could manage what the site would let visitors create. It renders nothing. The other pages
     * are left alone: a short link, a reminder or a report only exist once the instance is set up. An instance the API
     * could not be asked about stays where it is, since its pages say themselves what fails.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { redirectTo } from "#lib/utils/redirect.js";
    import { access } from "#lib/state/access.svelte.js";

    const GUARDED_ROUTES: ( string | null )[] = [ "/", "/shorten", "/manage" ];

    const isGuarded = $derived( GUARDED_ROUTES.includes( page.route.id ) );

    $effect( () =>
    {
        const needsSetup = isGuarded && access.initialized === false;

        if ( needsSetup )
        {
            void redirectTo( "/setup" );
        }
    } );
</script>
