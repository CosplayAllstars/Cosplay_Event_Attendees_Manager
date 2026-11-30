# Cosplay Event Attendees Manager

**Author:** K2Joom  
**Version:** 0.17.0  
**Database schema:** 0.4.0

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
- `[ceam_event_characters event_id="123"]`: event-specific allocation listing
- `[ceam_character_proposal]`: character proposal
- `[ceam_character_directory]`: character catalogue directory

## Requirements
- WordPress 6.0 or later
- PHP 7.4 or later

## Installation
Download the repository ZIP and install via WordPress Plugins → Add New Plugin → Upload Plugin.
