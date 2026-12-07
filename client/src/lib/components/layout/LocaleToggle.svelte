<script lang="ts">
    /**
     * Switch between French and English. It shows the code of the language it leads to, and its accessible
     * name starts with that code before the hidden sentence, so speech input users can say what they see
     * (WCAG 2.5.3). The choice is kept by the `localStorage` strategy of Paraglide.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Button from "flowbite-svelte/Button.svelte";
    import { getLocale, setLocale } from "#lib/locales/runtime.js";

    const isFrench = getLocale() === "fr";
</script>

<Button
    class="h-10 min-w-10 px-3 font-medium lg:h-9 lg:min-w-0"
    size="sm"
    color="alternative"
    onclick={() => setLocale( isFrench ? "en" : "fr" )}
>
    <span lang={isFrench ? "en" : "fr"}>{isFrench ? "EN" : "FR"}</span>
    <span class="sr-only">{isFrench ? m.header_locale_english() : m.header_locale_french()}</span>
</Button>
