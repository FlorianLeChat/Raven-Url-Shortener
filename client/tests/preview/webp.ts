import { Buffer } from "node:buffer";

/**
 * Area of the animation a frame draws, over what the frames before it left.
 *
 * @author Claude
 */
export type Frame = {
    x: number;
    y: number;
    width: number;
    height: number;
    duration: number;
    image: Buffer;
};

/**
 * Bytes before the first chunk of a WebP file: `RIFF`, the size of the file and `WEBP`.
 *
 * @author Claude
 */
const FILE_HEADER_SIZE = 12;

/**
 * Chunks of a still WebP that hold its pixels, the only ones a frame of an animation accepts.
 *
 * @author Claude
 */
const PIXEL_CHUNKS = [ "ALPH", "VP8 ", "VP8L" ];

/**
 * Writes a number on three bytes, the lowest first, as the WebP container stores sizes, positions and durations.
 *
 * @param value Number to write, below 2^24.
 * @author Claude
 */
const uint24 = ( value: number ): Buffer =>
{
    const bytes = Buffer.alloc( 3 );

    bytes.writeUIntLE( value, 0, 3 );

    return bytes;
};

/**
 * Builds a chunk of a RIFF file: its name, its size and its content, padded to an even size.
 *
 * @param name Name of the chunk, four characters long.
 * @param content Content of the chunk.
 * @author Claude
 */
const chunk = ( name: string, content: Buffer ): Buffer =>
{
    const size = Buffer.alloc( 4 );

    size.writeUInt32LE( content.length );

    return Buffer.concat( [ Buffer.from( name, "latin1" ), size, content, Buffer.alloc( content.length % 2 ) ] );
};

/**
 * Takes the chunks that hold the pixels out of a still WebP.
 *
 * @param image Still WebP.
 * @author Claude
 */
const readPixels = ( image: Buffer ): Buffer =>
{
    const chunks: Buffer[] = [];
    let offset = FILE_HEADER_SIZE;

    while ( offset < image.length )
    {
        const size = image.readUInt32LE( offset + 4 );
        const end = offset + 8 + size + ( size % 2 );

        if ( PIXEL_CHUNKS.includes( image.toString( "latin1", offset, offset + 4 ) ) )
        {
            chunks.push( image.subarray( offset, end ) );
        }

        offset = end;
    }

    return Buffer.concat( chunks );
};

/**
 * Assembles still WebP images into an animated one that loops forever. Only the container is written here, so the
 * recording needs no encoder beyond the one of the browser.
 *
 * @param width Width of the animation.
 * @param height Height of the animation.
 * @param frames Frames in their order, at even positions, which the format requires.
 * @see https://developers.google.com/speed/webp/docs/riff_container
 * @author Claude
 */
export const assembleAnimation = ( width: number, height: number, frames: Frame[] ): Buffer =>
{
    const hasAnimation = Buffer.from( [ 0x02, 0, 0, 0 ] );
    const replacesPixels = Buffer.from( [ 0x02 ] );
    const backgroundAndEndlessLoop = Buffer.alloc( 6 );

    const content = Buffer.concat( [
        Buffer.from( "WEBP", "latin1" ),
        chunk( "VP8X", Buffer.concat( [ hasAnimation, uint24( width - 1 ), uint24( height - 1 ) ] ) ),
        chunk( "ANIM", backgroundAndEndlessLoop ),
        ...frames.map( ( frame ) => chunk( "ANMF", Buffer.concat( [
            uint24( frame.x / 2 ),
            uint24( frame.y / 2 ),
            uint24( frame.width - 1 ),
            uint24( frame.height - 1 ),
            uint24( frame.duration ),
            replacesPixels,
            readPixels( frame.image )
        ] ) ) )
    ] );

    return chunk( "RIFF", content );
};
