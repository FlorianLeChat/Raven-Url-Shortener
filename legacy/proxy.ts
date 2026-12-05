import createIntlMiddleware from "next-intl/middleware";
import { NextRequest, NextResponse } from "next/server";

import { getLanguages } from "./utilities/i18n";
import { getLinkDetails } from "@/app/dashboard/actions/get-link-details";

const routePrefixes = [ "dashboard", "redirect", "manager" ];

/**
 * Redirects the visitor of a short link. The response is never stored by Varnish or the browser:
 *  the API decides each visit, and a link renamed, deleted, disabled or reported must stop redirecting at once.
 */
const redirectLink = ( url: URL ) =>
{
	const response = NextResponse.redirect( url );
	response.headers.set( "Cache-Control", "private, no-store" );

	return response;
};

/**
 * Sends the visitor of a short link, reached by its UUID or its slug, to its destination or to the warning page,
 *  or to the home page when the link is disabled or reported. Any other path goes through the routing
 *  of the languages.
 */
export default async function proxy( request: NextRequest )
{
	const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
	const slugPattern = /^[a-zA-Z0-9-]+$/;

	const pathName = request.nextUrl.pathname.slice( 1 );
	const isValidUuid = uuidPattern.test( pathName );
	const isMaybeSlug = pathName.length <= 50 && slugPattern.test( pathName );
	const isUnknownRoute = !routePrefixes.some( ( prefix ) => pathName.startsWith( prefix ) );
	const shouldCheckPath = isValidUuid || isMaybeSlug;

	if ( shouldCheckPath && isUnknownRoute )
	{
		const details = await getLinkDetails( pathName );

		if ( details.state && details.data )
		{
			if ( !details.data.enabled )
			{
				return redirectLink( new URL( `${ request.nextUrl.basePath }/?error=disabled`, request.nextUrl ) );
			}

			if ( details.data.reported )
			{
				return redirectLink( new URL( `${ request.nextUrl.basePath }/?error=reported`, request.nextUrl ) );
			}

			if ( details.data.trusted || request.cookies.has( "NEXT_REDIRECTION" ) )
			{
				return redirectLink( new URL( details.data.url, request.nextUrl ) );
			}

			return redirectLink( new URL( `${ request.nextUrl.basePath }/redirect/${ pathName }`, request.nextUrl ) );
		}
	}

	// Source: https://next-intl-docs.vercel.app/docs/getting-started/app-router-server-components
	const handleI18nRouting = createIntlMiddleware( {
		locales: getLanguages(),
		localePrefix: "never",
		defaultLocale: "en"
	} );

	return handleI18nRouting( request );
}

export const config = {
	matcher: [ "/", "/((?!api|_next|_vercel|.*\\..*).*)" ]
};