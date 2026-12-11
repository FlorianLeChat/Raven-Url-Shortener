<script lang="ts">
    /**
     * Decorative filled mark of a network from `config/brands.ts`, the counterpart of the stroke `Icon` for the
     * logos a stroke cannot draw. It is always hidden from assistive technologies: the control holding it carries the
     * accessible name.
     *
     * @author Claude
     */
    import { BRANDS, type BrandName } from "#lib/config/brands.js";

    let { name, class: className = "size-4" }: { name: BrandName; class?: string } = $props();
</script>

<svg class={[ "shrink-0", className ]} fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
    <path d={BRANDS[ name ]} />
</svg>
