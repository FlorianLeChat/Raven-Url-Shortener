//
// Text fields of the form: the URL to shorten, its slug and its expiration date.
//

"use client";

import { Link2 } from "lucide-react";
import { useTranslations } from "next-intl";
import { lazy, useContext } from "react";
import { getLocalTimeZone, now } from "@internationalized/date";
import { DatePicker, type DateValue, Input } from "@heroui/react";
import { ServerContext } from "@/components/provider-server";

const SlugValidation = lazy( () => import( "./slug-validation" ) );

export default function InputOptions()
{
	// Constants.
	const dateNow = now( getLocalTimeZone() ); // https://github.com/heroui-inc/heroui/discussions/4711
	const minTime = dateNow.add( { days: 1 } );
	const maxTime = dateNow.add( { years: 1 } );

	// State variables.
	const messages = useTranslations( "dashboard" );
	const serverData = useContext( ServerContext );

	// HTML rendering of the component.
	return (
		<ul className="flex flex-col gap-5 md:mr-4 lg:w-1/2">
			{/* Link to shorten */}
			<Input
				as="li"
				size="lg"
				type="url"
				name="url"
				label={messages( "url_label" )}
				pattern="https?://.*"
				required
				isRequired
				isClearable
				placeholder="https://www.youtube.com/watch?v=dQw4w9WgXcQ"
				description={(
					<p className="text-default-500">
						{messages.rich( "url_description", {
							strong: ( chunks ) => <strong>{chunks}</strong>
						} )}
					</p>
				)}
				labelPlacement="outside"
				startContent={<Link2 className="mr-1" />}
			/>

			{/* Custom slug */}
			<SlugValidation />

			{/* Expiration date */}
			<DatePicker
				as="li"
				size="lg"
				name="options[expiresAt]"
				label={messages( "expiration_label" )}
				minValue={minTime as unknown as DateValue}
				maxValue={maxTime as unknown as DateValue}
				className="!pb-9"
				description={(
					<p className="text-default-500">
						{messages.rich( "expiration_description", {
							strong: ( chunks ) => <strong>{chunks}</strong>,
							offset: String( serverData?.offset ),
							timezone: String( serverData?.timezone )
						} )}
					</p>
				)}
				labelPlacement="outside"
				showMonthAndYearPickers
				suppressHydrationWarning
			/>
		</ul>
	);
}