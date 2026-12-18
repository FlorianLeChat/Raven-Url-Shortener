<script lang="ts">
    /**
     * Notice shown above the addresses while the administrator has closed the creation of links on this instance.
     * The reader may still prepare their addresses: an administrator API key applied in the summary of the options
     * lifts the closure, and the notice goes away with it. It is neutral zinc, since amber is kept for secrets and red
     * for what the reader must fix.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { access } from "#lib/state/access.svelte.js";
</script>

{#if !access.canCreate}
    <Alert
        class="mb-5 flex items-start gap-3 border border-zinc-300 bg-zinc-50 text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
        role="status"
    >
        {#snippet icon()}
            <Icon name="lock" class="mt-0.5 size-4.5" />
        {/snippet}

        <P class="text-sm text-inherit dark:text-inherit">
            <strong class="block font-semibold">{m.addresses_closed_title()}</strong>
            {m.addresses_closed_text()}
        </P>
    </Alert>
{/if}
