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
