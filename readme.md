# Cosplay Event Attendees Manager

**Author:** K2Joom  
**Version:** 0.1.0  
**Status:** Development foundation

## Description

Cosplay Event Attendees Manager is a WordPress plugin being developed to manage Cosplay Allstars event registrations and character allocations.

The plugin is intended to support multiple events, configurable attendance slots, a managed character catalogue, member registrations and administrative reporting.

Version 0.1.0 establishes the installable plugin foundation only. Registration and character-management functionality has not yet been implemented.

## Requirements

- WordPress 6.0 or later
- PHP 7.4 or later

## Installation

1. Place the `cosplay-event-attendees-manager` directory in `wp-content/plugins/`
2. Activate **Cosplay Event Attendees Manager** through the WordPress Plugins screen
3. Open **Event Attendees** in the WordPress administration menu

## Current functionality

- WordPress plugin activation and deactivation hooks
- Version and database-version option initialisation
- Initial administration dashboard
- Separate public and administration code components
- Separate CSS and JavaScript assets
- Theme-aware public stylesheet scaffold

## Not yet implemented

- Event and attendance-slot management
- Member registration and amendment
- Character catalogue and allocation
- Character proposals and image uploads
- Member-facing character directory
- CSV export and email notifications

## Styling approach

The public interface will inherit the active WordPress theme's typography, colours, links, buttons, form controls and tables wherever practical. Plugin CSS will be limited to plugin-specific layout, spacing and responsive behaviour.

## Development documentation

See [PROJECT_CONTEXT.md](PROJECT_CONTEXT.md) for the project handover, requirements, architecture direction, outstanding decisions and development sequence. See [changelog.md](changelog.md) for release history.
