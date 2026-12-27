import { PUBLIC_API_URL } from "$app/env/public";
import type { RequestHandler } from "@sveltejs/kit";

/**
 * Written at build time like the pages, since the site has no server.
 *
 * @author Claude
 */
export const prerender = true;

/**
 * Summary of the site for a language model given its address alone (https://llmstxt.org): what the service does, and
 * where to find the MCP server, the documentation of the API and the pages. The pages use relative paths, which hold
 * under the project path of GitLab Pages too. The file cannot tell whether the administrator keeps the MCP server
 * open, so it says that they may close it.
 *
 * @author Claude
 */
const SUMMARY = `# Raven Url Shortener

> Self-hosted URL shortener, without an account or cookies. A link can have a custom ending, a password, an expiration date or a visit limit.

A link is managed with its management key, shown once when it is created with one. Never publish this key.

## For AI assistants

- [MCP server](${ PUBLIC_API_URL }/v1/mcp): creates, reads, changes and deletes short links, and tells where one leads, over the Streamable HTTP transport. The administrator may close it, or ask for an access key to create a link.
- [REST API documentation](${ PUBLIC_API_URL }/docs): endpoints, authentication, limits and errors.

## Pages

- [Shorten links](shorten): form for one or several links.
- [Manage a link](manage): takes the management key of the link.
- [Report a link](report): for a dangerous or illegal link.
- [Help](help): common questions, and how to set up an AI assistant.
- [Terms of use](terms)
- [Privacy policy](privacy)
`;

/**
 * Answers the summary as plain text.
 *
 * @author Claude
 */
export const GET: RequestHandler = () => new Response( SUMMARY, { headers: { "Content-Type": "text/plain; charset=utf-8" } } );
