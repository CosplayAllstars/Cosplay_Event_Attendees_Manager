<?php
/**
 * The Maker Resource Directory (0.99.0).
 *
 * Simon's settled plan, discussed and logged in the CA
 * CEAM chat on 2026-12-27 (plan:
 * maker-resource-directory-plan-2026-12-27.md and build
 * spec maker-directory-build-spec-0.99.0.md, both in the
 * maker resource directory goal files). Cosplay
 * Allstars keeps a public, searchable directory of maker
 * resources for cosplayers: materials, equipment,
 * consumables, services, software and digital assets,
 * organised by a category and subcategory taxonomy that
 * Simon froze, each resource linked to the organisations
 * that supply it through offers. The directory carries
 * no prices anywhere, by Simon's ruling: prices are too
 * variable to maintain, so an offer is a supplier, a
 * link and a last verified date, and there is no price
 * field in any table, form or import file.
 *
 * The module follows the Comic Con Calendar (0.95.0)
 * throughout, because that module proved the patterns on
 * this site: custom tables of our own, admin screens in
 * plain WordPress style, a public page carried by one
 * shortcode with cards, filters and a detail dialog, a
 * submissions queue with the 0.97.0 defences, and a CSV
 * importer that dry runs before it applies. Storage is
 * seven tables (schema 1.21.0): categories and
 * subcategories (admin managed lists, seeded once from
 * the frozen taxonomy and Simon's to edit afterwards),
 * organisations, resources, offers, recommendations
 * (one row per member per resource, the pair unique)
 * and submissions.
 *
 * Recommendations follow the member's existing profile
 * visibility setting, exactly as calendar attendance
 * does: the rule is applied per recommender against the
 * current viewer in recommendation_visible(), and the
 * counts shown on the public surfaces count only the
 * recommenders that viewer may see, so a Private member
 * cannot be detected through a headcount either.
 * Administrators see true counts in admin.
 *
 * Submissions are switchable (Directory settings tab):
 * public, members only, or off, public by default.
 * Nothing submitted is ever published directly: a
 * submission waits in the queue until an administrator
 * approves it, which creates a Draft resource for the
 * usual checks. Category and subcategory arrive as
 * names and are resolved by name at approve time; a
 * name that does not resolve is never guessed, the
 * resource lands uncategorised and the administrator is
 * told which names did not match.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class CEAM_Directory {

	/** Option: who may submit resources, public, members or off. Default public. */
	const MODE_OPTION = 'ceam_dir_submissions_mode';

	/** Option: days after which a published resource is due review. Default 90. */
	const REVIEW_OPTION = 'ceam_dir_review_days';

	/** The effective filter state of the render in progress, for directory_url() (0.101.0). */
	private static $current = null;

	/** Transient prefix for the submission rate limit, one per visitor hash. */
	const SUBMIT_TRANSIENT = 'ceam_dir_submit_';

	/** Transient holding one administrator's import dry run. */
	const IMPORT_TRANSIENT = 'ceam_dir_import_';

	/** Transient prefix for the last import's counted result, read once by the notice. */
	const IMPORT_RESULT_TRANSIENT = 'ceam_dir_import_result_';

	/** Transient prefix for a one off note the next admin screen render shows (an approve's unresolved names). */
	const NOTE_TRANSIENT = 'ceam_dir_note_';

	/**
	 * The resource types, the workbook's fixed list of
	 * nine, stored and shown as these labels.
	 *
	 * @return array Type labels.
	 */
	public static function types() {
		return array( 'Component', 'Tool', 'Equipment', 'Material', 'Consumable', 'Software', 'Digital asset', 'Service', 'Reference' );
	}

	/** The resource statuses: draft, published or archived. */
	public static function statuses() {
		return array( 'draft', 'published', 'archived' );
	}

	/** The offer statuses. */
	public static function offer_statuses() {
		return array( 'active', 'lead', 'discontinued' );
	}

	/** The submissions modes the Directory settings tab offers. */
	public static function submissions_modes() {
		return array( 'public', 'members', 'off' );
	}

	/**
	 * The frozen taxonomy (Simon's list, frozen
	 * 2026-12-27): category name to its subcategory
	 * names, in order. Seeded once, when the categories
	 * table is empty; after that the lists are admin
	 * managed and this list is never re-applied.
	 *
	 * @return array Category name to subcategory names.
	 */
	public static function taxonomy() {
		return array(
			'Electronics & embedded systems'              => array( 'LEDs and lighting components', 'Microcontrollers and boards', 'Power and batteries', 'Wiring, connectors and sound' ),
			'Adhesives, coatings & finishing'             => array( 'Adhesives', 'Fillers and seam work', 'Paints and coatings', 'Airbrushes and spray equipment' ),
			'3D printing & additive manufacturing'        => array( 'Filament', 'Resin', 'FDM printers', 'Resin printers', 'Printing services' ),
			'Laser cutting & engraving'                   => array( 'Cutting and engraving services', 'Machines and equipment' ),
			'Foam & soft construction'                    => array( 'EVA foam', 'Polyethylene foam', 'Thermoplastic sheets' ),
			'Vacuum forming & moulding'                   => array( 'Silicone and mould making', 'Casting resins', 'Tooling board', 'Vacuum forming machines and services' ),
			'Prop fabrication & hand tools'               => array( 'Knives and cutting tools', 'Putties and sculpting', 'Hand tools' ),
			'Costume, textiles & wearable fabrication'    => array( 'Sewing machines and equipment', 'Fabrics and textiles' ),
			'Helmets, armour & props'                     => array( 'Commissions and fabrication services', 'Armour and helmet making' ),
			'Lightsabers & illuminated props'             => array( 'Prop electronics services', 'Blades, hilts and parts' ),
			'Materials & consumables'                     => array( 'Sheet plastics', 'Rubber and sponge sheet', 'General materials' ),
			'CAD, design & digital assets'                => array( 'Design software', '3D models and printable files', '3D scanning services' ),
			'Supplier & service directory'                => array( 'Distributors and catalogues', 'Maker services' ),
			'Techniques, guides & learning'               => array( 'Tutorials and video guides', 'Books and written guides', 'Courses and workshops' ),
			'Safety, accessibility & event readiness'     => array( 'Respirators and masks', 'Eye protection', 'Convention safe props and rules' ),
		);
	}

	/** Wire the module: admin screens, form handlers and the shortcodes. */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_seed_taxonomy' ) );
		add_action( 'admin_post_ceam_dir_save_resource', array( $this, 'handle_save_resource' ) );
		add_action( 'admin_post_ceam_dir_delete_resource', array( $this, 'handle_delete_resource' ) );
		add_action( 'admin_post_ceam_dir_set_status', array( $this, 'handle_set_status' ) );
		add_action( 'admin_post_ceam_dir_save_offer', array( $this, 'handle_save_offer' ) );
		add_action( 'admin_post_ceam_dir_delete_offer', array( $this, 'handle_delete_offer' ) );
		add_action( 'admin_post_ceam_dir_save_organisation', array( $this, 'handle_save_organisation' ) );
		add_action( 'admin_post_ceam_dir_delete_organisation', array( $this, 'handle_delete_organisation' ) );
		add_action( 'admin_post_ceam_dir_save_category', array( $this, 'handle_save_category' ) );
		add_action( 'admin_post_ceam_dir_delete_category', array( $this, 'handle_delete_category' ) );
		add_action( 'admin_post_ceam_dir_save_subcategory', array( $this, 'handle_save_subcategory' ) );
		add_action( 'admin_post_ceam_dir_delete_subcategory', array( $this, 'handle_delete_subcategory' ) );
		add_action( 'admin_post_ceam_dir_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_ceam_dir_import_apply', array( $this, 'handle_import_apply' ) );
		add_action( 'admin_post_ceam_dir_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_ceam_dir_recommend', array( $this, 'handle_recommend' ) );
		add_action( 'admin_post_ceam_dir_submit_resource', array( $this, 'handle_submit' ) );
		add_action( 'admin_post_nopriv_ceam_dir_submit_resource', array( $this, 'handle_submit' ) );
		add_action( 'admin_post_ceam_dir_submission_approve', array( $this, 'handle_submission_approve' ) );
		add_action( 'admin_post_ceam_dir_submission_reject', array( $this, 'handle_submission_reject' ) );
		add_action( 'admin_post_ceam_dir_submission_delete', array( $this, 'handle_submission_delete' ) );
		add_action( 'init', array( $this, 'register_pretty_url' ) );
		add_filter( 'query_vars', array( $this, 'pretty_query_vars' ) );
		add_shortcode( 'ceam_directory', array( $this, 'render_shortcode' ) );
		add_shortcode( 'ceam_directory_submit', array( $this, 'render_submit_shortcode' ) );
		add_shortcode( 'ceam_directory_suppliers', array( $this, 'render_suppliers_shortcode' ) );
	}

	/** Register the five admin screens, in the Resources section. */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Maker Resource Directory', 'cosplay-event-attendees-manager' ), __( 'Directory', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-directory', array( $this, 'render_resources_screen' ) );
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Directory organisations', 'cosplay-event-attendees-manager' ), __( 'Organisations', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-dir-organisations', array( $this, 'render_organisations_screen' ) );
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Directory categories', 'cosplay-event-attendees-manager' ), __( 'Categories', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-dir-categories', array( $this, 'render_categories_screen' ) );
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Directory submissions', 'cosplay-event-attendees-manager' ), __( 'Submissions', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-dir-submissions', array( $this, 'render_submissions_screen' ) );
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Directory import and export', 'cosplay-event-attendees-manager' ), __( 'Import and Export', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-dir-import', array( $this, 'render_import_screen' ) );
	}

	// ---------------------------------------------------------------
	// Settings, read where they are used
	// ---------------------------------------------------------------

	/**
	 * The submissions mode in force: the stored value
	 * where it is one of the three modes, else public,
	 * Simon's default.
	 *
	 * @return string public, members or off.
	 */
	public static function submissions_mode() {
		$mode = get_option( self::MODE_OPTION, 'public' );
		return in_array( $mode, self::submissions_modes(), true ) ? $mode : 'public';
	}

	/** Settings sanitiser for the submissions mode: a known mode, else public. */
	public static function sanitize_submissions_mode( $value ) {
		return in_array( $value, self::submissions_modes(), true ) ? $value : 'public';
	}

	/**
	 * Whether the submission form is open to one
	 * visitor under the mode in force: public opens it
	 * to anybody, members only to a signed in visitor,
	 * and off to nobody.
	 *
	 * @param bool $viewer_logged_in Whether the visitor is signed in.
	 * @return bool
	 */
	public static function submissions_open_for( $viewer_logged_in ) {
		$mode = self::submissions_mode();
		if ( 'off' === $mode ) {
			return false;
		}
		if ( 'members' === $mode ) {
			return (bool) $viewer_logged_in;
		}
		return true;
	}

	/** The review window in days, 90 until an administrator chooses another. */
	public static function review_days() {
		$days = (int) get_option( self::REVIEW_OPTION, 90 );
		return $days >= 1 && $days <= 365 ? $days : 90;
	}

	/** Settings sanitiser for the review window: a whole number of days, else 90. */
	public static function sanitize_review_days( $value ) {
		$days = is_scalar( $value ) ? absint( $value ) : 0;
		return $days >= 1 && $days <= 365 ? $days : 90;
	}

	// ---------------------------------------------------------------
	// Pure logic, apart from the store so it can be proved in a harness
	// ---------------------------------------------------------------

	/** Whether a value is a real date in YYYY-MM-DD shape. */
	private static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return false;
		}
		$parts = array_map( 'intval', explode( '-', $value ) );
		return checkdate( $parts[1], $parts[2], $parts[0] );
	}

	/**
	 * Normalise a date from an import file or a form to
	 * YYYY-MM-DD, exactly as the calendar's normaliser
	 * does: the ISO date itself, day first numeric dates
	 * and written dates are converted, every candidate
	 * is checked with checkdate so an impossible date is
	 * refused rather than rolled forward, and anything
	 * unrecognisable becomes an empty string. A date is
	 * converted exactly or not at all, never guessed.
	 *
	 * @param mixed $value Submitted value.
	 * @return string YYYY-MM-DD or empty.
	 */
	public static function normalise_date( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		if ( self::valid_date( $value ) ) {
			return $value;
		}
		$day   = 0;
		$month = 0;
		$year  = 0;
		if ( preg_match( '/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/', $value, $m ) ) {
			$day   = (int) $m[1];
			$month = (int) $m[2];
			$year  = (int) $m[3];
		} elseif ( preg_match( '/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/', $value, $m ) || preg_match( '/^([A-Za-z]+)\s+(\d{1,2}),?\s+(\d{4})$/', $value, $m ) ) {
			$months = array( 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12 );
			if ( isset( $m[2] ) && isset( $months[ strtolower( substr( $m[2], 0, 3 ) ) ] ) && isset( $m[1] ) && is_numeric( $m[1] ) ) {
				$day   = (int) $m[1];
				$month = $months[ strtolower( substr( $m[2], 0, 3 ) ) ];
				$year  = (int) $m[3];
			} elseif ( isset( $m[1] ) && isset( $months[ strtolower( substr( $m[1], 0, 3 ) ) ] ) ) {
				$day   = (int) $m[2];
				$month = $months[ strtolower( substr( $m[1], 0, 3 ) ) ];
				$year  = (int) $m[3];
			}
		}
		if ( $year && $month && $day && checkdate( $month, $day, $year ) ) {
			return sprintf( '%04d-%02d-%02d', $year, $month, $day );
		}
		return '';
	}

	/**
	 * Whether one member's recommendation may be shown
	 * to one viewer, under the member's profile
	 * visibility: the member themselves and
	 * administrators always; a Public profile's
	 * recommendation to anybody; a Members only
	 * profile's to a logged in viewer; a Private
	 * profile's, and any unrecognised value's, to
	 * nobody else. Fail closed, exactly as calendar
	 * attendance does.
	 *
	 * @param string $visibility       The member's effective visibility.
	 * @param bool   $viewer_logged_in Whether the viewer is logged in.
	 * @param bool   $is_self          Whether the viewer is the member.
	 * @param bool   $is_admin         Whether the viewer can manage_options.
	 * @return bool
	 */
	public static function recommendation_visible( $visibility, $viewer_logged_in, $is_self, $is_admin ) {
		if ( $is_admin || $is_self ) {
			return true;
		}
		if ( 'public' === $visibility ) {
			return true;
		}
		if ( 'members' === $visibility ) {
			return (bool) $viewer_logged_in;
		}
		return false;
	}

	/** The import matching key for an organisation: its name, case insensitively. */
	public static function organisation_key( $name ) {
		return strtolower( trim( (string) $name ) );
	}

	/** The import matching key for a resource: its title and its resource URL together. */
	public static function resource_key( $title, $url ) {
		return strtolower( trim( (string) $title ) ) . '|' . strtolower( trim( (string) $url ) );
	}

	/** The import matching key for an offer: its resource's title and its organisation's name together. */
	public static function offer_key( $resource_title, $organisation_name ) {
		return strtolower( trim( (string) $resource_title ) ) . '|' . strtolower( trim( (string) $organisation_name ) );
	}

	/**
	 * Storage limits for the directory's text fields,
	 * field name to character limit, matching the table
	 * columns. Checked before any write, on the 0.95.1
	 * principle: an over length value is an error the
	 * sender sees, never a silent failed insert.
	 *
	 * @return array<string,int>
	 */
	public static function field_limits() {
		return array(
			'title'               => 200,
			'manufacturer'        => 200,
			'model'               => 200,
			'mpn'                 => 120,
			'url'                 => 255,
			'datasheet_url'       => 255,
			'name'                => 200,
			'role'                => 120,
			'website_url'         => 255,
			'region'              => 120,
			'verification_status' => 255,
			'category_name'       => 120,
			'subcategory_name'    => 120,
			'offer_url'           => 255,
			'supplier_part_number' => 120,
			'pack_quantity'       => 60,
			'minimum_order_quantity' => 60,
			'organisation_name'   => 200,
			'submitter_name'      => 120,
			'submitter_email'     => 190,
			'description'         => 2000,
		);
	}

	/**
	 * Which of a cleaned row's fields run past their
	 * storage limit, as field name to limit.
	 *
	 * @param array $clean Cleaned fields.
	 * @return array<string,int>
	 */
	public static function over_length_fields( $clean ) {
		$over   = array();
		$limits = self::field_limits();
		foreach ( $clean as $field => $value ) {
			if ( isset( $limits[ $field ] ) && is_string( $value ) && strlen( $value ) > $limits[ $field ] ) {
				$over[ $field ] = $limits[ $field ];
			}
		}
		return $over;
	}

	/** The canonical type label for a submitted value, matched case insensitively, else Reference. */
	private static function clean_type( $value ) {
		$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		foreach ( self::types() as $type ) {
			if ( strtolower( $type ) === strtolower( $value ) ) {
				return $type;
			}
		}
		return 'Reference';
	}

	/** The status a cleaned row carries: a known status, else draft. */
	private static function clean_status( $value ) {
		return isset( $value ) && is_scalar( $value ) && in_array( (string) $value, self::statuses(), true ) ? (string) $value : 'draft';
	}

	/** The offer status a cleaned row carries: a known status, else active. */
	private static function clean_offer_status( $value ) {
		return isset( $value ) && is_scalar( $value ) && in_array( (string) $value, self::offer_statuses(), true ) ? (string) $value : 'active';
	}

	/**
	 * One resource's fields from the edit form or an
	 * import row, cleaned: the shared cleaning is why
	 * the form, the importer and the submission approval
	 * can never disagree about what a field may hold. A
	 * resource needs a title; everything else is
	 * optional. The last verified date is normalised,
	 * never guessed, and an unreadable one is a refusal
	 * where the caller says so (the form and the
	 * importer check it before calling here, so a bad
	 * date is reported rather than silently dropped).
	 *
	 * @param array $input Raw fields keyed as the form names them.
	 * @return array|null Clean row for the table, or null when invalid.
	 */
	public static function clean_resource_fields( $input ) {
		$title = isset( $input['title'] ) && is_scalar( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '';
		if ( '' === $title ) {
			return null;
		}
		$verified = isset( $input['last_verified'] ) ? self::normalise_date( $input['last_verified'] ) : '';
		return array(
			'title'                  => $title,
			'type'                   => self::clean_type( isset( $input['type'] ) ? $input['type'] : '' ),
			'category_id'            => isset( $input['category_id'] ) ? absint( $input['category_id'] ) : 0,
			'subcategory_id'         => isset( $input['subcategory_id'] ) ? absint( $input['subcategory_id'] ) : 0,
			'description'            => isset( $input['description'] ) && is_scalar( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '',
			'manufacturer'           => isset( $input['manufacturer'] ) && is_scalar( $input['manufacturer'] ) ? sanitize_text_field( (string) $input['manufacturer'] ) : '',
			'model'                  => isset( $input['model'] ) && is_scalar( $input['model'] ) ? sanitize_text_field( (string) $input['model'] ) : '',
			'mpn'                    => isset( $input['mpn'] ) && is_scalar( $input['mpn'] ) ? sanitize_text_field( (string) $input['mpn'] ) : '',
			'url'                    => isset( $input['url'] ) && is_scalar( $input['url'] ) ? esc_url_raw( (string) $input['url'] ) : '',
			'datasheet_url'          => isset( $input['datasheet_url'] ) && is_scalar( $input['datasheet_url'] ) ? esc_url_raw( (string) $input['datasheet_url'] ) : '',
			'status'                 => self::clean_status( isset( $input['status'] ) ? $input['status'] : '' ),
			'primary_organisation_id' => isset( $input['primary_organisation_id'] ) ? absint( $input['primary_organisation_id'] ) : 0,
			'last_verified'          => '' !== $verified ? $verified : null,
		);
	}

	/**
	 * One organisation's fields, cleaned. An
	 * organisation needs a name; its region is free
	 * text (the workbook uses UK, US, International
	 * and similar), never a fixed list.
	 *
	 * @param array $input Raw fields.
	 * @return array|null Clean row, or null when invalid.
	 */
	public static function clean_organisation_fields( $input ) {
		$name = isset( $input['name'] ) && is_scalar( $input['name'] ) ? sanitize_text_field( (string) $input['name'] ) : '';
		if ( '' === $name ) {
			return null;
		}
		return array(
			'name'                => $name,
			'role'                => isset( $input['role'] ) && is_scalar( $input['role'] ) ? sanitize_text_field( (string) $input['role'] ) : '',
			'website_url'         => isset( $input['website_url'] ) && is_scalar( $input['website_url'] ) ? esc_url_raw( (string) $input['website_url'] ) : '',
			'region'              => isset( $input['region'] ) && is_scalar( $input['region'] ) ? sanitize_text_field( (string) $input['region'] ) : '',
			'scope'               => isset( $input['scope'] ) && is_scalar( $input['scope'] ) ? sanitize_textarea_field( (string) $input['scope'] ) : '',
			'verification_status' => isset( $input['verification_status'] ) && is_scalar( $input['verification_status'] ) ? sanitize_text_field( (string) $input['verification_status'] ) : '',
		);
	}

	/**
	 * One offer's fields, cleaned. An offer needs its
	 * resource and its organisation. There are no price
	 * fields, by Simon's ruling; the notes are admin
	 * only and never reach the public render.
	 *
	 * @param array $input Raw fields.
	 * @return array|null Clean row, or null when invalid.
	 */
	public static function clean_offer_fields( $input ) {
		$resource_id     = isset( $input['resource_id'] ) ? absint( $input['resource_id'] ) : 0;
		$organisation_id = isset( $input['organisation_id'] ) ? absint( $input['organisation_id'] ) : 0;
		if ( ! $resource_id || ! $organisation_id ) {
			return null;
		}
		$verified = isset( $input['last_verified'] ) ? self::normalise_date( $input['last_verified'] ) : '';
		return array(
			'resource_id'            => $resource_id,
			'organisation_id'        => $organisation_id,
			'offer_url'              => isset( $input['offer_url'] ) && is_scalar( $input['offer_url'] ) ? esc_url_raw( (string) $input['offer_url'] ) : '',
			'supplier_part_number'   => isset( $input['supplier_part_number'] ) && is_scalar( $input['supplier_part_number'] ) ? sanitize_text_field( (string) $input['supplier_part_number'] ) : '',
			'pack_quantity'          => isset( $input['pack_quantity'] ) && is_scalar( $input['pack_quantity'] ) ? sanitize_text_field( (string) $input['pack_quantity'] ) : '',
			'minimum_order_quantity' => isset( $input['minimum_order_quantity'] ) && is_scalar( $input['minimum_order_quantity'] ) ? sanitize_text_field( (string) $input['minimum_order_quantity'] ) : '',
			'offer_status'           => self::clean_offer_status( isset( $input['offer_status'] ) ? $input['offer_status'] : '' ),
			'last_verified'          => '' !== $verified ? $verified : null,
			'notes'                  => isset( $input['notes'] ) && is_scalar( $input['notes'] ) ? sanitize_textarea_field( (string) $input['notes'] ) : '',
		);
	}

	/**
	 * One submission's fields, cleaned.
	 *
	 * The required core is what a listing cannot be
	 * checked without: the resource's title, its
	 * address, the organisation's name, and the
	 * submitter's name and a valid email to follow up
	 * with. Category and subcategory arrive as names
	 * and are carried as names: they are resolved
	 * against the admin managed lists only when a
	 * submission is approved, and a name that does not
	 * resolve is never guessed. Over length text
	 * refuses the whole submission (null), on the
	 * 0.95.1 principle.
	 *
	 * @param array $input Raw fields keyed as the form names them.
	 * @return array|null Clean row for the submissions table, or null when invalid.
	 */
	public static function clean_submission_fields( $input ) {
		$title = isset( $input['title'] ) && is_scalar( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '';
		if ( '' === $title ) {
			return null;
		}
		$url = isset( $input['url'] ) && is_scalar( $input['url'] ) ? esc_url_raw( (string) $input['url'] ) : '';
		if ( '' === $url ) {
			return null;
		}
		$organisation = isset( $input['organisation_name'] ) && is_scalar( $input['organisation_name'] ) ? sanitize_text_field( (string) $input['organisation_name'] ) : '';
		if ( '' === $organisation ) {
			return null;
		}
		$submitter = isset( $input['submitter_name'] ) && is_scalar( $input['submitter_name'] ) ? sanitize_text_field( (string) $input['submitter_name'] ) : '';
		$email     = isset( $input['submitter_email'] ) && is_scalar( $input['submitter_email'] ) ? sanitize_email( (string) $input['submitter_email'] ) : '';
		if ( '' === $submitter || '' === $email || ! is_email( $email ) ) {
			return null;
		}
		$clean = array(
			'title'            => $title,
			'type'             => self::clean_type( isset( $input['type'] ) ? $input['type'] : '' ),
			'category_name'    => isset( $input['category_name'] ) && is_scalar( $input['category_name'] ) ? sanitize_text_field( (string) $input['category_name'] ) : '',
			'subcategory_name' => isset( $input['subcategory_name'] ) && is_scalar( $input['subcategory_name'] ) ? sanitize_text_field( (string) $input['subcategory_name'] ) : '',
			'description'      => isset( $input['description'] ) && is_scalar( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '',
			'url'              => $url,
			'organisation_name' => $organisation,
			'submitter_name'   => $submitter,
			'submitter_email'  => $email,
		);
		if ( self::over_length_fields( $clean ) ) {
			return null;
		}
		return $clean;
	}

	/**
	 * Whether a submission attempt looks automated:
	 * the hidden honeypot field filled in, or the form
	 * sent back faster than a person could complete
	 * it, or a missing or future render stamp. Pure,
	 * so the harness can prove it. Identical to the
	 * calendar's trap (0.97.0).
	 *
	 * @param string $honeypot    The honeypot field's submitted value.
	 * @param int    $rendered_at When the form was rendered, unix time.
	 * @param int    $now         The submission time, unix time.
	 * @return bool
	 */
	public static function submission_is_bot( $honeypot, $rendered_at, $now ) {
		if ( '' !== trim( (string) $honeypot ) ) {
			return true;
		}
		$rendered_at = (int) $rendered_at;
		$now         = (int) $now;
		if ( $rendered_at <= 0 || $rendered_at > $now ) {
			return true;
		}
		return ( $now - $rendered_at ) < 3;
	}

	/** The 50 character cut the Gallery cards and Our Members bios use (0.94.2's rule, shared shape). */
	private static function cut_text( $text, $length = 50 ) {
		$text = trim( (string) $text );
		if ( strlen( $text ) <= $length ) {
			return array( $text, false );
		}
		$cut  = substr( $text, 0, $length );
		$last = strrpos( $cut, ' ' );
		if ( false !== $last && $last >= 30 ) {
			$cut = substr( $cut, 0, $last );
		}
		return array( rtrim( $cut ), true );
	}

	// ---------------------------------------------------------------
	// Data access
	// ---------------------------------------------------------------

	/** Whether the directory tables are in place (the database version is stamped). */
	private static function db_ready() {
		return CEAM_DB_VERSION === get_option( 'ceam_db_version' );
	}

	/**
	 * Seed the frozen taxonomy, once: only where the
	 * categories table is entirely empty, so an
	 * administrator's later edits, renames and deletions
	 * are never overwritten by a re-run. Runs on
	 * admin_init; the counts make it one cheap query on
	 * an ordinary request and a no-op thereafter.
	 *
	 * @return void
	 */
	public static function maybe_seed_taxonomy() {
		if ( ! self::db_ready() ) {
			return;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['dir_categories']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, no input.
		if ( $count > 0 ) {
			return;
		}
		$now  = current_time( 'mysql' );
		$sort = 0;
		foreach ( self::taxonomy() as $category => $subcategories ) {
			$sort += 10;
			$result = $wpdb->insert( $tables['dir_categories'], array( 'name' => $category, 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now ) );
			if ( false === $result ) {
				continue;
			}
			$category_id = (int) $wpdb->insert_id;
			$sub_sort    = 0;
			foreach ( $subcategories as $subcategory ) {
				$sub_sort += 10;
				$wpdb->insert( $tables['dir_subcategories'], array( 'category_id' => $category_id, 'name' => $subcategory, 'sort' => $sub_sort, 'created_at' => $now, 'updated_at' => $now ) );
			}
		}
	}

	/**
	 * A member's effective profile visibility: their own
	 * setting where they made one, else the site
	 * default, exactly as the profile screens read it.
	 *
	 * @param int $user_id Member.
	 * @return string public, members or private.
	 */
	private static function effective_visibility( $user_id ) {
		$visibility = get_user_meta( (int) $user_id, 'ceam_profile_visibility', true );
		if ( ! is_string( $visibility ) || '' === $visibility ) {
			$visibility = CEAM_Member_Portal::get_default_profile_visibility();
		}
		return in_array( $visibility, array( 'public', 'members', 'private' ), true ) ? $visibility : 'private';
	}

	/** Every category, in list order, for selects and the categories screen. */
	public static function get_categories() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( "SELECT * FROM {$tables['dir_categories']} ORDER BY sort ASC, name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed query over the plugin's own table, no input.
		return is_array( $rows ) ? $rows : array();
	}

	/** One category row, or null. */
	public static function get_category( $category_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['dir_categories']} WHERE id = %d", (int) $category_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, the value is prepared.
		return $row ? $row : null;
	}

	/** The category with this name, case insensitively, or null. */
	public static function find_category_by_name( $name ) {
		foreach ( self::get_categories() as $category ) {
			if ( self::organisation_key( $category->name ) === self::organisation_key( $name ) ) {
				return $category;
			}
		}
		return null;
	}

	/** Subcategories, in list order: one category's where an ID is given, else every one. */
	public static function get_subcategories( $category_id = 0 ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( $category_id ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['dir_subcategories']} WHERE category_id = %d ORDER BY sort ASC, name ASC", (int) $category_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$tables['dir_subcategories']} ORDER BY category_id ASC, sort ASC, name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed query, no input.
		}
		return is_array( $rows ) ? $rows : array();
	}

	/** One subcategory row, or null. */
	public static function get_subcategory( $subcategory_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['dir_subcategories']} WHERE id = %d", (int) $subcategory_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		return $row ? $row : null;
	}

	/** The subcategory with this name inside one category, case insensitively, or null. */
	public static function find_subcategory_by_name( $category_id, $name ) {
		foreach ( self::get_subcategories( $category_id ) as $subcategory ) {
			if ( self::organisation_key( $subcategory->name ) === self::organisation_key( $name ) ) {
				return $subcategory;
			}
		}
		return null;
	}

	/** One organisation row, or null. */
	public static function get_organisation( $organisation_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['dir_organisations']} WHERE id = %d", (int) $organisation_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		return $row ? $row : null;
	}

	/** Every organisation, name order, for selects and the organisations screen. */
	public static function get_organisations() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( "SELECT * FROM {$tables['dir_organisations']} ORDER BY name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed query over the plugin's own table, no input.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Published listing counts per organisation (0.102.0):
	 * resources whose primary organisation it is, and live
	 * offers (active or lead) on published resources.
	 * Returns array( organisation_id => array( resources, offers ) ).
	 */
	public static function supplier_counts() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$counts = array();
		$rows   = $wpdb->get_results( "SELECT primary_organisation_id AS org_id, COUNT(*) AS n FROM {$tables['dir_resources']} WHERE status = 'published' AND primary_organisation_id > 0 GROUP BY primary_organisation_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed query, no input.
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (int) $row->org_id ] = array( 'resources' => (int) $row->n, 'offers' => 0 );
		}
		$rows = $wpdb->get_results( "SELECT f.organisation_id AS org_id, COUNT(*) AS n FROM {$tables['dir_offers']} f INNER JOIN {$tables['dir_resources']} r ON r.id = f.resource_id WHERE r.status = 'published' AND f.status IN ( 'active', 'lead' ) GROUP BY f.organisation_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed query, no input.
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$org_id = (int) $row->org_id;
			if ( ! isset( $counts[ $org_id ] ) ) {
				$counts[ $org_id ] = array( 'resources' => 0, 'offers' => 0 );
			}
			$counts[ $org_id ]['offers'] = (int) $row->n;
		}
		return $counts;
	}

	/** The directory address filtered to one supplier (0.102.0), or '' when the directory page is not found. */
	public static function supplier_url( $organisation ) {
		$base = CEAM_Login_Box::page_url_for_shortcode( 'ceam_directory' );
		if ( '' === $base ) {
			return '';
		}
		return trailingslashit( $base ) . 'supplier/' . sanitize_title( $organisation->name ) . '/';
	}

	/** The organisation with this name, case insensitively, or null. */
	public static function find_organisation_by_name( $name ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['dir_organisations']} WHERE LOWER(name) = %s LIMIT 1", self::organisation_key( $name ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		return $row ? $row : null;
	}

	/** One resource row with its category, subcategory and primary organisation names joined in, or null. */
	public static function get_resource( $resource_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT r.*, c.name AS category_name, s.name AS subcategory_name, o.name AS organisation_name FROM {$tables['dir_resources']} r LEFT JOIN {$tables['dir_categories']} c ON c.id = r.category_id LEFT JOIN {$tables['dir_subcategories']} s ON s.id = r.subcategory_id LEFT JOIN {$tables['dir_organisations']} o ON o.id = r.primary_organisation_id WHERE r.id = %d", (int) $resource_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		return $row ? $row : null;
	}

	/**
	 * Resource rows with their category, subcategory and
	 * primary organisation names joined in, filtered in
	 * SQL and ordered by title. The review due filter is
	 * applied by the callers in PHP, because it depends
	 * on today; the dataset is a few hundred rows at
	 * most.
	 *
	 * @param array $filters status, category_id, subcategory_id, type, search, uncategorised.
	 * @return array Rows.
	 */
	public static function query_resources( $filters = array() ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$where  = array( '1 = 1' );
		$args   = array();
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::statuses(), true ) ) {
			$where[] = 'r.status = %s';
			$args[]  = $filters['status'];
		}
		if ( ! empty( $filters['uncategorised'] ) ) {
			$where[] = 'r.category_id = 0';
		} elseif ( ! empty( $filters['category_id'] ) ) {
			$where[] = 'r.category_id = %d';
			$args[]  = (int) $filters['category_id'];
		}
		if ( ! empty( $filters['subcategory_id'] ) ) {
			$where[] = 'r.subcategory_id = %d';
			$args[]  = (int) $filters['subcategory_id'];
		}
		if ( ! empty( $filters['type'] ) && in_array( $filters['type'], self::types(), true ) ) {
			$where[] = 'r.type = %s';
			$args[]  = $filters['type'];
		}
		if ( ! empty( $filters['organisation_id'] ) ) {
			$where[] = 'r.primary_organisation_id = %d';
			$args[]  = (int) $filters['organisation_id'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
			$where[] = '(r.title LIKE %s OR r.description LIKE %s OR r.manufacturer LIKE %s OR r.model LIKE %s OR o.name LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like, $like, $like ) );
		}
		$sql = "SELECT r.*, c.name AS category_name, s.name AS subcategory_name, o.name AS organisation_name FROM {$tables['dir_resources']} r LEFT JOIN {$tables['dir_categories']} c ON c.id = r.category_id LEFT JOIN {$tables['dir_subcategories']} s ON s.id = r.subcategory_id LEFT JOIN {$tables['dir_organisations']} o ON o.id = r.primary_organisation_id WHERE " . implode( ' AND ', $where ) . ' ORDER BY r.title ASC';
		if ( $args ) {
			$sql = $wpdb->prepare( $sql, $args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- assembled from fixed fragments, every value prepared.
		}
		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- as above.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Whether a published resource is due its review:
	 * it was last verified longer ago than the review
	 * window, or has never been verified at all.
	 *
	 * @param object $row Resource row.
	 * @return bool
	 */
	private static function review_due( $row ) {
		if ( 'published' !== $row->status ) {
			return false;
		}
		if ( empty( $row->last_verified ) || ! self::valid_date( (string) $row->last_verified ) ) {
			return true;
		}
		$due = ( new DateTimeImmutable( (string) $row->last_verified, new DateTimeZone( 'UTC' ) ) )->modify( '+' . self::review_days() . ' days' )->format( 'Y-m-d' );
		return $due <= current_time( 'Y-m-d' );
	}

	/** Every offer held against one resource, organisation name joined in, name order. */
	public static function get_offers_for_resource( $resource_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT f.*, o.name AS organisation_name, o.website_url AS organisation_website_url FROM {$tables['dir_offers']} f LEFT JOIN {$tables['dir_organisations']} o ON o.id = f.organisation_id WHERE f.resource_id = %d ORDER BY o.name ASC, f.id ASC", (int) $resource_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		return is_array( $rows ) ? $rows : array();
	}

	/** One offer row, or null. */
	public static function get_offer( $offer_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['dir_offers']} WHERE id = %d", (int) $offer_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		return $row ? $row : null;
	}

	/** How many members recommend one resource, the true count, admin use. */
	public static function recommendation_count( $resource_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['dir_recommendations']} WHERE resource_id = %d", (int) $resource_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
	}

	/** Whether one member recommends one resource. */
	public static function is_recommending( $resource_id, $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['dir_recommendations']} WHERE resource_id = %d AND user_id = %d", (int) $resource_id, (int) $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
	}

	/**
	 * The recommenders of one resource that the current
	 * viewer may be shown, in the order they
	 * recommended. The count the public surfaces print
	 * is the count of this list, never the true total,
	 * so a member whose visibility hides them cannot be
	 * detected through a headcount.
	 *
	 * @param int $resource_id Resource.
	 * @return array Rows of user_id, display_name and user_nicename.
	 */
	public static function visible_recommenders( $resource_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT a.user_id, u.display_name, u.user_nicename FROM {$tables['dir_recommendations']} a INNER JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE a.resource_id = %d ORDER BY a.created_at ASC, a.id ASC", (int) $resource_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		$viewer_id       = get_current_user_id();
		$viewer_logged   = is_user_logged_in();
		$viewer_is_admin = current_user_can( 'manage_options' );
		$visible         = array();
		foreach ( (array) $rows as $row ) {
			if ( self::recommendation_visible( self::effective_visibility( (int) $row->user_id ), $viewer_logged, (int) $row->user_id === (int) $viewer_id, $viewer_is_admin ) ) {
				$visible[] = $row;
			}
		}
		return $visible;
	}

	// ---------------------------------------------------------------
	// Settings tab fields (the Directory tab's one panel set)
	// ---------------------------------------------------------------

	/**
	 * The Directory settings fields, printed inside the
	 * Directory tab's one form by CEAM_Admin. Every
	 * option named here is registered in the
	 * ceam_settings_directory group by CEAM_Admin, and
	 * no option from any other group appears.
	 *
	 * @return void
	 */
	public static function render_settings_fields() {
		?>
		<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Maker Resource Directory', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'The directory is Cosplay Allstars own list of maker resources, kept in the Directory screens in the Resources section and shown by the [ceam_directory] shortcode. These settings shape who may suggest new resources and how the upkeep list works; the entries themselves, their organisations and their categories live on those screens, not here.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><label for="<?php echo esc_attr( self::MODE_OPTION ); ?>"><?php esc_html_e( 'Resource submissions', 'cosplay-event-attendees-manager' ); ?></label><br>
			<select id="<?php echo esc_attr( self::MODE_OPTION ); ?>" name="<?php echo esc_attr( self::MODE_OPTION ); ?>">
				<option value="public"<?php selected( self::submissions_mode(), 'public' ); ?>><?php esc_html_e( 'Public: any visitor may submit', 'cosplay-event-attendees-manager' ); ?></option>
				<option value="members"<?php selected( self::submissions_mode(), 'members' ); ?>><?php esc_html_e( 'Members only: signed in members may submit', 'cosplay-event-attendees-manager' ); ?></option>
				<option value="off"<?php selected( self::submissions_mode(), 'off' ); ?>><?php esc_html_e( 'Off: the submission form is closed', 'cosplay-event-attendees-manager' ); ?></option>
			</select><br><span><?php esc_html_e( 'Public by default. The [ceam_directory_submit] form lets a visitor suggest a resource. Nothing is published from a submission: each one waits in the Submissions queue in the Resources section until an administrator approves it, which creates a Draft resource for the usual checks. Public submissions carry the same anti spam defences as the calendar form, and the queue needs an eye kept on it.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<p><label for="<?php echo esc_attr( self::REVIEW_OPTION ); ?>"><?php esc_html_e( 'Review period (days)', 'cosplay-event-attendees-manager' ); ?></label><br><input type="number" min="1" max="365" id="<?php echo esc_attr( self::REVIEW_OPTION ); ?>" name="<?php echo esc_attr( self::REVIEW_OPTION ); ?>" value="<?php echo esc_attr( self::review_days() ); ?>"><br><span><?php esc_html_e( 'A published resource that has not been verified for this many days is listed by the Review due filter on the Directory screen, the upkeep worklist. 90 by default.', 'cosplay-event-attendees-manager' ); ?></span></p>
		</section>
		<?php
	}

	// ---------------------------------------------------------------
	// Admin form handlers (admin-post, capability and nonce first)
	// ---------------------------------------------------------------

	/** Refuse anyone who is not an administrator, before anything is read. */
	private function admin_access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		check_admin_referer( $nonce_action );
	}

	/** Send the administrator back to a directory screen with a message key. */
	private function admin_redirect( $page, $message, $extra = array() ) {
		$args = array_merge( array( 'page' => $page, 'ceam_dir_message' => $message ), $extra );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/** The notice text for one message key, or an empty string. */
	private function message( $key ) {
		$messages = array(
			'resource_saved'      => __( 'Resource saved.', 'cosplay-event-attendees-manager' ),
			'resource_deleted'    => __( 'Resource deleted, with its offers and recommendations.', 'cosplay-event-attendees-manager' ),
			'resource_status'     => __( 'Resource status updated.', 'cosplay-event-attendees-manager' ),
			'resource_bad'        => CEAM_Faults::tag( 'CEAM-DIR-001', __( 'The resource could not be saved: it needs a title, and every field must be within its length limit.', 'cosplay-event-attendees-manager' ) ),
			'offer_saved'         => __( 'Offer saved.', 'cosplay-event-attendees-manager' ),
			'offer_deleted'       => __( 'Offer deleted.', 'cosplay-event-attendees-manager' ),
			'offer_bad'           => CEAM_Faults::tag( 'CEAM-DIR-007', __( 'The offer could not be saved: it needs a resource and an organisation, and every field must be within its length limit.', 'cosplay-event-attendees-manager' ) ),
			'organisation_saved'  => __( 'Organisation saved.', 'cosplay-event-attendees-manager' ),
			'organisation_deleted' => __( 'Organisation deleted. Its offers were removed and its resources were kept, now showing no primary organisation until they are given one.', 'cosplay-event-attendees-manager' ),
			'organisation_bad'    => CEAM_Faults::tag( 'CEAM-DIR-002', __( 'The organisation could not be saved: it needs a name, and every field must be within its length limit.', 'cosplay-event-attendees-manager' ) ),
			'category_saved'      => __( 'Category saved.', 'cosplay-event-attendees-manager' ),
			'category_deleted'    => __( 'Category deleted, with its subcategories. Its resources were kept and now show no category.', 'cosplay-event-attendees-manager' ),
			'category_bad'        => CEAM_Faults::tag( 'CEAM-DIR-003', __( 'The category could not be saved: it needs a name of at most 120 characters.', 'cosplay-event-attendees-manager' ) ),
			'subcategory_saved'   => __( 'Subcategory saved.', 'cosplay-event-attendees-manager' ),
			'subcategory_deleted' => __( 'Subcategory deleted. Its resources were kept and now show no subcategory.', 'cosplay-event-attendees-manager' ),
			'subcategory_bad'     => CEAM_Faults::tag( 'CEAM-DIR-008', __( 'The subcategory could not be saved: it needs a category and a name of at most 120 characters.', 'cosplay-event-attendees-manager' ) ),
			'import_ready'        => __( 'Dry run complete. Nothing was imported: check the report below, then apply it if it reads right.', 'cosplay-event-attendees-manager' ),
			'import_bad'          => CEAM_Faults::tag( 'CEAM-DIR-004', __( 'The import file could not be read, or its headers are not the directory import headers for that kind of file.', 'cosplay-event-attendees-manager' ) ),
			'import_applied'      => __( 'Import applied.', 'cosplay-event-attendees-manager' ),
			'import_partial'      => __( 'The import finished, but some rows could not be saved and were not imported.', 'cosplay-event-attendees-manager' ),
			'import_none'         => CEAM_Faults::tag( 'CEAM-DIR-005', __( 'There is no dry run waiting to apply. Upload the file again.', 'cosplay-event-attendees-manager' ) ),
			'submission_rejected' => __( 'Submission marked as rejected. It stays on record so duplicates and repeat submissions are easy to spot.', 'cosplay-event-attendees-manager' ),
			'submission_deleted'  => __( 'Submission deleted.', 'cosplay-event-attendees-manager' ),
			'submission_bad'      => CEAM_Faults::tag( 'CEAM-DIR-006', __( 'That submission could not be actioned. It may already have been dealt with, or its details no longer pass the directory checks.', 'cosplay-event-attendees-manager' ) ),
		);
		return isset( $messages[ $key ] ) ? $messages[ $key ] : '';
	}

	/** Save one resource from the edit form (insert or update). */
	public function handle_save_resource() {
		$this->admin_access( 'ceam_dir_save_resource' );
		global $wpdb;
		$tables     = CEAM_Database::get_table_names();
		$resource_id = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		$input      = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is cleaned in clean_resource_fields().
		if ( ! empty( $_POST['verified_now'] ) ) {
			$input['last_verified'] = current_time( 'Y-m-d' );
		} elseif ( isset( $input['last_verified'] ) && '' !== trim( (string) $input['last_verified'] ) && '' === self::normalise_date( $input['last_verified'] ) ) {
			$this->admin_redirect( 'ceam-directory', 'resource_bad', $resource_id ? array( 'ceam_dir_edit' => $resource_id ) : array( 'ceam_dir_edit' => 'new' ) );
		}
		$clean = self::clean_resource_fields( $input );
		if ( null === $clean || self::over_length_fields( $clean ) ) {
			$this->admin_redirect( 'ceam-directory', 'resource_bad', $resource_id ? array( 'ceam_dir_edit' => $resource_id ) : array( 'ceam_dir_edit' => 'new' ) );
		}
		// A subcategory only ever sits inside its own
		// category: a mismatched pair is stored as no
		// subcategory rather than as a wrong one.
		if ( $clean['subcategory_id'] ) {
			$subcategory = self::get_subcategory( $clean['subcategory_id'] );
			if ( ! $subcategory || (int) $subcategory->category_id !== (int) $clean['category_id'] ) {
				$clean['subcategory_id'] = 0;
			}
		}
		$now = current_time( 'mysql' );
		if ( $resource_id ) {
			$clean['updated_at'] = $now;
			$result = $wpdb->update( $tables['dir_resources'], $clean, array( 'id' => $resource_id ) );
		} else {
			$clean['created_at'] = $now;
			$clean['updated_at'] = $now;
			$result    = $wpdb->insert( $tables['dir_resources'], $clean );
			$resource_id = (int) $wpdb->insert_id;
		}
		if ( false === $result ) {
			$this->admin_redirect( 'ceam-directory', 'resource_bad', array( 'ceam_dir_edit' => $resource_id ? $resource_id : 'new' ) );
		}
		$this->admin_redirect( 'ceam-directory', 'resource_saved', array( 'ceam_dir_edit' => $resource_id ) );
	}

	/** Delete one resource, with its offers and recommendations. */
	public function handle_delete_resource() {
		$this->admin_access( 'ceam_dir_delete_resource' );
		global $wpdb;
		$tables      = CEAM_Database::get_table_names();
		$resource_id = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		if ( $resource_id ) {
			$wpdb->delete( $tables['dir_offers'], array( 'resource_id' => $resource_id ) );
			$wpdb->delete( $tables['dir_recommendations'], array( 'resource_id' => $resource_id ) );
			$wpdb->delete( $tables['dir_resources'], array( 'id' => $resource_id ) );
		}
		$this->admin_redirect( 'ceam-directory', 'resource_deleted' );
	}

	/** Set one resource's status from the list or the form: publish, draft or archive, and restore. */
	public function handle_set_status() {
		$this->admin_access( 'ceam_dir_set_status' );
		global $wpdb;
		$tables      = CEAM_Database::get_table_names();
		$resource_id = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		$status      = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		if ( $resource_id && in_array( $status, self::statuses(), true ) ) {
			$wpdb->update( $tables['dir_resources'], array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $resource_id ) );
			$this->admin_redirect( 'ceam-directory', 'resource_status' );
		}
		$this->admin_redirect( 'ceam-directory', 'resource_bad' );
	}

	/** Save one offer from the resource edit screen (insert or update). */
	public function handle_save_offer() {
		$this->admin_access( 'ceam_dir_save_offer' );
		global $wpdb;
		$tables      = CEAM_Database::get_table_names();
		$offer_id    = isset( $_POST['offer_id'] ) ? absint( $_POST['offer_id'] ) : 0;
		$resource_id = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		$input       = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is cleaned in clean_offer_fields().
		$input['resource_id'] = $resource_id;
		if ( isset( $input['last_verified'] ) && '' !== trim( (string) $input['last_verified'] ) && '' === self::normalise_date( $input['last_verified'] ) ) {
			$this->admin_redirect( 'ceam-directory', 'offer_bad', array( 'ceam_dir_edit' => $resource_id ) );
		}
		$clean = self::clean_offer_fields( $input );
		if ( null === $clean || self::over_length_fields( $clean ) ) {
			$this->admin_redirect( 'ceam-directory', 'offer_bad', array( 'ceam_dir_edit' => $resource_id ) );
		}
		$now = current_time( 'mysql' );
		if ( $offer_id ) {
			$clean['updated_at'] = $now;
			$result = $wpdb->update( $tables['dir_offers'], $clean, array( 'id' => $offer_id ) );
		} else {
			$clean['created_at'] = $now;
			$clean['updated_at'] = $now;
			$result = $wpdb->insert( $tables['dir_offers'], $clean );
		}
		if ( false === $result ) {
			$this->admin_redirect( 'ceam-directory', 'offer_bad', array( 'ceam_dir_edit' => $resource_id ) );
		}
		$this->admin_redirect( 'ceam-directory', 'offer_saved', array( 'ceam_dir_edit' => $resource_id ) );
	}

	/** Delete one offer from the resource edit screen. */
	public function handle_delete_offer() {
		$this->admin_access( 'ceam_dir_delete_offer' );
		global $wpdb;
		$tables      = CEAM_Database::get_table_names();
		$offer_id    = isset( $_POST['offer_id'] ) ? absint( $_POST['offer_id'] ) : 0;
		$resource_id = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		if ( $offer_id ) {
			$wpdb->delete( $tables['dir_offers'], array( 'id' => $offer_id ) );
		}
		$this->admin_redirect( 'ceam-directory', 'offer_deleted', array( 'ceam_dir_edit' => $resource_id ) );
	}

	/** Save one organisation from its form (insert or update). */
	public function handle_save_organisation() {
		$this->admin_access( 'ceam_dir_save_organisation' );
		global $wpdb;
		$tables         = CEAM_Database::get_table_names();
		$organisation_id = isset( $_POST['organisation_id'] ) ? absint( $_POST['organisation_id'] ) : 0;
		$clean          = self::clean_organisation_fields( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is cleaned in clean_organisation_fields().
		if ( null === $clean || self::over_length_fields( $clean ) ) {
			$this->admin_redirect( 'ceam-dir-organisations', 'organisation_bad', $organisation_id ? array( 'ceam_dir_edit' => $organisation_id ) : array( 'ceam_dir_edit' => 'new' ) );
		}
		$now = current_time( 'mysql' );
		if ( $organisation_id ) {
			$clean['updated_at'] = $now;
			$result = $wpdb->update( $tables['dir_organisations'], $clean, array( 'id' => $organisation_id ) );
		} else {
			$clean['created_at'] = $now;
			$clean['updated_at'] = $now;
			$result         = $wpdb->insert( $tables['dir_organisations'], $clean );
			$organisation_id = (int) $wpdb->insert_id;
		}
		if ( false === $result ) {
			$this->admin_redirect( 'ceam-dir-organisations', 'organisation_bad', array( 'ceam_dir_edit' => $organisation_id ? $organisation_id : 'new' ) );
		}
		$this->admin_redirect( 'ceam-dir-organisations', 'organisation_saved', array( 'ceam_dir_edit' => $organisation_id ) );
	}

	/**
	 * Delete one organisation: its resources are kept
	 * (their primary organisation link is cleared) and
	 * its offers are removed with it, as the confirm
	 * screen states.
	 */
	public function handle_delete_organisation() {
		$this->admin_access( 'ceam_dir_delete_organisation' );
		global $wpdb;
		$tables          = CEAM_Database::get_table_names();
		$organisation_id = isset( $_POST['organisation_id'] ) ? absint( $_POST['organisation_id'] ) : 0;
		if ( $organisation_id ) {
			$wpdb->delete( $tables['dir_offers'], array( 'organisation_id' => $organisation_id ) );
			$wpdb->update( $tables['dir_resources'], array( 'primary_organisation_id' => 0 ), array( 'primary_organisation_id' => $organisation_id ) );
			$wpdb->delete( $tables['dir_organisations'], array( 'id' => $organisation_id ) );
		}
		$this->admin_redirect( 'ceam-dir-organisations', 'organisation_deleted' );
	}

	/** Save one category from the categories screen (insert or update). */
	public function handle_save_category() {
		$this->admin_access( 'ceam_dir_save_category' );
		global $wpdb;
		$tables     = CEAM_Database::get_table_names();
		$category_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$name       = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' === $name || strlen( $name ) > 120 ) {
			$this->admin_redirect( 'ceam-dir-categories', 'category_bad' );
		}
		$now  = current_time( 'mysql' );
		$data = array( 'name' => $name, 'sort' => isset( $_POST['sort'] ) ? (int) $_POST['sort'] : 0, 'updated_at' => $now );
		if ( $category_id ) {
			$wpdb->update( $tables['dir_categories'], $data, array( 'id' => $category_id ) );
		} else {
			$data['created_at'] = $now;
			$wpdb->insert( $tables['dir_categories'], $data );
		}
		$this->admin_redirect( 'ceam-dir-categories', 'category_saved' );
	}

	/**
	 * Delete one category, with its subcategories: its
	 * resources are kept and simply lose the category,
	 * as the confirm screen states.
	 */
	public function handle_delete_category() {
		$this->admin_access( 'ceam_dir_delete_category' );
		global $wpdb;
		$tables      = CEAM_Database::get_table_names();
		$category_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		if ( $category_id ) {
			$wpdb->update( $tables['dir_resources'], array( 'category_id' => 0, 'subcategory_id' => 0 ), array( 'category_id' => $category_id ) );
			$wpdb->delete( $tables['dir_subcategories'], array( 'category_id' => $category_id ) );
			$wpdb->delete( $tables['dir_categories'], array( 'id' => $category_id ) );
		}
		$this->admin_redirect( 'ceam-dir-categories', 'category_deleted' );
	}

	/** Save one subcategory from the categories screen (insert or update). */
	public function handle_save_subcategory() {
		$this->admin_access( 'ceam_dir_save_subcategory' );
		global $wpdb;
		$tables        = CEAM_Database::get_table_names();
		$subcategory_id = isset( $_POST['subcategory_id'] ) ? absint( $_POST['subcategory_id'] ) : 0;
		$category_id   = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$name          = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' === $name || strlen( $name ) > 120 || ! $category_id || ! self::get_category( $category_id ) ) {
			$this->admin_redirect( 'ceam-dir-categories', 'subcategory_bad' );
		}
		$now  = current_time( 'mysql' );
		$data = array( 'category_id' => $category_id, 'name' => $name, 'sort' => isset( $_POST['sort'] ) ? (int) $_POST['sort'] : 0, 'updated_at' => $now );
		if ( $subcategory_id ) {
			$wpdb->update( $tables['dir_subcategories'], $data, array( 'id' => $subcategory_id ) );
		} else {
			$data['created_at'] = $now;
			$wpdb->insert( $tables['dir_subcategories'], $data );
		}
		$this->admin_redirect( 'ceam-dir-categories', 'subcategory_saved' );
	}

	/** Delete one subcategory: its resources are kept and lose the subcategory. */
	public function handle_delete_subcategory() {
		$this->admin_access( 'ceam_dir_delete_subcategory' );
		global $wpdb;
		$tables         = CEAM_Database::get_table_names();
		$subcategory_id = isset( $_POST['subcategory_id'] ) ? absint( $_POST['subcategory_id'] ) : 0;
		if ( $subcategory_id ) {
			$wpdb->update( $tables['dir_resources'], array( 'subcategory_id' => 0 ), array( 'subcategory_id' => $subcategory_id ) );
			$wpdb->delete( $tables['dir_subcategories'], array( 'id' => $subcategory_id ) );
		}
		$this->admin_redirect( 'ceam-dir-categories', 'subcategory_deleted' );
	}

	/**
	 * The member's recommend toggle: a logged in member
	 * toggles their own row for one published resource,
	 * and is sent back to the directory page they came
	 * from. Nobody can recommend for anybody else: the
	 * user is the signed in account, never a posted
	 * value. Mirrors the calendar's attending tick.
	 */
	public function handle_recommend() {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'Please log in to recommend a resource.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		check_admin_referer( 'ceam_dir_recommend' );
		global $wpdb;
		$tables      = CEAM_Database::get_table_names();
		$resource_id = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		$resource    = $resource_id ? self::get_resource( $resource_id ) : null;
		if ( $resource && 'published' === $resource->status ) {
			$user_id = get_current_user_id();
			if ( self::is_recommending( $resource_id, $user_id ) ) {
				$wpdb->delete( $tables['dir_recommendations'], array( 'resource_id' => $resource_id, 'user_id' => $user_id ) );
			} else {
				$wpdb->insert( $tables['dir_recommendations'], array( 'resource_id' => $resource_id, 'user_id' => $user_id, 'created_at' => current_time( 'mysql' ) ) );
			}
		}
		$return = isset( $_POST['ceam_dir_return'] ) ? esc_url_raw( wp_unslash( $_POST['ceam_dir_return'] ) ) : '';
		$return = wp_validate_redirect( $return, home_url( '/' ) );
		wp_safe_redirect( $return . '#ceam-dir-' . $resource_id );
		exit;
	}

	// ---------------------------------------------------------------
	// CSV import and export: dry run first, then apply
	// ---------------------------------------------------------------

	/** The three import kinds and the file field each one uploads through. */
	public static function import_kinds() {
		return array( 'organisations', 'resources', 'offers' );
	}

	/**
	 * One import kind's headers, in the order the import
	 * screen documents them. These are the refreshed
	 * starter workbook's shapes, so the starter set
	 * itself is the first import.
	 *
	 * @param string $kind organisations, resources or offers.
	 * @return array Header names.
	 */
	public static function import_headers( $kind ) {
		$headers = array(
			'organisations' => array( 'name', 'role', 'website', 'region', 'scope', 'verification_status' ),
			'resources'     => array( 'title', 'type', 'category', 'subcategory', 'description', 'manufacturer', 'model', 'mpn', 'url', 'datasheet_url', 'status', 'organisation' ),
			'offers'        => array( 'resource_title', 'organisation', 'offer_url', 'supplier_part_number', 'pack_quantity', 'minimum_order_quantity', 'offer_status', 'last_verified', 'notes' ),
		);
		return isset( $headers[ $kind ] ) ? $headers[ $kind ] : array();
	}

	/** The header an import file of one kind cannot be read without. */
	private static function import_required_header( $kind ) {
		$required = array( 'organisations' => 'name', 'resources' => 'title', 'offers' => 'resource_title' );
		return isset( $required[ $kind ] ) ? $required[ $kind ] : '';
	}

	/**
	 * Parse an import file of one kind into cleaned
	 * rows and a report, changing nothing. Matching is
	 * worked out against the live tables here so the
	 * report's create and update counts are the apply's
	 * own counts: organisations match on their name,
	 * resources on title and resource URL together,
	 * offers on resource title and organisation name
	 * together. A row is an error when its key field is
	 * empty, when a date cell holds something that is
	 * not a date, or when a field runs past its limit;
	 * errors are reported with their file row numbers
	 * and never reach the apply step.
	 *
	 * @param string $path Uploaded file path.
	 * @param string $kind organisations, resources or offers.
	 * @return array|null rows and report, or null when the file cannot be read.
	 */
	private function parse_import( $path, $kind ) {
		$file = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading the administrator's own upload.
		if ( ! $file ) {
			return null;
		}
		$headers = fgetcsv( $file );
		if ( ! is_array( $headers ) ) {
			fclose( $file );
			return null;
		}
		$headers = array_map( function ( $header ) {
			return strtolower( trim( (string) $header ) );
		}, $headers );
		if ( ! in_array( self::import_required_header( $kind ), $headers, true ) ) {
			fclose( $file );
			return null;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		// The live matching sets, keyed exactly as the
		// apply step will key them.
		$existing_orgs = array();
		foreach ( self::get_organisations() as $organisation ) {
			$existing_orgs[ self::organisation_key( $organisation->name ) ] = (int) $organisation->id;
		}
		$existing_resources = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, title, url FROM {$tables['dir_resources']}" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, no input.
			$existing_resources[ self::resource_key( $row->title, $row->url ) ] = (int) $row->id;
		}
		$existing_offers = array();
		foreach ( (array) $wpdb->get_results( "SELECT f.id, r.title AS resource_title, o.name AS organisation_name FROM {$tables['dir_offers']} f INNER JOIN {$tables['dir_resources']} r ON r.id = f.resource_id INNER JOIN {$tables['dir_organisations']} o ON o.id = f.organisation_id" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
			$existing_offers[ self::offer_key( $row->resource_title, $row->organisation_name ) ] = (int) $row->id;
		}
		$existing_categories = array();
		foreach ( self::get_categories() as $category ) {
			$existing_categories[ self::organisation_key( $category->name ) ] = (int) $category->id;
		}
		$rows     = array();
		$errors   = array();
		$new_orgs = array();
		$new_cats = array();
		$updates  = 0;
		$creates  = 0;
		$line     = 1;
		while ( ( $data = fgetcsv( $file ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.Found -- the standard CSV read loop.
			$line++;
			if ( ! is_array( $data ) || ( 1 === count( $data ) && null === $data[0] ) ) {
				continue;
			}
			$raw = array();
			foreach ( $headers as $index => $header ) {
				$raw[ $header ] = isset( $data[ $index ] ) ? trim( (string) $data[ $index ] ) : '';
			}
			if ( 'organisations' === $kind ) {
				$clean = self::clean_organisation_fields( array(
					'name'                => isset( $raw['name'] ) ? $raw['name'] : '',
					'role'                => isset( $raw['role'] ) ? $raw['role'] : '',
					'website_url'         => isset( $raw['website'] ) ? $raw['website'] : '',
					'region'              => isset( $raw['region'] ) ? $raw['region'] : '',
					'scope'               => isset( $raw['scope'] ) ? $raw['scope'] : '',
					'verification_status' => isset( $raw['verification_status'] ) ? $raw['verification_status'] : '',
				) );
				if ( null === $clean ) {
					$errors[] = sprintf( /* translators: %d: the import file row number. */ __( 'Row %d: no organisation name.', 'cosplay-event-attendees-manager' ), $line );
					continue;
				}
			} elseif ( 'resources' === $kind ) {
				if ( isset( $raw['last_verified'] ) && '' !== $raw['last_verified'] && '' === self::normalise_date( $raw['last_verified'] ) ) {
					$errors[] = sprintf( /* translators: %d: the import file row number. */ __( 'Row %d: the last verified value is not a date.', 'cosplay-event-attendees-manager' ), $line );
					continue;
				}
				$clean = self::clean_resource_fields( array(
					'title'         => isset( $raw['title'] ) ? $raw['title'] : '',
					'type'          => isset( $raw['type'] ) ? $raw['type'] : '',
					'description'   => isset( $raw['description'] ) ? $raw['description'] : '',
					'manufacturer'  => isset( $raw['manufacturer'] ) ? $raw['manufacturer'] : '',
					'model'         => isset( $raw['model'] ) ? $raw['model'] : '',
					'mpn'           => isset( $raw['mpn'] ) ? $raw['mpn'] : '',
					'url'           => isset( $raw['url'] ) ? $raw['url'] : '',
					'datasheet_url' => isset( $raw['datasheet_url'] ) ? $raw['datasheet_url'] : '',
					'status'        => isset( $raw['status'] ) ? $raw['status'] : '',
					'last_verified' => isset( $raw['last_verified'] ) ? $raw['last_verified'] : '',
				) );
				if ( null === $clean ) {
					$errors[] = sprintf( /* translators: %d: the import file row number. */ __( 'Row %d: no resource title.', 'cosplay-event-attendees-manager' ), $line );
					continue;
				}
				$clean['category_name']    = isset( $raw['category'] ) ? $raw['category'] : '';
				$clean['subcategory_name'] = isset( $raw['subcategory'] ) ? $raw['subcategory'] : '';
				$clean['organisation_name'] = isset( $raw['organisation'] ) ? $raw['organisation'] : '';
				if ( '' !== $clean['category_name'] && ! isset( $existing_categories[ self::organisation_key( $clean['category_name'] ) ] ) && ! isset( $new_cats[ self::organisation_key( $clean['category_name'] ) ] ) ) {
					$new_cats[ self::organisation_key( $clean['category_name'] ) ] = $clean['category_name'];
				}
				if ( '' !== $clean['organisation_name'] && ! isset( $existing_orgs[ self::organisation_key( $clean['organisation_name'] ) ] ) && ! isset( $new_orgs[ self::organisation_key( $clean['organisation_name'] ) ] ) ) {
					$new_orgs[ self::organisation_key( $clean['organisation_name'] ) ] = $clean['organisation_name'];
				}
			} else {
				if ( ! isset( $raw['resource_title'] ) || '' === $raw['resource_title'] || ! isset( $raw['organisation'] ) || '' === $raw['organisation'] ) {
					$errors[] = sprintf( /* translators: %d: the import file row number. */ __( 'Row %d: an offer needs its resource title and its organisation name.', 'cosplay-event-attendees-manager' ), $line );
					continue;
				}
				if ( isset( $raw['last_verified'] ) && '' !== $raw['last_verified'] && '' === self::normalise_date( $raw['last_verified'] ) ) {
					$errors[] = sprintf( /* translators: %d: the import file row number. */ __( 'Row %d: the last verified value is not a date.', 'cosplay-event-attendees-manager' ), $line );
					continue;
				}
				$clean = array(
					'resource_title'         => $raw['resource_title'],
					'organisation_name'      => $raw['organisation'],
					'offer_url'              => isset( $raw['offer_url'] ) ? esc_url_raw( $raw['offer_url'] ) : '',
					'supplier_part_number'   => isset( $raw['supplier_part_number'] ) ? sanitize_text_field( $raw['supplier_part_number'] ) : '',
					'pack_quantity'          => isset( $raw['pack_quantity'] ) ? sanitize_text_field( $raw['pack_quantity'] ) : '',
					'minimum_order_quantity' => isset( $raw['minimum_order_quantity'] ) ? sanitize_text_field( $raw['minimum_order_quantity'] ) : '',
					'offer_status'           => self::clean_offer_status( isset( $raw['offer_status'] ) ? $raw['offer_status'] : '' ),
					'last_verified'          => isset( $raw['last_verified'] ) && '' !== $raw['last_verified'] ? self::normalise_date( $raw['last_verified'] ) : null,
					'notes'                  => isset( $raw['notes'] ) ? sanitize_textarea_field( $raw['notes'] ) : '',
				);
				if ( '' !== $clean['organisation_name'] && ! isset( $existing_orgs[ self::organisation_key( $clean['organisation_name'] ) ] ) && ! isset( $new_orgs[ self::organisation_key( $clean['organisation_name'] ) ] ) ) {
					$new_orgs[ self::organisation_key( $clean['organisation_name'] ) ] = $clean['organisation_name'];
				}
			}
			$over = self::over_length_fields( $clean );
			if ( $over ) {
				foreach ( $over as $field => $limit ) {
					$errors[] = sprintf( /* translators: 1: the import file row number, 2: the field name, 3: the character limit. */ __( 'Row %d: %s runs past the %d character limit. Shorten it and import again.', 'cosplay-event-attendees-manager' ), $line, $field, $limit );
				}
				continue;
			}
			if ( 'organisations' === $kind ) {
				$match = isset( $existing_orgs[ self::organisation_key( $clean['name'] ) ] );
			} elseif ( 'resources' === $kind ) {
				$match = isset( $existing_resources[ self::resource_key( $clean['title'], $clean['url'] ) ] );
			} else {
				$match = isset( $existing_offers[ self::offer_key( $clean['resource_title'], $clean['organisation_name'] ) ] );
			}
			if ( $match ) {
				$updates++;
			} else {
				$creates++;
			}
			$rows[] = $clean;
		}
		fclose( $file );
		return array(
			'kind'   => $kind,
			'rows'   => $rows,
			'report' => array(
				'creates'  => $creates,
				'updates'  => $updates,
				'new_orgs' => array_values( $new_orgs ),
				'new_cats' => array_values( $new_cats ),
				'errors'   => $errors,
			),
		);
	}

	/** Upload and dry run an import file of one kind; nothing is written. */
	public function handle_import() {
		$this->admin_access( 'ceam_dir_import' );
		$kind = isset( $_POST['ceam_dir_kind'] ) ? sanitize_key( wp_unslash( $_POST['ceam_dir_kind'] ) ) : '';
		if ( ! in_array( $kind, self::import_kinds(), true ) || ! isset( $_FILES['ceam_dir_csv'] ) || ! isset( $_FILES['ceam_dir_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['ceam_dir_csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the upload is checked as a file, never read as text here.
			$this->admin_redirect( 'ceam-dir-import', 'import_bad' );
		}
		if ( isset( $_FILES['ceam_dir_csv']['size'] ) && (int) $_FILES['ceam_dir_csv']['size'] > 5 * MB_IN_BYTES ) {
			$this->admin_redirect( 'ceam-dir-import', 'import_bad' );
		}
		$parsed = $this->parse_import( $_FILES['ceam_dir_csv']['tmp_name'], $kind ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a filesystem path for the administrator's own upload, opened read only.
		if ( null === $parsed ) {
			$this->admin_redirect( 'ceam-dir-import', 'import_bad' );
		}
		set_transient( self::IMPORT_TRANSIENT . get_current_user_id(), $parsed, HOUR_IN_SECONDS );
		$this->admin_redirect( 'ceam-dir-import', 'import_ready' );
	}

	/**
	 * Apply a waiting dry run, kind by kind. Every
	 * write is checked and counted, and the notice
	 * reports what actually landed (the 0.95.1 rule).
	 * An import never changes an existing resource's
	 * status or its recommendations: matched resources
	 * keep both, and new resources land with the status
	 * their row carries.
	 */
	public function handle_import_apply() {
		$this->admin_access( 'ceam_dir_import_apply' );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$parsed = get_transient( self::IMPORT_TRANSIENT . get_current_user_id() );
		if ( ! is_array( $parsed ) || ! isset( $parsed['rows'], $parsed['kind'] ) || ! in_array( $parsed['kind'], self::import_kinds(), true ) ) {
			$this->admin_redirect( 'ceam-dir-import', 'import_none' );
		}
		$kind    = $parsed['kind'];
		$now     = current_time( 'mysql' );
		$created = 0;
		$updated = 0;
		$failed  = array();
		if ( 'organisations' === $kind ) {
			foreach ( $parsed['rows'] as $row ) {
				$existing = self::find_organisation_by_name( $row['name'] );
				if ( $existing ) {
					$row['updated_at'] = $now;
					$result = $wpdb->update( $tables['dir_organisations'], $row, array( 'id' => (int) $existing->id ) );
					if ( false === $result ) {
						$failed[] = (string) $row['name'];
					} else {
						$updated++;
					}
				} else {
					$row['created_at'] = $now;
					$row['updated_at'] = $now;
					$result = $wpdb->insert( $tables['dir_organisations'], $row );
					if ( false === $result || ! $wpdb->insert_id ) {
						$failed[] = (string) $row['name'];
					} else {
						$created++;
					}
				}
			}
		} elseif ( 'resources' === $kind ) {
			foreach ( $parsed['rows'] as $row ) {
				$category_name    = isset( $row['category_name'] ) ? (string) $row['category_name'] : '';
				$subcategory_name = isset( $row['subcategory_name'] ) ? (string) $row['subcategory_name'] : '';
				$organisation_name = isset( $row['organisation_name'] ) ? (string) $row['organisation_name'] : '';
				unset( $row['category_name'], $row['subcategory_name'], $row['organisation_name'] );
				$category_id = 0;
				if ( '' !== $category_name ) {
					$category = self::find_category_by_name( $category_name );
					if ( ! $category ) {
						$wpdb->insert( $tables['dir_categories'], array( 'name' => $category_name, 'sort' => 0, 'created_at' => $now, 'updated_at' => $now ) );
						$category = self::get_category( (int) $wpdb->insert_id );
					}
					$category_id = $category ? (int) $category->id : 0;
				}
				$subcategory_id = 0;
				if ( $category_id && '' !== $subcategory_name ) {
					$subcategory = self::find_subcategory_by_name( $category_id, $subcategory_name );
					if ( ! $subcategory ) {
						$wpdb->insert( $tables['dir_subcategories'], array( 'category_id' => $category_id, 'name' => $subcategory_name, 'sort' => 0, 'created_at' => $now, 'updated_at' => $now ) );
						$subcategory = self::get_subcategory( (int) $wpdb->insert_id );
					}
					$subcategory_id = $subcategory ? (int) $subcategory->id : 0;
				}
				$row['category_id']    = $category_id;
				$row['subcategory_id'] = $subcategory_id;
				$existing_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['dir_resources']} WHERE LOWER(title) = %s AND LOWER(url) = %s LIMIT 1", strtolower( trim( (string) $row['title'] ) ), strtolower( trim( (string) $row['url'] ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, the values are prepared.
				if ( $existing_id ) {
					$existing = self::get_resource( $existing_id );
					if ( '' !== $organisation_name ) {
						$organisation = self::find_organisation_by_name( $organisation_name );
						if ( ! $organisation ) {
							$wpdb->insert( $tables['dir_organisations'], array( 'name' => $organisation_name, 'role' => '', 'website_url' => '', 'region' => '', 'scope' => '', 'verification_status' => '', 'created_at' => $now, 'updated_at' => $now ) );
							$organisation = self::get_organisation( (int) $wpdb->insert_id );
						}
						$row['primary_organisation_id'] = $organisation ? (int) $organisation->id : 0;
					} else {
						$row['primary_organisation_id'] = $existing ? (int) $existing->primary_organisation_id : 0;
					}
					// An import never changes an existing
					// resource's status or recommendations.
					$row['status']     = $existing ? (string) $existing->status : $row['status'];
					$row['updated_at'] = $now;
					$result = $wpdb->update( $tables['dir_resources'], $row, array( 'id' => $existing_id ) );
					if ( false === $result ) {
						$failed[] = (string) $row['title'];
					} else {
						$updated++;
					}
				} else {
					if ( '' !== $organisation_name ) {
						$organisation = self::find_organisation_by_name( $organisation_name );
						if ( ! $organisation ) {
							$wpdb->insert( $tables['dir_organisations'], array( 'name' => $organisation_name, 'role' => '', 'website_url' => '', 'region' => '', 'scope' => '', 'verification_status' => '', 'created_at' => $now, 'updated_at' => $now ) );
							$organisation = self::get_organisation( (int) $wpdb->insert_id );
						}
						$row['primary_organisation_id'] = $organisation ? (int) $organisation->id : 0;
					}
					$row['created_at'] = $now;
					$row['updated_at'] = $now;
					$result = $wpdb->insert( $tables['dir_resources'], $row );
					if ( false === $result || ! $wpdb->insert_id ) {
						$failed[] = (string) $row['title'];
					} else {
						$created++;
					}
				}
			}
		} else {
			foreach ( $parsed['rows'] as $row ) {
				$resource = null;
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['dir_resources']} WHERE LOWER(title) = %s ORDER BY id ASC", strtolower( trim( (string) $row['resource_title'] ) ) ) ) as $candidate ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
					$resource = $candidate;
					break;
				}
				if ( ! $resource ) {
					$failed[] = (string) $row['resource_title'] . ' (no resource with that title)';
					continue;
				}
				$organisation = self::find_organisation_by_name( $row['organisation_name'] );
				if ( ! $organisation ) {
					$wpdb->insert( $tables['dir_organisations'], array( 'name' => $row['organisation_name'], 'role' => '', 'website_url' => '', 'region' => '', 'scope' => '', 'verification_status' => '', 'created_at' => $now, 'updated_at' => $now ) );
					$organisation = self::get_organisation( (int) $wpdb->insert_id );
				}
				if ( ! $organisation ) {
					$failed[] = (string) $row['resource_title'] . ' (its organisation could not be saved)';
					continue;
				}
				$clean = self::clean_offer_fields( array(
					'resource_id'            => (int) $resource->id,
					'organisation_id'        => (int) $organisation->id,
					'offer_url'              => $row['offer_url'],
					'supplier_part_number'   => $row['supplier_part_number'],
					'pack_quantity'          => $row['pack_quantity'],
					'minimum_order_quantity' => $row['minimum_order_quantity'],
					'offer_status'           => $row['offer_status'],
					'last_verified'          => $row['last_verified'],
					'notes'                  => $row['notes'],
				) );
				if ( null === $clean ) {
					$failed[] = (string) $row['resource_title'];
					continue;
				}
				$existing_offer = $wpdb->get_row( $wpdb->prepare( "SELECT f.* FROM {$tables['dir_offers']} f WHERE f.resource_id = %d AND f.organisation_id = %d LIMIT 1", (int) $resource->id, (int) $organisation->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
				if ( $existing_offer ) {
					$clean['updated_at'] = $now;
					$result = $wpdb->update( $tables['dir_offers'], $clean, array( 'id' => (int) $existing_offer->id ) );
					if ( false === $result ) {
						$failed[] = (string) $row['resource_title'];
					} else {
						$updated++;
					}
				} else {
					$clean['created_at'] = $now;
					$clean['updated_at'] = $now;
					$result = $wpdb->insert( $tables['dir_offers'], $clean );
					if ( false === $result || ! $wpdb->insert_id ) {
						$failed[] = (string) $row['resource_title'];
					} else {
						$created++;
					}
				}
			}
		}
		set_transient( self::IMPORT_RESULT_TRANSIENT . get_current_user_id(), array( 'kind' => $kind, 'created' => $created, 'updated' => $updated, 'failed' => $failed ), 5 * MINUTE_IN_SECONDS );
		delete_transient( self::IMPORT_TRANSIENT . get_current_user_id() );
		$this->admin_redirect( 'ceam-dir-import', $failed ? 'import_partial' : 'import_applied' );
	}

	/**
	 * Export one kind as a CSV download, in exactly the
	 * import shape, so an export can be edited in a
	 * spreadsheet and re-imported, and the whole
	 * directory can be backed up or moved. Archived
	 * resources are left out unless the box is ticked.
	 */
	public function handle_export() {
		$this->admin_access( 'ceam_dir_export' );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$kind   = isset( $_POST['ceam_dir_kind'] ) ? sanitize_key( wp_unslash( $_POST['ceam_dir_kind'] ) ) : '';
		if ( ! in_array( $kind, self::import_kinds(), true ) ) {
			$this->admin_redirect( 'ceam-dir-import', 'import_bad' );
		}
		$include_archived = ! empty( $_POST['ceam_dir_include_archived'] );
		$rows = array();
		if ( 'organisations' === $kind ) {
			foreach ( self::get_organisations() as $organisation ) {
				$rows[] = array( $organisation->name, $organisation->role, $organisation->website_url, $organisation->region, $organisation->scope, $organisation->verification_status );
			}
		} elseif ( 'resources' === $kind ) {
			$filters = $include_archived ? array() : array();
			foreach ( self::query_resources( $filters ) as $resource ) {
				if ( ! $include_archived && 'archived' === $resource->status ) {
					continue;
				}
				$rows[] = array( $resource->title, $resource->type, $resource->category_name ? $resource->category_name : '', $resource->subcategory_name ? $resource->subcategory_name : '', $resource->description, $resource->manufacturer, $resource->model, $resource->mpn, $resource->url, $resource->datasheet_url, $resource->status, $resource->organisation_name ? $resource->organisation_name : '' );
			}
		} else {
			$offers = $wpdb->get_results( "SELECT f.*, r.title AS resource_title, r.status AS resource_status, o.name AS organisation_name FROM {$tables['dir_offers']} f INNER JOIN {$tables['dir_resources']} r ON r.id = f.resource_id INNER JOIN {$tables['dir_organisations']} o ON o.id = f.organisation_id ORDER BY r.title ASC, o.name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
			foreach ( (array) $offers as $offer ) {
				if ( ! $include_archived && 'archived' === $offer->resource_status ) {
					continue;
				}
				$rows[] = array( $offer->resource_title, $offer->organisation_name, $offer->offer_url, $offer->supplier_part_number, $offer->pack_quantity, $offer->minimum_order_quantity, $offer->offer_status, $offer->last_verified ? $offer->last_verified : '', $offer->notes );
			}
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ceam-directory-' . $kind . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the export stream itself.
		fputcsv( $out, self::import_headers( $kind ) );
		foreach ( $rows as $row ) {
			fputcsv( $out, $row );
		}
		fclose( $out );
		exit;
	}

	// ---------------------------------------------------------------
	// Admin screens (plain WordPress style, as everywhere in CEAM admin)
	// ---------------------------------------------------------------

	/** The screen's notice, from the message key a handler left in the address, plus any one off note. */
	private function render_admin_notice() {
		$key  = isset( $_GET['ceam_dir_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_dir_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which notice to show.
		$text = $key ? $this->message( $key ) : '';
		if ( in_array( $key, array( 'import_applied', 'import_partial' ), true ) ) {
			// The apply handler leaves the counted outcome
			// behind; the notice reports what actually
			// landed (0.95.1).
			$result = get_transient( self::IMPORT_RESULT_TRANSIENT . get_current_user_id() );
			if ( is_array( $result ) && isset( $result['created'], $result['updated'], $result['failed'], $result['kind'] ) ) {
				delete_transient( self::IMPORT_RESULT_TRANSIENT . get_current_user_id() );
				if ( $result['failed'] ) {
					$text = sprintf( /* translators: 1: rows created, 2: rows updated, 3: rows that failed, 4: their names. */ __( 'Import finished with failures: %1$d new rows created, %2$d existing rows updated, and %3$d rows NOT imported: %4$s. Nothing else was held back; fix those rows and import them again.', 'cosplay-event-attendees-manager' ), (int) $result['created'], (int) $result['updated'], count( $result['failed'] ), implode( ', ', $result['failed'] ) );
				} else {
					$text = sprintf( /* translators: 1: rows created, 2: rows updated, 3: the import kind. */ __( 'Import applied: %1$d new %3$s created, %2$d existing %3$s updated.', 'cosplay-event-attendees-manager' ), (int) $result['created'], (int) $result['updated'], (string) $result['kind'] );
				}
			}
		}
		if ( '' !== $text ) {
			$class = false !== strpos( $key, 'bad' ) || false !== strpos( $key, 'none' ) || false !== strpos( $key, 'partial' ) ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( $text ) . '</p></div>';
		}
		$note = get_transient( self::NOTE_TRANSIENT . get_current_user_id() );
		if ( is_string( $note ) && '' !== $note ) {
			delete_transient( self::NOTE_TRANSIENT . get_current_user_id() );
			echo '<div class="notice notice-warning"><p>' . esc_html( $note ) . '</p></div>';
		}
	}

	/** A screen's opening guard: capability first, then the wrap, tabs, heading and notice. */
	private function screen_open( $slug, $heading ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		echo '<div class="wrap">';
		CEAM_Admin_Navigation::render_tabs( $slug );
		echo '<h1>' . esc_html( $heading ) . '</h1>';
		$this->render_admin_notice();
		if ( ! self::db_ready() ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The directory database is not ready yet.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return false;
		}
		return true;
	}

	/** The Directory screen: the resources list, the edit form and the delete check. */
	public function render_resources_screen() {
		if ( ! $this->screen_open( 'ceam-directory', __( 'Maker Resource Directory', 'cosplay-event-attendees-manager' ) ) ) {
			return;
		}
		$edit   = isset( $_GET['ceam_dir_edit'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_dir_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which form to show.
		$delete = isset( $_GET['ceam_dir_delete'] ) ? absint( $_GET['ceam_dir_delete'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the delete check asks before anything is deleted, and the deletion itself is a nonce protected post.
		if ( '' !== $edit ) {
			$this->render_resource_form( 'new' === $edit ? 0 : absint( $edit ) );
		} elseif ( $delete ) {
			$this->render_resource_delete( $delete );
		} else {
			$this->render_resources_list();
		}
		echo '</div>';
	}

	/** The resources list with its filters, the upkeep list's home. */
	private function render_resources_list() {
		$search      = isset( $_GET['ceam_dir_q'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_dir_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filters.
		$category    = isset( $_GET['ceam_dir_category'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_dir_category'] ) ) : '';
		$subcategory = isset( $_GET['ceam_dir_subcategory'] ) ? absint( $_GET['ceam_dir_subcategory'] ) : 0;
		$type        = isset( $_GET['ceam_dir_type'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_dir_type'] ) ) : '';
		$organisation = 0;
		if ( isset( $_GET['ceam_dir_org'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filter, a supplier slug.
			$org_slug = sanitize_text_field( wp_unslash( $_GET['ceam_dir_org'] ) );
			foreach ( self::get_organisations() as $org_row ) {
				if ( sanitize_title( $org_row->name ) === $org_slug ) {
					$organisation = (int) $org_row->id;
					break;
				}
			}
		}
		$status      = isset( $_GET['ceam_dir_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_dir_status'] ) ) : '';
		$derived     = isset( $_GET['ceam_dir_derived'] ) ? sanitize_key( wp_unslash( $_GET['ceam_dir_derived'] ) ) : '';
		$page_no     = isset( $_GET['ceam_dir_page'] ) ? max( 1, absint( $_GET['ceam_dir_page'] ) ) : 1;
		$filters     = array( 'search' => $search, 'type' => $type, 'subcategory_id' => $subcategory, 'status' => $status );
		if ( 'none' === $category ) {
			$filters['uncategorised'] = 1;
		} elseif ( '' !== $category ) {
			$filters['category_id'] = absint( $category );
		}
		$rows     = self::query_resources( $filters );
		$filtered = array();
		foreach ( $rows as $row ) {
			$row->_review = self::review_due( $row );
			$row->_recs   = self::recommendation_count( (int) $row->id );
			if ( 'review' === $derived && ! $row->_review ) {
				continue;
			}
			$filtered[] = $row;
		}
		$per_page = 50;
		$total    = count( $filtered );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$page_no  = min( $page_no, $pages );
		$visible  = array_slice( $filtered, ( $page_no - 1 ) * $per_page, $per_page );
		$base     = admin_url( 'admin.php?page=ceam-directory' );
		?>
		<p><?php esc_html_e( 'Cosplay Allstars own directory of maker resources. Draft and archived entries never show in public. The Review due filter lists published entries that have not been verified inside the review period set on the Directory settings tab.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'ceam_dir_edit', 'new', $base ) ); ?>"><?php esc_html_e( 'Add resource', 'cosplay-event-attendees-manager' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-dir-import' ) ); ?>"><?php esc_html_e( 'Import and export', 'cosplay-event-attendees-manager' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-dir-organisations' ) ); ?>"><?php esc_html_e( 'Organisations', 'cosplay-event-attendees-manager' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-dir-categories' ) ); ?>"><?php esc_html_e( 'Categories', 'cosplay-event-attendees-manager' ); ?></a></p>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="ceam-directory">
			<p>
			<input type="search" name="ceam_dir_q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search title, maker, model, organisation', 'cosplay-event-attendees-manager' ); ?>">
			<select name="ceam_dir_category"><option value=""><?php esc_html_e( 'All categories', 'cosplay-event-attendees-manager' ); ?></option><option value="none"<?php selected( $category, 'none' ); ?>><?php esc_html_e( 'Uncategorised', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::get_categories() as $cat ) : ?><option value="<?php echo esc_attr( $cat->id ); ?>"<?php selected( $category, (string) $cat->id ); ?>><?php echo esc_html( $cat->name ); ?></option><?php endforeach; ?>
			</select>
			<select name="ceam_dir_subcategory"><option value="0"><?php esc_html_e( 'All subcategories', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::get_categories() as $cat ) : ?><optgroup label="<?php echo esc_attr( $cat->name ); ?>"><?php foreach ( self::get_subcategories( (int) $cat->id ) as $sub ) : ?><option value="<?php echo esc_attr( $sub->id ); ?>"<?php selected( $subcategory, (int) $sub->id ); ?>><?php echo esc_html( $sub->name ); ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
			</select>
			<select name="ceam_dir_type"><option value=""><?php esc_html_e( 'All types', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::types() as $type_name ) : ?><option value="<?php echo esc_attr( $type_name ); ?>"<?php selected( $type, $type_name ); ?>><?php echo esc_html( $type_name ); ?></option><?php endforeach; ?>
			</select>
			<select name="ceam_dir_status"><option value=""><?php esc_html_e( 'Any status', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( array( 'draft' => __( 'Draft', 'cosplay-event-attendees-manager' ), 'published' => __( 'Published', 'cosplay-event-attendees-manager' ), 'archived' => __( 'Archived', 'cosplay-event-attendees-manager' ) ) as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
			</select>
			<select name="ceam_dir_derived"><option value=""><?php esc_html_e( 'Any review state', 'cosplay-event-attendees-manager' ); ?></option><option value="review"<?php selected( $derived, 'review' ); ?>><?php esc_html_e( 'Review due', 'cosplay-event-attendees-manager' ); ?></option></select>
			<?php submit_button( __( 'Filter', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</p>
		</form>
		<p><?php echo esc_html( sprintf( /* translators: %d: the number of resources matching the filters. */ _n( '%d resource', '%d resources', $total, 'cosplay-event-attendees-manager' ), $total ) ); ?></p>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Resource', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Type', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Category', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Organisation', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Recommended', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Verified', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $visible ) : ?>
				<tr><td colspan="8"><?php esc_html_e( 'No resources match those filters.', 'cosplay-event-attendees-manager' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $visible as $row ) : ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( add_query_arg( 'ceam_dir_edit', (int) $row->id, $base ) ); ?>"><?php echo esc_html( $row->title ); ?></a></strong></td>
					<td><?php echo esc_html( $row->type ); ?></td>
					<td><?php echo esc_html( trim( ( $row->category_name ? $row->category_name : '' ) . ( $row->subcategory_name ? ' / ' . $row->subcategory_name : '' ) ) ); ?></td>
					<td><?php echo esc_html( $row->organisation_name ? $row->organisation_name : '' ); ?></td>
					<td><?php echo esc_html( ucfirst( $row->status ) ); ?><?php if ( $row->_review ) : ?> <em><?php esc_html_e( 'Review due', 'cosplay-event-attendees-manager' ); ?></em><?php endif; ?></td>
					<td><?php echo esc_html( (string) $row->_recs ); ?></td>
					<td><?php echo esc_html( $row->last_verified ? $row->last_verified : '' ); ?></td>
					<td><a href="<?php echo esc_url( add_query_arg( 'ceam_dir_edit', (int) $row->id, $base ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a>
					<?php if ( 'archived' !== $row->status ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
						<input type="hidden" name="action" value="ceam_dir_set_status">
						<input type="hidden" name="resource_id" value="<?php echo esc_attr( $row->id ); ?>">
						<input type="hidden" name="status" value="archived">
						<?php wp_nonce_field( 'ceam_dir_set_status' ); ?>
						<button type="submit" class="button-link"><?php esc_html_e( 'Archive', 'cosplay-event-attendees-manager' ); ?></button>
					</form>
					<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
						<input type="hidden" name="action" value="ceam_dir_set_status">
						<input type="hidden" name="resource_id" value="<?php echo esc_attr( $row->id ); ?>">
						<input type="hidden" name="status" value="draft">
						<?php wp_nonce_field( 'ceam_dir_set_status' ); ?>
						<button type="submit" class="button-link"><?php esc_html_e( 'Restore to draft', 'cosplay-event-attendees-manager' ); ?></button>
					</form>
					<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $pages > 1 ) : ?>
		<p><?php for ( $p = 1; $p <= $pages; $p++ ) : ?><?php if ( $p === $page_no ) : ?><strong><?php echo esc_html( (string) $p ); ?></strong> <?php else : ?><a href="<?php echo esc_url( add_query_arg( array_merge( $_GET, array( 'ceam_dir_page' => $p ) ), $base ) ); ?>"><?php echo esc_html( (string) $p ); ?></a> <?php endif; ?><?php endfor; ?></p>
		<?php endif; ?>
		<?php
	}

	/** The resource edit form, for a new resource (ID 0) or an existing one, with its offers. */
	private function render_resource_form( $resource_id ) {
		$resource = $resource_id ? self::get_resource( $resource_id ) : null;
		$base     = admin_url( 'admin.php?page=ceam-directory' );
		$field    = function ( $name ) use ( $resource ) {
			return $resource && isset( $resource->$name ) ? $resource->$name : '';
		};
		?>
		<p><a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Back to the directory list', 'cosplay-event-attendees-manager' ); ?></a></p>
		<h2><?php echo esc_html( $resource ? sprintf( /* translators: %s: the resource title. */ __( 'Edit %s', 'cosplay-event-attendees-manager' ), $resource->title ) : __( 'Add a resource', 'cosplay-event-attendees-manager' ) ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_dir_save_resource">
			<input type="hidden" name="resource_id" value="<?php echo esc_attr( $resource_id ); ?>">
			<?php wp_nonce_field( 'ceam_dir_save_resource' ); ?>
			<table class="form-table"><tbody>
			<tr><th scope="row"><label for="ceam_dir_title"><?php esc_html_e( 'Title', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_dir_title" name="title" value="<?php echo esc_attr( $field( 'title' ) ); ?>" required></td></tr>
			<tr><th scope="row"><label for="ceam_dir_type"><?php esc_html_e( 'Type', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_dir_type" name="type">
			<?php foreach ( self::types() as $type_name ) : ?><option value="<?php echo esc_attr( $type_name ); ?>"<?php selected( $field( 'type' ) ? (string) $field( 'type' ) : 'Reference', $type_name ); ?>><?php echo esc_html( $type_name ); ?></option><?php endforeach; ?>
			</select></td></tr>
			<tr><th scope="row"><label for="ceam_dir_category"><?php esc_html_e( 'Category', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_dir_category" name="category_id"><option value="0"><?php esc_html_e( 'No category', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::get_categories() as $cat ) : ?><option value="<?php echo esc_attr( $cat->id ); ?>"<?php selected( (int) $field( 'category_id' ), (int) $cat->id ); ?>><?php echo esc_html( $cat->name ); ?></option><?php endforeach; ?>
			</select> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-dir-categories' ) ); ?>"><?php esc_html_e( 'Manage categories', 'cosplay-event-attendees-manager' ); ?></a></td></tr>
			<tr><th scope="row"><label for="ceam_dir_subcategory"><?php esc_html_e( 'Subcategory', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_dir_subcategory" name="subcategory_id"><option value="0"><?php esc_html_e( 'No subcategory', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::get_categories() as $cat ) : ?><optgroup label="<?php echo esc_attr( $cat->name ); ?>"><?php foreach ( self::get_subcategories( (int) $cat->id ) as $sub ) : ?><option value="<?php echo esc_attr( $sub->id ); ?>" data-ceam-dir-category="<?php echo esc_attr( $cat->id ); ?>"<?php selected( (int) $field( 'subcategory_id' ), (int) $sub->id ); ?>><?php echo esc_html( $sub->name ); ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
			</select><br><span class="description"><?php esc_html_e( 'The list narrows to the chosen category where the script is available; a subcategory saved outside its category is stored as no subcategory.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
			<tr><th scope="row"><label for="ceam_dir_description"><?php esc_html_e( 'Description', 'cosplay-event-attendees-manager' ); ?></label></th><td><textarea class="large-text" rows="4" id="ceam_dir_description" name="description"><?php echo esc_textarea( $field( 'description' ) ); ?></textarea><br><span class="description"><?php esc_html_e( 'Our own words about the resource, shown in full in the details view and cut on the card.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
			<tr><th scope="row"><label for="ceam_dir_manufacturer"><?php esc_html_e( 'Maker or manufacturer', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_dir_manufacturer" name="manufacturer" value="<?php echo esc_attr( $field( 'manufacturer' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_dir_model"><?php esc_html_e( 'Model', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_dir_model" name="model" value="<?php echo esc_attr( $field( 'model' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_dir_mpn"><?php esc_html_e( 'Manufacturer part number', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_dir_mpn" name="mpn" value="<?php echo esc_attr( $field( 'mpn' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_dir_url"><?php esc_html_e( 'Resource page', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" id="ceam_dir_url" name="url" value="<?php echo esc_attr( $field( 'url' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_dir_datasheet"><?php esc_html_e( 'Datasheet page', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" id="ceam_dir_datasheet" name="datasheet_url" value="<?php echo esc_attr( $field( 'datasheet_url' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_dir_org"><?php esc_html_e( 'Primary organisation', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_dir_org" name="primary_organisation_id"><option value="0"><?php esc_html_e( 'No organisation', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::get_organisations() as $org ) : ?><option value="<?php echo esc_attr( $org->id ); ?>"<?php selected( (int) $field( 'primary_organisation_id' ), (int) $org->id ); ?>><?php echo esc_html( $org->name ); ?></option><?php endforeach; ?>
			</select> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-dir-organisations' ) ); ?>"><?php esc_html_e( 'Manage organisations', 'cosplay-event-attendees-manager' ); ?></a></td></tr>
			<tr><th scope="row"><label for="ceam_dir_verified"><?php esc_html_e( 'Last verified', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="date" id="ceam_dir_verified" name="last_verified" value="<?php echo esc_attr( $field( 'last_verified' ) ); ?>"> <label><input type="checkbox" name="verified_now" value="1"> <?php esc_html_e( 'I have verified this entry today', 'cosplay-event-attendees-manager' ); ?></label></td></tr>
			<tr><th scope="row"><label for="ceam_dir_status"><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_dir_status" name="status"><option value="draft"<?php selected( (string) $field( 'status' ), 'draft' ); ?>><?php esc_html_e( 'Draft (never public)', 'cosplay-event-attendees-manager' ); ?></option><option value="published"<?php selected( (string) $field( 'status' ), 'published' ); ?>><?php esc_html_e( 'Published', 'cosplay-event-attendees-manager' ); ?></option><option value="archived"<?php selected( (string) $field( 'status' ), 'archived' ); ?>><?php esc_html_e( 'Archived (hidden, kept on record)', 'cosplay-event-attendees-manager' ); ?></option></select></td></tr>
			</tbody></table>
			<?php submit_button( __( 'Save resource', 'cosplay-event-attendees-manager' ) ); ?>
		</form>
		<script>
		jQuery(function ($) {
			var category = $('#ceam_dir_category'), subcategory = $('#ceam_dir_subcategory');
			function narrow() {
				var chosen = category.val();
				subcategory.find('option[data-ceam-dir-category]').each(function () {
					var own = $(this).attr('data-ceam-dir-category');
					$(this).prop('disabled', '0' !== chosen && own !== chosen);
				});
				if (subcategory.find('option:selected').prop('disabled')) { subcategory.val('0'); }
			}
			category.on('change', narrow);
			narrow();
		});
		</script>
		<?php if ( $resource ) : ?>
		<hr>
		<h2><?php esc_html_e( 'Offers for this resource', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'An offer is a supplier, a link and a last verified date. The directory carries no prices. Offer notes are admin only and never show in public.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php foreach ( self::get_offers_for_resource( $resource_id ) as $offer ) : ?>
			<?php $this->render_offer_form( $resource_id, $offer ); ?>
		<?php endforeach; ?>
		<h3><?php esc_html_e( 'Add an offer', 'cosplay-event-attendees-manager' ); ?></h3>
		<?php $this->render_offer_form( $resource_id, null ); ?>
		<hr>
		<p><a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_dir_delete', $resource_id, $base ) ); ?>"><?php esc_html_e( 'Delete this resource', 'cosplay-event-attendees-manager' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	/** One offer's edit form on the resource screen, or the blank add form when the offer is null. */
	private function render_offer_form( $resource_id, $offer ) {
		$ofield = function ( $name ) use ( $offer ) {
			return $offer && isset( $offer->$name ) ? $offer->$name : '';
		};
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="border:1px solid #ccd0d4;padding:0.5em 1em 1em;margin-bottom:1em;">
			<input type="hidden" name="action" value="ceam_dir_save_offer">
			<input type="hidden" name="resource_id" value="<?php echo esc_attr( $resource_id ); ?>">
			<input type="hidden" name="offer_id" value="<?php echo esc_attr( $offer ? (int) $offer->id : 0 ); ?>">
			<?php wp_nonce_field( 'ceam_dir_save_offer' ); ?>
			<table class="form-table"><tbody>
			<tr><th scope="row"><label><?php esc_html_e( 'Organisation', 'cosplay-event-attendees-manager' ); ?></label></th><td><select name="organisation_id"><option value="0"><?php esc_html_e( 'Choose an organisation', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::get_organisations() as $org ) : ?><option value="<?php echo esc_attr( $org->id ); ?>"<?php selected( (int) $ofield( 'organisation_id' ), (int) $org->id ); ?>><?php echo esc_html( $org->name ); ?></option><?php endforeach; ?>
			</select></td></tr>
			<tr><th scope="row"><label><?php esc_html_e( 'Offer page', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" name="offer_url" value="<?php echo esc_attr( $ofield( 'offer_url' ) ); ?>"></td></tr>
			<tr><th scope="row"><label><?php esc_html_e( 'Supplier part number', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" name="supplier_part_number" value="<?php echo esc_attr( $ofield( 'supplier_part_number' ) ); ?>"></td></tr>
			<tr><th scope="row"><label><?php esc_html_e( 'Pack quantity', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" name="pack_quantity" value="<?php echo esc_attr( $ofield( 'pack_quantity' ) ); ?>"> <label><?php esc_html_e( 'Minimum order', 'cosplay-event-attendees-manager' ); ?></label> <input type="text" name="minimum_order_quantity" value="<?php echo esc_attr( $ofield( 'minimum_order_quantity' ) ); ?>"></td></tr>
			<tr><th scope="row"><label><?php esc_html_e( 'Offer status', 'cosplay-event-attendees-manager' ); ?></label></th><td><select name="offer_status">
			<?php foreach ( array( 'active' => __( 'Active', 'cosplay-event-attendees-manager' ), 'lead' => __( 'Catalogue lead', 'cosplay-event-attendees-manager' ), 'discontinued' => __( 'Discontinued', 'cosplay-event-attendees-manager' ) ) as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $ofield( 'offer_status' ) ? (string) $ofield( 'offer_status' ) : 'active', $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
			</select></td></tr>
			<tr><th scope="row"><label><?php esc_html_e( 'Last verified', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="date" name="last_verified" value="<?php echo esc_attr( $ofield( 'last_verified' ) ); ?>"></td></tr>
			<tr><th scope="row"><label><?php esc_html_e( 'Notes (admin only)', 'cosplay-event-attendees-manager' ); ?></label></th><td><textarea class="large-text" rows="2" name="notes"><?php echo esc_textarea( $ofield( 'notes' ) ); ?></textarea></td></tr>
			</tbody></table>
			<?php submit_button( $offer ? __( 'Save offer', 'cosplay-event-attendees-manager' ) : __( 'Add offer', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			<?php if ( $offer ) : ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
				<input type="hidden" name="action" value="ceam_dir_delete_offer">
				<input type="hidden" name="resource_id" value="<?php echo esc_attr( $resource_id ); ?>">
				<input type="hidden" name="offer_id" value="<?php echo esc_attr( (int) $offer->id ); ?>">
				<?php wp_nonce_field( 'ceam_dir_delete_offer' ); ?>
				<?php submit_button( __( 'Delete offer', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			<?php endif; ?>
		</form>
		<?php
	}

	/** The delete check for one resource, on the calendar pattern. */
	private function render_resource_delete( $resource_id ) {
		$resource = self::get_resource( $resource_id );
		$base     = admin_url( 'admin.php?page=ceam-directory' );
		if ( ! $resource ) {
			echo '<p>' . esc_html__( 'That resource no longer exists.', 'cosplay-event-attendees-manager' ) . '</p><p><a href="' . esc_url( $base ) . '">' . esc_html__( 'Back to the directory list', 'cosplay-event-attendees-manager' ) . '</a></p>';
			return;
		}
		?>
		<h2><?php echo esc_html( sprintf( /* translators: %s: the resource title. */ __( 'Delete %s?', 'cosplay-event-attendees-manager' ), $resource->title ) ); ?></h2>
		<p><?php echo esc_html( sprintf( /* translators: 1: the number of offers, 2: the number of recommendations. */ __( 'This deletes the resource, its %1$d offers and its %2$d recommendations. It cannot be undone. To hide a resource while keeping its record, archive it instead.', 'cosplay-event-attendees-manager' ), count( self::get_offers_for_resource( $resource_id ) ), self::recommendation_count( $resource_id ) ) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_dir_delete_resource">
			<input type="hidden" name="resource_id" value="<?php echo esc_attr( $resource_id ); ?>">
			<?php wp_nonce_field( 'ceam_dir_delete_resource' ); ?>
			<?php submit_button( __( 'Delete the resource', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_dir_edit', $resource_id, $base ) ); ?>"><?php esc_html_e( 'Keep it', 'cosplay-event-attendees-manager' ); ?></a>
		</form>
		<?php
	}

	/** The Organisations screen: the list, the edit form and the delete check. */
	public function render_organisations_screen() {
		if ( ! $this->screen_open( 'ceam-dir-organisations', __( 'Directory organisations', 'cosplay-event-attendees-manager' ) ) ) {
			return;
		}
		$base   = admin_url( 'admin.php?page=ceam-dir-organisations' );
		$edit   = isset( $_GET['ceam_dir_edit'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_dir_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which form to show.
		$delete = isset( $_GET['ceam_dir_delete'] ) ? absint( $_GET['ceam_dir_delete'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the delete check asks first.
		if ( $delete ) {
			$organisation = self::get_organisation( $delete );
			?>
			<h2><?php echo esc_html( $organisation ? sprintf( /* translators: %s: the organisation name. */ __( 'Delete %s?', 'cosplay-event-attendees-manager' ), $organisation->name ) : __( 'That organisation no longer exists.', 'cosplay-event-attendees-manager' ) ); ?></h2>
			<?php if ( $organisation ) : ?>
			<p><?php esc_html_e( 'The organisation is deleted and its offers are removed with it. Its resources are kept and simply show no primary organisation until they are given one.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_dir_delete_organisation">
				<input type="hidden" name="organisation_id" value="<?php echo esc_attr( $delete ); ?>">
				<?php wp_nonce_field( 'ceam_dir_delete_organisation' ); ?>
				<?php submit_button( __( 'Delete the organisation', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Keep it', 'cosplay-event-attendees-manager' ); ?></a>
			</form>
			<?php endif; ?>
			<?php
		} elseif ( '' !== $edit ) {
			$organisation = 'new' === $edit ? null : self::get_organisation( absint( $edit ) );
			$ofield = function ( $name ) use ( $organisation ) {
				return $organisation && isset( $organisation->$name ) ? $organisation->$name : '';
			};
			?>
			<p><a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Back to the organisations list', 'cosplay-event-attendees-manager' ); ?></a></p>
			<h2><?php echo esc_html( $organisation ? sprintf( /* translators: %s: the organisation name. */ __( 'Edit %s', 'cosplay-event-attendees-manager' ), $organisation->name ) : __( 'Add an organisation', 'cosplay-event-attendees-manager' ) ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_dir_save_organisation">
				<input type="hidden" name="organisation_id" value="<?php echo esc_attr( $organisation ? (int) $organisation->id : 0 ); ?>">
				<?php wp_nonce_field( 'ceam_dir_save_organisation' ); ?>
				<table class="form-table"><tbody>
				<tr><th scope="row"><label for="ceam_dir_org_name"><?php esc_html_e( 'Organisation name', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_dir_org_name" name="name" value="<?php echo esc_attr( $ofield( 'name' ) ); ?>" required></td></tr>
				<tr><th scope="row"><label for="ceam_dir_org_role"><?php esc_html_e( 'Role', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_dir_org_role" name="role" value="<?php echo esc_attr( $ofield( 'role' ) ); ?>"><br><span class="description"><?php esc_html_e( 'For example: Supplier, Manufacturer, Educator, Service provider.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
				<tr><th scope="row"><label for="ceam_dir_org_website"><?php esc_html_e( 'Website', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" id="ceam_dir_org_website" name="website_url" value="<?php echo esc_attr( $ofield( 'website_url' ) ); ?>"></td></tr>
				<tr><th scope="row"><label for="ceam_dir_org_region"><?php esc_html_e( 'Region', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_dir_org_region" name="region" value="<?php echo esc_attr( $ofield( 'region' ) ); ?>"><br><span class="description"><?php esc_html_e( 'Free text: UK, US, International, a town, whatever describes where they are.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
				<tr><th scope="row"><label for="ceam_dir_org_scope"><?php esc_html_e( 'Scope or product range', 'cosplay-event-attendees-manager' ); ?></label></th><td><textarea class="large-text" rows="3" id="ceam_dir_org_scope" name="scope"><?php echo esc_textarea( $ofield( 'scope' ) ); ?></textarea></td></tr>
				<tr><th scope="row"><label for="ceam_dir_org_verification"><?php esc_html_e( 'Verification status', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="large-text" id="ceam_dir_org_verification" name="verification_status" value="<?php echo esc_attr( $ofield( 'verification_status' ) ); ?>"><br><span class="description"><?php esc_html_e( 'Admin only: how this organisation was checked, for example "Provider site reviewed". Never shown in public.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
				</tbody></table>
				<?php submit_button( __( 'Save organisation', 'cosplay-event-attendees-manager' ) ); ?>
			</form>
			<?php if ( $organisation ) : ?>
			<p><a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_dir_delete', (int) $organisation->id, $base ) ); ?>"><?php esc_html_e( 'Delete this organisation', 'cosplay-event-attendees-manager' ); ?></a></p>
			<?php endif; ?>
			<?php
		} else {
			global $wpdb;
			$tables = CEAM_Database::get_table_names();
			$resource_counts = array();
			foreach ( (array) $wpdb->get_results( "SELECT primary_organisation_id, COUNT(*) AS total FROM {$tables['dir_resources']} GROUP BY primary_organisation_id" ) as $count_row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself and there is no input.
				$resource_counts[ (int) $count_row->primary_organisation_id ] = (int) $count_row->total;
			}
			$offer_counts = array();
			foreach ( (array) $wpdb->get_results( "SELECT organisation_id, COUNT(*) AS total FROM {$tables['dir_offers']} GROUP BY organisation_id" ) as $count_row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
				$offer_counts[ (int) $count_row->organisation_id ] = (int) $count_row->total;
			}
			?>
			<p><?php esc_html_e( 'One record per organisation, reused across every resource it supplies: its website and region are set once here and show wherever its offers appear.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'ceam_dir_edit', 'new', $base ) ); ?>"><?php esc_html_e( 'Add organisation', 'cosplay-event-attendees-manager' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-directory' ) ); ?>"><?php esc_html_e( 'Resources', 'cosplay-event-attendees-manager' ); ?></a></p>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Organisation', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Role', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Region', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Website', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Resources', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Offers', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
				<?php $organisations = self::get_organisations(); ?>
				<?php if ( ! $organisations ) : ?><tr><td colspan="7"><?php esc_html_e( 'No organisations yet.', 'cosplay-event-attendees-manager' ); ?></td></tr><?php endif; ?>
				<?php foreach ( $organisations as $organisation ) : ?>
					<tr>
						<td><strong><a href="<?php echo esc_url( add_query_arg( 'ceam_dir_edit', (int) $organisation->id, $base ) ); ?>"><?php echo esc_html( $organisation->name ); ?></a></strong></td>
						<td><?php echo esc_html( $organisation->role ); ?></td>
						<td><?php echo esc_html( $organisation->region ); ?></td>
						<td><?php if ( $organisation->website_url ) : ?><a href="<?php echo esc_url( $organisation->website_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $organisation->website_url ); ?></a><?php endif; ?></td>
						<td><?php echo esc_html( (string) ( isset( $resource_counts[ (int) $organisation->id ] ) ? $resource_counts[ (int) $organisation->id ] : 0 ) ); ?></td>
						<td><?php echo esc_html( (string) ( isset( $offer_counts[ (int) $organisation->id ] ) ? $offer_counts[ (int) $organisation->id ] : 0 ) ); ?></td>
						<td><a href="<?php echo esc_url( add_query_arg( 'ceam_dir_edit', (int) $organisation->id, $base ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
		}
		echo '</div>';
	}

	/** The Categories screen: the admin managed taxonomy lists, their edit forms and delete checks. */
	public function render_categories_screen() {
		if ( ! $this->screen_open( 'ceam-dir-categories', __( 'Directory categories', 'cosplay-event-attendees-manager' ) ) ) {
			return;
		}
		$base        = admin_url( 'admin.php?page=ceam-dir-categories' );
		$cat_delete  = isset( $_GET['ceam_dir_cat_delete'] ) ? absint( $_GET['ceam_dir_cat_delete'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the delete check asks first.
		$sub_delete  = isset( $_GET['ceam_dir_sub_delete'] ) ? absint( $_GET['ceam_dir_sub_delete'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the delete check asks first.
		if ( $cat_delete ) {
			$category = self::get_category( $cat_delete );
			?>
			<h2><?php echo esc_html( $category ? sprintf( /* translators: %s: the category name. */ __( 'Delete %s?', 'cosplay-event-attendees-manager' ), $category->name ) : __( 'That category no longer exists.', 'cosplay-event-attendees-manager' ) ); ?></h2>
			<?php if ( $category ) : ?>
			<p><?php esc_html_e( 'The category and its subcategories are deleted. Its resources are kept and simply show no category until they are given one.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_dir_delete_category">
				<input type="hidden" name="category_id" value="<?php echo esc_attr( $cat_delete ); ?>">
				<?php wp_nonce_field( 'ceam_dir_delete_category' ); ?>
				<?php submit_button( __( 'Delete the category', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Keep it', 'cosplay-event-attendees-manager' ); ?></a>
			</form>
			<?php endif; ?>
			<?php
			echo '</div>';
			return;
		}
		if ( $sub_delete ) {
			$subcategory = self::get_subcategory( $sub_delete );
			?>
			<h2><?php echo esc_html( $subcategory ? sprintf( /* translators: %s: the subcategory name. */ __( 'Delete %s?', 'cosplay-event-attendees-manager' ), $subcategory->name ) : __( 'That subcategory no longer exists.', 'cosplay-event-attendees-manager' ) ); ?></h2>
			<?php if ( $subcategory ) : ?>
			<p><?php esc_html_e( 'The subcategory is deleted. Its resources are kept and simply show no subcategory until they are given one.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_dir_delete_subcategory">
				<input type="hidden" name="subcategory_id" value="<?php echo esc_attr( $sub_delete ); ?>">
				<?php wp_nonce_field( 'ceam_dir_delete_subcategory' ); ?>
				<?php submit_button( __( 'Delete the subcategory', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Keep it', 'cosplay-event-attendees-manager' ); ?></a>
			</form>
			<?php endif; ?>
			<?php
			echo '</div>';
			return;
		}
		?>
		<p><?php esc_html_e( 'The directory taxonomy, as admin managed lists: rename, reorder (lower sort numbers come first) and add here, and the public filters and the resource form follow. The lists started from the taxonomy frozen on 2026-12-27; from here they are yours to edit.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php foreach ( self::get_categories() as $category ) : ?>
		<div class="postbox" style="padding: 0.5em 1em 1em; margin-bottom: 1em;">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_dir_save_category">
				<input type="hidden" name="category_id" value="<?php echo esc_attr( $category->id ); ?>">
				<?php wp_nonce_field( 'ceam_dir_save_category' ); ?>
				<p><input type="text" class="regular-text" name="name" value="<?php echo esc_attr( $category->name ); ?>" aria-label="<?php esc_attr_e( 'Category name', 'cosplay-event-attendees-manager' ); ?>">
				<label><?php esc_html_e( 'Sort', 'cosplay-event-attendees-manager' ); ?> <input type="number" name="sort" value="<?php echo esc_attr( $category->sort ); ?>" style="width:5em;"></label>
				<?php submit_button( __( 'Save category', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_dir_cat_delete', (int) $category->id, $base ) ); ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a></p>
			</form>
			<?php foreach ( self::get_subcategories( (int) $category->id ) as $subcategory ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-left:2em;">
				<input type="hidden" name="action" value="ceam_dir_save_subcategory">
				<input type="hidden" name="subcategory_id" value="<?php echo esc_attr( $subcategory->id ); ?>">
				<input type="hidden" name="category_id" value="<?php echo esc_attr( $category->id ); ?>">
				<?php wp_nonce_field( 'ceam_dir_save_subcategory' ); ?>
				<p><input type="text" class="regular-text" name="name" value="<?php echo esc_attr( $subcategory->name ); ?>" aria-label="<?php esc_attr_e( 'Subcategory name', 'cosplay-event-attendees-manager' ); ?>">
				<label><?php esc_html_e( 'Sort', 'cosplay-event-attendees-manager' ); ?> <input type="number" name="sort" value="<?php echo esc_attr( $subcategory->sort ); ?>" style="width:5em;"></label>
				<?php submit_button( __( 'Save', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_dir_sub_delete', (int) $subcategory->id, $base ) ); ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a></p>
			</form>
			<?php endforeach; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-left:2em;">
				<input type="hidden" name="action" value="ceam_dir_save_subcategory">
				<input type="hidden" name="subcategory_id" value="0">
				<input type="hidden" name="category_id" value="<?php echo esc_attr( $category->id ); ?>">
				<?php wp_nonce_field( 'ceam_dir_save_subcategory' ); ?>
				<p><input type="text" class="regular-text" name="name" value="" placeholder="<?php esc_attr_e( 'New subcategory name', 'cosplay-event-attendees-manager' ); ?>">
				<label><?php esc_html_e( 'Sort', 'cosplay-event-attendees-manager' ); ?> <input type="number" name="sort" value="0" style="width:5em;"></label>
				<?php submit_button( __( 'Add subcategory', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?></p>
			</form>
		</div>
		<?php endforeach; ?>
		<h2><?php esc_html_e( 'Add a category', 'cosplay-event-attendees-manager' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_dir_save_category">
			<input type="hidden" name="category_id" value="0">
			<?php wp_nonce_field( 'ceam_dir_save_category' ); ?>
			<p><input type="text" class="regular-text" name="name" value="" placeholder="<?php esc_attr_e( 'New category name', 'cosplay-event-attendees-manager' ); ?>">
			<label><?php esc_html_e( 'Sort', 'cosplay-event-attendees-manager' ); ?> <input type="number" name="sort" value="0" style="width:5em;"></label>
			<?php submit_button( __( 'Add category', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?></p>
		</form>
		<?php
		echo '</div>';
	}

	/** The Import and Export screen: the three uploads with their headers, a waiting dry run's report, and the export forms. */
	public function render_import_screen() {
		if ( ! $this->screen_open( 'ceam-dir-import', __( 'Directory import and export', 'cosplay-event-attendees-manager' ) ) ) {
			return;
		}
		$parsed = get_transient( self::IMPORT_TRANSIENT . get_current_user_id() );
		?>
		<p><?php esc_html_e( 'Import and export use the same three CSV shapes, so an export can be edited in a spreadsheet and re-imported, and the starter workbook is itself the first import. Matching: organisations by name, resources by title and resource page together, offers by resource title and organisation name together. An import never changes an existing resource status or its recommendations; a new resource lands with the status its row carries. Categories, subcategories and organisations named in a resources or offers file are created where missing. The first pass is always a dry run: nothing is written until you apply it.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php foreach ( self::import_kinds() as $kind ) : ?>
		<h2><?php echo esc_html( sprintf( /* translators: %s: the import kind. */ __( 'Import %s', 'cosplay-event-attendees-manager' ), $kind ) ); ?></h2>
		<p><?php esc_html_e( 'Headers:', 'cosplay-event-attendees-manager' ); ?> <code><?php echo esc_html( implode( ',', self::import_headers( $kind ) ) ); ?></code></p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_dir_import">
			<input type="hidden" name="ceam_dir_kind" value="<?php echo esc_attr( $kind ); ?>">
			<?php wp_nonce_field( 'ceam_dir_import' ); ?>
			<input type="file" name="ceam_dir_csv" accept=".csv,text/csv" required>
			<?php submit_button( __( 'Run the dry run', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php endforeach; ?>
		<?php if ( is_array( $parsed ) && isset( $parsed['report'], $parsed['kind'] ) ) : $report = $parsed['report']; ?>
		<hr>
		<h2><?php echo esc_html( sprintf( /* translators: %s: the import kind. */ __( 'Dry run report: %s', 'cosplay-event-attendees-manager' ), (string) $parsed['kind'] ) ); ?></h2>
		<p><?php echo esc_html( sprintf( /* translators: 1: rows that would be created, 2: rows that would update existing rows. */ __( '%1$d new rows, %2$d updates to existing rows.', 'cosplay-event-attendees-manager' ), (int) $report['creates'], (int) $report['updates'] ) ); ?></p>
		<?php if ( ! empty( $report['new_orgs'] ) ) : ?><p><?php esc_html_e( 'Organisations that would be created:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( implode( ', ', $report['new_orgs'] ) ); ?></p><?php endif; ?>
		<?php if ( ! empty( $report['new_cats'] ) ) : ?><p><?php esc_html_e( 'Categories that would be created:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( implode( ', ', $report['new_cats'] ) ); ?></p><?php endif; ?>
		<?php if ( ! empty( $report['errors'] ) ) : ?>
		<p><strong><?php esc_html_e( 'Rows that cannot be imported:', 'cosplay-event-attendees-manager' ); ?></strong></p>
		<ul><?php foreach ( $report['errors'] as $error ) : ?><li><?php echo esc_html( $error ); ?></li><?php endforeach; ?></ul>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_dir_import_apply">
			<?php wp_nonce_field( 'ceam_dir_import_apply' ); ?>
			<?php submit_button( __( 'Apply this import', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
		</form>
		<?php endif; ?>
		<hr>
		<h2><?php esc_html_e( 'Export', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Download any of the three shapes as it stands. Archived resources are left out of the resources and offers exports unless the box is ticked.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php foreach ( self::import_kinds() as $kind ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:0.5em;">
			<input type="hidden" name="action" value="ceam_dir_export">
			<input type="hidden" name="ceam_dir_kind" value="<?php echo esc_attr( $kind ); ?>">
			<?php wp_nonce_field( 'ceam_dir_export' ); ?>
			<?php if ( 'organisations' !== $kind ) : ?><label><input type="checkbox" name="ceam_dir_include_archived" value="1"> <?php esc_html_e( 'Include archived resources', 'cosplay-event-attendees-manager' ); ?></label> <?php endif; ?>
			<?php submit_button( sprintf( /* translators: %s: the export kind. */ __( 'Export %s', 'cosplay-event-attendees-manager' ), $kind ), 'secondary', 'submit', false ); ?>
		</form>
		<?php endforeach; ?>
		<?php
		echo '</div>';
	}

	// ---------------------------------------------------------------
	// Public directory: the [ceam_directory] shortcode
	// ---------------------------------------------------------------

	/** The current page address with the directory's filter values, for the controls and the toggle's return. */
	private static function directory_url( $overrides = array() ) {
		$values = self::$current;
		if ( null === $values ) {
			$values = array( 'ceam_dir_q' => '', 'ceam_dir_category' => 0, 'ceam_dir_subcategory' => 0, 'ceam_dir_type' => '', 'ceam_dir_view' => 'list', 'ceam_dir_org' => 0 );
			foreach ( array_keys( $values ) as $key ) {
				if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filters, echoed back into links.
					$values[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
				}
			}
		}
		foreach ( $overrides as $key => $value ) {
			if ( null === $value ) {
				$values[ $key ] = in_array( $key, array( 'ceam_dir_category', 'ceam_dir_subcategory', 'ceam_dir_org' ), true ) ? 0 : ( 'ceam_dir_view' === $key ? 'list' : '' );
			} else {
				$values[ $key ] = $value;
			}
		}
		$category_id    = (int) $values['ceam_dir_category'];
		$subcategory_id = (int) $values['ceam_dir_subcategory'];
		if ( $subcategory_id && ! $category_id ) {
			foreach ( self::get_subcategories( 0 ) as $sub ) {
				if ( (int) $sub->id === $subcategory_id ) {
					$category_id = (int) $sub->category_id;
					break;
				}
			}
		}
		$segments = array();
		$organisation_id = (int) $values['ceam_dir_org'];
		if ( $organisation_id ) {
			foreach ( self::get_organisations() as $org_row ) {
				if ( (int) $org_row->id === $organisation_id ) {
					$segments[] = 'supplier/' . sanitize_title( $org_row->name );
					break;
				}
			}
		}
		if ( $category_id ) {
			foreach ( self::get_categories() as $cat ) {
				if ( (int) $cat->id === $category_id ) {
					$segments[] = 'category/' . sanitize_title( $cat->name );
					break;
				}
			}
		}
		if ( $subcategory_id ) {
			foreach ( self::get_subcategories( 0 ) as $sub ) {
				if ( (int) $sub->id === $subcategory_id ) {
					$segments[] = 'subcategory/' . sanitize_title( $sub->name );
					break;
				}
			}
		}
		if ( '' !== (string) $values['ceam_dir_type'] ) {
			$segments[] = 'type/' . sanitize_title( (string) $values['ceam_dir_type'] );
		}
		if ( 'cards' === $values['ceam_dir_view'] ) {
			$segments[] = 'cards';
		}
		$url = get_permalink();
		if ( $segments ) {
			$url = trailingslashit( $url ) . implode( '/', $segments ) . '/';
		}
		if ( '' !== (string) $values['ceam_dir_q'] ) {
			$url = add_query_arg( 'ceam_dir_q', $values['ceam_dir_q'], $url );
		}
		return $url;
	}

	/**
	 * Render the public directory. Only published
	 * entries ever appear; drafts, archived entries and
	 * the admin only fields (offer notes, verification
	 * statuses) never reach this render. Filters arrive
	 * as query arguments so a filtered view can be
	 * linked to.
	 *
	 * @param array $atts Shortcode attributes (none defined).
	 * @return string HTML.
	 */
	/** The query var carrying the pretty filter path (0.101.0). */
	public function pretty_query_vars( $vars ) {
		$vars[] = 'ceam_dir_path';
		return $vars;
	}

	/**
	 * The rewrite rule handing pretty filter paths to the directory
	 * page (0.101.0). The page's own child pages (the submit page)
	 * are excluded, so they keep their own addresses.
	 */
	public function register_pretty_url() {
		$page = get_page_by_path( 'maker-resources' );
		if ( ! $page ) {
			return;
		}
		$exclude  = '';
		$children = get_pages( array( 'parent' => (int) $page->ID, 'post_status' => 'publish' ) );
		if ( $children ) {
			$slugs = array();
			foreach ( $children as $child ) {
				$slugs[] = preg_quote( $child->post_name, '/' );
			}
			$exclude = '(?!' . implode( '|', $slugs ) . '(?:/|$))';
		}
		add_rewrite_rule( '^maker-resources/' . $exclude . '(.+)/?$', 'index.php?pagename=maker-resources&ceam_dir_path=$matches[1]', 'top' );
	}

	/**
	 * Split a pretty filter path into its raw slug pairs (0.101.0):
	 * category/<slug>, subcategory/<slug> and type/<slug> in any
	 * order, plus a bare cards segment for the cards view. Unknown
	 * segments are ignored. Pure: no WordPress calls.
	 */
	public static function parse_path( $path ) {
		$found    = array( 'supplier' => '', 'category' => '', 'subcategory' => '', 'type' => '', 'view' => 'list' );
		$segments = array_values( array_filter( explode( '/', trim( (string) $path, '/' ) ), 'strlen' ) );
		$count    = count( $segments );
		for ( $i = 0; $i < $count; $i++ ) {
			$segment = $segments[ $i ];
			if ( 'cards' === $segment ) {
				$found['view'] = 'cards';
				continue;
			}
			if ( in_array( $segment, array( 'supplier', 'category', 'subcategory', 'type' ), true ) && isset( $segments[ $i + 1 ] ) ) {
				$found[ $segment ] = $segments[ $i + 1 ];
				$i++;
			}
		}
		return $found;
	}

	/**
	 * Resolve parsed slugs to filter values against the taxonomy
	 * rows (0.101.0). A resolved subcategory settles its parent
	 * category with it, so a hand typed pair can never disagree.
	 * Pure given the rows.
	 */
	public static function resolve_path_filters( $pairs, $categories, $subcategories, $organisations = array() ) {
		$category_id     = 0;
		$subcategory_id  = 0;
		$type            = '';
		$organisation_id = 0;
		if ( ! empty( $pairs['supplier'] ) ) {
			foreach ( $organisations as $org ) {
				if ( sanitize_title( $org->name ) === $pairs['supplier'] ) {
					$organisation_id = (int) $org->id;
					break;
				}
			}
		}
		if ( '' !== $pairs['category'] ) {
			foreach ( $categories as $cat ) {
				if ( sanitize_title( $cat->name ) === $pairs['category'] ) {
					$category_id = (int) $cat->id;
					break;
				}
			}
		}
		if ( '' !== $pairs['subcategory'] ) {
			foreach ( $subcategories as $sub ) {
				if ( sanitize_title( $sub->name ) === $pairs['subcategory'] ) {
					$subcategory_id = (int) $sub->id;
					$category_id    = (int) $sub->category_id;
					break;
				}
			}
		}
		if ( '' !== $pairs['type'] ) {
			foreach ( self::types() as $name ) {
				if ( sanitize_title( $name ) === $pairs['type'] ) {
					$type = $name;
					break;
				}
			}
		}
		return array( 'category_id' => $category_id, 'subcategory_id' => $subcategory_id, 'type' => $type, 'view' => $pairs['view'], 'organisation_id' => $organisation_id );
	}

	/** The public directory's view: cards only when asked for, list otherwise (0.100.0). */
	public static function view_mode( $raw ) {
		return 'cards' === $raw ? 'cards' : 'list';
	}

	public function render_shortcode( $atts ) {
		wp_enqueue_style( 'ceam-directory' );
		if ( ! self::db_ready() ) {
			return '<div class="ceam-directory"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The directory is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		$search      = isset( $_GET['ceam_dir_q'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_dir_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filters.
		$category    = isset( $_GET['ceam_dir_category'] ) ? absint( $_GET['ceam_dir_category'] ) : 0;
		$subcategory = isset( $_GET['ceam_dir_subcategory'] ) ? absint( $_GET['ceam_dir_subcategory'] ) : 0;
		$type        = isset( $_GET['ceam_dir_type'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_dir_type'] ) ) : '';
		$view        = self::view_mode( isset( $_GET['ceam_dir_view'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_dir_view'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only view choice.
		$dir_path    = (string) get_query_var( 'ceam_dir_path' );
		if ( '' !== $dir_path ) {
			$resolved = self::resolve_path_filters( self::parse_path( $dir_path ), self::get_categories(), self::get_subcategories( 0 ), self::get_organisations() );
			if ( $resolved['category_id'] ) {
				$category = $resolved['category_id'];
			}
			if ( $resolved['subcategory_id'] ) {
				$subcategory = $resolved['subcategory_id'];
			}
			if ( '' !== $resolved['type'] ) {
				$type = $resolved['type'];
			}
			if ( 'cards' === $resolved['view'] ) {
				$view = 'cards';
			}
			if ( $resolved['organisation_id'] ) {
				$organisation = $resolved['organisation_id'];
			}
		}
		self::$current = array( 'ceam_dir_q' => $search, 'ceam_dir_category' => $category, 'ceam_dir_subcategory' => $subcategory, 'ceam_dir_type' => $type, 'ceam_dir_view' => $view, 'ceam_dir_org' => $organisation );
		$rows = self::query_resources( array( 'status' => 'published', 'search' => $search, 'category_id' => $category, 'subcategory_id' => $subcategory, 'type' => $type, 'organisation_id' => $organisation ) );
		$out  = '<div class="ceam-directory" id="ceam-directory">';
		$out .= $this->render_controls( $search, $category, $subcategory, $type, $view, $organisation );
		if ( $organisation ) {
			$org_row = self::get_organisation( $organisation );
			if ( $org_row ) {
				$out .= '<p class="ceam-dir-supplier-note">' . sprintf( esc_html__( 'Listings from %s.', 'cosplay-event-attendees-manager' ), '<strong>' . esc_html( $org_row->name ) . '</strong>' ) . ' <a href="' . esc_url( self::directory_url( array( 'ceam_dir_org' => null ) ) ) . '">' . esc_html__( 'Show everyone', 'cosplay-event-attendees-manager' ) . '</a></p>';
			}
		}
		if ( ! $rows ) {
			$out .= '<p class="ceam-dir-empty">' . esc_html__( 'No resources match those filters.', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( self::directory_url( array( 'ceam_dir_q' => null, 'ceam_dir_category' => null, 'ceam_dir_subcategory' => null, 'ceam_dir_type' => null, 'ceam_dir_org' => null ) ) ) . '">' . esc_html__( 'Clear the filters', 'cosplay-event-attendees-manager' ) . '</a></p>';
		} else {
			if ( 'cards' === $view ) {
				$out .= '<div class="ceam-dir-grid">';
				foreach ( $rows as $row ) {
					$out .= $this->render_card( $row );
				}
				$out .= '</div>';
			} else {
				$out .= '<div class="ceam-dir-list">';
				foreach ( $rows as $row ) {
					$out .= $this->render_list_row( $row );
				}
				$out .= '</div>';
			}
			foreach ( $rows as $row ) {
				$out .= $this->render_modal( $row );
			}
			wp_enqueue_script( 'ceam-directory' );
		}
		if ( self::submissions_open_for( is_user_logged_in() ) || 'off' !== self::submissions_mode() ) {
			$submit_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_directory_submit' );
			if ( '' !== $submit_url && get_permalink() !== $submit_url ) {
				$out .= '<p class="ceam-dir-submit-link">' . esc_html__( 'Know a resource we have missed?', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( $submit_url ) . '">' . esc_html__( 'Submit a resource for review', 'cosplay-event-attendees-manager' ) . '</a></p>';
			}
		}
		$suppliers_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_directory_suppliers' );
		if ( '' !== $suppliers_url && get_permalink() !== $suppliers_url ) {
			$out .= '<p class="ceam-dir-submit-link">' . esc_html__( 'Looking for someone in particular?', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( $suppliers_url ) . '">' . esc_html__( 'Browse the Suppliers and Makers', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
		$out .= '</div>';
		return $out;
	}

	/** The search and filter controls at the head of the directory. */
	private function render_controls( $search, $category, $subcategory, $type, $view = 'list', $organisation = 0 ) {
		$out  = '<form class="ceam-dir-controls" method="get" action="' . esc_url( get_permalink() ) . '">';
		$out .= '<p class="ceam-dir-search"><label class="screen-reader-text" for="ceam-dir-q">' . esc_html__( 'Search resources', 'cosplay-event-attendees-manager' ) . '</label><input type="search" id="ceam-dir-q" name="ceam_dir_q" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search title, maker, model or organisation', 'cosplay-event-attendees-manager' ) . '"></p>';
		$out .= '<p class="ceam-dir-filters">';
		$out .= '<select name="ceam_dir_category" aria-label="' . esc_attr__( 'Category', 'cosplay-event-attendees-manager' ) . '"><option value="0">' . esc_html__( 'All categories', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::get_categories() as $cat ) {
			$out .= '<option value="' . esc_attr( $cat->id ) . '" data-slug="' . esc_attr( sanitize_title( $cat->name ) ) . '"' . selected( $category, (int) $cat->id, false ) . '>' . esc_html( $cat->name ) . '</option>';
		}
		$out .= '</select>';
		$out .= '<select name="ceam_dir_subcategory" aria-label="' . esc_attr__( 'Subcategory', 'cosplay-event-attendees-manager' ) . '"><option value="0">' . esc_html__( 'All subcategories', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::get_categories() as $cat ) {
			if ( $category && (int) $cat->id !== $category ) {
				continue;
			}
			$out .= '<optgroup label="' . esc_attr( $cat->name ) . '">';
			foreach ( self::get_subcategories( (int) $cat->id ) as $sub ) {
				$out .= '<option value="' . esc_attr( $sub->id ) . '" data-slug="' . esc_attr( sanitize_title( $sub->name ) ) . '" data-category-slug="' . esc_attr( sanitize_title( $cat->name ) ) . '"' . selected( $subcategory, (int) $sub->id, false ) . '>' . esc_html( $sub->name ) . '</option>';
			}
			$out .= '</optgroup>';
		}
		$out .= '</select>';
		$out .= '<select name="ceam_dir_type" aria-label="' . esc_attr__( 'Type', 'cosplay-event-attendees-manager' ) . '"><option value="">' . esc_html__( 'All types', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::types() as $type_name ) {
			$out .= '<option value="' . esc_attr( $type_name ) . '" data-slug="' . esc_attr( sanitize_title( $type_name ) ) . '"' . selected( $type, $type_name, false ) . '>' . esc_html( $type_name ) . '</option>';
		}
		$out .= '</select>';
		$out .= '<button type="submit" class="ceam-button ceam-button--secondary">' . esc_html__( 'Filter', 'cosplay-event-attendees-manager' ) . '</button>';
		$out .= '</p>';
		if ( 'cards' === $view ) {
			$out .= '<input type="hidden" name="ceam_dir_view" value="cards">';
		}
		if ( $organisation ) {
			foreach ( self::get_organisations() as $org_row ) {
				if ( (int) $org_row->id === (int) $organisation ) {
					$out .= '<input type="hidden" name="ceam_dir_org" value="' . esc_attr( sanitize_title( $org_row->name ) ) . '">';
					break;
				}
			}
		}
		$out .= '</form>';
		$out .= '<p class="ceam-dir-view-toggle"><span class="ceam-dir-view-label">' . esc_html__( 'View:', 'cosplay-event-attendees-manager' ) . '</span> ';
		foreach ( array( 'list' => __( 'List', 'cosplay-event-attendees-manager' ), 'cards' => __( 'Cards', 'cosplay-event-attendees-manager' ) ) as $mode => $label ) {
			$current = $mode === $view;
			$out .= '<a class="ceam-dir-view-link' . ( $current ? ' is-current' : '' ) . '"' . ( $current ? ' aria-current="true"' : '' ) . ' href="' . esc_url( self::directory_url( array( 'ceam_dir_view' => $mode ) ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		$out .= '</p>';
		return $out;
	}

	/** The category and subcategory as labelled text lines, not pills (0.100.1, Simon's call). */
	private function render_meta_lines( $row ) {
		$out = '';
		if ( $row->category_name ) {
			$out .= '<p class="ceam-dir-meta"><span class="ceam-dir-meta-label">' . esc_html__( 'Category:', 'cosplay-event-attendees-manager' ) . '</span> ' . esc_html( $row->category_name ) . '</p>';
		}
		if ( $row->subcategory_name ) {
			$out .= '<p class="ceam-dir-meta"><span class="ceam-dir-meta-label">' . esc_html__( 'Subcategory:', 'cosplay-event-attendees-manager' ) . '</span> ' . esc_html( $row->subcategory_name ) . '</p>';
		}
		return $out;
	}

	/** One resource's row in the public list view (0.100.0): the card's facts on one scanning line. */
	private function render_list_row( $row ) {
		$out  = '<article class="ceam-dir-row" id="ceam-dir-' . (int) $row->id . '">';
		$out .= '<h2 class="ceam-dir-row-title ceam-title">' . esc_html( $row->title ) . '</h2>';
		$out .= $this->render_meta_lines( $row );
		$out .= '<p class="ceam-dir-row-chips"><span class="ceam-dir-chip ceam-dir-chip--type">' . esc_html( $row->type ) . '</span></p>';
		if ( $row->organisation_name ) {
			$out .= '<p class="ceam-dir-row-organiser">' . esc_html( sprintf( /* translators: %s: the organisation's name. */ __( 'By %s', 'cosplay-event-attendees-manager' ), $row->organisation_name ) ) . '</p>';
		}
		$recommenders = self::visible_recommenders( (int) $row->id );
		if ( $recommenders ) {
			$out .= '<p class="ceam-dir-row-recs">' . esc_html( sprintf( /* translators: %d: the number of members recommending this resource that this viewer may see. */ _n( '%d member recommends this', '%d members recommend this', count( $recommenders ), 'cosplay-event-attendees-manager' ), count( $recommenders ) ) ) . '</p>';
		}
		$out .= '<p class="ceam-dir-row-actions"><button type="button" class="ceam-button ceam-button--primary" data-ceam-dir-open="ceam-dir-modal-' . (int) $row->id . '" aria-haspopup="dialog">' . esc_html__( 'Details', 'cosplay-event-attendees-manager' ) . '</button></p>';
		$out .= '</article>';
		return $out;
	}

	/** One resource's card in the public grid. */
	private function render_card( $row ) {
		$out  = '<article class="ceam-dir-card" id="ceam-dir-' . (int) $row->id . '">';
		$out .= '<div class="ceam-dir-card-body">';
		$out .= '<h2 class="ceam-dir-card-title ceam-title">' . esc_html( $row->title ) . '</h2>';
		$out .= $this->render_meta_lines( $row );
		$out .= '<p class="ceam-dir-card-chips"><span class="ceam-dir-chip ceam-dir-chip--type">' . esc_html( $row->type ) . '</span></p>';
		if ( $row->organisation_name ) {
			$out .= '<p class="ceam-dir-card-organiser">' . esc_html( sprintf( /* translators: %s: the organisation's name. */ __( 'By %s', 'cosplay-event-attendees-manager' ), $row->organisation_name ) ) . '</p>';
		}
		if ( '' !== trim( (string) $row->description ) ) {
			list( $cut, $was_cut ) = self::cut_text( wp_strip_all_tags( (string) $row->description ) );
			$out .= '<p class="ceam-dir-card-text">' . esc_html( $cut ) . ( $was_cut ? ' …' : '' ) . '</p>';
		}
		$recommenders = self::visible_recommenders( (int) $row->id );
		if ( $recommenders ) {
			$out .= '<p class="ceam-dir-card-recs">' . esc_html( sprintf( /* translators: %d: the number of members recommending this resource that this viewer may see. */ _n( '%d member recommends this', '%d members recommend this', count( $recommenders ), 'cosplay-event-attendees-manager' ), count( $recommenders ) ) ) . '</p>';
		}
		$out .= '<p class="ceam-dir-card-actions"><button type="button" class="ceam-button ceam-button--primary" data-ceam-dir-open="ceam-dir-modal-' . (int) $row->id . '" aria-haspopup="dialog">' . esc_html__( 'Details', 'cosplay-event-attendees-manager' ) . '</button></p>';
		$out .= '</div></article>';
		return $out;
	}

	/** One resource's detail dialog, with its offers and the recommend block. */
	private function render_modal( $row ) {
		$out  = '<dialog class="ceam-dir-modal" id="ceam-dir-modal-' . (int) $row->id . '" aria-labelledby="ceam-dir-modal-title-' . (int) $row->id . '">';
		$out .= '<div class="ceam-dir-modal-head"><h2 class="ceam-title" id="ceam-dir-modal-title-' . (int) $row->id . '">' . esc_html( $row->title ) . '</h2><button type="button" class="ceam-button ceam-button--secondary" data-ceam-dir-close>' . esc_html__( 'Close', 'cosplay-event-attendees-manager' ) . '</button></div>';
		$out .= $this->render_meta_lines( $row );
		$out .= '<p class="ceam-dir-modal-chips"><span class="ceam-dir-chip ceam-dir-chip--type">' . esc_html( $row->type ) . '</span></p>';
		if ( '' !== trim( (string) $row->description ) ) {
			$out .= '<p class="ceam-dir-modal-text">' . esc_html( (string) $row->description ) . '</p>';
		}
		$maker = trim( (string) $row->manufacturer . ( $row->model ? ' ' . $row->model : '' ) . ( $row->mpn ? ' (' . $row->mpn . ')' : '' ) );
		if ( '' !== $maker ) {
			$out .= '<p class="ceam-dir-modal-maker">' . esc_html( sprintf( /* translators: %s: the maker, model and part number line. */ __( 'Made by %s', 'cosplay-event-attendees-manager' ), $maker ) ) . '</p>';
		}
		$out .= '<p class="ceam-dir-modal-actions">';
		if ( '' !== (string) $row->url ) {
			$out .= '<a class="ceam-button ceam-button--primary" href="' . esc_url( $row->url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Visit the resource', 'cosplay-event-attendees-manager' ) . '</a> ';
		}
		if ( '' !== (string) $row->datasheet_url ) {
			$out .= '<a class="ceam-button ceam-button--secondary" href="' . esc_url( $row->datasheet_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Datasheet', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		$out .= '</p>';
		$offers = array();
		foreach ( self::get_offers_for_resource( (int) $row->id ) as $offer ) {
			if ( 'discontinued' !== $offer->offer_status ) {
				$offers[] = $offer;
			}
		}
		if ( $offers ) {
			$out .= '<div class="ceam-dir-offers"><h3>' . esc_html__( 'Where to get it', 'cosplay-event-attendees-manager' ) . '</h3><ul>';
			foreach ( $offers as $offer ) {
				$link = '' !== (string) $offer->offer_url ? (string) $offer->offer_url : (string) $offer->organisation_website_url;
				$out .= '<li><span class="ceam-dir-offer-org">' . esc_html( $offer->organisation_name ? $offer->organisation_name : '' ) . '</span>';
				if ( '' !== $link ) {
					$out .= ' <a class="ceam-dir-offer-link" href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'Visit supplier', 'cosplay-event-attendees-manager' ) . '</a>';
				}
				if ( $offer->last_verified ) {
					$out .= ' <span class="ceam-dir-offer-verified">' . esc_html( sprintf( /* translators: %s: the date the offer was last verified, YYYY-MM-DD. */ __( 'Last verified %s', 'cosplay-event-attendees-manager' ), $offer->last_verified ) ) . '</span>';
				}
				$out .= '</li>';
			}
			$out .= '</ul></div>';
		}
		$out .= $this->render_recommend_block( $row );
		$out .= '</dialog>';
		return $out;
	}

	/**
	 * The recommend block inside one resource's dialog:
	 * who recommends it, as far as this viewer may see,
	 * and the viewer's own toggle. A logged out visitor
	 * is shown the count and invited to log in rather
	 * than shown a dead button.
	 *
	 * @param object $row Resource row.
	 * @return string HTML.
	 */
	private function render_recommend_block( $row ) {
		$recommenders = self::visible_recommenders( (int) $row->id );
		$out          = '<div class="ceam-dir-recommend">';
		$out .= '<h3>' . esc_html__( 'Member recommendations', 'cosplay-event-attendees-manager' ) . '</h3>';
		if ( $recommenders ) {
			$names = array();
			foreach ( $recommenders as $recommender ) {
				$names[] = '<a href="' . esc_url( CEAM_Member_Portal::get_member_detail_url( (int) $recommender->user_id, (string) $recommender->user_nicename ) ) . '">' . esc_html( $recommender->display_name ) . '</a>';
			}
			$out .= '<p class="ceam-dir-recommend-names">' . implode( ', ', $names ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every name is escaped and every address URL escaped above.
		} else {
			$out .= '<p class="ceam-dir-recommend-none">' . esc_html__( 'No members have recommended this yet.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		if ( is_user_logged_in() ) {
			$recommending = self::is_recommending( (int) $row->id, get_current_user_id() );
			$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ceam-dir-recommend-form">';
			$out .= '<input type="hidden" name="action" value="ceam_dir_recommend">';
			$out .= '<input type="hidden" name="resource_id" value="' . (int) $row->id . '">';
			$out .= '<input type="hidden" name="ceam_dir_return" value="' . esc_attr( self::directory_url() ) . '">';
			$out .= wp_nonce_field( 'ceam_dir_recommend', '_wpnonce', true, false );
			$out .= '<button type="submit" class="ceam-button ' . ( $recommending ? 'ceam-button--secondary' : 'ceam-button--primary' ) . '">' . esc_html( $recommending ? __( 'You recommend this - tap to undo', 'cosplay-event-attendees-manager' ) : __( 'Recommend this resource', 'cosplay-event-attendees-manager' ) ) . '</button>';
			$out .= '</form>';
		} else {
			$out .= '<p class="ceam-dir-recommend-login"><a href="' . esc_url( wp_login_url( self::directory_url() ) ) . '">' . esc_html__( 'Log in to recommend this resource', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
		$out .= '</div>';
		return $out;
	}

	// ---------------------------------------------------------------
	// Public resource submissions
	//
	// A submission is only ever a suggestion in its own
	// table. Approving one creates a Draft resource,
	// which still gets the usual checks before it can be
	// published. The submitter's name and email are
	// stored on the submission row only, are never
	// published, and are deleted with the row.
	// ---------------------------------------------------------------

	/** Send the browser back to the form page with an outcome flag. */
	private function submit_redirect( $args ) {
		$back = wp_get_referer();
		if ( ! $back ) {
			$back = home_url( '/' );
		}
		wp_safe_redirect( add_query_arg( $args, $back ) );
		exit;
	}

	/**
	 * Receive one public submission. The defences layer,
	 * as on the calendar form (0.97.0): the submissions
	 * mode, a nonce, the honeypot and time trap (a
	 * trapped attempt is dropped silently and still
	 * sees the thank you, so it learns nothing), a per
	 * visitor rate limit, and the strict field cleaning
	 * above. Nothing submitted here touches the
	 * directory itself.
	 */
	public function handle_submit() {
		$nonce = isset( $_POST['ceam_dir_submit_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_dir_submit_nonce'] ) ) : '';
		if ( 'off' === self::submissions_mode() || ! wp_verify_nonce( $nonce, 'ceam_dir_submit' ) ) {
			$this->submit_redirect( array( 'ceam_dir_submit_error' => 'closed' ) );
		}
		if ( 'members' === self::submissions_mode() && ! is_user_logged_in() ) {
			$this->submit_redirect( array( 'ceam_dir_submit_error' => 'members' ) );
		}
		$honeypot = isset( $_POST['ceam_dir_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_dir_hp'] ) ) : '';
		$rendered = isset( $_POST['ceam_dir_rendered'] ) ? absint( $_POST['ceam_dir_rendered'] ) : 0;
		if ( self::submission_is_bot( $honeypot, $rendered, time() ) ) {
			$this->submit_redirect( array( 'ceam_dir_submitted' => '1' ) );
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ipkey = self::SUBMIT_TRANSIENT . md5( $ip );
		$count = (int) get_transient( $ipkey );
		if ( $count >= 5 ) {
			$this->submit_redirect( array( 'ceam_dir_submit_error' => 'rate' ) );
		}
		set_transient( $ipkey, $count + 1, HOUR_IN_SECONDS );
		$clean = self::clean_submission_fields( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is cleaned in clean_submission_fields().
		if ( null === $clean ) {
			$this->submit_redirect( array( 'ceam_dir_submit_error' => 'fields' ) );
		}
		global $wpdb;
		$tables              = CEAM_Database::get_table_names();
		$clean['status']     = 'new';
		$clean['ip_hash']    = '' !== $ip ? hash( 'sha256', $ip . wp_salt() ) : '';
		$clean['created_at'] = current_time( 'mysql' );
		$result = $wpdb->insert( $tables['dir_submissions'], $clean );
		if ( false === $result ) {
			$this->submit_redirect( array( 'ceam_dir_submit_error' => 'fields' ) );
		}
		// Tell the site admin a suggestion is waiting, on
		// the plugin's own mail path with its own From
		// settings. A failed notification never loses the
		// submission, which is already saved.
		if ( class_exists( 'CEAM_Mail' ) ) {
			$body = sprintf( /* translators: 1: resource title, 2: resource address, 3: organisation name, 4: submitter name, 5: submitter email. */ __( 'A new resource has been submitted to the Cosplay Allstars Maker Resource Directory and is waiting in the Directory Submissions queue.' . "\n\n" . 'Resource: %1$s' . "\n" . 'Address: %2$s' . "\n" . 'Organisation: %3$s' . "\n" . 'Submitted by: %4$s (%5$s)' . "\n\n" . 'Nothing has been published. Approve it in the Directory Submissions screen to create a Draft resource for the usual checks.', 'cosplay-event-attendees-manager' ), $clean['title'], $clean['url'], $clean['organisation_name'], $clean['submitter_name'], $clean['submitter_email'] );
			CEAM_Mail::send( 'directory_submission', get_option( 'admin_email' ), 0, sprintf( /* translators: %s: the submitted resource title. */ __( 'New resource submission: %s', 'cosplay-event-attendees-manager' ), $clean['title'] ), $body );
		}
		$this->submit_redirect( array( 'ceam_dir_submitted' => '1' ) );
	}

	/** The [ceam_directory_suppliers] Suppliers and Makers index (0.102.0). */
	public function render_suppliers_shortcode( $atts ) {
		wp_enqueue_style( 'ceam-directory' );
		if ( ! self::db_ready() ) {
			return '<div class="ceam-directory"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The directory is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		$counts = self::supplier_counts();
		$listed = array();
		foreach ( self::get_organisations() as $org_row ) {
			if ( ! empty( $counts[ (int) $org_row->id ]['resources'] ) ) {
				$listed[] = $org_row;
			}
		}
		$out = '<div class="ceam-directory ceam-dir-suppliers" id="ceam-directory-suppliers">';
		if ( ! $listed ) {
			$out .= '<p class="ceam-dir-empty">' . esc_html__( 'No suppliers or makers are listed yet. Please check back soon.', 'cosplay-event-attendees-manager' ) . '</p>';
		} else {
			$out .= '<div class="ceam-dir-suppliers-grid">';
			foreach ( $listed as $org_row ) {
				$out .= $this->render_supplier_card( $org_row, $counts[ (int) $org_row->id ] );
			}
			$out .= '</div>';
		}
		$out .= '</div>';
		return $out;
	}

	/** One supplier card on the Suppliers and Makers index (0.102.0). */
	private function render_supplier_card( $org_row, $count ) {
		$out = '<article class="ceam-dir-supplier-card">';
		$out .= '<h3 class="ceam-dir-supplier-name">' . esc_html( $org_row->name ) . '</h3>';
		if ( '' !== (string) $org_row->role ) {
			$out .= '<p class="ceam-dir-meta"><span class="ceam-dir-meta-label">' . esc_html__( 'Role:', 'cosplay-event-attendees-manager' ) . '</span> ' . esc_html( $org_row->role ) . '</p>';
		}
		if ( '' !== (string) $org_row->region ) {
			$out .= '<p class="ceam-dir-meta"><span class="ceam-dir-meta-label">' . esc_html__( 'Region:', 'cosplay-event-attendees-manager' ) . '</span> ' . esc_html( $org_row->region ) . '</p>';
		}
		if ( '' !== trim( (string) $org_row->scope ) ) {
			$out .= '<p class="ceam-dir-supplier-scope">' . esc_html( wp_trim_words( (string) $org_row->scope, 40, ' …' ) ) . '</p>';
		}
		$out .= '<p class="ceam-dir-supplier-counts">' . sprintf( esc_html__( '%d resources', 'cosplay-event-attendees-manager' ), (int) $count['resources'] ) . ' · ' . sprintf( esc_html__( '%d offers', 'cosplay-event-attendees-manager' ), (int) $count['offers'] ) . '</p>';
		$out .= '<p class="ceam-dir-supplier-actions">';
		$listings_url = self::supplier_url( $org_row );
		if ( '' !== $listings_url ) {
			$out .= '<a class="ceam-button ceam-button--primary" href="' . esc_url( $listings_url ) . '">' . esc_html__( 'View listings', 'cosplay-event-attendees-manager' ) . '</a> ';
		}
		if ( '' !== (string) $org_row->website_url ) {
			$out .= '<a class="ceam-button ceam-button--secondary" href="' . esc_url( $org_row->website_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Visit website', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		$out .= '</p></article>';
		return $out;
	}

	/** The [ceam_directory_submit] public form. */
	public function render_submit_shortcode( $atts ) {
		wp_enqueue_style( 'ceam-directory' );
		if ( ! self::db_ready() ) {
			return '<div class="ceam-directory-submit"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Resource submissions are temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		if ( 'off' === self::submissions_mode() ) {
			return '<div class="ceam-directory-submit" id="ceam-directory-submit"><p>' . esc_html__( 'Resource submissions are closed at the moment.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}
		if ( 'members' === self::submissions_mode() && ! is_user_logged_in() ) {
			return '<div class="ceam-directory-submit" id="ceam-directory-submit"><p>' . esc_html__( 'Resource submissions are open to members only at the moment.', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in to submit a resource', 'cosplay-event-attendees-manager' ) . '</a></p></div>';
		}
		$out = '<div class="ceam-directory-submit" id="ceam-directory-submit">';
		if ( isset( $_GET['ceam_dir_submitted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which message to show.
			$out .= '<p class="ceam-dir-submit-thanks">' . esc_html__( 'Thank you. Your resource has been sent for review. Every suggestion is checked before it is added, so it will not appear in the directory straight away.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		if ( isset( $_GET['ceam_dir_submit_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which message to show.
			$error = sanitize_key( wp_unslash( $_GET['ceam_dir_submit_error'] ) );
			if ( 'rate' === $error ) {
				$out .= '<p class="ceam-dir-submit-error">' . esc_html__( 'Several resources have been submitted from this connection in the last hour, so this one has not been taken. Please try again later.', 'cosplay-event-attendees-manager' ) . '</p>';
			} elseif ( 'closed' === $error ) {
				$out .= '<p class="ceam-dir-submit-error">' . esc_html__( 'Resource submissions are closed at the moment.', 'cosplay-event-attendees-manager' ) . '</p>';
			} elseif ( 'members' === $error ) {
				$out .= '<p class="ceam-dir-submit-error">' . esc_html__( 'Resource submissions are open to members only at the moment. Please log in and try again.', 'cosplay-event-attendees-manager' ) . '</p>';
			} else {
				$out .= '<p class="ceam-dir-submit-error">' . esc_html__( 'That submission could not be taken. Please check the title, the resource address, the organisation name and your name and email, and try again.', 'cosplay-event-attendees-manager' ) . '</p>';
			}
		}
		$out .= '<form class="ceam-dir-submit-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out .= '<input type="hidden" name="action" value="ceam_dir_submit_resource">';
		$out .= wp_nonce_field( 'ceam_dir_submit', 'ceam_dir_submit_nonce', true, false );
		$out .= '<input type="hidden" name="ceam_dir_rendered" value="' . esc_attr( time() ) . '">';
		$out .= '<p class="ceam-dir-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'cosplay-event-attendees-manager' ) . '<input type="text" name="ceam_dir_hp" tabindex="-1" autocomplete="off"></label></p>';
		$out .= '<p><label for="ceam-dsub-title">' . esc_html__( 'Resource title *', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-dsub-title" name="title" required maxlength="200"></p>';
		$out .= '<p><label for="ceam-dsub-type">' . esc_html__( 'Resource type', 'cosplay-event-attendees-manager' ) . '</label><select id="ceam-dsub-type" name="type">';
		foreach ( self::types() as $type_name ) {
			$out .= '<option value="' . esc_attr( $type_name ) . '">' . esc_html( $type_name ) . '</option>';
		}
		$out .= '</select></p>';
		$out .= '<p><label for="ceam-dsub-category">' . esc_html__( 'Category', 'cosplay-event-attendees-manager' ) . '</label><select id="ceam-dsub-category" name="category_name"><option value="">' . esc_html__( 'Choose a category', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::get_categories() as $cat ) {
			$out .= '<option value="' . esc_attr( $cat->name ) . '">' . esc_html( $cat->name ) . '</option>';
		}
		$out .= '</select></p>';
		$out .= '<p><label for="ceam-dsub-subcategory">' . esc_html__( 'Subcategory', 'cosplay-event-attendees-manager' ) . '</label><select id="ceam-dsub-subcategory" name="subcategory_name"><option value="">' . esc_html__( 'Choose a subcategory', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::get_categories() as $cat ) {
			$out .= '<optgroup label="' . esc_attr( $cat->name ) . '">';
			foreach ( self::get_subcategories( (int) $cat->id ) as $sub ) {
				$out .= '<option value="' . esc_attr( $sub->name ) . '">' . esc_html( $sub->name ) . '</option>';
			}
			$out .= '</optgroup>';
		}
		$out .= '</select></p>';
		$out .= '<p><label for="ceam-dsub-desc">' . esc_html__( 'About the resource', 'cosplay-event-attendees-manager' ) . '</label><textarea id="ceam-dsub-desc" name="description" rows="4" maxlength="2000"></textarea></p>';
		$out .= '<p><label for="ceam-dsub-url">' . esc_html__( 'Resource address *', 'cosplay-event-attendees-manager' ) . '</label><input type="url" id="ceam-dsub-url" name="url" required maxlength="255" placeholder="https://"></p>';
		$out .= '<p><label for="ceam-dsub-org">' . esc_html__( 'Organisation name *', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-dsub-org" name="organisation_name" required maxlength="200"></p>';
		$out .= '<p><label for="ceam-dsub-yourname">' . esc_html__( 'Your name *', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-dsub-yourname" name="submitter_name" required maxlength="120"></p>';
		$out .= '<p><label for="ceam-dsub-email">' . esc_html__( 'Your email *', 'cosplay-event-attendees-manager' ) . '</label><input type="email" id="ceam-dsub-email" name="submitter_email" required maxlength="190"></p>';
		$out .= '<p class="ceam-dir-submit-privacy">' . esc_html__( 'Your name and email are only used to follow up about this submission. They are never published, and every resource is checked and approved before it is added to the directory.', 'cosplay-event-attendees-manager' ) . '</p>';
		$out .= '<p><button type="submit" class="ceam-button ceam-button--primary">' . esc_html__( 'Submit resource for review', 'cosplay-event-attendees-manager' ) . '</button></p>';
		$out .= '</form></div>';
		return $out;
	}

	/** One submission row by ID, or null. */
	private static function get_submission( $submission_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['dir_submissions']} WHERE id = %d", $submission_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
		return $row ? $row : null;
	}

	/** Submission rows for one status (or every status), newest first. */
	private static function query_submissions( $status ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( 'all' === $status ) {
			return $wpdb->get_results( "SELECT * FROM {$tables['dir_submissions']} ORDER BY created_at DESC, id DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input reaches this query.
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['dir_submissions']} WHERE status = %s ORDER BY created_at DESC, id DESC LIMIT 200", $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
	}

	/** How many submissions wait in each state, for the queue's filter line. */
	private static function submission_counts() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$counts = array( 'new' => 0, 'approved' => 0, 'rejected' => 0 );
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$tables['dir_submissions']} GROUP BY status" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input reaches this query.
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->total;
			}
		}
		return $counts;
	}

	/**
	 * Approve one submission: resolve its organisation
	 * by name (creating it, name only, where missing)
	 * and its category and subcategory by name, create
	 * the resource as a Draft carrying the submission's
	 * details, and mark the submission approved with
	 * the new resource's ID. A category or subcategory
	 * name that does not resolve is never guessed: the
	 * resource lands without it and the administrator is
	 * told, on the edit screen they land on, which names
	 * did not match.
	 */
	public function handle_submission_approve() {
		$this->admin_access( 'ceam_dir_submission_approve' );
		global $wpdb;
		$tables        = CEAM_Database::get_table_names();
		$submission_id = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
		$submission    = $submission_id ? self::get_submission( $submission_id ) : null;
		if ( ! $submission || 'new' !== $submission->status ) {
			$this->admin_redirect( 'ceam-dir-submissions', 'submission_bad' );
		}
		$now = current_time( 'mysql' );
		$organisation = self::find_organisation_by_name( $submission->organisation_name );
		if ( ! $organisation ) {
			$result = $wpdb->insert( $tables['dir_organisations'], array( 'name' => $submission->organisation_name, 'role' => '', 'website_url' => '', 'region' => '', 'scope' => '', 'verification_status' => '', 'created_at' => $now, 'updated_at' => $now ) );
			if ( false === $result ) {
				$this->admin_redirect( 'ceam-dir-submissions', 'submission_bad' );
			}
			$organisation = self::get_organisation( (int) $wpdb->insert_id );
		}
		$unresolved = array();
		$category_id = 0;
		if ( '' !== trim( (string) $submission->category_name ) ) {
			$category = self::find_category_by_name( $submission->category_name );
			if ( $category ) {
				$category_id = (int) $category->id;
			} else {
				$unresolved[] = sprintf( /* translators: %s: the submitted category name. */ __( 'category "%s"', 'cosplay-event-attendees-manager' ), $submission->category_name );
			}
		}
		$subcategory_id = 0;
		if ( $category_id && '' !== trim( (string) $submission->subcategory_name ) ) {
			$subcategory = self::find_subcategory_by_name( $category_id, $submission->subcategory_name );
			if ( $subcategory ) {
				$subcategory_id = (int) $subcategory->id;
			} else {
				$unresolved[] = sprintf( /* translators: %s: the submitted subcategory name. */ __( 'subcategory "%s"', 'cosplay-event-attendees-manager' ), $submission->subcategory_name );
			}
		} elseif ( '' !== trim( (string) $submission->subcategory_name ) && ! $category_id ) {
			$unresolved[] = sprintf( /* translators: %s: the submitted subcategory name. */ __( 'subcategory "%s"', 'cosplay-event-attendees-manager' ), $submission->subcategory_name );
		}
		$clean = self::clean_resource_fields( array(
			'title'                   => $submission->title,
			'type'                    => $submission->type,
			'category_id'             => $category_id,
			'subcategory_id'          => $subcategory_id,
			'description'             => $submission->description,
			'url'                     => $submission->url,
			'status'                  => 'draft',
			'primary_organisation_id' => $organisation ? (int) $organisation->id : 0,
		) );
		if ( null === $clean || self::over_length_fields( $clean ) ) {
			$this->admin_redirect( 'ceam-dir-submissions', 'submission_bad' );
		}
		$clean['created_at'] = $now;
		$clean['updated_at'] = $now;
		$result = $wpdb->insert( $tables['dir_resources'], $clean );
		if ( false === $result ) {
			$this->admin_redirect( 'ceam-dir-submissions', 'submission_bad' );
		}
		$resource_id = (int) $wpdb->insert_id;
		$wpdb->update( $tables['dir_submissions'], array( 'status' => 'approved', 'created_resource_id' => $resource_id, 'reviewed_at' => $now ), array( 'id' => $submission_id ) );
		if ( $unresolved ) {
			set_transient( self::NOTE_TRANSIENT . get_current_user_id(), sprintf( /* translators: %s: the names that did not match, comma separated. */ __( 'This resource was created from a submission, but these submitted names did not match the category lists and were left unset, never guessed: %s. Set the category and subcategory here if they belong in the lists.', 'cosplay-event-attendees-manager' ), implode( ', ', $unresolved ) ), 5 * MINUTE_IN_SECONDS );
		}
		$this->admin_redirect( 'ceam-directory', 'resource_saved', array( 'ceam_dir_edit' => $resource_id ) );
	}

	/** Reject one submission: kept on record, never published. */
	public function handle_submission_reject() {
		$this->admin_access( 'ceam_dir_submission_reject' );
		global $wpdb;
		$tables        = CEAM_Database::get_table_names();
		$submission_id = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
		$submission    = $submission_id ? self::get_submission( $submission_id ) : null;
		if ( ! $submission || 'new' !== $submission->status ) {
			$this->admin_redirect( 'ceam-dir-submissions', 'submission_bad' );
		}
		$wpdb->update( $tables['dir_submissions'], array( 'status' => 'rejected', 'reviewed_at' => current_time( 'mysql' ) ), array( 'id' => $submission_id ) );
		$this->admin_redirect( 'ceam-dir-submissions', 'submission_rejected' );
	}

	/** Delete one submission outright, submitter details and all. */
	public function handle_submission_delete() {
		$this->admin_access( 'ceam_dir_submission_delete' );
		global $wpdb;
		$tables        = CEAM_Database::get_table_names();
		$submission_id = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
		if ( ! $submission_id ) {
			$this->admin_redirect( 'ceam-dir-submissions', 'submission_bad' );
		}
		$wpdb->delete( $tables['dir_submissions'], array( 'id' => $submission_id ) );
		$this->admin_redirect( 'ceam-dir-submissions', 'submission_deleted' );
	}

	/** The Directory Submissions queue screen. */
	public function render_submissions_screen() {
		if ( ! $this->screen_open( 'ceam-dir-submissions', __( 'Directory submissions', 'cosplay-event-attendees-manager' ) ) ) {
			return;
		}
		$delete = isset( $_GET['ceam_dir_sub_delete'] ) ? absint( $_GET['ceam_dir_sub_delete'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the delete check asks before anything is deleted, and the deletion itself is a nonce protected post.
		if ( $delete ) {
			$this->render_submission_delete( $delete );
			echo '</div>';
			return;
		}
		$status = isset( $_GET['ceam_dir_sub_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_dir_sub_status'] ) ) : 'new'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filter.
		if ( ! in_array( $status, array( 'new', 'approved', 'rejected', 'all' ), true ) ) {
			$status = 'new';
		}
		$counts = self::submission_counts();
		$base   = admin_url( 'admin.php?page=ceam-dir-submissions' );
		echo '<p>' . esc_html__( 'Resources suggested from the public submission form. Nothing here is published. Approve creates a Draft resource from the submission, ready for the usual checks; Reject keeps the submission on record; Delete removes it and the submitter details with it.', 'cosplay-event-attendees-manager' ) . '</p>';
		echo '<p>';
		foreach ( array( 'new' => __( 'New', 'cosplay-event-attendees-manager' ), 'approved' => __( 'Approved', 'cosplay-event-attendees-manager' ), 'rejected' => __( 'Rejected', 'cosplay-event-attendees-manager' ), 'all' => __( 'All', 'cosplay-event-attendees-manager' ) ) as $key => $label ) {
			$n    = 'all' === $key ? array_sum( $counts ) : $counts[ $key ];
			$text = sprintf( /* translators: 1: filter label, 2: submission count. */ __( '%1$s (%2$d)', 'cosplay-event-attendees-manager' ), $label, $n );
			if ( $key === $status ) {
				echo '<strong>' . esc_html( $text ) . '</strong> ';
			} else {
				echo '<a href="' . esc_url( add_query_arg( 'ceam_dir_sub_status', $key, $base ) ) . '">' . esc_html( $text ) . '</a> ';
			}
		}
		echo '</p>';
		$rows = self::query_submissions( $status );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No submissions match that filter.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			return;
		}
		foreach ( $rows as $row ) {
			echo '<div class="postbox" style="padding: 0.5em 1em 1em; margin-bottom: 1em;">';
			echo '<h2 style="margin-bottom: 0.25em;">' . esc_html( $row->title ) . ' <span style="font-weight: normal;">(' . esc_html( ucfirst( $row->status ) ) . ')</span></h2>';
			echo '<p style="margin-top: 0;">' . esc_html( trim( (string) $row->type . ' · ' . (string) $row->organisation_name ) ) . '<br>';
			echo esc_html( sprintf( /* translators: 1: submitter name, 2: submitter email, 3: submission date. */ __( 'Submitted by %1$s (%2$s) on %3$s', 'cosplay-event-attendees-manager' ), $row->submitter_name, $row->submitter_email, $row->created_at ) ) . '</p>';
			echo '<details><summary>' . esc_html__( 'Full details', 'cosplay-event-attendees-manager' ) . '</summary>';
			echo '<table class="form-table" role="presentation">';
			$fields = array(
				__( 'Category', 'cosplay-event-attendees-manager' )    => $row->category_name,
				__( 'Subcategory', 'cosplay-event-attendees-manager' ) => $row->subcategory_name,
				__( 'Resource address', 'cosplay-event-attendees-manager' ) => $row->url,
				__( 'About the resource', 'cosplay-event-attendees-manager' ) => $row->description,
			);
			if ( $row->created_resource_id ) {
				$fields[ __( 'Resource created', 'cosplay-event-attendees-manager' ) ] = '#' . (int) $row->created_resource_id;
			}
			foreach ( $fields as $label => $value ) {
				if ( '' === (string) $value ) {
					continue;
				}
				echo '<tr><th scope="row" style="padding: 4px 10px 4px 0;">' . esc_html( $label ) . '</th><td style="padding: 4px 0;">' . esc_html( $value ) . '</td></tr>';
			}
			echo '</table></details>';
			echo '<p style="margin-bottom: 0;">';
			if ( 'new' === $row->status ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display: inline;">';
				echo '<input type="hidden" name="action" value="ceam_dir_submission_approve">';
				echo '<input type="hidden" name="submission_id" value="' . esc_attr( $row->id ) . '">';
				wp_nonce_field( 'ceam_dir_submission_approve' );
				echo '<button type="submit" class="button button-primary">' . esc_html__( 'Approve: create Draft resource', 'cosplay-event-attendees-manager' ) . '</button></form> ';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display: inline;">';
				echo '<input type="hidden" name="action" value="ceam_dir_submission_reject">';
				echo '<input type="hidden" name="submission_id" value="' . esc_attr( $row->id ) . '">';
				wp_nonce_field( 'ceam_dir_submission_reject' );
				echo '<button type="submit" class="button">' . esc_html__( 'Reject', 'cosplay-event-attendees-manager' ) . '</button></form> ';
			}
			echo '<a class="button" href="' . esc_url( add_query_arg( 'ceam_dir_sub_delete', (int) $row->id, $base ) ) . '">' . esc_html__( 'Delete', 'cosplay-event-attendees-manager' ) . '</a>';
			echo '</p></div>';
		}
		echo '</div>';
	}

	/** The delete check for one submission, on the calendar pattern. */
	private function render_submission_delete( $submission_id ) {
		$submission = self::get_submission( $submission_id );
		if ( ! $submission ) {
			echo '<p>' . esc_html__( 'That submission no longer exists.', 'cosplay-event-attendees-manager' ) . '</p>';
			return;
		}
		echo '<h2>' . esc_html__( 'Delete this submission?', 'cosplay-event-attendees-manager' ) . '</h2>';
		echo '<p>' . esc_html( sprintf( /* translators: %s: the submitted resource title. */ __( 'Delete the submission for %s? The submitter name and email held on it are deleted with it. This cannot be undone.', 'cosplay-event-attendees-manager' ), $submission->title ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="ceam_dir_submission_delete">';
		echo '<input type="hidden" name="submission_id" value="' . esc_attr( $submission_id ) . '">';
		wp_nonce_field( 'ceam_dir_submission_delete' );
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Delete submission', 'cosplay-event-attendees-manager' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=ceam-dir-submissions' ) ) . '">' . esc_html__( 'Keep it', 'cosplay-event-attendees-manager' ) . '</a></form>';
	}

}
