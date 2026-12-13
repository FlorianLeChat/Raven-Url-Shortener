<script lang="ts">
    /**
     * Key entry of the options summary, set out as the promo code of a checkout: a discreet "Have a key?" row that
     * opens a field and an "Apply" button, between the options turned on and the consent. An administrator types the
     * administrator API key there, the holder of an access key their own; the API tells which kind it is (see
     * `identifyKey()`). The administrator API key lifts every closed feature, the anti-robot check, the rate limit and
     * the checks of the addresses, and an access key lifts what its capabilities say. The row opens by itself while
     * the creation of links is closed, since only that key can lift it. Once recognized, the row gives way to a badge
     * naming the kind of key, a line on what it lifts and a button removing it. The key is kept for this visit only,
     * never stored by the browser.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";

    const regionId = $props.id();
    const inputId = `${ regionId }-key`;
    const helpId = `${ regionId }-help`;

    let open = $state( !access.canCreate );
    let draft = $state( "" );
    let shown = $state( false );
    let checking = $state( false );
    let error = $state<string | null>( null );

    const canApply = $derived( draft.trim() !== "" && !checking );

    /**
     * Has the API recognize the key typed, or says why it refused it.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const apply = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        checking = true;
        error = null;

        const refusal = await access.unlock( draft );

        checking = false;

        if ( refusal === null )
        {
            draft = "";
        }
        else
        {
            error = refusal === "network" ? m.common_error_network() : m.summary_key_invalid();
        }
    };
</script>

<div class="border-t border-zinc-200 dark:border-zinc-800">
    {#if access.identity}
        <div class="grid gap-1.5 px-4 py-3" role="status">
            <div class="flex items-center gap-2">
                <Icon name="key" class="size-4 shrink-0 text-zinc-600 dark:text-zinc-400" />

                <Badge color={access.isAdmin ? "purple" : "green"} rounded>
                    {access.isAdmin ? m.summary_key_admin() : m.summary_key_access()}
                </Badge>

                <Button class="ms-auto" size="xs" color="alternative" onclick={() => access.forget()}>
                    {m.summary_key_forget()}
                </Button>
            </div>

            <P class="text-xs text-zinc-600 dark:text-zinc-400">
                {access.isAdmin ? m.summary_key_admin_text() : m.summary_key_access_text()}
            </P>
        </div>
    {:else}
        <Button
            class="w-full justify-between gap-3 rounded-none border-0 px-4 py-3 text-start text-sm font-medium text-zinc-600 focus-within:ring-inset dark:text-zinc-400"
            color="alternative"
            aria-expanded={open}
            aria-controls={regionId}
            onclick={() => ( open = !open )}
        >
            <span class="flex items-center gap-2">
                <Icon name="key" class="size-4" />
                {m.summary_key_toggle()}
            </span>

            <Icon name={open ? "chevronUp" : "chevronDown"} />
        </Button>

        <form class="px-4 pb-4" id={regionId} hidden={!open} onsubmit={apply}>
            <div class="flex items-start gap-2">
                <div class="min-w-0 grow">
                    <Label class="sr-only" for={inputId}>{m.summary_key_label()}</Label>

                    <Input
                        id={inputId}
                        class="font-mono"
                        size="sm"
                        type={shown ? "text" : "password"}
                        color={error ? "red" : "default"}
                        bind:value={draft}
                        autocomplete="off"
                        placeholder={m.summary_key_label()}
                        aria-invalid={error !== null}
                        aria-describedby={helpId}
                    >
                        {#snippet right()}
                            <PasswordReveal bind:shown />
                        {/snippet}
                    </Input>
                </div>

                <Button class="shrink-0 gap-2" size="sm" type="submit" color="alternative" disabled={!canApply}>
                    {#if checking}
                        <Spinner class="me-1" size="4" color="gray" />
                    {/if}

                    {m.summary_key_apply()}
                </Button>
            </div>

            <Helper class={[ "mt-1.5", error && "text-red-700 dark:text-red-400" ]} id={helpId} role="status">
                {error ?? m.summary_key_help()}
            </Helper>
        </form>
    {/if}
</div>
