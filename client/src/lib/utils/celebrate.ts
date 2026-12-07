/**
 * Throws a burst of confetti from the top of an element, as the Next.js site did once a link was created. The
 * library is loaded on the first burst only, so a reader who never creates a link never downloads it, and it
 * draws nothing when the reader asked the system to reduce motion.
 *
 * @param origin Box of the element the confetti leaves from, in viewport coordinates.
 * @author Claude
 */
export const celebrate = async ( origin: DOMRect ): Promise<void> =>
{
    const { default: confetti } = await import( "canvas-confetti" );
    const { clientWidth, clientHeight } = document.documentElement;

    await confetti( {
        origin: {
            x: ( origin.x + origin.width / 2 ) / clientWidth,
            y: origin.y / clientHeight
        },
        spread: 70,
        zIndex: 999,
        particleCount: 100,
        disableForReducedMotion: true
    } );
};
