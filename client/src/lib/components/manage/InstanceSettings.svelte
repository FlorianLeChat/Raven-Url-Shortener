<script lang="ts">
    /**
     * Settings tab of the administrator: one switch per feature of the instance, the creation of links, the webhooks
     * and the MQTT brokers, then the other settings of the instance (see `AdminSettings`). A switch saves its feature
     * at once; a refusal of the API puts it back and says why under the list. The instance is read once the tab opens,
     * with the administrator API key, so the switches and the fields never show a state the API did not give. A saved
     * switch also changes what the shortener offers for the rest of the visit.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import AdminSettings from "./AdminSettings.svelte";
    import Toggle from "flowbite-svelte/Toggle.svelte";
    import { FEATURES } from "#lib/config/features.js";
    import { updateInstance } from "#lib/api/manage.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { getInstance, keyHeaders } from "#lib/api/instance.js";
    import type { Instance, InstanceFeatures } from "#lib/api/types.js";

    const titleId = $props.id();

    let features = $state<InstanceFeatures | null>( null );
    let instance = $state.raw<Instance | null>( null );
    let saving = $state<keyof InstanceFeatures | null>( null );
    let error = $state<string | null>( null );

    onMount( async () =>
    {
        const result = await getInstance( keyHeaders( { kind: "admin" }, manager.key ) );

        if ( result.ok )
        {
            instance = result.data;
            features = result.data.features;
            access.apply( result.data );
        }
        else
        {
            error = m.common_error_network();
        }
    } );

    /**
     * Saves the new state of a feature, or puts the switch back and says why the API refused it. A switch
     * pressed while another one is being saved goes back too: disabling it would drop the focus.
     *
     * @param key Feature switched.
     * @param enabled New state of the feature.
     * @author Claude
     */
    const save = async ( key: keyof InstanceFeatures, enabled: boolean ): Promise<void> =>
    {
        if ( features === null )
        {
            return;
        }

        if ( saving !== null )
        {
            features = { ...features, [ key ]: !enabled };

            return;
        }

        saving = key;
        error = null;

        const result = await updateInstance( manager.key, { [ key ]: enabled } );

        saving = null;

        if ( result.ok )
        {
            features = result.data.features;
        }
        else
        {
            features = { ...features, [ key ]: !enabled };
            error = result.error === "network" ? m.common_error_network() : result.error.message;
        }
    };
</script>

<P class="max-w-prose text-zinc-600 dark:text-zinc-400">{m.manage_instance_lead()}</P>

<section
    class="mt-4 rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <Heading class="sr-only" tag="h2" id={titleId}>{m.manage_instance_title()}</Heading>

    {#if features}
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
            {#each FEATURES as feature ( feature.key )}
                {@const descriptionId = `${ titleId }-${ feature.key }`}
                <li class="flex items-start gap-4 px-5 py-4.5">
                    <div class="flex-1">
                        <Heading class="font-medium text-base text-inherit dark:text-inherit" tag="h3">{feature.title()}</Heading>

                        <P class="mt-0.5 max-w-prose text-sm text-zinc-600 dark:text-zinc-400" id={descriptionId}>
                            {feature.description()}
                        </P>
                    </div>

                    {#if saving === feature.key}
                        <Spinner class="mt-0.5" size="4" color="gray" />
                    {/if}

                    <Toggle
                        class="mt-0.5"
                        classes={{ span: "me-0" }}
                        bind:checked={features[ feature.key ]}
                        aria-disabled={saving !== null}
                        aria-label={feature.title()}
                        aria-describedby={descriptionId}
                        onchange={() => features && save( feature.key, features[ feature.key ] )}
                    />
                </li>
            {/each}
        </ul>
    {:else if !error}
        <P class="flex items-center gap-2 px-5 py-6 text-zinc-600 dark:text-zinc-400">
            <Spinner size="4" color="gray" />
            {m.manage_settings_loading()}
        </P>
    {/if}

    <div role="status">
        {#if error}
            <P class="flex items-start gap-1.5 border-t border-zinc-200 px-5 py-3 text-sm text-red-700 dark:border-zinc-800 dark:text-red-400">
                <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                {error}
            </P>
        {/if}
    </div>
</section>

{#if instance?.settings}
    <div class="mt-6">
        <AdminSettings {instance} adminSettings={instance.settings} />
    </div>
{/if}
