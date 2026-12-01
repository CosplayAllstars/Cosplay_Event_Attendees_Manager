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
