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
