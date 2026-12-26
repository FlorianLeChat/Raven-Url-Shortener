<script lang="ts">
    /**
     * Notice shown in the card of the addresses, under the paste field, while the administrator has closed the creation
     * of links on this instance. The API says so once the page is drawn, so on an empty list it takes the place and the
     * height of the raven, and the page does not move. It sits in a live region of the page that was there before it.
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

    let { class: className }: { class: string } = $props();
</script>

<Alert class={className} role={undefined}>
    <div class="flex items-start gap-3">
        <Icon name="lock" class="mt-0.5 size-4.5 shrink-0" />

        <P class="max-w-reading text-sm text-inherit dark:text-inherit">
            <strong class="block font-semibold">{m.addresses_closed_title()}</strong>
            {m.addresses_closed_text()}
        </P>
    </div>
</Alert>
