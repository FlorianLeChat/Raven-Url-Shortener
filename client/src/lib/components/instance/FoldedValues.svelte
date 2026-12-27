<script lang="ts">
    /**
     * Values a security level fills, folded under its choice so a section reads as a list of levels: a button shows them.
     * They start open when they match no level, and stay open without the button while the parent needs them in view
     * (`isForced`), such as during a search or when the API refused one of them. Folded, they stay in the page, where the
     * search over the settings still finds their labels. A warning on one of them (`hasWarning`) unfolds them, and they
     * stay so once it is gone, since the administrator is editing them. `labels` renames the button.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { untrack, type Snippet } from "svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";

    let { title, isCustom = false, isForced, hasWarning = false, labels, children }: {
        title: string;
        isCustom?: boolean;
        isForced: boolean;
        hasWarning?: boolean;
        labels?: { show: string; hide: string };
        children: Snippet;
    } = $props();

    const regionId = $props.id();

    let isOpen = $state( untrack( () => isCustom ) );

    const isShown = $derived( isOpen || isForced );
    const label = $derived( isShown ? labels?.hide ?? m.settings_values_hide() : labels?.show ?? m.settings_values_show() );

    $effect( () =>
    {
        if ( hasWarning )
        {
            isOpen = true;
        }
    } );
</script>

{#if !isForced}
    <Button
        class="min-h-11 gap-1.5 justify-self-start sm:min-h-0"
        size="xs"
        color="alternative"
        aria-label={m.common_named_action( { action: label, name: title } )}
        aria-expanded={isShown}
        aria-controls={regionId}
        onclick={() => ( isOpen = !isOpen )}
    >
        {label}
        <Icon name={isShown ? "chevronUp" : "chevronDown"} class="size-3.5" />
    </Button>
{/if}

<div class="grid gap-4" id={regionId} hidden={!isShown}>
    {@render children()}
</div>
