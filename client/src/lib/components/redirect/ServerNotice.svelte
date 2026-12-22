<script lang="ts">
    /**
     * Warning that a short link is kept on another server than the one of this site: whoever runs that server decides
     * what it answers, and the publisher of the site can neither check nor close the link.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";

    let { name }: { name: string } = $props();
</script>

<Alert
    class="mt-6 flex max-w-3xl items-start gap-3 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
    role="note"
>
    {#snippet icon()}
        <Icon name="server" class="mt-0.5 size-4.5" />
    {/snippet}

    <P class="min-w-0 text-sm text-inherit dark:text-inherit">
        {m.redirect_server_notice()}
        <span class="block font-mono font-medium wrap-anywhere">{name}</span>
    </P>
</Alert>
