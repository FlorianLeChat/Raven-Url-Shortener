<script lang="ts">
    /**
     * What the key of a managed link holds, in its Key tab, since it applies to every link of that key: the reminder
     * address, which says whether it is confirmed, and the replacement of the key, which asks once more with the number
     * of links it reaches. Its webhook and its MQTT broker show with their host and whether they still receive events,
     * and can be changed in place (see DestinationForm) or removed after a question. Without one, a row adds it while
     * the instance opens the feature. The API refuses to change a disabled link, or a reported one waiting for its
     * review, so the card stays locked meanwhile and says why; a trust request waiting for its review locks the address
     * alone for the creator.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import ActionRow from "./ActionRow.svelte";
    import * as m from "#lib/locales/messages.js";
    import SettingField from "./SettingField.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { keyValidity } from "#lib/utils/limits.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import DestinationForm from "./DestinationForm.svelte";
    import { ISSUED_KEYS_ID } from "#lib/config/manage.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import type { Link, ManagedLink } from "#lib/api/types.js";
    import { formatNumber, isSingular } from "#lib/utils/format.js";
    import { manager, type DestinationDraft } from "#lib/state/manager.svelte.js";
    import { describeLock, isLinkLocked, isAwaitingTrust } from "#lib/utils/manage.js";
    import { listKeyLinks, removeDestination, replaceLinkPart } from "#lib/api/manage.js";

    let { link }: { link: ManagedLink } = $props();

    const titleId = $props.id();
    const noticeId = `${ titleId }-notice`;
    const reminder = $derived( link.options.reminder );
    const isLocked = $derived( isLinkLocked( link ) );

    /**
     * Webhook and MQTT broker of the key, named by their host alone, since their address may hold a token.
     *
     * @author Claude
     */
    const destinations = $derived( [
        {
            key: "webhookUrl" as const,
            kind: "webhook" as const,
            label: m.options_webhook_title(),
            target: link.options.webhook,
            canAdd: access.canUseWebhooks || manager.role === "admin",
            purpose: m.options_webhook_description()
        },
        {
            key: "mqttUrl" as const,
            kind: "mqtt" as const,
            label: m.options_mqtt_title(),
            target: link.options.mqtt,
            canAdd: access.canUseMqtt || manager.role === "admin",
            purpose: m.options_mqtt_description()
        }
    ].map( ( { target, purpose, ...destination } ) =>
    {
        if ( !target )
        {
            return { ...destination, isSet: false, description: purpose };
        }

        const state = target.enabled ? m.common_active() : m.manage_state_disabled();

        return { ...destination, isSet: true, description: `${ new URL( target.url ).host } · ${ state }` };
    } ) );

    let notice = $state<string | null>( null );

    /**
     * Identifier of the button that opens the form of a destination, which takes the focus back once it closes.
     *
     * @param kind Destination of the button.
     * @author Claude
     */
    const editId = ( kind: DestinationDraft[ "kind" ] ): string => `${ titleId }-${ kind }`;

    /**
     * Opens the form of a destination on its saved values, or empty for a new one.
     *
     * @param kind Destination to edit.
     * @author Claude
     */
    const edit = ( kind: DestinationDraft[ "kind" ] ): void =>
    {
        const { mqtt, webhook } = link.options;
        const target = kind === "webhook" ? webhook : mqtt;

        const values = {
            url: target?.url ?? "",
            topic: mqtt?.topic ?? "",
            format: webhook?.format ?? "generic" as const,
            events: [ ...target?.events ?? [] ],
            username: "",
            password: ""
        };

        notice = null;
        manager.destinationDraft = { linkId: link.id, kind, isNew: !target, values, saved: JSON.stringify( values ) };
    };

    /**
     * Closes the form without saving.
     *
     * @param kind Destination being edited.
     * @author Claude
     */
    const cancel = ( kind: DestinationDraft[ "kind" ] ): void =>
    {
        manager.destinationDraft = null;
        void focusAfterUpdate( editId( kind ) );
    };

    /**
     * Shows the key with its new destination, and moves the focus to the secret of the webhook when the API issued one,
     * since it is shown once, or to the line saying the destination is saved.
     *
     * @param data Link as the API returned it.
     * @param label Name of the destination.
     * @author Claude
     */
    const keep = ( data: Link, label: string ): void =>
    {
        const hasSecret = Boolean( data.options.webhook?.secret );

        manager.destinationDraft = null;
        manager.update( data );
        notice = m.manage_destination_saved( { name: label } );
        void focusAfterUpdate( hasSecret ? ISSUED_KEYS_ID : noticeId );
    };

    let keyLinkCount = $state<number | null>( null );

    const reminderHelp = $derived.by( () =>
    {
        if ( reminder === null )
        {
            return m.manage_setting_reminder_unset();
        }

        return reminder.confirmed ? m.manage_setting_reminder_confirmed() : m.manage_setting_reminder_pending();
    } );

    const keyQuestion = $derived.by( () =>
    {
        if ( keyLinkCount === null )
        {
            return m.manage_action_key_question();
        }

        return isSingular( keyLinkCount )
            ? m.manage_action_key_question_one( { slug: link.slug } )
            : m.manage_action_key_question_other( { count: formatNumber( keyLinkCount ) } );
    } );

    /**
     * Shows the key without the destination removed, and moves the focus to the line saying so, since its row is gone.
     *
     * @param data Link as the API returned it.
     * @param label Name of the destination.
     * @author Claude
     */
    const forget = ( data: Link, label: string ): void =>
    {
        manager.update( data );
        notice = m.manage_destination_removed( { name: label } );
        void focusAfterUpdate( noticeId );
    };

    /**
     * Counts the links the key manages, for the question to say how many its replacement reaches. Without an answer the
     * question goes without the number.
     *
     * @author Claude
     */
    const countKeyLinks = async (): Promise<void> =>
    {
        const links = await listKeyLinks( link.id, manager.key, 1 );

        keyLinkCount = links.ok ? links.data.total : null;
    };
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
            {m.manage_key_settings_title()}
        </Heading>

        <P class="mt-1 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">
            {describeLock( link ) ?? m.manage_key_settings_lead()}
        </P>
    </div>

    <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
        <SettingField
            field="reminderEmail"
            type="email"
            label={m.manage_setting_reminder()}
            help={reminderHelp}
            initial={reminder?.email ?? ""}
            isSet={reminder !== null}
            disabled={isLocked || isAwaitingTrust( link )}
        />

        <ActionRow
            title={m.manage_action_key()}
            description={m.manage_action_key_help( { validity: keyValidity() } )}
            label={m.manage_action_key_run()}
            confirmation={{ question: keyQuestion, label: m.manage_action_key_confirm() }}
            icon="key"
            disabled={isLocked}
            prepare={countKeyLinks}
            run={() => replaceLinkPart( link.id, manager.key, "api-key" )}
            success={() => m.manage_action_key_done()}
            ondone={( data ) => manager.update( data )}
        />

        {#each destinations as destination ( destination.key )}
            {#if manager.destinationDraft?.linkId === link.id && manager.destinationDraft.kind === destination.kind}
                <DestinationForm
                    bind:draft={manager.destinationDraft}
                    title={destination.label}
                    disabled={isLocked}
                    ondone={( data ) => keep( data, destination.label )}
                    oncancel={() => cancel( destination.kind )}
                />
            {:else if destination.isSet}
                <ActionRow
                    title={destination.label}
                    description={destination.description}
                    label={m.manage_setting_remove()}
                    confirmation={{ question: m.manage_destination_remove_question( { name: destination.label } ), label: m.manage_setting_remove() }}
                    icon="trash"
                    destructive
                    disabled={isLocked}
                    run={() => removeDestination( link.id, manager.key, destination.key )}
                    ondone={( data ) => forget( data, destination.label )}
                >
                    {#snippet extra()}
                        <Button
                            id={editId( destination.kind )}
                            color="alternative"
                            disabled={isLocked}
                            aria-label={m.common_named_action( { action: m.keys_edit(), name: destination.label } )}
                            onclick={() => edit( destination.kind )}
                        >
                            {m.keys_edit()}
                        </Button>
                    {/snippet}
                </ActionRow>
            {:else if destination.canAdd}
                <div class="grid gap-3 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                    <div class="min-w-0">
                        <Heading class="text-sm font-medium text-zinc-950 dark:text-zinc-50" tag="h3">{destination.label}</Heading>

                        <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{destination.description}</P>
                    </div>

                    <Button
                        id={editId( destination.kind )}
                        class="gap-2"
                        color="alternative"
                        disabled={isLocked}
                        aria-label={m.common_named_action( { action: m.addresses_add(), name: destination.label } )}
                        onclick={() => edit( destination.kind )}
                    >
                        <Icon name="add" />
                        {m.addresses_add()}
                    </Button>
                </div>
            {/if}
        {/each}

        {#if notice}
            <P class="flex items-start gap-1.5 px-4 py-3 text-sm text-zinc-950 dark:text-zinc-50" id={noticeId} role="status" tabindex={-1}>
                <Icon name="check" class="mt-0.5 size-3.5 shrink-0 text-primary-700 dark:text-primary-400" />
                {notice}
            </P>
        {/if}
    </div>
</section>
