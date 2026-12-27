<script lang="ts">
    /**
     * Button showing or hiding a password, placed inside the right end of a Flowbite `Input` through its `right`
     * snippet. It is hand-written: a Flowbite `Button` there would carry the padding and ring of a full control. It is
     * 44px square on a phone and 32px beyond. Its name says what a press does, so it changes with the state, then the
     * field it belongs to (`field`) where the page holds several.
     *
     * @author Claude
     */
    import Icon from "./Icon.svelte";
    import * as m from "#lib/locales/messages.js";

    let { shown = $bindable( false ), field }: { shown?: boolean; field?: string } = $props();

    const action = $derived( shown ? m.common_password_hide() : m.common_password_show() );
</script>

<button
    class="pointer-events-auto -me-1.5 grid size-8 max-sm:-me-2.5 max-sm:size-11 place-items-center rounded-md text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-zinc-50"
    type="button"
    onclick={() => ( shown = !shown )}
    aria-label={field === undefined ? action : m.common_named_action( { action, name: field } )}
>
    <Icon name={shown ? "eyeOff" : "eye"} />
</button>
