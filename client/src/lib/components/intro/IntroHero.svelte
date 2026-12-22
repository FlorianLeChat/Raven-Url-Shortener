<script lang="ts">
    /**
     * Opening of the home page: what the service is, the way into the shortener and a picture of the links it hands
     * out, beside them from 1024px and below them on smaller screens. The title, the lead and the button rise one after
     * the other as the page opens. From 1024px the preview floats on a soft primary glow, left out on smaller screens
     * where its blur would widen the page. The arrow of the button leans forward on hover. A reader who asked to
     * reduce motion sees them in place. While the administrator has closed the creation of links, a line under the
     * button says so before the reader goes and types their addresses.
     *
     * @author Claude
     */
    import { resolve } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import IntroPreview from "./IntroPreview.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { access } from "#lib/state/access.svelte.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";

    const titleId = $props.id();
</script>

<section class="grid items-center gap-10 lg:grid-cols-[minmax(0,1fr)_25rem] lg:gap-16" aria-labelledby={titleId}>
    <div>
        <PageTitle
            class="text-4xl motion-safe:animate-rise sm:text-5xl"
            id={titleId}
            keyword={m.home_title_keyword()}
            tone="sunrise"
            title={m.home_title()}
        />

        <P class="mt-4 max-w-reading text-lg text-zinc-600 motion-safe:animate-rise dark:text-zinc-400" style="animation-delay: 90ms">
            {m.home_lead()}
        </P>

        <div class="mt-8 motion-safe:animate-rise" style:animation-delay="180ms">
            <Button class={`group gap-2 ${ GLOW_BUTTON }`} color="primary" size="lg" shadow href={resolve( "/shorten" )}>
                {m.home_start()}
                <Icon name="forward" class="size-4 transition-transform duration-200 motion-safe:group-hover:translate-x-1" />
            </Button>

            <div role="status">
                {#if !access.canCreate}
                    <P class="mt-3 flex max-w-reading items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                        <Icon name="lock" class="mt-0.75 size-3.5 shrink-0" />
                        {m.home_closed()}
                    </P>
                {/if}
            </div>
        </div>
    </div>

    <div class="relative isolate">
        <div class="absolute -inset-8 -z-10 hidden rounded-full bg-primary-500/15 blur-3xl lg:block dark:bg-primary-500/10"></div>

        <IntroPreview />
    </div>
</section>
