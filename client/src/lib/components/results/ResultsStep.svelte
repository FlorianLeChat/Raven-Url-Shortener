<script lang="ts">
    /**
     * Third step: the outcome of every address. The API keys and webhook secrets are only returned once, so a warning
     * asks to save them before the reader leaves (see SecretsAlert). Until then, its download is the glowing main
     * button of the page and "Shorten more links" a secondary one; leaving the results asks once more in the leave
     * dialog. When the links carry a reminder address, a line says one confirmation email is on its way to it. Another
     * says when the links share one new key, or joined the one the reader holds, which is not shown again. When only
     * some addresses were created, the header says "Almost." instead of its thanks; when none was, it says so. The
     * badge beside the heading counts the created links out of the addresses sent. From two failures that sending again
     * can lift, one button sends them all; an address refused for what it is waits for its own correction. The line at
     * the bottom says what the reader can still do with their links: only a management key opens them, and without one
     * nobody but the administrator can. From 768px the list holds the three columns its rows share as a subgrid, so the
     * badges of a failed row line up under those of the created links whatever the width of their buttons. Its frame is
     * hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import FailedLink from "./FailedLink.svelte";
    import * as m from "#lib/locales/messages.js";
    import CreatedLink from "./CreatedLink.svelte";
    import { shortUrl } from "#lib/utils/links.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import SecretsAlert from "./SecretsAlert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { isSingular } from "#lib/utils/format.js";
    import Button from "flowbite-svelte/Button.svelte";
    import { startAgain } from "#lib/utils/history.js";
    import { saveSecrets } from "#lib/utils/secrets.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { access } from "#lib/state/access.svelte.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { findAddressProblem } from "#lib/utils/url.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { remembered } from "#lib/state/remembered.svelte.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import LeaveDialog from "#lib/components/ui/LeaveDialog.svelte";
    import StepHeader from "#lib/components/shortener/StepHeader.svelte";

    const created = $derived( shortener.results.flatMap( ( result ) => ( result.link ? [ result.link ] : [] ) ) );
    const failed = $derived( shortener.results.filter( ( result ) => result.link === null ) );
    const retryable = $derived( failed.filter( ( result ) => !result.isSuspected && !result.isSelfReference ) );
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
    const hasKeys = $derived( newKeys.length > 0 || joined.length > 0 );
    const isPartial = $derived( !hasNone && created.length < total );
    const canRetryAll = $derived(
        retryable.every( ( { row } ) => findAddressProblem( row.url, row.slug, access.slugLength ) === null )
    );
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

    /**
     * Picks the wording of a sentence about every link: two of them read as "both".
     *
     * @param count Number of links.
     * @param one Wording for a single link.
     * @param two Wording for two links.
     * @param other Wording for more, which gives their number.
     * @author Claude
     */
    const pickCount = (
        count: number,
        one: () => string,
        two: () => string,
        other: ( inputs: { count: number } ) => string
    ): string =>
    {
        if ( isSingular( count ) )
        {
            return one();
        }

        return count === 2 ? two() : other( { count } );
    };

    const lead = $derived.by( () =>
    {
        if ( hasNone )
        {
            return pickCount( total, m.results_lead_none_one, m.results_lead_none_two, m.results_lead_none_other );
        }

        if ( isPartial )
        {
            const counts = { created: created.length, count: total };

            return isSingular( created.length ) ? m.results_lead_partial_one( counts ) : m.results_lead_partial_other( counts );
        }

        return pickCount( total, m.results_lead_all_one, m.results_lead_all_two, m.results_lead_all_other );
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
     * Sends again every address that may pass unchanged, one after the other. The focus goes to the first link created
     * that way, or stays on the button when none was.
     *
     * @author Claude
     */
    const retryAll = async (): Promise<void> =>
    {
        const indexes = retryable.map( ( result ) => shortener.results.indexOf( result ) );

        for ( const index of indexes )
        {
            await shortener.retry( index );
        }

        const fixed = indexes.map( ( index ) => shortener.results[ index ] ).find( ( result ) => result.link !== null );

        if ( fixed )
        {
            await focusAfterUpdate( rowId( fixed.row.id ) );
        }
    };

    onMount( () =>
    {
        remembered.sync();
    } );
</script>

<LeaveDialog
    text={hasOneSecret ? m.results_leave_text_one() : m.results_leave_text()}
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
    <SecretsAlert onlyKey={hasOneSecret ? newKeys[ 0 ] : null} />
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
            <Badge class={[ "shrink-0 whitespace-nowrap", NEUTRAL_BADGE ]} color="gray" rounded>{badge}</Badge>
        </Heading>

        <span class="ms-auto flex flex-wrap justify-end gap-1.5">
            {#if retryable.length > 1}
                <Button class="min-h-11 gap-1.5 sm:min-h-0" size="xs" color="alternative" disabled={shortener.submitting || !canRetryAll} onclick={retryAll}>
                    {#if shortener.submitting}
                        <Spinner size="4" color="gray" />
                    {:else}
                        <Icon name="refresh" class="size-3.5" />
                    {/if}

                    {m.results_retry_all()}
                </Button>
            {/if}

            {#if created.length > 1}
                <CopyButton text={allLinks} label={m.results_copy_all()} />
            {/if}
        </span>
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
                    sending={shortener.retrying === index}
                    onretry={() => void retry( index )}
                />
            {/if}
        {/each}
    </ul>
</section>

<div class="mt-6 flex flex-wrap items-center justify-between gap-3 max-sm:flex-col max-sm:items-stretch">
    {#if !hasNone}
        <P class="max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{hasKeys ? m.results_no_account() : m.results_no_key()}</P>
    {/if}

    <Button
        class={`ml-auto gap-2 max-sm:ml-0 ${ againIsMain ? GLOW_BUTTON : "" }`}
        color={againIsMain ? "primary" : "alternative"}
        shadow={againIsMain}
        disabled={shortener.submitting}
        onclick={() => shortener.requestLeave( startAgain )}
    >
        <Icon name="add" />
        {m.results_again()}
    </Button>
</div>
