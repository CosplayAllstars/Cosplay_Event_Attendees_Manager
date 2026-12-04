# Cosplay Event Attendees Manager

**Author:** K2Joom  
**Version:** 0.19.0  
**Database schema:** 0.5.0

## Version 0.19.0 — 2026-12-04

Stage 2: member onboarding. No database changes (schema stays 0.5.0); the birthdate is user meta, the port log is an option.

- Self-serve profile creation: a member with no CEAM profile yet can create it through My Profile — the profile editor already saved on submit, so no new form was needed; a first-time member starts at 50% completeness (name + email) and sees the completeness box below
- New Member onboarding screen (Event Attendees → Member onboarding): pending-approval list for new registrations, with Approve and Decline. Approving adds the CA Member role (`um_ca-member`) and keeps every other role; declining removes the CA Member role if held and never deletes the user, and a declined member can be moved back to pending. New accounts are flagged `ceam_approval_status = pending` on registration (`user_register`); accounts that can manage options are never flagged, and accounts registered before 0.19.0 carry no flag and do not appear. The admin dashboard counts members awaiting approval. Note: the site's New User Default Role is currently CA Member, so new accounts already hold the role before approval — the screen warns about this, and Simon should set Settings → General → New User Default Role to Subscriber if approval is to gate membership
- Peepso member port on the same screen: preview first (dry run, nothing written), then run, then a per-user results log. Eligible: members holding the CA Member role whose PeepSo status is Community Member or Community Administrator. Skipped with a reason: no PeepSo record, any other PeepSo status (pending approval, pending email verification, banned), already ported, or already has a CEAM profile (so the two existing CEAM profiles are never overwritten). The port is idempotent — re-running skips already-ported users and reports what it did. City becomes town, About Me becomes biography with Character Info appended as "Characters: …", birthdate is imported when readable and in the past, and a PeepSo avatar is copied into the Media Library as the profile image. Imported profiles start private. Pronouns, county and specialty are not ported and have no CEAM field, per Simon's decisions
- Profile completeness as a percentage, shown on My Profile as a bar with the missing fields listed: name 25% + email 25% = 50%; town, postcode, biography, characters (at least one), profile image and birthdate share the remaining 50% equally (8.33% each). The profile image only counts when its attachment still exists; the birthdate only when it is a valid date in the past
- New birthdate field on My Profile (date picker, after postcode). It is validated like the postcode — an invalid or future date stops the save with an error and nothing is written — and it is never shown in the member directory or on another member's detail page; it is visible only to the member in their own profile editor
- First-login prompt: a dismissible notice on the member dashboard while completeness is below 100%, with a link to complete the profile. Dismissing is permanent for that member
- Account closure from My Profile, with a confirmation screen: deletes the WordPress user and all user meta (including every CEAM field) and the member's character links, but keeps registrations and allocations as a record that they attended an event (shown as "User N", no longer linked to a person), keeps catalogue characters they created (only the creator association is removed, so someone else may be associated with them), and reassigns their posts to the first administrator. Administrators cannot close their own account this way. After closure the member lands on the login page with a notice that the account was closed
- Live WordPress testing by Simon of this build is still outstanding; GitHub Actions PHP syntax check (php-lint) runs on the branch. No PHP binary exists on this machine, so no local syntax check was possible — check the PR's Checks tab before installing

## Version 0.18.4 — 2026-12-03

Stage 1, part 2: login. No database changes (schema stays 0.5.0).

- New `[ceam_login]` shortcode for the dedicated CA-Login page, reusing the shared `CEAM_Login_Box` helper and the native WordPress login — no separate CEAM authentication system. Simon creates the CA-Login page once the shortcode exists; do not put the shortcode on a page before this release is installed, or it will show as plain text
- Login-page redirect special case: logging in from CA-Login with no intended destination lands on the member dashboard (CA-My Dashboard, `[ceam_member_portal]`); if the member arrived via a `?redirect_to=…` parameter, that destination is honoured instead (validated to this site). Logging in from a member page still returns the member to that page, as before
- Already logged in on the login page: "Logged in as X" with the minimal member menu Simon chose on 2026-12-03 — Dashboard, My profile, My registrations, Log out — using only what CEAM already has. No Notifications, Blog, Followers, About or Preferences in 0.18.4 (Notifications is Stage 6)
- Log out goes to the home page everywhere, matching the portal link already in code; the seven member-only shortcodes keep the same shared login box when logged out, and the public member directory is unchanged
- The member-menu links are found by the pages carrying the shortcodes, so the CA- pages keep working if Simon renames them — no page slug is hard-coded. The Settings screen shortcode reference now lists `[ceam_login]`
- Documentation tidy (25 discrepancies, D1–D25): schema and shortcode lists corrected to 0.5.0 and the registered shortcodes, PeepSo boundary corrected to the replacement decision, registration statuses and proposal behaviour written as implemented, and the 0.18.3 test lines updated to the real test date
- Live WordPress testing by Simon of this build is still outstanding; GitHub Actions PHP syntax check (php-lint) runs on the branch

## Version 0.18.3 — 2026-12-02

Includes everything in 0.18.2, plus fixes from Simon's live testing of 0.18.2 on 2026-12-02. No database changes (schema stays 0.5.0).

- CSS design tokens moved to `:root`, so every plugin root inherits them. Previously they were defined only on a list of plugin roots that did not include the character proposal form or the login box, so the proposal submit button had white text on a transparent background (pink only on hover), field text inherited the theme pink, the confirmation notice rendered as plain pink text with no box, and the login boxes on My Registrations, Characters, Character Proposal and Event Characters showed pink text, borderless inputs and a white/invisible Log In button — while Event Registration, which wraps its login box in `.ceam-registration`, was correct
- Duplicate character proposals are now blocked: submitting a character that already has a pending proposal returns an error ("This character has already been proposed and is awaiting administrator review"), as well as the existing check against the active catalogue
- Admin Character proposals list is now a table (Character, Franchise, Submitted by, Submitted, Status, Actions) with a checkbox column and bulk actions: Hide selected, Revoke selected, Delete selected. The moderation form for pending proposals is in a separate section below the table
- Revoke: an approved or rejected proposal goes back to Pending so it can be actioned again. If it was approved, its catalogue character is removed — unless the character has active daily allocations or allocations, in which case it is archived instead, so registration history is not broken
- Delete: permanently removes the proposal record (and, for an approved proposal, its catalogue character, subject to the same allocation safeguard). This is the opposite of hide-not-delete, and is for test accounts and spam registrations; hiding remains the normal way to clear actioned proposals, and hidden proposals are still kept in the database
- Event Registration is now one form per event, each with its own "Save registration for [event]" button. Previously one form covered all events with one submit button, and required questions were marked required whether or not that event was selected, so the browser blocked the whole submission if a member did not want to attend an event with required fields. Each event's form now validates only that event's required questions, slots and character allocations; the registration data model and allocation logic are unchanged
- The plugin no longer renders its own H2 section titles on the member pages — the pages now use their own Heading blocks for titles, so the plugin's H2s ("My member profile", "Upcoming events", "My characters", "Member links", "Event registration") are removed. The event title on the Event Characters page was removed in the same change and then restored as `<h2 class="ceam-event-characters-title">`, styled like the Event Registration legend — it is the one exception. The yellow divider that used to sit under the H2 now sits at the top of the plugin content instead. Member display-name headings and the WordPress admin headings are unchanged
- Character directory images are now square 396x396: a new hard-cropped image size `ceam-character-square` (396x396) is registered and used for the character cards, and the card image area is square (aspect-ratio 1/1, object-fit cover) so existing uploads display square too. The 396x396 size is generated for new uploads; existing images need a thumbnail-regeneration step (e.g. the Regenerate Thumbnails plugin) to get the new size
- Fixes from Simon's live testing of 0.18.3 on 2026-12-02: after saving an event registration, the form no longer resets itself — the saved slots, character choices and answers stay visible, and closing the success modal by any route (OK button, ×, backdrop or Escape) reloads the page so the form shows the saved data. Checkboxes in the plugin forms are now the larger 1.25em deep-pink style already used on the My Profile checklist. The Event Characters page shows the event title again as an H2, styled like the Event Registration legend (yellow background, near-black bold uppercase text), one title per event. The Character Proposal form now has an introductory paragraph explaining why it is there. Fixed a bulk-action bug in the admin proposals list: the invalid-action check in `bulk()` ended with an unconditional `exit;` (missing braces), so every bulk action stopped at a blank white `admin-post.php` page with nothing applied — bulk Hide/Revoke/Delete now redirect back to the proposals list with a results notice, and a database failure while removing a catalogue character now redirects back with an error notice instead of leaving the proposal changed
- Fixes from Reggie's live site inspection on 2026-12-03 (signed in as Reginald Clawsworth, admin; test data only): an invalid postcode is no longer silently dropped — the profile now says the postcode area was not recognised and was not saved. Proposal names, franchises and descriptions are stripped of markup on submission and moderation, and the duplicate check now catches a proposal with no franchise when the catalogue already has that character under a franchise (Deadpool). Characters already at their allocation limit for every activity on a date are no longer offered in the registration dropdown (a member's own existing allocation does not count against them); the save-time limit check is unchanged. Rejected registrations no longer consume registration IDs — character and allocation checks now run before any registration row is written, in the member form and in the admin registration save (MySQL AUTO_INCREMENT values are not reclaimed on rollback, so the insert had to move after validation); a follow-up fix also guards the admin insert itself, which the first pass had left unguarded, so an admin save that fails validation no longer inserts-then-rolls-back. The dashboard no longer calls an event's registration open when its registration window has not opened or it has no activities, and an event with no activities now shows on the registration page with the reason instead of vanishing; an event whose registration window has not opened (or has closed) now also shows there with the reason. The member directory now lists members by profile visibility alone — it used to also require an active character, which hid 5 of 6 members — and distinguishes "no members match your search" from "no members have opted to appear". The member finder map now loads Leaflet on `admin_enqueue_scripts` instead of inside the page callback, so its stylesheet loads in the admin head (previously the map could render grey with a pin but no tiles); the hook name was also wrong (`event-attendees_page_…` instead of `ceam-dashboard_page_…`), so Leaflet may never have loaded at all. The finder table now also lists members with no active character instead of hiding them. The plugin dashboard now counts Activities, Catalogue characters, Registrations and Character proposals (with pending count) as well as Events, and no longer says the member character directory remains under development. A Settings screen is added (Event Attendees → Settings) with the shortcode reference, plugin/database versions and the hidden-proposals count, plus the one configurable setting so far: which profile fields are mandatory (town/city, postcode area, biography, characters; nothing mandatory by default, so current behaviour is unchanged). The Activities screen with no event selected now lists the events to pick from instead of being a dead end. The Events list column is renamed "Event characters shortcode" (that is what it shows) and the registration shortcode `[ceam_event_registration]` is shown above the table. The Activities table columns are renamed "Activity name" and "Activity" (they were both "Activity"). New registration questions now default to one past the highest display order for the event instead of 0 for every question, and saving a question also renumbers any existing questions still on 0 for that event, so the 8 Worthing questions get real orders. The proposals "All" tab is renamed "Visible" so its count adds up (Visible = Pending + Approved + Rejected, Hidden separate). The Characters admin note no longer says allocation rules do not enforce live allocations — the registration form enforces the resulting limit per activity (and the same stale note on the slot-rule admin screen is corrected too). One finding is data, not code: the Character Directory shows only active catalogue characters (9 of 21 are active; the rest, and the Darth Vader photo, are demo data to fix in admin), and now shows how many characters matched so that is visible on the page. The Members Directory listing was a code bug, not data — it required an active character as well as a public/members visibility; it now lists by visibility alone. The Event Characters headings and the blank-form-after-save symptoms from the inspection were already fixed by the 2026-12-02 commit on this branch — the live site was running the earlier 0.18.3 build — so they need a retest with this build, not another fix
- Tested live by Simon on 2026-12-03.

## Version 0.18.2 — 2026-12-01

Proposal fixes, admin proposals and login boxes. No database changes (schema stays 0.5.0) and no changes to event registration, allocation or member data — presentation, login prompts and admin list handling only.

- Character proposal form now loads the plugin stylesheet, so the "Submit character proposal" button is a proper pink button on its standalone page, as on the other forms
- Proposal result messages are now shown in a noticeable notice box: blue for success ("Your proposal has been submitted for administrator review"), pink for errors (missing name, duplicate character, save failed)
- Admin Character proposals list: status filter tabs (All / Pending / Approved / Rejected / Hidden) with counts; per-item Hide and a Clear all actioned button for actioned proposals only. Hidden proposals are removed from the list but kept in the database, and can be shown again — nothing is deleted, and hiding a proposal does not delete the catalogue character created from it
- Admin proposals layout (plain WordPress admin styling): status pills, franchise shown only when one exists, description or "No description given", submitted date, and the outcome shown after actioning; moderation fields laid out in a grid with labels above the inputs
- Logged-out visitors on all seven member-only pages now see a styled notice box with a native WordPress login form that returns them to the same page after login, instead of a plain "Please log in…" line. The public member directory is unchanged. A shared login-box helper is used so the planned `[ceam_login]` shortcode (0.18.4, Stage 1 part 2) can reuse it
- Swept every shortcode for the same two gaps: stylesheet not loaded on every path (including the logged-out return) and notices with no matching CSS scope; fixed the character directory, my registrations, event characters and event registration returns the same way, and removed the unused Bootstrap alert classes from the registration result message
- Tested live by Simon on 2026-12-02; his feedback drove 0.18.3.

## Version 0.18.1 — 2026-12-01

Frontend refresh, tested. No database changes (schema stays 0.5.0) and no logic, allocation or admin changes — presentation only.

- Whole frontend restyled to match cosplay-allstars.co.uk: blue #0685E3, hot pink #EA4FB1–#EE56B5, yellow #FBE006, cream #EBE9E1, sharp corners, Astra + Spectra theme
- Sharp-cornered panels, colour-block section headers, flat pink/blue buttons, status pills for Available / Taken / Full / Unlimited and for registration statuses, consistent notices, and a cream result modal matching the site's subscribe modal
- Availability and registration status text wrapped in pill spans
- Layout fixes from logged-in testing: pale-pink body text forced back to near-black ink; dashboard and registration slot lists split into separate spaced blocks with the character shown as a chip; profile form fields widened to full width and the character checklist set as a two-column grid; character proposal form widened with a proper pink submit button; character cards given equal heights and a placeholder image area when no image; Member Links and Edit profile shown as theme-style buttons; event character table spacing improved
- Tested 2026-12-01: GitHub Actions PHP syntax check (php-lint) passed, and live WordPress testing on cosplay-allstars.co.uk — all eight test pages checked logged out, and the dashboard, profile, registrations, event registration, characters, character proposal and event characters pages checked logged in with no layout issues found

## Version 0.18.0
- Member profile editor and save handler now check the database version before querying or saving profile data, avoiding access during an incomplete upgrade.
- Member profile editor: `[ceam_member_profile]`
- Member dashboard: `[ceam_member_portal]`, including upcoming events, registration status, selected activities and chosen characters
- Dashboard excludes past events when end dates are omitted, while retaining open undated events
- Opt-in member directory: `[ceam_member_directory]`; public visitors see public profiles, logged-in users also see members-only profiles. Private profiles and contact details are excluded
- Directory entries open individual member profile views, with visibility enforced on every request. Private profiles are restricted to the member and administrators
- Members can maintain a profile image, town/city, UK postcode outward code, biography, profile visibility and multiple character capability associations
- Administrator-only Member character finder filters by character, Franchise / Theme and town/postcode area
- Administrator-only map plots approximate outward-code area centroids. It does not plot home addresses; only outward codes are sent to Postcodes.io for geocoding and results are cached
- Archived characters are excluded from the directory and finder
- Profile image uploads accept JPG, PNG or WebP up to 5 MB, with visible feedback if an upload fails
- Database schema 0.5.0 adds the `ceam_member_characters` many-to-many relationship table
- GitHub Actions PHP syntax checks passed for the 0.18.0 code; live WordPress testing was completed as part of 0.18.1 (see above)

## Version 0.17.0
- Configure event-specific questions from Event Attendees → Registration questions
- Supported answers: short text, long text, yes/no, checkbox and dropdown
- Questions can be made required, ordered, activated or deactivated per event
- Member responses are saved with their event registration and pre-filled when amended
- Existing responses are retained when questions are deactivated

## Version 0.16.0
- Member-only character directory: `[ceam_character_directory]`
- Browse active catalogue characters and filter by name, franchise and wanted status
- Select an event and activity to view availability
- Displays images, descriptions and allocation availability without exposing members
- No database schema changes

## Shortcodes
- `[ceam_event_registration]`: member event registration
- `[ceam_my_registrations]`: member registration history
- `[ceam_member_portal]`: member dashboard
- `[ceam_member_directory]`: opt-in member directory
- `[ceam_member_profile]`: member profile editor
- `[ceam_event_characters event_id="123"]`: event-specific allocation listing
- `[ceam_character_proposal]`: character proposal
- `[ceam_character_directory]`: character catalogue directory
- `[ceam_login]`: member login page — login form when logged out, "logged in as …" with the member menu (Dashboard, My profile, My registrations, Log out) when logged in

## Requirements
- WordPress 6.0 or later
- PHP 7.4 or later

## Installation
Download the repository ZIP and install via WordPress Plugins → Add New Plugin → Upload Plugin.
