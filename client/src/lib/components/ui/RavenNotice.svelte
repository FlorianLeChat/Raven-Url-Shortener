<script lang="ts">
    /**
     * Notice of a dead end, as on Pericles Initiative: a title opened by a rose keyword, one line saying what happened
     * and the ways out, home first unless the caller gives its own. It is the body of the error page and of a short
     * link that cannot be followed. The raven of the header stands beside the text and tilts its head once as the
     * notice opens, unless the reader asked to reduce motion.
     *
     * @author Claude
     */
    import type { Snippet } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import { asset, resolve } from "$app/paths";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";

    let {
        keyword,
        title,
        children,
        actions
    }: { keyword: string; title: string; children: Snippet; actions?: Snippet } = $props();
</script>

<section class="grid items-center gap-8 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-16">
    <div>
        <PageTitle class="text-4xl sm:text-5xl" {keyword} tone="rose" {title} />

        <P class="mt-4 max-w-prose text-lg text-zinc-600 dark:text-zinc-400">
            {@render children()}
        </P>

        <div class="mt-8 flex flex-wrap gap-3 max-sm:flex-col">
            {#if actions}
                {@render actions()}
            {:else}
                <Button class={GLOW_BUTTON} color="primary" size="lg" shadow href={resolve( "/" )}>
                    {m.error_home()}
                </Button>

                <Button class="gap-2" color="alternative" size="lg" href={resolve( "/shorten" )}>
                    {m.header_shorten()}
                    <Icon name="forward" />
                </Button>
            {/if}
        </div>
    </div>

    <img
        class="order-first size-20 rounded-2xl motion-safe:animate-peek sm:order-none sm:size-32"
        src={asset( "assets/images/raven.png" )}
        alt=""
        width="128"
        height="128"
    />
</section>
