<script lang="ts">
    /**
     * Password of a protected link, asked before the API tells where it leads. The message of a refused password
     * comes from the API, already translated: a wrong password and the lock after too many of them read differently.
     * A link kept on another server says so first, since the password goes there.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<form>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import ServerNotice from "./ServerNotice.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";

    let {
        error,
        checking,
        serverName = null,
        onunlock
    }: { error: string | null; serverName?: string | null; checking: boolean; onunlock: ( password: string ) => void } = $props();

    let password = $state( "" );
    let shown = $state( false );

    const isEmpty = $derived( password === "" );

    /**
     * Sends the typed password, unless the field is empty or a check is running.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const submit = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        if ( !isEmpty && !checking )
        {
            onunlock( password );
        }
    };
</script>

<PageTitle keyword={m.redirect_password_keyword()} tone="iris" title={m.redirect_password_title()} focusable />

<P class="mt-2 max-w-reading text-zinc-600 dark:text-zinc-400">{m.redirect_password_lead()}</P>

{#if serverName !== null}
    <ServerNotice name={serverName} />
{/if}

<form
    class="mt-6 grid max-w-md gap-4 rounded-xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    onsubmit={submit}
>
    <div>
        <Label class="mb-1.5" for="link-password">{m.common_password()}</Label>

        <Input
            id="link-password"
            class="pe-10"
            type={shown ? "text" : "password"}
            color={error ? "red" : "default"}
            bind:value={password}
            autocomplete="off"
            aria-invalid={error !== null}
            aria-describedby={error ? "link-password-error" : undefined}
        >
            {#snippet right()}
                <PasswordReveal bind:shown />
            {/snippet}
        </Input>

        {#if error}
            <Helper class="mt-1.5 text-red-700 dark:text-red-400" id="link-password-error" role="alert">{error}</Helper>
        {/if}
    </div>

    <Button class={`gap-2 ${ GLOW_BUTTON }`} type="submit" color="primary" shadow disabled={isEmpty || checking}>
        {#if checking}
            <Spinner class="me-1" size="4" color="gray" />
        {/if}

        {m.redirect_password_submit()}
    </Button>
</form>
