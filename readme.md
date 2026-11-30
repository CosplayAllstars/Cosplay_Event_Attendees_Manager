# Cosplay Event Attendees Manager

**Author:** K2Joom  
**Version:** 0.18.0  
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

## Version 0.18.0 (development)
- Added member profile management shortcode `[ceam_member_profile]`
- Added member dashboard shortcode `[ceam_member_portal]`, showing profile summary, upcoming events, registration status and associated characters
- Added opt-in member directory shortcode `[ceam_member_directory]`; public visitors see public profiles, logged-in users also see members-only profiles. Private profiles and contact details are excluded
- Members can maintain a profile image, town/city, outward postcode area, biography, profile visibility and multiple character capability associations
- Added administrator-only Member character finder with character and Franchise / Theme filters
- Added `ceam_member_characters` relationship table; database schema 0.5.0
- The finder currently provides a filtered member list with town/postcode-area filtering. Map plotting and the full member dashboard/directory remain in development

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
