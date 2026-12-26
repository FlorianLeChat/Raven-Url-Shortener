<script lang="ts">
    /**
     * Dot marking a tab or a section that holds changes not saved yet, with the words for a screen reader.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
</script>

<span class="inline-block size-2 shrink-0 rounded-full bg-primary-600 dark:bg-primary-400">
    <span class="sr-only">{m.settings_section_changed()}</span>
</span>
