<script lang="ts">
    /**
     * Index of the sections of the settings above their form, which is several screens long: each link brings its
     * section to the top and moves the focus to its title. The links scroll by script rather than by the address, since
     * the management page keeps its screens in the history of the browser and an anchor would add an entry of its own.
     *
     * @author Claude
     */
    import A from "flowbite-svelte/A.svelte";
    import * as m from "#lib/locales/messages.js";
    import { SETTINGS_SECTIONS } from "#lib/config/settings.js";

    /**
     * Shows a section and moves the focus to its title.
     *
     * @param id Identifier of the title of the section.
     * @author Claude
     */
    const jump = ( id: string ) => ( event: MouseEvent ): void =>
    {
        event.preventDefault();

        const title = document.getElementById( id );

        title?.scrollIntoView( { block: "start" } );
        title?.focus( { preventScroll: true } );
    };
</script>

<nav class="mb-4" aria-label={m.settings_index()}>
    <ul class="flex flex-wrap gap-x-4 text-sm">
        {#each Object.values( SETTINGS_SECTIONS ) as section ( section.id )}
            <li>
                <A class="inline-flex min-h-11 items-center sm:min-h-8" href={`#${ section.id }`} onclick={jump( section.id )}>
                    {section.title()}
                </A>
            </li>
        {/each}
    </ul>
</nav>
