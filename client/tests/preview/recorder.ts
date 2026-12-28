import { Buffer } from "node:buffer";
import { writeFile } from "node:fs/promises";
import type { Page, Locator } from "@playwright/test";
import { assembleAnimation, type Frame } from "./webp.js";

/**
 * Address the recorded pages show, the one of the example of the home page. `serveSite()` answers it from the local
 * build, so nothing reaches the real site.
 *
 * @author Claude
 */
export const SITE_URL = "https://url.florian-dev.fr";

/**
 * Time a frame of a movement stays, in milliseconds.
 *
 * @author Claude
 */
const MOTION_FRAME = 70;

/**
 * Frames the pointer takes to reach its target.
 *
 * @author Claude
 */
const POINTER_STEPS = 7;

/**
 * Attribute of the pointer drawn over the pages.
 *
 * @author Claude
 */
const POINTER = "data-preview-pointer";

/**
 * Answers the address of the site from the build served on this machine.
 *
 * @param page Page to record.
 * @param port Port of the preview server.
 * @author Claude
 */
export const serveSite = ( page: Page, port: string ) => page.route( `${ SITE_URL }/**`, async ( route ) =>
{
    const { pathname, search } = new URL( route.request().url() );

    await route.fulfill( { response: await route.fetch( { url: `http://localhost:${ port }${ pathname }${ search }` } ) } );
} );

/**
 * Films a page one screenshot at a time, each with the time it stays, so the result never depends on the speed of the
 * machine. A screenshot shows no pointer, so the recorder draws one.
 *
 * @author Claude
 */
export class Recorder
{
    /**
     * Screenshots taken so far, with the time each one stays in milliseconds.
     */
    private readonly shots: { image: Buffer; duration: number }[] = [];

    /**
     * Position of the pointer.
     */
    private pointer = { x: 640, y: 560 };

    /**
     * @param page Page to film.
     */
    public constructor( private readonly page: Page ) {}

    /**
     * Films what the page shows.
     *
     * @param duration Time the frame stays, in milliseconds.
     */
    public async hold( duration: number ): Promise<void>
    {
        await this.drawPointer();
        this.shots.push( { image: await this.page.screenshot( { caret: "initial" } ), duration } );
    }

    /**
     * Moves the pointer to an element, slower at both ends, then clicks it.
     *
     * @param target Element to click.
     */
    public async click( target: Locator ): Promise<void>
    {
        await this.scrollTo( target );

        const box = await target.boundingBox();

        if ( box === null )
        {
            throw new Error( "The element to click is not on the page." );
        }

        const start = this.pointer;
        const end = { x: box.x + ( box.width / 2 ), y: box.y + ( box.height / 2 ) };

        for ( let step = 1; step <= POINTER_STEPS; step++ )
        {
            const progress = ( 1 - Math.cos( Math.PI * step / POINTER_STEPS ) ) / 2;

            this.pointer = {
                x: start.x + ( ( end.x - start.x ) * progress ),
                y: start.y + ( ( end.y - start.y ) * progress )
            };
            await this.page.mouse.move( this.pointer.x, this.pointer.y );
            await this.hold( MOTION_FRAME );
        }

        await this.hold( 200 );
        await this.page.mouse.click( this.pointer.x, this.pointer.y );
    }

    /**
     * Types a text in the focused field, one frame a character.
     *
     * @param text Text to type.
     */
    public async type( text: string ): Promise<void>
    {
        for ( const character of text )
        {
            await this.page.keyboard.type( character );
            await this.hold( 90 );
        }
    }

    /**
     * Scrolls the page by steps until an element is near its middle, or as far as the page goes. An element in full
     * view already leaves the page where it is.
     *
     * @param target Element to bring into view.
     */
    public async scrollTo( target: Locator ): Promise<void>
    {
        const distance = await target.evaluate( ( element ) =>
        {
            const { top, bottom } = element.getBoundingClientRect();
            const headerHeight = 72;

            if ( top >= headerHeight && bottom <= window.innerHeight - 16 )
            {
                return 0;
            }

            const wanted = window.scrollY + ( ( top + bottom - window.innerHeight ) / 2 );
            const furthest = document.documentElement.scrollHeight - window.innerHeight;

            return Math.round( Math.min( Math.max( wanted, 0 ), furthest ) - window.scrollY );
        } );

        if ( distance === 0 )
        {
            return;
        }

        const steps = 5;

        for ( let step = 1; step <= steps; step++ )
        {
            await this.page.evaluate( ( offset ) => window.scrollBy( { top: offset, behavior: "instant" } ), distance / steps );
            await this.hold( MOTION_FRAME );
        }
    }

    /**
     * Writes the animation. Each frame keeps the area that changed since the one before, encoded without loss by the
     * canvas of the browser, and a frame that changed nothing lengthens the one before.
     *
     * @param path File to write.
     * @returns Length of the animation in milliseconds, and size of the file in bytes.
     */
    public async save( path: string ): Promise<{ duration: number; size: number }>
    {
        const encoder = await this.page.context().newPage();
        const frames: Frame[] = [];

        for ( const { image, duration } of this.shots )
        {
            const area = await encoder.evaluate( encodeChange, image.toString( "base64" ) );
            const last = frames.at( -1 );

            if ( area !== null )
            {
                frames.push( { ...area, duration, image: Buffer.from( area.image, "base64" ) } );
            }
            else if ( last !== undefined )
            {
                last.duration += duration;
            }
        }

        const first = frames[ 0 ];

        if ( first === undefined )
        {
            throw new Error( "Nothing was filmed." );
        }

        const animation = assembleAnimation( first.width, first.height, frames );

        await encoder.close();
        await writeFile( path, animation );

        return { duration: frames.reduce( ( total, frame ) => total + frame.duration, 0 ), size: animation.length };
    }

    /**
     * Draws the pointer at its position, again after a page load, which took it away. It is a popover, opened anew for
     * each frame, so it stays above the dialogs of the page.
     */
    private async drawPointer(): Promise<void>
    {
        await this.page.evaluate( ( { name, x, y } ) =>
        {
            const drawn = document.querySelector<HTMLElement>( `[${ name }]` );
            const pointer = drawn ?? document.createElement( "div" );

            if ( drawn === null )
            {
                const svg = document.createElementNS( "http://www.w3.org/2000/svg", "svg" );
                const arrow = document.createElementNS( "http://www.w3.org/2000/svg", "path" );

                svg.setAttribute( "width", "22" );
                svg.setAttribute( "height", "28" );
                arrow.setAttribute( "d", "M2 2v20l5-4.6 3.4 7.6 3.6-1.6-3.4-7.4H18z" );
                arrow.setAttribute( "fill", "white" );
                arrow.setAttribute( "stroke", "black" );
                arrow.setAttribute( "stroke-width", "1.5" );
                svg.append( arrow );
                pointer.append( svg );
                pointer.setAttribute( name, "" );
                pointer.setAttribute( "aria-hidden", "true" );
                pointer.popover = "manual";
                Object.assign( pointer.style, {
                    inset: "auto",
                    border: "0",
                    margin: "0",
                    padding: "0",
                    overflow: "visible",
                    position: "fixed",
                    background: "transparent",
                    pointerEvents: "none"
                } );
                document.documentElement.append( pointer );
            }
            else
            {
                pointer.hidePopover();
            }

            pointer.style.left = `${ x - 2 }px`;
            pointer.style.top = `${ y - 2 }px`;
            pointer.showPopover();
        }, { name: POINTER, x: Math.round( this.pointer.x ), y: Math.round( this.pointer.y ) } );
    }
}

/**
 * Encodes what changed between a screenshot and the one given before, in the page of the encoder, which keeps the last
 * screenshot between two calls. The area starts at even positions, as the animation requires.
 *
 * @param source Screenshot, a PNG in base64.
 * @returns Area that changed with its WebP in base64, or `null` when nothing changed.
 * @author Claude
 */
const encodeChange = async ( source: string ): Promise<Omit<Frame, "duration" | "image"> & { image: string } | null> =>
{
    const picture = new Image();

    picture.src = `data:image/png;base64,${ source }`;
    await picture.decode();

    const { width, height } = picture;
    const canvas = new OffscreenCanvas( width, height );
    const context = canvas.getContext( "2d", { willReadFrequently: true } );

    if ( context === null )
    {
        throw new Error( "The browser gave no canvas." );
    }

    context.drawImage( picture, 0, 0 );

    const pixels = new Uint32Array( context.getImageData( 0, 0, width, height ).data.buffer );
    const previous = Reflect.get( window, "previousPixels" ) as Uint32Array | undefined;
    let [ left, top, right, bottom ] = [ width, height, -1, -1 ];

    for ( let index = 0; index < pixels.length; index++ )
    {
        if ( pixels[ index ] !== previous?.[ index ] )
        {
            const x = index % width;
            const y = Math.floor( index / width );

            left = Math.min( left, x );
            right = Math.max( right, x );
            top = Math.min( top, y );
            bottom = Math.max( bottom, y );
        }
    }

    Reflect.set( window, "previousPixels", pixels );

    if ( right < 0 )
    {
        return null;
    }

    left -= left % 2;
    top -= top % 2;

    const area = document.createElement( "canvas" );

    area.width = right - left + 1;
    area.height = bottom - top + 1;
    area.getContext( "2d" )?.drawImage( canvas, -left, -top );

    return {
        x: left,
        y: top,
        width: area.width,
        height: area.height,
        image: area.toDataURL( "image/webp", 1 ).split( "," )[ 1 ] ?? ""
    };
};
