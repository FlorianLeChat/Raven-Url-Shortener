<script lang="ts">
    /**
     * Questions a visitor, a link creator or an administrator asks, folded, in a titled section for each. The management
     * page links to the last one. An address naming a question unfolds it. An
     * answer links to the page where the reader acts, or gives the address to paste in an AI assistant, on the server
     * the reader chose, then what the assistant needs besides. The durations and the contact address, beside the questions on a wide screen, are those of the
     * instance, read once the page is mounted. A search above the questions keeps those that hold every word typed, and
     * unfolds them when they are few; the search of a browser would miss a folded answer or a word typed without its
     * accents. A search without result leads back to every question. A reader who left a task finds a
     * link back to it above the title. Each answer follows the rules of the API: change it when they change.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { page } from "$app/state";
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import { normalize } from "#lib/utils/text.js";
    import { afterNavigate } from "$app/navigation";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import HelpQuestion from "./HelpQuestion.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { formatNumber } from "#lib/utils/format.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import Accordion from "flowbite-svelte/Accordion.svelte";
    import { server } from "#lib/state/api-server.svelte.js";
    import SideNote from "#lib/components/ui/SideNote.svelte";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";
    import { siteLegal } from "#lib/state/site-legal.svelte.js";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import LegalFact from "#lib/components/legal/LegalFact.svelte";
    import CommandLine from "#lib/components/ui/CommandLine.svelte";
    import WayBackLink from "#lib/components/ui/WayBackLink.svelte";
    import { ADMIN_HELP_ID, TRUSTED_LINKS_ID } from "#lib/config/legal.js";
    import LegalUnavailable from "#lib/components/legal/LegalUnavailable.svelte";
    import { ADMIN_KEY_COMMAND, SETUP_GUIDE_URL } from "#lib/config/settings.js";
    import { keyGrace, keyValidity, trustDelay, unvisitedRetention } from "#lib/utils/limits.js";

    /**
     * Most answers a search unfolds at once.
     *
     * @author Claude
     */
    const MAX_UNFOLDED = 3;

    /**
     * Path of the MCP server on the API.
     *
     * @author Claude
     */
    const MCP_PATH = "/v1/mcp";

    /**
     * Question of any group: its answer, then what may follow it, commands to copy, notes and a link.
     *
     * @author Claude
     */
    type Question = {
        id: string;
        title: () => string;
        answer: string;
        command?: string;
        commands?: { title: string; command: string; label: string }[];
        notes?: string[];
        link?: { path: string; label: string } | null;
    };

    /**
     * Address of the MCP server, and the same one as the clients that take no address alone expect it.
     *
     * @author Claude
     */
    const assistantCommands = $derived.by( () =>
    {
        const url = `${ server.url }${ MCP_PATH }`;

        return [
            { title: m.help_assistant_address(), command: url, label: m.common_copy_address() },
            { title: m.help_assistant_claude_code(), command: `claude mcp add --transport http raven ${ url }`, label: m.common_copy_command() },
            {
                title: m.help_assistant_json(),
                command: JSON.stringify( { mcpServers: { raven: { type: "http", url } } }, null, 2 ),
                label: m.help_assistant_copy_json()
            }
        ];
    } );

    const unvisited = $derived( unvisitedRetention() );

    const visitorQuestions = $derived( [
        {
            id: "warning",
            title: m.help_warning_title,
            words: m.help_warning_words(),
            answer: m.help_warning_text(),
            link: { path: resolve( `/privacy#${ TRUSTED_LINKS_ID }` ), label: m.privacy_trusted_title() }
        },
        { id: "broken", title: m.help_broken_title, words: m.help_broken_words(), answer: m.help_broken_text(), link: null },
        { id: "password", title: m.help_password_title, words: m.help_password_words(), answer: m.help_password_text(), link: null },
        {
            id: "report",
            title: m.help_report_title,
            words: m.help_report_words(),
            answer: m.help_report_text(),
            link: { path: resolve( "/report" ), label: m.report_page_title() }
        }
    ] );

    const creatorQuestions = $derived( [
        { id: "refused", title: m.help_refused_title, words: m.help_refused_words(), answer: m.help_refused_text(), link: null },
        {
            id: "manage",
            title: m.help_manage_title,
            words: m.help_manage_words(),
            answer: m.help_manage_text(),
            link: { path: resolve( "/manage" ), label: m.manage_title() }
        },
        {
            id: "lost-key",
            title: m.help_lost_key_title,
            words: m.help_lost_key_words(),
            answer: m.help_lost_key_text(),
            link: { path: resolve( "/manage" ), label: m.manage_title() }
        },
        {
            id: "expired-key",
            title: m.help_expired_key_title,
            words: m.help_expired_key_words(),
            answer: m.help_expired_key_text( { validity: keyValidity(), grace: keyGrace() } ),
            link: { path: resolve( "/manage" ), label: m.manage_title() }
        },
        {
            id: "assistant",
            title: m.help_assistant_title,
            words: m.help_assistant_words(),
            answer: m.help_assistant_text(),
            commands: assistantCommands,
            notes: [ m.help_assistant_key(), m.help_assistant_captcha() ],
            link: null
        },
        { id: "review", title: m.help_review_title, words: m.help_review_words(), answer: m.help_review_text(), link: null },
        {
            id: "trust",
            title: m.help_trust_title,
            words: m.help_trust_words(),
            answer: m.help_trust_text( { period: trustDelay() } ),
            link: { path: resolve( "/manage" ), label: m.manage_title() }
        },
        {
            id: "lifetime",
            title: m.terms_lifetime_title,
            words: m.help_lifetime_words(),
            answer: unvisited === null ? m.terms_lifetime_text_unlimited() : m.terms_lifetime_text( { delay: unvisited } ),
            link: null
        }
    ] );

    const adminQuestions = $derived( [
        { id: "admin-reviews", title: m.help_admin_reviews_title, words: m.help_admin_reviews_words(), answer: m.help_admin_reviews_text() },
        { id: "admin-level", title: m.help_admin_level_title, words: m.help_admin_level_words(), answer: m.help_admin_level_text() },
        { id: "admin-access", title: m.help_admin_access_title, words: m.help_admin_access_words(), answer: m.help_admin_access_text() },
        { id: "admin-assistant", title: m.help_admin_assistant_title, words: m.help_admin_assistant_words(), answer: m.help_admin_assistant_text() },
        { id: "admin-mail", title: m.help_admin_mail_title, words: m.help_admin_mail_words(), answer: m.help_admin_mail_text() },
        {
            id: "admin-key",
            title: m.help_admin_key_title,
            words: m.help_admin_key_words(),
            answer: m.help_admin_key_text(),
            command: ADMIN_KEY_COMMAND
        }
    ] );

    const searchId = $props.id();

    let query = $state( "" );
    let opened = $state.raw<string[]>( [] );

    const search = $derived( normalize( query ) );

    /**
     * Tells whether a question holds every word of the search, in any order.
     *
     * @param texts Title of the question, the common words for it and its answer.
     * @author Claude
     */
    const matches = ( ...texts: string[] ): boolean =>
    {
        const text = normalize( texts.join( " " ) );

        return search.split( /\s+/ ).every( ( word ) => text.includes( word ) );
    };

    const shownVisitorQuestions = $derived( visitorQuestions.filter( ( { title, words, answer } ) => matches( title(), words, answer ) ) );
    const answeredQuestions = $derived( creatorQuestions.filter( ( { id } ) => id !== "assistant" || access.features.mcp ) );
    const shownCreatorQuestions = $derived( answeredQuestions.filter( ( { title, words, answer, commands = [], notes = [] } ) =>
        matches( title(), words, answer, ...commands.map( ( command ) => command.title ), ...notes ) ) );
    const shownAdminQuestions = $derived( matches( m.help_admin_title() )
        ? adminQuestions
        : adminQuestions.filter( ( { title, words, answer } ) => matches( title(), words, answer ) ) );

    const groups = $derived( [
        { id: "visitors", title: m.help_visitors_title(), questions: shownVisitorQuestions as Question[] },
        { id: "creators", title: m.help_creators_title(), questions: shownCreatorQuestions as Question[] },
        { id: ADMIN_HELP_ID, title: m.help_admin_title(), questions: shownAdminQuestions as Question[] }
    ].filter( ( group ) => group.questions.length > 0 ) );

    const shownIds = $derived( groups.flatMap( ( group ) => group.questions.map( ( { id } ) => id ) ) );
    const count = $derived( shownIds.length );

    /**
     * Runs a search, and unfolds what it finds when few questions are left. An empty one folds every question back.
     *
     * @param text Words typed.
     * @author Claude
     */
    const find = ( text: string ): void =>
    {
        query = text;
        opened = search !== "" && count <= MAX_UNFOLDED ? shownIds : [];
    };

    /**
     * Folds or unfolds a question.
     *
     * @param id Identifier of the question.
     * @param isOpen Whether its answer shows.
     * @author Claude
     */
    const toggle = ( id: string, isOpen: boolean ): void =>
    {
        opened = isOpen ? [ ...opened, id ] : opened.filter( ( other ) => other !== id );
    };

    /**
     * Empties the search, and moves the focus to its field since the button pressed goes with the empty result.
     *
     * @author Claude
     */
    const clear = (): void =>
    {
        find( "" );
        document.getElementById( searchId )?.focus();
    };

    afterNavigate( () =>
    {
        const target = page.url.hash.slice( 1 );

        if ( shownIds.includes( target ) && !opened.includes( target ) )
        {
            toggle( target, true );
        }
    } );

    onMount( () =>
    {
        void siteLegal.load();
    } );
</script>

<article>
    <WayBackLink />

    <PageTitle keyword={m.help_keyword()} tone="iris" title={m.help_title()} />

    <P class="mt-1.5 max-w-reading text-zinc-600 dark:text-zinc-400">{m.help_lead()}</P>

    <LegalUnavailable />

    <div class="mt-6 grid grid-cols-1 items-start gap-x-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-x-16">
        <div class="min-w-0">
            <div role="search">
                <Label class="mb-1.5" for={searchId}>{m.help_search()}</Label>

                <Input id={searchId} type="search" bind:value={() => query, find} placeholder={m.help_search_placeholder()} autocomplete="off" />
            </div>

            <span class="sr-only" role="status">
                {#if search !== ""}
                    {count > 0 ? m.help_search_found( { count: formatNumber( count ) } ) : m.help_search_empty( { query: query.trim() } )}
                {/if}
            </span>

            {#if count === 0}
                <div class="mt-6 grid justify-items-start gap-3">
                    <P class="wrap-anywhere text-zinc-600 dark:text-zinc-400">{m.help_search_empty( { query: query.trim() } )}</P>

                    <Button color="alternative" onclick={clear}>{m.help_search_clear()}</Button>
                </div>
            {/if}

            {#each groups as group ( group.id )}
                <section class="mt-8 not-first-of-type:mt-10" id={group.id} aria-labelledby={`${ searchId }-${ group.id }`}>
                    <Heading class="text-xl font-semibold tracking-tight text-zinc-950 dark:text-zinc-50" tag="h2" id={`${ searchId }-${ group.id }`}>
                        {group.title}
                    </Heading>

                    <Accordion class="mt-2" flush multiple>
                        {#each group.questions as question ( question.id )}
                            <HelpQuestion
                                id={question.id}
                                title={question.title()}
                                bind:open={() => opened.includes( question.id ), ( isOpen ) => toggle( question.id, isOpen )}
                            >
                                <P class="leading-7">{question.answer}</P>

                                {#if question.command}
                                    <CommandLine command={question.command} />
                                {/if}

                                {#each question.commands ?? [] as { title, command, label } ( title )}
                                    <div class="grid gap-1.5">
                                        <P class="text-sm font-medium">{title}</P>

                                        <CommandLine {command} {label} />
                                    </div>
                                {/each}

                                {#each question.notes ?? [] as note ( note )}
                                    <P class="leading-7">{note}</P>
                                {/each}

                                {#if question.link}
                                    <P>
                                        <A class="py-0.5 font-medium text-primary-700 max-sm:min-h-11 dark:text-primary-400" href={question.link.path}>
                                            {question.link.label}
                                        </A>
                                    </P>
                                {/if}
                            </HelpQuestion>
                        {/each}
                    </Accordion>

                    {#if group.id === ADMIN_HELP_ID}
                        <P class="mt-4">
                            <A
                                class="gap-1 py-0.5 font-medium text-primary-700 max-sm:min-h-11 dark:text-primary-400"
                                href={SETUP_GUIDE_URL}
                                target="_blank"
                                rel="external noopener noreferrer"
                            >
                                {m.help_admin_guide()}
                                <NewTabMark />
                            </A>
                        </P>
                    {/if}
                </section>
            {/each}
        </div>

        <SideNote title={m.help_contact_title()}>
            <P class="text-sm text-inherit dark:text-inherit">{m.help_contact_text()} <LegalFact name="contact" /></P>
        </SideNote>
    </div>
</article>
