<script lang="ts">
    /**
     * Third step: the outcome of every address. The API keys and webhook secrets are only returned once, so a warning
     * offers to save them in a text file before the reader leaves. Until that file is saved, the download is the
     * glowing main button of the page, inside the warning, and "Shorten more links" a secondary one; leaving the
     * results through the page asks once more in the leave dialog. When one management key is all there is to save, the
     * warning and the dialog speak of that key alone. The confetti waits for the download, so the page
     * celebrates once the links are safe rather than over the warning. When the links carry a reminder address, a line
     * says one confirmation email is on its way to it. Another says when the links share one new key, or joined the
     * one the reader holds, which is not shown again. When only some addresses were created, the header says "Almost."
     * instead of its thanks; when none was, it says so, and the failed rows stop promising that the other links were
     * kept, and the badge beside the heading counts the created links out of the addresses sent. From 768px the list
     * holds the three columns its rows share as a subgrid, so the badges of a failed row line up under those of the
     * created links whatever the width of their buttons. Its frame is hand-written: the Flowbite card always renders a
     * `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import FailedLink from "./FailedLink.svelte";
    import * as m from "#lib/locales/messages.js";
    import CreatedLink from "./CreatedLink.svelte";
    import { shortUrl } from "#lib/utils/links.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { isSingular } from "#lib/utils/format.js";
    import Button from "flowbite-svelte/Button.svelte";
    import { startAgain } from "#lib/utils/history.js";
    import { celebrate } from "#lib/utils/celebrate.js";
    import { saveSecrets } from "#lib/utils/secrets.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import LeaveDialog from "#lib/components/ui/LeaveDialog.svelte";
    import StepHeader from "#lib/components/shortener/StepHeader.svelte";

    const created = $derived( shortener.results.flatMap( ( result ) => ( result.link ? [ result.link ] : [] ) ) );
    const total = $derived( shortener.results.length );
    const hasSecrets = $derived( shortener.linksWithSecrets.length > 0 );
    const reminderEmail = $derived( shortener.options.reminderActive
        ? created.find( ( link ) => link.options.reminder !== null )?.options.reminder?.email ?? null
        : null );
    const joined = $derived( shortener.results.filter( ( result ) => result.joined ) );
    const newKeys = $derived( shortener.results.flatMap( ( result ) => ( result.apiKey ? [ result.apiKey ] : [] ) ) );
    const hasOneNewKey = $derived( new Set( newKeys ).size === 1 );
    const sharesNewKey = $derived( hasOneNewKey && newKeys.length > 1 );
    const hasOneSecret = $derived( hasOneNewKey && !created.some( ( link ) => link.options.webhook?.secret ) );

    const secretTexts = $derived( hasOneSecret
        ? {
            title: m.results_secret_title(),
            text: m.results_secret_text(),
            saved: m.results_secret_saved(),
            leave: m.results_leave_text_one(),
            download: m.results_secret_download()
        }
        : {
            title: m.results_secrets_title(),
            text: m.results_secrets_text(),
            saved: m.results_secrets_saved(),
            leave: m.results_leave_text(),
            download: m.results_secrets_download()
        } );

    const keyNote = $derived.by( () =>
    {
        if ( joined.length > 0 )
        {
            return isSingular( joined.length ) ? m.results_key_joined_one() : m.results_key_joined_other();
        }

        return sharesNewKey ? m.results_key_shared() : null;
    } );

    const allLinks = $derived( created.map( ( link ) => shortUrl( link.slug ) ).join( "\n" ) );
    const titleId = $props.id();
    const firstCreated = $derived( shortener.results.findIndex( ( result ) => result.link !== null ) );

    const hasNone = $derived( created.length === 0 );
    const isPartial = $derived( !hasNone && created.length < total );
    const badge = $derived( created.length === total ? String( total ) : `${ created.length } / ${ total }` );
    const againIsMain = $derived( !shortener.hasUnsavedSecrets && !hasNone );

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
     * Identifier of the short link of a created row, which takes the focus once a retry creates it.
     *
     * @param id Identifier of the row.
     * @author Claude
     */
    const rowId = ( id: number ): string => `${ titleId }-row-${ id }`;

    /**
     * Sends a refused address again. Once created, its link takes the focus, since the row of the button is gone.
     *
     * @param index Position of the result.
     * @author Claude
     */
    const retry = async ( index: number ): Promise<void> =>
    {
        await shortener.retry( index );

        if ( shortener.results[ index ].link !== null )
        {
            await focusAfterUpdate( rowId( shortener.results[ index ].row.id ) );
        }
    };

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

<LeaveDialog
    text={secretTexts.leave}
    hasUnsaved={shortener.hasUnsavedSecrets}
    ondownload={saveSecrets}
    bind:pending={shortener.pendingLeave}
/>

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
                <strong class="block font-semibold">{secretTexts.title}</strong>
                {shortener.hasUnsavedSecrets ? secretTexts.text : secretTexts.saved}
            </P>

            <Button
                class={shortener.hasUnsavedSecrets ? `shrink-0 gap-2 max-sm:w-full ${ GLOW_BUTTON }` : "min-h-11 shrink-0 gap-1.5 sm:min-h-0"}
                size={shortener.hasUnsavedSecrets ? "md" : "xs"}
                color={shortener.hasUnsavedSecrets ? "primary" : "light"}
                shadow={shortener.hasUnsavedSecrets}
                onclick={download}
            >
                <Icon name="download" class={shortener.hasUnsavedSecrets ? "size-4" : "size-3.5"} />
                {shortener.hasUnsavedSecrets ? secretTexts.download : m.results_secrets_again()}
            </Button>
        </div>
    </Alert>
{/if}

{#if keyNote}
    <P class="mb-5 flex items-start gap-2 text-sm text-zinc-600 dark:text-zinc-400">
        <Icon name="key" class="mt-0.75 size-3.5 shrink-0" />
        {keyNote}
    </P>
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
            <Badge class={NEUTRAL_BADGE} color="gray" rounded>{badge}</Badge>
        </Heading>

        {#if created.length > 1}
            <span class="ms-auto">
                <CopyButton text={allLinks} label={m.results_copy_all()} />
            </span>
        {/if}
    </div>

    <ul class="md:grid md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_auto] md:gap-x-3">
        {#each shortener.results as result, index ( result.row.id )}
            {#if result.link}
                <CreatedLink
                    id={rowId( result.row.id )}
                    link={result.link}
                    apiKey={result.apiKey}
                    joined={result.joined}
                    open={index === firstCreated}
                />
            {:else}
                <FailedLink
                    bind:result={shortener.results[ index ]}
                    busy={shortener.submitting}
                    othersKept={!hasNone}
                    onretry={() => void retry( index )}
                />
            {/if}
        {/each}
    </ul>
</section>

<div class="mt-6 flex flex-wrap items-center justify-between gap-3 max-sm:flex-col max-sm:items-stretch">
    {#if !hasNone}
        <P class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_no_account()}</P>
    {/if}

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
