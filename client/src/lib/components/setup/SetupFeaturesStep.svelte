<script lang="ts">
    /**
     * Second step of the setup page: one switch per feature of the instance, all open by default, then the button that
     * sends the setup. Nothing is saved before that button: the switches only shape the request. A refusal of the API
     * other than a wrong token says why under the card.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Toggle from "flowbite-svelte/Toggle.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { FEATURES } from "#lib/config/features.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import type { InstanceFeatures } from "#lib/api/types.js";

    let {
        features = $bindable(),
        saving,
        error,
        onback,
        onsubmit
    }: {
        features: InstanceFeatures;
        saving: boolean;
        error: string | null;
        onback: () => void;
        onsubmit: () => void;
    } = $props();

    const titleId = $props.id();
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <Heading class="sr-only" tag="h2" id={titleId}>{m.manage_instance_title()}</Heading>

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

                <Toggle
                    class="mt-0.5"
                    classes={{ span: "me-0" }}
                    bind:checked={features[ feature.key ]}
                    disabled={saving}
                    aria-label={feature.title()}
                    aria-describedby={descriptionId}
                />
            </li>
        {/each}
    </ul>

    <div role="status">
        {#if error}
            <P class="flex items-start gap-1.5 border-t border-zinc-200 px-5 py-3 text-sm text-red-700 dark:border-zinc-800 dark:text-red-400">
                <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                {error}
            </P>
        {/if}
    </div>

    <div class="flex flex-wrap justify-between gap-2 border-t border-zinc-200 px-5 py-4 dark:border-zinc-800 max-sm:flex-col-reverse">
        <Button class="gap-2" color="alternative" disabled={saving} onclick={onback}>
            <Icon name="back" />
            {m.setup_back()}
        </Button>

        <Button class={`gap-2 ${ GLOW_BUTTON }`} color="primary" shadow disabled={saving} onclick={onsubmit}>
            {#if saving}
                <Spinner class="me-1" size="4" color="gray" />
            {:else}
                <Icon name="key" />
            {/if}

            {m.setup_submit()}
        </Button>
    </div>
</section>
