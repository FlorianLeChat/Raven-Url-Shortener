---
name: Raven Url Shortener emails
description: The transactional emails of the Raven Url Shortener API, set as receipts of a decision.
colors:
  link-blue: "#0058c2"
  link-blue-dark: "#60a5fa"
  ink: "#18181b"
  body-text: "#3f3f46"
  muted-label: "#52525b"
  hairline: "#e4e4e7"
  field: "#f4f4f5"
  sheet: "#ffffff"
  success-bg: "#dcfce7"
  success-text: "#166534"
  danger-bg: "#fee2e2"
  danger-text: "#991b1b"
  pending-bg: "#fef3c7"
  pending-text: "#92400e"
  dark-field: "#09090b"
  dark-sheet: "#18181b"
  dark-rule: "#27272a"
  dark-ink: "#fafafa"
  dark-body-text: "#d4d4d8"
  dark-muted-label: "#a1a1aa"
  dark-success-bg: "#14532d"
  dark-success-text: "#bbf7d0"
  dark-danger-bg: "#7f1d1d"
  dark-danger-text: "#fecaca"
  dark-pending-bg: "#78350f"
  dark-pending-text: "#fde68a"
typography:
  headline:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    fontSize: "24px"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "-0.01em"
  wordmark:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    fontSize: "16px"
    fontWeight: 700
    letterSpacing: "-0.01em"
  title:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    fontSize: "15px"
    fontWeight: 600
    lineHeight: 1.4
  body:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    fontSize: "16px"
    fontWeight: 400
    lineHeight: 1.6
  fact:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    fontSize: "15px"
    fontWeight: 400
    lineHeight: 1.4
  fact-value:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    fontSize: "15px"
    fontWeight: 500
    lineHeight: 1.4
    fontFeature: "tnum"
  label:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    fontSize: "13px"
    fontWeight: 600
    lineHeight: 1.4
  small:
    fontFamily: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif"
    fontSize: "13px"
    fontWeight: 400
    lineHeight: 1.6
  mono:
    fontFamily: "ui-monospace, SFMono-Regular, Menlo, Consolas, monospace"
    fontSize: "13px"
rounded:
  token: "4px"
  mark: "10px"
  sheet: "12px"
  pill: "999px"
spacing:
  hair: "2px"
  xs: "4px"
  sm: "6px"
  row: "10px"
  md: "12px"
  lg: "20px"
  xl: "24px"
  2xl: "28px"
  sheet-y: "32px"
  sheet-x: "36px"
components:
  sheet:
    backgroundColor: "{colors.sheet}"
    rounded: "{rounded.sheet}"
    padding: "32px 36px"
    width: "560px"
  sheet-narrow:
    padding: "24px 20px"
  letterhead-mark:
    rounded: "{rounded.mark}"
    size: "40px"
  status-pill-success:
    backgroundColor: "{colors.success-bg}"
    textColor: "{colors.success-text}"
    typography: "{typography.label}"
    rounded: "{rounded.pill}"
    padding: "4px 10px"
  status-pill-danger:
    backgroundColor: "{colors.danger-bg}"
    textColor: "{colors.danger-text}"
    typography: "{typography.label}"
    rounded: "{rounded.pill}"
    padding: "4px 10px"
  status-pill-pending:
    backgroundColor: "{colors.pending-bg}"
    textColor: "{colors.pending-text}"
    typography: "{typography.label}"
    rounded: "{rounded.pill}"
    padding: "4px 10px"
  fact-label:
    textColor: "{colors.muted-label}"
    typography: "{typography.fact}"
    padding: "10px 16px 10px 0"
  fact-value:
    textColor: "{colors.ink}"
    typography: "{typography.fact-value}"
    padding: "10px 0"
  code-token:
    backgroundColor: "{colors.field}"
    textColor: "{colors.ink}"
    typography: "{typography.mono}"
    rounded: "{rounded.token}"
    padding: "2px 6px"
  footer-link:
    textColor: "{colors.link-blue}"
    typography: "{typography.small}"
  environment-banner:
    backgroundColor: "{colors.field}"
    textColor: "{colors.ink}"
    typography: "{typography.label}"
    rounded: "{rounded.token}"
    padding: "8px 12px"
---

# Design System: Raven Url Shortener emails

Scope: the HTML and plain-text emails the API sends (the outcome of a report review to the reporter, the daily
summary of pending reports to the administrator). Source: `server/templates/emails/`,
texts in `server/locales/emails.*.php`.
The web front-end (`legacy/`, Next.js and HeroUI, dark theme, Inter, primary #0072f5) is a separate surface and is
not documented here. The emails borrow only its face (Inter, first in the stack) and a darker, accessible shade of
its blue.

## Overview

**Creative North Star: "The Receipt of a Decision"**

An email from Raven is a receipt, not a newsletter. A white sheet on a pale zinc field carries a letterhead (the
raven mark beside the name), a status pill and a headline that give the outcome in one glance, then a ruled table of
facts that proves it, one sentence of consequence and the next step. Nothing decorates; hairlines and weight carry
the structure.

The palette is Tailwind's zinc greys with one link blue and three status tones (green, zinc, amber), each tone a
quiet tint with dark text, mirrored by a deep tint with light text in dark mode. Type is system sans with Inter
first, monospace for slugs and commands, tabular numerals in the facts. The build refuses the coloured header band,
the marketing card, the hero image and the call-to-action button.

Every email is built for the hostile client: tables and inline styles carry the whole design, so Outlook desktop and
webmails that strip `<style>` still show a correct light receipt. The `<style>` element only adds dark mode and the
narrow-screen stacking. No web font loads and no remote image is requested.

**Key Characteristics:**
- Outside production, a neutral environment banner above the letterhead names the deployment.
- White sheet (max 560px, 12px corners, 1px hairline border) centred on a zinc field.
- Letterhead: 40px raven mark tile and the name, closed by a hairline.
- Status pill and headline state the outcome before any prose.
- Receipt table: muted label left, ink value right, hairline above each row.
- Exactly one link, the public site in the footer.
- A plain-text part that says the same thing in the same order.

## Colors

Zinc neutrals, one accessible link blue, and three paired status tints; dark mode swaps each for its deep mirror.

### Primary
- **Receipt Link Blue** (link-blue): the footer link to the public site, the only link in any email. A shade
  darker than the site's brand blue #0072f5, which measures 4.45:1 on white and fails AA at 13px.
- **Night Link Blue** (link-blue-dark): the same link in dark mode.

### Secondary
Status tones, used only inside the status pill, one per email, chosen by the outcome.
- **Settled Green** (success-bg / success-text): a reported link was disabled. Dark: dark-success-bg /
  dark-success-text.
- **Rejected Red** (danger-bg / danger-text): the report was rejected and the link stays online. Dark: dark-danger-bg /
  dark-danger-text.
- **Waiting Amber** (pending-bg / pending-text): reports wait for review (administrator summary). Dark:
  dark-pending-bg / dark-pending-text.

### Neutral
- **Ink** (ink): wordmark, headline, "Next step" title, fact values, code token text.
- **Body Graphite** (body-text): the consequence and next-step paragraphs.
- **Label Zinc** (muted-label): fact labels and the footer text; passes AA on both the sheet and the field.
- **Hairline** (hairline): sheet border, letterhead rule, the rule above each fact row.
- **Field** (field): the page behind the sheet, and the code token background on the sheet.
- **Sheet** (sheet): the receipt surface.
- **Dark mode**: dark-field page, dark-sheet sheet, dark-rule borders and code token background, dark-ink,
  dark-body-text and dark-muted-label text.

### Named Rules
**The One Link Rule.** An email carries exactly one link: the public site (FRONTEND_URL) in the footer, shown
without its scheme. A reported URL is never a link; it is named by its slug in a code token.

**The Accessible Blue Rule.** Link text uses link-blue (#0058c2) in light mode and link-blue-dark in dark mode,
never the site's #0072f5, which is under 4.5:1 on white.

**The Tone Means Outcome Rule.** Colour other than zinc appears only in the status pill, and its tone is chosen by
the outcome (success, danger, pending), never for decoration.

## Typography

**Body Font:** Inter, then -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif
**Mono Font:** ui-monospace, SFMono-Regular, Menlo, Consolas, monospace

**Character:** one sans family in a few weights, set tight at the top (negative tracking on wordmark and headline)
and generous in the prose (1.6 leading). Inter is never loaded; where it is not installed the system face takes
over.

### Hierarchy
- **Headline** (700, 24px, 1.25, -0.01em; 22px under 620px): the outcome, one `<h1>` per email.
- **Wordmark** (700, 16px, -0.01em): "Raven Url Shortener" in the letterhead.
- **Title** (600, 15px, 1.4): the "Next step" `<h2>`, the only subheading.
- **Body** (400, 16px, 1.6): consequence and next-step paragraphs.
- **Fact** (400 label / 500 value, 15px, 1.4, tabular numerals on values): the receipt table.
- **Label** (600, 13px, 1.4): the status pill text.
- **Small** (400, 13px, 1.6): the footer.
- **Mono** (13px): slugs, console commands and API routes inside code tokens.

### Named Rules
**The No Web Font Rule.** No `@font-face`, no font link. The stack names Inter first and falls back to system sans.

**The Code Is Mono Rule.** A slug, a command or an API route is set in a mono code token; dates and decisions are
plain fact values.

## Layout

A single centred column. The page table (full width, field background, 32px 12px padding) holds the sheet table
(width 100%, max-width 560px) and, below it, a footer table of the same max width. Sheet padding is 32px vertical,
36px horizontal; under 620px it drops to 24px 20px and the headline to 22px.

Vertical rhythm inside the sheet: letterhead row with 20px below, hairline, 28px then the pill, 12px then the
headline, 20px then the fact table; fact rows pad 10px top and bottom; 20px before the consequence paragraph; 24px
before the "Next step" title and 6px after it. The footer sits 20px under the sheet, centred, 6px between its two
paragraphs.

The fact table puts the label left (nowrap, 16px gap) and the value right-aligned, as on a receipt. Under 620px both
cells stack, left-aligned, the label 2px above the value with no rule between them. A code fact always stacks,
label row above value row, because a slug or a command neither fits beside its label nor reads as an amount.

### Named Rules
**The Tables And Inline Styles Rule.** Every layout and visual property is a table attribute or an inline style.
The `<style>` element holds only the `prefers-color-scheme: dark` overrides and the `max-width: 620px` stacking,
both with `!important` against the inline values. A client that strips `<style>` must still render a correct light
receipt.

**The Same Order In Plain Text Rule.** The plain-text part follows the HTML order: the environment banner outside
production, "Headline (status)", the facts as `Label: value` lines, the consequence, "Next step: ...", a `---` rule,
the footer reason, the automatic-sending line and the site URL. Sections are separated by one empty line; empty
sections are dropped.

## Elevation & Depth

Flat. No shadows anywhere. Depth comes from one tonal step (white sheet on the zinc field, dark sheet on the darker
field) and a 1px hairline border around the sheet.

### Named Rules
**The Flat Receipt Rule.** No `box-shadow`, no gradients, no background images. Structure is hairlines and tone.

## Shapes

Soft rectangles and one capsule. The sheet has 12px corners, the raven mark tile 10px, code tokens 4px, the status
pill is a full capsule (999px). Rules are 1px solid hairlines. Outlook desktop drops `border-radius` and the padding
of inline `<span>` elements: the sheet then has square corners and the pill becomes tinted text. Both degrade
cleanly; no shape carries meaning on its own.

## Components

### Environment Banner
- **Structure:** a paragraph at the top of the sheet, 20px above the letterhead, rendered only when the `environment`
  variable is set (every deployment but the production): "This email comes from the test environment."
  (`layout.environment`). The subject of the email starts with `[TEST]` or `[DEV]` in the same deployments.
- **Style:** field background (dark-rule in dark mode, through the `token` class), ink text, label type, token
  corners, 8px 12px padding. Zinc only: the deployment is not an outcome, so it takes no status tone.
- **Plain text:** the same sentence opens the plain-text part, as its first section.

### Letterhead
- **Structure:** a two-cell row: the raven mark (`cid:raven.png`, a 128px PNG shown at 40px, rounded mark corners,
  empty `alt` because the name sits beside it), then the wordmark; a hairline row closes it.
- **Source:** the mark is attached inline by EmailRenderer, never fetched from a server.

### Status Pill
- **Shape:** full capsule, 4px 10px padding, label type.
- **Tones:** success, danger or pending, chosen by the template's `tone` block; dark mode swaps to the
  deep mirror tint via `.tone-*` classes.
- **Content:** a short state ("Link disabled", "Link kept online", "Pending"), not a section label.

### Receipt Table (fact rows)
- **Plain fact:** label in muted-label, value in ink at weight 500 with tabular numerals, right-aligned, hairline
  above the row.
- **Code fact:** label row with the hairline, then the value as a code token on its own row.
- **Code token:** field background (dark-rule in dark mode), mono 13px, token corners, 2px 6px padding, wraps
  anywhere with cloned box decoration so a long command keeps its tint across lines.

### Next Step
- **Structure:** a 15px/600 title (`layout.next`: "Next step", "Prochaine étape") over a body paragraph; rendered only
  when the template's `next` block is not empty.

### Footer
- **Structure:** outside the sheet, centred, small type in muted-label: the reason the recipient gets the email,
  then the automatic-sending line and, when `site_url` is set, the one link (underlined, link-blue, scheme removed).

## Do's and Don'ts

### Do:
- **Do** build every new email on `layout.html.twig` and `layout.txt.twig` and fill their blocks (`tone`, `status`,
  `heading`, `facts`, `content`, `next`, `footer`); add facts through `_fact.html.twig`.
- **Do** put every style inline and keep `<style>` for the dark and 620px overrides only.
- **Do** give every class that changes in dark mode (`ink`, `body`, `muted`, `rule`, `token`, `link`, `tone-*`) its
  override in the dark media query.
- **Do** use link-blue (#0058c2) for link text, and keep the one footer link.
- **Do** set slugs, commands and API routes in a code token, and give each email a plain-text part in the same order.
- **Do** write every text in `server/locales/emails.en.php` and `server/locales/emails.fr.php`.

### Don't:
- **Don't** load web fonts or remote images, and don't add tracking pixels or redirected links.
- **Don't** make a reported URL clickable; name the link by its slug.
- **Don't** use #0072f5 for text on white.
- **Don't** add a coloured header band, a hero image, a call-to-action button or a second link.
- **Don't** add a kicker or eyebrow label above the headline; the status pill is the only element between the
  letterhead and the headline.
- **Don't** add shadows or gradients, or rely on `border-radius` or span padding to carry meaning (Outlook drops
  both).
