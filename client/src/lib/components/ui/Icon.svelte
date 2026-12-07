<script lang="ts">
    /**
     * Decorative stroke icon of the site set. It is always hidden from assistive technologies: the
     * control holding it carries the accessible name.
     *
     * @author Claude
     */
    import { ICONS, type IconName } from "#lib/config/icons.js";

    let { name, class: className = "size-4" }: { name: IconName; class?: string } = $props();
</script>

<svg
    class={[ "shrink-0", className ]}
    fill="none"
    stroke="currentColor"
    viewBox="0 0 24 24"
    aria-hidden="true"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
>
    <path d={ICONS[ name ]} />
</svg>
