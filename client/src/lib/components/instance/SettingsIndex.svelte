<script lang="ts">
    /**
     * Index of the settings, beside their form when the page is wide enough and above it otherwise: a search over every
     * section, then its sections, of which the form shows one at a time, on several lines when the row is too narrow;
     * the features come first where the form holds them. On a phone the sections are a list to choose from, beside the
     * search, so the settings start on the first screen. A section holding a field to fix says so. The entries are links to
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

    let {
        query = $bindable(),
        hasFeatures = false,
        current,
        refused,
        onselect
    }: {
        query: string;
        hasFeatures?: boolean;
        current: string | null;
        refused: string[];
        onselect: ( id: string ) => void;
    } = $props();

    const searchId = $props.id();
    const sectionId = `${ searchId }-section`;
    const sections = $derived( Object.values( SETTINGS_SECTIONS ).filter( ( { id } ) => hasFeatures || id !== SETTINGS_SECTIONS.features.id ) );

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

<div class="grid grid-cols-[repeat(auto-fit,minmax(min(10rem,100%),1fr))] content-start gap-3 sm:grid-cols-[minmax(0,1fr)] @3xl:sticky @3xl:top-20 @3xl:self-start">
    <div role="search">
        <Label class="mb-1.5" for={searchId}>{m.settings_search()}</Label>

        <Input id={searchId} type="search" bind:value={query} placeholder={m.settings_search_placeholder()} autocomplete="off" />
    </div>

    <div class="sm:hidden">
        <Label class="mb-1.5" for={sectionId}>{m.settings_section()}</Label>

        <Select
            id={sectionId}
            items={sections.map( ( { id, title } ) => ( {
                value: id,
                name: refused.includes( id ) ? m.settings_section_to_fix( { title: title() } ) : title()
            } ) )}
            placeholder={m.settings_section_found()}
            value={current ?? ""}
            onchange={( event ) => onselect( event.currentTarget.value )}
        />
    </div>

    <nav class="max-sm:hidden" aria-label={m.settings_index()}>
        <ul class="flex flex-wrap gap-1 text-sm @3xl:grid">
            {#each sections as section ( section.id )}
                {@const isCurrent = section.id === current}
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
                        {/if}
                    </a>
                </li>
            {/each}
        </ul>
    </nav>
</div>
