## 0.18.3 — 2026-12-02

Includes everything in 0.18.2, plus fixes from Simon's live testing of 0.18.2 on 2026-12-02. No database changes (schema stays 0.5.0).

- CSS design tokens moved to `:root` in `assets/css/ceam-public.css`, so every plugin root inherits them. Previously the tokens (--ceam-pink-deep, --ceam-body, --ceam-ink, --ceam-blue-tint and the rest) were defined only on a selector list that did not include `.ceam-character-proposal` or `.ceam-login-box`, so `var()` was undefined there: the proposal submit button had white text on a transparent background (pink only on hover), field text inherited the theme pink, the confirmation notice rendered as plain pink text with no box, and the login boxes on My Registrations, Characters, Character Proposal and Event Characters showed pink text, borderless inputs and a white/invisible Log In button, while Event Registration (wrapped in `.ceam-registration`) was correct. The old scoped token selector list is removed; all 12 tokens used by `var(--ceam-*)` are defined on `:root`
- Duplicate proposal check in `includes/class-ceam-character-proposals.php` `submit()`: as well as the existing check against the active catalogue, the proposals table is now checked for an existing pending proposal with the same character name and franchise (case-insensitive, trimmed). If found, an error notice is returned: "This character has already been proposed and is awaiting administrator review."
- Admin Character proposals list is now a table (`widefat striped`) with columns Checkbox, Character, Franchise, Submitted by, Submitted, Status (pill) and Actions, plus a checkbox column with bulk actions Hide selected, Revoke selected and Delete selected (nonce, `manage_options` check and confirmation). The moderation form for pending proposals is in a separate section below the table, so the bulk form and the moderation forms are never nested. Filter tabs, per-item Hide and Clear all actioned are unchanged (hide-not-delete, hidden IDs in the `ceam_proposals_hidden` option)
- Revoke (per-item and bulk, approved/rejected proposals only): the proposal goes back to Pending, `approved_character_id` is cleared, and its catalogue character is removed — unless the character has active daily allocations or allocations, in which case it is archived instead, so registration history is not broken. The proposal's moderation notes are kept
- Delete (per-item and bulk, any status, permanent): removes the proposal record, and for an approved proposal its catalogue character too, subject to the same allocation safeguard (delete if unallocated, archive if allocated). Deleting a proposal does not delete any registration or event history. This is explicitly for test accounts and spam registrations; hiding remains the normal way to clear actioned proposals
- Event Registration (`includes/class-ceam-public.php`): one `<form>` per event, each with its own nonce and its own "Save registration for [event title]" button, with that event's questions, slots and character choice inside it and existing selections pre-filled. The event-attendance checkbox in the legend is removed — submitting an event's own form is what selects it. The backend accepts a single event at a time via the hidden `ceam_events[]` field and validates only that event's required fields, slots and character allocations; the transaction and allocation logic per event, the result message, and the AJAX submit handler are unchanged, and no database schema change is made
- Frontend H2 section titles removed: the plugin no longer renders its own H2 titles on the member pages, because the CA- pages now use their own Heading blocks for titles. Removed: "My member profile" (profile editor), "Upcoming events", "My characters" and "Member links" (member dashboard, `includes/class-ceam-member-portal.php`), "Event registration" (`includes/class-ceam-public.php`), and the event title on the Event Characters page (`includes/class-ceam-registration-views.php`). Kept: the member display-name H2s (dashboard profile header and member detail header — those are a person's name, not a section title) and all WordPress admin H2s (Character proposals, Member character finder, moderation forms). The yellow divider that used to sit under the H2 (4px yellow rule) now sits at the top of each shortcode root instead — a 4px yellow top border with padding on `.ceam-registration`, `.ceam-character-directory`, `.ceam-event-characters`, `.ceam-my-registrations`, `.ceam-member-portal`, `.ceam-member-directory`, `.ceam-member-detail`, `.ceam-member-profile`, `.ceam-character-proposal` and `.ceam-login-box` — and the existing H2 CSS rules are kept for the headings that remain
- Character directory images are now square 396x396: a new image size `ceam-character-square` (396x396, hard crop) is registered in the main plugin file (`add_image_size` on `after_setup_theme`) and used in `includes/class-ceam-character-directory.php` instead of `medium`, and the card image area is square regardless of the source image (aspect-ratio 1/1, object-fit cover, no padding). The 396x396 size is generated for new uploads; existing images need a thumbnail-regeneration step (e.g. the Regenerate Thumbnails plugin) to get the new size, and the CSS square crop covers them in the meantime. Character images are chosen from the Media Library in the admin Character catalogue editor, so no upload-path change was needed. The member profile image (96px avatar) and the member directory thumbnail are unchanged
- Fixes from Simon's live testing of 0.18.3 on 2026-12-02: the AJAX registration submit handler (`assets/js/ceam-public.js`) called `form.reset()` on a successful save, clearing the slots, character choices and answers just saved, and the success modal only reloaded the page when its OK button was clicked — closing it via ×, the backdrop or Escape left a blank form. The reset is removed, and every modal dismissal route (OK, ×, backdrop, Escape) now reloads the page after a successful save, so the member sees the pre-filled form. The PHP pre-fill itself was already correct and is unchanged. Checkboxes in the plugin forms are now the larger 1.25em deep-pink style already used on the My Profile checklist (slot options, event-question checkboxes, proposal and login checkboxes). The Event Characters view shows the event title again as `<h2 class="ceam-event-characters-title">`, styled like the Event Registration legend (yellow background, near-black bold uppercase text), one title per event; the other removed H2s stay removed. The Character Proposal form now has an introductory paragraph explaining that a character not in the directory can be proposed here and will be added to the catalogue if approved. Fixed a bulk-action bug in the admin proposals list: the invalid-action check in `bulk()` ended with an unconditional `exit;` (missing braces), so every bulk action stopped at a blank white `admin-post.php` page with nothing applied — the proposal stayed approved, which is exactly what Simon saw on bulk Revoke while single Delete worked. Bulk Hide/Revoke/Delete now redirect back to the proposals list with a results notice; `remove_catalogue_character()` now reports a database failure, and revoke/delete/bulk leave the proposal unchanged and redirect back with an error notice in that case, instead of failing silently
- Live WordPress testing by Simon on this branch is still outstanding; GitHub Actions PHP syntax check (php-lint) is the first syntax check

## 0.18.2 — 2026-12-01

Proposal fixes, admin proposals and login boxes. No database changes (schema stays 0.5.0) and no changes to event registration, allocation or member data.

- Character proposal form now loads the plugin stylesheet (`ceam-public`), so the "Submit character proposal" button is a proper pink button on its standalone page
- Proposal result messages are now shown in a noticeable notice box: blue success variant for a submitted proposal, pink error variant for a missing name, a duplicate character or a failed save. Proposal results are now stored as a typed transient (success/error) instead of a plain string
- Admin Character proposals list: status filter tabs (All / Pending / Approved / Rejected / Hidden) with counts; per-item Hide and a Clear all actioned button for actioned proposals only. Hidden proposal IDs are stored in the `ceam_proposals_hidden` option; hidden proposals are removed from the list but kept in the database and can be shown again. Pending proposals cannot be hidden. Both actions need a WordPress nonce, a `manage_options` capability check and a confirmation step. Hiding a proposal does not delete the catalogue character created from it
- Admin proposals layout (plain WordPress admin styling, in `assets/css/ceam-admin.css`): status pills (Pending yellow, Approved blue, Rejected black), franchise shown only when one exists, description or "No description given", submitted date, and the outcome (approved character name/ID or moderation notes) shown after actioning; moderation fields laid out in a grid with labels above the inputs
- Logged-out visitors on all seven member-only shortcodes (`ceam_member_portal`, `ceam_member_profile`, `ceam_my_registrations`, `ceam_event_registration`, `ceam_character_directory`, `ceam_character_proposal`, `ceam_event_characters`) now see a styled notice box with a native WordPress login form (`wp_login_form()`, redirecting back to the same page) instead of a plain "Please log in…" line. The public member directory (`ceam_member_directory`) is unchanged. New shared helper `CEAM_Login_Box` in `includes/class-ceam-login-box.php` so the planned `[ceam_login]` shortcode can reuse it; no `[ceam_login]` shortcode is added in this release
- Sweep: every shortcode now enqueues `ceam-public` before its logged-out return (character directory, my registrations, event characters and event registration fixed); `.ceam-notice` CSS now also covers the character proposal, character directory, member portal, member directory, event characters and login box, with success/info and error variants; unused Bootstrap `alert` classes removed from the registration result message
- Live WordPress testing by Simon on this branch is still outstanding; GitHub Actions PHP syntax check (php-lint) is the first syntax check

## 0.18.1 — 2026-12-01

Frontend refresh, tested. No database changes (schema stays 0.5.0) and no logic, allocation or admin changes — presentation only.

- Frontend refresh to match cosplay-allstars.co.uk (blue #0685e3, hot pink #ea4fb1, yellow #fbe006, cream #ebe9e1, sharp corners)
- Sharp-cornered panels, colour-block section headers, flat pink/blue buttons, status pills for Available / Taken / Full / Unlimited and registration statuses, consistent notices, and a cream result modal matching the site's subscribe modal
- Availability and registration status text now wrapped in pill spans (no logic, database or allocation changes)
- Layout fixes from logged-in testing (2026-12-01): pale-pink body text forced back to near-black ink; dashboard and registration slot lists split into separate spaced blocks with the character as a chip; profile form fields widened to full width and the character checklist set as a two-column grid; character proposal form widened with a proper pink submit button; character cards given equal heights and a placeholder image area when no image; Member Links and Edit profile shown as theme-style buttons; event character table spacing improved (no logic, database or allocation changes)
- Tested 2026-12-01: GitHub Actions PHP syntax check (php-lint) passed, and live WordPress testing on cosplay-allstars.co.uk — all eight test pages checked logged out, and the dashboard, profile, registrations, event registration, characters, character proposal and event characters pages checked logged in with no layout issues found

## 0.18.0 (development)

- Member profile editor and save handler now check the database version before querying or saving profile data, avoiding access during an incomplete upgrade.

- Member dashboard event filtering now excludes past events where the end date is missing, while retaining undated open events.
- Added member profile shortcode `[ceam_member_profile]` with profile image upload, town/city, UK postcode outward code, biography, visibility and multiple character associations
- Added `[ceam_member_portal]` dashboard showing profile summary, upcoming events, registration status, selected activities and associated character choices
- Added `[ceam_member_directory]` with public and members-only visibility filtering; private profiles and contact details are excluded
- Directory entries link to individual member profile views with visibility checks; private profiles remain limited to their owner and administrators
- Added `ceam_member_characters` relationship table; database schema 0.5.0
- Added administrator-only Member character finder with character, Franchise / Theme and town/postcode filters
- Added administrator-only approximate location map using postcode outward-code centroids from Postcodes.io and Leaflet/OpenStreetMap
- Map markers are approximate area locations, not home addresses; only outward codes are sent to Postcodes.io, and coordinates are cached
- Excluded archived characters from the member directory and administrator finder
- Profile updates now validate active character IDs and use a database transaction for relationship replacement
- Profile image uploads are restricted to JPG, PNG or WebP and capped at 5 MB; upload failures are reported to the member
- GitHub Actions PHP syntax checks passed for the 0.18.0 code; live WordPress testing was completed as part of 0.18.1 (see above)

## 0.17.0
- Added event-specific registration questions with short text, long text, yes/no, checkbox and dropdown answer types
- Administrators can add, edit, activate, deactivate and order questions per event
- Member registration displays active event questions and pre-fills saved answers
- Required answers and dropdown/yes-no values are validated server-side
- Responses are stored against the registration and question; deactivated question responses are retained
- No database schema changes

# Changelog

## 0.16.0
- Added the member-only [ceam_character_directory] shortcode
- Displays active catalogue characters, including unallocated entries
- Filters by character name, franchise/universe, wanted status and optional event/activity context
- Activity-specific availability uses catalogue defaults and activity overrides
- Member identity and contact details are not displayed
- No database schema changes; PHP lint and live testing pending

## 0.15.0
- Added administrator registration management and character proposal submission/moderation
- Registration changes validate activity, character visibility and allocation limits
- Transactional changes retain withdrawn history
- No database schema changes
