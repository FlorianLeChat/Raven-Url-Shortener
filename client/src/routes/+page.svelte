<script lang="ts">
	import * as m from "#lib/locales/messages.js";
</script>

<svelte:head>
	<title>{m.title()}</title>
</svelte:head>

<main class="flex min-h-dvh items-center justify-center">
	<h1 class="text-4xl font-bold">{m.hello_world()}</h1>
</main>