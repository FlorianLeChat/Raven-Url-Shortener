<script lang="ts">
    /**
     * One secret of a created link, the API key or the webhook secret, with its copy button beside it at every width.
     * The secret wraps instead of being cut, so the reader can check every character of what they saved. `stacked`
     * keeps the label above the secret at every width, for a label as long as a slug, and `mono` sets that
     * slug in mono.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";

    let { label, value, slug, stacked = false, mono = false }: {
        label: string;
        value: string;
        slug: string;
        stacked?: boolean;
        mono?: boolean;
    } = $props();
</script>

<div class={[ "grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5", !stacked && "sm:grid-cols-[9rem_minmax(0,1fr)_auto]" ]}>
    <dt
        class={[ "col-span-2 text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400", !stacked && "sm:col-span-1", mono && "font-mono" ]}
    >
        {label}
    </dt>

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
