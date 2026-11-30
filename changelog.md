# Changelog

## 0.15.0
- Added administrator registration management: view registrations, amend attendance activities and daily character choices, update status and admin notes, create registrations, and withdraw registrations
- Registration changes validate event ownership, active activities, active characters, activity-specific visibility and character allocation limits
- Registration changes are performed transactionally; historical attendance and daily allocation rows are retained and marked inactive/withdrawn when removed
- Added the [ceam_character_proposal] shortcode for logged-in members to submit character name, franchise and description/reference notes
- Added administrator proposal moderation: approve into the catalogue, correct/standardise proposed name and franchise, merge a proposal into an existing catalogue character ID, or reject
- Duplicate active catalogue entries are checked before proposal submission and approval
- Reuses the existing character proposals table; no database schema changes
- PHP lint and live WordPress testing must be confirmed separately

## 0.14.0
- Added administrator registration listing and detail view
- Added administrator amendment of registration status, admin notes, activity selections and daily character allocations
- Added administrator-created registrations and withdrawal
- Allocation capacity and visibility are revalidated when saving

## 0.13.0
- Activity date input is constrained to the parent event's configured date range
- Event date changes are rejected if existing activities would fall outside the revised range; administrators must correct affected activities first
- Existing event registrations and daily character allocations are pre-filled in the registration form to support member amendments
- Submitting the form updates only the checked event registrations; other event registrations are not touched
- Registration layout spacing and fieldset hierarchy refined with theme-inheriting styles
- Added member withdrawal from the My Registrations view. Withdrawn registrations and attendance rows are retained with withdrawn status; daily allocations are marked inactive to release capacity
- No database schema changes
