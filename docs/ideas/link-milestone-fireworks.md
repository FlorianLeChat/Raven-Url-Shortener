# Fireworks for link milestones

Status: postponed until links have statistics. Nothing is built.

## Idea

Show fireworks when a short link reaches a visit milestone (for example its 100th, 1,000th and 10,000th visit), the
way confetti already marks the creation of links. It belongs to the page where a creator follows their link, which
does not exist yet.

## Why it waits

- The API counts the visits of a link only when the link has a visit limit, and otherwise keeps the day of the last
  visit alone (see the privacy policy and `docs/PRODUCT.md`). A milestone needs a count on every link.
- There is no page showing a link to its creator: link management is still marked "soon" in the header, and a link
  is managed only through its API key.
- A count of visits on the website alone (in `localStorage`) would measure the reader, not the link, and would not
  match the product promise that nothing tracks visitors.

## What it needs first

1. A per-link statistics feature in the API: a visit counter on every link, exposed to the holder of the API key
   only. The privacy policy, `docs/PRODUCT.md` and `server/openapi.yaml` change with it.
2. The link management page of the website, which reads that counter with the API key.
3. Then, on that page: fireworks once per milestone and per browser, when the counter passes a milestone since the
   last time the page showed it. The last milestone seen can stay in `localStorage`, since it only records what this
   reader was already shown.

## How to build it then

- Reuse `canvas-confetti`, already loaded on demand by `client/src/lib/utils/celebrate.ts`: the fireworks
  example of its documentation is a few timed bursts from random origins, so no new dependency is needed.
- Keep `disableForReducedMotion`, and announce the milestone in text as well ("100 visits"), so the event does not
  rely on the animation.
- Choose the milestones in `client/src/lib/config/`, and cover the trigger with a Playwright spec that mocks the
  statistics response.
