<script lang="ts">
    /**
     * Last step of the setup page: the administrator key, shown this once, in the amber of a secret, with its copy
     * and download buttons, then a checkbox the operator ticks once the key is kept somewhere safe, which unlocks the
     * way to the home page. Leaving the page before it is ticked is held by SetupPage. The console command that
     * replaces a lost key moves to a line of its own rather than split at its spaces. Its frame is hand-written: the
     * Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { downloadFile } from "#lib/utils/browser.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { ACCESS_KEY_COMMAND } from "#lib/config/settings.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";

    let {
        apiKey,
        saved = $bindable(),
        blocked,
        onfinish
    }: { apiKey: string; saved: boolean; blocked: boolean; onfinish: () => void } = $props();

    const KEY_FILE = "raven-admin-key.txt";

    const titleId = $props.id();
    const hintId = `${ titleId }-hint`;

    /**
     * Saves the key in a text file named after the site.
     *
     * @author Claude
     */
    const download = (): void =>
    {
        downloadFile( KEY_FILE, `${ m.setup_key_file() }\n${ apiKey }\n` );
    };
</script>

<Alert class="mb-5 flex items-start gap-3 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
    {#snippet icon()}
        <Icon name="alert" class="mt-0.5 size-4.5" />
    {/snippet}

    <P class="text-sm text-inherit dark:text-inherit">
        <strong class="block font-semibold">{m.setup_key_title()}</strong>
        {m.setup_key_text_before()}
        <code class="inline-block max-w-full font-mono wrap-anywhere">{ACCESS_KEY_COMMAND}</code>{m.setup_key_text_after()}
    </P>
</Alert>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="grid grid-cols-[minmax(0,1fr)] gap-3 border-b border-zinc-200 px-5 py-4.5 dark:border-zinc-800">
        <Heading class="flex items-center gap-2 font-semibold text-base text-inherit dark:text-inherit" tag="h2" id={titleId}>
            <Icon name="key" class="size-4" />
            {m.setup_key_label()}
        </Heading>

        <div class="flex flex-wrap items-center gap-2">
            <code
                class="min-w-0 flex-1 basis-72 wrap-anywhere rounded-md border border-zinc-200 bg-zinc-50 px-3 py-1.5 font-mono text-sm text-zinc-950 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-50"
            >
                {apiKey}
            </code>

            <div class="flex items-center gap-2 max-sm:w-full max-sm:*:flex-1">
                <CopyButton text={apiKey} label={m.setup_key_copy()} />

                <Button class="min-h-11 gap-1.5 sm:min-h-0" size="xs" color="alternative" onclick={download}>
                    <Icon name="download" class="size-3.5" />
                    {m.setup_key_download()}
                </Button>
            </div>
        </div>
    </div>

    <div class="grid gap-4 px-5 py-4.5">
        <Checkbox
            class="mt-0.5 shrink-0"
            classes={{ div: "items-start font-normal text-zinc-950 dark:text-zinc-50" }}
            bind:checked={saved}
        >
            {m.setup_key_saved()}
        </Checkbox>

        <div class="flex flex-wrap items-center justify-end gap-3 max-sm:flex-col max-sm:items-stretch">
            <span role="status">
                {#if blocked && !saved}
                    <P class="text-sm text-red-700 dark:text-red-400" id={hintId}>{m.setup_key_leave()}</P>
                {/if}
            </span>

            <Button
                class={`gap-2 ${ GLOW_BUTTON }`}
                color="primary"
                shadow
                disabled={!saved}
                aria-describedby={blocked && !saved ? hintId : undefined}
                onclick={onfinish}
            >
                {m.setup_finish()}
                <Icon name="forward" />
            </Button>
        </div>
    </div>
</section>
