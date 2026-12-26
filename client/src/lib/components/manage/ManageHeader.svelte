<script module lang="ts">
    let hasShownScreen = false;
</script>

<script lang="ts">
    /**
     * Title of a screen, on every screen of the management page. A title breaks inside a
     * word only when it names a slug (`namesSlug`), which may hold no space. Signing in, opening a link or deleting it
     * removes the button that was pressed, which would leave the keyboard focus on the page itself: every screen but
     * the one shown when the page opens takes the focus on its title, announced by screen readers, and brings the page
     * back to its top.
     *
     * @author Claude
     */
    import { onMount } from "svelte";

    import PageTitle from "#lib/components/ui/PageTitle.svelte";

    let { title, keyword, namesSlug = false }: { title: string; keyword: string; namesSlug?: boolean } = $props();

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

<PageTitle id={titleId} {title} {keyword} tone="iris" class={namesSlug ? "wrap-anywhere" : undefined} focusable />
