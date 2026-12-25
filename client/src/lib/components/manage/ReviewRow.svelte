<script lang="ts">
    /**
     * One report or trust request: the link, its target address with a way to look at it in a new tab, the address it
     * had when it was reported if its creator changed it since, the reason typed, a badge and the credit Google asks for when the daily Safe Browsing check opened the report rather than a
     * visitor, the address that receives the outcome of a report, and the decisions. A decision is final, so each asks
     * once more in place: its buttons give way to the question, which takes the focus. A refusal of the API shows on
     * the row, unless the item is gone or was reviewed elsewhere: the queue is then read again.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import LinkBadges from "./LinkBadges.svelte";
    import * as m from "#lib/locales/messages.js";
    import { isHttpUrl } from "#lib/utils/url.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { formatApiDate } from "#lib/utils/format.js";
    import type { ManageResult } from "#lib/api/manage.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import type { ReviewDecision } from "#lib/config/manage.js";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import SafeBrowsingAdvisory from "#lib/components/ui/SafeBrowsingAdvisory.svelte";
    import type { LinkReport, TrustRequest } from "#lib/api/types.js";

    let {
        item,
        decisions,
        review,
        ondone,
        onstale
    }: {
        item: TrustRequest | LinkReport;
        decisions: ReviewDecision[];
        review: ( decision: ReviewDecision ) => Promise<ManageResult<TrustRequest>>;
        ondone: ( answer: TrustRequest, decision: ReviewDecision ) => void;
        onstale: ( reason: string ) => void;
    } = $props();

    const titleId = $props.id();
    const questionId = `${ titleId }-question`;
    const scanNoteId = `${ titleId }-scan-note`;

    const email = $derived( "email" in item ? item.email : null );

    const reportedUrl = $derived( "suspectedUrl" in item && item.suspectedUrl !== item.link.url ? item.suspectedUrl : null );

    const isAutomatic = $derived( "source" in item && item.source === "safe_browsing" );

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

<li class="grid gap-3 px-4 py-4">
    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
        <div class="min-w-0">
            <Heading class="font-mono text-base font-medium wrap-anywhere text-zinc-950 dark:text-zinc-50" tag="h3" id={titleId}>
                {item.link.slug}
            </Heading>

            <P class="text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{item.link.url}</P>

            {#if isHttpUrl( item.link.url )}
                <P class="mt-1 text-sm">
                    <A class="gap-1 py-0.5 max-sm:min-h-11" href={item.link.url} target="_blank" rel="external noopener noreferrer">
                        {m.manage_row_open_target()}
                        <NewTabMark />
                    </A>
                </P>
            {/if}

            {#if reportedUrl}
                <P class="mt-2 text-sm font-medium text-zinc-950 dark:text-zinc-50">{m.manage_reviews_changed()}</P>
                <P class="text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{reportedUrl}</P>

                {#if isHttpUrl( reportedUrl )}
                    <P class="mt-1 text-sm">
                        <A class="gap-1 py-0.5 max-sm:min-h-11" href={reportedUrl} target="_blank" rel="external noopener noreferrer">
                            {m.manage_reviews_open_reported()}
                            <NewTabMark />
                        </A>
                    </P>
                {/if}
            {/if}
        </div>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm text-zinc-600 dark:text-zinc-400">
            <LinkBadges link={item.link} />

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
        {@const decision = asked}
        {@const scanNote = isAutomatic ? decision.scanNote?.() : undefined}
        <div
            class="flex flex-wrap items-center gap-2 max-sm:flex-col max-sm:items-stretch"
            role="group"
            tabindex="-1"
            aria-labelledby={questionId}
            aria-describedby={scanNote ? scanNoteId : undefined}
            bind:this={question}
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
                label={m.manage_reviews_confirm()}
                icon={decision.icon}
                destructive={decision.destructive}
                size="sm"
                {running}
                onclick={() => void confirm( decision )}
            />
        </div>
    {:else}
        <div class="flex flex-wrap gap-2 max-sm:flex-col" role="group" aria-labelledby={titleId}>
            {#each decisions as decision ( decision.label )}
                <Button
                    id={buttonId( decision )}
                    class={[ "gap-2", decision.destructive && DANGER_BUTTON ]}
                    size="sm"
                    color="alternative"
                    onclick={() => void ask( decision )}
                >
                    <Icon name={decision.icon} class="size-3.5" />
                    {decision.label()}
                </Button>
            {/each}
        </div>
    {/if}
</li>
