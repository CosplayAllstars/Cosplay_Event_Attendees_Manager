### 0.18.0 integration review update

- Member profile editor and save handler now check the database version before querying or saving profile data, avoiding access during an incomplete upgrade.

### 0.18.0 profile image validation update

- Profile image uploads are limited to JPG, PNG or WebP and 5 MB
- Upload failures are surfaced to the member rather than silently ignored
- PHP syntax validation is required for the resulting commit; live WordPress upload testing remains outstanding

## Version 0.12.1 emergency fix

- 0.12.0 renamed the implementation class to `CEAM_Activity_Admin` but `CEAM_Admin` still instantiates `CEAM_Slot_Admin`, causing a fatal class-not-found error
- Restored class declaration to `CEAM_Slot_Admin` while keeping Activities wording in the UI
- Version bumped to 0.12.1; no database changes
- PHP syntax workflow and live test pending

# Cosplay Event Attendees Manager
## Project context and handover

**Project:** Cosplay Event Attendees Manager  
**Plugin author/developer:** K2Joom  
**Repository:** https://github.com/CosplayAllstars/Cosplay_Event_Attendees_Manager  
**Proposed plugin slug:** `cosplay-event-attendees-manager`  
**Proposed PHP prefix:** `CEAM`  
**Status:** Version 0.27.1 is on `main` (2026-12-08) - all ten roadmap stages are complete - and version 0.28.0 (final tidy & polish: Layout A registration page, Reserved characters, the admin history view and the three-level deletion tools) is in development on `release-0.28.0`. Stages 1–10 are complete: member profiles and directory, event registration, admin member management, the member finder, email notifications, the character catalogue, reporting/exports, the historical archive and the Stage 10 security/privacy/QA sweep (database schema 0.9.0, fourteen tables). Releases since 0.20.0 land on `main` by direct push of the tested branch files - every commit is a root commit, so PR merges fail once main moves. The php-lint workflow has not fired for any repo event since 4 Dec 2026 (a repo-side Actions issue, owner to check); live tests are the operative check. [Status updated 2026-12-08 for 0.28.0.]

This document is the working handover for any developer or AI continuing this project. Read it before proposing changes or writing code. It records the current direction, established requirements and decisions that still need to be confirmed. Do not treat proposed names or architecture as final where they are explicitly marked as proposed.

## 1. Project purpose

Build a standalone, reusable WordPress plugin to manage Cosplay Allstars members' registrations and character allocations for events.

The immediate use case is managing attendance for events such as Worthing Carnival 2027. The plugin must not be hard-coded around Worthing Carnival: administrators should be able to create and configure different events, from a simple single-day appearance to a multi-day event with several activities and attendance slots.

The intended replacement for the current Google Forms and Google Sheets workflow is a member-facing registration system backed by structured WordPress database tables and an administrative interface.

## 2. User and project boundaries

- The plugin is for Cosplay Allstars and its members
- Members must have an existing WordPress account and be logged in to access registration and member-only functionality
- The plugin must integrate with existing WordPress accounts. It is intended to **replace the PeepSo members plugin** and provide Cosplay Allstars' own form management (event registration, registration questions, character proposals) instead of relying on PeepSo or a separate form plugin. [Decision by Simon, 2026-12-01; supersedes the earlier 'do not replace PeepSo' boundary.] PeepSo followers and messaging are the features members use; PeepSo groups are not used.
- Worthing Carnival 2027 is an example use case, not the plugin's sole purpose
- Participation in an event does not imply responsibility for organising or managing that event

## 3. Core functional requirements

### 3.1 Events and attendance slots

Administrators should be able to create and manage events, including:

- Event name, description and status
- Event dates
- Registration opening and closing dates
- One or more attendance slots, days or activities
- Event-specific registration questions and options
- Rules governing character selection and allocation
- Draft, open, closed and archived states

The front end should display events that are currently open for registration. The system must enforce registration windows on the server, not merely hide or disable a form in the browser.

Members may register for multiple events, but since 0.18.3 each event has its own registration form and submit button, and the backend accepts one event per submission; a member submits each event separately. Each event registration must nevertheless be stored separately so that it can be amended, withdrawn, reported on and exported independently. [Corrected 2026-12-03: the earlier 'multiple events in one visit or form session' wording predates the 0.18.3 per-event forms.]

The initial model treats each selectable attendance unit as an event slot. A slot has a date and may have an activity label and times. A simple event can have one slot; a multi-day event can have multiple slots, including more than one activity on the same date. A member has one parent registration per event and a separate registration-slot record for each selected slot. This is the adopted initial model.

### 3.2 Member accounts and profiles

- Use the existing WordPress user account as the member identity
- Require login for member registration, personal registration management and the member character directory
- Use existing WordPress profile data for member identity and contact details wherever possible. [Corrected 2026-12-03: PeepSo profile data is no longer the source, per the 2026-12-01 decision to replace PeepSo.]
- Do not ask members to re-enter information already reliably available in their account profile
- Members may view and amend only their own registrations, subject to event settings and deadlines
- Administrators may view and manage all registrations

Mandatory profile fields: minimum is name and email (Simon, 2026-12-01, answer 9). An admin setting to define which fields are mandatory was built in 0.18.3 (Event Attendees → Settings, `ceam_mandatory_profile_fields`: town/city, postcode area, biography, characters; nothing mandatory by default) and is enforced on profile save, which validates before saving and lists any missing required fields. Profile completeness as a percentage or an award/badge is still undecided (answer 10). [Corrected 2026-12-03; setting updated 2026-12-03 - the audit predated the 0.18.3 Settings screen.]

### 3.3 Character catalogue

A managed character catalogue is required. Free-text character entry alone is not sufficient because spelling variations and duplicates make allocation and reporting unreliable.

A character record may include:

- Character name
- Franchise or universe
- Description
- Character image
- Active or archived status
- Allocation type and limit
- Wanted status
- Administrative notes

Members should be able to select an existing catalogue character. If a character is missing, they may propose one by supplying its name, franchise/universe and, where appropriate, a description and image.

New character proposals require administrative review. Administrators should be able to approve, correct, amend, replace the image, merge duplicates or reject a proposal. A proposal awaiting review must have a clearly defined status and must not be represented to the member as an approved allocation.

Pending proposals: a proposal awaiting review stays Pending, is not added to the catalogue and is not an allocation, and is not shown to the member as an approved allocation. Pending proposals do **not** reserve allocation capacity - capacity is counted only from confirmed daily allocations (`ceam_daily_character_allocations`). Duplicate proposals are blocked: submitting a character that already has a pending proposal with the same name and franchise (case-insensitive, trimmed) returns an error, as does submitting a character already in the active catalogue (0.18.3, `class-ceam-character-proposals.php` `submit()`). [Decided/implemented; corrected 2026-12-03.]

### 3.4 Character allocation rules

Allocation is scoped to the relevant event attendance slot, not globally across all events or all days.

The intended allocation types are:

- **Single:** one member may take the character in that slot
- **Multiple:** no fixed allocation cap
- **Capped:** an administrator-defined maximum number of members may take the character in that slot

Administrators must be able to override allocations and amend limits. The system must validate allocation availability on the server and protect against simultaneous submissions exceeding a limit.

A member may attend multiple days or slots and may select the same or different characters in each, subject to the rules for each slot.

### 3.5 Character directory

Provide a member-only character directory that can be viewed even before a member registers for an event.

The directory should support:

- Search by character
- Franchise/universe filtering
- Event and attendance-slot filtering
- Availability filtering
- Wanted-only filtering
- Character images
- Availability labels such as Available, Taken, Full and Wanted
- Allocation count and limit where relevant

The directory must not expose members' contact details. Showing the names of members allocated to a character is not the default and would require an explicit administrative decision.

Wanted characters should be visibly identified and filterable so members can see where additional participants are sought.

### 3.6 Images and uploads

Members may propose a character by name, franchise/universe and description/reference notes. Proposal image upload is **not yet implemented** (0.14.0/0.15.0): the proposal form collects no image, and an approved proposal creates its catalogue character with `image_attachment_id` 0; an administrator sets the catalogue image from the Media Library. A member's costume/character image reference is stored as `costume_image_id` on the registration slot (`ceam_registration_slots`), but no member-facing UI currently reads or writes it - the exact distinction between catalogue and costume images is still an open decision (see §10). [Corrected 2026-12-03.]

Initial accepted formats proposed: JPG/JPEG, PNG and WebP. A default maximum file size of 5 MB has been suggested.

Uploads must use WordPress media handling where appropriate, with server-side file type, MIME and size validation. Do not trust file extensions or browser-side validation alone. Members should be able to replace their own permitted images before the relevant deadline. Administrators should be able to replace or remove images.

The exact distinction between a catalogue character image and a member's costume reference image must be represented clearly in the data model.

### 3.7 Administration

The WordPress administration interface should provide:

- Event creation and configuration
- Attendance-slot/day/activity management
- Registration search, filtering and management
- Character catalogue management
- Character proposal review
- Allocation rule and limit management
- Wanted-character management
- Manual registration creation and amendment
- Character/slot changes and administrative overrides
- Registration status management
- CSV export of filtered registration data - **not yet implemented**. Catalogue CSV export/import exists (`CEAM_Catalogue_Tools`, `admin_post_ceam_catalogue_export`); there is no registration CSV export in the admin Registrations screen. [Corrected 2026-12-03.]
- Event and slot summary figures

Potential dashboard figures include registration totals, attendance by slot, parade participation where applicable, character allocations and wanted characters. Figures must be calculated from actual records and clearly scoped to the selected event.

Member notes and private administrative notes should be stored separately.

### 3.8 Registration status and communications

Registration statuses are **confirmed**, **pending_approval** and **withdrawn** (implemented: `ceam_registrations.status`, admin status select in `class-ceam-registration-admin.php`, member withdrawal in `class-ceam-registration-views.php` which retains history and marks slots withdrawn and daily allocations inactive). There is no separate 'awaiting character approval' registration status.

Member confirmation emails, event-specific notifications and email notices about amendments are **not implemented** - no `wp_mail()` call exists in the plugin. They are Stage 6 work (roadmap), after the core registration and allocation workflows are stable. [Corrected 2026-12-03.]

### 3.9 Configurable event questions

Events should support additional administrator-defined questions, using a manageable set of field types such as:

- Short text
- Long text
- Yes/no
- Checkbox
- Dropdown/select

Questions may be required or optional and should be associated with the relevant event. The first implementation should avoid an unnecessarily complex general-purpose form builder.

## 4. Proposed front-end integration

Shortcodes (all nine are registered in code; verified against `add_shortcode` calls on the 0.26.0 head):

- `[ceam_event_registration]` for member event registration (one form per event since 0.18.3)
- `[ceam_character_directory]` for the character availability directory (member-only)
- `[ceam_my_registrations]` for the logged-in member's registrations
- `[ceam_member_portal]` for the member dashboard
- `[ceam_member_profile]` for the member profile editor
- `[ceam_member_directory]` for the opt-in member directory (public profiles visible to everyone; members-only profiles to logged-in members; private profiles excluded)
- `[ceam_character_proposal]` for the character proposal form
- `[ceam_event_characters event_id="123"]` for the event-specific allocation listing

`[ceam_event_list]` does **not** exist - it was proposed here but never implemented; the dashboard lists open events instead. `[ceam_login]` exists since **0.18.4** (Stage 1, part 2): the dedicated login-page shortcode, reusing the shared `CEAM_Login_Box` login box; the seven member-only shortcodes show that same login box when logged out. [Corrected 2026-12-03; shortcode updated 2026-12-03.]

Shortcodes should be usable in ordinary WordPress pages. Front-end CSS and JavaScript should only load on pages where the plugin's functionality is present, where technically practical.

## 5. Styling and theme compatibility

The plugin must have its own stylesheet, but the public-facing interface should inherit the active WordPress theme's design wherever practical.

Styling requirements:

- Inherit theme typography, fonts, colours and link presentation
- Inherit theme form-control, button and table styling where possible
- Avoid hard-coded theme colours, font families and generic control designs
- Use plugin CSS for layout, spacing, responsive behaviour and components that are unique to this plugin
- Scope selectors under a plugin-specific root class to prevent conflicts with the theme, PeepSo or other plugins
- Avoid broad global selectors such as `button`, `input`, `table`, `h2` or `a`
- Do not impose a separate visual identity on the plugin unless a later requirement calls for it
- Check usability on desktop and mobile

Proposed front-end stylesheet location: `assets/css/ceam-public.css`. The WordPress administration area uses plain WordPress admin styling, and a separate admin stylesheet now exists: `assets/css/ceam-admin.css` (added in 0.18.2 for the proposals table/status pills; registered in `class-ceam-plugin.php` `register_admin_assets()` and enqueued on the admin screens). [Corrected 2026-12-03.]

## 6. Database architecture

Use dedicated plugin tables for structured event and registration data. WordPress users remain the source of member account identity.

Proposed table names, using the WordPress installation's table prefix:

- `ceam_events`
- `ceam_event_slots`
- `ceam_registrations`
- `ceam_registration_slots`
- `ceam_characters`
- `ceam_character_allocations`
- `ceam_event_fields`
- `ceam_field_responses`
- `ceam_slot_character_rules`
- `ceam_daily_character_allocations`
- `ceam_character_proposals`
- `ceam_member_characters`

The schema is version **0.5.0** (`CEAM_DB_VERSION`, plugin 0.18.0), documented in `docs/database-design.md`. It was implemented in version 0.2.0 (nine tables), extended in 0.4.0 with the slot-specific character-rule table (schema 0.3.0), in 0.7.0 with the daily-allocation table (schema 0.4.0), and in 0.18.0 with `ceam_member_characters` (schema 0.5.0). The installer verifies all twelve expected tables before updating the stored database version. [Corrected 2026-12-03: the earlier text listed nine tables and called the current schema 0.3.0 in the same paragraph that said it was extended in 0.4.0.] It defines table purposes, key columns, indexes, relationship strategy, deletion safeguards and upgrade approach. Treat the implementation and database-design document as authoritative, and extend them through versioned migrations as requirements are implemented.

Keep distinct entities and relationships in separate records. Do not store multiple attendance slots or character allocations as comma-separated values in a single field.

The database must support a member registering for several events, several slots within an event where allowed, and character allocations scoped to each relevant slot.

## 7. Security, privacy and data integrity

The implementation must include:

- WordPress capability checks for administrative actions
- Nonce checks for state-changing requests
- Server-side validation and sanitisation
- Prepared database queries
- Ownership checks on member-facing read and update operations
- Server-side enforcement of event opening/closing dates
- Concurrency-safe character allocation limits
- Secure upload validation and storage
- Output escaping appropriate to the output context
- Protection against exposing private member data
- A considered data-retention and deletion approach

Avoid collecting sensitive personal information unless there is a clear operational need. If accessibility or assistance information is required, define the minimum necessary data, who can access it and how long it is retained.

## 8. Development conventions

- Plugin author: K2Joom
- Proposed slug: `cosplay-event-attendees-manager`
- Proposed prefix: `CEAM`
- Keep PHP, CSS and JavaScript in separate files
- Use clear, consistent naming and WordPress coding/security practices
- Keep functionality modular rather than building the entire plugin in one file
- Load front-end assets only where needed
- Use database versioning and safe install/upgrade routines
- Maintain a changelog and update this handover document when important decisions or implementation milestones change
- Prefer complete, reviewable files over isolated code fragments when delivering code for manual installation
- The GitHub repository is the source of truth for project code and documentation

Do not make broad architectural changes without explaining the reason and the impact on existing data and functionality.

## 9. Development sequence

1. Build member registration listing, amendment and withdrawal, including pre-populated selections and ownership checks - **done** (0.13.0/0.14.0/0.15.0; per-event forms in 0.18.3)
2. Add administrator registration management, reporting and CSV export - **mostly done**: admin Registrations screen exists (0.14.0/0.15.0); filtered **registration** CSV export is still outstanding (catalogue CSV export exists)
3. Add character proposals, moderation and secure image uploads - **mostly done**: proposals and moderation exist (0.14.0/0.15.0, admin table/bulk Hide/Revoke/Delete in 0.18.2/0.18.3); proposal **image upload is not yet implemented**
4. Build the member character directory and availability filters - **done** (0.16.0)
5. Add configurable event questions and response capture - **done** (0.17.0)
6. Add email notifications - **not done**; Stage 6
7. Complete security, privacy, accessibility, compatibility and regression testing - **ongoing** (Stage 10)

[Status corrected 2026-12-03.]

The initial registration submission and daily allocation foundation are now implemented. Continue from this baseline without replacing the agreed one-character-per-date data model.

## 10. Decisions - decided and still outstanding

[Rewritten 2026-12-03 for 0.18.4. Most items below were decided by Simon's 16 answers on 2026-12-01 and the 0.18.2/0.18.3 decisions on 2026-12-02; the three items still marked OPEN have no decision recorded - do not invent one.]

- **Decided:** a member can register for multiple activities within one calendar day.
- **Decided:** one character per calendar date, shared across all selected attendance slots on that date (enforced by the unique key on `ceam_daily_character_allocations.registration_id, allocation_date`).
- **Decided - proposed character awaiting approval:** it stays Pending, is not added to the catalogue, is not an allocation, and is not shown to the member as an approved allocation (implemented 0.14.0/0.15.0; duplicate pending proposals blocked in 0.18.3).
- **Decided - pending proposals and capacity/duplicates:** pending proposals do **not** reserve capacity (capacity counts only confirmed daily allocations); duplicate proposals are blocked, against both the active catalogue and existing pending proposals (case-insensitive, trimmed - 0.18.3).
- **Decided:** a member may select a different character on a different calendar date (daily allocations).
- **Decided in principle - profile fields before registration:** minimum mandatory fields are name and email (Simon, 2026-12-01, answer 9); an admin setting to define which fields are mandatory was built in 0.18.3 (Event Attendees → Settings, `ceam_mandatory_profile_fields`; nothing mandatory by default) and is enforced on profile save. Profile completeness as a percentage or an award/badge is still undecided - Stage 2.
- **Decided 2026-12-15, built 0.74.0 - registration edit deadlines:** each dated event has an optional character choices lock, empty meaning registration close and both empty meaning no lock beyond event status. At and after it a member cannot change a live character registration's role, still-active activities or character per date, or start or restart a character registration online; staff and other details follow registration close, withdrawal before the event starts is unchanged, and administrators override. Profile fields remain editable in `[ceam_member_profile]`.
- **Decided - member names in the character directory:** never displayed. The directory shows character names, franchise, description and allocation counts only; no member names or contact details (`class-ceam-character-directory.php`, 0.16.0).
- **Decided - registration statuses and transitions:** confirmed / pending_approval / withdrawn (implemented; admin status select, member withdrawal retaining history, daily allocations set inactive on withdrawal).
- **Decided 2026-12-15, built 0.74.0 - costume-reference images versus catalogue character images:** kept distinct. A member personal, costume or proposal image never replaces the catalogue master by itself, not even for a custom or one off character. Proposal approval starts with no catalogue image and an unticked Use submitted image as catalogue image box; a deliberately selected image wins, and merge or use existing never changes an existing master. Cards use only a usable real member costume or personal photo, never the catalogue image.
- **Decided - event question field types and validation:** short text, long text, yes/no, checkbox, dropdown (implemented 0.17.0; required answers and dropdown/yes-no values validated server-side).
- **Decided - data retention, deletion and export:** member data is kept forever unless the member is given the option to close their account and delete all their data (Simon, 2026-12-01, answers 12–13). On deactivation, offer deletion of all personal information; do **not** erase the fact they appeared at an event, but remove their association to any characters they created, so someone else may be associated with the character. Export: catalogue CSV export exists; filtered registration CSV export is still outstanding.

- **Decided, built 0.75.0 - Event Enquiries Release B:** a secure link per enquiry, never an organiser account. One hashed 64 character link is live at a time, sent only by an administrator link or reply, with expiry, revocation and replacement, no cache, index or referrer, generic failures and hashed address rate limits. Internal notes are excluded by the thread query. The organiser can reply, update limited contact, time and venue details and withdraw while open; declined and withdrawn are read only. Notifications are editable templates with no message text and email replies do not enter CEAM. No attachments, directory or Release C insights. An email change is a checked administrator route, revokes old links at once and needs the new address to confirm itself; a manual enquiry with no email has no link until then.

- **Decided, built 0.76.0 - member history queries:** private queries under Your History, active CEAM members only, including where nothing is linked yet. The member never edits history, attaches nothing in the first version and sees only their own Received, Needs more information, Sorted or Not changed queries. An administrator always decides in a plain inbox beside linked history and exact name or email text-only matches; email alone never links a shared family address. Link, add, correct character and safe move are transactional with duplicate rechecks, every decision is logged, and a second character or other field stays in the all-history CSV. Editable alert and outcome templates with switches, manual retention only, closure deletion and a history queries privacy exporter and eraser.

- **Decided 2026-12-15, built 0.77.0 - Happy Birthday shout outs and member naming:** members only and opt in, Simon's choice. A birthdate alone includes nobody and only the member can tick Show a birthday shout out for me. On the day only, active members and administrators see a name, headline cosplay and own photo card in the existing My Dashboard portal; Private, missing or unknown visibility, inactive, unticked, invalid and non-member accounts never appear, and no year, age, full birthdate or contact detail is shown. Grouped switch, 30 day administrator list of the same members, 29 February on 28 February in a non-leap year unless 1 March is chosen. No birthday email, social posting or cron; the tick is for the members area, so ask before naming a member publicly. Member and public wording must not say CEAM, because members will not know what it stands for; say Cosplay Allstars, members area or member profile. Admin, code, fault codes and technical records may keep CEAM.

- **Built 0.78.0 - bulk mail throttling and honest delivery state:** after the 2026-12-15 host rejection of most of a 112 recipient mailshot it had accepted, every list send queues and hands over batches of up to 25 every five minutes under a rolling hourly CEAM ceiling, 80 by default below the host 100 for the whole domain, failed attempts counted. Transactional mail goes at once and the queue yields. Wording snapshots at queue time, audience rechecks at send time, at most once with interrupted rows waiting for an administrator, pause and cancel, handed to the mail system never delivered, and a previewed rejected past participant requeue for the host list only. Database 1.14.0, installing sends and queues nothing.

- **Built 0.79.0 - administrator staff registration adding:** Simon asked on 2026-12-16 to set himself, Sally and Emily as Worthing staff; the audit found his pending staff registration already existed, Sally had the badges and 8 carnivals but no 2027 registration, Emily had no account, and Add a member registration could not create staff. The add form now carries Attending as, staff needs active activities and no character pairs and holds no allocation or costume photo, the server still refuses a character registration without a character for every date, and a created registration is confirmed with no email. The administrator save remains the character lock override. No database change, no setting, no member notice, no new fault code. The guide fault counts line and header were stale at 307 and 0.77.0 while all 310 entries were present; guide, CSV and JSON now agree.

- **Built 0.79.1 - button lighting:** Simon supplied a reel teaching buttons lit from above and tapped Implement after readiness audit on 2026-12-16. Styling only point fix: shared top highlight, bottom shade, contact shadow, own colour glow and contrast safe pink or blue gradients for real front end actions, square corners, 48px main and 44px small targets, pressed inset, readable disabled, visible focus and reduced motion. For Fun main amber actions included; game cells, themed dashboards, header avatar, cookie consent and plain wp-admin left alone. Theme buttons are a separate scoped Customizer block, not plugin CSS. No database change, setting, notice or fault code.

- **Built 0.80.0 - Event Gallery:** Simon approved on 2026-12-17. Cover image is hero, event gallery is the one photo home, manual drag and position order in Database 1.15.0, administrator credit choice including no credit. `[ceam_gallery]` shows archived events only where approved gallery photos exist, hero alone excluded, newest first and four before See more by default in Settings, hero whole, modal within each event on Gallery and event detail. Frozen archived events remain read only. No new fault code. Page rename to Gallery and photo seeding are separate live steps.

- **Built 0.80.1 - Event Gallery credits:** Simon reported on 2026-12-17 that existing gallery credits had no save route and approved Photographer credited in image, then added Update All and Save. Database 1.16.0 adds `credit_in_image` at 0, a separate generic credit flag and never a fake user, preserving every existing row. Administrator add, upload, per-photo and whole-event dropdowns all start No credit, Photographer credited in image, then WordPress users. Save credits and the warned, two-step confirmed Update all and save are capability and nonce checked, event scoped, frozen read only, fingerprint and exact-set checked, all-or-nothing, honest about rows changed, and leave order and status untouched. Public Gallery, event detail, hero and popup show the generic words exactly, a person as Photo by Name, and no credit as no line. Point fix only: feature notice unchanged and no new fault code.

- **Built 0.81.0 - administrator navigation and at a glance:** Simon approved the mockups on 2026-12-17. Eight visible menu sections replace 32 items and 15 global tabs, with short section tabs, an event workspace and all 32 slugs and capabilities kept. One shared aggregate count service feeds native WordPress bubbles, Needs doing Overview and an administrators only WordPress Dashboard widget. Red is action only, never zero, no profile, normal queue, retention or stale cards. Reset moves below the unchanged Settings form under Advanced. Settings tabs remain 0.82.0. No database change, setting, member notice or fault code.

Do not silently invent answers to the OPEN items above. Record agreed decisions here and in the relevant technical specification.

## 11. Current project state

As of version 0.27.0 (2026-12-08; 0.26.0 is on `main`, 0.27.0 in testing on `release-0.27.0`): Stages 1–9 of the roadmap are complete and on `main` - member profiles and directory (0.19.0), event registration (0.20.0), admin member management (0.21.0), the member finder (0.22.0/0.22.1), email notifications (0.23.0, `includes/class-ceam-mail.php` and the `ceam_mail_log` table), the character catalogue (0.24.0), reporting and exports (0.25.0) and the historical archive (0.26.0). The database schema is 0.8.0 (`CEAM_DB_VERSION`), with fourteen tables, documented in `docs/database-design.md`. 0.27.0 is Stage 10, the security, privacy and QA sweep: a re-audit of the whole plugin against the current code; account closure deleting the member's profile image (a Settings toggle, on by default); accessibility fixes (`aria-sort` on the Event Characters table, a focus trap and focus return on the registration result modal, a label on the proposals "select all" checkbox); size and row ceilings on the two CSV importers; mail-subject hardening; and added automated checks (php-lint also runs on `release-*` branches, and PHPCS/ESLint configurations are included). Releases since 0.20.0 land on `main` by direct push of the tested branch files (every commit is a root commit, so PR merges fail once `main` moves). The php-lint workflow has not fired for any repo event since 4 Dec 2026 - a repo-side Actions issue for the owner to check (Settings → Actions) - so live tests plus local syntax checks are the operative verification. The version-by-version notes below are a historical record; the lines corrected since are marked. [Status updated 2026-12-08 for 0.27.0.]

Historical notes as of version 0.12.0:

- The GitHub repository is the source of truth for code and documentation
- Version 0.1.0 established the plugin bootstrap, activation/deactivation handlers, initial dashboard and separated assets
- Version 0.2.0 added the original nine database tables, versioned schema installation and event administration
- Version 0.3.1 fixed a PHP parse error in the attendance-slot deletion link that prevented plugin activation
- Version 0.3.2 gives event deletion dependency failures their own administrator notice instead of incorrectly reporting a save failure; no database schema change was made
- Version 0.4.0 adds the `ceam_slot_character_rules` table and advances the database schema to 0.3.0
- Version 0.4.1 corrects the dashboard notice to show the plugin release version separately from the database schema version; this correction is included in v0.5.0
- Version 0.5.0 adds administrator character catalogue management, including Media Library images, global allocation defaults, wanted status, archiving and protected deletion
- Version 0.5.1 corrects duplicate handling: the configured allocation mode/cap also determines how many active catalogue entries may share a normalised character name and franchise. Single permits one, Capped permits the configured number, and Multiple is unlimited. Archived entries do not consume active entry capacity
- Version 0.6.0 adds administrator controls for per-slot character allocation overrides, wanted-status overrides and character visibility
- The slot character rule screen lets administrators select an event and attendance slot, then configure each active catalogue character. Allocation type can inherit, be Single, Multiple or Capped; wanted status can inherit, be Wanted or Not wanted; visibility can be Visible or Hidden
- Resetting a slot rule removes its override so the catalogue defaults apply again
- Attendance slots with dependent character rules are protected from deletion, preserving referential integrity
- The dashboard now reads the release version from `CEAM_VERSION`, avoiding future hard-coded version mismatches
- Slot rules support inherited/single/multiple/capped allocation modes, nullable wanted-status overrides, and active/hidden status
- The schema installer verifies all twelve expected tables before updating the stored database version; existing event and attendance data are retained [Corrected 2026-12-03: twelve, not eleven - `ceam_member_characters` was added in schema 0.5.0.]
- Slot-specific rule storage and administrator controls are implemented; v0.7.0 registration consumes slot-specific visibility and allocation limits
- Character catalogue administration is implemented in v0.5.0 and corrected in v0.5.1. Member-submitted proposals **are implemented** (0.14.0/0.15.0; proposal form, moderation, approve/correct/merge/reject). The configured cap governs active catalogue-entry counts for matching name/franchise combinations and also supplies the default member allocation limit [Corrected 2026-12-03.]
- Version 0.3.0 introduced attendance-slot administration, event date-range validation, attendee counts and protected slot deletion
- The current database model (schema 0.4.0) is documented in `docs/database-design.md` [Corrected 2026-12-08: the current schema is 0.8.0, and `docs/database-design.md` documents it.]
- A GitHub Actions workflow has been added to run PHP syntax checks on pushes and pull requests to `main`
- Version 0.7.0 adds the `ceam_daily_character_allocations` table, one record per event registration and date
- The agreed rule is one character per calendar date, shared across all selected attendance slots on that date. Members may select a different character on another date
- The original `ceam_character_allocations` table remains unchanged for compatibility; the member workflow writes to the new daily allocation table
- The `[ceam_event_registration]` shortcode requires a logged-in WordPress user and permits multiple attendance slots per event; since 0.18.3 each event has its own form and submission, so multiple events are registered one at a time, not in one submission [Corrected 2026-12-03.]
- Each selected event is stored as a separate parent registration. Existing registrations for selected events are replaced by the submitted slot and daily character selections
- Registration windows, event status, slot ownership/status, active character status, slot-specific hidden rules and effective per-slot allocation limits are checked server-side
- Allocation capacity checks run inside a transaction after selected attendance-slot rows are locked
- Member-owned registration editing, admin registration management, character proposals, member directory and event questions are implemented (0.13.0–0.17.0); **email notifications remain unimplemented** (Stage 6) [Corrected 2026-12-03.] [Superseded 2026-12-08: notifications were implemented in 0.23.0 (Stage 6).]
- The plugin has been installed and activated on the live Cosplay Allstars WordPress site
- Live smoke tests confirmed the dashboard, event screen and attendance-slot screen load
- Live functional tests confirmed event creation, event editing, attendance-slot creation and attendance-slot editing
- A live attempt to delete an event with an attendance slot was blocked as intended, but initially displayed the generic save-error message; version 0.3.2 corrects this feedback
- The live test event and attendance slot should be retained for further deletion-safeguard testing
- Version 0.4.0 was installed on the live WordPress site; the user confirmed plugin version 0.4.0, database schema version 0.3.0 and intact existing event/attendance data
- Version 0.4.1 was a dashboard-only correction and has been superseded by v0.5.0; the user intends to test the dashboard correction as part of the next functional release
- A PHP parse error discovered during the first WordPress activation attempt was fixed in version 0.3.1
- The user downloaded and installed version 0.3.2 on the live site and confirmed the deletion-blocked notice works as intended
- The user live-tested v0.5.0 and confirmed dashboard/schema versions, existing event/slot retention, character create/edit, Media Library image selection, allocation-default saving, wanted/archive status and duplicate safeguards. The test exposed that duplicate handling was absolute rather than cap-based; v0.5.1 corrects this
- The user live-tested v0.5.1 and confirmed the configured active catalogue-entry cap: a cap of two permits two active matching entries, blocks a third, archiving releases capacity, reactivation is checked, and Single/Capped changes behave as expected
- Version 0.6.0 implements slot-specific character rule administration without changing the database schema. The user confirmed all v0.6.0 functionality working
- Automated PHP lint results remain unverified until a successful GitHub Actions run is confirmed

## Version 0.11.0 update

- Registration submission now uses a WordPress AJAX endpoint. The front-end form submits without navigating away and displays success/error feedback in an accessible modal. Server-side validation and transaction-based allocation checks remain in the existing registration handler
- The event character table now separates Character and Franchise columns
- Character, Franchise and Date filters update the visible table dynamically in the browser without a page reload
- Character, Franchise and Date table headers are sortable
- The administration dashboard now lists each event with status, unique character count and total active daily allocation records
- No database schema changes
- Live testing and PHP lint/CI validation for 0.11.0 are pending
- Member-owned registration editing and deletion are not yet implemented and remain the immediate next development task

## Version 0.10.0 update

- The Existing Events administration table now displays event IDs and each event's character-list shortcode
- `[ceam_event_characters event_id="123"]` now presents consolidated character/date rows with all relevant activities, attendee count and remaining places, rather than repeating the same character per slot
- Remaining capacity uses effective slot rules and the configured cap; unlimited characters are shown as unlimited
- Registration confirmation/error results now use short-lived user transients, a redirect-after-post pattern and a Bootstrap-compatible alert style. The message is consumed once on page rendering and does not persist after a refresh
- No schema changes
- Version 0.10.0 code is committed but live testing and CI validation are pending

## 12. Instructions for the next developer or AI

1. Read this document fully before continuing
2. Check the current repository contents and commit history; this document may have been updated since the last conversation
3. Treat the current repository as authoritative for implemented code and recorded decisions
4. Distinguish agreed requirements from proposals and outstanding decisions
5. Do not assume access to previous chats or undocumented decisions
6. The project owner has authorised autonomous technical decisions in the best interests of the agreed project goals. Make sensible, reversible decisions without pausing for routine approval. Simon confirmed on 2026-12-03 that Reggie (the assistant) takes the lead on this plugin and he will no longer rely on ChatGPT for it; the Stages 1–10 roadmap remains the working plan.
7. Seek input only where a decision materially changes the agreed scope, creates an irreversible consequence, requires private credentials or live-site access, or affects a sensitive data/privacy choice
8. Before coding, define the intended files, database changes and test plan in the development notes
9. After each milestone, update the changelog, this document and relevant technical documentation
10. Never claim code has been committed, tested or deployed unless the relevant action has actually succeeded


## Version 0.12.0 update

- Renamed administrator-facing attendance-slot terminology to Activities. Internal database table/column names, action identifiers and existing shortcodes remain unchanged for backwards compatibility
- Activity management shows member attendance, active daily character allocations, legacy character allocations and activity-specific rule counts
- Activity date changes preserve existing registrations. Daily character allocations move to the new date when the member has no other selected activity on the original date; where the member still has another activity on the original date, the allocation is retained there and copied to the new date
- If a member already has a different character allocation on the destination date, the date change is rejected and rolled back to preserve the one-character-per-day rule
- Deletion remains blocked while attendance or legacy character allocation records refer to the activity
- Unused activity-specific character rules are removed automatically when an otherwise unused activity is deleted
- More specific validation and dependency messages
- No database schema changes
- Code committed to GitHub main; PHP syntax workflow passed for the latest code commit; live installation and testing pending

## Version 0.11.1 update

- Updated the plugin release version to 0.11.1
- After a successful AJAX registration, the result modal's confirmation button reloads the current page so refreshed registration and character data are displayed
- Dismissing an error modal does not reload the page
- No database schema changes
- The change is committed to GitHub `main`; live installation and testing are pending
- The next implementation milestone remains member-owned registration editing and deletion, with prefilled selections and server-side ownership/allocation validation


## Version 0.13.0 update
- Activity date inputs include minimum and maximum values derived from the parent event dates. Server-side validation continues to enforce the range
- Event date changes are rejected if any existing activity would fall outside the proposed date range. Administrators must correct those activities first
- The member registration form pre-populates existing activity selections and daily character allocations for each event
- Submitting the form updates only checked events, leaving other event registrations unchanged
- Registration layout spacing and fieldset hierarchy have been refined while retaining theme-inheriting styles
- No database schema changes
- Member withdrawal is available from the My Registrations view. It retains registration and attendance history, marks attendance withdrawn and daily character allocations inactive


## Version 0.14.0 and 0.15.0 implementation
- Plugin release version is 0.15.0. Database schema remains 0.4.0; the existing character proposals table was already present, so no migration was required
- New administrator registration screen is available under Event Attendees → Registrations. It lists registrations and provides a detail editor for attendance activities, daily character choices, registration status and admin notes
- Administrators can create registrations for an existing WordPress member and event, amend existing registrations, and withdraw registrations. Withdrawal and removed selections are retained as inactive/withdrawn records
- Registration edits validate that selected activities belong to the event and are active, characters are active and not hidden for selected activities, and allocation limits are respected. Selected activity rows are locked within the transaction before capacity checks
- New shortcode [ceam_character_proposal] provides logged-in members with a proposal form for character name, franchise and description/reference notes
- Event Attendees → Character proposals provides moderation actions: approve into the catalogue, correct/standardise the name and franchise, merge by linking the proposal to an existing character ID, or reject
- Duplicate active character name/franchise pairs are checked on member submission and approval
- Proposal image upload and member-facing proposal history are not included in this milestone
- Live WordPress testing has not been performed. Confirm PHP lint and GitHub Actions status before installation


## Version 0.16.0 character directory
- Added member-only shortcode `[ceam_character_directory]`
- Browses active catalogue characters, with name, franchise, wanted and event/activity context filters
- Availability is scoped to the selected activity and uses catalogue allocation settings and activity overrides
- Directory does not disclose member identities or contact details
- No schema changes. Historical participation, photographic archive and badge system remain future strategic scope; planned historical import uses 2024-2026 submissions, retaining revisions and excluding 2023


## Version 0.18.0 development update

- Version 0.18.0 is the Members Portal milestone. It uses existing WordPress accounts and does not introduce a separate authentication system
- Database schema 0.5.0 adds the ceam_member_characters table, a many-to-many relationship between WordPress users and approved character catalogue entries. Multiple members may select the same character, and each member may select multiple characters
- Added [ceam_member_profile] for profile image, town/city, UK postcode outward code, biography, visibility and character capability management
- Postcode input stores only the first outward-code token and rejects values that do not match the UK outward-code format. Town/city and postcode are optional
- Profile visibility defaults to private. The directory shows public profiles to everyone and members-only profiles to logged-in members. It excludes private profiles and does not publish location or contact details
- Added [ceam_member_portal] with profile summary, upcoming events, registration status, selected activities and character choices from active daily allocations
- Added [ceam_member_directory] with search across member names, character names and Franchise / Theme
- Directory entries link to individual profile views. Each view independently enforces visibility: public for everyone, members-only for logged-in users, and private for the owner and administrators. Contact details and location are not displayed
- Added administrator-only Event Attendees → Member character finder with character, Franchise / Theme and town/postcode filters
- Added administrator-only approximate location map. It uses postcode outward-code centroids returned by Postcodes.io, with cached coordinates, Leaflet and OpenStreetMap tiles. Only outward codes are sent to the geocoding API; member names and character details are not
- Map markers represent approximate postcode areas, not residential addresses. Profiles with town/city only remain searchable in the table but are not plotted
- Archived characters are excluded from the member directory and administrator finder
- Profile character association replacement is transaction-protected. If that database update fails, the user is shown an error rather than a false success message
- The dashboard and directory enqueue the plugin's public stylesheet when rendered
- Remaining work includes review of map behaviour and external-service privacy implications, finer profile-field privacy controls, profile detail pages, complete registration workflow integration and full regression testing
- GitHub Actions PHP syntax checks passed for the 0.18.0 code on 30 November 2026; live WordPress testing and functional verification remain outstanding

## 0.18.0 implementation review notes

- Event status values are draft, open, closed and archived; registration statuses are confirmed, pending_approval and withdrawn. The dashboard lists open events plus events with an existing registration, excludes archived events, and labels all three registration states
- The member finder uses the existing ceam_member_characters table and WordPress user-meta location fields; no precise address is collected
- The map is loaded only on the administrator finder page. Leaflet is loaded from unpkg and map tiles from OpenStreetMap, so an administrator's browser contacts those providers when viewing the map
- Postcodes.io geocoding requests contain only a validated outward postcode code. Coordinates are cached for 30 days; failed lookups are cached for a shorter period
- Do not add radius-distance filtering until the location coordinate model and desired distance semantics have been agreed and tested


Integration review note: Member dashboard event filtering now excludes past events where the end date is missing, while retaining undated open events.

- **Built 0.81.1 - hidden screen fix:** 0.81.0 live test on 2026-12-17 found 24 screens refused because submenu rows were removed after registration. Hidden screens now register with an empty string parent from the start, same slugs, callbacks and manage_options, eight visible sections unchanged, no post registration trim. Registrations accepts event_id as its event filter too. No database change, setting, member notice or fault code.
- **Built 0.81.2 - hidden screen titles and highlighting:** live 0.81.1 opened all 32 screens, but empty parent hidden screens had blank browser tab titles and a collapsed parent, because core resolves an empty parent and menu-header overwrites the parent_file filter. Hidden rows now sit under a CEAM only key with no menu row, mapped in core's real parent map to ceam-dashboard, so access, registered title and menu highlighting agree. Bare slugs are the exact parent_file and submenu_file values core compares. Event tools with no event chosen light Events. No database change, setting, member notice or fault code.
- **Built 0.81.3 - eight item menu correction:** live 0.81.2 fixed titles and highlighting but showed all 32 menu items, because core add_submenu_page() replaces a parent found in the real parent map before storing the row. Hidden screens now register unmapped under the CEAM only key, so access, admin_page hooks and registered titles work and only eight rows are stored under ceam-dashboard. On admin_head, after access, hook, title and enqueues and before menu-header, the current hidden screen only is mapped to ceam-dashboard for open and current classes. No database change, setting, member notice or fault code.
- **Built 0.82.0 - Settings tabs:** seven server rendered tabs, Members 22 options, Events 7, Email 13, Enquiries 17, Dashboards 27, For Fun 19, Advanced 1, one registered settings group per tab because core options.php updates every option in the submitted group with null where absent. Same 106 names, sanitisers, one registered default and control inventory. Plain panels, two columns above 1200px, top and bottom save on long tabs including Email, Events bottom only, Advanced updates own form, test email, feed, shortcodes, hidden proposals, Admin Help and reset in place with redirects to their tab, unsaved warning for the settings form. No database change, new setting, member notice or fault code.
- **Built 0.83.0 - Awards:** Simon approved on 2026-12-17 and is doing the badge images himself, so no image is bundled or assumed. Awards opens on a one page matrix of every CA Member in display name order, with client side search and All, With awards or No awards filtering that cannot lose unsaved ticks, sticky headings and names, currently awarding manual tick boxes, Profile Warrior read only, Worthing Carnivals Attended, changed highlighting and count, Save all top and bottom and a matrix only unsaved warning. A signed baseline, explicit unchecked fields, expected complete rows and changed only script submits make saves all or nothing: types changed, or a changed member role, stored awards or count changed, refuse whole; unchanged members neither block nor are written. Profile Warrior is derived from the exact My Profile 100% calculation, CA Members only, fixed name, after manual awards, never in manual meta, with a Media Library icon and on or off state on Award types. Currently awarding keeps a manual type, icon, order and holders but removes tick boxes; pre-0.83.0 types default on except Fundraiser off, saved on persists, new types on, and the deliberate CSV still sets off Founding Member or Long Service. Database stays 1.16.0, Member Feature Notice replaced, default Member Help updated without rewriting a stored list, CEAM-AWARD-015 and 016 take faults to 312.
- **Built 0.84.0 - administrator feedback Batch A:** narrower and tighter Overview At a glance column, Next events Edit links, Members Finder administrator only lists naming members who could not be plotted and members with no town or postcode, each counted once however many characters they have and with stored location where present, reason and Edit link, and the read only Members birthdate in words. Plotting and stored data unchanged. No database change, setting, member notice or fault code.
- **Built 0.85.0 - Overview Needs doing in place:** Simon said all of them for now, maybe turn off later, on 2026-12-17, read as every action that can be done safely in place with its decision context on screen. Eight expandable queues on Overview, first 10 items and 10 pending gallery photos per event, full links kept, fresh counts and items on the badge predicates, WordPress Dashboard widget aggregate only. Narrow quick actions only, never a full save handler with omitted fields: registration Approve and Withdraw, member Approve and Decline, enquiry Mark reviewing from New and Assign to me where unassigned, proposal Reject with optional notes, group Approve and publish as shown and Reject, history Ask for more information, Mark sorted and Do not change, gallery Approve photo and Remove photo, stuck mail Mark failed and Requeue, may duplicate. Proposal Approve and Merge, full saves, deletes, credits, reorder, history linking and campaign wide mail stay full screen. Administrators only, POST only, per item and action nonce, fixed queue, action and return list, item re-read in the expected state, zero rows never success, two step where mail, publishing, closing or removal is involved, saved decision with failed email named. Eight Settings, Advanced toggles default on, no master switch, off hides buttons and refuses the handler while count, items, links, badge and feature stay; 114 options, Advanced 9, cap and stale guards structural. Database stays 1.16.0, installing changes no record and sends no email, buttons may send existing emails, Member Feature Notice unchanged, CEAM-GEN-016 takes faults to 313. Local tests are in the release records.
- **Built 0.86.0 - Enquiries list actions:** Simon accepted the Batch B recommendations on 2026-12-17: full bulk status list except Unverified with preview, converted Delete blocked, mail log kept, orphan organiser and venue records left, no tombstone. Tick boxes, select all visible, Edit and Delete row actions, bulk bars top and bottom, one list form so row Delete is a POST submit button and no form nests. Preview changes nothing; confirm carries a signed fingerprint per row for action, target, ID, status and converted event link, so changed rows are skipped and unchanged rows proceed. Narrow transactional status per row with exact single review side effects, same status no activity or revocation, review fields untouched, no mail. Delete one transaction per enquiry for messages, tokens, activity, inbound duplicate references and flag, then the row; non zero event link blocked even if the event row is missing, event, organiser, venue, users, mail queue and mail log untouched, no automatic retention deletion. Result rendered from the confirmation POST with exact counts and reasons, no title in an address, resubmit safe. Database stays 1.16.0, no setting, Member Feature Notice unchanged, CEAM-ENQ-027 to 029 take faults to 316. Local tests are in the release records.
- **Built 0.87.0 - History Edit:** Simon approved History Edit on 2026-12-17 because a queried history needs an administrator correction route. Plain WordPress Edit for one existing entry from History entries, linked history and possible text-only matches: event, entry year, person, character and franchise only, account read only, contact details neither shown nor changed, existing assign and email controls kept. Query return is checked and whitelisted, and editing closes no query, logs no decision and sends no email. Finished events plus the stored event, all-history CSV limits, typed franchise wins, blank character clears catalogue link, unchanged link kept, changed name exact unique relink only, no duplicate block and no added entry. POST, manage_options, per-entry nonce, database readiness, locked re-read and signed stale fingerprint; stored key, source, account, contact, picture, bio and notes untouched. History list real franchise, picture and notes columns fixed. Database stays 1.16.0, no setting, Member Feature Notice unchanged, CEAM-HIST-039 to 041 take faults to 319. No live data correction is coded. Local tests are in the release records.

- **Built 0.87.1 - History Edit combined action:** Simon approved a Save, mark sorted and email button on 2026-12-17. It appears only in History Edit opened from an open history query for an entry currently linked to the query member, never for standalone entries, closed queries or possible text-only matches. Its optional member note uses the existing 1000 character history query limit and sanitising and appears only with the button. CEAM_Archive keeps sole ownership of the entry edit rules and applies them inside the CEAM_History_Queries transaction; the query and entry are locked and re-read, entry and query signed fingerprints must match, the entry must still be linked, and the conditional query update closes it as sorted with closed_at set and open_key cleared. The log action is edit_sorted, labelled History entry edited and marked sorted, with the entry and its event recorded. The existing history_query_outcome email is sent through notify_member only after commit; failure leaves the edit and closure saved and returns a distinct mail failed notice, with switched off and no account states also distinguished. Resubmission meets a closed and changed query and sends no second email. No database change, setting or new fault code; register stays 319 and the Member Feature Notice is unchanged. Local tests are in the release records.
- **Built 0.87.2 - empty Confirmed characters section hidden:** Simon asked on 2026-12-17 that a public event page with no characters registered shows no Confirmed characters block at all. CEAM_Public::public_event_characters() now returns an empty string where the confirmed character query finds no rows, instead of the section heading and a "No confirmed characters yet." line, so no heading, empty message or empty container sits above the event gallery. That method is called only by the public event detail page; with one or more confirmed characters its output is byte for byte the 0.87.1 output, privacy behaviour included. The members only [ceam_event_characters] listing, events list, dashboards, admin, Reports and registration screens are unchanged, and the gallery rendering is untouched. No database change, setting, member notice or fault code; register stays 319. Local tests are in the release records.
- **Built 0.88.0 - the search first character picker:** Simon approved the catalogue picker plan recommendation on 2026-12-18 (plan at ~/workspace/ceam-catalogue-picker-plan-2026-12-17.md); this release is step 1 of its order only, picker not data, so no catalogue rows change and the researched bigger list is a later approved step. Database 1.17.0 adds `search_aliases` to the characters table by the established dbDelta plus post-install column check pattern (CEAM-GEN-003 on failure). A new CEAM_Character_Picker class owns the six grouped Settings (picker pictures off, matches shown 20, taken shown in registration on, own characters first in registration on, browse shows unclaimed off, games use unclaimed off), alias cleaning and matching, the ranked search (exact, starts with, alias, contains, over CEAM_Character_Proposals::normalise_name) and a batched availability function whose fixture tests compare it against the old per character logic. The profile picker renders every held row in Your characters and submits it (active ticked, Reserved held disabled plus hidden input per 0.28.0, archived held through the import path so a save reactivates it and a save still never deletes an archived claim), then search with franchise filter, past event names as their own list, and Propose a character prefilled. Registration renders per date from batched queries and one compact JSON list per event, taken labelled with its activity and unselectable, staff forms render no character data (a staff member switching to a character now withdraws and re-registers or asks an administrator, a deliberate behaviour change recorded in the build notes), locked registrations show the saved character only, and a no-JavaScript fallback list submits through the identical save validation; CEAM-REG-013, 014, 015 and 017 now name the character, date and activity under the same codes. Proposals search first with normalised matching moved member side, and the submit duplicate check gains the same normalised block under CEAM-CHAR-010. The browse page requires member status (the registration gate), excludes draft and archived events, searches aliases, shows claimed characters only by default and pages 24 at a time with lazy images. The two catalogue games use claimed characters only by default. At a glance splits listed from claimed. The plan's optional Add this to my characters after registering prompt is deferred, not built. No new fault code; register stays 319. The Member Feature Notice is replaced with the picker notice under a new ID, because this release is a new member feature. Local tests are in the release records.
