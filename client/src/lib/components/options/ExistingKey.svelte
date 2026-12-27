<script lang="ts">
    /**
     * Management key the reader already holds, which their new links join. The API checks it before anything is
     * created: once recognized, the field gives way to what the key manages, how many links it can still take and when
     * it expires, so the reader sees it is the right one. A refused key says why under the field, and a key without
     * enough room for the addresses says how many it can take. The keys remembered on this device are offered under
     * the field, each named after its latest remembered link, and checked in one click; a refused one says so under its
     * group and leaves the field alone. The button taking the focus once a key is recognized is described by what the
     * key manages, so a screen reader reads it out. An answer arriving after the reader picked another choice is
     * dropped, and one arriving while they type elsewhere leaves their focus alone.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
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
    import type { ManagementKey } from "#lib/api/types.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { EXISTING_KEY_IDS } from "#lib/config/shortener.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";
    import { getManagementKey, type ManageResult } from "#lib/api/manage.js";
    import { isSingular, formatNumber, formatApiDate } from "#lib/utils/format.js";
    import { remembered, type RememberedLink } from "#lib/state/remembered.svelte.js";

    const fieldId = $props.id();
    const inputId = EXISTING_KEY_IDS.field;
    const helpId = `${ fieldId }-help`;
    const factsId = `${ fieldId }-facts`;
    const changeId = EXISTING_KEY_IDS.change;
    const refusalId = `${ fieldId }-refusal`;
    const rememberedId = `${ fieldId }-remembered`;

    let draft = $state( "" );
    let shown = $state( false );
    let checking = $state( false );
    let isMounted = false;
    let form = $state<HTMLFormElement>();
    let error = $state<string | null>( null );
    let rememberedError = $state<string | null>( null );

    const existing = $derived( shortener.options.existingKey );
    const problem = $derived( error ?? ( shortener.pressedEarly && draft.trim() === "" ? m.manage_key_missing() : null ) );
    const rememberedKeys = $derived( remembered.links.filter( ( entry, index, entries ) =>
        entries.findIndex( ( other ) => other.key === entry.key ) === index ) );

    const managed = $derived.by( () =>
    {
        if ( existing === null )
        {
            return "";
        }

        const facts = { count: formatNumber( existing.links ), slug: existing.latestSlug ?? "" };

        return isSingular( existing.links ) ? m.options_key_links_one( facts ) : m.options_key_links_other( facts );
    } );

    const room = $derived.by( () =>
    {
        const count = formatNumber( shortener.keyRoom );

        if ( shortener.keyProblem === "full" )
        {
            return shortener.keyRoom === 0 ? m.options_key_full() : m.options_key_short( { count } );
        }

        return isSingular( shortener.keyRoom ) ? m.options_key_room_one( { count } ) : m.options_key_room_other( { count } );
    } );

    /**
     * Identifier of the button of a remembered key, which takes the focus back when the key is refused.
     *
     * @param id Identifier of the remembered link.
     * @author Claude
     */
    const entryId = ( id: string ): string => `${ rememberedId }-${ id }`;

    /**
     * Says why the API refused a key. An expired key, the administrator API key and a remembered key that no longer
     * works are named in the words of the page, since those of the API name an endpoint or a header, or ask to check a
     * key the reader did not type.
     *
     * @param failure Refusal of the API, or the network failure.
     * @param entry Remembered link whose key was checked, if any.
     * @author Claude
     */
    const describeRefusal = ( failure: Extract<ManageResult<ManagementKey>, { ok: false }>, entry?: RememberedLink ): string =>
    {
        if ( failure.error === "network" )
        {
            return m.common_error_network();
        }

        if ( failure.status === 401 )
        {
            return m.options_key_not_management();
        }

        if ( failure.rotationDeadline !== null )
        {
            return m.options_key_expired();
        }

        return entry && failure.status === 403 ? m.options_key_remembered_refused( { slug: entry.slug } ) : failure.error.message;
    };

    /**
     * Has the API describe a key, and keeps it for the links, or says why it was refused.
     *
     * @param key Key the reader typed or remembered.
     * @param entry Remembered link the key comes from, if any.
     * @author Claude
     */
    const check = async ( key: string, entry?: RememberedLink ): Promise<void> =>
    {
        checking = true;
        error = null;
        rememberedError = null;

        const result = await getManagementKey( key, access.headers() );

        if ( !isMounted )
        {
            return;
        }

        const focused = document.activeElement;
        const keepsFocus = focused === document.body || form?.contains( focused );
        const target = entry ? entryId( entry.id ) : inputId;

        checking = false;

        if ( result.ok )
        {
            shortener.options.existingKey = { ...result.data, key };
            draft = "";
        }
        else if ( entry )
        {
            rememberedError = describeRefusal( result, entry );
        }
        else
        {
            error = describeRefusal( result );
        }

        if ( keepsFocus )
        {
            await focusAfterUpdate( result.ok ? changeId : target );
        }
    };

    /**
     * Checks the key typed, or asks for one when the field is empty.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const submit = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        if ( draft.trim() === "" )
        {
            error = m.manage_key_missing();
            void focusAfterUpdate( inputId );

            return;
        }

        void check( draft.trim() );
    };

    /**
     * Drops the key and gives the field back, focused.
     *
     * @author Claude
     */
    const change = (): void =>
    {
        shortener.options.existingKey = null;
        void focusAfterUpdate( inputId );
    };

    onMount( () =>
    {
        isMounted = true;
        remembered.sync();

        return () =>
        {
            isMounted = false;
        };
    } );
</script>

{#if existing}
    <div class="grid gap-1.5">
        <div class="flex items-center gap-2">
            <Icon name="key" class="size-4 shrink-0 text-zinc-600 dark:text-zinc-400" />
            <Badge color="green" rounded>{m.options_key_recognized()}</Badge>

            <Button
                id={changeId}
                class="ms-auto min-h-11 sm:min-h-0"
                size="xs"
                color="alternative"
                onclick={change}
                aria-describedby={factsId}
            >
                {m.options_key_change()}
            </Button>
        </div>

        <div class="grid gap-1.5" id={factsId}>
            <P class="max-w-reading text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">
                {managed}
                {m.options_key_expires( { date: formatApiDate( existing.expiresAt ) } )}
            </P>

            <P
                class={[
                    "max-w-reading text-sm",
                    shortener.keyProblem === "full" ? "text-red-700 dark:text-red-400" : "text-zinc-600 dark:text-zinc-400"
                ]}
            >
                {room}
            </P>
        </div>
    </div>
{:else}
    <form bind:this={form} onsubmit={submit}>
        <Label class="mb-1.5" for={inputId}>{m.options_key_label()}</Label>

        <div class="flex items-stretch gap-2">
            <div class="min-w-0 grow">
                <Input
                    id={inputId}
                    class="pe-10 font-mono placeholder:font-sans"
                    type={shown ? "text" : "password"}
                    color={problem ? "red" : "default"}
                    bind:value={draft}
                    autocomplete="off"
                    placeholder={m.summary_key_placeholder()}
                    readonly={checking}
                    oninput={() => ( error = null )}
                    aria-invalid={problem !== null}
                    aria-describedby={helpId}
                >
                    {#snippet right()}
                        <PasswordReveal bind:shown field={m.options_key_label()} />
                    {/snippet}
                </Input>
            </div>

            <Button class="shrink-0 gap-2" type="submit" color="alternative" disabled={checking}>
                {#if checking}
                    <Spinner class="me-1" size="4" color="gray" />
                {/if}

                {m.options_key_check()}
            </Button>
        </div>

        <Helper class={[ "mt-1.5", problem && "text-red-700 dark:text-red-400" ]} id={helpId} role="status">
            {problem ?? m.options_key_help()}
        </Helper>

        {#if rememberedKeys.length > 0}
            <div class="mt-3" role="group" aria-labelledby={rememberedId}>
                <P class="mb-1.5 text-sm font-medium" id={rememberedId}>{m.options_key_remembered()}</P>

                <div class="flex flex-wrap gap-1.5">
                    {#each rememberedKeys as entry ( entry.id )}
                        <Button
                            id={entryId( entry.id )}
                            class="min-h-11 max-w-full gap-1.5 sm:min-h-0"
                            size="xs"
                            color="alternative"
                            disabled={checking}
                            onclick={() => void check( entry.key, entry )}
                            aria-label={m.options_key_use( { slug: entry.slug } )}
                            aria-describedby={rememberedError === null ? undefined : refusalId}
                        >
                            <Icon name="key" class="size-3.5 shrink-0" />
                            <span class="truncate font-mono" title={entry.slug}>{entry.slug}</span>
                        </Button>
                    {/each}
                </div>

                <Helper class="mt-1.5 text-red-700 empty:absolute dark:text-red-400" id={refusalId} role="status">
                    {rememberedError ?? ""}
                </Helper>
            </div>
        {/if}
    </form>
{/if}
