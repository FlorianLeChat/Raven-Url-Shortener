<script lang="ts">
    /**
     * Third step: the outcome of every address. The API keys and webhook secrets are only returned once, so a warning
     * asks to save them before the reader leaves (see SecretsAlert). Until then, its download is the glowing main
     * button of the page and "Shorten more links" a secondary one; leaving the results asks once more in the leave
     * dialog. When the links carry a reminder address, a line says one confirmation email is on its way to it. Another
     * says when the links share one new key, or joined the one the reader holds, which is not shown again. When only
     * some addresses were created, the header says "Almost." instead of its thanks; when none was, it says so. The
     * badge beside the heading counts the created links out of the addresses sent. From two failures that sending again
     * can lift, one button sends them all; an address refused for what it is waits for its own correction. While one of them may still pass, the key entry of the
     * options ends the card, since an administrator or access key lifts quotas and checks, over the contact address of
     * the instance, where the reader can ask for one. The last of
     * the notes under the card says, when the links have no management key, that nobody but the administrator can change
     * them. From 768px the list holds the three columns its rows share as a
     * subgrid, so the badges of a failed row line up under those of the created links whatever the width of their
     * buttons. Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled
     * `<section>`.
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
    import LegalFact from "#lib/components/legal/LegalFact.svelte";
    import LeaveDialog from "#lib/components/ui/LeaveDialog.svelte";
    import RememberKey from "#lib/components/ui/RememberKey.svelte";
    import SummaryKey from "#lib/components/options/SummaryKey.svelte";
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
    const keyed = $derived( shortener.results.flatMap( ( { link, apiKey } ) => ( link && apiKey ? [ { link, apiKey } ] : [] ) ) );
    const remembersAll = $derived( keyed.every( ( { link } ) => remembered.has( link.id ) ) );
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

    const noKeyNote = $derived.by( () =>
    {
        if ( hasNone || hasKeys )
        {
            return null;
        }

        return isSingular( created.length ) ? m.results_no_key_one() : m.results_no_key_other();
    } );

    const notes = $derived( [
        { icon: "key" as const, text: keyNote },
        { icon: "mail" as const, text: reminderEmail === null ? null : m.results_reminder( { email: reminderEmail } ) },
        { icon: "lock" as const, text: noKeyNote }
    ].flatMap( ( { icon, text } ) => ( text === null ? [] : [ { icon, text } ] ) ) );

    const isPartial = $derived( !hasNone && created.length < total );
    const canRetryAll = $derived(
        retryable.every( ( { row } ) => findAddressProblem( row.url, row.slug, access.slugLength ) === null )
    );
    const badge = $derived( created.length === total ? String( total ) : `${ created.length } / ${ total }` );
    const againIsMain = $derived( !shortener.hasUnsavedSecrets && created.length > 1 );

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

        return m.results_lead_all();
    } );

    /**
     * Identifier of the short link of a created row, which takes the focus once a retry creates it.
     *
     * @param id Identifier of the row.
     * @author Claude
     */
    const rowId = ( id: number ): string => `${ titleId }-row-${ id }`;

    /**
     * Has this device remember every created link and its key, or forget them.
     *
     * @param remembers Whether the reader ticked the box.
     * @author Claude
     */
    const rememberAll = ( remembers: boolean ): void =>
    {
        for ( const { link, apiKey } of keyed.toReversed() )
        {
            if ( remembers )
            {
                remembered.remember( link, apiKey );
            }
            else
            {
                remembered.forget( link.id );
            }
        }
    };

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
    title={hasOneSecret ? m.results_leave_title_one() : undefined}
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

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="flex flex-wrap items-center gap-2 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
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
                    isOneOfMany={keyed.length > 1}
                    open={index === firstCreated}
                    isOnly={created.length === 1}
                    isMain={created.length === 1 && !shortener.hasUnsavedSecrets}
                />
            {:else}
                <FailedLink
                    bind:result={shortener.results[ index ]}
                    busy={shortener.submitting}
                    sending={shortener.retrying === index}
                    isFollowed={retryable.length > 0}
                    onretry={() => void retry( index )}
                />
            {/if}
        {/each}
    </ul>

    {#if retryable.length > 0}
        <SummaryKey hint={m.results_key_hint()} />

        {#if access.legal?.contact}
            <P class="border-t border-zinc-200 px-4 py-2 text-sm text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                {m.results_key_contact()}
                <LegalFact name="contact" />
            </P>
        {/if}
    {/if}
</section>

{#if keyed.length > 1}
    <div class="mt-5">
        <RememberKey bind:checked={() => remembersAll, rememberAll} label={m.results_remember_all()} warning={m.results_remember_all_warning()} />
    </div>
{/if}

{#if notes.length > 0}
    <ul class="mt-5 grid max-w-reading gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
        {#each notes as note ( note.icon )}
            <li class="flex items-start gap-2 wrap-anywhere">
                <Icon name={note.icon} class="mt-0.75 size-3.5 shrink-0" />
                <span>{note.text}</span>
            </li>
        {/each}
    </ul>
{/if}

<div class="mt-6 flex justify-end max-sm:flex-col">
    <Button
        class={`gap-2 ${ againIsMain ? GLOW_BUTTON : "" }`}
        color={againIsMain ? "primary" : "alternative"}
        shadow={againIsMain}
        disabled={shortener.submitting}
        onclick={() => shortener.requestLeave( startAgain )}
    >
        <Icon name="add" />
        {m.results_again()}
    </Button>
</div>
