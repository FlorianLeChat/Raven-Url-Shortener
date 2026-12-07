<script lang="ts">
    /**
     * Home page: a short presentation of the service, leading to the shortener.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import IntroHero from "#lib/components/intro/IntroHero.svelte";
    import IntroFeatures from "#lib/components/intro/IntroFeatures.svelte";
</script>

<PageHead title={m.common_site_name()} />

<main class="mx-auto mt-10 mb-16 w-[min(65rem,100%-2rem)] sm:mt-16" id="content">
    <IntroHero />

    <IntroFeatures />
</main>
