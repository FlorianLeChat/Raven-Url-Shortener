<script lang="ts">
    /**
     * States of a link that change what its visitors meet: disabled, under review after a report, or trusted, which
     * skips the warning page. An active link that nobody vouched for shows the green "Active" badge alone, as on the
     * results of the shortener.
     *
     * @author Claude
     */
    import type { Link } from "#lib/api/types.js";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";

    let { link }: { link: Link } = $props();
</script>

<span class="flex flex-wrap gap-1.5">
    {#if link.enabled}
        <Badge color="green" rounded>{m.common_active()}</Badge>
    {:else}
        <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.manage_state_disabled()}</Badge>
    {/if}

    {#if link.reported}
        <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.manage_state_reported()}</Badge>
    {/if}

    {#if link.trusted}
        <Badge color="primary" rounded>{m.manage_state_trusted()}</Badge>
    {/if}
</span>
