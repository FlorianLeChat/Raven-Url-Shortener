import { test, expect } from "@playwright/test";

test( "Home page", async ( { page } ) =>
{
	await page.goto( "/" );

	await expect( page ).toHaveTitle( "Raven Url Shortener" );
	await expect( page.getByRole( "heading", { name: "Hello world!" } ) ).toBeVisible();
} );