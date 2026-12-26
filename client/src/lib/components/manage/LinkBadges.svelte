<script lang="ts">
    /**
     * States of a link that change what its visitors meet: disabled, under review after a report, or trusted, which
     * skips the warning page. An active link that nobody vouched for shows the green "Active" badge alone, as on the
     * results of the shortener. A reported link is closed to its visitors until the review, so it never shows it,
     * unless it is trusted: it then stays open, and shows both.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import { isUnderReview } from "#lib/utils/manage.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";

    let { link, inReview = false }: { link: Link; inReview?: boolean } = $props();
</script>

<span class="flex flex-wrap gap-1.5">
    {#if !link.enabled}
        <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.manage_state_disabled()}</Badge>
    {:else if !inReview && !isUnderReview( link )}
        <Badge color="green" rounded>{m.common_active()}</Badge>
    {/if}

    {#if link.reported && !inReview}
        <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.manage_state_reported()}</Badge>
    {/if}

    {#if link.trusted}
        <Badge color="primary" rounded>{m.manage_state_trusted()}</Badge>
    {/if}
</span>
