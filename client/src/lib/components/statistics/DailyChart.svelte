<script lang="ts">
    /**
     * Bar chart of one count a day, the oldest day on the left, drawn by hand in SVG so the page loads no chart
     * library. Days are separate counts, so each one is a bar of its own rather than a point on a line, and a day
     * without any count leaves its slot empty. One series, one axis: the bars are the primary ink, the grid and the
     * axis labels stay recessive. The dates under the axis are a whole number of days apart, counted back from the
     * last day, so their spacing never alternates. The width follows its container, so the labels keep their size.
     *
     * Moving the pointer over the chart, or the arrow keys once it has the focus, picks a day: its bar darkens and a
     * tooltip beside it, on the side with more room, gives its date and count without hiding the bar. The focusable
     * layer is a slider over the days, so a screen reader announces the picked day through its value text; the drawing
     * itself is hidden from it. The same counts are offered as a table, for whoever reads them better as text.
     *
     * Flowbite has no chart, so the drawing and its tooltip are hand-written; the table comes from Flowbite.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Table from "flowbite-svelte/Table.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import TableBody from "flowbite-svelte/TableBody.svelte";
    import TableHead from "flowbite-svelte/TableHead.svelte";
    import TableBodyRow from "flowbite-svelte/TableBodyRow.svelte";
    import TableBodyCell from "flowbite-svelte/TableBodyCell.svelte";
    import TableHeadCell from "flowbite-svelte/TableHeadCell.svelte";
    import { formatDay, formatNumber, formatShortDay } from "#lib/utils/format.js";

    let {
        points,
        label,
        valueLabel,
        formatValue
    }: {
        points: { date: string; value: number }[];
        label: string;
        valueLabel: string;
        formatValue: ( value: number ) => string;
    } = $props();

    /**
     * Height of the drawing, in pixels.
     *
     * @author Claude
     */
    const HEIGHT = 208;

    /**
     * Room kept around the plot for the labels of the axes, in pixels.
     *
     * @author Claude
     */
    const MARGIN = { top: 12, right: 12, bottom: 28, left: 44 };

    /**
     * Least room a label of the horizontal axis takes, in pixels, so neighbouring dates never touch.
     *
     * @author Claude
     */
    const DAY_LABEL_WIDTH = 76;

    /**
     * Days a Page Up or Page Down moves the picked day by.
     *
     * @author Claude
     */
    const PAGE_DAYS = 7;

    let width = $state( 640 );
    let active = $state<number | null>( null );
    let showsTable = $state( false );

    /**
     * Rounds the step between two lines of the grid up to 1, 2 or 5 times a power of ten, aiming at four steps.
     *
     * @param max Largest count of the series.
     * @author Claude
     */
    const niceStep = ( max: number ): number =>
    {
        const raw = Math.max( max, 1 ) / 4;
        const magnitude = 10 ** Math.floor( Math.log10( raw ) );
        const normalized = raw / magnitude;
        const factor = [ 1, 2, 5 ].find( ( candidate ) => normalized <= candidate ) ?? 10;

        return Math.max( 1, factor * magnitude );
    };

    const plotWidth = $derived( Math.max( width - MARGIN.left - MARGIN.right, 1 ) );
    const plotBottom = HEIGHT - MARGIN.bottom;
    const plotHeight = plotBottom - MARGIN.top;
    const max = $derived( Math.max( 0, ...points.map( ( point ) => point.value ) ) );
    const step = $derived( niceStep( max ) );
    const top = $derived( Math.max( step, Math.ceil( max / step ) * step ) );
    const ticks = $derived( Array.from( { length: Math.round( top / step ) + 1 }, ( _, index ) => index * step ) );
    const lastIndex = $derived( points.length - 1 );

    const slot = $derived( plotWidth / Math.max( points.length, 1 ) );
    const hasGaps = $derived( slot > 4 );
    const barWidth = $derived( hasGaps ? slot * 0.7 : Math.max( slot, 1 ) );

    const xOf = ( index: number ): number => MARGIN.left + ( index + 0.5 ) * slot;
    const yOf = ( value: number ): number => plotBottom - value / top * plotHeight;

    const dayLabels = $derived.by( () =>
    {
        const fitting = Math.max( 2, Math.floor( plotWidth / DAY_LABEL_WIDTH ) );
        const every = Math.max( 1, Math.ceil( points.length / fitting ) );

        return Array.from( { length: Math.floor( lastIndex / every ) + 1 }, ( _, index ) => lastIndex - index * every )
            .toReversed();
    } );

    const activePoint = $derived( active === null ? null : points[ active ] ?? null );
    const activeX = $derived( active === null ? 0 : xOf( active ) );
    const isTooltipLeft = $derived( activeX > MARGIN.left + plotWidth / 2 );

    /**
     * Words a screen reader says for a day: its date and its count.
     *
     * @param index Position of the day in the series.
     * @author Claude
     */
    const describe = ( index: number ): string =>
    {
        const point = points[ index ];

        return point === undefined ? "" : `${ formatDay( point.date ) }: ${ formatValue( point.value ) }`;
    };

    /**
     * Picks the day under the pointer. A page that scrolls under a mouse at rest sends a move of no distance in
     * Safari: it is ignored, so it never replaces the day picked with the keyboard.
     *
     * @param event Move of the pointer over the chart.
     * @author Claude
     */
    const follow = ( event: PointerEvent ): void =>
    {
        const isMouseAtRest = event.pointerType === "mouse" && event.movementX === 0 && event.movementY === 0;

        if ( isMouseAtRest ) return;

        const bounds = ( event.currentTarget as HTMLElement ).getBoundingClientRect();
        const index = Math.floor( ( event.clientX - bounds.left - MARGIN.left ) / slot );

        active = Math.min( Math.max( index, 0 ), lastIndex );
    };

    /**
     * Moves the picked day with the keys a slider answers to.
     *
     * @param event Key pressed while the chart has the focus.
     * @author Claude
     */
    const move = ( event: KeyboardEvent ): void =>
    {
        const current = active ?? lastIndex;
        const targets: Partial<Record<string, number>> = {
            ArrowLeft: current - 1,
            ArrowDown: current - 1,
            ArrowRight: current + 1,
            ArrowUp: current + 1,
            PageDown: current - PAGE_DAYS,
            PageUp: current + PAGE_DAYS,
            Home: 0,
            End: lastIndex
        };
        const target = targets[ event.key ];

        if ( target !== undefined )
        {
            event.preventDefault();
            active = Math.min( Math.max( target, 0 ), lastIndex );
        }
    };
</script>

<figure class="grid gap-3">
    <figcaption class="flex flex-wrap items-center justify-between gap-2">
        <span class="text-sm font-medium text-zinc-950 dark:text-zinc-50">{label}</span>

        <Button
            class="min-h-11 sm:min-h-0"
            size="xs"
            color="alternative"
            aria-label={m.common_named_action( { action: showsTable ? m.statistics_show_chart() : m.statistics_show_table(), name: label } )}
            onclick={() => ( showsTable = !showsTable )}
        >
            {showsTable ? m.statistics_show_chart() : m.statistics_show_table()}
        </Button>
    </figcaption>

    {#if showsTable}
        <div class="max-h-80 overflow-y-auto rounded-lg border border-zinc-200 dark:border-zinc-800">
            <Table class="text-sm">
                <TableHead class="sticky top-0">
                    <TableHeadCell scope="col">{m.statistics_day()}</TableHeadCell>
                    <TableHeadCell class="text-end" scope="col">{valueLabel}</TableHeadCell>
                </TableHead>

                <TableBody>
                    {#each points.toReversed() as point ( point.date )}
                        <TableBodyRow class="border-zinc-200 dark:border-zinc-800">
                            <TableBodyCell class="py-2 font-normal"><time datetime={point.date}>{formatDay( point.date )}</time></TableBodyCell>
                            <TableBodyCell class="py-2 text-end tabular-nums">{formatNumber( point.value )}</TableBodyCell>
                        </TableBodyRow>
                    {/each}
                </TableBody>
            </Table>
        </div>
    {:else}
        <div
            class="relative cursor-crosshair touch-pan-y rounded-lg"
            role="slider"
            tabindex="0"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={lastIndex}
            aria-valuenow={active ?? lastIndex}
            aria-valuetext={describe( active ?? lastIndex )}
            bind:clientWidth={width}
            onpointermove={follow}
            onpointerleave={() => ( active = null )}
            onkeydown={move}
            onfocus={() => ( active ??= lastIndex )}
            onblur={() => ( active = null )}
        >
            <svg class="block w-full overflow-visible" viewBox="0 0 {width} {HEIGHT}" height={HEIGHT} aria-hidden="true">
                {#each ticks as tick ( tick )}
                    <line class="stroke-zinc-200 dark:stroke-zinc-800" x1={MARGIN.left} x2={MARGIN.left + plotWidth} y1={yOf( tick )} y2={yOf( tick )} />

                    <text class="fill-zinc-500 text-xs tabular-nums dark:fill-zinc-400" x={MARGIN.left - 8} y={yOf( tick )} text-anchor="end" dominant-baseline="middle">
                        {formatNumber( tick )}
                    </text>
                {/each}

                {#each dayLabels as index ( index )}
                    <text
                        class="fill-zinc-500 text-xs dark:fill-zinc-400"
                        x={xOf( index )}
                        y={HEIGHT - 8}
                        text-anchor={index === 0 ? "start" : index === lastIndex ? "end" : "middle"}
                    >
                        {formatShortDay( points[ index ]?.date ?? "" )}
                    </text>
                {/each}

                {#each points as point, index ( point.date )}
                    {#if point.value > 0}
                        <rect
                            class={index === active
                                ? "fill-primary-800 dark:fill-primary-300"
                                : "fill-primary-600 dark:fill-primary-400"}
                            x={xOf( index ) - barWidth / 2}
                            y={yOf( point.value )}
                            width={barWidth}
                            height={plotBottom - yOf( point.value )}
                            rx={hasGaps ? 2 : 0}
                        />
                    {/if}
                {/each}
            </svg>

            {#if activePoint}
                <div
                    class="pointer-events-none absolute top-0 rounded-lg {isTooltipLeft ? "-translate-x-full -ms-3" : "ms-3"} border border-zinc-200 bg-white px-3 py-2 text-sm whitespace-nowrap shadow-sm dark:border-zinc-700 dark:bg-zinc-800"
                    style:left="{activeX}px"
                    aria-hidden="true"
                >
                    <span class="block text-zinc-600 dark:text-zinc-400">{formatDay( activePoint.date )}</span>
                    <span class="block font-medium text-zinc-950 tabular-nums dark:text-zinc-50">{formatValue( activePoint.value )}</span>
                </div>
            {/if}
        </div>
    {/if}
</figure>
