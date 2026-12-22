<script lang="ts">
    /**
     * Fields of the link management option: which key manages the links, then the reminder address of a new one. The
     * reader picks one new key for every link, one per link when they shorten several, or a key they already hold (see
     * `ExistingKey`), whose settings the links then follow, so no reminder address is asked. The administrator API key
     * travels in the header a management key needs, so with it each link gets its own key, and a line says so.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import ExistingKey from "./ExistingKey.svelte";
    import ReminderFields from "./ReminderFields.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import RadioCard from "#lib/components/ui/RadioCard.svelte";
    import { shortener, type KeyChoice } from "#lib/state/shortener.svelte.js";

    const hasSeveral = $derived( shortener.rows.length > 1 );

    const choices = $derived.by( () =>
    {
        const shared: { value: KeyChoice; title: string; help: string } = hasSeveral
            ? { value: "shared", title: m.options_key_shared(), help: m.options_key_shared_help() }
            : { value: "shared", title: m.options_key_new(), help: m.options_key_new_help() };
        const each = { value: "each" as const, title: m.options_key_each(), help: m.options_key_each_help() };
        const existing = { value: "existing" as const, title: m.options_key_existing(), help: m.options_key_existing_help() };

        return hasSeveral ? [ shared, each, existing ] : [ shared, existing ];
    } );
</script>

{#if access.isAdmin}
    <P class="max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{m.options_key_admin()}</P>
{:else}
    <fieldset>
        <legend class="mb-2 text-sm font-medium">{m.options_key_legend()}</legend>

        <div class="grid gap-2.5">
            {#each choices as choice ( choice.value )}
                <RadioCard
                    name="key-choice"
                    value={choice.value}
                    title={choice.title}
                    help={choice.help}
                    bind:group={shortener.keyChoice}
                />
            {/each}
        </div>
    </fieldset>
{/if}

{#if shortener.keyChoice === "existing"}
    <ExistingKey />
{:else}
    <ReminderFields />
{/if}
