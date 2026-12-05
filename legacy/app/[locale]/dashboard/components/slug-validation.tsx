"use client";

import debounce from "lodash/debounce";
import { addToast, Input } from "@heroui/react";
import { useTranslations } from "next-intl";
import { useContext, useState } from "react";
import type { ErrorProperties } from "@/interfaces/ErrorProperties";
import { ServerContext } from "@/components/provider-server";

type SlugCheckResponse = ErrorProperties | {
	available: boolean;
};

/**
 * Pattern of a custom slug, the one the API routes accept: letters and digits, in groups joined by single dashes.
 */
const SLUG_PATTERN = "^[a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*$";
const SLUG_REGEX = new RegExp( SLUG_PATTERN );

/**
 * Field of the custom slug, telling as the user types whether another link already uses it.
 */
export default function SlugValidation()
{
	const messages = useTranslations();
	const serverData = useContext( ServerContext );
	const [ isAvailable, setIsAvailable ] = useState( true );

	/**
	 * Asks the API whether the slug is still available.
	 */
	const checkSlug = async ( slug: string ) =>
	{
		const data = new FormData();
		data.set( "slug", slug );

		try
		{
			const response = await fetch( `${ process.env.NEXT_PUBLIC_BACKEND_URL }/v1/slug`, {
				body: data,
				method: "POST"
			} );

			const json = ( await response.json() ) as SlugCheckResponse;

			console.log( "Slug availability checking response." );
			console.table( json );

			if ( response.ok && "available" in json )
			{
				return {
					state: true,
					available: json.available
				};
			}

			return {
				state: false,
				message: messages( "errors.slug.check_failed" )
			};
		}
		catch ( error )
		{
			console.log( "An error occurred while fetching the slug availability." );
			console.table( error );

			return {
				state: false,
				message: messages( "errors.generic_unknown" )
			};
		}
	};

	/**
	 * Checks the typed slug once the user stops typing for half a second. An empty field is always valid,
	 *  and a malformed one is not sent: the API refuses it, and the pattern of the field already flags it.
	 */
	const updateSlugValidation = debounce( async ( value: string ) =>
	{
		const isWellFormed = SLUG_REGEX.test( value );

		if ( !isWellFormed )
		{
			setIsAvailable( true );
			return;
		}

		const validationCheck = await checkSlug( value );

		if ( !validationCheck.state || "message" in validationCheck )
		{
			addToast( {
				color: "danger",
				title: messages( "errors.check_error" ),
				description: validationCheck.message
			} );

			return;
		}

		setIsAvailable( validationCheck.available );
	}, 500 );

	return (
		<Input
			as="li"
			size="lg"
			name="slug"
			label={messages( "dashboard.slug_label" )}
			onClear={() => setIsAvailable( true )}
			pattern={SLUG_PATTERN}
			maxLength={50}
			isInvalid={isAvailable ? undefined : true}
			isClearable
			placeholder="my-super-slug"
			description={(
				<p className="text-default-500">
					{messages.rich( "dashboard.slug_description", {
						strong: ( chunks ) => <strong>{chunks}</strong>
					} )}
				</p>
			)}
			errorMessage={isAvailable ? undefined : messages( "errors.slug.already_used" )}
			startContent={(
				<span className="pointer-events-none whitespace-nowrap text-default-400">
					{serverData?.domain}
				</span>
			)}
			onValueChange={updateSlugValidation}
			labelPlacement="outside"
		/>
	);
}