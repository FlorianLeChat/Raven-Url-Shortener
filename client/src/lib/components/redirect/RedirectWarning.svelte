<script lang="ts">
    /**
     * Warning shown before following a link nobody vouched for: where it leads, when it was made (beside it on a wide
     * screen), and the button that goes there. The host is printed on its own, large and in mono, since it decides whether the address can be
     * trusted; the browser gives it in punycode, so a look-alike name in another alphabet shows as what it is. Above
     * the button the visitor picks whether to see this page again, for this link or for every link, in this browser. On
     * a phone these choices wait behind a button, so the address and the way on fit the first screen. A choice that
     * skips the page names, under the three, where it can be undone. Beside the main button, one opens the report form
     * under the card, and closes it, and another leaves for the home page without opening the link. Once the report is
     * sent, the choice and the buttons go and the lead changes: the page no longer invites the visitor into the site
     * they just reported. On a phone the buttons stick to the bottom of the screen while the card scrolls, so the way
     * on is always in view. Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a
     * `<section>`. Inside a frame of another site, the trust choice and the buttons give way to a notice that opens the
     * page on its own: a framing page could otherwise lure the visitor into trusting every link. The check runs once
     * mounted, since the prerendered page cannot know where it is shown, and GitLab Pages cannot send
     * `frame-ancestors`. A link kept on another server says so and offers no trust choice: nobody but its operator
     * vouches for its links, so this page always shows.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { page } from "$app/state";
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import ReportForm from "./ReportForm.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import ServerNotice from "./ServerNotice.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { formatApiDate } from "#lib/utils/format.js";
    import { TRUSTED_LINKS_ID } from "#lib/config/legal.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";
    import RadioCard from "#lib/components/ui/RadioCard.svelte";
    import { rememberTrust, type TrustChoice } from "#lib/utils/trust.js";

    let { link, serverName = null, reporting = false }: {
        link: Link;
        serverName?: string | null;
        reporting?: boolean;
    } = $props();

    const titleId = $props.id();
    const choicesId = `${ titleId }-choices`;
    const reportId = `${ titleId }-report`;
    const destination = $derived( new URL( link.url ) );

    const facts = $derived( [
        { label: m.manage_link_label(), value: link.slug, isMachine: true },
        { label: m.common_created(), value: formatApiDate( link.createdAt ), isMachine: false },
        { label: m.common_updated(), value: link.updatedAt ? formatApiDate( link.updatedAt ) : null, isMachine: false }
    ] );

    const trustChoices: { value: TrustChoice; title: () => string; help?: () => string }[] = [
        { value: "once", title: m.redirect_trust_once },
        { value: "link", title: m.redirect_trust_link },
        { value: "all", title: m.redirect_trust_all, help: m.redirect_trust_all_help }
    ];

    let trust = $state<TrustChoice>( "once" );
    let isChoosing = $state( false );
    const chosenTitle = $derived( trustChoices.find( ( { value } ) => value === trust )?.title() ?? "" );
    let isReporting = $derived( reporting );
    let isReported = $state( false );
    let isFramed = $state( false );

    /**
     * Remembers the choice about the next visits, then follows the link. The page stays in the history, so the back
     * button returns to the warning.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const proceed = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        rememberTrust( trust, link );
        location.assign( destination.href );
    };

    /**
     * Closes the report form and gives the focus back to the button that opened it.
     *
     * @author Claude
     */
    const closeReport = (): void =>
    {
        isReporting = false;
        document.getElementById( reportId )?.focus();
    };

    onMount( () =>
    {
        isFramed = window.top !== window.self;
    } );
</script>

<PageTitle keyword={m.redirect_keyword()} tone="iris" title={m.redirect_title()} focusable />

<P class="mt-2 max-w-reading text-zinc-600 dark:text-zinc-400">{isReported ? m.redirect_lead_reported() : m.redirect_lead()}</P>

{#if serverName !== null}
    <ServerNotice name={serverName} />
{/if}

<section
    class="mt-6 rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="border-zinc-200 px-4 py-3 max-lg:border-b dark:border-zinc-800">
            <Heading class="text-sm text-zinc-600 dark:text-zinc-400 font-normal" tag="h2" id={titleId}>{m.redirect_destination()}</Heading>

            <P class="mt-1 font-mono text-xl font-medium wrap-anywhere text-zinc-950 dark:text-zinc-50">{destination.hostname}</P>

            <P class="mt-1 text-sm break-all text-zinc-600 dark:text-zinc-400">{destination.href}</P>
        </div>

        <dl class="border-zinc-200 px-4 py-1 text-sm lg:border-s dark:border-zinc-800">
            {#each facts as fact ( fact.label )}
                {#if fact.value}
                    <div class="flex justify-between gap-3 border-b border-zinc-200 py-2.5 last:border-b-0 dark:border-zinc-800">
                        <dt class="text-zinc-600 dark:text-zinc-400">{fact.label}</dt>

                        <dd class={[ "text-end font-medium break-all", fact.isMachine && "font-mono" ]}>{fact.value}</dd>
                    </div>
                {/if}
            {/each}
        </dl>
    </div>

    {#if isFramed}
        <div class="border-t border-zinc-200 p-4 dark:border-zinc-800">
            <Alert
                class="flex items-start gap-3 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                role="alert"
            >
                {#snippet icon()}
                    <Icon name="alert" class="mt-0.5 size-4.5" />
                {/snippet}

                <div class="grid flex-1 justify-items-start gap-3">
                    <P class="text-sm text-inherit dark:text-inherit">{m.redirect_framed_message()}</P>

                    <Button href={page.url.href} target="_blank" rel="noopener noreferrer" color="alternative" size="sm">
                        {m.redirect_framed_open()}
                        <Icon name="external" class="ms-1.5 size-3.5" />
                    </Button>
                </div>
            </Alert>
        </div>
    {:else if !isReported}
        <form
            class={[
                "grid grid-cols-[minmax(0,1fr)] gap-4 border-t border-zinc-200 p-4 dark:border-zinc-800",
                serverName !== null && "max-sm:border-t-0 max-sm:pt-0"
            ]}
            onsubmit={proceed}
        >
            {#if serverName === null}
                <Button
                    class="gap-2 justify-self-start border-0 bg-transparent px-0 font-normal text-zinc-600 hover:bg-transparent hover:text-zinc-950 dark:bg-transparent dark:text-zinc-400 dark:hover:bg-transparent dark:hover:text-zinc-50"
                    color="light"
                    aria-expanded={isChoosing}
                    aria-controls={choicesId}
                    onclick={() => ( isChoosing = !isChoosing )}
                >
                    {m.redirect_trust_open()}
                    <Icon name={isChoosing ? "chevronUp" : "chevronDown"} />
                </Button>

                {#if !isChoosing && trust !== "once"}
                    <P class="text-sm text-zinc-950 dark:text-zinc-50">{m.redirect_trust_chosen( { choice: chosenTitle } )}</P>
                {/if}

                <fieldset hidden={!isChoosing} id={choicesId}>
                    <legend class="mb-2 text-sm font-medium">{m.redirect_trust_legend()}</legend>

                    <div class="grid gap-2.5 sm:grid-cols-3">
                        {#each trustChoices as choice ( choice.value )}
                            <RadioCard
                                name="trust"
                                value={choice.value}
                                title={choice.title()}
                                help={choice.help?.()}
                                bind:group={trust}
                            />
                        {/each}
                    </div>

                    {#if trust !== "once"}
                        <P class="mt-2.5 text-sm text-zinc-600 dark:text-zinc-400">
                            {m.redirect_trust_undo()}
                            <A class="inline font-medium text-primary-700 dark:text-primary-400" href={resolve( `/privacy#${ TRUSTED_LINKS_ID }` )}>
                                {m.privacy_trusted_title()}
                            </A>
                        </P>
                    {/if}
                </fieldset>
            {/if}

            <div
                class={[
                    "flex flex-wrap items-center justify-between gap-3 max-sm:flex-col max-sm:items-stretch max-sm:gap-2",
                    "max-sm:sticky max-sm:bottom-0 max-sm:-mx-4 max-sm:-mb-4 max-sm:rounded-b-xl max-sm:border-t",
                    "max-sm:border-zinc-200 max-sm:bg-white max-sm:p-4 dark:max-sm:border-zinc-800 dark:max-sm:bg-zinc-900"
                ]}
                data-bottom-bar
            >
                <div class="flex flex-wrap gap-2 max-sm:*:flex-auto">
                    <Button
                        class="gap-2 max-sm:px-2"
                        type="button"
                        id={reportId}
                        color="alternative"
                        onclick={() => ( isReporting = !isReporting )}
                        aria-expanded={isReporting}
                        aria-controls={isReporting ? "report" : undefined}
                    >
                        <Icon name="flag" class="size-4 max-sm:hidden" />
                        {m.report_title()}
                    </Button>

                    <Button class="max-sm:px-2" color="alternative" href={resolve( "/" )}>{m.redirect_decline()}</Button>
                </div>

                <Button class={`max-w-full gap-2 ${ GLOW_BUTTON }`} type="submit" color="primary" shadow>
                    <span class="min-w-0 wrap-anywhere">{m.redirect_continue( { host: destination.hostname } )}</span>
                    <Icon name="forward" />
                </Button>
            </div>
        </form>
    {/if}
</section>

{#if isReporting}
    <ReportForm linkId={link.id} {serverName} onclose={closeReport} onsent={() => ( isReported = true )} />
{/if}
