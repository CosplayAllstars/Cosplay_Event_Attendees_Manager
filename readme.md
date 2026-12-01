# Cosplay Event Attendees Manager

**Author:** K2Joom  
**Version:** 0.18.1  
**Database schema:** 0.5.0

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

## Shortcodes
- `[ceam_event_registration]`: member event registration
- `[ceam_my_registrations]`: member registration history
- `[ceam_member_portal]`: member dashboard
- `[ceam_member_directory]`: opt-in member directory
- `[ceam_member_profile]`: member profile editor
- `[ceam_event_characters event_id="123"]`: event-specific allocation listing
- `[ceam_character_proposal]`: character proposal
- `[ceam_character_directory]`: character catalogue directory

## Requirements
- WordPress 6.0 or later
- PHP 7.4 or later

## Installation
Download the repository ZIP and install via WordPress Plugins → Add New Plugin → Upload Plugin.
