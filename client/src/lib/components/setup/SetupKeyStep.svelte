<script lang="ts">
    /**
     * Last step of the setup page: the administrator key, shown this once, in the amber of a secret, with the copy,
     * download and "I saved it" buttons of every secret (see SecretActions); the last one, or the download, unlocks the
     * way to the management page. The download is the glowing main button until then, and the way out takes the glow after.
     * Leaving the page before that is held by SetupPage. The console command that replaces a lost key moves to a line
     * of its own rather than split at its spaces. Its frame is hand-written: the Flowbite card always renders a
     * `<div>`, and this one is a labelled `<section>`.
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
    import { ACCESS_KEY_COMMAND } from "#lib/config/settings.js";
    import SecretActions from "#lib/components/ui/SecretActions.svelte";
    import { downloadFile, focusAfterUpdate } from "#lib/utils/browser.js";

    let {
        apiKey,
        saved = $bindable(),
        blocked,
        onfinish
    }: { apiKey: string; saved: boolean; blocked: boolean; onfinish: () => void } = $props();

    const KEY_FILE = "raven-admin-key.txt";

    const titleId = $props.id();
    const hintId = `${ titleId }-hint`;
    const finishId = `${ titleId }-finish`;

    /**
     * Unlocks the way out and gives it the focus, the last thing left to do here.
     *
     * @author Claude
     */
    const confirm = (): void =>
    {
        saved = true;
        void focusAfterUpdate( finishId );
    };

    /**
     * Saves the key in a text file named after the site, which counts as saving it.
     *
     * @author Claude
     */
    const download = (): void =>
    {
        downloadFile( KEY_FILE, `${ m.setup_key_file() }\n${ apiKey }\n` );
        confirm();
    };
</script>

<Alert class="mb-5 flex items-start gap-3 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
    {#snippet icon()}
        <Icon name="alert" class="mt-0.5 size-4.5" />
    {/snippet}

    <P class="max-w-reading text-sm text-inherit dark:text-inherit">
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

        <code
                class="min-w-0 wrap-anywhere rounded-md border border-zinc-200 bg-zinc-50 px-3 py-1.5 font-mono text-sm text-zinc-950 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-50"
            >
                {apiKey}
        </code>

        <SecretActions
            text={apiKey}
            downloadLabel={m.results_secret_download()}
            savedLabel={m.common_saved_it()}
            prominent={!saved}
            ondownload={download}
            onsaved={confirm}
        />
    </div>

    <div class="grid gap-4 px-5 py-4.5">
        <div class="flex flex-wrap items-center justify-end gap-3 max-sm:flex-col max-sm:items-stretch">
            <span role="status">
                {#if !saved}
                    <P class={[ "text-sm", blocked ? "text-red-700 dark:text-red-400" : "text-zinc-600 dark:text-zinc-400" ]} id={hintId}>
                        {m.setup_key_leave()}
                    </P>
                {/if}
            </span>

            <Button
                id={finishId}
                class={`gap-2 ${ saved ? GLOW_BUTTON : "" }`}
                color={saved ? "primary" : "alternative"}
                shadow={saved}
                disabled={!saved}
                aria-describedby={!saved ? hintId : undefined}
                onclick={onfinish}
            >
                {m.setup_finish()}
                <Icon name="forward" />
            </Button>
        </div>
    </div>
</section>
