=== MJC Designs AI Proposal Studio ===
Contributors: mjcdesigns
Tags: bricks, ai, design, page builder, web design
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A lightweight AI proposal tool for Bricks Builder with private previews and review before applying.

== Description ==

MJC Designs AI Proposal Studio lets Bricks editors capture a saved page, request a design, review a private preview, and confirm before applying. It is independently developed by MJC Designs, without Bricks affiliation or endorsement.

Features:

* Bricks prompts, models, presets, and private chat.
* Saved capture, private previews, and filterable Change Review with grouped setting changes.
* Movable panel, detachable prompt, and six saved themes.
* Full-page planning and optional reference image guidance.
* Control validation, default responsive guidance, design context, and sparse-page checks.
* Activity details, timestamps, unread counts, and minimize.
* Stable chat updates that preserve usage reports and controls.
* Provider usage, Stop generating, budgets, and request locking.
* Planning diagnostics, incomplete-response handling, and retry guidance.
* One-time recovery, manual refresh, and availability checks.
* Confirmed Clear data for private page records and chat.
* Dashboard, help, policy text, and data export/erasure.

Proposals use registered native Bricks controls, not arbitrary CSS, JavaScript, PHP, or custom attributes. Style values reject CSS rules and embedded asset URLs. New images must already appear in saved page data; a reference image guides only. The plugin publishes no posts and cannot guarantee visual quality or an exact image match. By default, the AI is instructed to check desktop, tablet, and mobile layouts for clipping, overflow, overlap, and readable content; review the private preview at those widths before applying.

Requires WordPress 7.0+, PHP 7.4+, Bricks 2.4+, and a compatible provider in Settings > Connectors. Enable bricks/get-page-elements, bricks/set-page-elements, and bricks/get-element-schema in Bricks > AI > Abilities. Capabilities lists optional context abilities.

See the plugin's Dashboard and help pages.

== Installation ==

1. Install Bricks, then activate this plugin.
2. Configure a provider in Settings > Connectors and enable the required Bricks abilities.
3. Open a saved Bricks document, choose a model, and capture the latest saved version.
4. Enter a request, optionally attach an image, confirm generation, and review the preview. Stop generating preserves the prompt and capture.
5. After applying, refresh Bricks. Save first if needed: capture excludes unsaved edits, and refresh can discard them.

== Other Notes ==

= Usage limitations =

Proposal Studio is provided as is, without warranty to the extent permitted by law. Review results and keep an independent backup. Compatibility, accuracy, accessibility, and legal compliance are not guaranteed; non-excludable rights remain. See Terms and Conditions and LICENSE.txt.

= External AI services =

The WordPress AI Client sends your prompt, saved Bricks content, design context, and any reference image through your Connector to the selected provider. Image analysis, full-page planning, and corrections may add billable requests. Previous chat and proposals are not design examples. The plugin manages no API keys and sends no data to MJC Designs.

Provider services and policies:

* OpenAI API: https://platform.openai.com/docs/overview — terms: https://openai.com/policies/service-terms/ — data: https://openai.com/business-data/
* Google Gemini API: https://ai.google.dev/gemini-api/docs — terms: https://ai.google.dev/gemini-api/terms — privacy: https://policies.google.com/privacy
* Anthropic API: https://www.anthropic.com/api — terms: https://www.anthropic.com/legal/commercial-terms — data: https://www.anthropic.com/legal/data-processing-addendum

Other Connectors may work. Check terms, privacy, and pricing. Usage shows tokens, not cost.

Confirmed Stop prevents further calls and proposal saving. An active call may still count toward usage; unconfirmed stops are reported.

= Privacy and retention =

Private user metadata holds up to 100 chat/Activity messages per user and document, plus model and theme preferences. Chat-save failure and recovery entries in Activity stay only in the open editor session. Captures, unfinished prompts, and image bytes stay in open-page memory. Reference images are sent for the request, never saved in history, proposals, or Media Library. Stop markers last up to 15 minutes after the latest stop. Launcher position and prompt height stay in the browser.

Private proposal/recovery records hold saved Bricks data up to 30 days. A preview draft copies source content and most metadata; only its creator can view it while able to edit the source document. It expires after one hour, though scheduled cleanup may run late. Apply/Reject normally removes it sooner; failures are reported or retained for retry.

Recovery works once, within 30 days, while the saved page matches the applied result. Successful Clear data removes your history and private records for the open document and resets its capture, prompt, and image, without changing the page or others' records.

Personal data export includes chat, preferences, and record details, not full Bricks copies. Erasure, user deletion, and uninstall remove plugin-owned WordPress data. Persistent-cache Stop markers expire within 15 minutes of the latest stop. Applied pages and browser preferences remain; backups and logs follow site retention. See Privacy for details and editable policy text.

== Frequently Asked Questions ==

= What do I need to get started? =

Configure a Connector and required Bricks abilities, then choose a model.

= Why do I need to capture the latest saved version? =

Capture excludes unsaved edits. Save in Bricks first, then capture again.

= Does generating a proposal change my page? =

No. Review the private preview and select Changes to compare designs. Use the category buttons to filter the recorded changes. Multiple settings changed on one element appear in one expandable entry. Only Apply edits the page; no effective changes means no preview.

= How can I use a reference image? =

Attach one JPG, PNG, or WebP up to 5 MB with an image-capable model. It guides the design but is not inserted.

= Can I stop a generation? =

Yes. Stop preserves your prompt, image, and capture. A confirmed stop prevents more calls and a proposal, but an active provider call may still count toward usage. The panel reports unconfirmed stops.

= Who can view a preview, and how long is it available? =

Only the signed-in creator, while able to edit the source document. Previews expire after one hour; Apply or Reject tries to remove them sooner and reports cleanup failures.

= What if I save more changes before applying? =

Capture and generate again, or explicitly approve overwriting with the reviewed proposal.

= What happens after I apply a proposal? =

Refresh Bricks to load it. One-time restore lasts up to 30 days if the saved page still matches; refresh again after restoring.

= Is my history saved, and how do I clear it? =

WordPress keeps up to 100 messages per user and page. If a chat save fails, a separate notice offers Retry saving chat; it clears after a successful save. Clear data removes your history and private records without editing the page.

= Where can I read error details and AI usage? =

Open Activity for details; expand AI usage under a result or error for request data.

= Does AI generation cost money? =

Possibly. Generation may make several provider requests. Usage shows tokens, not cost; check provider pricing.

== Screenshots ==

1. Applied slider proposal, preview, and recovery actions.
2. Activity, prompt area, and restoration actions.
3. Confirm generation.
4. Review actual element changes and before-and-after settings before applying a proposal.
5. Confirm proposal rejection.
6. Confirm proposal apply.
7. Launch Proposal Studio from Bricks.
8. Ocean Blue theme.
9. Forest Green theme.
10. Strawberry Milk theme.
11. Saffron Yellow theme.
12. Lilac Mist theme.
13. Expanded AI usage details.
14. Confirm recovery restore.

== Changelog ==

= 1.0.0 =

Plugin Release

Features
1. A focused prompt panel in the Bricks editor with a searchable AI model selector, prompt presets, and up to 100 private WordPress chat messages per user and page, with a retry notice if chat saving fails.
2. Capture of the latest saved Bricks version, private proposal previews, and confirmation before Apply, Reject, or overwrite. A draggable, resizable Change Review window compares the recorded saved and proposed designs, showing added, removed, edited, moved, and reordered elements with before/after setting values, category filters, expandable groups for multiple setting changes on one element, and paginated results. It requires no additional AI request and is available while the proposal preview remains available.
3. A movable launcher, draggable panel, detachable prompt area, and six color themes saved to the WordPress account.
4. Page-specific planning for recognized full-page requests and one optional reference image for visual guidance.
5. Validation against registered Bricks controls, default desktop-to-mobile guidance against clipping and overflow, optional design and dynamic-data context, supported live query loops, static blog-card layouts, and extra coverage checks for sparse pages.
6. An independent, draggable and resizable Activity window for action and error details, short error notices in chat, local timestamps, and unread activity counts. Minimizing the assistant also minimizes Activity, Change Review, and the detached prompt area.
7. Stable chat updates that preserve open usage reports and controls during polling.
8. Provider-reported request usage, Stop generating with prompt retention, shared identical control descriptions, text-size budgets, concurrent-generation protection, and incomplete-response handling.
9. Specific planning diagnostics for missing fields, unreadable responses, incomplete sections, and returned versus required section counts, with retry guidance in Activity.
10. A one-time recovery backup after Apply, a Refresh page action after applying or restoring, and availability checks for proposal and restore controls.
11. A confirmed Clear data action for your private proposals, previews, recovery backups, and WordPress chat on the open page.
12. A WordPress dashboard with a Quick Guide, Connector setup, and About, Capabilities, Privacy, Terms and Conditions, and FAQ pages, plus editable text for the WordPress Privacy Policy guide and personal data export and erasure support.
