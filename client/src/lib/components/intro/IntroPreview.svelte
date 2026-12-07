<script lang="ts">
    /**
     * Picture of the results step beside the introduction: three made-up links as the shortener lists them.
     * It only illustrates the lead next to it, so it is hidden from assistive technologies and holds no
     * control. The short link prefix depends on the host serving the site, so it is read once mounted. Its rows rise
     * one after the other when the page opens, as the results arrive in the shortener, unless the reader asked the
     * system to reduce motion.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import Card from "flowbite-svelte/Card.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import { formatNumber } from "#lib/utils/format.js";
    import { shortUrlPrefix } from "#lib/utils/links.js";

    let prefix = $state( "/redirect/" );

    const links = $derived( [
        {
            slug: "europe",
            url: "https://www.example.org/blog/2026/12/moving-our-servers-to-europe",
            fact: m.results_fact_password()
        },
        {
            slug: "api-docs",
            url: "https://docs.example.org/api/v1/reference/links#create",
            fact: m.results_fact_visits( { visits: formatNumber( 12 ), max: formatNumber( 100 ) } )
        },
        {
            slug: "k3x9qa",
            url: "https://shop.example.org/catalog?category=books&sort=new",
            fact: m.results_fact_none()
        }
    ] );

    onMount( () =>
    {
        prefix = shortUrlPrefix();
    } );
</script>

<Card
    class="block rounded-xl border-zinc-200 dark:border-zinc-800 dark:bg-zinc-900"
    size="xl"
    shadow="xs"
    aria-hidden="true"
    inert
>
    <p class="border-b border-zinc-200 px-4 py-3 font-semibold dark:border-zinc-800">{m.results_title()}</p>

    <ul>
        {#each links as link, index ( link.slug )}
            <li
                class="grid grid-cols-1 gap-1.5 border-b border-zinc-200 px-4 py-3 last:border-b-0 motion-safe:animate-rise dark:border-zinc-800"
                style:animation-delay={`${ 200 + index * 140 }ms`}
            >
                <span class="truncate font-mono text-sm font-medium text-primary-700 dark:text-primary-400">
                    <span class="text-zinc-600 dark:text-zinc-400">{prefix}</span>{link.slug}
                </span>

                <div class="flex items-center justify-between gap-3">
                    <span class="min-w-0 truncate text-sm text-zinc-600 dark:text-zinc-400">{link.url}</span>

                    <Badge class="shrink-0" color="gray" rounded>{link.fact}</Badge>
                </div>
            </li>
        {/each}
    </ul>
</Card>
