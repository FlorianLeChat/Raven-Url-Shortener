<script lang="ts">
    /**
     * Second step of the setup page: one switch per feature of the instance, all open by default, then the button that
     * leads to the other settings. Nothing is saved here: the switches only shape the request the last step sends.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Toggle from "flowbite-svelte/Toggle.svelte";
    import { FEATURES } from "#lib/config/features.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import type { InstanceFeatures } from "#lib/api/types.js";

    let {
        features = $bindable(),
        onback,
        oncontinue
    }: {
        features: InstanceFeatures;
        onback: () => void;
        oncontinue: () => void;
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
            {const descriptionId = $derived( `${ titleId }-${ feature.key }` );}
            <li class="flex items-start gap-4 px-5 py-4.5">
                <div class="min-w-0 flex-1 wrap-anywhere">
                    <Heading class="font-medium text-base text-inherit dark:text-inherit" tag="h3">{feature.title()}</Heading>

                    <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400" id={descriptionId}>
                        {feature.description()}
                    </P>
                </div>

                <Toggle
                    class="mt-0.5"
                    classes={{ span: "me-0" }}
                    bind:checked={features[ feature.key ]}
                    aria-label={feature.title()}
                    aria-describedby={descriptionId}
                />
            </li>
        {/each}
    </ul>

    <div class="flex flex-wrap justify-between gap-2 border-t border-zinc-200 px-5 py-4 dark:border-zinc-800 max-sm:flex-col-reverse">
        <Button class="gap-2" color="alternative" onclick={onback}>
            <Icon name="back" />
            {m.setup_back()}
        </Button>

        <Button class={`gap-2 ${ GLOW_BUTTON }`} color="primary" shadow onclick={oncontinue}>
            {m.setup_continue()}
            <Icon name="forward" />
        </Button>
    </div>
</section>
