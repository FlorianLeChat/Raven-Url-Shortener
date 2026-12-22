<script lang="ts">
    /**
     * QR code of a short link, drawn in the browser. The generator is loaded on demand, only when a reader
     * opens the details of a link, and the image can be saved as a PNG file.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { downloadFile } from "#lib/utils/browser.js";

    let { url, slug }: { url: string; slug: string } = $props();

    let image = $state( "" );

    onMount( async () =>
    {
        const { toDataURL } = await import( "qrcode" );

        image = await toDataURL( url, { width: 512, margin: 2, errorCorrectionLevel: "M" } );
    } );
</script>

<div class="grid justify-items-start gap-2">
    <div class="grid size-28 place-items-center rounded-md bg-white p-1">
        {#if image}
            <img class="size-full" src={image} alt={m.results_qr_alt( { url } )} />
        {/if}
    </div>

    <Button
        class="min-h-11 gap-1.5 whitespace-nowrap sm:min-h-0"
        size="xs"
        color="alternative"
        disabled={!image}
        onclick={() => downloadFile( `raven-${ slug }.png`, image )}
        aria-label={m.results_qr_download_label( { slug } )}
    >
        <Icon name="download" class="size-3.5" />
        {m.results_qr_download()}
    </Button>
</div>
