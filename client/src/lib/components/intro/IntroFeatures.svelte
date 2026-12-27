<script lang="ts">
    /**
     * What the raven does for the reader, in six short facts held in one card divided by hairlines.
     *
     * The hairlines are the card's own background showing through a 1px gap, so they can light up: the pointer
     * drags a primary glow across them, written by `trackSpotlight` into the `--spot-x` and `--spot-y` properties
     * the `spotlight` utility of `app.css` reads. The cell under the pointer turns translucent, so the glow
     * shines through it as a selection, and its icon tile grows and glows. The cells rise one after the other when
     * the page opens, unless the reader asked to reduce motion. A touch screen has no pointer to follow and keeps the
     * plain hairlines. The privacy fact repeats what the administrator declares of the personal data, once the server
     * of the site answered, and no longer denies any tracking when its logs hold whole IP addresses or its analytics are on. The API fact
     * names the AI assistants while the instance is open to them, and leads to the answer of the help that connects one.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { resolve } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import A from "flowbite-svelte/A.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import type { IconName } from "#lib/config/icons.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { siteLegal } from "#lib/state/site-legal.svelte.js";

    const titleId = $props.id();

    const isTracking = $derived( siteLegal.privacy.fullIpAddresses || access.analytics?.enabled === true );

    const privacy = $derived( [
        isTracking ? m.home_feature_privacy_ads() : m.home_feature_privacy_description(),
        siteLegal.privacy.hostedInEurope ? m.privacy_declared_europe() : "",
        siteLegal.privacy.gdpr ? m.privacy_declared_gdpr() : ""
    ].filter( ( sentence ) => sentence !== "" ).join( " " ) );

    const features: { icon: IconName; title: string; description: string; link?: { path: string; label: string } }[] = $derived( [
        { icon: "lines", title: m.home_feature_batch_title(), description: m.home_feature_batch_description() },
        { icon: "lock", title: m.home_feature_options_title(), description: m.home_feature_options_description() },
        { icon: "eyeOff", title: m.home_feature_privacy_title(), description: privacy },
        { icon: "key", title: m.home_feature_account_title(), description: m.home_feature_account_description() },
        {
            icon: "code",
            title: access.features.mcp ? m.home_feature_mcp_title() : m.home_feature_api_title(),
            description: access.features.mcp ? m.home_feature_mcp_description() : m.home_feature_api_description(),
            link: access.features.mcp ? { path: resolve( "/help#assistant" ), label: m.home_feature_mcp_link() } : undefined
        },
        { icon: "flag", title: m.home_feature_reports_title(), description: m.home_feature_reports_description() }
    ] );

    /**
     * Moves the glow of the hairlines under the pointer.
     *
     * @param event Pointer move over the list of facts.
     * @author Claude
     */
    const trackSpotlight = ( event: PointerEvent & { currentTarget: HTMLUListElement } ): void =>
    {
        const bounds = event.currentTarget.getBoundingClientRect();

        event.currentTarget.style.setProperty( "--spot-x", `${ event.clientX - bounds.left }px` );
        event.currentTarget.style.setProperty( "--spot-y", `${ event.clientY - bounds.top }px` );
    };

    /**
     * Puts the glow out once the pointer leaves the list.
     *
     * @param event Pointer leaving the list of facts.
     * @author Claude
     */
    const hideSpotlight = ( event: PointerEvent & { currentTarget: HTMLUListElement } ): void =>
    {
        event.currentTarget.style.removeProperty( "--spot-x" );
        event.currentTarget.style.removeProperty( "--spot-y" );
    };

    onMount( () =>
    {
        void siteLegal.load();
    } );
</script>

<section class="mt-16" aria-labelledby={titleId}>
    <Heading
        class="text-2xl font-semibold tracking-tight text-balance text-zinc-950 dark:text-zinc-50"
        tag="h2"
        id={titleId}
    >
        {m.home_features_title()}
    </Heading>

    <ul
        class="spotlight mt-6 grid grid-cols-[minmax(0,1fr)] gap-px overflow-hidden rounded-xl border border-zinc-200 bg-zinc-200 shadow-xs sm:grid-cols-2 lg:grid-cols-3 dark:border-zinc-800 dark:bg-zinc-800"
        onpointermove={trackSpotlight}
        onpointerleave={hideSpotlight}
    >
        {#each features as feature, index ( feature.icon )}
            <li
                class="group bg-white p-5 transition-colors duration-300 hover:bg-white/85 motion-safe:animate-rise dark:bg-zinc-900 dark:hover:bg-zinc-900/80"
                style:animation-delay={`${ 120 + index * 70 }ms`}
            >
                <Heading class="flex items-center gap-3 text-base font-medium text-zinc-950 dark:text-zinc-50" tag="h3">
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary-50 text-primary-700 transition-[box-shadow,scale] duration-300 ease-rise group-hover:shadow-md group-hover:shadow-primary-500/30 motion-safe:group-hover:scale-110 dark:bg-primary-950 dark:text-primary-400 dark:group-hover:shadow-primary-500/25"
                    >
                        <Icon name={feature.icon} class="size-5" />
                    </span>

                    {feature.title}
                </Heading>

                <P class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">{feature.description}</P>

                {#if feature.link}
                    <A class="mt-2 py-0.5 text-sm font-medium text-primary-700 max-sm:min-h-11 dark:text-primary-400" href={feature.link.path}>
                        {feature.link.label}
                    </A>
                {/if}
            </li>
        {/each}
    </ul>
</section>
