<script lang="ts">
    /**
     * First step of the setup page: the command that prints a setup token on the server, with its copy button, and
     * the field the operator types the token in. The token is only checked by the API at the end of the setup, so a
     * refusal brings the operator back here with its message under the field, which takes the focus.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<form>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import CopyButton from "#lib/components/ui/CopyButton.svelte";

    let {
        token = $bindable(),
        error,
        oncontinue
    }: { token: string; error: string | null; oncontinue: () => void } = $props();

    const SETUP_COMMAND = "php bin/console app:setup-token";

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;

    const canContinue = $derived( token.trim() !== "" );

    /**
     * Moves on to the features once a token is typed.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const submit = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        if ( canContinue )
        {
            oncontinue();
        }
    };

    onMount( () =>
    {
        if ( error !== null )
        {
            document.getElementById( fieldId )?.focus();
        }
    } );
</script>

<form
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    onsubmit={submit}
>
    <div class="grid grid-cols-[minmax(0,1fr)] gap-3 border-b border-zinc-200 px-5 py-4.5 dark:border-zinc-800">
        <P class="text-sm text-zinc-600 dark:text-zinc-400">{m.setup_token_command()}</P>

        <div class="flex items-stretch gap-2">
            <code class="flex min-w-0 flex-1 items-center rounded-md border border-zinc-200 bg-zinc-50 px-3 font-mono text-sm text-zinc-950 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-50">
                <span class="py-1.5 wrap-anywhere">{SETUP_COMMAND}</span>
            </code>

            <CopyButton text={SETUP_COMMAND} label={m.setup_token_copy()} iconOnly />
        </div>
    </div>

    <div class="grid gap-1.5 px-5 py-4.5">
        <Label for={fieldId}>{m.setup_token_label()}</Label>

        <Input
            id={fieldId}
            class="font-mono"
            color={error ? "red" : "default"}
            bind:value={token}
            autocomplete="off"
            spellcheck={false}
            aria-invalid={error !== null}
            aria-describedby={helpId}
        />

        <Helper class={[ error ? "text-red-700 dark:text-red-400" : "text-zinc-600 dark:text-zinc-400" ]} id={helpId} role="status">
            {error ?? m.setup_token_help()}
        </Helper>
    </div>

    <div class="flex justify-end border-t border-zinc-200 px-5 py-4 dark:border-zinc-800 max-sm:flex-col">
        <Button class={`gap-2 ${ GLOW_BUTTON }`} type="submit" color="primary" shadow disabled={!canContinue}>
            {m.setup_continue()}
            <Icon name="forward" />
        </Button>
    </div>
</form>
