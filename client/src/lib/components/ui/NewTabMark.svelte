<script lang="ts">
    /**
     * Mark of a link that opens in a new tab, after its text: a small arrow for the eye, the words for a screen reader.
     *
     * @author Claude
     */
    import Icon from "./Icon.svelte";
    import * as m from "#lib/locales/messages.js";
</script>

<Icon name="external" class="inline size-3.5 opacity-70" />
<span class="sr-only">{m.common_new_tab()}</span>
