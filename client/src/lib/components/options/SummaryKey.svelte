<script lang="ts">
    /**
     * Key entry of the options summary and of the results a key may still unlock, set out as the promo code of a checkout: a discreet "Administrator or access
     * key" row that opens a field and an "Apply" button, placed by the summary. An
     * administrator types the administrator API key there, the holder of an access key their own; the API tells which
     * kind it is (see `identifyKey()`). The administrator API key lifts every closed feature, the anti-robot check, the
     * rate limit and the checks of the addresses, and an access key lifts what its capabilities say. The row opens by
     * itself while the creation of links is closed, since only that key can lift it. Once recognized, the row gives way
     * to a badge naming the kind of key, a line on what it lifts and a button removing it. With the administrator API
     * key and the link management on, a second line says each link gets its own management key, whatever was chosen.
     * The key is kept for this visit only, never stored by the browser, as the line under the field says unless the
     * parent gives another one (`hint`).
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";

    let { hint }: { hint?: string } = $props();

    const regionId = $props.id();
    const inputId = `${ regionId }-key`;
    const helpId = `${ regionId }-help`;
    const forgetId = `${ regionId }-forget`;
    const toggleId = `${ regionId }-toggle`;

    let open = $state( !access.canCreate );
    let draft = $state( "" );
    let shown = $state( false );
    let checking = $state( false );
    let error = $state<string | null>( null );

    /**
     * Opens the entry and moves the focus to its field, or to the button removing the key once one is applied.
     *
     * @author Claude
     */
    export const focusKey = (): void =>
    {
        open = true;
        void focusAfterUpdate( access.identity ? forgetId : inputId );
    };

    /**
     * Has the API recognize the key typed, or says why it refused it. An empty field asks for a key.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const apply = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        if ( draft.trim() === "" )
        {
            error = m.manage_key_missing();
            void focusAfterUpdate( inputId );

            return;
        }

        checking = true;
        error = null;

        const refusal = await access.unlock( draft );

        checking = false;

        if ( refusal === null )
        {
            draft = "";
            await focusAfterUpdate( forgetId );
        }
        else
        {
            error = refusal === "network" ? m.common_error_network() : m.summary_key_invalid();
        }
    };

    /**
     * Forgets the key and moves the focus to the button that opens its field, since the one pressed is gone.
     *
     * @author Claude
     */
    const forget = (): void =>
    {
        access.forget();
        void focusAfterUpdate( toggleId );
    };
</script>

<div class="border-t border-zinc-200 dark:border-zinc-800">
    <div role="status">
        {#if access.identity}
            <div class="grid gap-1.5 px-4 py-3">
                <div class="flex items-center gap-2">
                    <Icon name="key" class="size-4 shrink-0 text-zinc-600 dark:text-zinc-400" />

                    <Badge color={access.isAdmin ? "purple" : "green"} rounded>
                        {access.isAdmin ? m.summary_key_admin() : m.summary_key_access()}
                    </Badge>

                    <Button
                        id={forgetId}
                        class="ms-auto min-h-11 sm:min-h-0"
                        size="xs"
                        color="alternative"
                        onclick={forget}
                    >
                        {m.summary_key_forget()}
                    </Button>
                </div>

                <P class="text-xs text-zinc-600 dark:text-zinc-400">
                    {access.isAdmin ? m.summary_key_admin_text() : m.summary_key_access_text()}
                </P>

                {#if access.isAdmin && shortener.options.apiManagement}
                    <P class="text-xs text-zinc-600 dark:text-zinc-400">{m.summary_key_admin_management()}</P>
                {/if}
            </div>
        {/if}
    </div>

    {#if !access.identity}
        <Button
            id={toggleId}
            class="w-full justify-between gap-3 rounded-none border-0 in-[:is(aside,section)>div:last-child]:not-aria-expanded:rounded-b-xl px-4 py-3 text-start text-sm font-medium text-zinc-600 focus-within:ring-inset dark:text-zinc-400"
            color="alternative"
            aria-expanded={open}
            aria-controls={regionId}
            onclick={() => ( open = !open )}
        >
            <span class="flex min-w-0 items-center gap-2">
                <Icon name="key" class="size-4 shrink-0" />
                <span class="min-w-0 wrap-anywhere">{m.summary_key_label()}</span>
            </span>

            <Icon name={open ? "chevronUp" : "chevronDown"} />
        </Button>

        <form class="px-4 pt-3 pb-4" id={regionId} hidden={!open} onsubmit={apply}>
            <div class="flex items-stretch gap-2">
                <div class="min-w-0 grow">
                    <Label class="sr-only" for={inputId}>{m.summary_key_label()}</Label>

                    <Input
                        id={inputId}
                        class="pe-10 font-mono placeholder:font-sans"
                        type={shown ? "text" : "password"}
                        color={error ? "red" : "default"}
                        bind:value={draft}
                        oninput={() => ( error = null )}
                        autocomplete="off"
                        placeholder={m.summary_key_placeholder()}
                        aria-invalid={error !== null}
                        aria-describedby={helpId}
                    >
                        {#snippet right()}
                            <PasswordReveal bind:shown />
                        {/snippet}
                    </Input>
                </div>

                <Button class="shrink-0 gap-2" type="submit" color="alternative" disabled={checking}>
                    {#if checking}
                        <Spinner class="me-1" size="4" color="gray" />
                    {/if}

                    {m.summary_key_apply()}
                </Button>
            </div>

            <Helper class={[ "mt-1.5", error && "text-red-700 dark:text-red-400" ]} id={helpId} role="status">
                {error ?? hint ?? m.summary_key_help()}
            </Helper>
        </form>
    {/if}
</div>
