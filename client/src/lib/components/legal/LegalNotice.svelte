<script lang="ts">
    /**
     * Text of the legal notice: who publishes and hosts the site, from the settings of the instance, then the software
     * it runs and how to report an abusive link.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import LegalFact from "./LegalFact.svelte";
    import Card from "flowbite-svelte/Card.svelte";
    import LegalSection from "./LegalSection.svelte";
    import DescriptionList from "flowbite-svelte/DescriptionList.svelte";

    const facts = [
        { name: "publisher", label: m.legal_publisher_label },
        { name: "contact", label: m.legal_contact_label },
        { name: "host", label: m.legal_host_label }
    ] as const;
</script>

<Card class="max-w-[34rem] flex-col rounded-xl border-zinc-200 dark:border-zinc-800 dark:bg-zinc-900" size="xl" shadow="xs">
    <dl class="px-5 text-sm">
        {#each facts as fact ( fact.name )}
            <div
                class="grid gap-1 border-b border-zinc-200 py-3 last:border-b-0 sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)] sm:gap-4 dark:border-zinc-800"
            >
                <DescriptionList class="text-sm text-zinc-600 md:text-sm dark:text-zinc-400" tag="dt">{fact.label()}</DescriptionList>

                <DescriptionList class="text-sm font-medium text-zinc-950 dark:text-zinc-50" tag="dd">
                    <LegalFact name={fact.name} />
                </DescriptionList>
            </div>
        {/each}
    </dl>
</Card>

<LegalSection title={m.legal_software_title()}>
    <P class="leading-7">{m.legal_software_text()}</P>
</LegalSection>

<LegalSection title={m.legal_reports_title()}>
    <P class="leading-7">{m.legal_reports_text()}</P>
</LegalSection>

<LegalSection title={m.legal_changes_title()}>
    <P class="leading-7">{m.legal_changes_text()}</P>
</LegalSection>
