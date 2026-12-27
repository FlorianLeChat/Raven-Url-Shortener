<script lang="ts">
    /**
     * First step of the setup page: the command that prints a setup token on the server, then the
     * same one for an instance in Docker, each with its copy button, and the field the operator types the token in. The API checks the token before the next step, and a refusal shows under
     * the field, which takes the focus. A token that expires meanwhile brings the operator back here the same way. Its
     * frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<form>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import CommandLine from "#lib/components/ui/CommandLine.svelte";

    let {
        token = $bindable(),
        error,
        checking,
        oncontinue
    }: { token: string; error: string | null; checking: boolean; oncontinue: () => void } = $props();

    const SETUP_COMMAND = "php bin/console app:setup-token";
    const DOCKER_PREFIX = "docker compose -f compose.production.yml exec server";

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;

    let isMissing = $state( false );

    const isEmpty = $derived( token.trim() === "" );
    const problem = $derived( isMissing && isEmpty ? m.setup_token_missing() : error );

    /**
     * Has the typed token checked, unless a check is running. An empty field says so and takes the focus.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const submit = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        isMissing = isEmpty;

        if ( isMissing )
        {
            document.getElementById( fieldId )?.focus();
        }
        else if ( !checking )
        {
            oncontinue();
        }
    };

    $effect( () =>
    {
        if ( error !== null )
        {
            void focusAfterUpdate( fieldId );
        }
    } );
</script>

<form
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    onsubmit={submit}
>
    <div class="grid grid-cols-[minmax(0,1fr)] gap-3 border-b border-zinc-200 px-5 py-4.5 dark:border-zinc-800">
        <P class="max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{m.setup_token_command()}</P>

        <CommandLine command={SETUP_COMMAND} />

        <P class="max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{m.setup_token_docker()}</P>

        <CommandLine command={`${ DOCKER_PREFIX } ${ SETUP_COMMAND }`} label={m.setup_token_docker_copy()} />
    </div>

    <div class="grid gap-1.5 px-5 py-4.5">
        <Label for={fieldId}>{m.setup_token_label()}</Label>

        <Input
            id={fieldId}
            class="font-mono"
            color={problem ? "red" : "default"}
            bind:value={token}
            autocomplete="off"
            spellcheck={false}
            aria-invalid={problem !== null}
            aria-describedby={helpId}
        />

        <Helper class={[ problem ? "text-red-700 dark:text-red-400" : "text-zinc-600 dark:text-zinc-400" ]} id={helpId} role="status">
            {problem ?? m.setup_token_help()}
        </Helper>
    </div>

    <div class="flex justify-end border-t border-zinc-200 px-5 py-4 dark:border-zinc-800 max-sm:flex-col">
        <Button class={`gap-2 ${ GLOW_BUTTON }`} type="submit" color="primary" shadow disabled={checking}>
            {m.setup_continue()}

            {#if checking}
                <Spinner size="4" color="gray" />
            {:else}
                <Icon name="forward" />
            {/if}
        </Button>
    </div>
</form>
