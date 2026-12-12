<script lang="ts">
    /**
     * Third step: the outcome of every address. The API keys and webhook secrets are only returned once, so a warning
     * offers to save them in a text file before the reader leaves. When the links carry a reminder address, a line
     * says one confirmation email is on its way to it. When no address was created, the header drops its thanks
     * and says so, and the failed rows stop promising that the other links were kept.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import FailedLink from "./FailedLink.svelte";
    import * as m from "#lib/locales/messages.js";
    import { shortUrl } from "#lib/utils/links.js";
    import CreatedLink from "./CreatedLink.svelte";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import { isSingular } from "#lib/utils/format.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { startAgain } from "#lib/utils/history.js";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { downloadFile } from "#lib/utils/browser.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";
    import StepHeader from "#lib/components/shortener/StepHeader.svelte";

    const created = $derived( shortener.results.flatMap( ( result ) => ( result.link ? [ result.link ] : [] ) ) );
    const total = $derived( shortener.results.length );
    const hasSecrets = $derived( created.some( ( link ) => link.options.apiKey || link.options.webhook?.secret ) );
    const reminderEmail = $derived( created.find( ( link ) => link.options.reminder !== null )?.options.reminder?.email ?? null );
    const allLinks = $derived( created.map( ( link ) => shortUrl( link.slug ) ).join( "\n" ) );
    const titleId = $props.id();
    const firstCreated = $derived( shortener.results.findIndex( ( result ) => result.link !== null ) );

    const hasNone = $derived( created.length === 0 );

    const lead = $derived.by( () =>
    {
        if ( hasNone )
        {
            return isSingular( total ) ? m.results_lead_none_one() : m.results_lead_none_other( { count: total } );
        }

        if ( created.length < total )
        {
            const counts = { created: created.length, count: total };

            return isSingular( created.length ) ? m.results_lead_partial_one( counts ) : m.results_lead_partial_other( counts );
        }

        return isSingular( total ) ? m.results_lead_all_one() : m.results_lead_all_other( { count: total } );
    } );

    const saveSecrets = () =>
    {
        const blocks = created.map( ( link ) => [
            shortUrl( link.slug ),
            `${ m.results_file_target() }: ${ link.url }`,
            link.options.apiKey ? `${ m.results_api_key() }: ${ link.options.apiKey }` : null,
            link.options.webhook?.secret ? `${ m.results_webhook_secret() }: ${ link.options.webhook.secret }` : null
        ].filter( ( line ) => line !== null ).join( "\n" ) );

        downloadFile( "raven-links.txt", blocks.join( "\n\n" ) + "\n" );
    };
</script>

<StepHeader
    step="results"
    keyword={hasNone ? m.results_keyword_none() : m.results_keyword()}
    title={hasNone ? m.results_title_none() : m.results_title()}
    {lead}
/>

{#if hasSecrets}
    <Alert class="mb-5 flex items-start gap-3 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
        {#snippet icon()}
            <Icon name="alert" class="mt-0.5 size-4.5" />
        {/snippet}

        <div class="flex flex-1 flex-col items-start gap-3 sm:flex-row sm:items-center">
            <p class="sm:flex-1">
                <strong class="block font-semibold">{m.results_secrets_title()}</strong>
                {m.results_secrets_text()}
            </p>

            <Button class="gap-1.5" size="xs" color="light" onclick={saveSecrets}>
                <Icon name="download" class="size-3.5" />
                {m.results_secrets_download()}
            </Button>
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
        <h2 class="flex items-center gap-2 font-semibold" id={titleId}>
            {m.results_links()}
            <Badge color="gray" rounded>{total}</Badge>
        </h2>

        {#if created.length > 0}
            <span class="ms-auto">
                <CopyButton text={allLinks} label={m.results_copy_all()} />
            </span>
        {/if}
    </div>

    <ul>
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
    <p class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_no_account()}</p>

    <Button class={`gap-2 ${ GLOW_BUTTON }`} color="primary" shadow onclick={startAgain}>
        <Icon name="add" />
        {m.results_again()}
    </Button>
</div>
