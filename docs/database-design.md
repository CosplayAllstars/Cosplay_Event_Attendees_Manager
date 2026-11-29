# Database design

**Schema version:** 0.3.0 (introduced in plugin release 0.4.0)  
**Status:** Initial implementation, subject to extension as later features are built

## Design principles

- WordPress user IDs are the member identity; the plugin does not create a second member account system
- One parent registration exists per member per event
- Attendance is represented separately for each event slot
- Character allocation is attached to a member's attendance in a specific slot
- Character catalogue records are reusable across events
- Allocation capacity is evaluated per slot and character, never globally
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
| `ceam_character_allocations` | Character chosen by a member for a specific attendance slot |
| `ceam_character_proposals` | Member-submitted character proposals awaiting moderation |
| `ceam_event_fields` | Configurable questions belonging to an event |
| `ceam_field_responses` | Member responses to event-specific questions |
| `ceam_slot_character_rules` | Per-character allocation and wanted-status overrides for an attendance slot |

### Events

`ceam_events` stores the event itself. The status values currently supported by the administration interface are:

- `draft`
- `open`
- `closed`
- `archived`

Registration opening and closing timestamps are stored as WordPress site-local MySQL datetimes. Date-only event dates use `DATE`.

### Event slots

`ceam_event_slots` represents a selectable attendance unit. A slot has a date and may have an activity label and start/end times.

This intentionally avoids hard-coding a day or activity type. A simple event can have one slot; a multi-day event can have multiple slots, including more than one activity on the same date.

### Registrations and attendance

`ceam_registrations` has a unique key on `event_id,user_id`, enforcing one parent registration per member per event.

`ceam_registration_slots` links that registration to each slot the member selects. Its unique key on `registration_id,slot_id` prevents duplicate attendance rows for the same slot.

A member attending three days therefore has one event registration and three registration-slot records.

### Characters and allocations

`ceam_characters` is the reusable catalogue. Administrator catalogue management is available from plugin version 0.5.0. It supports character name, franchise/universe, description, a WordPress Media Library attachment, global wanted status, active/archived status and global allocation defaults.

Duplicate checking compares trimmed character names and franchise values without case sensitivity. This is an application-level check, not a database uniqueness constraint; concurrent administrator submissions could still create duplicates.

Allocation policy is stored on the character:

- `single`: maximum one active allocation in a slot
- `multiple`: no configured maximum
- `capped`: maximum defined by `allocation_limit`

The actual allocation is stored in `ceam_character_allocations`, linked to a slot, character, registration-slot record and WordPress user. The unique registration-slot key means one character allocation per member attendance slot in this initial model.

The database index does not itself enforce the maximum number of allocations for a character. The allocation service must enforce that rule transactionally when the allocation workflow is implemented. Administrators' overrides must be explicit and audited.

### Slot-specific character rules

`ceam_slot_character_rules` stores an optional override for a character within one attendance slot. The unique key on `slot_id,character_id` permits at most one rule for each character/slot pair.

- `allocation_type = inherit` uses the character catalogue's global allocation type and limit
- `allocation_type = single` sets a one-person limit for this slot
- `allocation_type = multiple` removes the numeric allocation cap for this slot
- `allocation_type = capped` uses the slot rule's `allocation_limit`
- A NULL `is_wanted` inherits the catalogue's global wanted flag; 0 or 1 explicitly overrides it for this slot
- `status = active` makes the slot rule available to allocation/directory logic; `hidden` suppresses the character for that slot without changing the global catalogue record

The rule is optional. If no row exists for a slot/character pair, the character's global defaults apply. The table stores identifiers and indexed relationships rather than foreign keys, consistent with the rest of the schema. Application code must validate that both the slot and character exist and must enforce allocation capacity when the allocation workflow is implemented.

### Character proposals

`ceam_character_proposals` stores suggestions separately from the approved catalogue. A proposal does not automatically become an approved character or a confirmed allocation.

The current schema supports pending, approved and rejected moderation states at application level. Duplicate detection and whether pending proposals reserve capacity will be defined in the character proposal workflow.

### Event questions

`ceam_event_fields` stores event-specific questions and their configuration. `field_options` is intended for structured option data encoded as JSON.

`ceam_field_responses` stores a response for a registration and field. A unique key prevents duplicate responses for the same registration/field pair.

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
    | one character per attendance      | belongs to one event
    v                                   v
Character allocation                Event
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
```

## Integrity and deletion policy

The initial schema uses indexed identifiers rather than database foreign-key constraints. This is deliberate for compatibility with WordPress upgrade tooling and the range of MySQL/MariaDB versions used by WordPress hosts. The application must validate parent records before inserting or changing dependent records.

Event deletion is already blocked when attendance slots or registrations exist. Attendance-slot deletion is blocked when registration-slot, character-allocation or slot-specific character-rule records refer to the slot. Administrators must remove slot rules before deleting an otherwise unused slot. Later administration workflows must use the same protective approach for characters, allocations and event questions. Historical registration data must not be silently deleted by deleting a catalogue item.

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

## Known limitations in schema 0.3.0

- Character catalogue administration is available from plugin version 0.5.0, but the catalogue defaults are not yet consumed by an allocation service
- Event-slot administration is available in plugin version 0.3.0, but slot data is not yet exposed to members
- Member registration workflows are not yet available
- Character allocation enforcement is not yet implemented
- Character proposal moderation is not yet implemented
- Event question administration and response capture are not yet implemented
- The allocation model currently permits one character per member attendance slot
- Slot-specific character rules have an administrator interface from plugin version 0.6.0. Administrators can set per-slot allocation overrides, wanted-status overrides and visibility. Member-facing directory and allocation services do not yet consume these rules
- There is not yet an audit log for administrator overrides
