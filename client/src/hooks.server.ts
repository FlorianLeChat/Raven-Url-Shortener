import type { Handle } from "@sveltejs/kit/hooks";
import { getTextDirection } from "#lib/locales/runtime.js";
import { paraglideMiddleware } from "#lib/locales/server.js";

/**
 * Resolves the locale of the request and writes its language and text
 * direction into the `%paraglide.lang%` and `%paraglide.dir%` placeholders
 * of `app.html`.
 */
const handleParaglide: Handle = ( { event, resolve } ) =>
    paraglideMiddleware( event.request, ( { locale } ) =>
    {
        return resolve( event, {
            transformPageChunk: ( { html } ) =>
                html.replace( "%paraglide.lang%", locale ).replace( "%paraglide.dir%", getTextDirection( locale ) )
        } );
    } );

export const handle: Handle = handleParaglide;
