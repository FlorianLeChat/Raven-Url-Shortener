import type { Handle } from "@sveltejs/kit/hooks";
import { getTextDirection } from "#lib/locales/runtime.js";
import { paraglideMiddleware } from "#lib/locales/server.js";

/**
 * Resolves the locale of the request and writes its language and text
 * direction into the `%paraglide.lang%` and `%paraglide.dir%` placeholders
 * of `app.html`. The Latin font of the text is preloaded, so it takes the place of the fallback before the first paint
 * whenever it can.
 */
const handleParaglide: Handle = ( { event, resolve } ) =>
    paraglideMiddleware( event.request, ( { locale } ) =>
    {
        return resolve( event, {
            preload: ( { type, path } ) => type !== "font" || path.includes( "geist-latin-wght-normal" ),
            transformPageChunk: ( { html } ) =>
                html.replace( "%paraglide.lang%", locale ).replace( "%paraglide.dir%", getTextDirection( locale ) )
        } );
    } );

export const handle: Handle = handleParaglide;
