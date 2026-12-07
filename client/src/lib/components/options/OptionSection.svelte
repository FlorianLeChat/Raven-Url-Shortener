<script lang="ts">
    /**
     * One option of the second step: its name, an optional badge (primary for a recommended option, gray for an
     * advanced one), what it does and its switch. The fields of the option show only while the switch is on.
     *
     * @author Claude
     */
    import type { Snippet } from "svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Toggle from "flowbite-svelte/Toggle.svelte";

    let {
        title,
        description,
        badge,
        badgeColor = "primary",
        disabled = false,
        checked = $bindable( false ),
        children
    }: {
        title: string;
        description: string;
        badge?: string;
        badgeColor?: "primary" | "gray";
        disabled?: boolean;
        checked?: boolean;
        children?: Snippet;
    } = $props();

    const descriptionId = $props.id();
</script>

<div class="border-b border-zinc-200 px-5 py-4.5 last:border-b-0 dark:border-zinc-800">
    <div class="flex items-start gap-4">
        <div class="flex-1">
            <h2 class="flex items-center gap-2 font-medium">
                {title}
                {#if badge}
                    <Badge color={badgeColor} rounded>{badge}</Badge>
                {/if}
            </h2>

            <p class="mt-0.5 max-w-prose text-sm text-zinc-600 dark:text-zinc-400" id={descriptionId}>{description}</p>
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
        <div class="mt-4 grid gap-4">
            {@render children()}
        </div>
    {/if}
</div>
