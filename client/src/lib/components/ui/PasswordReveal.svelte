<script lang="ts">
    /**
     * Button showing or hiding a password, placed inside the right end of a Flowbite `Input` through its `right`
     * snippet. It is hand-written: a Flowbite `Button` there would carry the padding and ring of a full control. It is
     * 40px square on a phone, the height of the field, and 32px beyond. Its name says what a press does, so it changes
     * with the state.
     *
     * @author Claude
     */
    import Icon from "./Icon.svelte";
    import * as m from "#lib/locales/messages.js";

    let { shown = $bindable( false ) }: { shown?: boolean } = $props();
</script>

<button
    class="pointer-events-auto -me-1.5 grid size-8 max-sm:-me-2.5 max-sm:size-10 place-items-center rounded-md text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-zinc-50"
    type="button"
    onclick={() => ( shown = !shown )}
    aria-label={shown ? m.common_password_hide() : m.common_password_show()}
>
    <Icon name={shown ? "eyeOff" : "eye"} />
</button>
