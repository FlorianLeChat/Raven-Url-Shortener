<script lang="ts">
    /**
     * Title and description of a page, repeated in the Open Graph and Twitter tags so a link to it shared on a
     * social network or in a chat shows them. The tags every page shares (site name, image, author, theme
     * colour) live in `app.html`, and the icons in the root layout. Crawlers read the prerendered page, which
     * carries the base locale.
     *
     * `app.html` declares no title and no description: its head comes before `%sveltekit.head%`, so a static
     * one would win over the page. A page without a description, or with a blank one, gets the description of
     * the site rather than an empty tag.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";

    let { title, description }: { title: string; description?: string } = $props();

    const summary = $derived( description?.trim() || m.home_description() );
</script>

<svelte:head>
    <title>{title}</title>

    <meta name="description" content={summary} />

    <meta property="og:title" content={title} />
    <meta property="og:description" content={summary} />

    <meta name="twitter:title" content={title} />
    <meta name="twitter:description" content={summary} />
</svelte:head>
