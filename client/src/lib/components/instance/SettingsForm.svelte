<script lang="ts">
    /**
     * Card of the settings of the instance, shared by the setup page and the Settings tab of the administrator. Its
     * rows come in five sections, each under a tinted band: the site (its address, its legal facts, its personal data, the analytics), its
     * protection (the anti-robot check, Google Safe Browsing, the check of the target addresses, the trusted domains,
     * the private API, the rate limits, the link passwords, the limits of the links), the links and their keys (the
     * slugs, the reserved words, the expiry dates, the destinations, the management keys, the unvisited links, the
     * statistics), the reports and the trust requests, and the mail and notifications of the operator (the mail server,
     * the webhook, the MQTT broker). A row that can be off has its switch, and its fields once on. The card edits the
     * settings it is bound to and saves nothing: the parent sends them from the footer it renders, which needs no
     * hairline: every row closes on one. The card shows one section at a time, chosen in the index beside it, or the
     * rows of every section a search finds by their title, their line or their fields: the settings are many screens
     * long otherwise. The other rows stay in the page, hidden, so nothing typed is lost. The parent may add a test
     * under the fields of the mail server (`mailTest`) and the release of a slug under the rules of the slugs
     * (`slugRelease`), and puts the switches of the features in a first section (`features`), told which rows a search
     * shows. The index marks the sections the parent says hold
     * changes (`changed`), and a security level is told to the parent (`onlevel`), which offers to undo it. The card takes the name of the visible title the parent gives (`labelledby`), or holds one of its own for
     * screen readers alone.
     *
     * The sensitive rows start with a choice of security level, which fills their fields, and the first row of the
     * protection sets them all at once, those of the other sections included. Most of the values a level
     * fills stay folded under it, unless a search is on, one of them was refused or no level matches them (see
     * FoldedValues).
     *
     * With `onreset`, a row away from the defaults of a new instance ends with a button that restores them, and so does
     * the band of a section holding one, except during a search, which shows only some of its rows. The parent restores
     * them, and gives the button of the features (`featuresReset`).
     *
     * A refusal of the API turns the field it names red; it opens the section of the first of them and moves the focus
     * there, and the footer, given the reason, says to fix them; it gives any other as it is. A limit another one defeats
     * is counted in the footer too (`check`), with a button that leads to the first one, since it may sit in a row, or a
     * section, out of view. Its frame is hand-written: the
     * Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import McpFields from "./McpFields.svelte";
    import { tick, type Snippet } from "svelte";
    import LinesInput from "./LinesInput.svelte";
    import SmtpFields from "./SmtpFields.svelte";
    import * as m from "#lib/locales/messages.js";
    import { SvelteMap } from "svelte/reactivity";
    import LegalFields from "./LegalFields.svelte";
    import { normalize } from "#lib/utils/text.js";
    import FoldedValues from "./FoldedValues.svelte";
    import PresetPicker from "./PresetPicker.svelte";
    import ReportFields from "./ReportFields.svelte";
    import SettingInput from "./SettingInput.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import NumberSetting from "./NumberSetting.svelte";
    import PrivacyFields from "./PrivacyFields.svelte";
    import SettingsIndex from "./SettingsIndex.svelte";
    import { formatNumber } from "#lib/utils/format.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { QUIET_BUTTON } from "#lib/config/buttons.js";
    import AnalyticsFields from "./AnalyticsFields.svelte";
    import LinkQuotaFields from "./LinkQuotaFields.svelte";
    import RateLimitFields from "./RateLimitFields.svelte";
    import SettingCheckbox from "./SettingCheckbox.svelte";
    import CustomSlugFields from "./CustomSlugFields.svelte";
    import PrivateApiFields from "./PrivateApiFields.svelte";
    import StatisticsFields from "./StatisticsFields.svelte";
    import TargetCheckFields from "./TargetCheckFields.svelte";
    import LinkPasswordFields from "./LinkPasswordFields.svelte";
    import OperatorMqttFields from "./OperatorMqttFields.svelte";
    import SafeBrowsingFields from "./SafeBrowsingFields.svelte";
    import ManagementKeyFields from "./ManagementKeyFields.svelte";
    import UnvisitedLinkFields from "./UnvisitedLinkFields.svelte";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import { findLimitWarnings } from "#lib/utils/limit-warnings.js";
    import { setNumberProblems } from "#lib/state/number-problems.js";
    import { setNumberWarnings } from "#lib/state/number-warnings.js";
    import OperatorWebhookFields from "./OperatorWebhookFields.svelte";
    import OptionSection from "#lib/components/options/OptionSection.svelte";
    import { PRESET_ROWS, PRESET_TITLES, SECURITY_LEVELS, type PresetRow, type SecurityLevel } from "#lib/config/presets.js";
    import {
        isRowOff,
        findLevel,
        isAtLevel,
        applyLevel,
        limitRange,
        areDefaults,
        findFieldError,
        type SettingsSecrets
    } from "#lib/utils/settings.js";
    import {
        HELPER_TONE,
        SETTING_ROWS,
        ROW_KEYWORDS,
        OPTION_FIELDS,
        SETTING_RANGES,
        GDPR_RETENTION,
        SETTINGS_SECTIONS,
        type SettingPath
    } from "#lib/config/settings.js";

    let {
        settings = $bindable(),
        secrets,
        errors: refusals,
        error,
        section: chosen = $bindable(),
        disabled = false,
        labelledby,
        features,
        featuresReset,
        mailTest,
        slugRelease,
        changed,
        onreset,
        onlevel,
        footer
    }: {
        settings: InstanceSettingsInput;
        secrets: SettingsSecrets;
        errors: Record<string, string>;
        error: string | null;
        section?: string | null;
        disabled?: boolean;
        labelledby?: string;
        features?: Snippet<[ ( title: string ) => boolean ]>;
        featuresReset?: Snippet;
        mailTest?: Snippet;
        slugRelease?: Snippet;
        changed?: string[];
        onreset?: ( paths: SettingPath[] ) => void;
        onlevel?: ( before: InstanceSettingsInput, after: InstanceSettingsInput ) => void;
        footer: Snippet<[ string | null, Snippet, boolean ]>;
    } = $props();

    const titleId = $props.id();
    const levelHelpId = `${ titleId }-level`;
    const firstSection = () => ( features ? SETTINGS_SECTIONS.features : SETTINGS_SECTIONS.site ).id;

    /**
     * Settings of each row whose values stay folded under its security level.
     *
     * @author Claude
     */
    const FOLDED_PATHS = {
        targetCheck: SETTING_ROWS.protection.targetCheck,
        rateLimits: SETTING_ROWS.protection.rateLimits,
        passwords: SETTING_ROWS.protection.passwords,
        quotas: SETTING_ROWS.protection.quotas,
        slugs: SETTING_ROWS.links.slugs,
        keys: SETTING_ROWS.links.keys,
        reports: SETTING_ROWS.reports.reports
    };

    /**
     * Row whose values stay folded under its security level. In the protection, its values hold their own button back
     * to the defaults, and a row that is only a switch has none: the band of the section restores them all.
     *
     * @author Claude
     */
    type FoldedRow = keyof typeof FOLDED_PATHS;

    /**
     * Hairline under a row of the card, which an option inside it leaves to the row.
     *
     * @author Claude
     */
    const ROW = "border-b border-zinc-200 dark:border-zinc-800 *:border-b-0";

    let card = $state<HTMLElement | null>( null );
    let marksField = $state( false );
    let query = $state( "" );
    let rangeErrors = $state.raw<Record<string, string>>( {} );
    let matches = $state.raw<string[]>( [] );
    let refused = $state.raw<string[]>( [] );

    const errors = $derived( { ...refusals, ...rangeErrors } );
    const problems = new SvelteMap<string, string>();
    const warnings = $derived( findLimitWarnings( settings ) );
    const warningCount = $derived( Object.keys( warnings ).length );
    const hasRangeError = $derived( Object.keys( rangeErrors ).some( ( path ) => problems.has( path ) ) );
    const problem = $derived( error || hasRangeError ? ( marksField ? m.settings_fields_invalid() : error ) : null );
    const isKnown = $derived( Object.values( SETTINGS_SECTIONS ).some( ( { id } ) => id === chosen ) );
    const opened = $derived( isKnown && chosen ? chosen : firstSection() );
    const overallLevel = $derived( findLevel( settings, PRESET_ROWS ) );
    const overallHelp = $derived( SECURITY_LEVELS.find( ( { value } ) => value === overallLevel )?.help() ?? "" );
    const differingRows = $derived( PRESET_ROWS
        .filter( ( row ) => !isAtLevel( settings, [ row ], "normal" ) )
        .map( ( row ) =>
        {
            const level = SECURITY_LEVELS.find( ( { value } ) => value === findLevel( settings, [ row ] ) )?.label() ?? m.settings_level_row_custom();

            return m.settings_level_row( { title: PRESET_TITLES[ row ](), level: isRowOff( settings, row ) ? m.settings_level_row_off() : level } );
        } ) );
    const words = $derived( normalize( query ) );
    const current = $derived( words === "" ? opened : null );

    /**
     * Tells whether a row shows: every row of the open section, or the ones a search found.
     *
     * @param title Title of the row.
     * @author Claude
     */
    const isRowShown = ( title: string ): boolean => words === "" || matches.includes( title );

    /**
     * Tells whether a section shows: the open one, or every section holding a row a search found.
     *
     * @param id Identifier of the title of the section.
     * @author Claude
     */
    const isSectionShown = ( id: string ): boolean =>
    {
        if ( words === "" )
        {
            return id === opened;
        }

        return readRows( `[data-section="${ id }"] [data-setting]` ).some( ( title ) => matches.includes( title ) );
    };

    /**
     * Tells whether settings can go back to their defaults.
     *
     * @param paths Paths of the settings.
     * @author Claude
     */
    const canReset = ( paths: SettingPath[] ): boolean => onreset !== undefined && !areDefaults( settings, secrets, paths );

    /**
     * Sets rows to a security level.
     *
     * @param rows Rows of the form.
     * @param level Security level picked.
     * @author Claude
     */
    const setLevel = ( rows: PresetRow[], level: SecurityLevel ): void =>
    {
        const before = $state.snapshot( settings );
        const after = applyLevel( before, rows, level );

        settings = after;
        onlevel?.( before, after );
    };

    /**
     * Reads the titles of the rows a selector names.
     *
     * @param selector Selector of the rows.
     * @author Claude
     */
    const readRows = ( selector: string ): string[] =>
        [ ...card?.querySelectorAll<HTMLElement>( selector ) ?? [] ].map( ( row ) => row.dataset.setting ?? "" );

    /**
     * Finds the rows about some words, in any order: the ones holding them all in their title, the name of a field or
     * their other words (see ROW_KEYWORDS), or else the ones whose explanations mention them. The label of a choice
     * holds its explanation, so it does not count as a name.
     *
     * @param text Words searched, normalized.
     * @returns Titles of the rows.
     * @author Claude
     */
    const findRows = ( text: string ): string[] =>
    {
        const searched = text.split( /\s+/ );
        const rows = [ ...card?.querySelectorAll<HTMLElement>( "[data-setting]" ) ?? [] ];
        const holdsAll = ( content: string ): boolean => searched.every( ( word ) => normalize( content ).includes( word ) );

        const named = rows.filter( ( row ) =>
        {
            const labels = [ ...row.querySelectorAll( "legend, label:not(:has([type=radio]))" ) ].map( ( label ) => label.textContent );
            const keywords = ROW_KEYWORDS.find( ( { title } ) => title() === row.dataset.setting )?.words() ?? "";

            return [ row.dataset.setting ?? "", row.dataset.fields ?? "", keywords, ...labels ].some( holdsAll );
        } );

        const found = named.length > 0 ? named : rows.filter( ( row ) => holdsAll( row.textContent ) );

        return found.map( ( row ) => row.dataset.setting ?? "" );
    };

    /**
     * Names the fields of an option, which the search finds even while the option is off and hides them.
     *
     * @param option Option of the settings.
     * @author Claude
     */
    const readFields = ( option: keyof typeof OPTION_FIELDS ): string => OPTION_FIELDS[ option ].map( ( label ) => label() ).join( " " );

    setNumberProblems( problems );
    setNumberWarnings( () => warnings );

    /**
     * Refuses to send numbers out of their range: their fields turn red and the first one takes the focus, as after a
     * refusal of the API. Call it before each save.
     *
     * @returns Whether a number has to be fixed first.
     * @author Claude
     */
    export const refusesNumbers = (): boolean =>
    {
        rangeErrors = Object.fromEntries( problems );

        return problems.size > 0;
    };

    /**
     * Opens a section, brings it to the top and moves the focus to its title.
     *
     * @param id Identifier of the title of the section.
     * @author Claude
     */
    const open = async ( id: string ): Promise<void> =>
    {
        query = "";
        chosen = id;
        await tick();

        const title = document.getElementById( id );

        title?.scrollIntoView( { block: "start" } );
        title?.focus( { preventScroll: true } );
    };

    /**
     * Opens the section of the first limit another one defeats, and moves the focus to its field.
     *
     * @author Claude
     */
    const checkFirst = async (): Promise<void> =>
    {
        const field = card?.querySelector<HTMLElement>( "[data-warning]" );

        query = "";
        chosen = field?.closest<HTMLElement>( "[data-section]" )?.dataset.section ?? chosen;
        await tick();
        field?.focus();
    };

    $effect( () =>
    {
        matches = words === "" ? [] : findRows( words );
    } );

    $effect( () =>
    {
        const hasRefusedField = Object.keys( errors ).length > 0;

        void tick().then( async () =>
        {
            const fields = hasRefusedField ? [ ...card?.querySelectorAll<HTMLElement>( "[aria-invalid=true]" ) ?? [] ] : [];
            const sections = fields.map( ( field ) => field.closest<HTMLElement>( "[data-section]" )?.dataset.section ?? "" );

            refused = [ ...new Set( sections ) ];
            marksField = fields.length > 0;

            if ( marksField )
            {
                query = "";
                chosen = sections[ 0 ];
                await tick();
                fields[ 0 ].focus();
            }
        } );
    } );
</script>

{#snippet resetButton( label: string, title: string, paths: SettingPath[], isQuiet = true )}
    <Button
        class={[ "min-h-11 shrink-0 gap-1.5 sm:min-h-0", isQuiet && QUIET_BUTTON ]}
        size="xs"
        color="alternative"
        {disabled}
        aria-label={m.settings_reset_named( { label, title } )}
        onclick={() => onreset?.( paths )}
    >
        <Icon name={label === m.settings_clear() ? "close" : "refresh"} class="size-3.5" />
        {label}
    </Button>
{/snippet}

{#snippet section( { id, title }: { id: string; title: () => string }, rows: Record<string, SettingPath[]> = {}, action?: Snippet )}
    {@const paths = Object.values( rows ).flat()}
    <div class="flex min-h-13 flex-wrap items-center justify-between gap-x-4 border-b border-zinc-200 bg-zinc-50 px-5 py-1.5 dark:border-zinc-800 dark:bg-zinc-950/60">
        <Heading class="w-auto min-w-0 flex-1 basis-32 text-sm font-semibold text-zinc-950 max-sm:scroll-mt-16 dark:text-zinc-50" tag="h3" {id} tabindex={-1}>
            {title()}
        </Heading>

        {#if words === "" && canReset( paths )}
            {@render resetButton( m.settings_reset_section(), title(), paths, false )}
        {:else if words === ""}
            {@render action?.()}
        {/if}
    </div>
{/snippet}

{#snippet reset( title: string, paths: SettingPath[], label = m.settings_reset() )}
    {#if canReset( paths )}
        <div class="px-5 pb-3">
            {@render resetButton( label, title, paths )}
        </div>
    {/if}
{/snippet}

{#snippet levelOf( row: PresetRow, title: string )}
    <PresetPicker
        legend={m.settings_level_of( { title } )}
        level={findLevel( settings, [ row ] )}
        {disabled}
        onpick={( level ) => setLevel( [ row ], level )}
    />
{/snippet}

{#snippet security()}
    <PresetPicker
        legend={m.settings_level_all()}
        level={overallLevel}
        differing={differingRows}
        {disabled}
        describedby={levelHelpId}
        onpick={( level ) => setLevel( PRESET_ROWS, level )}
    />

    <P class="max-w-reading text-sm text-zinc-600 empty:hidden dark:text-zinc-400" id={levelHelpId}>{overallHelp}</P>
{/snippet}

{#snippet check()}
    <div class={[ "w-full empty:absolute", HELPER_TONE.warning ]} role="status">
        {#if warningCount > 0}
            <span class="flex flex-wrap items-center gap-x-3 text-sm">
                <span class="flex items-center gap-1.5">
                    <Icon name="alert" class="size-3.5 shrink-0" />
                    {m.settings_warnings( { count: formatNumber( warningCount ) } )}
                </span>

                <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={() => void checkFirst()}>{m.settings_warnings_show()}</Button>
            </span>
        {/if}
    </div>
{/snippet}

{#snippet folded( row: FoldedRow, title: string, fields: Snippet )}
    {@const paths: string[] = FOLDED_PATHS[ row ]}
    <FoldedValues
        {title}
        isCustom={findLevel( settings, [ row ] ) === null}
        hasWarning={Object.keys( warnings ).some( ( field ) => paths.some( ( path ) => field.startsWith( path ) ) )}
        isForced={words !== "" || Object.keys( errors ).some( ( field ) => paths.some( ( path ) => field.startsWith( path ) ) )}
    >
        {@render fields()}

        {#if row in SETTING_ROWS.protection && canReset( FOLDED_PATHS[ row ] )}
            <div>
                {@render resetButton( m.settings_reset(), title, FOLDED_PATHS[ row ] )}
            </div>
        {/if}
    </FoldedValues>
{/snippet}

{#snippet plainRow( title: string, description: string | null, content: Snippet )}
    <div class="px-5 py-4.5">
        <Heading class="font-medium text-base text-inherit dark:text-inherit" tag="h4">{title}</Heading>

        {#if description !== null}
            <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{description}</P>
        {/if}

        <div class="mt-4 grid gap-4">
            {@render content()}
        </div>
    </div>
{/snippet}

{#snippet website()}
    <SettingInput
        label={m.settings_website_url()}
        type="url"
        bind:value={settings.frontendUrl}
        placeholder="https://"
        mono
        error={findFieldError( errors, "frontendUrl" )}
        {disabled}
    />
{/snippet}

{#snippet legal()}
    <LegalFields bind:value={settings.legal} {errors} {disabled} />
{/snippet}

{#snippet privacy()}
    <PrivacyFields bind:settings {disabled} />
{/snippet}

{#snippet reservedSlugs()}
    <LinesInput
        label={m.settings_slugs_reserved()}
        bind:value={settings.reservedSlugs}
        rows={5}
        help={m.settings_slugs_reserved_help()}
        error={findFieldError( errors, "reservedSlugs" )}
        {disabled}
    />
{/snippet}

{#snippet trustRequests()}
    <div class="grid gap-4 sm:grid-cols-2">
        <NumberSetting
            label={m.settings_trust_requests_delay()}
            help={m.settings_trust_requests_delay_help()}
            bind:value={settings.trustRequests.delayDays}
            range={SETTING_RANGES.trustDelay}
            {errors}
            path="trustRequests.delayDays"
            {disabled}
        />

        <NumberSetting
            label={m.settings_trust_requests_retention()}
            help={m.settings_trust_requests_retention_help()}
            bind:value={settings.trustRequests.retentionDays}
            range={limitRange( SETTING_RANGES.archiveDays, GDPR_RETENTION.archive, settings.privacy.gdpr )}
            {errors}
            path="trustRequests.retentionDays"
            {disabled}
        />
    </div>
{/snippet}

{#snippet expiration()}
    <div class="sm:max-w-80">
        <NumberSetting
            label={m.settings_expiration_days()}
            help={m.settings_expiration_days_help()}
            bind:value={settings.expirationDays}
            range={SETTING_RANGES.expirationDays}
            {errors}
            path="expirationDays"
            {disabled}
        />
    </div>
{/snippet}

{#snippet destinationLimit()}
    {@render levelOf( "destinations", m.settings_destinations() )}

    <div class="sm:max-w-56">
        <NumberSetting
            label={m.settings_rate_limits_webhook()}
            help={m.settings_rate_limits_webhook_help()}
            bind:value={settings.rateLimits.webhook}
            range={SETTING_RANGES.webhookRate}
            {errors}
            path="rateLimits.webhook"
            {disabled}
        />
    </div>

    <SettingCheckbox
        label={m.settings_destinations_tls_ports()}
        help={m.settings_destinations_tls_ports_help()}
        bind:checked={settings.mqttTlsPortsOnly}
        {disabled}
    />
{/snippet}

{#snippet trustedDomains()}
    <LinesInput
        label={m.settings_trusted_domains_list()}
        bind:value={settings.trustedDomains}
        rows={3}
        help={m.settings_trusted_domains_help()}
        error={findFieldError( errors, "trustedDomains" )}
        placeholder="example.org"
        {disabled}
    />
{/snippet}

{#snippet passwords()}
    {@render levelOf( "passwords", m.settings_passwords() )}

    {@render folded( "passwords", m.settings_passwords(), passwordFields )}
{/snippet}

{#snippet passwordFields()}
    <LinkPasswordFields bind:value={settings.rateLimits} {errors} {disabled} />
{/snippet}

{#snippet linkQuotas()}
    {@render levelOf( "quotas", m.settings_quotas() )}

    {@render folded( "quotas", m.settings_quotas(), quotaFields )}
{/snippet}

{#snippet quotaFields()}
    <LinkQuotaFields bind:value={settings.linkQuotas} {errors} {disabled} />
{/snippet}

{#snippet targetCheckFields()}
    <TargetCheckFields bind:value={settings.targetCheck} {errors} {disabled} />
{/snippet}

{#snippet rateLimitFields()}
    <RateLimitFields bind:value={settings.rateLimits} {errors} {disabled} />
{/snippet}

{#snippet slugs()}
    {@render levelOf( "slugs", m.settings_custom_slugs() )}

    {@render folded( "slugs", m.settings_custom_slugs(), slugFields )}

    {@render slugRelease?.()}
{/snippet}

{#snippet slugFields()}
    <div class="grid gap-4 sm:grid-cols-2">
        <NumberSetting
            label={m.settings_random_slugs_length()}
            help={m.settings_random_slugs_length_help()}
            bind:value={settings.randomSlugLength}
            range={SETTING_RANGES.randomSlugLength}
            {errors}
            path="randomSlugLength"
            {disabled}
        />
    </div>

    <CustomSlugFields bind:value={settings.customSlugs} {errors} {disabled} />
{/snippet}

{#snippet managementKeys()}
    {@render levelOf( "keys", m.settings_keys() )}

    {@render folded( "keys", m.settings_keys(), managementKeyFields )}
{/snippet}

{#snippet managementKeyFields()}
    <div class="sm:max-w-56">
        <NumberSetting
            label={m.settings_keys_limit()}
            bind:value={settings.maxLinksPerKey}
            range={SETTING_RANGES.linksPerKey}
            {errors}
            path="maxLinksPerKey"
            {disabled}
        />
    </div>

    <ManagementKeyFields bind:value={settings.managementKeys} {errors} {disabled} />
{/snippet}

{#snippet reports()}
    {@render levelOf( "reports", m.settings_reports() )}

    {@render folded( "reports", m.settings_reports(), reportFields )}
{/snippet}

{#snippet reportFields()}
    <ReportFields bind:value={settings.reports} isGdpr={settings.privacy.gdpr} {errors} {disabled} />
{/snippet}

{#snippet statistics()}
    <StatisticsFields bind:value={settings.statistics} {errors} {disabled} />
{/snippet}

<div class="@container">
    <div class="flex flex-col gap-4 @3xl:grid @3xl:grid-cols-[13rem_minmax(0,1fr)] @3xl:gap-8">
        <SettingsIndex bind:query hasFeatures={features !== undefined} {current} {refused} {changed} onselect={( id ) => void open( id )} />

        <section
            bind:this={card}
            class="overflow-clip rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
            aria-labelledby={labelledby ?? titleId}
        >
            {#if labelledby === undefined}
                <Heading class="sr-only" tag="h2" id={titleId}>{m.settings_title()}</Heading>
            {/if}

            {#if features}
                <div data-section={SETTINGS_SECTIONS.features.id} hidden={!isSectionShown( SETTINGS_SECTIONS.features.id )}>
                    {@render section( SETTINGS_SECTIONS.features, {}, featuresReset )}

                    {@render features( isRowShown )}
                </div>
            {/if}

            <div data-section={SETTINGS_SECTIONS.site.id} hidden={!isSectionShown( SETTINGS_SECTIONS.site.id )}>
                {@render section( SETTINGS_SECTIONS.site, SETTING_ROWS.site )}

                <div class={ROW} data-setting={m.settings_website()} hidden={!isRowShown( m.settings_website() )}>
                    {@render plainRow( m.settings_website(), m.settings_website_description(), website )}
                </div>

                <div class={ROW} data-setting={m.settings_legal()} hidden={!isRowShown( m.settings_legal() )}>
                    {@render plainRow( m.settings_legal(), m.settings_legal_description(), legal )}
                    {@render reset( m.settings_legal(), SETTING_ROWS.site.legal, m.settings_clear() )}
                </div>

                <div class={ROW} data-setting={m.settings_privacy()} hidden={!isRowShown( m.settings_privacy() )}>
                    {@render plainRow( m.settings_privacy(), m.settings_privacy_description(), privacy )}
                    {@render reset( m.settings_privacy(), SETTING_ROWS.site.privacy )}
                </div>

                <div
                    class={ROW}
                    data-setting={m.settings_analytics()}
                    data-fields={readFields( "analytics" )}
                    hidden={!isRowShown( m.settings_analytics() )}
                >
                    <OptionSection
                        title={m.settings_analytics()}
                        description={m.settings_analytics_description()}
                        level="h4"
                        bind:checked={settings.analytics.enabled}
                    >
                        <AnalyticsFields bind:value={settings.analytics} isGdpr={settings.privacy.gdpr} {errors} {disabled} />
                    </OptionSection>
                    {@render reset( m.settings_analytics(), SETTING_ROWS.site.analytics )}
                </div>
            </div>

            <div data-section={SETTINGS_SECTIONS.protection.id} hidden={!isSectionShown( SETTINGS_SECTIONS.protection.id )}>
                {@render section( SETTINGS_SECTIONS.protection, SETTING_ROWS.protection )}

                <div class={ROW} data-setting={m.settings_level_all()} hidden={!isRowShown( m.settings_level_all() )}>
                    {@render plainRow( m.settings_level_all(), m.settings_level_all_description(), security )}
                </div>

                <div class={ROW} data-setting={m.settings_captcha()} hidden={!isRowShown( m.settings_captcha() )}>
                    <OptionSection
                        title={m.settings_captcha()}
                        description={m.settings_captcha_description()}
                        level="h4"
                        bind:checked={settings.captcha.enabled}
                    />
                </div>

                <div
                    class={ROW}
                    data-setting={m.settings_safe_browsing()}
                    data-fields={readFields( "safe_browsing" )}
                    hidden={!isRowShown( m.settings_safe_browsing() )}
                >
                    <OptionSection
                        title={m.settings_safe_browsing()}
                        description={m.settings_safe_browsing_description()}
                        details={m.settings_safe_browsing_details()}
                        level="h4"
                        bind:checked={settings.safeBrowsing.enabled}
                    >
                        {@render levelOf( "safeBrowsing", m.settings_safe_browsing() )}

                        <SafeBrowsingFields bind:value={settings.safeBrowsing} {errors} hasKey={secrets.safeBrowsingKey} {disabled} />
                    </OptionSection>
                    {@render reset( m.settings_safe_browsing(), SETTING_ROWS.protection.safeBrowsing )}
                </div>

                <div
                    class={ROW}
                    data-setting={m.settings_target_check()}
                    data-fields={readFields( "target_check" )}
                    hidden={!isRowShown( m.settings_target_check() )}
                >
                    <OptionSection
                        title={m.settings_target_check()}
                        description={m.settings_target_check_description()}
                        level="h4"
                        bind:checked={settings.targetCheck.enabled}
                    >
                        {@render levelOf( "targetCheck", m.settings_target_check() )}

                        {@render folded( "targetCheck", m.settings_target_check(), targetCheckFields )}
                    </OptionSection>
                </div>

                <div class={ROW} data-setting={m.settings_trusted_domains()} hidden={!isRowShown( m.settings_trusted_domains() )}>
                    {@render plainRow( m.settings_trusted_domains(), m.settings_trusted_domains_description(), trustedDomains )}
                    {@render reset( m.settings_trusted_domains(), SETTING_ROWS.protection.trustedDomains )}
                </div>

                <div
                    class={ROW}
                    data-setting={m.settings_private_api()}
                    data-fields={readFields( "private_api" )}
                    hidden={!isRowShown( m.settings_private_api() )}
                >
                    <OptionSection
                        title={m.settings_private_api()}
                        description={m.settings_private_api_description()}
                        level="h4"
                        bind:checked={settings.privateApi.enabled}
                    >
                        <PrivateApiFields bind:value={settings.privateApi} {errors} hasKey={secrets.privateApiKey} {disabled} />
                    </OptionSection>
                    {@render reset( m.settings_private_api(), SETTING_ROWS.protection.privateApi )}
                </div>

                <div class={ROW} data-setting={m.settings_mcp()} data-fields={readFields( "mcp" )} hidden={!isRowShown( m.settings_mcp() )}>
                    <OptionSection
                        title={m.settings_mcp()}
                        description={m.settings_mcp_description()}
                        level="h4"
                        bind:checked={settings.mcp.enabled}
                    >
                        <McpFields bind:value={settings.mcp} {errors} isSearched={words !== ""} {disabled} />
                    </OptionSection>
                    {@render reset( m.settings_mcp(), SETTING_ROWS.protection.mcp )}
                </div>

                <div
                    class={ROW}
                    data-setting={m.settings_rate_limits()}
                    data-fields={readFields( "rate_limits" )}
                    hidden={!isRowShown( m.settings_rate_limits() )}
                >
                    <OptionSection
                        title={m.settings_rate_limits()}
                        description={m.settings_rate_limits_description()}
                        level="h4"
                        bind:checked={settings.rateLimits.enabled}
                    >
                        {@render levelOf( "rateLimits", m.settings_rate_limits() )}

                        {@render folded( "rateLimits", m.settings_rate_limits(), rateLimitFields )}
                    </OptionSection>
                </div>

                <div class={ROW} data-setting={m.settings_passwords()} hidden={!isRowShown( m.settings_passwords() )}>
                    {@render plainRow( m.settings_passwords(), m.settings_passwords_description(), passwords )}
                </div>

                <div class={ROW} data-setting={m.settings_quotas()} hidden={!isRowShown( m.settings_quotas() )}>
                    {@render plainRow( m.settings_quotas(), m.settings_quotas_description(), linkQuotas )}
                </div>
            </div>

            <div data-section={SETTINGS_SECTIONS.links.id} hidden={!isSectionShown( SETTINGS_SECTIONS.links.id )}>
                {@render section( SETTINGS_SECTIONS.links, SETTING_ROWS.links )}

                <div class={ROW} data-setting={m.settings_custom_slugs()} hidden={!isRowShown( m.settings_custom_slugs() )}>
                    {@render plainRow( m.settings_custom_slugs(), m.settings_custom_slugs_description(), slugs )}
                    {@render reset( m.settings_custom_slugs(), SETTING_ROWS.links.slugs )}
                </div>

                <div class={ROW} data-setting={m.settings_slugs()} hidden={!isRowShown( m.settings_slugs() )}>
                    {@render plainRow( m.settings_slugs(), m.settings_slugs_description(), reservedSlugs )}
                    {@render reset( m.settings_slugs(), SETTING_ROWS.links.reservedSlugs )}
                </div>

                <div class={ROW} data-setting={m.settings_expiration()} hidden={!isRowShown( m.settings_expiration() )}>
                    {@render plainRow( m.settings_expiration(), m.settings_expiration_description(), expiration )}
                    {@render reset( m.settings_expiration(), SETTING_ROWS.links.expiration )}
                </div>

                <div class={ROW} data-setting={m.settings_destinations()} hidden={!isRowShown( m.settings_destinations() )}>
                    {@render plainRow( m.settings_destinations(), m.settings_destinations_description(), destinationLimit )}
                    {@render reset( m.settings_destinations(), SETTING_ROWS.links.destinations )}
                </div>

                <div class={ROW} data-setting={m.settings_keys()} hidden={!isRowShown( m.settings_keys() )}>
                    {@render plainRow( m.settings_keys(), m.settings_keys_description(), managementKeys )}
                    {@render reset( m.settings_keys(), SETTING_ROWS.links.keys )}
                </div>

                <div
                    class={ROW}
                    data-setting={m.settings_unvisited()}
                    data-fields={readFields( "unvisited" )}
                    hidden={!isRowShown( m.settings_unvisited() )}
                >
                    <OptionSection
                        title={m.settings_unvisited()}
                        description={m.settings_unvisited_description()}
                        level="h4"
                        bind:checked={settings.unvisitedLinks.enabled}
                    >
                        <UnvisitedLinkFields bind:value={settings.unvisitedLinks} {errors} {disabled} />
                    </OptionSection>
                    {@render reset( m.settings_unvisited(), SETTING_ROWS.links.unvisited )}
                </div>

                <div class={ROW} data-setting={m.settings_statistics()} hidden={!isRowShown( m.settings_statistics() )}>
                    {@render plainRow( m.settings_statistics(), null, statistics )}
                    {@render reset( m.settings_statistics(), SETTING_ROWS.links.statistics )}
                </div>
            </div>

            <div data-section={SETTINGS_SECTIONS.reports.id} hidden={!isSectionShown( SETTINGS_SECTIONS.reports.id )}>
                {@render section( SETTINGS_SECTIONS.reports, SETTING_ROWS.reports )}

                <div class={ROW} data-setting={m.settings_reports()} hidden={!isRowShown( m.settings_reports() )}>
                    {@render plainRow( m.settings_reports(), m.settings_reports_description(), reports )}
                    {@render reset( m.settings_reports(), SETTING_ROWS.reports.reports )}
                </div>

                <div class={ROW} data-setting={m.settings_trust_requests()} hidden={!isRowShown( m.settings_trust_requests() )}>
                    {@render plainRow( m.settings_trust_requests(), m.settings_trust_requests_description(), trustRequests )}
                    {@render reset( m.settings_trust_requests(), SETTING_ROWS.reports.trustRequests )}
                </div>
            </div>

            <div data-section={SETTINGS_SECTIONS.notifications.id} hidden={!isSectionShown( SETTINGS_SECTIONS.notifications.id )}>
                {@render section( SETTINGS_SECTIONS.notifications, SETTING_ROWS.notifications )}

                <div
                    class={ROW}
                    data-setting={m.settings_smtp()}
                    data-fields={readFields( "smtp" )}
                    hidden={!isRowShown( m.settings_smtp() )}
                >
                    <OptionSection
                        title={m.settings_smtp()}
                        description={m.settings_smtp_description()}
                        level="h4"
                        bind:checked={settings.smtp.enabled}
                    >
                        <SmtpFields bind:value={settings.smtp} {errors} hasPassword={secrets.smtpPassword} {disabled} />

                        {@render mailTest?.()}
                    </OptionSection>
                    {@render reset( m.settings_smtp(), SETTING_ROWS.notifications.smtp )}
                </div>

                <div
                    class={ROW}
                    data-setting={m.settings_webhook()}
                    data-fields={readFields( "webhook" )}
                    hidden={!isRowShown( m.settings_webhook() )}
                >
                    <OptionSection
                        title={m.settings_webhook()}
                        description={m.settings_webhook_description()}
                        level="h4"
                        bind:checked={settings.operatorWebhook.enabled}
                    >
                        <OperatorWebhookFields
                            bind:value={settings.operatorWebhook}
                            {errors}
                            hasSecret={secrets.webhookSecret}
                            {disabled}
                        />
                    </OptionSection>
                    {@render reset( m.settings_webhook(), SETTING_ROWS.notifications.webhook )}
                </div>

                <div
                    class={ROW}
                    data-setting={m.settings_mqtt()}
                    data-fields={readFields( "mqtt" )}
                    hidden={!isRowShown( m.settings_mqtt() )}
                >
                    <OptionSection
                        title={m.settings_mqtt()}
                        description={m.settings_mqtt_description()}
                        level="h4"
                        bind:checked={settings.operatorMqtt.enabled}
                    >
                        <OperatorMqttFields bind:value={settings.operatorMqtt} {errors} hasPassword={secrets.mqttPassword} {disabled} />
                    </OptionSection>
                    {@render reset( m.settings_mqtt(), SETTING_ROWS.notifications.mqtt )}
                </div>
            </div>

            <P class="px-5 text-sm text-zinc-600 not-empty:py-6 dark:text-zinc-400" role="status">
                {#if words !== "" && matches.length === 0}
                    {m.settings_search_empty( { query: query.trim() } )}
                {/if}
            </P>

            <span class="sr-only" role="status">
                {#if matches.length > 0}
                    {m.settings_search_found( { count: formatNumber( matches.length ) } )}
                {/if}
            </span>

            {@render footer( problem, check, current !== SETTINGS_SECTIONS.features.id && ( words === "" || matches.length > 0 ) )}
        </section>
    </div>
</div>
