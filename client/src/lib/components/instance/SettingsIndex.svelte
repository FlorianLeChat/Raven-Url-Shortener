<script lang="ts">
    /**
     * Index of the settings, beside their form when the page is wide enough and above it otherwise: a search over every
     * section, then its sections, of which the form shows one at a time, on several lines when the row is too narrow;
     * the features come first where the form holds them. On a phone the sections are a list to choose from, which
     * sticks under the header, so another section is one tap away down a long one. A section holding a field to fix, or
     * changes to save, says so. The entries are links to
     * the title of their section, but a script opens it: the management page keeps its screens in the history of the
     * browser, and an anchor would add an entry of its own.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Select from "flowbite-svelte/Select.svelte";
    import { SETTINGS_SECTIONS } from "#lib/config/settings.js";
    import ChangeMark from "#lib/components/ui/ChangeMark.svelte";

    let {
        query = $bindable(),
        hasFeatures = false,
        current,
        refused,
        changed = [],
        onselect
    }: {
        query: string;
        hasFeatures?: boolean;
        current: string | null;
        refused: string[];
        changed?: string[];
        onselect: ( id: string ) => void;
    } = $props();

    const searchId = $props.id();
    const sectionId = `${ searchId }-section`;
    const sections = $derived( Object.values( SETTINGS_SECTIONS ).filter( ( { id } ) => hasFeatures || id !== SETTINGS_SECTIONS.features.id ) );

    /**
     * Names a section in the list of a phone, with what waits in it.
     *
     * @param section Section of the form.
     * @author Claude
     */
    const describe = ( { id, title }: { id: string; title: () => string } ): string =>
    {
        if ( refused.includes( id ) )
        {
            return m.settings_section_to_fix( { title: title() } );
        }

        return changed.includes( id ) ? m.settings_section_edited( { title: title() } ) : title();
    };

    /**
     * Opens a section.
     *
     * @param id Identifier of the title of the section.
     * @author Claude
     */
    const open = ( id: string ) => ( event: MouseEvent ): void =>
    {
        event.preventDefault();
        onselect( id );
    };
</script>

<div class="gap-3 max-sm:contents sm:grid sm:grid-cols-[minmax(0,1fr)] sm:content-start @3xl:sticky @3xl:top-20 @3xl:self-start">
    <div role="search">
        <Label class="mb-1.5" for={searchId}>{m.settings_search()}</Label>

        <Input id={searchId} type="search" bind:value={query} placeholder={m.settings_search_placeholder()} autocomplete="off" />
    </div>

    <div class="sticky top-14 z-10 -mx-4 -my-2 flex flex-wrap items-center gap-x-3 gap-y-1 bg-white px-4 py-2 *:last:min-w-0 *:last:flex-1 *:last:basis-40 sm:hidden dark:bg-zinc-950">
        <Label class="shrink-0" for={sectionId}>{m.settings_section()}</Label>

        <Select
            id={sectionId}
            items={sections.map( ( section ) => ( { value: section.id, name: describe( section ) } ) )}
            placeholder={m.settings_section_found()}
            value={current ?? ""}
            onchange={( event ) => onselect( event.currentTarget.value )}
        />
    </div>

    <nav class="max-sm:hidden" aria-label={m.settings_index()}>
        <ul class="flex flex-wrap gap-1 text-sm @3xl:grid">
            {#each sections as section ( section.id )}
                {const isCurrent = $derived( section.id === current );}
                <li>
                    <a
                        class={[
                            "flex min-h-11 items-center justify-between gap-2 rounded-lg px-3 whitespace-nowrap transition-colors duration-150 sm:min-h-9",
                            isCurrent
                                ? "bg-zinc-100 font-medium text-zinc-950 dark:bg-zinc-800 dark:text-zinc-50"
                                : "text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-zinc-50"
                        ]}
                        href={`#${ section.id }`}
                        data-entry
                        aria-current={isCurrent ? "true" : undefined}
                        onclick={open( section.id )}
                    >
                        {section.title()}

                        {#if refused.includes( section.id )}
                            <span class="text-red-700 dark:text-red-400">
                                <Icon name="error" class="size-3.5" />
                                <span class="sr-only">{m.settings_section_refused()}</span>
                            </span>
                        {:else if changed.includes( section.id )}
                            <ChangeMark />
                        {/if}
                    </a>
                </li>
            {/each}
        </ul>
    </nav>
</div>
