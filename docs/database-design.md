# Database design

**Schema version:** 0.9.0 (introduced in plugin release 0.28.0)  
**Status:** Current. [Corrected 2026-12-03: the schema was 0.4.0 at plugin 0.7.0; 0.5.0 added `ceam_member_characters` in plugin 0.18.0. Schema 0.6.0 (plugin 0.23.0) added `ceam_mail_log`; 0.7.0 (plugin 0.24.0) added `reference_links` to `ceam_character_proposals`; 0.8.0 (plugin 0.26.0) adds `ceam_history_entries` and the `event_type` / `location` columns on `ceam_events`; 0.9.0 (plugin 0.28.0) adds `is_reserved` and `reserved_user_id` to `ceam_characters`. Updated 2026-12-08 for 0.28.0.]

## Design principles

- WordPress user IDs are the member identity; the plugin does not create a second member account system
- One parent registration exists per member per event
- Attendance is represented separately for each event slot
- Character allocation is attached to a member's event registration and calendar date. One daily allocation applies across every attendance slot selected by that member on that date
- Character catalogue records are reusable across events
- Allocation capacity is evaluated per selected slot and character, while each member consumes only one character allocation per event date
- Event-specific questions and responses are stored separately
- Plugin tables use the active WordPress database prefix
- Tables use the site's database character set and collation
- InnoDB is used where supported by the WordPress database server
- No destructive uninstall or deactivation behaviour is implemented

## Tables

The implementation creates the following tables:

| Table suffix | Purpose |
| --- | --- |
| `ceam_events` | Event identity, description, dates, registration window and status |
| `ceam_event_slots` | Individual event attendance slots, dates and activities |
| `ceam_registrations` | One parent registration per WordPress user and event |
| `ceam_registration_slots` | The slots selected by a member within their event registration |
| `ceam_characters` | Reusable character catalogue |
| `ceam_character_allocations` | Legacy slot-level allocation table retained for compatibility; the daily registration workflow uses the new daily allocation table |
| `ceam_daily_character_allocations` | One character choice per registration and calendar date |
| `ceam_character_proposals` | Member-submitted character proposals awaiting moderation |
| `ceam_event_fields` | Configurable questions belonging to an event |
| `ceam_field_responses` | Member responses to event-specific questions |
| `ceam_slot_character_rules` | Per-character allocation and wanted-status overrides for an attendance slot |
| `ceam_member_characters` | Many-to-many link between a WordPress user and catalogue characters they can portray (member profile character capabilities) |
| `ceam_mail_log` | Sent-mail log: one row per email the plugin sends (type, recipient, subject, success, timestamp); schema 0.6.0, plugin 0.23.0 |
| `ceam_history_entries` | Imported historical participation, one row per person per character per past event year; schema 0.8.0, plugin 0.26.0 - see Historical archive below |

### Events

`ceam_events` stores the event itself. The status values currently supported by the administration interface are:

- `draft`
- `open`
- `closed`
- `archived`

Registration opening and closing timestamps are stored as WordPress site-local MySQL datetimes. Date-only event dates use `DATE`.

Since schema 0.8.0 (plugin 0.26.0) the event also carries two optional free-text columns, `event_type` (for example "Carnival") and `location`, shown on the Previous events list alongside the title, dates and description (which serves as the list's notes). Events whose end date has passed are moved to the `archived` status automatically - a daily WP-Cron job plus a throttled check on admin load - and, while the "Freeze archived events" setting is on (the default), an archived event and its activities, registrations, questions and activity character rules cannot be changed until an administrator un-archives it by saving it with a different status.

### Event slots

`ceam_event_slots` represents a selectable attendance unit. A slot has a date and may have an activity label and start/end times.

This intentionally avoids hard-coding a day or activity type. A simple event can have one slot; a multi-day event can have multiple slots, including more than one activity on the same date.

### Registrations and attendance

`ceam_registrations` has a unique key on `event_id,user_id`, enforcing one parent registration per member per event.

`ceam_registration_slots` links that registration to each slot the member selects. Its unique key on `registration_id,slot_id` prevents duplicate attendance rows for the same slot.

A member attending three days therefore has one event registration and three registration-slot records.

### Characters and allocations

`ceam_characters` is the reusable catalogue. Administrator catalogue management is available from plugin version 0.5.0. It supports character name, franchise/universe, description, a WordPress Media Library attachment, global wanted status, active/archived status and global allocation defaults.

Since schema 0.9.0 (plugin 0.28.0) a character can also be **Reserved**: `is_reserved` flags it and `reserved_user_id` names the one member account it is reserved for (0 = nobody assigned). Only the assigned member can newly claim the character or register with it; claims and allocations that already exist are never removed by the reservation. The columns are set on the character edit screen and enforced where claims are made (member profile save and member registration).

Since schema 1.17.0 (plugin 0.88.0) a character also carries `search_aliases`: the other names members search by, stored one per line in a nullable text column. It is data for search only: every member character search (the profile and registration pickers, proposals, the browse page and the admin catalogue search) matches it alongside the name and franchise, and the catalogue CSV carries it as a `search_aliases` column. It changes no allocation, claim or duplicate rule, although the proposal submit check now also refuses a normalised name match, aliases included at match rank, under the existing CEAM-CHAR-010 code.

Duplicate checking compares trimmed character names and franchise values without case sensitivity. This is an application-level check, not a database uniqueness constraint; concurrent administrator submissions could still create duplicates.

Allocation policy is stored on the character:

- `single`: maximum one active allocation in a slot
- `multiple`: no configured maximum
- `capped`: maximum defined by `allocation_limit`

The member registration workflow stores the actual choice in `ceam_daily_character_allocations`. Each row is linked to the parent event registration, event, calendar date, character and WordPress user. A unique key on `registration_id,allocation_date` enforces one character per member per event date. The same daily choice applies to all attendance slots selected on that date. The original `ceam_character_allocations` table is retained unchanged for compatibility and historical integrity; the new workflow does not write to it.

The daily allocation service enforces each selected slot's effective allocation rule. A character must be visible and within capacity for every selected slot on that date. A member's single daily allocation is counted once against each selected slot, not once per activity submission. The service locks selected slot rows inside a transaction before checking capacity and writing allocations, serialising competing submissions for those slots.

### Slot-specific character rules

`ceam_slot_character_rules` stores an optional override for a character within one attendance slot. The unique key on `slot_id,character_id` permits at most one rule for each character/slot pair.

- `allocation_type = inherit` uses the character catalogue's global allocation type and limit
- `allocation_type = single` sets a one-person limit for this slot
- `allocation_type = multiple` removes the numeric allocation cap for this slot
- `allocation_type = capped` uses the slot rule's `allocation_limit`
- A NULL `is_wanted` inherits the catalogue's global wanted flag; 0 or 1 explicitly overrides it for this slot
- `status = active` makes the slot rule available to allocation/directory logic; `hidden` suppresses the character for that slot without changing the global catalogue record

The rule is optional. If no row exists for a slot/character pair, the character's global defaults apply. The table stores identifiers and indexed relationships rather than foreign keys, consistent with the rest of the schema. Application code must validate that both the slot and character exist and must enforce allocation capacity when the allocation workflow is implemented.

### Member characters

`ceam_member_characters` links a WordPress user to catalogue characters they can portray (profile character capabilities, used by the member directory and the administrator Member character finder). Columns: `user_id`, `character_id`, `created_at`. A unique key on `user_id, character_id` prevents duplicate links. [Added 2026-12-03: this table was missing from the document entirely.]

#### Daily character allocations

`ceam_daily_character_allocations` records one character per member per event date. The unique key on registration and date prevents a member from selecting different characters for separate activities on the same day. The same daily choice applies to every attendance slot selected on that date through the parent registration and its registration-slot records. Allocation limits remain scoped to each selected slot, so a daily choice is checked against every slot the member selects.

## Character proposals

`ceam_character_proposals` stores suggestions separately from the approved catalogue. A proposal does not automatically become an approved character or a confirmed allocation.

The current schema supports pending, approved and rejected moderation states at application level. Duplicate detection is defined: submitting a character already in the active catalogue, or already the subject of a pending proposal (same name and franchise, case-insensitive, trimmed), is blocked (0.18.3). Pending proposals do **not** reserve allocation capacity - capacity is counted only from confirmed daily allocations. [Corrected 2026-12-03.] Since schema 0.7.0 (plugin 0.24.0) a proposal can also carry `reference_links` (one URL per line) alongside its image attachment.

### Event questions

`ceam_event_fields` stores event-specific questions and their configuration. `field_options` is intended for structured option data encoded as JSON.

`ceam_field_responses` stores a response for a registration and field. A unique key prevents duplicate responses for the same registration/field pair.

## Historical archive (schema 0.8.0, plugin 0.26.0)

`ceam_history_entries` records participation in events that predate (or sit outside) the live registration workflow, imported by an administrator from a CSV in the "MERGED" master-registrations format (Event Attendees → Historical import). One row is one person's appearance as one character at one past event:

- `event_id` - the archived event for the year (found or created by the import: "Worthing Rotary Carnival 2024/2025/2026")
- `entry_year` - the year, denormalised from the event for year-grouped member history
- `user_id` - the WordPress user whose account email matched the row's email (lowercased, trimmed), or 0 for a text-only entry: a person with no account, kept by name
- `person_name`, `character_name`, `character_franchise` - the original text from the sheet, kept even when the entry links to a catalogue character
- `character_id` - the catalogue character the entry matched (normalised name + franchise matching, the same rules as proposal moderation), or a character the import auto-created with status `archived`; 0 only if the insert failed
- `email`, `phone`, `facebook`, `instagram`, `tiktok` - contact details from the sheet, stored as **admin-only data**: no member-facing or public output renders them (the member history view shows year, event and character only, and matches text-only entries to a member by their own account email at display time)
- `character_picture` - the picture URL as text; images are never downloaded (no photographic archive)
- `character_bio`, `registration_notes` - the sheet's bio and notes, kept on the entry
- `dedupe_key` - unique; an MD5 of year + identity (matched-or-row email, else normalised name) + normalised character name + normalised franchise. Re-running an import updates the existing entry instead of duplicating it
- `source` - `merged_csv` for the CSV import

Reporting treats an archived event's history entries as confirmed participation (plugin 0.26.0, Stage 8 Q8): they are added to the event's confirmed count, its confirmed-member count (unioned by identity with live registrations), its unique characters and its most-registered characters, in the event report and the comparison. They carry no day or activity split, so per-day and per-activity figures remain live-registrations only.

## Relationship overview

```text
WordPress user
    |
    | one user can register for many events
    v
Event registration (one per user/event)
    |
    | one registration can select many slots
    v
Registration slot ---------------- Event slot
    |                                   |
    | one daily character allocation    | belongs to one event
    v                                   v
Daily character allocation          Event
    |
    v
Character catalogue

Event
  |-- Event slots
  |-- Event questions
         |
         v
    Field responses <---- Event registration

WordPress user
  |
  v
Character proposal ---- optionally approved into ----> Character catalogue

WordPress user
  |
  | many-to-many via ceam_member_characters
  v
Character catalogue (characters the member can portray)
```

## Integrity and deletion policy

The schema uses indexed identifiers rather than database foreign-key constraints. This is deliberate for compatibility with WordPress upgrade tooling and the range of MySQL/MariaDB versions used by WordPress hosts. The application must validate parent records before inserting or changing dependent records.

Event deletion is already blocked when attendance slots or registrations exist - and, since plugin 0.26.0, when imported history entries exist. Attendance-slot deletion is blocked when registration-slot, character-allocation or slot-specific character-rule records refer to the slot. Administrators must remove slot rules before deleting an otherwise unused slot. Later administration workflows must use the same protective approach for characters, allocations and event questions. Historical registration data must not be silently deleted by deleting a catalogue item.

## Timestamp convention

- Event dates are stored as SQL `DATE`
- Event registration windows and record audit timestamps are stored as MySQL `DATETIME`
- Registration-window inputs are interpreted in the WordPress site's configured timezone
- Audit timestamps use WordPress local time in the current implementation; this convention will be standardised to UTC in a future migration before time-dependent workflows are released

## Upgrade strategy

- `CEAM_DB_VERSION` identifies the installed schema
- Activation installs or upgrades tables using WordPress `dbDelta()`
- On normal plugin load, the schema installer runs only when the stored database version differs
- The installed schema version is updated only after every expected table, including newly introduced tables, has been verified
- Schema changes must be additive or accompanied by a tested migration
- Never assume that a column or table can be dropped without a data migration and explicit retention decision

## Known limitations in schema 0.8.0

- Character catalogue administration is available from plugin version 0.5.0. The member registration allocation service consumes catalogue defaults unless a slot-specific override applies
- Event-slot administration is available from plugin version 0.3.0, and active slots are exposed through the member registration form from plugin version 0.7.0
- Version 0.7.0 introduces the member registration shortcode and daily character allocation workflow
- Character allocation limits are enforced by the member registration workflow for the selected slots
- Character proposals are submitted through the [ceam_character_proposal] shortcode and moderated by administrators. Proposal approval creates a catalogue record; merge records the existing catalogue character ID in approved_character_id
- Event question administration and response capture are implemented (plugin 0.17.0: short text, long text, yes/no, checkbox, dropdown; required answers validated server-side) [Corrected 2026-12-03.]
- The original slot-level allocation table remains for compatibility. The member registration workflow uses one daily character allocation per event date, shared across all selected activities on that date
- Slot-specific character rules have an administrator interface from plugin version 0.6.0. The v0.7.0 registration workflow consumes per-slot allocation overrides and hidden status; wanted status is now used in the character directory (Wanted-only filter and 'Wanted: additional participants welcome', 0.16.0) [Corrected 2026-12-03.]
- There is not yet an audit log for administrator overrides
- Event registration is one form per event since 0.18.3 (each with its own Save button; submitting an event's form selects it). A self-service list/amendment screen (`[ceam_my_registrations]`, 0.13.0) and an administrator registration screen (Event Attendees → Registrations, 0.14.0/0.15.0) are implemented [Corrected 2026-12-03.]
