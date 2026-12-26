<script lang="ts">
    /**
     * Reason why the settings were not saved, in red, shown beside the button that saves them so it stays in view.
     *
     * @author Claude
     */
    import Icon from "#lib/components/ui/Icon.svelte";

    let { problem }: { problem: string } = $props();
</script>

<span class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
    {problem}
</span>
