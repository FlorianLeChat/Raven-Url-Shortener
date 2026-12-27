<script lang="ts">
    /**
     * Fields of the password option: the password and its confirmation, each with a button showing both. A field turns
     * red once the reader typed in it, or tried to create the links, like the webhook and broker addresses: an option
     * just switched on is empty, not wrong. A red field is also marked invalid and described by the message saying what
     * to fix.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";

    const options = $derived( shortener.options );
    const isTooShort = $derived( options.passwordProblem === "length" && ( shortener.pressedEarly || options.password !== "" ) );
    const isUnconfirmed = $derived( options.passwordConfirmation === "" );
    const isMismatch = $derived( options.passwordProblem === "mismatch" && ( shortener.pressedEarly || !isUnconfirmed ) );

    let showPassword = $state( false );
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <Label class="mb-1.5" for="password">{m.common_password()}</Label>

        <Input
            id="password"
            class="pe-10"
            type={showPassword ? "text" : "password"}
            color={isTooShort ? "red" : "default"}
            bind:value={options.password}
            autocomplete="new-password"
            aria-invalid={isTooShort}
            aria-describedby="password-help"
        >
            {#snippet right()}
                <PasswordReveal bind:shown={showPassword} field={m.common_password()} />
            {/snippet}
        </Input>

        <Helper class={[ "mt-1.5", isTooShort && "text-red-700 dark:text-red-400" ]} id="password-help">
            {m.options_password_help()}
        </Helper>
    </div>

    <div>
        <Label class="mb-1.5" for="password-confirmation">{m.options_password_confirmation()}</Label>

        <Input
            id="password-confirmation"
            class="pe-10"
            type={showPassword ? "text" : "password"}
            color={isMismatch ? "red" : "default"}
            bind:value={options.passwordConfirmation}
            autocomplete="new-password"
            aria-invalid={isMismatch}
            aria-describedby={isMismatch ? "password-mismatch" : undefined}
        >
            {#snippet right()}
                <PasswordReveal bind:shown={showPassword} field={m.options_password_confirmation()} />
            {/snippet}
        </Input>

        {#if isMismatch}
            <Helper class="mt-1.5 text-red-700 dark:text-red-400" id="password-mismatch">
                {isUnconfirmed ? m.options_password_unconfirmed() : m.options_password_mismatch()}
            </Helper>
        {/if}
    </div>
</div>
