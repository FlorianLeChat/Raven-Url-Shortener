<script lang="ts">
    /**
     * Notice of the link deleted last, shown on the screen the reader lands on once it is gone: the sign-in of the
     * creator or the search of the administrator. The screen changes under the reader, so the outcome takes a
     * Flowbite alert in the primary tints of the raven's advice rather than a line they could miss. It is a status:
     * screen readers announce it without interrupting the title that takes the focus.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";

    let { slug }: { slug: string } = $props();
</script>

<Alert
    class="flex items-start gap-3 border border-primary-200 bg-primary-50 text-primary-900 dark:border-primary-900 dark:bg-primary-950/40 dark:text-primary-100"
    role="status"
>
    {#snippet icon()}
        <Icon name="check" class="mt-0.5 size-4.5 shrink-0" />
    {/snippet}

    <P class="text-sm text-inherit dark:text-inherit">
        <strong class="block font-semibold">{m.manage_deleted_title()}</strong>
        {m.manage_deleted( { slug } )}
    </P>
</Alert>
