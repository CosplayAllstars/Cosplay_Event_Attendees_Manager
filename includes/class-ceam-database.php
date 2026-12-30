<?php
/**
 * Database schema and installation routines.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Database {

	/**
	 * Install or upgrade plugin tables.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$tables          = self::get_table_names();

		$sql = array();

		// 0.26.0 (Stage 8): events gain event_type and location,
		// shown on the Previous events list (name, type, location,
		// date, notes - the notes are the existing description).
		// dbDelta adds both columns to existing installs.
		// 0.46.0: events gain cover_image_id - the event's cover
		// image, a Media Library attachment chosen on the event
		// edit screen (0 = no cover, and every display then
		// renders exactly as before). dbDelta adds the column
		// to existing installs (schema 1.5.0).
		// 0.49.0: events gain planned_month - for an event whose
		// exact dates are not known yet, the month it is planned
		// for, stored as the first of that month. It is nullable
		// and only ever set while both exact dates are empty, so
		// existing rows need no data change. dbDelta adds it to
		// existing installs (schema 1.6.0).
		// 0.50.0: events gain postcode and
		// show_activities_publicly for the automatic public
		// event page. The postcode is optional and empty by
		// default, and activities stay off the public page
		// until an administrator ticks the box for that event.
		// dbDelta adds both columns to existing installs
		// (schema 1.7.0); no existing event changes meaning.
		// 0.74.0: events gain character_lock - the optional
		// date and time member character choices lock for
		// that event. NULL is the normal state and means
		// the registration closing time; with no closing
		// time either there is no member character lock
		// beyond the event status and window rules.
		// dbDelta adds the nullable column to existing
		// installs (schema 1.11.0), so every existing
		// event keeps its present meaning and no row is
		// rewritten.
		$sql[] = "CREATE TABLE {$tables['events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(200) NOT NULL,
			slug varchar(200) NOT NULL,
			description longtext NULL,
			event_type varchar(100) NOT NULL DEFAULT '',
			location varchar(200) NOT NULL DEFAULT '',
			postcode varchar(20) NOT NULL DEFAULT '',
			show_activities_publicly tinyint(1) NOT NULL DEFAULT 0,
			character_cards_enabled tinyint(1) NOT NULL DEFAULT 0,
			cover_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			start_date date NULL,
			end_date date NULL,
			planned_month date NULL,
			registration_open datetime NULL,
			registration_close datetime NULL,
			character_lock datetime NULL,
			status varchar(20) NOT NULL DEFAULT 'draft',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY status (status),
			KEY event_dates (start_date,end_date)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['slots']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			slot_name varchar(200) NOT NULL,
			slot_date date NOT NULL,
			activity varchar(200) NULL,
			start_time time NULL,
			end_time time NULL,
			sort_order int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event_id (event_id),
			KEY slot_date (slot_date),
			KEY event_slot_order (event_id,sort_order)
		) $charset_collate;";

		// 0.41.0: registrations gain attendee_role - whether
		// the member attends as a character ('character', the
		// default, and what every existing row means) or as
		// staff ('staff': spotter, photographer or event
		// team). A staff registration holds no character
		// allocations. dbDelta adds the column to existing
		// installs on upgrade (schema 1.2.0); no existing
		// data changes.
		$sql[] = "CREATE TABLE {$tables['registrations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			status varchar(30) NOT NULL DEFAULT 'confirmed',
			attendee_role varchar(20) NOT NULL DEFAULT 'character',
			member_notes text NULL,
			admin_notes text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_member (event_id,user_id),
			KEY user_id (user_id),
			KEY status (status)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['registration_slots']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			registration_id bigint(20) unsigned NOT NULL,
			slot_id bigint(20) unsigned NOT NULL,
			status varchar(30) NOT NULL DEFAULT 'attending',
			costume_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY registration_slot (registration_id,slot_id),
			KEY slot_id (slot_id),
			KEY status (status)
		) $charset_collate;";

		// 0.28.0: characters gain the Reserved flag and its
		// assigned member (reserved_user_id, 0 = nobody assigned).
		// A reserved character can only be claimed or registered
		// with by its assigned member; everyone else sees it
		// labelled Reserved. dbDelta adds both columns to
		// existing installs on upgrade (schema 0.9.0); no
		// existing data changes.
		// 0.88.0: characters gain search_aliases (schema
		// 1.17.0) - the other names a character is searched
		// by (civilian names, nicknames, old spellings), one
		// plain text field edited in the catalogue and carried
		// by the catalogue CSV. Aliases are searched, never
		// listed as characters of their own. dbDelta adds the
		// column to existing installs on upgrade; every
		// existing row simply has no aliases until an
		// administrator adds some.
		$sql[] = "CREATE TABLE {$tables['characters']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			character_name varchar(200) NOT NULL,
			franchise varchar(200) NOT NULL DEFAULT '',
			search_aliases text NULL,
			description longtext NULL,
			image_attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			allocation_type varchar(20) NOT NULL DEFAULT 'single',
			allocation_limit int(11) unsigned NOT NULL DEFAULT 1,
			is_wanted tinyint(1) NOT NULL DEFAULT 0,
			is_reserved tinyint(1) NOT NULL DEFAULT 0,
			reserved_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			admin_notes text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY character_name (character_name),
			KEY franchise (franchise),
			KEY status (status),
			KEY is_wanted (is_wanted),
			KEY reserved_user_id (reserved_user_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['allocations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slot_id bigint(20) unsigned NOT NULL,
			character_id bigint(20) unsigned NOT NULL,
			registration_slot_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY registration_slot (registration_slot_id),
			KEY slot_character (slot_id,character_id),
			KEY character_id (character_id),
			KEY user_id (user_id),
			KEY status (status)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['daily_allocations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			registration_id bigint(20) unsigned NOT NULL,
			event_id bigint(20) unsigned NOT NULL,
			allocation_date date NOT NULL,
			character_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY registration_date (registration_id,allocation_date),
			KEY event_date_character (event_id,allocation_date,character_id),
			KEY character_date (character_id,allocation_date),
			KEY user_id (user_id),
			KEY status (status)
		) $charset_collate;";

		// 0.24.0 (Stage 7, Q4): proposals gain a reference_links
		// column - the reference URLs a member can attach to a
		// character proposal, one per line. The image column
		// (image_attachment_id) already existed and is finally
		// written by the proposal form in this release. dbDelta
		// adds the new column to existing installs on upgrade.
		$sql[] = "CREATE TABLE {$tables['proposals']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			proposed_by bigint(20) unsigned NOT NULL,
			character_name varchar(200) NOT NULL,
			franchise varchar(200) NOT NULL DEFAULT '',
			description longtext NULL,
			image_attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			reference_links text NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			approved_character_id bigint(20) unsigned NOT NULL DEFAULT 0,
			admin_notes text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY proposed_by (proposed_by),
			KEY status (status),
			KEY character_name (character_name)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['slot_character_rules']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slot_id bigint(20) unsigned NOT NULL,
			character_id bigint(20) unsigned NOT NULL,
			allocation_type varchar(20) NOT NULL DEFAULT 'inherit',
			allocation_limit int(11) unsigned NULL DEFAULT NULL,
			is_wanted tinyint(1) NULL DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slot_character (slot_id,character_id),
			KEY character_id (character_id),
			KEY status (status)
		) $charset_collate;";

		// 0.36.0: member_characters gain the member's own
		// version of a character - personal_name, personal_bio
		// and personal_image_id. All three are optional: a NULL
		// name or bio and a 0 image id mean "no personal
		// version", and every display falls back to the master
		// catalogue row's current values at render time (the
		// master's values are never copied into these columns).
		// dbDelta adds the columns to existing installs on
		// upgrade (schema 1.0.0); existing rows simply have no
		// personalisation.
		$sql[] = "CREATE TABLE {$tables['member_characters']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			character_id bigint(20) unsigned NOT NULL,
			personal_name varchar(200) NULL,
			personal_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			personal_bio text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY member_character (user_id,character_id),
			KEY character_id (character_id)
		) $charset_collate;";

		// 0.37.0: the cosplay groups directory. ceam_groups
		// holds the group records (approved groups are public;
		// member suggestions land as pending, and a rejection
		// archives the record with the 'rejected' status, as a
		// rejected proposal is kept). ceam_member_groups links
		// members to the groups they belong to, mirroring
		// ceam_member_characters. Both tables are new, so there
		// is no data to migrate (schema 1.1.0).
		$sql[] = "CREATE TABLE {$tables['groups']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			group_name varchar(200) NOT NULL,
			description text NULL,
			location varchar(200) NOT NULL DEFAULT '',
			website_url varchar(255) NOT NULL DEFAULT '',
			facebook_url varchar(255) NOT NULL DEFAULT '',
			instagram_url varchar(255) NOT NULL DEFAULT '',
			logo_attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			submitted_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY group_name (group_name),
			KEY status (status),
			KEY submitted_by (submitted_by)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['member_groups']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			group_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY member_group (user_id,group_id),
			KEY group_id (group_id)
		) $charset_collate;";

		// 0.43.0: members' interest votes on unplanned
		// events - one row per member per event ("I would
		// come to this"), cast from the month view's Dates
		// to be confirmed box. The unique key makes a
		// duplicate vote impossible, and withdrawing
		// deletes the member's own row. A new table, so
		// there is no data to migrate (schema 1.3.0).
		$sql[] = "CREATE TABLE {$tables['event_votes']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_user (event_id,user_id),
			KEY user_id (user_id)
		) $charset_collate;";

		// 0.44.0: files attached to an event (information
		// packs, site plans and the like). ceam_event_files
		// holds one row per file: the media library
		// attachment it points at, its display title and the
		// all_members flag - a file is available only to
		// members registered for its event unless the flag
		// opens it to all members. ceam_event_file_views is
		// the view log: one row per member per delivery of a
		// file, written by the download endpoint before the
		// file is streamed. Both tables are new, so there is
		// no data to migrate (schema 1.4.0).
		$sql[] = "CREATE TABLE {$tables['event_files']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			attachment_id bigint(20) unsigned NOT NULL,
			title varchar(200) NOT NULL DEFAULT '',
			all_members tinyint(1) NOT NULL DEFAULT 0,
			uploaded_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event_id (event_id),
			KEY attachment_id (attachment_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['event_file_views']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			file_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			viewed_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY file_id (file_id),
			KEY user_id (user_id)
		) $charset_collate;";

		// 0.46.0: the event photo gallery. One row per photo
		// in an event's gallery: the Media Library attachment
		// it points at, who submitted it (the credit every
		// display carries) and its status - 'approved' photos
		// show on the public events list; a member's
		// submission lands as 'pending' until an administrator
		// approves it, while an administrator's own additions
		// are approved at once. The photo itself stays in the
		// Media Library, as every attachment in this plugin
		// does. A new table, so there is no data to migrate
		// (schema 1.5.0).
		// 0.80.0: the gallery gains sort_order, the one manual
		// order for an event's photos, pending and approved
		// together, so approving a photo never moves it and
		// the approved photos keep their relative places in
		// public. dbDelta adds the column at 0, then
		// backfill_event_gallery_sort_order() below numbers
		// every event 1..N in the created_at, id order the
		// gallery always showed, before the new schema is
		// stamped (schema 1.15.0). submitted_by 0 now also
		// means an administrator chose no credit; in public
		// 0 shows no credit line either way.
		// 0.80.1: the gallery gains credit_in_image (schema
		// 1.16.0), a separate flag for the public words
		// Photographer credited in image. It is not a fake
		// WordPress user and it is not no credit: a generic
		// credit stores submitted_by 0 with this flag at 1,
		// while no credit and a chosen user both store 0
		// here. dbDelta adds the flag at 0, so every existing
		// row keeps its photo, credit, status, order and
		// created time exactly, and install() checks the
		// column really landed before stamping the schema.
		$sql[] = "CREATE TABLE {$tables['event_gallery']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			attachment_id bigint(20) unsigned NOT NULL,
			submitted_by bigint(20) unsigned NOT NULL DEFAULT 0,
			credit_in_image tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'approved',
			sort_order int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event_id (event_id),
			KEY attachment_id (attachment_id),
			KEY status (status),
			KEY event_gallery_order (event_id,sort_order)
		) $charset_collate;";

		// 0.50.0: custom event information. The fields table
		// holds the administrator's own field definitions, shared
		// by every event (nothing is seeded: a site that defines
		// no fields simply shows no Event information section).
		// Each definition carries its type, the access level a
		// new value starts with, its place in the one manual
		// order (inactive fields keep a place) and whether it is
		// active. The values table holds at most one value per
		// event and field, with the access level chosen for that
		// event, so the same field can be public on one event and
		// registered-only on another. A blank value is no row at
		// all. Both tables are new, so there is no data to
		// migrate (schema 1.7.0).
		$sql[] = "CREATE TABLE {$tables['event_info_fields']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			label varchar(200) NOT NULL,
			field_type varchar(20) NOT NULL DEFAULT 'text',
			default_access varchar(20) NOT NULL DEFAULT 'members',
			sort_order int(11) NOT NULL DEFAULT 0,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY field_order (sort_order),
			KEY is_active (is_active)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['event_info_values']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			field_id bigint(20) unsigned NOT NULL,
			field_value longtext NULL,
			access_level varchar(20) NOT NULL DEFAULT 'members',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_field (event_id,field_id),
			KEY field_id (field_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['event_fields']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			field_label varchar(200) NOT NULL,
			field_key varchar(100) NOT NULL,
			field_type varchar(30) NOT NULL DEFAULT 'text',
			field_options longtext NULL,
			is_required tinyint(1) NOT NULL DEFAULT 0,
			sort_order int(11) NOT NULL DEFAULT 0,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event_id (event_id),
			KEY event_field_order (event_id,sort_order)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['field_responses']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			registration_id bigint(20) unsigned NOT NULL,
			event_field_id bigint(20) unsigned NOT NULL,
			response_value longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY registration_field (registration_id,event_field_id),
			KEY event_field_id (event_field_id)
		) $charset_collate;";

		// 0.23.0 (Stage 6): the sent-mail log. Every email the
		// plugin sends through CEAM_Mail is recorded here - what
		// was sent, to whom, when, and whether wp_mail() reported
		// success - so delivery problems can be checked and old
		// rows purged by hand from the Mail log screen. Nothing
		// expires automatically.
		$sql[] = "CREATE TABLE {$tables['mail_log']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sent_at datetime NOT NULL,
			email_type varchar(50) NOT NULL DEFAULT '',
			recipient_email varchar(100) NOT NULL DEFAULT '',
			recipient_user_id bigint(20) unsigned NULL DEFAULT NULL,
			subject varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'sent',
			details text NULL,
			PRIMARY KEY  (id),
			KEY email_type (email_type),
			KEY status (status),
			KEY sent_at (sent_at)
		) $charset_collate;";

		// 0.26.0 (Stage 8): imported historical participation.
		// One row per person, per character, per year, linked to
		// that year's archived historical event. A row may match
		// a WordPress user (user_id set, matched by email at
		// import) or be a text-only archive entry for someone
		// with no account (user_id 0 - Simon's Q4). The email,
		// phone and social handle columns are administrator-only
		// record data: nothing member-facing or public ever reads
		// them. dedupe_key makes re-running the import update
		// the existing entry instead of duplicating it.
		$sql[] = "CREATE TABLE {$tables['history']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			entry_year int(11) NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			person_name varchar(200) NOT NULL DEFAULT '',
			email varchar(100) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			facebook varchar(200) NOT NULL DEFAULT '',
			instagram varchar(200) NOT NULL DEFAULT '',
			tiktok varchar(200) NOT NULL DEFAULT '',
			character_id bigint(20) unsigned NOT NULL DEFAULT 0,
			character_name varchar(200) NOT NULL DEFAULT '',
			character_franchise varchar(200) NOT NULL DEFAULT '',
			character_picture text NULL,
			character_bio text NULL,
			registration_notes text NULL,
			dedupe_key varchar(32) NOT NULL DEFAULT '',
			source varchar(50) NOT NULL DEFAULT 'merged_csv',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY dedupe_key (dedupe_key),
			KEY event_id (event_id),
			KEY user_id (user_id),
			KEY entry_year (entry_year)
		) $charset_collate;";

		// 0.52.0: character cards, off per event by default.
		// Active rows are reconciled from confirmed daily
		// allocations; changed or withdrawn cards stay as
		// superseded history and leave every active export.
		// Files are unguessable PNGs in protected storage,
		// never Media Library attachments (schema 1.8.0).
		$sql[] = "CREATE TABLE {$tables['character_cards']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			registration_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			character_id bigint(20) unsigned NOT NULL,
			card_id varchar(20) NOT NULL,
			day_key varchar(20) NOT NULL,
			allocation_dates varchar(50) NOT NULL DEFAULT '',
			source_attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			readiness varchar(20) NOT NULL DEFAULT 'missing',
			warning text NULL,
			fingerprint varchar(64) NOT NULL DEFAULT '',
			generated_fingerprint varchar(64) NOT NULL DEFAULT '',
			file_name varchar(100) NOT NULL DEFAULT '',
			focal_x int(11) NOT NULL DEFAULT 50,
			focal_y int(11) NOT NULL DEFAULT 35,
			zoom int(11) NOT NULL DEFAULT 100,
			generated_at datetime NULL,
			superseded_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event_status (event_id,status),
			KEY registration_id (registration_id),
			KEY user_id (user_id)
		) $charset_collate;";

		// 0.75.0: enquiries gain pending_contact_email
		// (schema 1.12.0), empty for every existing row.
		// The Release B thread needs no other schema: the
		// messages visibility and token purpose columns
		// below were built with room for it in 0.54.0.
		// 0.54.0: event appearance enquiries (schema
		// 1.9.0). An enquiry is not an event and an
		// organiser is not a member: private organiser and
		// venue records, the enquiry snapshot itself,
		// internal notes (the messages table also has room
		// for a later shared thread), hashed verification
		// tokens and an append-only activity record. All
		// six tables are new and additive, with no foreign
		// keys, as everywhere else in CEAM. Reportable
		// fields are real columns, never JSON. The
		// converted event and the public submission key
		// are nullable unique columns: NULL means none,
		// and MySQL lets any number of rows hold NULL in a
		// unique key while refusing a second real value.
		$sql[] = "CREATE TABLE {$tables['enquiry_organisers']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			organisation_name varchar(200) NOT NULL DEFAULT '',
			organisation_type varchar(50) NOT NULL DEFAULT '',
			website_url varchar(255) NOT NULL DEFAULT '',
			normalised_name varchar(200) NOT NULL DEFAULT '',
			normalised_domain varchar(200) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			merged_into_id bigint(20) unsigned NOT NULL DEFAULT 0,
			admin_notes text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY normalised_name (normalised_name),
			KEY normalised_domain (normalised_domain),
			KEY status (status),
			KEY merged_into_id (merged_into_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['enquiry_venues']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			venue_name varchar(200) NOT NULL DEFAULT '',
			private_address text NULL,
			town varchar(100) NOT NULL DEFAULT '',
			postcode varchar(20) NOT NULL DEFAULT '',
			normalised_postcode varchar(20) NOT NULL DEFAULT '',
			normalised_name varchar(200) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			merged_into_id bigint(20) unsigned NOT NULL DEFAULT 0,
			admin_notes text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY postcode_name (normalised_postcode,normalised_name),
			KEY normalised_name (normalised_name),
			KEY town (town),
			KEY status (status)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['enquiries']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			reference varchar(30) NOT NULL,
			submission_key varchar(64) NULL DEFAULT NULL,
			source varchar(30) NOT NULL DEFAULT 'public_form',
			source_detail varchar(200) NOT NULL DEFAULT '',
			status varchar(30) NOT NULL DEFAULT 'new',
			organiser_id bigint(20) unsigned NOT NULL DEFAULT 0,
			venue_id bigint(20) unsigned NOT NULL DEFAULT 0,
			contact_name varchar(200) NOT NULL DEFAULT '',
			contact_role varchar(100) NOT NULL DEFAULT '',
			contact_email varchar(100) NOT NULL DEFAULT '',
			pending_contact_email varchar(100) NOT NULL DEFAULT '',
			contact_phone varchar(50) NOT NULL DEFAULT '',
			preferred_contact varchar(30) NOT NULL DEFAULT '',
			organisation_name varchar(200) NOT NULL DEFAULT '',
			organisation_type varchar(50) NOT NULL DEFAULT '',
			website_url varchar(255) NOT NULL DEFAULT '',
			event_title varchar(200) NOT NULL DEFAULT '',
			event_type varchar(50) NOT NULL DEFAULT '',
			event_description text NULL,
			request_details text NULL,
			date_mode varchar(30) NOT NULL DEFAULT 'undecided',
			start_date date NULL,
			end_date date NULL,
			planned_month date NULL,
			date_notes text NULL,
			times_text varchar(200) NOT NULL DEFAULT '',
			venue_name varchar(200) NOT NULL DEFAULT '',
			venue_town varchar(100) NOT NULL DEFAULT '',
			venue_postcode varchar(20) NOT NULL DEFAULT '',
			venue_confirmed tinyint(1) NOT NULL DEFAULT 0,
			attendance_band varchar(30) NOT NULL DEFAULT '',
			attendance_estimate int(11) unsigned NOT NULL DEFAULT 0,
			indoor_outdoor varchar(30) NOT NULL DEFAULT '',
			volunteers_hoped varchar(100) NOT NULL DEFAULT '',
			characters_requested text NULL,
			activities_requested text NULL,
			charity_name varchar(200) NOT NULL DEFAULT '',
			charity_number varchar(50) NOT NULL DEFAULT '',
			facilities_notes text NULL,
			access_notes text NULL,
			expenses_notes text NULL,
			safeguarding_notes text NULL,
			responsible_adults tinyint(1) NOT NULL DEFAULT 0,
			answer_by date NULL,
			heard_from varchar(100) NOT NULL DEFAULT '',
			additional_info text NULL,
			member_summary text NULL,
			member_location varchar(200) NOT NULL DEFAULT '',
			assigned_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			next_action varchar(200) NOT NULL DEFAULT '',
			next_action_date date NULL,
			reply_by date NULL,
			checklist_notes text NULL,
			decline_reason varchar(50) NOT NULL DEFAULT '',
			decision_notes text NULL,
			decision_by bigint(20) unsigned NOT NULL DEFAULT 0,
			decision_at datetime NULL,
			converted_event_id bigint(20) unsigned NULL DEFAULT NULL,
			converted_by bigint(20) unsigned NOT NULL DEFAULT 0,
			converted_at datetime NULL,
			vote_mail_sent_at datetime NULL,
			vote_mail_count int(11) unsigned NOT NULL DEFAULT 0,
			vote_mail_by bigint(20) unsigned NOT NULL DEFAULT 0,
			email_verified_at datetime NULL,
			privacy_notice_version varchar(50) NOT NULL DEFAULT '',
			marketing_consent_at datetime NULL,
			ip_hash varchar(64) NOT NULL DEFAULT '',
			user_agent_hash varchar(64) NOT NULL DEFAULT '',
			duplicate_of_id bigint(20) unsigned NOT NULL DEFAULT 0,
			is_possible_duplicate tinyint(1) NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			original_received_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			last_activity_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY reference (reference),
			UNIQUE KEY submission_key (submission_key),
			UNIQUE KEY converted_event_id (converted_event_id),
			KEY status_activity (status,last_activity_at),
			KEY status_start (status,start_date),
			KEY organiser_id (organiser_id),
			KEY venue_id (venue_id),
			KEY contact_email (contact_email),
			KEY assigned_user_id (assigned_user_id),
			KEY planned_month (planned_month),
			KEY source (source),
			KEY ip_hash (ip_hash)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['enquiry_messages']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			enquiry_id bigint(20) unsigned NOT NULL,
			message_type varchar(30) NOT NULL DEFAULT 'note',
			visibility varchar(20) NOT NULL DEFAULT 'internal',
			author_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			author_name varchar(200) NOT NULL DEFAULT '',
			body text NULL,
			email_status varchar(20) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY enquiry_created (enquiry_id,created_at),
			KEY enquiry_visibility (enquiry_id,visibility)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['enquiry_tokens']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			enquiry_id bigint(20) unsigned NOT NULL,
			purpose varchar(20) NOT NULL DEFAULT 'verify',
			token_hash varchar(64) NOT NULL,
			expires_at datetime NOT NULL,
			used_at datetime NULL,
			last_used_at datetime NULL,
			revoked_at datetime NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY enquiry_purpose (enquiry_id,purpose)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['enquiry_activity']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			enquiry_id bigint(20) unsigned NOT NULL,
			activity_type varchar(50) NOT NULL DEFAULT '',
			actor_type varchar(20) NOT NULL DEFAULT 'admin',
			actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			from_status varchar(30) NOT NULL DEFAULT '',
			to_status varchar(30) NOT NULL DEFAULT '',
			event_id bigint(20) unsigned NOT NULL DEFAULT 0,
			details text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY enquiry_created (enquiry_id,created_at),
			KEY activity_type (activity_type)
		) $charset_collate;";

		// 0.69.0: the privacy light dashboard visit counter
		// (schema 1.10.0). One row per dashboard per day,
		// holding a dashboard key, a date in the site timezone
		// and a count, and nothing else: no cookie, no IP
		// address, no user agent, no referrer, no user ID, no
		// session and no row per visit. The dashboard and the
		// date are the primary key together, so a second row
		// for the same day is impossible and one atomic insert
		// can start the day or add to it. A new table, so there
		// is no data to migrate and no existing row is touched.
		$sql[] = "CREATE TABLE {$tables['dashboard_visits']} (
			dashboard_key varchar(32) NOT NULL,
			visit_date date NOT NULL,
			visit_count bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (dashboard_key,visit_date),
			KEY visit_date (visit_date)
		) $charset_collate;";

		// 0.93.0: member profile view counters (schema
		// 1.18.0). One row per member per period, holding a
		// count and nothing else: no cookie, no IP address,
		// no visitor identity and no row per view, exactly
		// as the dashboard visits table above. A period is
		// a day (YYYY-MM-DD) while it is recent and a month
		// (YYYY-MM) once the daily rollup has folded it, so
		// the column is varchar(10) and the member and
		// period together are the primary key, letting one
		// atomic insert start a period or add to it. A new
		// table, so there is no data to migrate and no
		// existing row is touched. Like dashboard_visits it
		// is deliberately not one of the tables the upgrade
		// refuses to finish without (see the check below):
		// it holds counts only, and a counter must never
		// take the site down with it.
		$sql[] = "CREATE TABLE {$tables['profile_views']} (
			user_id bigint(20) unsigned NOT NULL,
			period varchar(10) NOT NULL,
			view_count bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (user_id,period),
			KEY period (period)
		) $charset_collate;";

		// 0.76.0: member history queries (schema 1.13.0).
		// Two new additive tables and no change to history,
		// events or registrations. A query is private to its
		// member and administrators, carries no attachment and
		// changes no profile by itself. open_key is the
		// duplicate key while a query is open and NULL once it
		// closes: MySQL lets any number of closed rows hold
		// NULL in the unique key while refusing a second open
		// query of the same shape for one member. The log is
		// append-only in code, one row per submission, member
		// follow-up and administrator decision, with the actor
		// and time; its note is member-facing by design, so
		// there is no internal note column to leak.
		$sql[] = "CREATE TABLE {$tables['history_queries']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			query_type varchar(30) NOT NULL DEFAULT 'other',
			query_year int(11) NOT NULL DEFAULT 0,
			event_id bigint(20) unsigned NOT NULL DEFAULT 0,
			character_name varchar(200) NOT NULL DEFAULT '',
			message text NULL,
			status varchar(20) NOT NULL DEFAULT 'received',
			open_key varchar(64) NULL DEFAULT NULL,
			closed_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_open (user_id,open_key),
			KEY user_created (user_id,created_at),
			KEY status_updated (status,updated_at),
			KEY event_id (event_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['history_query_log']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			query_id bigint(20) unsigned NOT NULL,
			action varchar(30) NOT NULL DEFAULT '',
			actor_type varchar(20) NOT NULL DEFAULT 'member',
			actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			from_status varchar(20) NOT NULL DEFAULT '',
			to_status varchar(20) NOT NULL DEFAULT '',
			history_entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_id bigint(20) unsigned NOT NULL DEFAULT 0,
			note text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY query_created (query_id,created_at),
			KEY action (action)
		) $charset_collate;";


		// 0.78.0: the bulk mail queue (schema 1.14.0). Two
		// additive tables; the mail log keeps its shape and no
		// existing row is rewritten. A campaign is one bulk
		// send an administrator or a bulk trigger started,
		// and a queue row is one recipient of it, with the
		// subject and body as rendered when it was queued.
		// The unique campaign and recipient key means one
		// recipient can never be queued twice in one
		// campaign. Installing creates both tables empty and
		// sends nothing.
		$sql[] = "CREATE TABLE {$tables['mail_campaigns']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email_type varchar(50) NOT NULL DEFAULT '',
			label varchar(200) NOT NULL DEFAULT '',
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY email_type (email_type)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['mail_queue']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL,
			recipient_key varchar(80) NOT NULL DEFAULT '',
			recipient_email varchar(100) NOT NULL DEFAULT '',
			recipient_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			subject varchar(255) NOT NULL DEFAULT '',
			body longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'queued',
			details text NULL,
			claimed_at datetime NULL,
			finished_at datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY campaign_recipient (campaign_id,recipient_key),
			KEY status_id (status,id),
			KEY campaign_status (campaign_id,status),
			KEY recipient_user_id (recipient_user_id)
		) $charset_collate;";

		// 0.95.0: the Comic Con Calendar (schema 1.19.0).
		// Three new additive tables and no change to any
		// existing table or row. An organiser is one record
		// reused across years (name, website, logo); an
		// event is one edition in one year, pointing at its
		// organiser, so next year's edition is a new row
		// against the same organiser and the archive builds
		// itself. Attendance is one row per member per
		// event, the pair unique, so a member's tick can
		// never double up. These tables hold the group's
		// own maintained dataset, so unlike the counters
		// they are not exempted from the missing tables
		// check below: if one cannot be created the upgrade
		// must not stamp the new schema.
		$sql[] = "CREATE TABLE {$tables['con_organisers']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(200) NOT NULL,
			website_url varchar(255) NOT NULL DEFAULT '',
			logo_id bigint(20) unsigned NOT NULL DEFAULT 0,
			notes text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY name (name)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['con_events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			organiser_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(200) NOT NULL,
			type varchar(30) NOT NULL DEFAULT 'comic-con',
			start_date date NULL,
			end_date date NULL,
			venue varchar(200) NOT NULL DEFAULT '',
			town varchar(120) NOT NULL DEFAULT '',
			region varchar(40) NOT NULL DEFAULT '',
			postcode varchar(20) NOT NULL DEFAULT '',
			lat decimal(10,7) NULL,
			lng decimal(10,7) NULL,
			website_url varchar(255) NOT NULL DEFAULT '',
			booking_url varchar(255) NOT NULL DEFAULT '',
			ticket_from decimal(8,2) NULL,
			ticket_note varchar(500) NOT NULL DEFAULT '',
			image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			description text NULL,
			exhibitor_url varchar(255) NOT NULL DEFAULT '',
			is_ours tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			source_url varchar(255) NOT NULL DEFAULT '',
			last_checked date NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY organiser_id (organiser_id),
			KEY status (status),
			KEY event_dates (start_date,end_date),
			KEY type (type)
		) $charset_collate;";

		// 0.97.0: public event submissions for the Comic
		// Con Calendar. A submission is a suggestion from
		// a visitor, never a listing: it waits in the
		// submissions queue until an administrator
		// approves it, which creates a Pending calendar
		// event for the usual checks. The submitter's
		// name and email live only on this row, are never
		// published, and go away when the row is deleted.
		$sql[] = "CREATE TABLE {$tables['con_submissions']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(200) NOT NULL,
			type varchar(30) NOT NULL DEFAULT 'comic-con',
			start_date date NULL,
			end_date date NULL,
			venue varchar(200) NOT NULL DEFAULT '',
			town varchar(120) NOT NULL DEFAULT '',
			region varchar(40) NOT NULL DEFAULT '',
			postcode varchar(20) NOT NULL DEFAULT '',
			organiser_name varchar(200) NOT NULL DEFAULT '',
			website_url varchar(255) NOT NULL DEFAULT '',
			booking_url varchar(255) NOT NULL DEFAULT '',
			ticket_from decimal(8,2) NULL,
			ticket_note varchar(500) NOT NULL DEFAULT '',
			description text NULL,
			submitter_name varchar(120) NOT NULL DEFAULT '',
			submitter_email varchar(190) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'new',
			created_event_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ip_hash varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			reviewed_at datetime NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY created_at (created_at)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['con_attendance']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_user (event_id,user_id),
			KEY user_id (user_id)
		) $charset_collate;";

		// 0.99.0: the Maker Resource Directory. Seven
		// tables: the admin managed taxonomy (categories
		// and subcategories), the organisations resources
		// belong to, the resources themselves, the offers
		// that say where a resource can be got (never with
		// any price column, by design), member
		// recommendations, and public submissions waiting
		// for review. Archive is a status on the resource,
		// never a deletion.
		$sql[] = "CREATE TABLE {$tables['dir_categories']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(120) NOT NULL,
			sort int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY sort (sort)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['dir_subcategories']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			category_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(120) NOT NULL,
			sort int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY category_id (category_id),
			KEY sort (sort)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['dir_organisations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(200) NOT NULL,
			role varchar(120) NOT NULL DEFAULT '',
			website_url varchar(255) NOT NULL DEFAULT '',
			region varchar(120) NOT NULL DEFAULT '',
			scope text NULL,
			verification_status varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY name (name)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['dir_resources']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(200) NOT NULL,
			type varchar(40) NOT NULL DEFAULT 'Reference',
			category_id bigint(20) unsigned NOT NULL DEFAULT 0,
			subcategory_id bigint(20) unsigned NOT NULL DEFAULT 0,
			description text NULL,
			manufacturer varchar(200) NOT NULL DEFAULT '',
			model varchar(200) NOT NULL DEFAULT '',
			mpn varchar(120) NOT NULL DEFAULT '',
			url varchar(255) NOT NULL DEFAULT '',
			datasheet_url varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'draft',
			primary_organisation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			last_verified date NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY category_id (category_id),
			KEY subcategory_id (subcategory_id),
			KEY primary_organisation_id (primary_organisation_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['dir_offers']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
			organisation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			offer_url varchar(255) NOT NULL DEFAULT '',
			supplier_part_number varchar(120) NOT NULL DEFAULT '',
			pack_quantity varchar(60) NOT NULL DEFAULT '',
			minimum_order_quantity varchar(60) NOT NULL DEFAULT '',
			offer_status varchar(20) NOT NULL DEFAULT 'active',
			last_verified date NULL,
			notes text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY resource_id (resource_id),
			KEY organisation_id (organisation_id),
			KEY offer_status (offer_status)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['dir_recommendations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			resource_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY resource_user (resource_id,user_id),
			KEY user_id (user_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$tables['dir_submissions']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(200) NOT NULL,
			type varchar(40) NOT NULL DEFAULT 'Reference',
			category_name varchar(120) NOT NULL DEFAULT '',
			subcategory_name varchar(120) NOT NULL DEFAULT '',
			description text NULL,
			url varchar(255) NOT NULL DEFAULT '',
			organisation_name varchar(200) NOT NULL DEFAULT '',
			submitter_name varchar(120) NOT NULL DEFAULT '',
			submitter_email varchar(190) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'new',
			created_resource_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ip_hash varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			reviewed_at datetime NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY created_at (created_at)
		) $charset_collate;";

		// 0.103.0: profile cards (schema 1.22.0). A member's
		// collected cards, golden 100% profile card first:
		// one row per issued card, its PNG in protected
		// storage under an unguessable name (the event
		// cards' rule), archived rows kept as history and
		// never served. Issued date is a real date column
		// because the collection orders newest first by it.
		// 0.104.0 (schema 1.23.0): the golden rollout adds
		// the lifecycle columns - reached_date (the date
		// the member first reached 100 percent, which
		// becomes the issued date on approval), snapshot
		// (a hash of the profile image and headline
		// character the live card was generated from, so
		// the sweep can spot a change) and generated_at.
		// Status carries the lifecycle: pending (flagged,
		// no file yet), generated (waiting for approval),
		// active (released) and archived.
		$sql[] = "CREATE TABLE {$tables['profile_cards']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			card_key varchar(40) NOT NULL DEFAULT '',
			card_code varchar(20) NOT NULL DEFAULT '',
			title varchar(120) NOT NULL DEFAULT '',
			issued_date date NULL,
			reached_date date NULL,
			snapshot varchar(64) NOT NULL DEFAULT '',
			generated_at datetime NULL,
			file_name varchar(100) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY status (status)
		) $charset_collate;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		$missing_tables = array();

		foreach ( $tables as $table_key => $table_name ) {
			// 0.69.0: the visit counter table is deliberately
			// not one of the tables the upgrade refuses to
			// finish without. Every other table holds the
			// group's records, so a missing one must stop the
			// new schema being stamped. This one holds counts
			// only, and a counter must never take the site or
			// the dashboards down with it: counting quietly
			// does nothing while it is missing, and the Reports
			// screen retries the install once and says so
			// plainly if it is still not there.
			// 0.93.0: the profile view counters table is in
			// the same position, for the same reason.
			if ( in_array( $table_key, array( 'dashboard_visits', 'profile_views' ), true ) ) {
				continue;
			}
			$found = $wpdb->get_var(
				$wpdb->prepare(
					'SHOW TABLES LIKE %s',
					$wpdb->esc_like( $table_name )
				)
			);

			if ( $found !== $table_name ) {
				$missing_tables[] = $table_name;
			}
		}

		if ( ! empty( $missing_tables ) ) {
			update_option(
				'ceam_db_error',
				CEAM_Faults::tag(
					'CEAM-GEN-004',
					sprintf(
						/* translators: %s: comma-separated list of missing database tables. */
						__( 'The following plugin tables could not be created: %s', 'cosplay-event-attendees-manager' ),
						implode( ', ', $missing_tables )
					)
				)
			);
			return;
		}

		// 0.50.0: the automatic public event page is addressed
		// by the event slug, so any event still carrying an
		// empty slug (the column is unique, so there can be at
		// most one, but the routine does not rely on that) is
		// given a unique one here, once the tables above are
		// verified and before the new schema version is
		// stamped. A failure leaves the old version stamped,
		// so the next load tries the upgrade again rather than
		// running on half of it.
		if ( ! self::backfill_event_slugs( $tables['events'] ) ) {
			update_option(
				'ceam_db_error',
				CEAM_Faults::tag( 'CEAM-GEN-005', __( 'An event with no web address (slug) could not be given one, so the database upgrade was not finished. Check the error log and reload.', 'cosplay-event-attendees-manager' ) )
			);
			return;
		}

		// 0.80.0: number the event gallery's new manual
		// order (schema 1.15.0), once the tables above are
		// verified and before the new schema version is
		// stamped. A failure leaves the old version stamped,
		// so the next load tries the upgrade again rather
		// than running on half of it, as with the slugs above.
		if ( ! self::backfill_event_gallery_sort_order( $tables['event_gallery'] ) ) {
			update_option(
				'ceam_db_error',
				CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The event gallery photo order could not be set up, so the database upgrade was not finished. Check the error log and reload.', 'cosplay-event-attendees-manager' ) )
			);
			return;
		}

		// 0.80.1: check the generic photo credit flag
		// (schema 1.16.0) before the new schema version is
		// stamped. dbDelta adds it at 0 and there is no row
		// to rewrite, but dbDelta reporting no error is not
		// proof the ALTER landed. A missing column leaves
		// the old version stamped, so the next load tries
		// the upgrade again rather than running on half of
		// it, as with the gallery order above.
		if ( ! self::event_gallery_credit_column_ready( $tables['event_gallery'] ) ) {
			update_option(
				'ceam_db_error',
				CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The event gallery photo credit could not be set up, so the database upgrade was not finished. Check the error log and reload.', 'cosplay-event-attendees-manager' ) )
			);
			return;
		}

		// 0.88.0: check the character search aliases column
		// (schema 1.17.0) before the new schema version is
		// stamped, in the same way as the gallery credit
		// above. dbDelta adds it empty and there is no row
		// to rewrite, but dbDelta reporting no error is not
		// proof the ALTER landed. A missing column leaves
		// the old version stamped, so the next load tries
		// the upgrade again rather than running on half of
		// it.
		if ( ! self::character_aliases_column_ready( $tables['characters'] ) ) {
			update_option(
				'ceam_db_error',
				CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The character search aliases could not be set up, so the database upgrade was not finished. Check the error log and reload.', 'cosplay-event-attendees-manager' ) )
			);
			return;
		}

		delete_option( 'ceam_db_error' );
		update_option( 'ceam_db_version', CEAM_DB_VERSION );
		update_option( 'ceam_version', CEAM_VERSION );
	}

	/**
	 * Give every event with an empty slug a unique one
	 * (0.50.0).
	 *
	 * The slug comes from the event name, or "event" when the
	 * name leaves nothing usable, with a number added until it
	 * is free. It is cut to fit the varchar(200) column with
	 * room left for that number, so a very long name can never
	 * produce a slug the column would silently shorten into a
	 * duplicate. Slugs already in use are read once and every
	 * slug handed out here joins the set, compared in lower
	 * case because the column's collation may be case
	 * insensitive. An event that already has a slug is never
	 * touched: its public address must not move.
	 *
	 * @param string $events_table Events table name.
	 * @return bool Whether every empty slug was filled.
	 */
	private static function backfill_event_slugs( $events_table ) {
		global $wpdb;

		$empty = $wpdb->get_results( "SELECT id, title FROM {$events_table} WHERE slug = '' ORDER BY id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
		if ( ! $empty ) {
			return true;
		}
		$taken = array();
		foreach ( (array) $wpdb->get_col( "SELECT slug FROM {$events_table} WHERE slug != ''" ) as $slug ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
			$taken[ strtolower( (string) $slug ) ] = true;
		}
		foreach ( $empty as $event ) {
			$base = sanitize_title( (string) $event->title );
			$base = $base ? $base : 'event';
			$slug = rtrim( substr( $base, 0, 200 ), '-' );
			$slug = $slug ? $slug : 'event';
			$suffix = 2;
			while ( isset( $taken[ strtolower( $slug ) ] ) ) {
				$tail = '-' . $suffix;
				$slug = rtrim( substr( $base, 0, 200 - strlen( $tail ) ), '-' ) . $tail;
				++$suffix;
			}
			// The empty slug is in the WHERE as a second guard,
			// so a slug set by anything else in the meantime is
			// left exactly as it is.
			$updated = $wpdb->update( $events_table, array( 'slug' => $slug ), array( 'id' => (int) $event->id, 'slug' => '' ), array( '%s' ), array( '%d', '%s' ) );
			if ( false === $updated ) {
				return false;
			}
			if ( $updated ) {
				$taken[ strtolower( $slug ) ] = true;
			}
		}
		return true;
	}

	/**
	 * Number every event's gallery photos 1..N (0.80.0).
	 *
	 * On the 1.15.0 upgrade dbDelta has just added
	 * sort_order at 0 to every existing row, so ordering
	 * by sort_order, then created_at, then id is exactly
	 * the order the gallery always showed, and the numbers
	 * written here preserve it event by event, pending and
	 * approved together. Rows with no usable number yet
	 * (0 or less) sort after numbered rows, never in front
	 * of them: that is what makes this safe to run again.
	 * install() also runs on reactivation, and a manual
	 * order an administrator has since set must survive
	 * that untouched, so an event already numbered 1..N
	 * in its current order is not rewritten at all, gaps
	 * or repeats are closed without changing the order
	 * anyone saw, and an unnumbered row joins the end of
	 * its event in created_at, id order.
	 *
	 * The column is checked for first, because dbDelta
	 * reporting no error is not proof the ALTER landed,
	 * and the writes run in one transaction: any failure
	 * rolls the lot back and the caller leaves the old
	 * schema version stamped, so the upgrade retries
	 * whole rather than half numbered.
	 *
	 * @param string $gallery_table Event gallery table name.
	 * @return bool Whether every event is numbered 1..N.
	 */
	private static function backfill_event_gallery_sort_order( $gallery_table ) {
		global $wpdb;

		$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$gallery_table} LIKE %s", 'sort_order' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
		if ( 'sort_order' !== $column ) {
			return false;
		}
		$rows = $wpdb->get_results( "SELECT id, event_id, sort_order FROM {$gallery_table} ORDER BY event_id ASC, ( sort_order <= 0 ) ASC, sort_order ASC, created_at ASC, id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
		if ( ! $rows ) {
			return true;
		}

		$by_event = array();
		foreach ( $rows as $row ) {
			$by_event[ (int) $row->event_id ][] = $row;
		}
		$writes = array();
		foreach ( $by_event as $event_id => $event_rows ) {
			foreach ( $event_rows as $index => $row ) {
				if ( (int) $row->sort_order !== $index + 1 ) {
					$writes[] = array( $event_id, (int) $row->id, $index + 1 );
				}
			}
		}
		if ( ! $writes ) {
			return true;
		}

		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return false;
		}
		foreach ( $writes as $write ) {
			// The event is in the WHERE as a second guard, so
			// a row can only ever be numbered inside the event
			// it was read from.
			$updated = $wpdb->update( $gallery_table, array( 'sort_order' => $write[2] ), array( 'id' => $write[1], 'event_id' => $write[0] ), array( '%d' ), array( '%d', '%d' ) );
			if ( false === $updated ) {
				$wpdb->query( 'ROLLBACK' );
				return false;
			}
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		return true;
	}

	/**
	 * Whether the generic gallery credit flag is there
	 * (0.80.1, schema 1.16.0).
	 *
	 * The column defaults to 0, so checking for it is the
	 * whole migration check: no existing gallery row is
	 * read into a new meaning or rewritten here. A row
	 * with no credit stays submitted_by 0 and flag 0, a
	 * row credited to a WordPress user keeps that user
	 * and flag 0, and only a later administrator choice
	 * can set the flag.
	 *
	 * @param string $gallery_table Event gallery table name.
	 * @return bool Whether credit_in_image exists.
	 */
	private static function event_gallery_credit_column_ready( $gallery_table ) {
		global $wpdb;

		$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$gallery_table} LIKE %s", 'credit_in_image' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
		return 'credit_in_image' === $column;
	}

	/**
	 * Whether the character search aliases column is there
	 * (0.88.0, schema 1.17.0).
	 *
	 * The column starts empty on every existing row, so
	 * checking for it is the whole migration check: no
	 * existing character is read into a new meaning or
	 * rewritten here, and only a later administrator edit
	 * or catalogue import can give a character aliases.
	 *
	 * @param string $characters_table Characters table name.
	 * @return bool Whether search_aliases exists.
	 */
	private static function character_aliases_column_ready( $characters_table ) {
		global $wpdb;

		$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$characters_table} LIKE %s", 'search_aliases' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
		return 'search_aliases' === $column;
	}

	/**
	 * Return fully prefixed table names.
	 *
	 * @return array
	 */
	public static function get_table_names() {
		global $wpdb;

		return array(
			'events'           => $wpdb->prefix . 'ceam_events',
			'slots'            => $wpdb->prefix . 'ceam_event_slots',
			'registrations'    => $wpdb->prefix . 'ceam_registrations',
			'registration_slots' => $wpdb->prefix . 'ceam_registration_slots',
			'characters'       => $wpdb->prefix . 'ceam_characters',
			'allocations'      => $wpdb->prefix . 'ceam_character_allocations',
			'daily_allocations' => $wpdb->prefix . 'ceam_daily_character_allocations',
			'proposals'        => $wpdb->prefix . 'ceam_character_proposals',
			'event_fields'     => $wpdb->prefix . 'ceam_event_fields',
			'field_responses'  => $wpdb->prefix . 'ceam_field_responses',
			'slot_character_rules' => $wpdb->prefix . 'ceam_slot_character_rules',
			'member_characters' => $wpdb->prefix . 'ceam_member_characters',
			'groups'           => $wpdb->prefix . 'ceam_groups',
			'member_groups'    => $wpdb->prefix . 'ceam_member_groups',
			'event_votes'      => $wpdb->prefix . 'ceam_event_votes',
			'event_files'      => $wpdb->prefix . 'ceam_event_files',
			'event_file_views' => $wpdb->prefix . 'ceam_event_file_views',
			'event_gallery'    => $wpdb->prefix . 'ceam_event_gallery',
			'event_info_fields' => $wpdb->prefix . 'ceam_event_info_fields',
			'event_info_values' => $wpdb->prefix . 'ceam_event_info_values',
			'mail_log'         => $wpdb->prefix . 'ceam_mail_log',
			'history'          => $wpdb->prefix . 'ceam_history_entries',
			'character_cards'  => $wpdb->prefix . 'ceam_character_cards',
			'enquiries'        => $wpdb->prefix . 'ceam_enquiries',
			'enquiry_organisers' => $wpdb->prefix . 'ceam_enquiry_organisers',
			'enquiry_venues'   => $wpdb->prefix . 'ceam_enquiry_venues',
			'enquiry_messages' => $wpdb->prefix . 'ceam_enquiry_messages',
			'enquiry_tokens'   => $wpdb->prefix . 'ceam_enquiry_tokens',
			'enquiry_activity' => $wpdb->prefix . 'ceam_enquiry_activity',
			'dashboard_visits' => $wpdb->prefix . 'ceam_dashboard_visits',
			'profile_views'    => $wpdb->prefix . 'ceam_profile_views',
			'history_queries'  => $wpdb->prefix . 'ceam_history_queries',
			'history_query_log' => $wpdb->prefix . 'ceam_history_query_log',
			'mail_campaigns'   => $wpdb->prefix . 'ceam_mail_campaigns',
			'mail_queue'       => $wpdb->prefix . 'ceam_mail_queue',
			'con_organisers'   => $wpdb->prefix . 'ceam_con_organisers',
			'con_events'       => $wpdb->prefix . 'ceam_con_events',
			'con_attendance'   => $wpdb->prefix . 'ceam_con_attendance',
			'con_submissions'  => $wpdb->prefix . 'ceam_con_submissions',
			'dir_categories'   => $wpdb->prefix . 'ceam_dir_categories',
			'dir_subcategories' => $wpdb->prefix . 'ceam_dir_subcategories',
			'dir_organisations' => $wpdb->prefix . 'ceam_dir_organisations',
			'dir_resources'    => $wpdb->prefix . 'ceam_dir_resources',
			'dir_offers'       => $wpdb->prefix . 'ceam_dir_offers',
			'dir_recommendations' => $wpdb->prefix . 'ceam_dir_recommendations',
			'dir_submissions'  => $wpdb->prefix . 'ceam_dir_submissions',
			'profile_cards'    => $wpdb->prefix . 'ceam_profile_cards',
		);
	}
}
