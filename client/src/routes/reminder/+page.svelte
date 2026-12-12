<script lang="ts">
    /**
     * Page the confirmation email of a reminder address links to, its token in the fragment of the address.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import ReminderConfirmation from "#lib/components/reminder/ReminderConfirmation.svelte";
</script>

<PageHead
    title={m.common_page_title( { title: m.reminder_page_title(), site: m.common_site_name() } )}
    description={m.reminder_description()}
/>

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)]" id="content">
    <ReminderConfirmation />
</main>
