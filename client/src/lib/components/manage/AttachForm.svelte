<script lang="ts">
    /**
     * Form attaching another link to the management key of the session. The creator names the link and types its
     * current key, since moving a link proves both. The page first reads the links of that key: when the link is its
     * last one, the attachment deletes the key for good, with its webhook, its MQTT broker and its reminder address,
     * so the form says so and asks once more in place. Each refusal shows under the field it concerns: an unknown
     * link under the link, a refused key under the key, and a refusal of the key it joins, such as one at its cap,
     * above the button. Sent with an empty field, the form says under it what to type and focuses the first one.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<form>`.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import { serverName } from "#lib/utils/api-server.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import AttachConfirmation from "./AttachConfirmation.svelte";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";
    import { readIdentifier, readOtherServer } from "#lib/utils/links.js";
    import { attachLink, listKeyLinks, type ManageResult } from "#lib/api/manage.js";

    let { onattach }: { onattach: () => Promise<void> } = $props();

    const formId = $props.id();
    const linkId = `${ formId }-link`;
    const keyId = `${ formId }-key`;

    let link = $state( "" );
    let key = $state( "" );
    let shown = $state( false );
    let sending = $state( false );
    let isConfirming = $state( false );
    let linkInput = $state<HTMLInputElement | undefined>();
    let keyInput = $state<HTMLInputElement | undefined>();
    let attached = $state<string | null>( null );
    let errors = $state<{ link?: string; key?: string; form?: string }>( {} );

    /**
     * Shows why the API refused the link or its current key, under the field it concerns. An expired key is named in
     * the words of the page, since those of the API name an endpoint.
     *
     * @param failure Failed answer of the API.
     * @author Claude
     */
    const refuse = ( failure: Exclude<ManageResult<unknown>, { ok: true }> ): void =>
    {
        if ( failure.error === "network" )
        {
            errors = { form: m.common_error_network() };
        }
        else if ( failure.status === 404 )
        {
            errors = { link: failure.error.message };
        }
        else if ( failure.status === 401 || failure.status === 403 )
        {
            errors = { key: failure.rotationDeadline === null ? failure.error.message : m.manage_attach_expired() };
        }
        else
        {
            errors = { form: Object.values( failure.error.errors ?? {} )[ 0 ]?.[ 0 ]?.message ?? failure.error.message };
        }
    };

    /**
     * Moves the focus to the field to correct after a refusal, or to the link field, where the next link goes. The
     * button that sent the form is disabled meanwhile, and drops it.
     *
     * @author Claude
     */
    const focusField = async (): Promise<void> =>
    {
        await tick();
        ( errors.link === undefined && errors.key !== undefined ? keyInput : linkInput )?.focus();
    };

    /**
     * Attaches the link, empties the form and says which link joined the key.
     *
     * @param identifier Slug or UUID of the link.
     * @param isKeyDeleted Whether the key the link leaves manages no other link.
     * @author Claude
     */
    const attach = async ( identifier: string, isKeyDeleted: boolean ): Promise<void> =>
    {
        const formerKey = key.trim();
        const result = await attachLink( identifier, formerKey, manager.key );

        isConfirming = false;

        if ( !result.ok )
        {
            refuse( result );

            return;
        }

        manager.attach( result.data, formerKey, isKeyDeleted );
        attached = result.data.slug;
        link = "";
        key = "";
        await onattach();
    };

    /**
     * Reads the links of the current key, then attaches the link at once, or asks first when that key would be deleted.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const submit = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        if ( sending )
        {
            return;
        }

        const isLinkEmpty = link.trim() === "";
        const isKeyEmpty = key.trim() === "";
        const identifier = readIdentifier( link );
        const otherServer = readOtherServer( link );

        errors = {};
        attached = null;

        if ( isLinkEmpty || isKeyEmpty )
        {
            errors = {
                link: isLinkEmpty ? m.manage_link_missing() : undefined,
                key: isKeyEmpty ? m.manage_key_missing() : undefined
            };
            await focusField();

            return;
        }

        if ( identifier === null )
        {
            errors = { link: m.manage_link_invalid() };
            await focusField();

            return;
        }

        if ( otherServer !== null )
        {
            errors = { link: m.manage_link_other_server( { server: serverName( otherServer ) } ) };
            await focusField();

            return;
        }

        sending = true;

        const result = await listKeyLinks( identifier, key.trim(), 1 );
        const isLastLink = result.ok && result.data.total === 1 && key.trim() !== manager.key;

        if ( !result.ok )
        {
            refuse( result );
        }
        else if ( isLastLink )
        {
            isConfirming = true;
        }
        else
        {
            await attach( identifier, false );
        }

        sending = false;

        if ( !isConfirming )
        {
            await focusField();
        }
    };

    /**
     * Attaches the link once the creator accepted the deletion of its key.
     *
     * @author Claude
     */
    const confirm = async (): Promise<void> =>
    {
        sending = true;
        await attach( readIdentifier( link ) ?? "", true );
        sending = false;
        await focusField();
    };

    /**
     * Closes the question and gives the focus back to the form.
     *
     * @author Claude
     */
    const cancel = async (): Promise<void> =>
    {
        isConfirming = false;
        await focusField();
    };
</script>

<form
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={formId}
    onsubmit={submit}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={formId}>
            {m.manage_attach_title()}
        </Heading>

        <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{m.manage_attach_lead()}</P>
    </div>

    <div class="grid gap-4 p-4 sm:grid-cols-2">
        <div class="min-w-0">
            <Label class="mb-1.5" for={linkId}>{m.manage_link_label()}</Label>

            <Input
                id={linkId}
                class="font-mono"
                color={errors.link ? "red" : "default"}
                placeholder={m.manage_link_placeholder()}
                bind:value={link}
                bind:elementRef={linkInput}
                oninput={() => ( errors.link = undefined )}
                disabled={isConfirming}
                autocapitalize="none"
                autocomplete="off"
                spellcheck="false"
                aria-invalid={errors.link !== undefined}
                aria-describedby={`${ linkId }-help`}
            />

            <Helper class={[ "mt-1.5 max-w-reading", errors.link ? HELPER_TONE.error : HELPER_TONE.help ]} id={`${ linkId }-help`} aria-live="polite">
                {errors.link ?? m.manage_link_help()}
            </Helper>
        </div>

        <div class="min-w-0">
            <Label class="mb-1.5" for={keyId}>{m.manage_attach_key_label()}</Label>

            <Input
                id={keyId}
                class="pe-10 font-mono"
                type={shown ? "text" : "password"}
                color={errors.key ? "red" : "default"}
                bind:value={key}
                bind:elementRef={keyInput}
                oninput={() => ( errors.key = undefined )}
                disabled={isConfirming}
                autocomplete="off"
                spellcheck="false"
                aria-invalid={errors.key !== undefined}
                aria-describedby={`${ keyId }-help`}
            >
                {#snippet right()}
                    <PasswordReveal bind:shown />
                {/snippet}
            </Input>

            <Helper class={[ "mt-1.5 max-w-reading", errors.key ? HELPER_TONE.error : HELPER_TONE.help ]} id={`${ keyId }-help`} aria-live="polite">
                {errors.key ?? m.manage_attach_key_help()}
            </Helper>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-x-3 border-t border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <div class="min-w-0 basis-64 grow" role="status">
            {#if errors.form}
                <P class="flex items-start gap-1.5 text-sm max-sm:mb-3 text-red-700 dark:text-red-400">
                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                    {errors.form}
                </P>
            {:else if attached}
                <P class="flex items-start gap-1.5 text-sm max-sm:mb-3 text-zinc-950 dark:text-zinc-50">
                    <Icon name="check" class="mt-0.5 size-3.5 shrink-0 text-primary-700 dark:text-primary-400" />
                    {m.manage_attach_done( { slug: attached } )}
                </P>
            {/if}
        </div>

        {#if isConfirming}
            <AttachConfirmation {sending} oncancel={cancel} onconfirm={confirm} />
        {:else}
            <Button class="gap-2 max-sm:w-full" type="submit" color="alternative" disabled={sending}>
                {#if sending}
                    <Spinner class="me-1" size="4" color="gray" />
                {:else}
                    <Icon name="add" />
                {/if}

                {m.manage_attach_submit()}
            </Button>
        {/if}
    </div>
</form>
