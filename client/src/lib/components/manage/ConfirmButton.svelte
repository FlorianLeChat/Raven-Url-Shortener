<script lang="ts">
    /**
     * Button confirming an action the page has just asked about, beside its cancel button. The question takes the place
     * of the button that asked it, so the second click of a double click lands here: the button stays disabled for half
     * a second, and that click does nothing. A destructive action is written in red.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import type { IconName } from "#lib/config/icons.js";
    import { DANGER_BUTTON } from "#lib/config/buttons.js";

    let {
        label,
        running,
        icon,
        destructive = false,
        size = "xs",
        onclick
    }: {
        label: string;
        running: boolean;
        icon?: IconName;
        destructive?: boolean;
        size?: "xs" | "sm" | "md";
        onclick: () => void;
    } = $props();

    /**
     * Longest pause between the two clicks of a double click, in milliseconds.
     *
     * @author Claude
     */
    const DOUBLE_CLICK_DELAY = 500;

    let isReady = $state( false );

    onMount( () =>
    {
        const timer = setTimeout( () => ( isReady = true ), DOUBLE_CLICK_DELAY );

        return () => clearTimeout( timer );
    } );
</script>

<Button
    class={[ size === "xs" ? "min-h-11 gap-1.5 sm:min-h-0" : "gap-2", destructive && DANGER_BUTTON ]}
    {size}
    color="alternative"
    disabled={!isReady || running}
    {onclick}
>
    {#if running}
        <Spinner size="4" color="gray" />
    {:else if icon}
        <Icon name={icon} class={size === "xs" ? "size-3.5" : undefined} />
    {/if}

    {label}
</Button>
