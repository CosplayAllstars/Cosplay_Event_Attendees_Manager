## Version 0.13.0

- Activity dates are constrained to parent event dates
- Event date changes are blocked if existing activities would fall outside the revised range
- Member registration selections are pre-filled for amendment
- Members can withdraw from confirmed registrations while retaining historical records
- No database schema changes

## Version 0.12.1

- Fixed critical error caused by the attendance-slot administration class rename
- No database changes

# Cosplay Event Attendees Manager

## Version 0.12.0 functionality

- Administrator-facing attendance units are labelled Activities
- Activity administration reports registrations, active daily character allocations, legacy character allocations and activity-specific rules
- Activity dates can be changed while preserving registrations and daily character allocations, subject to the one-character-per-date rule
- Conflicting character allocations prevent a date change and produce a specific error
- Unused activity-specific rules are removed when an otherwise unused activity is deleted
- Attendance and legacy character allocations continue to protect activities from deletion
- No database schema changes

**Author:** K2Joom  
**Version:** 0.12.0  
**Status:** Early development

## Description

Cosplay Event Attendees Manager is a WordPress plugin being developed to manage Cosplay Allstars event registrations and character allocations.

The plugin is designed to support multiple events, configurable activities, a managed character catalogue, member registrations and administrative reporting.

## Requirements

- WordPress 6.0 or later
- PHP 7.4 or later

## Installation

1. Download the repository as a ZIP archive
2. In WordPress, open **Plugins > Add New Plugin > Upload Plugin**
3. Upload the ZIP and activate **Cosplay Event Attendees Manager**
4. Open **Event Attendees** in the WordPress administration menu

## Version 0.12.0 functionality

- Successful registration modal confirmation refreshes the current page so updated data is displayed
- Error modal dismissal does not refresh the page
- No database schema changes

## Version 0.11.0 functionality

- AJAX registration submission with on-page confirmation/error modal
- Separate Character and Franchise columns in the event character table
- Live character, franchise and date filters with sortable table headers
- Per-event unique character and allocation counts on the administration dashboard
- No database schema changes

## Version 0.10.0 functionality

- Existing Events admin table now displays event IDs and a shortcode for each event
- `[ceam_event_characters event_id="123"]` now renders consolidated character rows grouped by date, including activities, participant count and remaining places
- Registration feedback uses a Bootstrap-compatible info alert and a redirect-based one-time notice to avoid repeat submission on refresh
- No database schema changes

## Version 0.9.0 functionality

- Character catalogue CSV export, including active and archived records
- Character catalogue CSV import with validation, matching by name/franchise and optional updates
- Import report for added, updated and skipped records
- Demo dataset tool creates one open test event, three activities and 20 sample characters from Star Wars, Marvel, DC and Pixar
- Demo event is idempotent and avoids duplicate event creation

## Version 0.7.0 functionality

- Added the `[ceam_event_registration]

- `[ceam_my_registrations]`: logged-in member's registrations, with basic event filter and sort
- `[ceam_event_characters event_id="123"]`: logged-in event character list for the supplied event ID, with search/date filtering` shortcode for logged-in members
- Members can select multiple open events and attendance activities in one submission
- One character is selected per event date, and that choice applies to every activity selected on that date
- Server-side registration-window, event, slot, character visibility and allocation-capacity checks
- Transactional allocation checks with selected-slot row locking
- New daily allocation table; existing event, slot, character and rule data retained
- Database schema version 0.4.0

### Add the registration form

Create a WordPress page for member registration and add the shortcode:

```
[ceam_event_registration]
```

Members must be logged in. Only events whose status is Open and whose registration window is currently active are displayed. The shortcode does not yet provide a registration history or a dedicated amendment/withdrawal screen.

## Version 0.6.0 functionality

- Administrator interface for character rules scoped to an individual activity
- Per-slot allocation overrides: inherit, single, multiple or capped
- Per-slot wanted-status overrides: inherit, wanted or not wanted
- Per-slot visibility: visible or hidden
- Reset individual slot rules to catalogue defaults
- Attendance-slot deletion is blocked while dependent character rules exist
- No database schema change; schema remains at 0.3.0

## Version 0.5.1 functionality

- Character name/franchise combinations may have multiple active catalogue entries up to the configured cap
- Single permits one active entry, Capped permits the configured number, and Multiple is unlimited
- Archived entries do not consume active entry capacity

## Version 0.5.0 functionality

- Character catalogue administration: create, edit, list, archive and protected deletion
- Character name, franchise/universe, description and Media Library image
- Global allocation defaults: single, multiple or capped
- Global wanted status
- Duplicate detection for matching character name and franchise
- Dashboard release version is taken from the plugin version constant
- No database schema change; schema remains at 0.3.0

## Version 0.4.1 functionality

- Corrected the dashboard release-version notice and clarified the current implementation status

## Version 0.4.0 functionality

- Added the database foundation for slot-specific character allocation rules
- Supports inherited, single, multiple and capped allocation modes per attendance slot
- Supports slot-specific wanted-status overrides and active/hidden rule status
- Upgraded the database schema to version 0.3.0 without changing existing event or attendance data

## Earlier functionality

- Added a clear, deletion-specific message when an event cannot be deleted because attendance slots or registrations are attached
- Fixed a PHP syntax error that prevented plugin activation

- WordPress plugin activation and deactivation hooks
- Database installation and versioned upgrade routine
- Eleven dedicated WordPress-prefixed database tables
- Event administration: create, edit, list and protected deletion
- Event status management: Draft, Open, Closed and Archived
- Event dates and optional registration opening/closing timestamps
- Attendance-slot administration per event
- Slot dates, activity labels, optional start/end times, status and display order
- Slot deletion blocked when attendance, allocation or slot-specific character rule records exist
- Event deletion blocked when slots or registrations exist
- Automated PHP syntax checks through GitHub Actions

Deactivation does not delete plugin data.

## Not yet implemented

- Member registration list and dedicated amendment/withdrawal interface
- Administrator registration management and reporting
- Member-facing character directory and availability filters

- Member-facing character directory and availability filters
- Member character proposals and member image uploads
- Event-specific question management and responses
- CSV export of registrations and email notifications

## Styling approach

The public interface will inherit the active WordPress theme's typography, colours, links, buttons, form controls and tables wherever practical. Plugin CSS will be limited to plugin-specific layout, spacing and responsive behaviour. The administration interface uses native WordPress admin styling.

## Documentation

- [Project context and developer handover](PROJECT_CONTEXT.md)
- [Database design](docs/database-design.md)
- [Changelog](changelog.md)
