<script lang="ts">
    /**
     * One report or trust request: the link, its age, the visits of a reported link, its target address with a way to
     * look at it in a new tab and a button copying it, to check it elsewhere without opening it, after the address it
     * had when it was reported or when its creator asked for trust, if it changed since, the reason typed, a badge and
     * the credit Google asks for when the daily Safe Browsing check opened the report rather than a visitor, the
     * address that receives the outcome of a report, and the decisions. A reported address may be harmful, so it opens
     * in two steps: the first press says so and shows the link. A badge says whether the reported link still opens for
     * its visitors, since too few reports leave it online.
     * A link Google suspects cannot be trusted from its row, nor can one whose address changed since its creator asked: a
     * line says why. A decision is final, so each asks once more in place: its
     * buttons give way to the question, which takes the focus, and to the decision itself. A refusal of the API shows on
     * the row, unless the item is gone or was reviewed elsewhere: the queue is then read again. A box selects the row
     * for a decision on several at once.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import LinkBadges from "./LinkBadges.svelte";
    import * as m from "#lib/locales/messages.js";
    import { isHttpUrl } from "#lib/utils/url.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import type { SvelteSet } from "svelte/reactivity";
    import type { ReviewItem } from "#lib/api/types.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { formatApiDate } from "#lib/utils/format.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { visitCount } from "#lib/utils/statistics.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import type { ManageResult } from "#lib/api/manage.js";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import type { ReviewDecision } from "#lib/config/manage.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import { onEscape, focusAfterUpdate } from "#lib/utils/browser.js";
    import SafeBrowsingAdvisory from "#lib/components/ui/SafeBrowsingAdvisory.svelte";
    import { openAsAdmin, isUnderReview, offerDecisions, isOutdatedRequest } from "#lib/utils/manage.js";

    let {
        item,
        decisions,
        selected,
        review,
        ondone,
        onstale
    }: {
        item: ReviewItem;
        decisions: ReviewDecision[];
        selected: SvelteSet<string> | null;
        review: ( decision: ReviewDecision ) => Promise<ManageResult<ReviewItem>>;
        ondone: ( answer: ReviewItem, decision: ReviewDecision ) => void;
        onstale: ( reason: string ) => void;
    } = $props();

    const titleId = $props.id();
    const questionId = `${ titleId }-question`;
    const scanNoteId = `${ titleId }-scan-note`;
    const openHelpId = `${ titleId }-open-help`;

    const email = $derived( "email" in item ? item.email : null );

    const formerUrl = $derived.by( () =>
    {
        const url = "suspectedUrl" in item ? item.suspectedUrl : item.requestedUrl;

        return url === item.link.url ? null : url;
    } );

    const facts = $derived.by( () =>
    {
        const date = formatApiDate( item.link.createdAt );

        return "totalVisits" in item && item.totalVisits !== undefined
            ? m.manage_row_facts( { date, visits: visitCount( item.totalVisits ) } )
            : m.manage_row_created( { date } );
    } );

    const isAutomatic = $derived( "source" in item && item.source === "safe_browsing" );

    const isReport = $derived( "source" in item );
    const isOutdated = $derived( isOutdatedRequest( item ) );
    const offered = $derived( offerDecisions( decisions, [ item ] ) );

    let revealed = $state<string | null>( null );
    let asked = $state.raw<ReviewDecision | null>( null );
    let question = $state<HTMLElement | null>( null );
    let running = $state( false );
    let error = $state<string | null>( null );

    /**
     * Identifier of the button of a decision, which takes the focus back once its question closes.
     *
     * @param decision Decision of the button.
     * @author Claude
     */
    const buttonId = ( decision: ReviewDecision ): string => `${ titleId }-${ decisions.indexOf( decision ) }`;

    /**
     * Asks once more, and moves the focus to the question, since the button pressed is gone.
     *
     * @param decision Decision the administrator chose.
     * @author Claude
     */
    const ask = async ( decision: ReviewDecision ): Promise<void> =>
    {
        error = null;
        asked = decision;
        await tick();
        question?.focus();
    };

    /**
     * Closes the question and gives the focus back to the button that asked it.
     *
     * @param decision Decision given up or refused.
     * @author Claude
     */
    const cancel = ( decision: ReviewDecision ): void =>
    {
        asked = null;
        void focusAfterUpdate( buttonId( decision ) );
    };

    /**
     * Shows the link to a reported address, under the warning, and moves the focus to it.
     *
     * @param url Reported address.
     * @author Claude
     */
    const reveal = ( url: string ): void =>
    {
        revealed = url;
        void focusAfterUpdate( `${ titleId }-open` );
    };

    /**
     * Adds the row to the selection, or takes it out.
     *
     * @author Claude
     */
    const toggle = (): void =>
    {
        if ( !selected?.delete( item.id ) )
        {
            selected?.add( item.id );
        }
    };

    /**
     * Opens the link for its management, to read its statistics or its settings before the decision.
     *
     * @author Claude
     */
    const openLink = async (): Promise<void> =>
    {
        running = true;
        error = null;

        const result = await openAsAdmin( item.link.id );

        running = false;

        if ( !result.ok )
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
        }
    };

    /**
     * Sends the decision once the administrator confirmed it.
     *
     * @param decision Decision confirmed.
     * @author Claude
     */
    const confirm = async ( decision: ReviewDecision ): Promise<void> =>
    {
        running = true;

        const result = await review( decision );

        running = false;

        if ( result.ok )
        {
            ondone( result.data, decision );

            return;
        }

        if ( result.error !== "network" && ( result.status === 404 || result.status === 409 ) )
        {
            asked = null;
            onstale( result.error.message );

            return;
        }

        error = result.error === "network" ? m.common_error_network() : result.error.message;
        cancel( decision );
    };
</script>

{#snippet address( url: string, label: string | null, open: string, isSuspect = isReport )}
    <div class="not-first:mt-3">
        {#if label}
            <P class="text-sm text-zinc-600 dark:text-zinc-400">{label}</P>
        {/if}

        <div class="flex items-center gap-2">
            <P class="min-w-0 text-sm font-medium wrap-anywhere text-zinc-950 dark:text-zinc-50">{url}</P>

            <CopyButton
                text={url}
                label={m.common_named_action( { action: m.common_copy_address(), name: label === null ? item.link.slug : `${ item.link.slug }, ${ label }` } )}
                iconOnly
            />
        </div>

        {#if isHttpUrl( url ) && isSuspect && revealed !== url}
            <Button class="mt-1.5 min-h-11 sm:min-h-0" size="xs" color="alternative" aria-describedby={titleId} onclick={() => reveal( url )}>{open}</Button>
        {:else if isHttpUrl( url )}
            {#if isSuspect}
                <P class="mt-1.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400" id={openHelpId}>{m.manage_reviews_open_warning()}</P>
            {/if}

            <A
                id={isSuspect ? `${ titleId }-open` : undefined}
                class="gap-1 py-0.5 text-sm text-primary-700 dark:text-primary-400 max-sm:min-h-11"
                href={url}
                target="_blank"
                rel="external noopener noreferrer"
                aria-describedby={isSuspect ? openHelpId : undefined}
            >
                {isSuspect ? m.manage_reviews_open_anyway() : open}
                <NewTabMark />
            </A>
        {/if}
    </div>
{/snippet}

<li class={[ "relative grid grid-cols-[minmax(0,1fr)] gap-3 px-4 py-4", selected && "ps-12 max-sm:ps-15" ]}>
    {#if selected}
        <Checkbox
            class="me-0"
            classes={{ div: "absolute start-4 top-4 min-h-11 min-w-11 sm:min-h-8.5 sm:min-w-8" }}
            checked={selected.has( item.id )}
            onchange={toggle}
        >
            <span class="sr-only">{m.manage_bulk_select( { slug: item.link.slug } )}</span>
        </Checkbox>
    {/if}

    <div class="grid grid-cols-[minmax(0,1fr)] gap-x-6 gap-y-2 lg:grid-cols-[minmax(0,1fr)_auto]">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                <Heading class="w-auto font-mono text-base font-medium wrap-anywhere text-zinc-950 dark:text-zinc-50" tag="h3" id={titleId}>
                    {item.link.slug}
                </Heading>

                <Button
                    class="min-h-11 sm:min-h-0"
                    size="xs"
                    color="alternative"
                    disabled={running}
                    aria-label={m.manage_search_open_label( { slug: item.link.slug } )}
                    onclick={() => void openLink()}
                >
                    {m.manage_search_open()}
                </Button>
            </div>

            <P class="mb-2 text-sm text-zinc-600 dark:text-zinc-400">{facts}</P>

            {#if formerUrl && !isReport}
                {@render address( formerUrl, m.manage_reviews_requested(), m.manage_reviews_open_requested() )}
                {@render address( item.link.url, m.manage_reviews_current_plain(), m.manage_row_open_target() )}
            {:else if formerUrl}
                {@render address( formerUrl, m.manage_reviews_reported(), m.manage_reviews_open_reported() )}
                {@render address( item.link.url, m.manage_reviews_current(), m.manage_row_open_target(), false )}
            {:else}
                {@render address( item.link.url, null, isReport ? m.manage_reviews_open_reported() : m.manage_row_open_target() )}
            {/if}
        </div>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 self-start text-sm text-zinc-600 dark:text-zinc-400">
            {#if item.link.trusted || !item.link.enabled}
                <LinkBadges link={item.link} inReview />
            {/if}

            {#if isReport && item.link.enabled}
                {const isClosed = $derived( isUnderReview( item.link ) );}
                <Badge class={isClosed ? NEUTRAL_BADGE : undefined} color={isClosed ? "gray" : "red"} rounded>
                    {isClosed ? m.manage_reviews_closed() : m.manage_reviews_online()}
                </Badge>
            {/if}

            {#if isAutomatic}
                <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.settings_safe_browsing()}</Badge>
            {/if}

            {m.manage_reviews_received( { date: formatApiDate( item.createdAt ) } )}
        </div>
    </div>

    <blockquote class="max-w-reading rounded-md bg-zinc-100 px-3 py-2 text-sm wrap-anywhere whitespace-pre-line text-zinc-950 dark:bg-zinc-800 dark:text-zinc-100">
        {item.reason}
    </blockquote>

    {#if isAutomatic}
        <SafeBrowsingAdvisory />
    {/if}

    {#if email}
        <P class="text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{m.manage_reviews_email( { email } )}</P>
    {/if}

    <div role="status">
        {#if error}
            <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
                <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                {error}
            </P>
        {/if}
    </div>

    {#if asked}
        {const decision = $derived( asked );}
        {const scanNote = $derived( isAutomatic ? decision.scanNote?.() : undefined );}
        <div
            class="flex flex-wrap items-center gap-2 max-sm:flex-col max-sm:items-stretch"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            aria-describedby={scanNote ? scanNoteId : undefined}
            bind:this={question}
            {@attach onEscape( () => running || cancel( decision ) )}
        >
            <P class="w-full text-sm font-medium wrap-anywhere text-zinc-950 dark:text-zinc-50" id={questionId}>
                {decision.question( { slug: item.link.slug } )}
            </P>

            {#if scanNote}
                <P class="w-full text-sm text-zinc-600 dark:text-zinc-400" id={scanNoteId}>{scanNote}</P>
            {/if}

            <Button size="sm" color="alternative" disabled={running} onclick={() => cancel( decision )}>
                {m.common_cancel()}
            </Button>

            <ConfirmButton
                label={decision.label()}
                icon={decision.icon}
                size="sm"
                destructive={decision.destructive}
                {running}
                onclick={() => void confirm( decision )}
            />
        </div>
    {:else}
        {#if isOutdated}
            <P class="flex max-w-reading items-start gap-1.5 text-sm text-zinc-950 dark:text-zinc-50">
                <Icon name="alert" class="mt-0.5 size-3.5 shrink-0" />
                {m.manage_reviews_outdated()}
            </P>
        {/if}

        <div class="flex flex-wrap gap-2 max-sm:flex-col" role="group" aria-labelledby={titleId}>
            {#each offered as decision ( decision.label )}
                <Button
                    id={buttonId( decision )}
                    class={[ "gap-2", decision.destructive && DANGER_BUTTON ]}
                    size="sm"
                    color="alternative"
                    aria-describedby={titleId}
                    onclick={() => void ask( decision )}
                >
                    <Icon name={decision.icon} class="size-3.5" />
                    {decision.label()}
                </Button>
            {/each}
        </div>
    {/if}
</li>
