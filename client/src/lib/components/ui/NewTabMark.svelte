<script lang="ts">
    /**
     * Mark of a link that opens in a new tab, after its text: a small arrow for the eye, the words for a screen reader.
     * The arrow sits an eighth of an em under the baseline, which centres it on the capitals of the text.
     *
     * @author Claude
     */
    import Icon from "./Icon.svelte";
    import * as m from "#lib/locales/messages.js";
</script>

<Icon name="external" class="inline size-3.5 align-[-0.125em]" />
<span class="sr-only">{m.common_new_tab()}</span>
