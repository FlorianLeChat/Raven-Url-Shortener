<script lang="ts">
    /**
     * Third step: the outcome of every address. The API keys and webhook secrets are only returned once, so a warning
     * offers to save them in a text file before the reader leaves. Until that file is saved, the download is the glowing
     * main button of the page, inside the warning, and "Shorten more links" a secondary one; leaving the results through
     * the page asks once more in the leave dialog. The confetti waits for the download, so the page celebrates once the
     * links are safe rather than over the warning. When the links carry a reminder address, a line says one confirmation
     * email is on its way to it. When only some addresses were created, the header says "Almost." instead of its
     * thanks; when none was, it says so, and the failed rows stop promising that the other links were kept.
     * From 768px the list holds the three columns its rows share as a subgrid, so the badges of a failed row line up
     * under those of the created links whatever the width of their buttons.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import FailedLink from "./FailedLink.svelte";
    import * as m from "#lib/locales/messages.js";
    import { shortUrl } from "#lib/utils/links.js";
    import LeaveDialog from "./LeaveDialog.svelte";
    import CreatedLink from "./CreatedLink.svelte";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import { isSingular } from "#lib/utils/format.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { startAgain } from "#lib/utils/history.js";
    import { celebrate } from "#lib/utils/celebrate.js";
    import { saveSecrets } from "#lib/utils/secrets.js";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import StepHeader from "#lib/components/shortener/StepHeader.svelte";

    const created = $derived( shortener.results.flatMap( ( result ) => ( result.link ? [ result.link ] : [] ) ) );
    const total = $derived( shortener.results.length );
    const hasSecrets = $derived( shortener.linksWithSecrets.length > 0 );
    const reminderEmail = $derived( created.find( ( link ) => link.options.reminder !== null )?.options.reminder?.email ?? null );
    const allLinks = $derived( created.map( ( link ) => shortUrl( link.slug ) ).join( "\n" ) );
    const titleId = $props.id();
    const firstCreated = $derived( shortener.results.findIndex( ( result ) => result.link !== null ) );

    const hasNone = $derived( created.length === 0 );
    const isPartial = $derived( !hasNone && created.length < total );
    const againIsMain = $derived( !shortener.hasUnsavedSecrets );

    const title = $derived.by( () =>
    {
        if ( hasNone )
        {
            return m.results_title_none();
        }

        if ( isPartial )
        {
            return m.results_title_partial();
        }

        return isSingular( created.length ) ? m.results_title_one() : m.results_title_other();
    } );

    const keyword = $derived.by( () =>
    {
        if ( hasNone )
        {
            return m.results_keyword_none();
        }

        return isPartial ? m.results_keyword_partial() : m.results_keyword();
    } );

    const lead = $derived.by( () =>
    {
        if ( hasNone )
        {
            return isSingular( total ) ? m.results_lead_none_one() : m.results_lead_none_other( { count: total } );
        }

        if ( isPartial )
        {
            const counts = { created: created.length, count: total };

            return isSingular( created.length ) ? m.results_lead_partial_one( counts ) : m.results_lead_partial_other( counts );
        }

        return isSingular( total ) ? m.results_lead_all_one() : m.results_lead_all_other( { count: total } );
    } );

    /**
     * Downloads the secrets and, the first time they are saved, throws the confetti from the button.
     *
     * @param event Click on the download button.
     * @author Claude
     */
    const download = ( event: MouseEvent ): void =>
    {
        const isFirstSave = shortener.hasUnsavedSecrets;
        const origin = ( event.currentTarget as HTMLElement ).getBoundingClientRect();

        saveSecrets();

        if ( isFirstSave )
        {
            void celebrate( origin );
        }
    };
</script>

<LeaveDialog />

<StepHeader
    step="results"
    keyword={keyword}
    title={title}
    {lead}
/>

{#if hasSecrets}
    <Alert class="mb-5 flex items-start gap-3 border *:last:flex-1 border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
        {#snippet icon()}
            <Icon name="alert" class="mt-0.5 size-4.5" />
        {/snippet}

        <div class="flex flex-1 flex-col items-start gap-3 sm:flex-row sm:items-center">
            <P class="text-sm text-inherit sm:flex-1 dark:text-inherit">
                <strong class="block font-semibold">{m.results_secrets_title()}</strong>
                {m.results_secrets_text()}
            </P>

            {#if shortener.hasUnsavedSecrets}
                <Button class={`shrink-0 gap-2 max-sm:w-full ${ GLOW_BUTTON }`} color="primary" shadow onclick={download}>
                    <Icon name="download" />
                    {m.results_secrets_download()}
                </Button>
            {:else}
                <Button class="shrink-0 gap-1.5" size="xs" color="light" onclick={download}>
                    <Icon name="download" class="size-3.5" />
                    {m.results_secrets_again()}
                </Button>
            {/if}
        </div>
    </Alert>
{/if}

{#if reminderEmail}
    <P class="mb-5 flex items-start gap-2 text-sm text-zinc-600 dark:text-zinc-400">
        <Icon name="mail" class="mt-0.75 size-3.5 shrink-0" />
        {m.results_reminder( { email: reminderEmail } )}
    </P>
{/if}

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="flex items-center gap-2 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="flex items-center gap-2 font-semibold text-base text-inherit dark:text-inherit" tag="h2" id={titleId}>
            {m.common_links()}
            <Badge class={NEUTRAL_BADGE} color="gray" rounded>{total}</Badge>
        </Heading>

        {#if created.length > 0}
            <span class="ms-auto">
                <CopyButton text={allLinks} label={m.results_copy_all()} />
            </span>
        {/if}
    </div>

    <ul class="md:grid md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_auto] md:gap-x-3">
        {#each shortener.results as result, index ( result.row.id )}
            {#if result.link}
                <CreatedLink link={result.link} open={index === firstCreated} />
            {:else}
                <FailedLink
                    bind:result={shortener.results[ index ]}
                    busy={shortener.submitting}
                    othersKept={!hasNone}
                    onretry={() => shortener.retry( index )}
                />
            {/if}
        {/each}
    </ul>
</section>

<div class="mt-6 flex flex-wrap items-center justify-between gap-3 max-sm:flex-col max-sm:items-stretch">
    <P class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_no_account()}</P>

    <Button
        class={`ml-auto gap-2 max-sm:ml-0 ${ againIsMain ? GLOW_BUTTON : "" }`}
        color={againIsMain ? "primary" : "alternative"}
        shadow={againIsMain}
        onclick={() => shortener.requestLeave( startAgain )}
    >
        <Icon name="add" />
        {m.results_again()}
    </Button>
</div>
