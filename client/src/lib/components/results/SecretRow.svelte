<script lang="ts">
    /**
     * One secret of a created link, the API key or the webhook secret, with its copy button beside it at every width.
     * The secret wraps instead of being cut, so the reader can check every character of what they saved.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";

    let { label, value, slug }: { label: string; value: string; slug: string } = $props();
</script>

<div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 sm:grid-cols-[9rem_minmax(0,1fr)_auto]">
    <dt class="col-span-2 text-sm text-zinc-600 sm:col-span-1 dark:text-zinc-400">{label}</dt>

    <dd class="min-w-0">
        <code
            class={[
                "block rounded-md border border-zinc-200 bg-white px-2.5 py-1.5 font-mono text-xs wrap-anywhere",
                "dark:border-zinc-700 dark:bg-zinc-950"
            ]}
        >
            {value}
        </code>
    </dd>

    <dd>
        <CopyButton text={value} label={m.results_copy_secret( { label, slug } )} iconOnly />
    </dd>
</div>
