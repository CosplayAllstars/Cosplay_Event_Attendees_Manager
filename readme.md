# Cosplay Event Attendees Manager

**Author:** K2Joom  
**Version:** 0.2.0  
**Status:** Early development

## Description

Cosplay Event Attendees Manager is a WordPress plugin being developed to manage Cosplay Allstars event registrations and character allocations.

The plugin is designed to support multiple events, configurable attendance slots, a managed character catalogue, member registrations and administrative reporting.

## Requirements

- WordPress 6.0 or later
- PHP 7.4 or later

## Installation

1. Download the repository as a ZIP archive
2. In WordPress, open **Plugins > Add New Plugin > Upload Plugin**
3. Upload the ZIP and activate **Cosplay Event Attendees Manager**
4. Open **Event Attendees** in the WordPress administration menu

## Version 0.2.0 functionality

- WordPress plugin activation and deactivation hooks
- Database installation and versioned upgrade routine
- Initial nine-table data model for events, slots, registrations, characters, allocations, proposals and event questions
- Event administration screen
- Create, edit, list and delete events
- Event status management: Draft, Open, Closed and Archived
- Event date and optional registration-window fields
- Registration-window inputs use the WordPress site timezone
- Separate public and administration code components
- Separate CSS and JavaScript assets

Event deletion is blocked when attendance slots or registrations exist. Deactivation does not delete plugin data.

## Not yet implemented

- Attendance-slot administration
- Member registration and amendment
- Character catalogue administration
- Character allocation and capacity enforcement
- Character proposals and image uploads
- Member-facing character directory
- Event-specific question management and responses
- CSV export and email notifications

## Styling approach

The public interface will inherit the active WordPress theme's typography, colours, links, buttons, form controls and tables wherever practical. Plugin CSS will be limited to plugin-specific layout, spacing and responsive behaviour. The administration interface uses native WordPress admin styling.

## Documentation

- [Project context and developer handover](PROJECT_CONTEXT.md)
- [Database design](docs/database-design.md)
- [Changelog](changelog.md)
