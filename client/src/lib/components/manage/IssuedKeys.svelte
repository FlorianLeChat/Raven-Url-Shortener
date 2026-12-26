<script lang="ts">
    /**
     * API keys issued during the session, each shown once: the key a rotation replaced, then the keys of the links
     * detached from a shared key, named by their slug, and the access keys the administrator created, named by their
     * holder, then the secret of a webhook just set. They stay on the screen of the link, on the search of the
     * administrator and on the sign-in once the creator deleted the link, until the reader says they saved them. A
     * detachment or a creation moves the focus to them (see LinkKey and AccessKeys), since they show above the tabs.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { keyValidity } from "#lib/utils/limits.js";
    import { ISSUED_KEYS_ID } from "#lib/config/manage.js";
    import { saveIssuedKeys } from "#lib/utils/secrets.js";
    import SecretRow from "#lib/components/results/SecretRow.svelte";
    import SecretActions from "#lib/components/ui/SecretActions.svelte";
    import { manager, type IssuedKey } from "#lib/state/manager.svelte.js";

    const isAdmin = $derived( manager.role === "admin" );
    const rotated = $derived( manager.issuedKeys.filter( ( issued ) => issued.kind === "rotated" ) );
    const access = $derived( manager.issuedKeys.filter( ( issued ) => issued.kind === "access" ) );
    const detached = $derived( manager.issuedKeys.filter( ( issued ) => issued.kind === "detached" ) );

    const webhook = $derived( manager.issuedKeys.filter( ( issued ) => issued.kind === "webhook" ) );

    /**
     * Names an issued key: what it is for the one of the link in view, otherwise whom or what it belongs to.
     *
     * @param issued Key issued during the session.
     * @author Claude
     */
    const describe = ( { kind, name }: IssuedKey ): string =>
    {
        if ( kind === "webhook" )
        {
            return m.results_webhook_secret();
        }

        return kind === "rotated" ? m.results_api_key() : name;
    };

    /**
     * Takes the saved keys out of view, and keeps the focus where they were, since the button goes with them.
     *
     * @param kind How the keys were issued.
     * @author Claude
     */
    const dismiss = ( kind: IssuedKey[ "kind" ] ): void =>
    {
        manager.dismissKeys( kind );
        document.getElementById( ISSUED_KEYS_ID )?.focus();
    };
</script>

{#snippet keys( title: string, text: string, kind: IssuedKey[ "kind" ], issuedKeys: IssuedKey[] )}
    <Alert class="mt-6 flex items-start gap-3 border *:last:flex-1 border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
        {#snippet icon()}
            <Icon name="alert" class="mt-0.5 size-4.5" />
        {/snippet}

        <div class="grid flex-1 gap-3">
            <p class="max-w-reading">
                <strong class="block font-semibold">{title}</strong>
                {text}
            </p>

            <dl class="grid gap-3">
                {#each issuedKeys as issued ( issued.key )}
                    <SecretRow
                        label={describe( issued )}
                        value={issued.key}
                        slug={issued.name}
                        stacked={issued.kind === "detached" || issued.kind === "access"}
                        mono={issued.kind === "detached"}
                    />
                {/each}
            </dl>

            <SecretActions
                downloadLabel={issuedKeys.length === 1 ? m.results_secret_download() : m.results_secrets_download()}
                savedLabel={issuedKeys.length === 1 ? m.common_saved_it() : m.common_saved_them()}
                ondownload={() => saveIssuedKeys( kind )}
                onsaved={() => dismiss( kind )}
            />
        </div>
    </Alert>
{/snippet}

<div id={ISSUED_KEYS_ID} class="scroll-mt-24" role="group" tabindex="-1" aria-label={m.manage_issued_keys()}>
    {#if rotated.length > 0}
        {@render keys( m.manage_key_issued_title(), isAdmin ? m.manage_key_issued_text_admin( { validity: keyValidity() } ) : m.manage_key_issued_text( { validity: keyValidity() } ), "rotated", rotated )}
    {/if}

    {#if detached.length > 0}
        {@render keys( m.manage_detached_title(), isAdmin ? m.manage_detached_text_admin( { validity: keyValidity() } ) : m.manage_detached_text( { validity: keyValidity() } ), "detached", detached )}
    {/if}

    {#if access.length > 0}
        {@render keys( m.keys_created_once(), m.keys_created_text(), "access", access )}
    {/if}

    {#if webhook.length > 0}
        {@render keys( m.manage_webhook_secret_title(), m.manage_webhook_secret_text(), "webhook", webhook )}
    {/if}
</div>
