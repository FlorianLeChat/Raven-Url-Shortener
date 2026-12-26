<script lang="ts">
    /**
     * Fields shared by the creation and the change of an access key: one checkbox per capability with what it lets
     * the holder do, then the expiration day, empty when the key never expires. The administrator capability covers all
     * the others, so it stands apart, and once ticked the others show as granted and cannot be changed. The browser
     * draws the date field in its own language, so the chosen day is also spelled out under it in the language of the
     * site.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import { formatDay } from "#lib/utils/format.js";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import type { AccessKeyInput } from "#lib/api/manage.js";
    import { CAPABILITIES, ADMIN_CAPABILITY } from "#lib/config/capabilities.js";

    let { input = $bindable(), disabled }: { input: AccessKeyInput; disabled: boolean } = $props();

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;

    const isAdmin = $derived( input.capabilities.includes( ADMIN_CAPABILITY ) );
    const reading = $derived( input.expiresAt === "" ? m.keys_expiration_never() : formatDay( input.expiresAt ) );

    /**
     * Grants or withdraws a capability.
     *
     * @param value Name of the capability.
     * @param granted Whether the key holds it from now on.
     * @author Claude
     */
    const toggle = ( value: string, granted: boolean ): void =>
    {
        const others = input.capabilities.filter( ( capability ) => capability !== value );

        input.capabilities = granted ? [ ...others, value ] : others;
    };
</script>

<fieldset class="grid gap-2.5" {disabled}>
    <legend class="mb-2 text-sm font-medium text-zinc-950 dark:text-zinc-50">{m.keys_capabilities()}</legend>

    {#each CAPABILITIES as capability ( capability.value )}
        {@const isAdminBox = capability.value === ADMIN_CAPABILITY}
        <Checkbox
            class="mt-0.5 shrink-0"
            classes={{ div: [
                "items-start font-normal text-zinc-950 dark:text-zinc-50",
                isAdminBox && "mb-1 border-b border-zinc-200 pb-3.5 dark:border-zinc-800"
            ] }}
            checked={isAdmin || input.capabilities.includes( capability.value )}
            disabled={disabled || ( isAdmin && !isAdminBox )}
            onchange={( change: Event ) => toggle( capability.value, ( change.currentTarget as HTMLInputElement ).checked )}
        >
            <span>
                <span class="block text-sm font-medium">{capability.label()}</span>
                <span class="block text-xs text-zinc-600 dark:text-zinc-400">{capability.description()}</span>
            </span>
        </Checkbox>
    {/each}
</fieldset>

<div class="grid max-w-xs gap-1.5">
    <Label for={fieldId}>{m.keys_expiration()}</Label>

    <Input id={fieldId} type="date" bind:value={input.expiresAt} {disabled} aria-describedby={helpId} />

    <Helper class="text-zinc-600 dark:text-zinc-400" id={helpId}>{reading}</Helper>
</div>
