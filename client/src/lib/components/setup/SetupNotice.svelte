<script lang="ts">
    /**
     * Dead end of the setup page, in place of its steps: the API could not be reached, so nothing can be set up and
     * the reader may try again, or the instance is set up already, so the page only says how to replace a lost
     * administrator API key and offers the way home.
     *
     * @author Claude
     */
    import { resolve } from "$app/paths";
    import * as m from "#lib/locales/messages.js";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import RavenNotice from "#lib/components/ui/RavenNotice.svelte";

    let { kind, onretry }: { kind: "unavailable" | "done"; onretry?: () => void } = $props();
</script>

{#snippet retry()}
    <Button class={GLOW_BUTTON} color="primary" size="lg" shadow onclick={onretry}>
        {m.common_retry()}
    </Button>

    <Button color="alternative" size="lg" href={resolve( "/" )}>
        {m.error_home()}
    </Button>
{/snippet}

{#if kind === "unavailable"}
    <RavenNotice keyword={m.error_keyword_generic()} title={m.setup_unavailable_title()} actions={retry}>
        {m.setup_unavailable_message()}
    </RavenNotice>
{:else}
    <RavenNotice keyword={m.setup_done_keyword()} title={m.setup_done_title()}>
        {m.setup_done_message()}
    </RavenNotice>
{/if}
