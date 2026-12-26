<script lang="ts">
    /**
     * Picture of what the shortener does, beside the introduction: a long address as the reader pastes it, the raven
     * between the two halves, then the short link it hands back with its options, its QR code and its visits of the
     * week, as the results and the management page show them. The raven perches on the top edge of the card and tilts
     * its head once. Each half gives its length, so the gain reads at a glance. It only illustrates the lead next to
     * it, so it is hidden from assistive technologies and holds no control. The short link prefix depends on the host
     * serving the site, so it is read once mounted. The halves rise one after the other when the page opens, the order
     * in which the shortener works, unless the reader asked the system to reduce motion.
     *
     * The QR code is a drawing, not a code: a real one would load the generator the results load on demand, on the
     * path of every reader of the home page. Its frame, the raven and the visits are hand-written, since Flowbite has
     * no illustration nor chart.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { asset } from "$app/paths";
    import * as m from "#lib/locales/messages.js";
    import Card from "flowbite-svelte/Card.svelte";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { shortUrlPrefix } from "#lib/utils/links.js";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { formatDay, formatNumber } from "#lib/utils/format.js";
    import RavenSticker from "#lib/components/ui/RavenSticker.svelte";

    /**
     * Address pasted in the picture.
     *
     * @author Claude
     */
    const LONG_URL = "https://www.example.org/blog/2026/12/moving-our-servers-to-europe?utm_source=newsletter";

    /**
     * Slug of the short link in the picture.
     *
     * @author Claude
     */
    const SLUG = "europe";

    /**
     * Visits of the last seven days, oldest first.
     *
     * @author Claude
     */
    const VISITS = [ 12, 18, 9, 24, 31, 22, 40 ];

    /**
     * Side of the drawn QR code, in modules.
     *
     * @author Claude
     */
    const QR_SIZE = 21;

    /**
     * Corners holding the three finder squares of a QR code, as the module of their top left corner.
     *
     * @author Claude
     */
    const FINDERS = [ [ 0, 0 ], [ QR_SIZE - 7, 0 ], [ 0, QR_SIZE - 7 ] ];

    /**
     * Whether a module belongs to a finder square or its white margin, which the noise leaves alone.
     *
     * @param x Column of the module.
     * @param y Row of the module.
     * @author Claude
     */
    const isFinderArea = ( x: number, y: number ): boolean =>
        FINDERS.some( ( [ left, top ] ) => x >= left - 1 && x <= left + 7 && y >= top - 1 && y <= top + 7 );

    /**
     * Whether a module of a finder square is dark: its outer ring and its 3 by 3 centre.
     *
     * @param x Column of the module.
     * @param y Row of the module.
     * @author Claude
     */
    const isFinderDark = ( x: number, y: number ): boolean => FINDERS.some( ( [ left, top ] ) =>
    {
        const column = x - left;
        const row = y - top;
        const isInside = column >= 0 && column < 7 && row >= 0 && row < 7;
        const isRing = column === 0 || column === 6 || row === 0 || row === 6;
        const isCentre = column >= 2 && column <= 4 && row >= 2 && row <= 4;

        return isInside && ( isRing || isCentre );
    } );

    /**
     * Path of the dark modules: the finder squares, then a fixed noise drawn from the slug, so the picture never
     * changes between two visits.
     *
     * @author Claude
     */
    const qrPath = ( (): string =>
    {
        const seed = [ ...SLUG ].reduce( ( total, letter ) => total + letter.charCodeAt( 0 ), 0 );
        const squares: string[] = [];

        for ( let y = 0; y < QR_SIZE; y++ )
        {
            for ( let x = 0; x < QR_SIZE; x++ )
            {
                const isNoise = !isFinderArea( x, y ) && ( ( x * 7 + y * 13 + x * y * 3 + seed ) % 5 ) < 2;

                if ( isFinderDark( x, y ) || isNoise )
                {
                    squares.push( `M${ x } ${ y }h1v1h-1z` );
                }
            }
        }

        return squares.join( "" );
    } )();

    const highest = Math.max( ...VISITS );
    const totalVisits = VISITS.reduce( ( total, visits ) => total + visits, 0 );
    const expiresOn = $derived( formatDay( "2027-06-30" ) );

    let prefix = $state( "/redirect/" );

    const shortLength = $derived( `${ prefix }${ SLUG }`.length );

    onMount( () =>
    {
        prefix = shortUrlPrefix();
    } );
</script>

<div class="relative pt-20 lg:pt-28">
    <RavenSticker class="absolute top-0 left-5 z-10 h-21 motion-safe:animate-peek lg:h-29.5" />

    <Card
        class="block rounded-xl border-zinc-200 dark:border-zinc-800 dark:bg-zinc-900"
        size="xl"
        shadow="xs"
        aria-hidden="true"
        inert
    >
        <div class="grid grid-cols-[minmax(0,1fr)] gap-2 px-4 pt-4 pb-6 motion-safe:animate-rise" style:animation-delay="200ms">
            <div class="flex items-center justify-between gap-3 text-xs text-zinc-600 dark:text-zinc-400">
                <span class="font-medium">{m.home_preview_before()}</span>

                <span class="tabular-nums">{m.home_preview_length( { count: formatNumber( LONG_URL.length ) } )}</span>
            </div>

            <span class="rounded-lg border border-zinc-300 bg-zinc-50 px-2.5 py-2 text-sm break-all text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                {LONG_URL}
            </span>
        </div>

        <div class="relative border-t border-zinc-200 dark:border-zinc-800">
            <span
                class="absolute top-0 left-1/2 flex w-max -translate-x-1/2 -translate-y-1/2 items-center gap-1.5 rounded-full whitespace-nowrap border border-zinc-200 bg-white py-1 ps-1 pe-2.5 text-xs font-medium text-zinc-700 motion-safe:animate-rise dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300"
                style:animation-delay="400ms"
            >
                <img class="size-5 rounded-full" src={asset( "assets/images/raven.png" )} alt="" width="20" height="20" />
                {m.home_preview_raven()}
                <Icon name="forward" class="size-3 rotate-90" />
            </span>
        </div>

        <div class="grid grid-cols-[minmax(0,1fr)] gap-4 px-4 pt-8 pb-4 motion-safe:animate-rise" style:animation-delay="600ms">
            <div class="grid grid-cols-[minmax(0,1fr)] gap-1.5">
                <div class="flex items-center justify-between gap-3 text-xs text-zinc-600 dark:text-zinc-400">
                    <span class="font-medium">{m.home_preview_after()}</span>

                    <span class="tabular-nums">{m.home_preview_length( { count: formatNumber( shortLength ) } )}</span>
                </div>

                <span class="font-mono text-lg leading-6 wrap-anywhere font-medium text-primary-700 dark:text-primary-400">
                    <span class="text-zinc-600 dark:text-zinc-400">{prefix}</span><wbr />{SLUG}
                </span>

                <div class="flex flex-wrap gap-1.5">
                    <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.common_password()}</Badge>

                    <Badge class={NEUTRAL_BADGE} color="gray" rounded>{m.results_fact_expires( { date: expiresOn } )}</Badge>
                </div>
            </div>

            <div class="flex flex-wrap items-end gap-4 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                <svg class="size-18 rounded-md bg-white p-1.5 ring-1 ring-zinc-200 dark:ring-zinc-700" viewBox={`0 0 ${ QR_SIZE } ${ QR_SIZE }`} shape-rendering="crispEdges">
                    <path class="fill-zinc-950" d={qrPath} />
                </svg>

                <div class="grid min-w-40 flex-1 gap-2">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 text-xs text-zinc-600 dark:text-zinc-400">
                        <span>{m.home_preview_visits()}</span>

                        <span class="text-base font-semibold text-zinc-950 tabular-nums dark:text-zinc-50">{formatNumber( totalVisits )}</span>
                    </div>

                    <div class="flex h-12 items-end gap-1">
                        {#each VISITS as visits, index ( index )}
                            <span
                                class="flex-1 rounded-sm bg-primary-500/70 dark:bg-primary-400/70"
                                style:height={`${ Math.round( ( visits / highest ) * 100 ) }%`}
                            ></span>
                        {/each}
                    </div>
                </div>
            </div>
        </div>
    </Card>
</div>
