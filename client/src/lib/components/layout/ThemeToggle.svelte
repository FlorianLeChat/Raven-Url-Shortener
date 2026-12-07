<script lang="ts">
    /**
     * Switch between the light and the dark theme. Its name describes the theme it leads to. The switch runs inside
     * a view transition, so the page crossfades from one theme to the other, and the icon pops in at its new
     * shape; a reader who asked to reduce motion gets both at once.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { backOut } from "svelte/easing";
    import { scale } from "svelte/transition";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { theme } from "#lib/state/theme.svelte.js";
    import { prefersReducedMotion } from "svelte/motion";
    import { runViewTransition } from "#lib/utils/motion.js";

    const iconDuration = $derived( prefersReducedMotion.current ? 0 : 320 );

    onMount( () => theme.sync() );
</script>

<Button
    class="size-10 p-0 lg:size-9"
    size="sm"
    color="light"
    onclick={() => runViewTransition( "theme", () => theme.toggle() )}
    aria-label={theme.dark ? m.header_theme_light() : m.header_theme_dark()}
>
    {#key theme.dark}
        <span class="grid place-items-center" in:scale={{ start: 0.3, duration: iconDuration, easing: backOut }}>
            <Icon name={theme.dark ? "sun" : "moon"} />
        </span>
    {/key}
</Button>
