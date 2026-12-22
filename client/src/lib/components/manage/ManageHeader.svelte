<script module lang="ts">
    let hasShownScreen = false;
</script>

<script lang="ts">
    /**
     * Title and lead of a screen of the management page. Signing in, opening a link or deleting it removes the button
     * that was pressed, which would leave the keyboard focus on the page itself: every screen but the one shown when
     * the page opens takes the focus on its title, announced by screen readers, and brings the page back to its top.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";

    let { title, lead, keyword }: { title: string; lead: string; keyword: string } = $props();

    const titleId = $props.id();

    onMount( () =>
    {
        if ( hasShownScreen )
        {
            window.scrollTo( { top: 0 } );
            document.getElementById( titleId )?.focus( { preventScroll: true } );
        }

        hasShownScreen = true;
    } );
</script>

<PageTitle id={titleId} {title} {keyword} tone="iris" focusable />

<P class="mt-2 max-w-reading text-zinc-600 dark:text-zinc-400">{lead}</P>
