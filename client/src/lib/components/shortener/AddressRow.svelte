<script lang="ts">
    /**
     * One address of the first step: the long address, the optional custom slug after the short link prefix and its
     * remove button. An address typed without its scheme gets `https://` once the reader leaves it. A problem of the
     * address shows once the reader leaves the field, or once they tried to continue, as a red tint and a message under
     * the row: an address half typed is no mistake yet. A shown problem then follows what they type, so it goes as soon
     * as it is fixed. The address and the slug each say their own problem, so both can be fixed in one go. Below the `lg` breakpoint the header of
     * the columns is gone, so each field has its label: the address takes the first line, and the slug shares the second
     * with the remove button. Below 640px the prefix drops
     * the host and keeps its path, which tells the slug where it goes, so the slug field keeps room to be typed in.
     * Half a second after the reader stops typing a custom slug, the API is asked whether another link holds it; a
     * taken slug shows as a problem of the row. An address already in a row above says so without blocking the way: two
     * links may lead to the same page.
     *
     * @author Claude
     */
    import { onDestroy } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { completeScheme } from "#lib/utils/url.js";
    import InputAddon from "flowbite-svelte/InputAddon.svelte";
    import { ADDRESS_PROBLEMS } from "#lib/config/shortener.js";
    import ButtonGroup from "flowbite-svelte/ButtonGroup.svelte";
    import { shortener, type RowProblem, type AddressRow } from "#lib/state/shortener.svelte.js";

    let {
        row = $bindable(),
        position,
        prefix,
        revealed,
        onremove
    }: { row: AddressRow; position: number; prefix: string; revealed: boolean; onremove: () => void } = $props();

    const isPrefilled = (): boolean => row.url.trim() !== "";

    let hasLeft = $state( isPrefilled() );

    const twin = $derived( hasLeft ? shortener.findTwin( row ) : null );
    const urlProblem = $derived( revealed || ( hasLeft && row.url.trim() !== "" ) ? shortener.urlProblem( row ) : null );
    const slugProblem = $derived( shortener.slugProblem( row ) );
    const hasProblem = $derived( urlProblem !== null || slugProblem !== null );
    const prefixPath = $derived( prefix.slice( prefix.indexOf( "/" ) ) );
    const urlProblemId = `address-problem-${ row.id }`;
    const slugProblemId = `address-slug-problem-${ row.id }`;
    const urlId = `address-url-${ row.id }`;
    const slugId = `address-slug-${ row.id }`;

    let slugTimer: ReturnType<typeof setTimeout> | undefined;

    /**
     * Checks the slug once the reader stops typing for half a second, so a word typed letter by letter sends one
     * request.
     *
     * @author Claude
     */
    const scheduleSlugCheck = (): void =>
    {
        clearTimeout( slugTimer );
        slugTimer = setTimeout( () => void shortener.checkSlug( row.id ), 500 );
    };

    onDestroy( () => clearTimeout( slugTimer ) );
</script>

{#snippet problemLine( id: string, problem: RowProblem )}
    <P class="col-span-2 flex items-start gap-1.5 text-sm text-red-700 lg:col-span-3 dark:text-red-400" {id}>
        <Icon name="error" class="mt-0.75 size-3.5 shrink-0" />
        {ADDRESS_PROBLEMS[ problem ]()}
    </P>
{/snippet}

<li
    class={[
        "grid grid-cols-[minmax(0,1fr)_2.75rem] gap-3 border-b border-zinc-200 px-4 py-3 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)_2.25rem] dark:border-zinc-800",
        hasProblem && "bg-red-50 dark:bg-red-950/30"
    ]}
>
    <div class="col-span-2 lg:col-span-1">
        <Label class="mb-1 text-xs text-zinc-600 lg:hidden dark:text-zinc-400" for={urlId}>{m.addresses_column_url()}</Label>

        <Input
            id={urlId}
            class="font-sans"
            type="url"
            color={urlProblem ? "red" : "default"}
            bind:value={row.url}
            onchange={() => ( row.url = completeScheme( row.url ) )}
            onblur={() => ( hasLeft = true )}
            placeholder="https://"
            autocomplete="off"
            aria-label={m.addresses_url_label( { position } )}
            aria-invalid={urlProblem !== null}
            aria-describedby={urlProblem ? urlProblemId : undefined}
        />
    </div>

    <Label class="col-span-2 -mb-2 text-xs text-zinc-600 lg:hidden dark:text-zinc-400" for={slugId}>{m.common_slug()}</Label>

    <ButtonGroup class="flex h-11 w-full sm:h-10.5 min-w-0 shadow-none" aria-label={m.addresses_short_label( { position } )}>
        <InputAddon class="max-w-1/2 shrink-0 truncate border-field-border bg-zinc-100 font-mono text-zinc-600 max-sm:px-2 sm:max-w-[65%] dark:border-field-border dark:bg-zinc-800 dark:text-zinc-400">
            <span class="sm:hidden">{prefixPath}</span>
            <span class="max-sm:hidden">{prefix}</span>
        </InputAddon>

        <Input
            id={slugId}
            class="min-w-0 font-mono max-sm:px-2"
            color={slugProblem ? "red" : "default"}
            bind:value={row.slug}
            oninput={scheduleSlugCheck}
            maxlength={50}
            placeholder={m.addresses_slug_random()}
            autocapitalize="none"
            autocomplete="off"
            spellcheck={false}
            aria-label={m.addresses_slug_label( { position } )}
            aria-invalid={slugProblem !== null}
            aria-describedby={slugProblem ? slugProblemId : undefined}
        />
    </ButtonGroup>

    <Button
        class="size-11 self-center justify-self-end p-0 lg:size-9"
        size="sm"
        color="alternative"
        onclick={onremove}
        data-remove-address
        aria-label={m.addresses_remove( { position } )}
    >
        <Icon name="close" />
    </Button>

    <div class="col-span-2 empty:absolute lg:col-span-3" role="status">
        {#if twin !== null && !hasProblem}
            <P class="flex items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                <Icon name="alert" class="mt-0.75 size-3.5" />
                {m.addresses_twin( { position: twin } )}
            </P>
        {/if}
    </div>

    {#if urlProblem}
        {@render problemLine( urlProblemId, urlProblem )}
    {/if}

    {#if slugProblem}
        {@render problemLine( slugProblemId, slugProblem )}
    {/if}
</li>
