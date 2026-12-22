<script lang="ts">
    /**
     * One option of the second step, or one group of the settings of the instance (its heading then a level lower):
     * its name, an optional badge (primary for a recommended option, purple for an advanced one), what it does in one
     * line and its switch. Its rules and its fields show only while the switch is on, so the reader weighs each option
     * by its line before reading the fine print. With an `id`, its title can be reached from an index.
     *
     * @author Claude
     */
    import type { Snippet } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Toggle from "flowbite-svelte/Toggle.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";

    let {
        id,
        title,
        description,
        details,
        badge,
        badgeColor = "primary",
        disabled = false,
        checked = $bindable( false ),
        level = "h2",
        children
    }: {
        id?: string;
        title: string;
        description: string;
        details?: string;
        badge?: string;
        badgeColor?: "primary" | "purple";
        disabled?: boolean;
        checked?: boolean;
        level?: "h2" | "h3";
        children?: Snippet;
    } = $props();

    const descriptionId = $props.id();
</script>

<div class="border-b border-zinc-200 px-5 py-4.5 last:border-b-0 dark:border-zinc-800">
    <div class="flex items-start gap-4">
        <div class="flex-1">
            <Heading class="flex items-center gap-2 font-medium text-base text-inherit dark:text-inherit" tag={level} {id} tabindex={id ? -1 : undefined}>
                {title}
                {#if badge}
                    <Badge color={badgeColor} rounded>{badge}</Badge>
                {/if}
            </Heading>

            <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400" id={descriptionId}>{description}</P>
        </div>

        <Toggle
            class="mt-0.5"
            classes={{ span: "me-0" }}
            bind:checked
            {disabled}
            aria-label={title}
            aria-describedby={descriptionId}
        />
    </div>

    {#if checked && !disabled && children}
        <div class="mt-4 grid grid-cols-1 gap-4">
            {#if details}
                <P class="max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{details}</P>
            {/if}

            {@render children()}
        </div>
    {/if}
</div>
