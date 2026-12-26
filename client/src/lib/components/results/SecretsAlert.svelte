<script lang="ts">
    /**
     * Warning over the results: the management keys and webhook secrets are only returned once, so the reader saves
     * them before leaving, in a text file or anywhere else (see SecretActions). When one management key is all there is
     * to save, the warning speaks of that key alone and offers to copy it. Once saved, it keeps a way to download the
     * file again. The first time they are saved, and when every link was created, confetti leaves the button: the page
     * celebrates once the links are safe rather than over the warning.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { keyValidity } from "#lib/utils/limits.js";
    import { celebrate } from "#lib/utils/celebrate.js";
    import { saveSecrets } from "#lib/utils/secrets.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import SecretActions from "#lib/components/ui/SecretActions.svelte";

    let { onlyKey }: { onlyKey: string | null } = $props();

    let panel = $state<HTMLElement>();

    const texts = $derived( onlyKey === null
        ? {
            title: m.results_secrets_title(),
            text: m.results_secrets_text( { validity: keyValidity() } ),
            saved: m.results_secrets_saved( { validity: keyValidity() } ),
            download: m.results_secrets_download(),
            confirm: m.common_saved_them()
        }
        : {
            title: m.results_secret_title(),
            text: m.results_secret_text( { validity: keyValidity() } ),
            saved: m.results_secret_saved( { validity: keyValidity() } ),
            download: m.results_secret_download(),
            confirm: m.common_saved_it()
        } );

    /**
     * Marks the secrets as saved, throws the confetti when every link was created, and gives the focus to the warning,
     * since its buttons change.
     *
     * @param event Click on one of its buttons.
     * @author Claude
     */
    const finish = ( event: MouseEvent ): void =>
    {
        const origin = ( event.currentTarget as HTMLElement ).getBoundingClientRect();

        shortener.markSecretsSaved();
        panel?.focus();

        if ( shortener.hasCreatedAll )
        {
            void celebrate( origin );
        }
    };
</script>

<Alert class="mb-5 flex items-start gap-3 border *:last:min-w-0 *:last:flex-1 border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
    {#snippet icon()}
        <Icon name="alert" class="mt-0.5 size-4.5" />
    {/snippet}

    <div class="grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)] gap-3" tabindex="-1" role="group" aria-label={texts.title} bind:this={panel}>
        <P class="max-w-reading text-sm text-inherit dark:text-inherit">
            <strong class="block font-semibold">{texts.title}</strong>
            {shortener.hasUnsavedSecrets ? texts.text : texts.saved}
        </P>

        {#if shortener.hasUnsavedSecrets}
            <SecretActions
                text={onlyKey}
                downloadLabel={texts.download}
                savedLabel={texts.confirm}
                prominent
                ondownload={( event ) =>
                {
                    saveSecrets();
                    finish( event );
                }}
                onsaved={finish}
            />
        {:else}
            <Button class="min-h-11 gap-1.5 justify-self-start sm:min-h-0" size="xs" color="alternative" onclick={saveSecrets}>
                <Icon name="download" class="size-3.5" />
                {m.results_secrets_again()}
            </Button>
        {/if}
    </div>
</Alert>
