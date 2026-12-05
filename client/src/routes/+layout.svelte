<script lang="ts">
	/**
	 * Root layout. The prerendered page carries the base locale, while the
	 * browser picks the visitor's preferred one: `onMount` writes that locale
	 * into the `lang` and `dir` attributes so they match the rendered text.
	 */
	import "../app.css";
	import { onMount } from "svelte";
	import { getLocale, getTextDirection } from "#lib/locales/runtime.js";

	let { children } = $props();

	onMount( () =>
	{
		const locale = getLocale();

		document.documentElement.lang = locale;
		document.documentElement.dir = getTextDirection( locale );
	} );
</script>

{@render children()}