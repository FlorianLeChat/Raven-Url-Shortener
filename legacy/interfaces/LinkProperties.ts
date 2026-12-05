//
// Details of a shortened link, as answered by the PHP back-end.
//
interface PhpDate
{
	date: string;
	timezone_type: number;
	timezone: string;
}

export interface LinkProperties
{
	// Unique identifier.
	id: string;

	// Original URL of the link.
	url: string;

	// Custom slug of the link.
	slug: string;

	// Activation state of the link.
	enabled: boolean;

	// Report state of the link.
	reported: boolean;

	// Trust state of the link.
	trusted: boolean;

	// Options chosen by the creator of the link.
	options: {
		// Whether a password protects the link.
		passwordProtected: boolean;

		// Expiration date of the link.
		expiresAt: PhpDate | null;

		// Visits counted against the visit limit.
		visits: number;

		// Visit limit of the link.
		maxVisits: number | null;

		// What happens once the visit limit is reached.
		maxVisitsAction: "expire" | "delete";

		// API key of the link, only in the response creating it.
		apiKey: string | null;

		// Webhook receiving the events of the link.
		webhook: {
			// HTTPS address of the webhook.
			url: string;

			// Events the webhook receives.
			events: string[];

			// Whether the webhook still receives the events.
			enabled: boolean;

			// Secret signing the events, only in the response that generated it.
			secret: string | null;
		} | null;
	};

	// QR code of the link.
	qrCode: string | null | undefined;

	// Date of the last visit of the link.
	visitedAt: PhpDate;

	// Creation date of the link.
	createdAt: PhpDate;

	// Date of the last update of the link.
	updatedAt?: PhpDate;
}