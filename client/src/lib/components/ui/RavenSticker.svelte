<script lang="ts">
    /**
     * The raven of the logo without its tile, cut out as a sticker with its white border, so it can stand on the page or
     * perch on a card in both themes. The caller sets its height, and the width follows. It is decorative: the text
     * beside it says what matters.
     *
     * @author Claude
     */
    import { asset } from "$app/paths";

    let { class: className = "" }: { class?: string } = $props();
</script>

<img class={[ "w-auto", className ]} src={asset( "assets/images/raven-sticker.svg" )} alt="" width="118" height="104" />
