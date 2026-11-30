# Changelog

## 0.13.0
- Activity date input is constrained to the parent event's configured date range
- Event date changes are rejected if existing activities would fall outside the revised range; administrators must correct affected activities first
- Existing event registrations and daily character allocations are pre-filled in the registration form to support member amendments
- Submitting the form updates only the checked event registrations; other event registrations are not touched
- Registration layout spacing and fieldset hierarchy refined with theme-inheriting styles
- No database schema changes
- Added member withdrawal from the My Registrations view. Withdrawn registrations and attendance rows are retained with withdrawn status; daily allocations are marked inactive to release capacity
## 0.12.1 - Critical activation/runtime fix

- Fixed fatal error caused by renaming the slot administration class without updating its instantiation reference
- No database changes

## 0.12.0 - Activity terminology and safer activity maintenance

- Renamed administrator-facing attendance-slot terminology to Activities while retaining existing database tables, columns, action identifiers and shortcode compatibility
- Activity administration now shows member attendance, legacy character allocations and activity-specific character-rule counts
- Activity dates can be changed when members are registered; daily character allocations move with the activity where this preserves the one-character-per-member-per-date rule
- If moving an activity would give a member two different characters on the same date, the entire change is rolled back with a specific explanation
- Deleting an activity remains blocked while attendance or legacy character allocations depend on it
- Unused activity-specific character rules are removed automatically when an otherwise unused activity is deleted
- Improved validation and deletion error messages
- No database schema changes

# Changelog

## 0.11.1 - Refresh after registration confirmation

- After a successful AJAX registration, the modal confirmation button now reloads the current page so updated registration and character data are visible
- Closing an error modal does not trigger a refresh
- No database schema changes


## 0.11.0 - AJAX registration and live event reporting

- Registration form now submits through WordPress AJAX and displays a result modal without redirecting
- Event character table has separate Character and Franchise columns
- Added live filtering by character, franchise and date
- Added sortable Character, Franchise and Date headers
- Expanded the administration dashboard with per-event unique character and allocation totals
- No database schema changes
- Member-owned editing and deletion are the next registration-management milestone


## 0.10.0 - Event IDs, consolidated character table and confirmation notices

- Added numeric event ID and `[ceam_event_characters event_id="ID"]` shortcode to the Existing Events admin table
- Consolidated event character attendance into a responsive table grouped by character and date, including activities, participant count and remaining places
- Added Bootstrap-compatible informational alert styling for registration feedback, without Spectra dependencies
- Registration results are stored briefly and shown after redirect, preventing the message from persisting on refresh and avoiding form resubmission
- No database schema changes


## 0.9.0 - Member views and allocation reporting

- Added `[ceam_my_registrations]` for logged-in members to view their own registrations, attendance slots and daily characters, with event filtering and sorting
- Added `[ceam_event_characters event_id="123"]` for event-specific character attendance lists with search and date filters, plus participant counts
- Added responsive card and filter styling for mobile layouts
- Updated character catalogue allocation counts to use the daily allocation records created by the current registration system
- No database schema changes


All notable changes to this project will be documented here.

## 0.8.0 - Catalogue tools and demonstration dataset

- Added CSV export for active and archived character catalogue entries
- Added CSV import with validation and name/franchise matching, update-or-skip behaviour, and import reporting
- Added demo data creator for an open test event, three attendance slots and 20 characters from Star Wars, Marvel, DC and Pixar
- Demo event dates are relative to installation and registration opens immediately
- Updated dashboard implementation status


## 0.7.0 - Member event registration and daily character allocation

- Added the `ceam_daily_character_allocations` table
- Enforced one character per member per event date, shared across all selected attendance slots on that date
- Added the `[ceam_event_registration]` shortcode for logged-in members
- Added multi-event registration in one submission, with each event stored as a separate registration
- Added selection of multiple active attendance slots within each event
- Added server-side checks for event status, registration window, slot ownership/status, active characters and slot-specific hidden rules
- Enforced effective character allocation limits for every selected slot
- Used database transactions and row locks on selected attendance slots to protect capacity checks from concurrent submissions
- Kept the original slot-level allocation table unchanged for compatibility
- Advanced database schema to 0.4.0
- Self-service registration listing/amendment, character proposals, directory, admin registration tools, event questions and notifications remain future work


## 0.6.0 - Slot-specific character rule administration

- Added an administrator screen to configure character rules for each attendance slot
- Added per-slot allocation overrides: inherit, single, multiple or capped
- Added per-slot wanted-status overrides: inherit, wanted or not wanted
- Added per-slot visibility controls: visible or hidden
- Added reset-to-catalogue-defaults action for each character/slot rule
- Added direct links from attendance-slot management to character rule administration
- Prevented deletion of attendance slots that have dependent character rules
- Improved the blocked-deletion notice to identify attendance, allocations and slot rules
- No database schema changes; schema remains at 0.3.0
- Member registration and allocation enforcement are not yet implemented


## 0.5.1 - Character catalogue capacity correction

- Replaced absolute duplicate rejection with active-entry capacity checks based on the character's configured allocation mode
- Capped characters may have up to the configured number of active catalogue entries sharing the same normalised name and franchise
- Single permits one active entry; Multiple permits any number
- Archived entries do not consume active catalogue capacity
- Editing an existing entry excludes that record from the capacity count
- No database schema changes


## 0.5.0 - Character catalogue administration

- Added administrator character catalogue create, edit and list functions
- Added character name, franchise/universe, description and WordPress Media Library image selection
- Added global allocation defaults: single, multiple or capped
- Added global wanted status and active/archived catalogue status
- Added case-insensitive duplicate checks for matching character name and franchise
- Protected characters referenced by allocations, slot rules or approved proposals from permanent deletion; archive remains available
- Added dynamic dashboard release version display
- No database schema changes; schema remains at 0.3.0
- Allocation rules are stored as catalogue defaults only; allocation enforcement is not yet implemented


## 0.4.1 - Dashboard version notice correction

- Corrected the dashboard notice to display the plugin release version separately from the database schema version
- Updated the notice to reflect the slot-specific character-rule database foundation
- No database schema change


## 0.4.0 - Slot-specific character rule foundation

- Added the `ceam_slot_character_rules` database table
- Added per-slot character allocation overrides with inherit, single, multiple and capped modes
- Added nullable wanted-status overrides so each slot can inherit or override the catalogue default
- Added per-slot active/hidden rule status
- Increased the database schema version to 0.3.0
- Added table-existence verification before recording the upgraded schema version
- No existing event, attendance-slot or registration data is altered


## 0.3.2 - Clear event deletion feedback

- Added a dedicated deletion-blocked notice when an event still has attendance slots or registrations
- Kept the existing dependency safeguard; the event and its records are not deleted
- No database schema changes

## 0.3.1 - Activation syntax fix

- Fixed a missing closing parenthesis in the attendance-slot deletion link, which caused a PHP parse error and prevented plugin activation
- No database schema changes


## 0.3.0 - Attendance-slot administration

- Added event-specific attendance-slot management
- Added slot name, date, optional activity, start/end times, status and display order
- Added event date-range validation for slots
- Added attendee counts to slot administration
- Prevented deletion of slots referenced by attendance or allocation records
- Linked event administration to slot management
- Added PHP syntax-check workflow
- Tightened event date and local datetime validation

### Known limitations

- Member registration and amendment are not yet implemented
- Character catalogue and allocation workflows are not yet implemented
- Character capacity enforcement is not yet implemented
- Event-specific questions are not yet configurable through the interface

## 0.2.0 - Database foundation and event administration

- Added nine dedicated WordPress-prefixed database tables
- Added database version checking and upgrade installation
- Added initial event administration screen
- Added event creation, editing, listing and deletion safeguards
- Added event status management
- Added event date and registration-window fields
- Added database design documentation
- Updated project handover and readme

## 0.1.0 - Initial foundation

- Added WordPress plugin bootstrap
- Added activation and deactivation handlers
- Added plugin and database version options
- Added initial administration dashboard
- Added separate admin and public components
- Added separate public and administration asset files
- Added theme-inheritance styling policy
- Added initial readme and development documentation
