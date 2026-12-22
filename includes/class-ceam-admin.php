<?php
/**
 * WordPress administration interface.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Admin {

	/**
	 * Event administration component.
	 *
	 * @var CEAM_Event_Admin
	 */
	private $events;

	/**
	 * Activity administration component.
	 *
	 * @var CEAM_Slot_Admin
	 */
	private $slots;

	/**
	 * Character administration component.
	 *
	 * @var CEAM_Character_Admin
	 */
	private $characters;

	/**
	 * Slot-specific character rule administration component.
	 *
	 * @var CEAM_Slot_Character_Rule_Admin
	 */
	private $slot_character_rules;

	/** Catalogue tools component. */
	private $catalogue_tools;

	/**
	 * Initialise administration components.
	 */
	public function __construct() {
		$this->events               = new CEAM_Event_Admin();
		$this->slots                = new CEAM_Slot_Admin();
		$this->characters           = new CEAM_Character_Admin();
		$this->slot_character_rules = new CEAM_Slot_Character_Rule_Admin();
		$this->catalogue_tools = new CEAM_Catalogue_Tools();
	}

	/**
	 * Register administration hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ), 20 );
		// 0.81.0: eight visible sections, short section tabs,
		// native count bubbles and the WordPress Dashboard widget.
		CEAM_Admin_Navigation::init();
		// 0.85.0: the expandable Needs doing queues and their
		// one POST quick action handler.
		CEAM_Needs_Doing::init();
		// 0.90.0: the Buttons tab's reset to defaults is its
		// own admin-post action, like the test email on Email.
		add_action( 'admin_post_ceam_reset_button_style', array( $this, 'handle_button_style_reset' ) );
		add_action( 'all_admin_notices', array( $this, 'render_admin_tabs' ) );
		$this->events->init();
		$this->slots->init();
		$this->characters->init();
		$this->slot_character_rules->init();
		$this->catalogue_tools->init();
	}

	/**
	 * Add the plugin's top-level administration page.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_menu_page(
			__( 'Cosplay Event Attendees', 'cosplay-event-attendees-manager' ),
			__( 'Event Attendees', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-dashboard',
			array( $this, 'render_dashboard' ),
			'dashicons-groups',
			58
		);
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Settings', 'cosplay-event-attendees-manager' ),
			__( 'Settings', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Whether a page slug is a CEAM admin screen (0.53.0).
	 *
	 * The same registry the navigation uses, so anything that must
	 * keep itself to CEAM screens - the fault-code link
	 * script in CEAM_Admin_Help - agrees with the tab bar
	 * about which screens those are, and a new screen is
	 * added in one place.
	 *
	 * @param string $page The admin page slug.
	 * @return bool
	 */
	public static function is_ceam_admin_page( $page ) {
		return null !== CEAM_Admin_Navigation::section_for_page( $page );
	}

	/**
	 * Print the short section tabs above a CEAM admin
	 * screen (0.47.0).
	 *
	 * Hooked to all_admin_notices, which fires at the top
	 * of every admin screen's content, so no screen's own
	 * render code is touched: the bar appears on CEAM
	 * screens only (the current page slug must map to a
	 * hub step, and the viewer must be an administrator),
	 * with the tab for the step the screen belongs to
	 * marked active. The tabs are plain links to the
	 * existing screen addresses - navigation only; the
	 * WordPress submenu is unchanged and every screen
	 * keeps working exactly as before.
	 *
	 * @return void
	 */
	public function render_admin_tabs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which screen is showing.
		if ( null === CEAM_Admin_Navigation::section_for_page( $page ) ) {
			return;
		}
		CEAM_Admin_Navigation::render_tabs( $page );
		// Every CEAM screen links to the Admin Help section about
		// that screen. The mapping lives in CEAM_Admin_Help.
		$help_section = CEAM_Admin_Help::section_for_page( $page );
		if ( null !== $help_section ) :
			?>
			<p class="ceam-admin-help-button"><a class="button" href="<?php echo esc_url( CEAM_Admin_Help::section_url( $help_section ) ); ?>"><?php echo esc_html( CEAM_Admin_Help::PAGE_SLUG === $page ? __( 'How Admin Help works', 'cosplay-event-attendees-manager' ) : __( 'Help for this screen', 'cosplay-event-attendees-manager' ) ); ?></a></p>
			<?php
		endif;
	}

	/**
	 * The Settings tabs (0.82.0; Buttons added in 0.90.0).
	 *
	 * One registered settings group per tab is the save
	 * safety rule, not a tidy up. WordPress options.php
	 * walks every option registered in the submitted group
	 * and calls update_option() for each one, with null
	 * where the field was absent. A tab form must therefore
	 * contain every option in its own group and no option
	 * from another tab. Option names, sanitisers and the
	 * one registered default are unchanged from the single
	 * group screen. Advanced has nine registered options
	 * since 0.85.0, plugin updates and the eight Overview
	 * Needs doing quick action toggles, in one form that
	 * contains every one of them; the feed, shortcodes,
	 * hidden proposals and reset are separate actions or
	 * reference panels.
	 *
	 * 0.90.0 adds an eighth tab, Buttons (group
	 * ceam_settings_buttons, 23 options, every one
	 * registered with its agreed default), whose form
	 * contains every Buttons control and no other option,
	 * under the same one group per tab rule. Its reset to
	 * defaults is a separate admin-post form on the tab,
	 * as the test email is on Email.
	 *
	 * 0.92.0 adds a ninth tab, Registration (group
	 * ceam_settings_registration, one option: the five
	 * signup question slots CEAM_Signup_Questions owns),
	 * under the same rule: the tab's form contains that
	 * one option and no other, and the module renders
	 * the tab's fields.
	 *
	 * 0.93.0 adds a tenth tab, Stats (group
	 * ceam_settings_stats: the Overview panel switches
	 * CEAM_Stats owns and the profile view switches and
	 * release date CEAM_Profile_Views owns), under the
	 * same rule, with the two modules rendering the
	 * tab's fields between them.
	 *
	 * @return array Tab key to label, group and save pattern.
	 */
	private function settings_tabs() {
		return array(
			'members'    => array( 'label' => __( 'Members', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_members', 'top_save' => true ),
			'events'     => array( 'label' => __( 'Events', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_events', 'top_save' => false ),
			'email'      => array( 'label' => __( 'Email', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_email', 'top_save' => true ),
			'enquiries'  => array( 'label' => __( 'Enquiries', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_enquiries', 'top_save' => true ),
			'dashboards' => array( 'label' => __( 'Dashboards', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_dashboards', 'top_save' => true ),
			'for-fun'    => array( 'label' => __( 'For Fun', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_for_fun', 'top_save' => true ),
			'buttons'    => array( 'label' => __( 'Buttons', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_buttons', 'top_save' => true ),
			'registration' => array( 'label' => __( 'Registration', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_registration', 'top_save' => true ),
			'stats'      => array( 'label' => __( 'Stats', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_stats', 'top_save' => true ),
			'advanced'   => array( 'label' => __( 'Advanced', 'cosplay-event-attendees-manager' ), 'group' => 'ceam_settings_advanced', 'top_save' => false ),
		);
	}

	/**
	 * Current Settings tab. No tab, and any unknown tab, is Members,
	 * so the old Settings address keeps working.
	 *
	 * @return string
	 */
	private function current_settings_tab() {
		$tab = isset( $_GET['ceam_tab'] ) ? sanitize_key( wp_unslash( $_GET['ceam_tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which tab is showing.
		return isset( $this->settings_tabs()[ $tab ] ) ? $tab : 'members';
	}

	/**
	 * Settings address for one tab.
	 *
	 * The tab is in the address on purpose. settings_fields()
	 * prints the current request address as the WordPress
	 * referer field, and options.php redirects to that
	 * referer with settings-updated added, so a save comes
	 * back to the tab it was made from with the core notice.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	private function settings_tab_url( $tab ) {
		return add_query_arg( array( 'page' => 'ceam-settings', 'ceam_tab' => $tab ), admin_url( 'admin.php' ) );
	}

	/** Plain admin style and the unsaved changes warning, Settings only. */
	public function enqueue_settings_assets() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which screen is showing.
		if ( 'ceam-settings' !== $page || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_style( 'ceam-admin' );
		$path  = CEAM_PATH . 'assets/js/ceam-settings.js';
		$mtime = file_exists( $path ) ? filemtime( $path ) : false;
		wp_enqueue_script( 'ceam-settings', CEAM_URL . 'assets/js/ceam-settings.js', array(), false !== $mtime ? (string) $mtime : CEAM_VERSION, true );
	}

	/**
	 * One save button for a tab form. Long tabs print the same
	 * button above and below the panels, in the same form.
	 *
	 * @param string $tab Tab key.
	 * @return void
	 */
	private function settings_save_button( $tab ) {
		$tabs = $this->settings_tabs();
		?>
		<p class="ceam-settings-save"><button type="submit" class="button button-primary"><?php echo esc_html( sprintf( /* translators: %s: Settings tab name. */ __( 'Save %s settings', 'cosplay-event-attendees-manager' ), $tabs[ $tab ]['label'] ) ); ?></button></p>
		<?php
	}

	/**
	 * Register the plugin settings (Settings API).
	 *
	 * Item 14 (live inspection): the configurable settings so far are
	 * which profile fields are mandatory (ceam_mandatory_profile_fields,
	 * an array of field keys), the default profile visibility
	 * (ceam_default_profile_visibility) and the default member icon URL
	 * (ceam_default_member_icon_url), both added in 0.19.0.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting( 'ceam_settings_members', 'ceam_mandatory_profile_fields', array( 'sanitize_callback' => array( $this, 'sanitize_mandatory_profile_fields' ) ) );
		register_setting( 'ceam_settings_members', 'ceam_default_profile_visibility', array( 'sanitize_callback' => array( $this, 'sanitize_default_profile_visibility' ), 'default' => 'public' ) );
		// 0.20.0 fix: no registered 'default' for the icon URL,
		// and a dedicated sanitize callback. With a registered
		// default, core's get_option() reports the logo URL as
		// the option's value whenever no row is stored, and a
		// cleared field did not survive the Settings save -
		// emptying it left the logo URL in place (live test,
		// Part D §4). The never-saved fallback to the logo URL
		// lives in CEAM_Member_Portal::get_default_member_icon_url()
		// instead, so a cleared field now stores a real empty
		// value and stays cleared.
		register_setting( 'ceam_settings_members', 'ceam_default_member_icon_url', array( 'sanitize_callback' => array( $this, 'sanitize_default_member_icon_url' ) ) );
		// 0.40.1: the character awaiting image URL - the same
		// shape as the icon URL above (dedicated sanitizer, no
		// registered 'default'), so a cleared field stores a
		// real empty value and empty is the off state. The
		// value is read where character images are rendered
		// (CEAM_Member_Portal::get_character_placeholder_url()).
		register_setting( 'ceam_settings_members', 'ceam_character_placeholder_url', array( 'sanitize_callback' => array( $this, 'sanitize_character_placeholder_url' ) ) );
		// 0.22.0 (Stage 5): the finder and map settings. Each is its
		// own ceam_finder_* option holding 'yes' or 'no', defaulting
		// to Simon's chosen answer - except the nearby-search radius,
		// which is a number of miles with its own option and
		// sanitizer (see below). The labels and descriptions live
		// in CEAM_Member_Portal::get_finder_setting_definitions().
		foreach ( CEAM_Member_Portal::get_finder_setting_definitions() as $setting_key => $definition ) {
			register_setting( 'ceam_settings_members', 'ceam_finder_' . $setting_key, array( 'sanitize_callback' => array( $this, 'sanitize_finder_setting' ) ) );
		}
		// 0.22.0 (Stage 5): the nearby-search radius in miles. A
		// number, not a yes/no toggle, so it is registered separately
		// with its own sanitizer. Defaults to Simon's chosen 10.
		register_setting( 'ceam_settings_members', 'ceam_finder_nearby_radius_miles', array( 'sanitize_callback' => array( $this, 'sanitize_nearby_radius' ) ) );
		// 0.23.0 (Stage 6): the Notifications settings - the From
		// address and name, the admin alert recipient, and one
		// yes/no toggle per email type. Labels and defaults live
		// in CEAM_Mail. No 'default' is registered for any of
		// these: the fallbacks (admin email, site name, the
		// per-type defaults) are applied where the values are
		// read, so a cleared field stores a real empty value and
		// falls back cleanly (the 0.20.0 icon-URL lesson).
		// 0.31.0: the editable subject/body templates are NOT
		// registered here any more. They moved to the Email
		// templates screen, whose save handler writes the same
		// ceam_mail_tpl_<key>_subject/_body options directly and
		// sanitises in the handler - the Settings screen no
		// longer renders those fields, so nothing posts them
		// through options.php.
		register_setting( 'ceam_settings_email', 'ceam_mail_from_email', array( 'sanitize_callback' => array( $this, 'sanitize_mail_address' ) ) );
		register_setting( 'ceam_settings_email', 'ceam_mail_from_name', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ceam_settings_email', 'ceam_mail_admin_recipient', array( 'sanitize_callback' => array( $this, 'sanitize_mail_address' ) ) );
		// 0.78.0: the rolling hourly CEAM mail ceiling. No
		// registered default, as above; CEAM_Mail reads blank
		// or invalid as 80 and clamps the rest to 1-500.
		register_setting( 'ceam_settings_email', CEAM_Mail::HOURLY_LIMIT_OPTION, array( 'sanitize_callback' => array( 'CEAM_Mail', 'sanitize_hourly_limit' ) ) );
		foreach ( CEAM_Mail::get_email_types() as $mail_type => $mail_type_definition ) {
			register_setting( 'ceam_settings_email', 'ceam_mail_notify_' . $mail_type, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		}
		// 0.24.0 (Stage 7): the Character catalogue settings -
		// three yes/no toggles, each defaulting to Simon's chosen
		// Stage 7 behaviour and applied where the value is read
		// (CEAM_Character_Proposals and CEAM_Public), so no
		// 'default' is registered here either: proposals limited
		// to CA Members (Q10), proposal image/reference-link
		// attachments (Q4) and member costume photos on the
		// registration form (Q5).
		register_setting( 'ceam_settings_events', 'ceam_catalogue_proposals_members_only', array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_events', 'ceam_catalogue_proposal_attachments', array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_events', 'ceam_catalogue_costume_photos', array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		// 0.88.0: the Character picker settings, one grouped
		// panel on the Events tab beside the catalogue
		// settings above. Each defaults to Simon's chosen
		// answer for the search first picker and is applied
		// where the value is read, in CEAM_Character_Picker,
		// so no 'default' is registered here either:
		// pictures while choosing (no), matches shown at a
		// time (20), taken characters visible in
		// registration (yes), your characters first in
		// registration (yes), unclaimed characters on the
		// browse page (no) and unclaimed characters in the
		// games (no). Structural rules are not settings and
		// stay baked in: selected characters are always
		// submitted, the server rechecks, and Reserved and
		// lock rules are unchanged.
		register_setting( 'ceam_settings_events', CEAM_Character_Picker::PICTURES_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_events', CEAM_Character_Picker::PAGE_SIZE_OPTION, array( 'sanitize_callback' => array( 'CEAM_Character_Picker', 'sanitize_page_size' ) ) );
		register_setting( 'ceam_settings_events', CEAM_Character_Picker::REG_SHOW_TAKEN_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_events', CEAM_Character_Picker::REG_OWN_FIRST_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_events', CEAM_Character_Picker::DIRECTORY_UNCLAIMED_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_events', CEAM_Character_Picker::GAMES_UNCLAIMED_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		// 0.25.0 (Stage 9): the Reports & exports setting -
		// whether CSV exports include member email addresses.
		// Simon's Q9 answer was No, and the fallback when the
		// option has never been saved is 'no', applied in
		// CEAM_Reports::include_emails_in_exports() where the
		// value is read; no 'default' is registered here, as
		// with the Stage 6 and Stage 7 settings.
		register_setting( 'ceam_settings_events', CEAM_Reports::EMAILS_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		// 0.26.0 (Stage 8): the Archive setting - whether
		// archived events are frozen (Q10). Simon's answer was
		// Yes, and the fallback when the option has never been
		// saved is 'yes', applied in
		// CEAM_Archive::freeze_enabled() where the value is
		// read; no 'default' is registered here, as with the
		// Stage 6, 7 and 9 settings.
		register_setting( 'ceam_settings_events', CEAM_Archive::FREEZE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		// 0.27.0 (Stage 10): the account-closure setting -
		// whether closing an account also deletes the member's
		// profile image attachment (Q2). Simon's answer was Yes,
		// and the fallback when the option has never been saved
		// is 'yes', applied in
		// CEAM_Member_Portal::delete_profile_image_on_closure()
		// where the value is read; no 'default' is registered
		// here, as with the Stage 6, 7, 8 and 9 settings.
		register_setting( 'ceam_settings_members', CEAM_Member_Portal::CLOSE_DELETE_IMAGE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_advanced', CEAM_Updater::ENABLED_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		// 0.39.0 (Member Help): the address of the page
		// carrying the [ceam_member_help] shortcode. No
		// 'default' is registered, as with the Stage 6, 7, 8
		// and 9 settings: the fallback (no help lines
		// anywhere) is applied in CEAM_Help::help_page_url()
		// where the value is read, so a cleared field stores
		// a real empty value and stays cleared.
		register_setting( 'ceam_settings_members', CEAM_Help::HELP_URL_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		// 0.54.0: event appearance enquiries. No 'default' is
		// registered for any of these, as everywhere else: the
		// fallbacks (form off, verification on, no response
		// promise, the admin recipient, the retention schedule)
		// are applied in CEAM_Enquiries where the values are
		// read, so a cleared field stores a real empty value.
		// The number settings store whole numbers and are
		// clamped where read.
		register_setting( 'ceam_settings_enquiries', 'ceam_enquiry_form_enabled', array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_enquiries', 'ceam_enquiry_verification', array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_enquiries', 'ceam_enquiry_thread_enabled', array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_enquiries', 'ceam_enquiry_alert_recipient', array( 'sanitize_callback' => array( $this, 'sanitize_mail_address' ) ) );
		register_setting( 'ceam_settings_enquiries', 'ceam_enquiry_response_promise', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ceam_settings_enquiries', 'ceam_enquiry_privacy_url', array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		register_setting( 'ceam_settings_enquiries', 'ceam_enquiry_privacy_contact', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ceam_settings_enquiries', 'ceam_enquiry_privacy_version', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		foreach ( array( 'ceam_enquiry_token_days', 'ceam_enquiry_rate_ip', 'ceam_enquiry_rate_email', 'ceam_enquiry_retention_spam_days', 'ceam_enquiry_retention_declined_months', 'ceam_enquiry_retention_confirmed_years', 'ceam_enquiry_thread_days', 'ceam_enquiry_thread_rate_hour', 'ceam_enquiry_thread_write_day' ) as $enquiry_number ) {
			register_setting( 'ceam_settings_enquiries', $enquiry_number, array( 'sanitize_callback' => 'absint' ) );
		}
		// 0.61.0: automatic Member Feature Notices. The notice
		// itself is bundled in CEAM_Feature_Notice and needs no
		// routine admin; this is only a default-on kill switch,
		// the fallback applied in notices_enabled() where the
		// value is read, as with the settings above.
		register_setting( 'ceam_settings_members', CEAM_Feature_Notice::ENABLED_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		// 0.62.0: display dashboards, Star Wars inspired skin
		// added in 0.63.0, Toy Story inspired in 0.64.0 and
		// Ghostbusters inspired in 0.65.0 and Back to the
		// Future inspired in 0.66.0 and Doctor Who
		// inspired in 0.67.0, with the dashboards
		// index page in 0.68.0, the privacy light visit
		// counter in 0.69.0 and the For Fun hub in 0.70.0, whose defaults CEAM_Dashboard_Visits
		// applies where they are read in the same way.
		// Jarvis is the first skin
		// over one shared data contract. No defaults are
		// registered: CEAM_Display_Dashboards applies Simon's
		// chosen defaults and clamps numbers where they are
		// read, as with the settings above.
		foreach ( array( CEAM_Display_Dashboards::JARVIS_ENABLED_OPTION, CEAM_Display_Dashboards::STAR_WARS_ENABLED_OPTION, CEAM_Display_Dashboards::TOY_STORY_ENABLED_OPTION, CEAM_Display_Dashboards::GHOSTBUSTERS_ENABLED_OPTION, CEAM_Display_Dashboards::BACK_TO_THE_FUTURE_ENABLED_OPTION, CEAM_Display_Dashboards::DOCTOR_WHO_ENABLED_OPTION, CEAM_Display_Dashboards::INDEX_ENABLED_OPTION, CEAM_Display_Dashboards::FOR_FUN_ENABLED_OPTION, CEAM_Display_Dashboards::DASHBOARD_LINKS_OPTION, CEAM_Display_Dashboards::MEMBERS_PANEL_OPTION, CEAM_Display_Dashboards::SOUND_ALLOWED_OPTION, CEAM_Dashboard_Visits::ENABLED_OPTION, CEAM_Dashboard_Visits::COUNT_ADMINS_OPTION ) as $display_toggle ) {
			register_setting( 'ceam_settings_dashboards', $display_toggle, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		}
		foreach ( array( CEAM_Display_Dashboards::MAX_EVENTS_OPTION, CEAM_Display_Dashboards::AUTO_CYCLE_OPTION, CEAM_Display_Dashboards::SEASON_YEAR_OPTION, CEAM_Display_Dashboards::WORTHING_EVENT_OPTION, CEAM_Display_Dashboards::CARNIVAL_QTY_OPTION, CEAM_Display_Dashboards::MAX_ATTENDANCE_YEAR_OPTION ) as $display_number ) {
			register_setting( 'ceam_settings_dashboards', $display_number, array( 'sanitize_callback' => 'absint' ) );
		}
		register_setting( 'ceam_settings_dashboards', CEAM_Display_Dashboards::MAX_ATTENDANCE_OPTION, array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ceam_settings_dashboards', CEAM_Display_Dashboards::JARVIS_IMAGE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		register_setting( 'ceam_settings_dashboards', CEAM_Display_Dashboards::STAR_WARS_IMAGE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		register_setting( 'ceam_settings_dashboards', CEAM_Display_Dashboards::TOY_STORY_IMAGE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		register_setting( 'ceam_settings_dashboards', CEAM_Display_Dashboards::GHOSTBUSTERS_IMAGE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		register_setting( 'ceam_settings_dashboards', CEAM_Display_Dashboards::BACK_TO_THE_FUTURE_IMAGE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		register_setting( 'ceam_settings_dashboards', CEAM_Display_Dashboards::DOCTOR_WHO_IMAGE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		// 0.71.0: the eight For Fun pages and the Our
		// Allstars choices that could plausibly change.
		// Defaults are applied where they are read, in
		// CEAM_For_Fun, as with the settings above.
		foreach ( array_keys( CEAM_For_Fun::features() ) as $for_fun_slug ) {
			register_setting( 'ceam_settings_for_fun', CEAM_For_Fun::enabled_option( $for_fun_slug ), array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		}
		foreach ( array_keys( CEAM_For_Fun::homage_toggles() ) as $homage_toggle ) {
			register_setting( 'ceam_settings_for_fun', $homage_toggle, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		}
		foreach ( array_keys( CEAM_For_Fun::homage_wording() ) as $homage_text ) {
			register_setting( 'ceam_settings_for_fun', $homage_text, array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
		}
		register_setting( 'ceam_settings_for_fun', CEAM_For_Fun::PHOTO_PREFERENCE_OPTION, array( 'sanitize_callback' => array( 'CEAM_For_Fun', 'sanitize_photo_preference' ) ) );
		// 0.73.0: the logo override for downloadable cards.
		register_setting( 'ceam_settings_for_fun', CEAM_For_Fun::LOGO_URL_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_member_help_url' ) ) );
		// 0.73.0: parade growth, one validated setting for
		// every console and Our Allstars. Empty or invalid
		// reads back as the shipped figures.
		register_setting( 'ceam_settings_dashboards', CEAM_Display_Dashboards::PARADE_GROWTH_OPTION, array( 'sanitize_callback' => array( 'CEAM_Display_Dashboards', 'sanitize_parade_growth' ) ) );
		// 0.76.0: member history queries. No defaults are
		// registered: CEAM_History_Queries applies the switch,
		// the two member limits and the retention period where
		// they are read, as with the settings above. The two
		// email switches are CEAM_Mail types and register with
		// the other notification types.
		register_setting( 'ceam_settings_members', CEAM_History_Queries::ENABLED_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		foreach ( array( CEAM_History_Queries::MAX_OPEN_OPTION, CEAM_History_Queries::PER_DAY_OPTION, CEAM_History_Queries::RETENTION_OPTION ) as $history_query_number ) {
			register_setting( 'ceam_settings_members', $history_query_number, array( 'sanitize_callback' => 'absint' ) );
		}
		// 0.77.0: birthday shout outs. No defaults are
		// registered: CEAM_Birthdays applies the switch, the
		// upcoming window and the leap day choice where they
		// are read, as with the settings above.
		register_setting( 'ceam_settings_members', CEAM_Birthdays::ENABLED_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_members', CEAM_Birthdays::UPCOMING_DAYS_OPTION, array( 'sanitize_callback' => array( 'CEAM_Birthdays', 'sanitize_upcoming_days' ) ) );
		register_setting( 'ceam_settings_members', CEAM_Birthdays::LEAP_DAY_OPTION, array( 'sanitize_callback' => array( 'CEAM_Birthdays', 'sanitize_leap_day' ) ) );
		// 0.80.0: the Gallery. No defaults are registered:
		// CEAM_Event_Gallery applies the photos before See
		// more and the event order where they are read, as
		// with the settings above. The structural choices
		// stay baked in: archived events with approved
		// photos only, the cover as hero, and one manual
		// order per event.
		register_setting( 'ceam_settings_events', CEAM_Event_Gallery::PHOTOS_BEFORE_MORE_OPTION, array( 'sanitize_callback' => array( 'CEAM_Event_Gallery', 'sanitize_photos_before_more' ) ) );
		register_setting( 'ceam_settings_events', CEAM_Event_Gallery::ORDER_OPTION, array( 'sanitize_callback' => array( 'CEAM_Event_Gallery', 'sanitize_gallery_order' ) ) );
		// 0.85.0: Overview Needs doing quick actions, one
		// toggle per queue, all on by default. No defaults
		// are registered: CEAM_Needs_Doing applies the
		// fallback where each switch is read, as with the
		// settings above. They are in the Advanced group, so
		// the Advanced form carries all eight beside plugin
		// updates, the one form for the one group. The item
		// cap of 10 and the stale guards are structural and
		// stay baked in.
		foreach ( array_keys( CEAM_Needs_Doing::queues() ) as $needs_doing_queue ) {
			register_setting( 'ceam_settings_advanced', CEAM_Needs_Doing::quick_actions_option( $needs_doing_queue ), array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		}
		// 0.90.0: the Buttons tab (design system programme).
		// One option per control, each registered with the
		// agreed default, the Comic Pop system, following
		// the ceam_default_profile_visibility precedent, and
		// sanitised through CEAM_Button_Style's dispatch, so
		// each option's own default is its fallback. The
		// closure keeps 23 controls on that one code path;
		// CEAM_Button_Style::values() reads them back.
		foreach ( CEAM_Button_Style::defaults() as $ceam_btn_option => $ceam_btn_default ) {
			register_setting( 'ceam_settings_buttons', $ceam_btn_option, array( 'sanitize_callback' => function ( $value ) use ( $ceam_btn_option ) { return CEAM_Button_Style::sanitize_value( $ceam_btn_option, $value ); }, 'default' => $ceam_btn_default ) );
		}
		// 0.92.0: the Registration tab's one option, the
		// five signup question slots, registered with the
		// starter set as its default and sanitised by the
		// module that owns it, CEAM_Signup_Questions.
		register_setting( 'ceam_settings_registration', CEAM_Signup_Questions::OPTION, array( 'sanitize_callback' => array( 'CEAM_Signup_Questions', 'sanitize_questions' ), 'default' => CEAM_Signup_Questions::defaults() ) );
		// 0.93.0: the Stats tab. The panel switches and
		// the profile view switches are yes/no toggles,
		// all on by default, and the release date has the
		// module's own sanitiser. No defaults are
		// registered: CEAM_Stats and CEAM_Profile_Views
		// apply the fallbacks where the values are read,
		// as with the Stage 6 to 10 settings, so a cleared
		// or never saved value reads as the agreed
		// behaviour.
		foreach ( CEAM_Stats::setting_options() as $stats_option ) {
			register_setting( 'ceam_settings_stats', $stats_option, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		}
		register_setting( 'ceam_settings_stats', CEAM_Profile_Views::TRACKING_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_stats', CEAM_Profile_Views::MEMBER_VISIBLE_OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_yes_no' ) ) );
		register_setting( 'ceam_settings_stats', CEAM_Profile_Views::RELEASE_DATE_OPTION, array( 'sanitize_callback' => array( 'CEAM_Profile_Views', 'sanitize_release_date' ) ) );
	}

	/**
	 * Reset the Buttons settings to their defaults.
	 *
	 * The Buttons tab's own admin-post action: capability
	 * and nonce first, then every ceam_btn_ option row is
	 * deleted, which is a complete reset because every
	 * read falls back to the registered defaults. The
	 * admin is returned to the Buttons tab with a flag the
	 * tab turns into a notice.
	 *
	 * @return void
	 */
	public function handle_button_style_reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( 'ceam_reset_button_style' );
		CEAM_Button_Style::reset();
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-settings', 'ceam_tab' => 'buttons', 'ceam_buttons_reset' => 'done' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Keep a yes/no setting to 'yes' or 'no' (0.23.0).
	 *
	 * @param mixed $value Submitted value.
	 * @return string 'yes' or 'no'.
	 */
	public function sanitize_yes_no( $value ) {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Keep an email setting to a valid address, or empty (0.23.0).
	 *
	 * Empty is a deliberate state, not an error: it means "use the
	 * fallback" (the site admin email), which CEAM_Mail applies
	 * where the value is read. An invalid non-empty value also
	 * stores empty, so a typo can never put a broken address in
	 * front of members.
	 *
	 * @param mixed $value Submitted value.
	 * @return string Email address, or ''.
	 */
	public function sanitize_mail_address( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = sanitize_email( trim( $value ) );
		return is_email( $value ) ? $value : '';
	}

	/**
	 * Keep a finder/map setting to 'yes' or 'no'.
	 *
	 * @param mixed $value Submitted value.
	 * @return string 'yes' or 'no'.
	 */
	public function sanitize_finder_setting( $value ) {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Keep the nearby-search radius to whole miles, 1–50.
	 *
	 * Distances are computed locally in PHP, so there is no
	 * service-side cap on the radius - 50 miles is only a sane
	 * bound. Anything invalid becomes the 10-mile default.
	 *
	 * @param mixed $value Submitted value.
	 * @return int Miles, 1–50.
	 */
	public function sanitize_nearby_radius( $value ) {
		$miles = absint( $value );
		if ( $miles < 1 ) {
			return 10;
		}
		return min( $miles, 50 );
	}

	/**
	 * Keep only known mandatory profile field keys.
	 *
	 * @param mixed $value Submitted value.
	 * @return array
	 */
	public function sanitize_mandatory_profile_fields( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_intersect( $value, array( 'town', 'postcode', 'biography', 'characters' ) ) );
	}

	/**
	 * Keep only a known default profile visibility value.
	 *
	 * An unknown value falls back to Public, the default.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_default_profile_visibility( $value ) {
		if ( ! in_array( $value, array( 'private', 'members', 'public' ), true ) ) {
			return 'public';
		}
		return $value;
	}

	/**
	 * Sanitize the default member icon URL (0.20.0 fix).
	 *
	 * An empty value is a deliberate choice, not an error: it
	 * means "no default icon", and members with no profile image
	 * fall back to the WordPress default avatar (see
	 * CEAM_Member_Portal::get_member_image()). It is returned
	 * as-is so clearing the field stores an empty value; the
	 * bare esc_url_raw callback used before gave the Settings
	 * save no explicit empty state to keep. A non-empty value
	 * is validated as a URL exactly as before.
	 *
	 * @param mixed $value Submitted value.
	 * @return string URL, or '' when the field was cleared.
	 */
	public function sanitize_default_member_icon_url( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		return esc_url_raw( $value );
	}

	/**
	 * Sanitize the character awaiting image URL (0.40.1).
	 *
	 * The same shape as the default member icon URL
	 * sanitizer, for the same reason: an empty value is a
	 * deliberate state, not an error - it means "no awaiting
	 * image", and characters with no photo keep the current
	 * placeholder blocks and empty spaces
	 * (CEAM_Member_Portal::get_character_placeholder_url()).
	 * A non-empty value is validated as a URL.
	 *
	 * @param mixed $value Submitted value.
	 * @return string URL, or '' when the field was cleared.
	 */
	public function sanitize_character_placeholder_url( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		return esc_url_raw( $value );
	}

	/**
	 * Sanitize the Member Help page URL (0.39.0).
	 *
	 * The same shape as the default member icon URL
	 * sanitizer, for the same reason: an empty value is a
	 * deliberate state, not an error - it means "no help
	 * page set", and the "Need help?" lines stay hidden
	 * (CEAM_Help::help_page_url()). A non-empty value is
	 * validated as a URL.
	 *
	 * @param mixed $value Submitted value.
	 * @return string URL, or '' when the field was cleared.
	 */
	public function sanitize_member_help_url( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		return esc_url_raw( $value );
	}

	/**
	 * Render the plugin settings screen.
	 *
	 * Item 14 (live inspection): there was no Settings screen in the
	 * Event Attendees menu at all. The screen shows the plugin and
	 * database versions, the one configurable setting so far (which
	 * profile fields are mandatory - nothing ticked by default, so
	 * current behaviour is unchanged), the shortcode reference (the
	 * registration shortcode lives here, so it cannot be confused
	 * with the event-characters shortcode again), and the
	 * hidden-proposals count with a link to the Hidden tab. The
	 * member-profile settings (default visibility, default icon)
	 * were added in 0.19.0.
	 *
	 * @return void
	 */
	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		global $wpdb;
		$ceam_tab  = $this->current_settings_tab();
		$ceam_tabs = $this->settings_tabs();
		$tables   = CEAM_Database::get_table_names();
		$db_ready = CEAM_DB_VERSION === get_option( 'ceam_db_version' );
		$hidden   = get_option( 'ceam_proposals_hidden', array() );
		$hidden_count = is_array( $hidden ) ? count( $hidden ) : 0;
		$shortcodes = array(
			'[ceam_member_portal]'       => __( 'Member dashboard (members only). Since 0.77.0 it also carries today\'s opted in Happy Birthday cards for active members and administrators, with no separate shortcode to place.', 'cosplay-event-attendees-manager' ),
			'[ceam_member_notice]'       => __( 'Automatic new-feature notice for the very top of My Dashboard (active members and administrators only). Bundled with each feature release, dismissible by each member, and never used for bug fixes.', 'cosplay-event-attendees-manager' ),
			'[ceam_version]'             => __( 'The current CEAM version in small text, shown to members as Version and the number only, for below the awards in the members sidebar (active members and administrators only). Updates itself every release.', 'cosplay-event-attendees-manager' ),
			'[ceam_member_profile]'      => __( 'Member profile editor (members only).', 'cosplay-event-attendees-manager' ),
			'[ceam_my_registrations]'    => __( 'A member\'s own registrations (members only).', 'cosplay-event-attendees-manager' ),
			'[ceam_event_registration]'  => __( 'Event registration form, all open events (members only).', 'cosplay-event-attendees-manager' ),
			'[ceam_events_by_month]'    => __( 'Upcoming events grouped by month, with unplanned events as dates to be confirmed (members only).', 'cosplay-event-attendees-manager' ),
			'[ceam_character_directory]' => __( 'Character catalogue (members only).', 'cosplay-event-attendees-manager' ),
			'[ceam_character_proposal]'  => __( 'Character proposal form (members only).', 'cosplay-event-attendees-manager' ),
			'[ceam_event_characters event_id="1"]' => __( 'Characters registered for one event (members only). One shortcode per event.', 'cosplay-event-attendees-manager' ),
			'[ceam_member_directory]'    => __( 'Member directory (public; logged-out visitors see public profiles only).', 'cosplay-event-attendees-manager' ),
			'[ceam_member_help]'         => __( 'Member Help: the frequently asked questions accordion (public). Put its page address in the Member Help page URL setting on the Members tab.', 'cosplay-event-attendees-manager' ),
			'[ceam_appearance_enquiry]'  => __( 'Event appearance enquiry form (public, but off by default in the Event appearance enquiries settings on the Enquiries tab). A CEAM custom form in the registration form style; the page Heading block is its title.', 'cosplay-event-attendees-manager' ),
			'[ceam_gallery]'                   => __( 'The Gallery (public): archived events with approved photos only, the cover image whole as the hero, then the Gallery settings number of photos and the rest under See more. A cover on its own never appears, pending photos never show, and each photo opens in a larger view where the script is available.', 'cosplay-event-attendees-manager' ),
			'[ceam_events_upcoming limit="3"]' => __( 'The next few public events, for the home page (public). Soonest first, 3 by default and 1 to 12; no heading of its own, and drafts, planned, archived and past events never appear.', 'cosplay-event-attendees-manager' ),
			'[ceam_login]'              => __( 'Member login page. Logged-out visitors see the login form; logged-in members see "logged in as …" with the member menu.', 'cosplay-event-attendees-manager' ),
		);
		?>
		<div class="wrap ceam-settings">
			<h1><?php esc_html_e( 'Event Attendees Settings', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php settings_errors(); ?>
			<?php if ( isset( $_GET['ceam_buttons_reset'] ) && 'done' === sanitize_key( wp_unslash( $_GET['ceam_buttons_reset'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only. ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Button styling reset: every setting on the Buttons tab is back to its default.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_test_mail'] ) && 'sent' === sanitize_key( wp_unslash( $_GET['ceam_test_mail'] ) ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Test email sent - check the admin recipient mailbox. wp_mail() reporting success means WordPress handed the message to the mail system; if it does not arrive, the problem is the site\'s mail transport, not the plugin. The send is recorded in the Mail log.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_test_mail'] ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-001', __( 'The test email could not be sent - wp_mail() reported failure. Check the Mail log for the entry, and the site\'s mail setup.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Plugin version', 'cosplay-event-attendees-manager' ); ?>: <strong><?php echo esc_html( CEAM_VERSION ); ?></strong> &middot; <?php esc_html_e( 'Database version', 'cosplay-event-attendees-manager' ); ?>: <strong><?php echo esc_html( $db_ready ? get_option( 'ceam_db_version' ) : CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Not ready', 'cosplay-event-attendees-manager' ) ) ); ?></strong></p>
			<h2 class="nav-tab-wrapper ceam-settings-tabs">
				<?php foreach ( $ceam_tabs as $ceam_tab_key => $ceam_tab_definition ) : ?>
					<a class="nav-tab<?php echo $ceam_tab === $ceam_tab_key ? ' nav-tab-active' : ''; ?>"<?php echo $ceam_tab === $ceam_tab_key ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( $this->settings_tab_url( $ceam_tab_key ) ); ?>"><?php echo esc_html( $ceam_tab_definition['label'] ); ?></a>
				<?php endforeach; ?>
			</h2>
			<p class="description"><?php esc_html_e( 'Each tab saves only its own settings. Save this tab before opening another one.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php if ( 'members' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<div class="ceam-settings-grid">
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Mandatory profile fields', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Tick the profile fields members must fill in before their profile can be saved. Name and email are always required, because they belong to the WordPress account. Nothing is ticked by default, which keeps the current behaviour.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php $mandatory_fields = CEAM_Member_Portal::get_mandatory_profile_fields(); ?>
				<?php foreach ( CEAM_Member_Portal::get_mandatory_profile_field_labels() as $field_key => $field_label ) : ?>
				<p><label><input type="checkbox" id="ceam_mandatory_<?php echo esc_attr( $field_key ); ?>" name="ceam_mandatory_profile_fields[]" value="<?php echo esc_attr( $field_key ); ?>"<?php checked( in_array( $field_key, $mandatory_fields, true ) ); ?>> <?php echo esc_html( $field_label ); ?></label></p>
				<?php endforeach; ?>
				</section>
				<section class="ceam-settings-panel">
				<h2><?php esc_html_e( 'Member profiles', 'cosplay-event-attendees-manager' ); ?></h2>
				<p><?php esc_html_e( 'These apply to new profiles and to members with no profile image. Existing profiles are unchanged.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php $default_visibility = CEAM_Member_Portal::get_default_profile_visibility(); ?>
				<p><label for="ceam_default_profile_visibility"><?php esc_html_e( 'Default profile visibility', 'cosplay-event-attendees-manager' ); ?></label><br><select id="ceam_default_profile_visibility" name="ceam_default_profile_visibility"><option value="private" <?php selected( $default_visibility, 'private' ); ?>><?php esc_html_e( 'Private', 'cosplay-event-attendees-manager' ); ?></option><option value="members" <?php selected( $default_visibility, 'members' ); ?>><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></option><option value="public" <?php selected( $default_visibility, 'public' ); ?>><?php esc_html_e( 'Public', 'cosplay-event-attendees-manager' ); ?></option></select><br><small><?php esc_html_e( 'Visibility for a profile created without an explicit choice, including profiles imported by the Peepso port. Members can still change their own visibility on My Profile.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<?php $default_icon_url = CEAM_Member_Portal::get_default_member_icon_url(); ?>
				<p><label for="ceam_default_member_icon_url"><?php esc_html_e( 'Default member icon URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_default_member_icon_url" name="ceam_default_member_icon_url" type="url" value="<?php echo esc_attr( $default_icon_url ); ?>" size="80" placeholder="<?php echo esc_attr( CEAM_Member_Portal::DEFAULT_MEMBER_ICON_URL ); ?>"><br><small><?php esc_html_e( 'Shown in the member directory and on member detail pages when a member has no profile image. Leave empty to use the WordPress default avatar instead.', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( sprintf( __( 'The default icon is %s', 'cosplay-event-attendees-manager' ), CEAM_Member_Portal::DEFAULT_MEMBER_ICON_URL ) ); ?></small></p>
				<?php $character_placeholder_url = CEAM_Member_Portal::get_character_placeholder_url(); ?>
				<p><label for="ceam_character_placeholder_url"><?php esc_html_e( 'Character awaiting image URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_character_placeholder_url" name="ceam_character_placeholder_url" type="url" value="<?php echo esc_attr( $character_placeholder_url ); ?>" size="80"><br><small><?php esc_html_e( 'Shown wherever a character has no photo yet.', 'cosplay-event-attendees-manager' ); ?> <?php esc_html_e( 'Upload the awaiting image to the Media Library and paste its address here; replace the image or this address whenever you want a different one. Leave empty to turn it off - characters without a photo then keep the current placeholder blocks and empty spaces.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_member_help_url"><?php esc_html_e( 'Member Help page URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_member_help_url" name="ceam_member_help_url" type="url" value="<?php echo esc_attr( get_option( CEAM_Help::HELP_URL_OPTION, '' ) ); ?>" size="80"><br><small><?php esc_html_e( 'The address of the page carrying the [ceam_member_help] shortcode. While an address is set, My Profile, Event Registration and My Event Registrations each show a small "Need help?" line linking to it. Leave empty to hide those lines.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<input type="hidden" name="ceam_close_account_delete_image" value="no">
				<p><label><input type="checkbox" id="ceam_close_account_delete_image" name="ceam_close_account_delete_image" value="yes"<?php checked( CEAM_Member_Portal::delete_profile_image_on_closure() ); ?>> <?php esc_html_e( 'Delete a member\'s profile image when their account is closed', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default, as agreed (Stage 10): closing an account - by the member or by an administrator - deletes the profile image file and its Media Library record as well, so no personal data survives the closure. Untick to keep the image in the Media Library after closure, as before Stage 10.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Finder & map', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'How the Member character finder and the member directory search behave. Each checkbox defaults to the agreed Stage 5 behaviour; unticking one turns that behaviour off. The hidden field before each checkbox makes sure an unticked box is saved as "no" rather than left at its old value.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php foreach ( CEAM_Member_Portal::get_finder_setting_definitions() as $setting_key => $definition ) : ?>
				<input type="hidden" name="ceam_finder_<?php echo esc_attr( $setting_key ); ?>" value="no">
				<p><label><input type="checkbox" id="ceam_finder_<?php echo esc_attr( $setting_key ); ?>" name="ceam_finder_<?php echo esc_attr( $setting_key ); ?>" value="yes"<?php checked( CEAM_Member_Portal::finder_setting_enabled( $setting_key ) ); ?>> <?php echo esc_html( $definition['label'] ); ?></label><br><span><?php echo esc_html( $definition['description'] ); ?></span></p>
				<?php endforeach; ?>
				<p><label><?php esc_html_e( 'Nearby search radius (miles)', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_finder_nearby_radius_miles" name="ceam_finder_nearby_radius_miles" value="<?php echo esc_attr( CEAM_Member_Portal::get_nearby_radius_miles() ); ?>" step="1" style="width: 4em;"></label><br><span><?php esc_html_e( 'Location search finds members within this many miles of the searched place - members whose postcode area is within the radius, and town-only members whose town is within it. Defaults to 10 miles.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Member history queries', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'The private Something missing or wrong route under Your History on My Profile, for active CEAM members only. A member never edits history and a query changes no profile by itself; an administrator decides in History queries, and every decision is logged. Email alone never links anybody, because families share addresses. The two email switches are on the Email tab, and the wording is on Email templates.', 'cosplay-event-attendees-manager' ); ?></p>
				<input type="hidden" name="ceam_history_queries_enabled" value="no">
				<p><label><input type="checkbox" id="ceam_history_queries_enabled" name="ceam_history_queries_enabled" value="yes"<?php checked( CEAM_History_Queries::enabled() ); ?>> <?php esc_html_e( 'New history queries enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to close new queries; queries already sent stay visible to their member, a member asked for more information can still answer, and the inbox still works.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<p>
				<label><?php esc_html_e( 'Open queries per member', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_history_queries_max_open" name="ceam_history_queries_max_open" value="<?php echo esc_attr( CEAM_History_Queries::max_open() ); ?>" step="1" style="width: 5em;"></label>
				<label><?php esc_html_e( 'Queries per member per day', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_history_queries_per_day" name="ceam_history_queries_per_day" value="<?php echo esc_attr( CEAM_History_Queries::per_day() ); ?>" step="1" style="width: 5em;"></label>
				<label><?php esc_html_e( 'Closed query retention months', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_history_queries_retention_months" name="ceam_history_queries_retention_months" value="<?php echo esc_attr( CEAM_History_Queries::retention_months() ); ?>" step="1" style="width: 5em;"></label><br>
				<small><?php esc_html_e( 'Defaults 5, 5 and 24. The limits are clamped to 1-50 and retention to 1-240 months. The same open query is refused whatever these say. Retention only puts a review count and a ticked delete button in the inbox; nothing is deleted automatically.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Birthday shout outs', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Happy Birthday cards on My Dashboard, members only and opt in. Every member starts unticked, including members whose birthdate came from the Peepso port, and only the member can tick Show a birthday shout out for me on My Profile. On the day only, logged in active members and administrators see the name, favourite cosplay and photo. Private, missing or unknown visibility, inactive and unticked members never appear, and the year, age, full birthdate and contact details are never shown. There is no birthday email and nothing is posted automatically.', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-birthdays' ) ); ?>"><?php esc_html_e( 'See upcoming birthdays', 'cosplay-event-attendees-manager' ); ?></a>.</p>
				<input type="hidden" name="ceam_birthday_shout_outs_enabled" value="no">
				<p><label><input type="checkbox" id="ceam_birthday_shout_outs_enabled" name="ceam_birthday_shout_outs_enabled" value="yes"<?php checked( CEAM_Birthdays::enabled() ); ?>> <?php esc_html_e( 'Birthday shout outs enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default, which shows nobody until a member ticks the box. Untick to hide the tick box, the dashboard card and the upcoming list together; ticks already recorded are kept.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<p><label><?php esc_html_e( 'Upcoming birthdays days', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_birthday_upcoming_days" name="ceam_birthday_upcoming_days" value="<?php echo esc_attr( CEAM_Birthdays::upcoming_days() ); ?>" min="1" max="90" step="1" style="width: 5em;"></label>
				<label for="ceam_birthday_leap_day"><?php esc_html_e( '29 February in a year without one', 'cosplay-event-attendees-manager' ); ?></label> <select id="ceam_birthday_leap_day" name="ceam_birthday_leap_day"><option value="feb28" <?php selected( CEAM_Birthdays::leap_day(), 'feb28' ); ?>><?php esc_html_e( '28 February', 'cosplay-event-attendees-manager' ); ?></option><option value="mar1" <?php selected( CEAM_Birthdays::leap_day(), 'mar1' ); ?>><?php esc_html_e( '1 March', 'cosplay-event-attendees-manager' ); ?></option></select><br>
				<small><?php esc_html_e( 'The Birthdays screen lists the next 30 calendar days by default, today included, clamped to 1-90. It is the same opted in members who will actually show, day and month only. A 29 February birthday is celebrated on 28 February in a year without one unless 1 March is chosen here, and the wording under the member tick box follows this choice.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Member notices', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'A new feature announces itself at the very top of My Dashboard, where the [ceam_member_notice] shortcode sits: the notice is bundled with the feature release, each member can dismiss it once they have read it, and bug-fix releases never change it, so a dismissed notice stays dismissed. There is no notice text to write and nothing to switch on or off for a release.', 'cosplay-event-attendees-manager' ); ?></p>
			<input type="hidden" name="ceam_feature_notices_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_feature_notices_enabled" name="ceam_feature_notices_enabled" value="yes"<?php checked( CEAM_Feature_Notice::notices_enabled() ); ?>> <?php esc_html_e( 'Show automatic new-feature notices to members', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. This is only a kill switch: untick to stop feature notices appearing at all. Dismissals already recorded stay recorded, and the [ceam_version] sidebar version is unaffected.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				</div>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<?php elseif ( 'events' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<div class="ceam-settings-grid">
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Character catalogue', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Stage 7 behaviours. Each defaults to the agreed behaviour; unticking one turns that behaviour off. The hidden field before each checkbox makes sure an unticked box is saved as "no" rather than left at its old value.', 'cosplay-event-attendees-manager' ); ?></p>
				<input type="hidden" name="ceam_catalogue_proposals_members_only" value="no">
				<p><label><input type="checkbox" id="ceam_catalogue_proposals_members_only" name="ceam_catalogue_proposals_members_only" value="yes"<?php checked( CEAM_Character_Proposals::proposals_members_only() ); ?>> <?php esc_html_e( 'Character proposals are limited to CA Members', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'Only members holding the CA Member role (and administrators) can propose a character - the same gate as event registration. Untick to let any logged-in user propose, as before Stage 7.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<input type="hidden" name="ceam_catalogue_proposal_attachments" value="no">
				<p><label><input type="checkbox" id="ceam_catalogue_proposal_attachments" name="ceam_catalogue_proposal_attachments" value="yes"<?php checked( CEAM_Character_Proposals::proposal_attachments_enabled() ); ?>> <?php esc_html_e( 'Members can attach an image and reference links to a proposal', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'The proposal form offers one image upload and a reference-links box, shown to administrators during moderation. Untick to return to name/franchise/description-only proposals; images and links already submitted stay stored and visible.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<input type="hidden" name="ceam_catalogue_costume_photos" value="no">
				<p><label><input type="checkbox" id="ceam_catalogue_costume_photos" name="ceam_catalogue_costume_photos" value="yes"<?php checked( CEAM_Public::costume_photos_enabled() ); ?>> <?php esc_html_e( 'Members can add a costume photo to each activity when registering', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'Each attendance activity on the registration form gains an optional photo of the member\'s own costume, shown to the member in My Registrations and to administrators on the registration. Untick to hide the upload fields; photos already uploaded stay stored and visible.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Character picker', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'How members choose characters (0.88.0): their own characters first, one search box, and a short list of matches. Search matches the character name, its franchise and its search aliases, which are edited on each character in the catalogue. Each setting defaults to the agreed behaviour; the hidden field before each checkbox makes sure an unticked box is saved as "no" rather than left at its old value. What is not a setting: a member\'s chosen characters are always submitted with their profile, the server checks every registration choice again on save, and Reserved and character lock rules are unchanged.', 'cosplay-event-attendees-manager' ); ?></p>
				<input type="hidden" name="ceam_picker_pictures" value="no">
				<p><label><input type="checkbox" id="ceam_picker_pictures" name="ceam_picker_pictures" value="yes"<?php checked( CEAM_Character_Picker::pictures_enabled() ); ?>> <?php esc_html_e( 'Show character pictures while choosing', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'Off by default, as agreed: a small picture does not identify a character better than its name and franchise, and pictures stay where they earn their place, on profile cards and the catalogue browse page. Tick to show the catalogue picture beside each name in the profile and registration pickers.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<p><label><?php esc_html_e( 'Matches shown at a time', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_picker_page_size" name="ceam_picker_page_size" value="<?php echo esc_attr( CEAM_Character_Picker::page_size() ); ?>" min="5" max="50" step="1" style="width: 5em;"></label><br><span><?php esc_html_e( '20 by default, clamped to 5-50. Pickers show this many matches, then a Show more button for the rest. The catalogue browse page always shows 24 cards at a time.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<input type="hidden" name="ceam_registration_show_taken" value="no">
				<p><label><input type="checkbox" id="ceam_registration_show_taken" name="ceam_registration_show_taken" value="yes"<?php checked( CEAM_Character_Picker::registration_show_taken() ); ?>> <?php esc_html_e( 'Show taken characters in registration, labelled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default, as agreed: a character that is taken or full for a ticked activity stays visible with its position in words, but cannot be chosen, so nobody thinks it is missing and proposes it again. Untick to return to hiding characters that are full on every activity that day, as before 0.88.0. A character hidden from an activity by a slot rule is never listed for that activity either way.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<input type="hidden" name="ceam_registration_own_first" value="no">
				<p><label><input type="checkbox" id="ceam_registration_own_first" name="ceam_registration_own_first" value="yes"<?php checked( CEAM_Character_Picker::registration_own_first() ); ?>> <?php esc_html_e( 'Your characters first in registration', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default, as agreed: the characters from the member\'s own profile are offered as one-tap choices at the top of each date\'s picker, because the character a member definitely has should need no searching. Untick to offer every character by search only.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<input type="hidden" name="ceam_directory_show_unclaimed" value="no">
				<p><label><input type="checkbox" id="ceam_directory_show_unclaimed" name="ceam_directory_show_unclaimed" value="yes"<?php checked( CEAM_Character_Picker::directory_show_unclaimed() ); ?>> <?php esc_html_e( 'Browse page shows characters nobody portrays yet', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'Off by default, as agreed: the catalogue browse page shows the characters our members portray. Tick to list every active catalogue character there, claimed or not. Pickers always search the whole active catalogue either way, and public character counts have only ever counted claimed characters.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<input type="hidden" name="ceam_games_use_unclaimed" value="no">
				<p><label><input type="checkbox" id="ceam_games_use_unclaimed" name="ceam_games_use_unclaimed" value="yes"<?php checked( CEAM_Character_Picker::games_use_unclaimed() ); ?>> <?php esc_html_e( 'Games use characters nobody portrays yet', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'Off by default, as agreed: the Random Cosplay Challenge and the Character Memory Game draw on characters our members portray, so the challenge does not deal out strangers and the memory game keeps real pictured characters. Tick to let both games use the whole active catalogue.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Archive', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Stage 8 behaviour. Events are archived automatically the day after they end, and appear on the Previous events list. The hidden field before the checkbox makes sure an unticked box is saved as "no" rather than left at its old value.', 'cosplay-event-attendees-manager' ); ?></p>
				<input type="hidden" name="ceam_archive_freeze" value="no">
				<p><label><input type="checkbox" id="ceam_archive_freeze" name="ceam_archive_freeze" value="yes"<?php checked( CEAM_Archive::freeze_enabled() ); ?>> <?php esc_html_e( 'Freeze archived events', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default, as agreed: while an event is archived, the event, its activities and its registrations cannot be changed. To change one, un-archive it first - saving it on the Events screen with a different status. Untick to let archived events stay editable, as they were before Stage 8.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Gallery', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'The public Gallery, the [ceam_gallery] shortcode in the reference on the Advanced tab. The Event gallery screen stays the one home for event photos: an archived event with at least one approved photo appears, its cover image whole as the hero, or its first approved photo where there is no cover, and a cover on its own never appears. Pending photos never show. Photos are ordered by hand on the Event gallery screen, pending and approved together, and an administrator adding photos chooses the credit there, no credit or any user. A frozen archived event cannot be changed until it is un-archived or the freeze in the Archive panel is turned off, its gallery included.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><label><?php esc_html_e( 'Photos before See more', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_gallery_photos_before_more" name="ceam_gallery_photos_before_more" value="<?php echo esc_attr( CEAM_Event_Gallery::photos_before_more() ); ?>" min="1" max="24" step="1" style="width: 5em;"></label>
			<label for="ceam_gallery_order"><?php esc_html_e( 'Gallery order', 'cosplay-event-attendees-manager' ); ?></label> <select id="ceam_gallery_order" name="ceam_gallery_order"><option value="newest" <?php selected( CEAM_Event_Gallery::gallery_order(), 'newest' ); ?>><?php esc_html_e( 'Newest first', 'cosplay-event-attendees-manager' ); ?></option><option value="oldest" <?php selected( CEAM_Event_Gallery::gallery_order(), 'oldest' ); ?>><?php esc_html_e( 'Oldest first', 'cosplay-event-attendees-manager' ); ?></option></select><br>
			<small><?php esc_html_e( '4 photos by default, the hero not counted, clamped to 1-24, with the rest under See more and its count worked out from the photos actually there. Newest first by default; an archived event with no start date sits after the dated events either way.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Reports & exports', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Stage 9 behaviour. The hidden field before the checkbox makes sure an unticked box is saved as "no" rather than left at its old value.', 'cosplay-event-attendees-manager' ); ?></p>
				<input type="hidden" name="ceam_reports_include_emails" value="no">
				<p><label><input type="checkbox" id="ceam_reports_include_emails" name="ceam_reports_include_emails" value="yes"<?php checked( CEAM_Reports::include_emails_in_exports() ); ?>> <?php esc_html_e( 'Include email addresses in CSV exports', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'Off by default, as agreed: the registrations and members CSV exports from the Reports screen list names but no email addresses. Tick to add an email column to those two exports. No other export carries email addresses either way - the catalogue export has none to include.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				</div>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<?php elseif ( 'email' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<div class="ceam-settings-grid">
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Notifications', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Email notifications (Stage 6). Every email the plugin sends uses the From settings below and is recorded in the Mail log (Event Attendees → Mail log). Each email type can be switched off individually; the defaults are the agreed Stage 6 behaviour. Transactional emails - registration status, membership decisions and proposal outcomes - always go to the member concerned; the My Profile opt-out only covers announcements and the automatic new-event email.', 'cosplay-event-attendees-manager' ); ?></p>
				<p><label for="ceam_mail_from_email"><?php esc_html_e( 'From email address', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_mail_from_email" name="ceam_mail_from_email" type="email" class="regular-text" value="<?php echo esc_attr( get_option( 'ceam_mail_from_email', '' ) ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"><br><small><?php esc_html_e( 'The address plugin emails come from. Leave empty to use the site admin email.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_mail_from_name"><?php esc_html_e( 'From name', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_mail_from_name" name="ceam_mail_from_name" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'ceam_mail_from_name', '' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"><br><small><?php esc_html_e( 'The name plugin emails come from. Leave empty to use the site name.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_mail_admin_recipient"><?php esc_html_e( 'Admin notification recipient', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_mail_admin_recipient" name="ceam_mail_admin_recipient" type="email" class="regular-text" value="<?php echo esc_attr( get_option( 'ceam_mail_admin_recipient', '' ) ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"><br><small><?php esc_html_e( 'Where the admin alert emails (new registrations, new proposals) are sent. Leave empty to use the site admin email.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<h3><?php esc_html_e( 'Bulk mail and the hourly limit', 'cosplay-event-attendees-manager' ); ?></h3>
				<p><label for="ceam_mail_hourly_limit"><?php esc_html_e( 'Maximum CEAM emails per hour', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_mail_hourly_limit" name="ceam_mail_hourly_limit" type="number" min="1" max="500" step="1" value="<?php echo esc_attr( CEAM_Mail::hourly_limit() ); ?>" style="width: 6em;"><br><small><?php esc_html_e( '80 by default, clamped to 1-500. Keep it safely below the host limit, because the host counts the whole domain: WordPress core, other plugins and the mailbox itself, none of which CEAM can see. Announcements, event mailshots, the ported members email, past participant invitations and member vote invitations are queued and handed over in batches of up to 25 every five minutes, under this ceiling in any rolling hour, counting failed attempts as well. Everyday emails about one person, and test emails, still go at once even where the ceiling is already reached, because this setting governs bulk headroom and the gap below the host limit is there for them; they count towards the hour, so the queue yields. Progress, pause, cancel and rejected invitations are on the Mail queue screen. Handed to the mail system is never proof of delivery.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</section>
				<section class="ceam-settings-panel">
					<h2><?php esc_html_e( 'Email types and wording', 'cosplay-event-attendees-manager' ); ?></h2>
				<h3><?php esc_html_e( 'Switches', 'cosplay-event-attendees-manager' ); ?></h3>
				<?php foreach ( CEAM_Mail::get_email_types() as $mail_type => $mail_type_definition ) : ?>
				<input type="hidden" name="ceam_mail_notify_<?php echo esc_attr( $mail_type ); ?>" value="no">
				<p><label><input type="checkbox" id="ceam_mail_notify_<?php echo esc_attr( $mail_type ); ?>" name="ceam_mail_notify_<?php echo esc_attr( $mail_type ); ?>" value="yes"<?php checked( CEAM_Mail::type_enabled( $mail_type ) ); ?>> <?php echo esc_html( $mail_type_definition['label'] ); ?></label></p>
				<?php endforeach; ?>
				<h3><?php esc_html_e( 'Email wording', 'cosplay-event-attendees-manager' ); ?></h3>
				<p><?php esc_html_e( 'The subject and message for each member-facing email are edited on their own screen, one template at a time:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-email-templates' ) ); ?>"><?php esc_html_e( 'Email templates', 'cosplay-event-attendees-manager' ); ?></a></p>
				</section>
				</div>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<div class="ceam-settings-grid">
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Send a test email', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Send a test email to the admin notification recipient, using the From settings above, to check the site\'s mail is working. The test is recorded in the Mail log.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_send_test_email">
				<?php wp_nonce_field( 'ceam_send_test_email' ); ?>
				<?php submit_button( __( 'Send test email', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>
				</section>
			</div>
			<?php elseif ( 'enquiries' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<div class="ceam-settings-grid">
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Event appearance enquiries', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'The private enquiry pipeline behind [ceam_appearance_enquiry]. The form is off by default until its page and privacy wording are ready; manual enquiries in the admin work either way. Nothing is published and no member is emailed automatically, and retention periods only drive a review count in the inbox - nothing is deleted by itself.', 'cosplay-event-attendees-manager' ); ?></p>
				<input type="hidden" name="ceam_enquiry_form_enabled" value="no">
				<p><label><input type="checkbox" id="ceam_enquiry_form_enabled" name="ceam_enquiry_form_enabled" value="yes"<?php checked( CEAM_Enquiries::form_enabled() ); ?>> <?php esc_html_e( 'Public enquiry form enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'Off by default. While off, the shortcode shows a short not-open message and accepts nothing.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<input type="hidden" name="ceam_enquiry_verification" value="no">
				<p><label><input type="checkbox" id="ceam_enquiry_verification" name="ceam_enquiry_verification" value="yes"<?php checked( CEAM_Enquiries::verification_enabled() ); ?>> <?php esc_html_e( 'Verify the organiser email address', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. A public enquiry stays unverified, with no admin alert, until the single-use link in its verification email is used.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<p><label for="ceam_enquiry_alert_recipient"><?php esc_html_e( 'Enquiry alert recipient', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_enquiry_alert_recipient" name="ceam_enquiry_alert_recipient" type="email" class="regular-text" value="<?php echo esc_attr( get_option( 'ceam_enquiry_alert_recipient', '' ) ); ?>" placeholder="<?php echo esc_attr( CEAM_Mail::get_admin_recipient() ); ?>"><br><small><?php esc_html_e( 'Where verified-enquiry alerts go. Leave empty to use the admin notification recipient on the Email tab.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_enquiry_response_promise"><?php esc_html_e( 'Response-time wording', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_enquiry_response_promise" name="ceam_enquiry_response_promise" type="text" class="regular-text" maxlength="200" value="<?php echo esc_attr( CEAM_Enquiries::response_promise() ); ?>"><br><small><?php esc_html_e( 'Blank by default, and blank makes no promise at all. Only set a time the team can really keep, for example "We aim to reply within seven days."', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_enquiry_privacy_url"><?php esc_html_e( 'Privacy notice URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_enquiry_privacy_url" name="ceam_enquiry_privacy_url" type="url" value="<?php echo esc_attr( CEAM_Enquiries::privacy_url() ); ?>" size="80"><br><small><?php esc_html_e( 'Linked beside the privacy tick box. Set this before opening the form.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_enquiry_privacy_contact"><?php esc_html_e( 'Responsible for enquiry data', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_enquiry_privacy_contact" name="ceam_enquiry_privacy_contact" type="text" class="regular-text" maxlength="200" value="<?php echo esc_attr( get_option( 'ceam_enquiry_privacy_contact', '' ) ); ?>" placeholder="<?php echo esc_attr( CEAM_Enquiries::privacy_contact() ); ?>"><br><small><?php esc_html_e( 'Shown in the privacy tick box. Leave empty for Cosplay Allstars, via the site administrator.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_enquiry_privacy_version"><?php esc_html_e( 'Privacy notice version', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_enquiry_privacy_version" name="ceam_enquiry_privacy_version" type="text" maxlength="50" value="<?php echo esc_attr( CEAM_Enquiries::privacy_version() ); ?>"><br><small><?php esc_html_e( 'Recorded on each public enquiry, so it is clear which wording was shown.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</section>
				<section class="ceam-settings-panel">
					<h2><?php esc_html_e( 'Enquiry limits and conversation', 'cosplay-event-attendees-manager' ); ?></h2>
				<p>
				<label><?php esc_html_e( 'Verification link days', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_token_days" name="ceam_enquiry_token_days" value="<?php echo esc_attr( CEAM_Enquiries::token_days() ); ?>" step="1" style="width: 5em;"></label>
				<label><?php esc_html_e( 'Enquiries per address per day', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_rate_ip" name="ceam_enquiry_rate_ip" value="<?php echo esc_attr( CEAM_Enquiries::int_setting( 'ceam_enquiry_rate_ip', 10, 1, 500 ) ); ?>" step="1" style="width: 5em;"></label>
				<label><?php esc_html_e( 'Enquiries per email per day', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_rate_email" name="ceam_enquiry_rate_email" value="<?php echo esc_attr( CEAM_Enquiries::int_setting( 'ceam_enquiry_rate_email', 5, 1, 500 ) ); ?>" step="1" style="width: 5em;"></label><br>
				<span><?php esc_html_e( 'Defaults: a 7-day single-use link, 10 accepted enquiries a day from one hashed network address and 5 from one email address. The email limit is also the verification-mail limit.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<input type="hidden" name="ceam_enquiry_thread_enabled" value="no">
				<p><label><input type="checkbox" id="ceam_enquiry_thread_enabled" name="ceam_enquiry_thread_enabled" value="yes"<?php checked( CEAM_Enquiries::thread_enabled() ); ?>> <?php esc_html_e( 'Shared enquiry conversation enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default, and inert until an administrator sends a link or a shared reply: installing, a public submission and a manual entry send no conversation email. Untick to refuse every secure link at once. Messages stay as the record.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<p>
					<label><?php esc_html_e( 'Conversation link days', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_thread_days" name="ceam_enquiry_thread_days" value="<?php echo esc_attr( CEAM_Enquiries::thread_days() ); ?>" step="1" style="width: 5em;"></label>
					<label><?php esc_html_e( 'Secure link requests per address per hour', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_thread_rate_hour" name="ceam_enquiry_thread_rate_hour" value="<?php echo esc_attr( CEAM_Enquiries::int_setting( 'ceam_enquiry_thread_rate_hour', 60, 5, 500 ) ); ?>" step="1" style="width: 5em;"></label>
					<label><?php esc_html_e( 'Organiser changes per enquiry per day', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_thread_write_day" name="ceam_enquiry_thread_write_day" value="<?php echo esc_attr( CEAM_Enquiries::int_setting( 'ceam_enquiry_thread_write_day', 20, 1, 200 ) ); ?>" step="1" style="width: 5em;"></label><br>
					<span><?php esc_html_e( 'Defaults: one live 30 day link per enquiry, replaced by a new link or reply, 60 secure link requests an hour from one hashed network address, and 20 organiser messages, detail changes and withdrawals per enquiry per day.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
					<h2><?php esc_html_e( 'Enquiry retention', 'cosplay-event-attendees-manager' ); ?></h2>
				<p>
				<label><?php esc_html_e( 'Spam retention days', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_retention_spam_days" name="ceam_enquiry_retention_spam_days" value="<?php echo esc_attr( CEAM_Enquiries::int_setting( 'ceam_enquiry_retention_spam_days', 30, 1, 3650 ) ); ?>" step="1" style="width: 5em;"></label>
				<label><?php esc_html_e( 'Declined retention months', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_retention_declined_months" name="ceam_enquiry_retention_declined_months" value="<?php echo esc_attr( CEAM_Enquiries::int_setting( 'ceam_enquiry_retention_declined_months', 12, 1, 240 ) ); ?>" step="1" style="width: 5em;"></label>
				<label><?php esc_html_e( 'Confirmed retention years', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_enquiry_retention_confirmed_years" name="ceam_enquiry_retention_confirmed_years" value="<?php echo esc_attr( CEAM_Enquiries::int_setting( 'ceam_enquiry_retention_confirmed_years', 3, 1, 50 ) ); ?>" step="1" style="width: 5em;"></label><br>
				<span><?php esc_html_e( 'Starting schedule: spam 30 days, declined or withdrawn 12 months, confirmed 3 years. Review counts only; no silent deletion.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				</div>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<?php elseif ( 'dashboards' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<div class="ceam-settings-grid">
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Display dashboards', 'cosplay-event-attendees-manager' ); ?></h2>
			<?php $display_settings = CEAM_Display_Dashboards::settings(); ?>
			<p><?php esc_html_e( 'Jarvis, the Star Wars inspired console, the Toy Story inspired console, the Ghostbusters inspired console the Back to the Future inspired console and the Doctor Who inspired console are full screen skins over one shared display data contract, so all six use the same events and counts. The dashboards index page lists every switched on console with a preview and a link, and reads the switches only, with no event, count or member data. They are public at the addresses below. Planned events appear there only, marked UNCONFIRMED with no invented exact date or countdown; drafts and undated private enquiry conversions never appear, and every other public CEAM page is unchanged. The Star Wars emblems and radar fighters, the Toy Story claw machine and toys, the Ghostbusters containment unit and meter the Back to the Future circuits, dashboard and clock tower and the Doctor Who console room, roundels and vortex are original CEAM code, with no official logo or artwork.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'For Fun hub:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( CEAM_Display_Dashboards::for_fun_url() ); ?>"><?php echo esc_html( CEAM_Display_Dashboards::for_fun_url() ); ?></a><br><?php esc_html_e( 'Dashboards index:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( CEAM_Display_Dashboards::index_url() ); ?>"><?php echo esc_html( CEAM_Display_Dashboards::index_url() ); ?></a><br><?php esc_html_e( 'Jarvis:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( CEAM_Display_Dashboards::jarvis_url() ); ?>"><?php echo esc_html( CEAM_Display_Dashboards::jarvis_url() ); ?></a><br><?php esc_html_e( 'Star Wars inspired:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( CEAM_Display_Dashboards::star_wars_url() ); ?>"><?php echo esc_html( CEAM_Display_Dashboards::star_wars_url() ); ?></a><br><?php esc_html_e( 'Toy Story inspired:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( CEAM_Display_Dashboards::toy_story_url() ); ?>"><?php echo esc_html( CEAM_Display_Dashboards::toy_story_url() ); ?></a><br><?php esc_html_e( 'Ghostbusters inspired:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( CEAM_Display_Dashboards::ghostbusters_url() ); ?>"><?php echo esc_html( CEAM_Display_Dashboards::ghostbusters_url() ); ?></a><br><?php esc_html_e( 'Back to the Future inspired:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( CEAM_Display_Dashboards::back_to_the_future_url() ); ?>"><?php echo esc_html( CEAM_Display_Dashboards::back_to_the_future_url() ); ?></a><br><?php esc_html_e( 'Doctor Who inspired:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( CEAM_Display_Dashboards::doctor_who_url() ); ?>"><?php echo esc_html( CEAM_Display_Dashboards::doctor_who_url() ); ?></a></p>
			<input type="hidden" name="ceam_display_for_fun_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_for_fun_enabled" name="ceam_display_for_fun_enabled" value="yes"<?php checked( $display_settings['for_fun_enabled'] ); ?>> <?php esc_html_e( 'For Fun hub page enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. The parent page above the dashboards index, one card for each child page that exists and is switched on, Dashboards and the eight For Fun pages on the For Fun tab, with no member, event or count data. The Dashboards card is absent while the index is off or every console is off, and the hub shows an honest empty state only where no card at all can be shown. Untick to return a plain not available page at the hub address. A genuine WordPress page at for-fun wins that address either way, and this screen then links to the query form. CEAM does not change any menu by itself: point the FOR FUN menu entry at the hub address above and leave its Dashboards child on the index address.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_index_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_index_enabled" name="ceam_display_index_enabled" value="yes"<?php checked( $display_settings['index_enabled'] ); ?>> <?php esc_html_e( 'Dashboards index page enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. The index lists every switched on console with an original preview and a link, and shows an honest empty state where none is switched on. Untick to return a plain not available page at the index address. A genuine WordPress page at dashboards wins that address either way, and this screen then links to the query form.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_jarvis_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_jarvis_enabled" name="ceam_display_jarvis_enabled" value="yes"<?php checked( $display_settings['jarvis_enabled'] ); ?>> <?php esc_html_e( 'Jarvis console enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to return a plain not available page at the Jarvis address.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_star_wars_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_star_wars_enabled" name="ceam_display_star_wars_enabled" value="yes"<?php checked( $display_settings['star_wars_enabled'] ); ?>> <?php esc_html_e( 'Star Wars inspired console enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to return a plain not available page at the Star Wars address.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_toy_story_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_toy_story_enabled" name="ceam_display_toy_story_enabled" value="yes"<?php checked( $display_settings['toy_story_enabled'] ); ?>> <?php esc_html_e( 'Toy Story inspired console enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to return a plain not available page at the Toy Story address. Every setting below is shared by all four consoles, apart from each character image address.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_ghostbusters_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_ghostbusters_enabled" name="ceam_display_ghostbusters_enabled" value="yes"<?php checked( $display_settings['ghostbusters_enabled'] ); ?>> <?php esc_html_e( 'Ghostbusters inspired console enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to return a plain not available page at the Ghostbusters address.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_back_to_the_future_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_back_to_the_future_enabled" name="ceam_display_back_to_the_future_enabled" value="yes"<?php checked( $display_settings['back_to_the_future_enabled'] ); ?>> <?php esc_html_e( 'Back to the Future inspired console enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to return a plain not available page at the Back to the Future address.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_doctor_who_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_doctor_who_enabled" name="ceam_display_doctor_who_enabled" value="yes"<?php checked( $display_settings['doctor_who_enabled'] ); ?>> <?php esc_html_e( 'Doctor Who inspired console enabled', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to return a plain not available page at the Doctor Who address.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
					<h2><?php esc_html_e( 'Console panels and visit counter', 'cosplay-event-attendees-manager' ); ?></h2>
			<input type="hidden" name="ceam_display_dashboard_links_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_dashboard_links_enabled" name="ceam_display_dashboard_links_enabled" value="yes"<?php checked( $display_settings['dashboard_links_enabled'] ); ?>> <?php esc_html_e( 'Previous and next dashboard links', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Big themed links at the bottom of each console, in dashboards index order and wrapping at the ends, so a visitor can keep scrolling between the dashboards. A switched off console is skipped, one switched on console shows no links, and two show one link to the other dashboard rather than two links to the same address. They read the switches and addresses only, with no member data and no tracking beyond the visit counter when the destination loads. Untick for a wall screen that should stay one console. The breadcrumbs at the top are unaffected.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_members_panel_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_members_panel_enabled" name="ceam_display_members_panel_enabled" value="yes"<?php checked( $display_settings['members_panel'] ); ?>> <?php esc_html_e( 'Members panel for logged in members', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Active CEAM members and administrators may see random Public or Members only profiles with a local photo, genuine favourite cosplay and bio. Private profiles are excluded, and public visitors receive no member panel data at all.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_sound_allowed" value="no">
			<p><label><input type="checkbox" id="ceam_display_sound_allowed" name="ceam_display_sound_allowed" value="yes"<?php checked( $display_settings['sound_allowed'] ); ?>> <?php esc_html_e( 'Allow a visitor to switch console sound on', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Sound always starts off and never plays until the visitor uses the control.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_display_visit_counter_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_display_visit_counter_enabled" name="ceam_display_visit_counter_enabled" value="yes"<?php checked( CEAM_Dashboard_Visits::counter_enabled() ); ?>> <?php esc_html_e( 'Count dashboard visits', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. The For Fun hub and the dashboards are served by CEAM without the theme, so site analytics probably never see them. CEAM keeps one count per page per day in the site timezone, and nothing else: no cookies, no IP addresses, no user agents, no referrers, no member tracking and no row per visit. They are visits or page loads, never unique visitors, because without tracking CEAM cannot know how many people they were. Only a served page counts, never a switched off console, a missing page or a HEAD check, and obvious bots and health checks are skipped without storing anything about them. Some bots will still count and some real loads may be answered by a cache first. Untick to stop new counts; nothing already counted is deleted.', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-reports#ceam-dashboard-visits' ) ); ?>"><?php esc_html_e( 'See dashboard visits on Reports', 'cosplay-event-attendees-manager' ); ?></a>.</span></p>
			<input type="hidden" name="ceam_display_visit_count_admins" value="no">
			<p><label><input type="checkbox" id="ceam_display_visit_count_admins" name="ceam_display_visit_count_admins" value="yes"<?php checked( CEAM_Dashboard_Visits::count_admins() ); ?>> <?php esc_html_e( 'Count logged in administrators too', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'Off by default, so testing a console does not inflate the figures. Tick only if administrator page loads should count as well. Either way no account is recorded: the check decides whether to add one to the day, and the day still holds only a dashboard, a date and a count.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
					<h2><?php esc_html_e( 'Display facts', 'cosplay-event-attendees-manager' ); ?></h2>
			<p>
			<label><?php esc_html_e( 'Maximum events', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_display_max_events" name="ceam_display_max_events" value="<?php echo esc_attr( $display_settings['max_events'] ); ?>" min="3" max="12" step="1" style="width: 5em;"></label>
			<label><?php esc_html_e( 'Auto cycle seconds', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_display_auto_cycle_seconds" name="ceam_display_auto_cycle_seconds" value="<?php echo esc_attr( $display_settings['auto_cycle_seconds'] ); ?>" min="0" max="60" step="1" style="width: 5em;"></label>
			<label><?php esc_html_e( 'Season year', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_display_season_year" name="ceam_display_season_year" value="<?php echo esc_attr( $display_settings['season_year'] ); ?>" min="2000" max="2100" step="1" style="width: 6em;"></label><br>
			<span><?php esc_html_e( 'Three events show at a time, with paging and auto cycle through up to 12. Auto cycle 0 means no automatic movement. The season year names and counts the event quantity, so 2027 does not become a stale hard-coded label.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<p>
			<label><?php esc_html_e( 'Worthing Carnival event ID', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_display_worthing_event_id" name="ceam_display_worthing_event_id" value="<?php echo esc_attr( $display_settings['worthing_event_id'] ); ?>" min="0" step="1" style="width: 7em;"></label>
			<label><?php esc_html_e( 'Carnival Qty override', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_display_carnival_qty_override" name="ceam_display_carnival_qty_override" value="<?php echo esc_attr( $display_settings['carnival_qty_override'] ); ?>" min="0" max="500" step="1" style="width: 5em;"></label><br>
			<span><?php esc_html_e( 'Leave both at 0 normally. CEAM finds the next dated Worthing Carnival by title and derives Carnival Qty from distinct finished carnival years, so it increments after the carnival. Use the ID if the next event is renamed, and the override only if the archive and real history disagree.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<p><label for="ceam_display_max_attendance"><?php esc_html_e( 'Max Character Attendance', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_display_max_attendance" name="ceam_display_max_attendance" type="text" class="regular-text" maxlength="50" value="<?php echo esc_attr( $display_settings['max_attendance'] ); ?>">
			<label><?php esc_html_e( 'Year', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_display_max_attendance_year" name="ceam_display_max_attendance_year" value="<?php echo esc_attr( $display_settings['max_attendance_year'] ); ?>" min="2000" max="2100" step="1" style="width: 6em;"></label><br><small><?php esc_html_e( 'A display fact, not a registration count: Over 120 from the 2025 parade by default.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</section>
				<section class="ceam-settings-panel">
					<h2><?php esc_html_e( 'Character images', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><label for="ceam_display_jarvis_character_image_url"><?php esc_html_e( 'Jarvis Sir Reginald image URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_display_jarvis_character_image_url" name="ceam_display_jarvis_character_image_url" type="url" value="<?php echo esc_attr( get_option( CEAM_Display_Dashboards::JARVIS_IMAGE_OPTION, '' ) ); ?>" size="80"><br><small><?php esc_html_e( 'Upload the approved Sir Reginald blueprint to the Media Library and paste its address here. Leave empty to show no character image.', 'cosplay-event-attendees-manager' ); ?></small></p>
			<p><label for="ceam_display_star_wars_character_image_url"><?php esc_html_e( 'Star Wars Mr No Stripe hologram image URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_display_star_wars_character_image_url" name="ceam_display_star_wars_character_image_url" type="url" value="<?php echo esc_attr( get_option( CEAM_Display_Dashboards::STAR_WARS_IMAGE_OPTION, '' ) ); ?>" size="80"><br><small><?php esc_html_e( 'Upload the approved Mr No Stripe hologram to the Media Library and paste its address here. Leave empty to show no character image.', 'cosplay-event-attendees-manager' ); ?></small></p>
			<p><label for="ceam_display_toy_story_character_image_url"><?php esc_html_e( 'Toy Story Sir Reginald wind-up toy image URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_display_toy_story_character_image_url" name="ceam_display_toy_story_character_image_url" type="url" value="<?php echo esc_attr( get_option( CEAM_Display_Dashboards::TOY_STORY_IMAGE_OPTION, '' ) ); ?>" size="80"><br><small><?php esc_html_e( 'Upload the approved Sir Reginald wind-up toy to the Media Library and paste its address here. Leave empty to show no character image.', 'cosplay-event-attendees-manager' ); ?></small></p>
			<p><label for="ceam_display_ghostbusters_character_image_url"><?php esc_html_e( 'Ghostbusters Sir Reginald containment image URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_display_ghostbusters_character_image_url" name="ceam_display_ghostbusters_character_image_url" type="url" value="<?php echo esc_attr( get_option( CEAM_Display_Dashboards::GHOSTBUSTERS_IMAGE_OPTION, '' ) ); ?>" size="80"><br><small><?php esc_html_e( 'Upload the approved Sir Reginald containment picture to the Media Library and paste its address here. Leave empty to show no character image.', 'cosplay-event-attendees-manager' ); ?></small></p>
			<p><label for="ceam_display_back_to_the_future_character_image_url"><?php esc_html_e( 'Back to the Future Sir Reginald time console image URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_display_back_to_the_future_character_image_url" name="ceam_display_back_to_the_future_character_image_url" type="url" value="<?php echo esc_attr( get_option( CEAM_Display_Dashboards::BACK_TO_THE_FUTURE_IMAGE_OPTION, '' ) ); ?>" size="80"><br><small><?php esc_html_e( 'Upload the approved Sir Reginald time console picture to the Media Library and paste its address here. Leave empty to show no character image.', 'cosplay-event-attendees-manager' ); ?></small></p>
			<p><label for="ceam_display_doctor_who_character_image_url"><?php esc_html_e( 'Doctor Who Sir Reginald console room image URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_display_doctor_who_character_image_url" name="ceam_display_doctor_who_character_image_url" type="url" value="<?php echo esc_attr( get_option( CEAM_Display_Dashboards::DOCTOR_WHO_IMAGE_OPTION, '' ) ); ?>" size="80"><br><small><?php esc_html_e( 'Upload the approved Sir Reginald console room picture to the Media Library and paste its address here. Leave empty to show no character image.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</section>
				<section class="ceam-settings-panel ceam-settings-panel-wide">
			<h2><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager'  ); ?></h2>
			<p><?php esc_html_e( 'The one history every dashboard and Our Allstars read. Value sets the height or length of the bar. Label is the words shown, so 2025 can have a value of 120 and a label of Over 120. Leave a label empty to show its value. Use the blank rows to add years, and tick Remove to take a year away. Rows are shown in year order, one row a year, up to 20 years. There is no 2020 row by default. If a row is incomplete, a year is repeated, or every row is removed, CEAM keeps the shipped figures rather than showing half a history: 2018 3, 2019 10, 2021 14, 2022 20, 2023 39, 2024 65 and 2025 Over 120. The 2021 figure is a recollection, so correct it here if better evidence turns up.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php
			$parade_growth = CEAM_Display_Dashboards::parade_growth();
			$parade_blanks = min( 4, 20 - count( $parade_growth ) );
			for ( $parade_blank = 0; $parade_blank < $parade_blanks; $parade_blank++ ) {
				$parade_growth[] = array( 'year' => '', 'value' => '', 'label' => '' );
			}
			?>
			<div class="ceam-settings-table" tabindex="0"><table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Year', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Value', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Label', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Remove', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $parade_growth as $parade_index => $parade_row ) : ?>
					<tr>
						<td><input type="number" name="ceam_display_parade_growth[<?php echo absint( $parade_index ); ?>][year]" value="<?php echo esc_attr( $parade_row['year'] ); ?>" min="1900" max="2100" step="1" style="width: 7em;" aria-label="<?php echo esc_attr( sprintf( __( 'Parade growth year %d', 'cosplay-event-attendees-manager' ), $parade_index + 1 ) ); ?>"></td>
						<td><input type="number" name="ceam_display_parade_growth[<?php echo absint( $parade_index ); ?>][value]" value="<?php echo esc_attr( $parade_row['value'] ); ?>" min="1" max="100000" step="1" style="width: 8em;" aria-label="<?php echo esc_attr( sprintf( __( 'Parade growth value %d', 'cosplay-event-attendees-manager' ), $parade_index + 1 ) ); ?>"></td>
						<td><input type="text" name="ceam_display_parade_growth[<?php echo absint( $parade_index ); ?>][label]" value="<?php echo esc_attr( $parade_row['label'] ); ?>" maxlength="30" class="regular-text" aria-label="<?php echo esc_attr( sprintf( __( 'Parade growth label %d', 'cosplay-event-attendees-manager' ), $parade_index + 1 ) ); ?>"></td>
						<td><?php if ( '' !== $parade_row['year'] ) : ?><label><input type="checkbox" name="ceam_display_parade_growth[<?php echo absint( $parade_index ); ?>][remove]" value="1"> <?php esc_html_e( 'Remove', 'cosplay-event-attendees-manager' ); ?></label><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
				</section>
				</div>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<?php elseif ( 'for-fun' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<div class="ceam-settings-grid">
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'For Fun pages', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Eight pages under the For Fun hub, served by CEAM outside the theme, each with breadcrumb links back to the main site near the top. The games and generators work logged out, need no account, have no sound and store nothing on the server. Carnival Bingo alone keeps its card and taps in the browser on their own device, said on the page, with a clear reset. The catalogue games read active master catalogue characters only, never a member or a personal photo. Countdown Share Cards let anyone choose any dated public upcoming event, Worthing Carnival first where there is one, and a planned event never gets a countdown. Every downloadable or printed card carries the site logo, the website and the motto, and copied words carry the website too. Each page is counted by the privacy light visit counter on the Dashboards tab under the same rules. A genuine WordPress page at a For Fun address wins that address, and this screen then links to the query form.', 'cosplay-event-attendees-manager' ); ?></p>
			<p>
			<?php foreach ( CEAM_For_Fun::features() as $for_fun_slug => $for_fun_feature ) : ?>
			<?php echo esc_html( $for_fun_feature['title'] ); ?>: <a href="<?php echo esc_url( CEAM_For_Fun::feature_url( $for_fun_slug ) ); ?>"><?php echo esc_html( CEAM_For_Fun::feature_url( $for_fun_slug ) ); ?></a><br>
			<?php endforeach; ?>
			</p>
			<?php foreach ( CEAM_For_Fun::features() as $for_fun_slug => $for_fun_feature ) : ?>
			<input type="hidden" name="<?php echo esc_attr( CEAM_For_Fun::enabled_option( $for_fun_slug ) ); ?>" value="no">
			<p><label><input type="checkbox" id="<?php echo esc_attr( CEAM_For_Fun::enabled_option( $for_fun_slug ) ); ?>" name="<?php echo esc_attr( CEAM_For_Fun::enabled_option( $for_fun_slug ) ); ?>" value="yes"<?php checked( CEAM_For_Fun::feature_enabled( $for_fun_slug ) ); ?>> <?php echo esc_html( sprintf( __( '%s enabled', 'cosplay-event-attendees-manager' ), $for_fun_feature['title'] ) ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to take its card off the For Fun hub and return a plain not available page at its address.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<?php endforeach; ?>
				</section>
				<section class="ceam-settings-panel">
					<h2><?php esc_html_e( 'Downloadable cards logo', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><label for="ceam_for_fun_logo_url"><?php esc_html_e( 'Downloadable cards logo URL', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_for_fun_logo_url" name="ceam_for_fun_logo_url" type="url" value="<?php echo esc_attr( get_option( CEAM_For_Fun::LOGO_URL_OPTION, '' ) ); ?>" size="80"><br><small><?php esc_html_e( 'Leave empty in the normal case. CEAM then uses the real site logo WordPress already holds, the site logo, then the theme custom logo, then the site icon, so the downloadable and printed cards carry the actual Cosplay Allstars logo with the website and the motto. Paste a Media Library address here only to override that logo, for example with a version that sits better on a pale card. Where no logo is set anywhere, or the picture cannot be loaded, the cards still download with clean Cosplay Allstars words, the website and the motto.', 'cosplay-event-attendees-manager' ); ?></small></p>
			<?php $ceam_card_logo = CEAM_For_Fun::logo_url(); ?>
			<p><?php if ( '' !== $ceam_card_logo ) : ?><?php esc_html_e( 'Logo the cards will use now:', 'cosplay-event-attendees-manager' ); ?> <img src="<?php echo esc_url( $ceam_card_logo ); ?>" alt="" style="max-width:220px;max-height:90px;vertical-align:middle;background:#ffffff;padding:6px;"> <small><?php echo esc_html( $ceam_card_logo ); ?></small><?php else : ?><?php esc_html_e( 'No site logo was found, so the cards will use clean words, the website and the motto until a logo is set in the Customiser or pasted above.', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Member homage', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Our Allstars, the thank you page. Profile visibility always wins and there is no setting that can change that: Public profiles in public, Members only only to a logged in active CEAM member or administrator, and Private, inactive and opted out members never, whatever awards they hold. No emails, towns, postcodes, private history, registrations or text only history names, everyone included once alphabetically with the same size card, and no ranking. Founding members and spotters come from their award keys, and the Spotter award is the only reliable spotter record, so nobody is guessed from a staff registration. Members can untick Show me on Our Allstars on My Profile, or choose their profile photo for their own card. Before linking the page widely, check that founding members and known spotters hold their awards.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php foreach ( CEAM_For_Fun::homage_toggles() as $homage_option => $homage_label ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $homage_option ); ?>" value="no">
			<p><label><input type="checkbox" id="<?php echo esc_attr( $homage_option ); ?>" name="<?php echo esc_attr( $homage_option ); ?>" value="yes"<?php checked( CEAM_For_Fun::homage_toggle( $homage_option ) ); ?>> <?php echo esc_html( $homage_label ); ?></label></p>
			<?php endforeach; ?>
			<p><label for="ceam_homage_photo_preference"><?php esc_html_e( 'Photo preference', 'cosplay-event-attendees-manager' ); ?></label><br>
			<select id="ceam_homage_photo_preference" name="ceam_homage_photo_preference">
			<option value="personal"<?php selected( CEAM_For_Fun::photo_preference(), 'personal' ); ?>><?php esc_html_e( 'Personal favourite character photo first', 'cosplay-event-attendees-manager' ); ?></option>
			<option value="profile"<?php selected( CEAM_For_Fun::photo_preference(), 'profile' ); ?>><?php esc_html_e( 'Profile photo first', 'cosplay-event-attendees-manager' ); ?></option>
			</select><br><small><?php esc_html_e( 'Only a local photo the member supplied is ever used. A member can choose their profile photo for their own Our Allstars card on My Profile, and an administrator can set or clear that same choice on the member edit screen. That choice starts off, changes nobody else, and falls back to this preference where they have no profile photo. A catalogue or branded name card image is never presented as the member, and a member with no photo gets a neutral initial on the same size card.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</section>
				<section class="ceam-settings-panel ceam-settings-panel-wide">
					<h2><?php esc_html_e( 'Our Allstars wording', 'cosplay-event-attendees-manager' ); ?></h2>
			<?php foreach ( CEAM_For_Fun::homage_wording() as $homage_option => $homage_wording ) : ?>
			<p><label for="<?php echo esc_attr( $homage_option ); ?>"><?php echo esc_html( $homage_wording['label'] ); ?></label><br>
			<textarea id="<?php echo esc_attr( $homage_option ); ?>" name="<?php echo esc_attr( $homage_option ); ?>" rows="3" class="large-text"><?php echo esc_textarea( CEAM_For_Fun::homage_text( $homage_option ) ); ?></textarea><br>
			<small><?php esc_html_e( 'Clear it and save to return to the wording CEAM shipped with.', 'cosplay-event-attendees-manager' ); ?></small></p>
			<?php endforeach; ?>
				</section>
				</div>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<?php elseif ( 'buttons' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<div class="ceam-settings-grid">
				<section class="ceam-settings-panel ceam-settings-panel-wide">
			<h2><?php esc_html_e( 'Button colours', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'These settings style the buttons in the members area and on public plugin content: the registration, profile, proposal and enquiry forms, the character pickers, the directories, the events lists and the gallery. They are stored with the plugin, not with the theme, so the button look stays in place if the site theme changes; a theme can still override any one value, but it never has to. The account panel in the site header is not styled here: its four links are named destinations with their own colours (Dashboard, My profile, My registrations, Log out), not button types.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'The Brand kit screen shows every button type rendered with these settings, with the current values in a table: open the', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-brand-kit' ) ); ?>"><?php esc_html_e( 'Brand kit', 'cosplay-event-attendees-manager' ); ?></a>.</p>
			<p><?php esc_html_e( 'Primary is the main action in a form or view (Save, Submit, Send, Filter, Log in, Add). Secondary is the next action and dismissal (Dismiss, Read more). Neutral covers utility actions (Remove, Details, Change, Show more, Copy, Cancel). Accent is for Edit profile shortcuts only. Danger is destructive actions only: closing an account, and a withdrawal once it is armed; an unarmed Withdraw wears the neutral colours with the danger colour on its border and text.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php foreach ( CEAM_Button_Style::types() as $ceam_btn_type => $ceam_btn_label ) : ?>
			<?php $ceam_btn_bg = 'ceam_btn_' . $ceam_btn_type . '_bg'; $ceam_btn_text = 'ceam_btn_' . $ceam_btn_type . '_text'; ?>
			<p><strong><?php echo esc_html( $ceam_btn_label ); ?></strong><br>
			<label><?php esc_html_e( 'Background', 'cosplay-event-attendees-manager' ); ?> <input type="color" id="<?php echo esc_attr( $ceam_btn_bg ); ?>" name="<?php echo esc_attr( $ceam_btn_bg ); ?>" value="<?php echo esc_attr( CEAM_Button_Style::value( $ceam_btn_bg ) ); ?>"> <code><?php echo esc_html( CEAM_Button_Style::value( $ceam_btn_bg ) ); ?></code></label>
			<label><?php esc_html_e( 'Text', 'cosplay-event-attendees-manager' ); ?> <input type="color" id="<?php echo esc_attr( $ceam_btn_text ); ?>" name="<?php echo esc_attr( $ceam_btn_text ); ?>" value="<?php echo esc_attr( CEAM_Button_Style::value( $ceam_btn_text ) ); ?>"> <code><?php echo esc_html( CEAM_Button_Style::value( $ceam_btn_text ) ); ?></code></label></p>
			<?php endforeach; ?>
			<p><label><?php esc_html_e( 'Disabled background', 'cosplay-event-attendees-manager' ); ?> <input type="color" id="ceam_btn_disabled_bg" name="ceam_btn_disabled_bg" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_disabled_bg' ) ); ?>"> <code><?php echo esc_html( CEAM_Button_Style::value( 'ceam_btn_disabled_bg' ) ); ?></code></label>
			<label><?php esc_html_e( 'Disabled text', 'cosplay-event-attendees-manager' ); ?> <input type="color" id="ceam_btn_disabled_text" name="ceam_btn_disabled_text" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_disabled_text' ) ); ?>"> <code><?php echo esc_html( CEAM_Button_Style::value( 'ceam_btn_disabled_text' ) ); ?></code></label><br><span><?php esc_html_e( 'A disabled or busy button (a form submit while a save is in flight) wears the muted pair, with no shadow and no movement.', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Button frame', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'One frame for every button type: the border, the corners and the hard offset shadow, with the press in effect on hover and keyboard focus. The hidden field before each checkbox makes sure an unticked box is saved as "no" rather than left at its old value.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><label><?php esc_html_e( 'Border colour', 'cosplay-event-attendees-manager' ); ?> <input type="color" id="ceam_btn_border_color" name="ceam_btn_border_color" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_border_color' ) ); ?>"> <code><?php echo esc_html( CEAM_Button_Style::value( 'ceam_btn_border_color' ) ); ?></code></label></p>
			<p>
			<label><?php esc_html_e( 'Border width (px)', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_btn_border_width" name="ceam_btn_border_width" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_border_width' ) ); ?>" min="0" max="4" step="1" style="width: 5em;"></label>
			<label><?php esc_html_e( 'Corner radius (px)', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_btn_radius" name="ceam_btn_radius" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_radius' ) ); ?>" min="0" max="20" step="1" style="width: 5em;"></label><br>
			<small><?php esc_html_e( 'Defaults: a 2px border and 8px corners. A border width of 0 turns the border off.', 'cosplay-event-attendees-manager' ); ?></small></p>
			<input type="hidden" name="ceam_btn_shadow" value="no">
			<p><label><input type="checkbox" id="ceam_btn_shadow" name="ceam_btn_shadow" value="yes"<?php checked( CEAM_Button_Style::value( 'ceam_btn_shadow' ), 'yes' ); ?>> <?php esc_html_e( 'Drop shadow', 'cosplay-event-attendees-manager' ); ?></label></p>
			<p><label><?php esc_html_e( 'Shadow offset (px)', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_btn_shadow_offset" name="ceam_btn_shadow_offset" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_shadow_offset' ) ); ?>" min="0" max="6" step="1" style="width: 5em;"></label><br><span><?php esc_html_e( '2px by default, the account panel value the system was taken from. An offset of 0 turns the shadow off even while the switch above is on.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_btn_press" value="no">
			<p><label><input type="checkbox" id="ceam_btn_press" name="ceam_btn_press" value="yes"<?php checked( CEAM_Button_Style::value( 'ceam_btn_press' ), 'yes' ); ?>> <?php esc_html_e( 'Press in effect on hover and focus', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default: the shadow shrinks and the button shifts onto it, with a slight brightening. Members who ask their device for reduced motion never see the movement either way.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_btn_bold" value="no">
			<p><label><input type="checkbox" id="ceam_btn_bold" name="ceam_btn_bold" value="yes"<?php checked( CEAM_Button_Style::value( 'ceam_btn_bold' ), 'yes' ); ?>> <?php esc_html_e( 'Bold button text', 'cosplay-event-attendees-manager' ); ?></label></p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Button sizes', 'cosplay-event-attendees-manager' ); ?></h2>
			<p>
			<label><?php esc_html_e( 'Minimum height (px)', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_btn_min_height" name="ceam_btn_min_height" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_min_height' ) ); ?>" min="32" max="56" step="1" style="width: 5em;"></label>
			<label><?php esc_html_e( 'Main submit height (px)', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_btn_min_height_large" name="ceam_btn_min_height_large" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_min_height_large' ) ); ?>" min="32" max="64" step="1" style="width: 5em;"></label><br>
			<span><?php esc_html_e( 'Defaults 44 and 48: every button is at least the minimum height, and a form\'s main submit (registration, profile, proposal, enquiry, the result message OK and Log in) stands at the taller one. Heights are clamped to 32-56 and 32-64.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<p>
			<label><?php esc_html_e( 'Compact padding, vertical (px)', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_btn_compact_padding_v" name="ceam_btn_compact_padding_v" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_compact_padding_v' ) ); ?>" min="0" max="20" step="1" style="width: 5em;"></label>
			<label><?php esc_html_e( 'Compact padding, horizontal (px)', 'cosplay-event-attendees-manager' ); ?> <input type="number" id="ceam_btn_compact_padding_h" name="ceam_btn_compact_padding_h" value="<?php echo esc_attr( CEAM_Button_Style::value( 'ceam_btn_compact_padding_h' ) ); ?>" min="0" max="32" step="1" style="width: 5em;"></label><br>
			<span><?php esc_html_e( 'The compact size, 7 by 12 by default, is for the picker rows (Add, Remove, Details, Change, Show more) and the small action links promoted to buttons (Amend registration, Add to my characters, Download card).', 'cosplay-event-attendees-manager' ); ?></span></p>
				</section>
				</div>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<div class="ceam-settings-grid">
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Reset button styling', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Put every setting on this tab back to the defaults above. The stored values are deleted and the defaults take over, which is the whole reset; nothing else on any other tab is touched.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_reset_button_style">
				<?php wp_nonce_field( 'ceam_reset_button_style' ); ?>
				<?php submit_button( __( 'Reset button styling to defaults', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>
				</section>
			</div>
			<?php elseif ( 'registration' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<?php CEAM_Signup_Questions::render_settings_fields(); ?>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<?php elseif ( 'stats' === $ceam_tab ) : ?>
			<form method="post" action="options.php" data-ceam-settings-form="1">
				<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
				<?php if ( $ceam_tabs[ $ceam_tab ]['top_save'] ) { $this->settings_save_button( $ceam_tab ); } ?>
				<?php CEAM_Stats::render_settings_fields(); ?>
				<?php $this->settings_save_button( $ceam_tab ); ?>
			</form>
			<?php elseif ( 'advanced' === $ceam_tab ) : ?>
			<div class="ceam-settings-grid">
				<form class="ceam-settings-panel ceam-settings-panel-wide" method="post" action="options.php" data-ceam-settings-form="1">
					<?php settings_fields( $ceam_tabs[ $ceam_tab ]['group'] ); ?>
			<h2><?php esc_html_e( 'Plugin updates', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Since 0.27.1 the plugin can update itself from its GitHub repository: when a newer version is published on the repository\'s main branch, it is offered on the Plugins screen and under Dashboard → Updates like any other plugin update. Branch builds are never offered - only main.', 'cosplay-event-attendees-manager' ); ?></p>
			<input type="hidden" name="ceam_github_updates_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_github_updates_enabled" name="ceam_github_updates_enabled" value="yes"<?php checked( CEAM_Updater::updates_enabled() ); ?>> <?php esc_html_e( 'Check GitHub for plugin updates', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php echo esc_html( sprintf( __( 'On by default. The check reads the version from %s (cached for 12 hours) and never sends any site data. Untick to stop checking; manual ZIP installs keep working either way.', 'cosplay-event-attendees-manager' ), CEAM_Updater::repo_url() ) ); ?></span></p>
			<h2><?php esc_html_e( 'Overview Needs doing quick actions', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Each Needs doing queue on Overview can be opened to show its items, with quick action buttons for the decisions that can be made safely in place. All eight are on by default, one switch per queue and no master switch. Untick one and its count, expanded items and full Edit links still show, its action buttons do not, and a posted quick action for that queue is refused. A switch never turns off the full screen, the badge or the feature itself.', 'cosplay-event-attendees-manager' ); ?></p>
			<div class="ceam-settings-quick-actions">
			<?php foreach ( CEAM_Needs_Doing::queues() as $ceam_quick_queue => $ceam_quick_definition ) : ?>
				<?php $ceam_quick_option = CEAM_Needs_Doing::quick_actions_option( $ceam_quick_queue ); ?>
				<div>
				<input type="hidden" name="<?php echo esc_attr( $ceam_quick_option ); ?>" value="no">
				<p><label><input type="checkbox" id="<?php echo esc_attr( $ceam_quick_option ); ?>" name="<?php echo esc_attr( $ceam_quick_option ); ?>" value="yes"<?php checked( CEAM_Needs_Doing::quick_actions_enabled( $ceam_quick_queue ) ); ?>> <?php echo esc_html( $ceam_quick_definition['label'] ); ?></label><br><span><?php echo esc_html( $ceam_quick_definition['description'] ); ?></span></p>
				</div>
			<?php endforeach; ?>
			</div>
					<?php $this->settings_save_button( $ceam_tab ); ?>
				</form>
				<section class="ceam-settings-panel">
			<?php CEAM_Dashboard_API::render_settings_section(); ?>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Hidden proposals', 'cosplay-event-attendees-manager' ); ?></h2>
			<p>
				<?php
				// translators: %d: number of hidden character proposals.
				echo esc_html( sprintf( _n( '%d proposal is hidden.', '%d proposals are hidden.', $hidden_count, 'cosplay-event-attendees-manager' ), $hidden_count ) );
				?>
				<?php esc_html_e( 'Hidden proposals stay in the database and can be shown again from the Hidden tab.', 'cosplay-event-attendees-manager' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-proposals&ceam_filter=hidden' ) ); ?>"><?php esc_html_e( 'View hidden proposals', 'cosplay-event-attendees-manager' ); ?></a>
			</p>
				</section>
				<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Other settings', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Name and email are always required, because they belong to the WordPress account. Which other profile fields are mandatory is chosen on the Members tab.', 'cosplay-event-attendees-manager' ); ?></p>
				</section>
				<section class="ceam-settings-panel">
					<h2><?php esc_html_e( 'Admin Help', 'cosplay-event-attendees-manager' ); ?></h2>
					<p><?php esc_html_e( 'The administrator guide and fault code register. Help for this screen, above the tabs, opens the Settings section.', 'cosplay-event-attendees-manager' ); ?></p>
					<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-admin-help' ) ); ?>"><?php esc_html_e( 'Open Admin Help', 'cosplay-event-attendees-manager' ); ?></a></p>
				</section>
				<section class="ceam-settings-panel ceam-settings-panel-wide">
			<h2><?php esc_html_e( 'Shortcodes', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'One shortcode per member page. The registration form shortcode covers every open event; there is no per-event registration shortcode.', 'cosplay-event-attendees-manager' ); ?></p>
			<div class="ceam-settings-table" tabindex="0"><table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Shortcode', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'What it does', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $shortcodes as $code => $description ) : ?>
						<tr><td><code><?php echo esc_html( $code ); ?></code></td><td><?php echo esc_html( $description ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table></div>
				</section>
				<section class="ceam-settings-panel ceam-settings-panel-wide">
					<?php $this->render_reset_event_data(); ?>
				</section>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the Overview: what needs doing first, then the numbers.
	 *
	 * @return void
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$summary  = CEAM_Admin_Navigation::summary();
		$db_error = get_option( 'ceam_db_error' );
		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap ceam-overview">
			<h1><?php esc_html_e( 'Event Attendees', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><?php esc_html_e( 'What needs doing first, then the numbers.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php if ( $db_error ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $db_error ); ?></p></div>
			<?php elseif ( ! $summary['ready'] ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready, so the counts below cannot be trusted yet.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>
			<div class="ceam-overview-grid">
				<section class="ceam-overview-panel">
					<h2><?php esc_html_e( 'Needs doing', 'cosplay-event-attendees-manager' ); ?></h2>
					<?php CEAM_Needs_Doing::render(); ?>
				</section>
				<section class="ceam-overview-panel">
					<h2><?php esc_html_e( 'At a glance', 'cosplay-event-attendees-manager' ); ?></h2>
					<table class="ceam-overview-counts">
						<tbody>
							<tr><th scope="row"><?php esc_html_e( 'CA Members', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $summary['members'] ) ); ?></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'With a profile', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $summary['with_profile'] ) ); ?></td></tr>
							<tr><th scope="row"><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members&ceam_filter_profile=without' ) ); ?>"><?php esc_html_e( 'No profile yet', 'cosplay-event-attendees-manager' ); ?></a></th><td><?php echo esc_html( number_format_i18n( $summary['no_profile'] ) ); ?></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Upcoming events', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $summary['upcoming'] ) ); ?></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Confirmed registrations', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $summary['confirmed'] ) ); ?></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Catalogue characters listed', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $summary['characters'] ) ); ?></td></tr>
							<tr><th scope="row"><?php esc_html_e( 'Characters our members portray', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( isset( $summary['characters_claimed'] ) ? $summary['characters_claimed'] : 0 ) ); ?></td></tr>
						</tbody>
					</table>
				</section>
				<section class="ceam-overview-panel">
					<h2><?php esc_html_e( 'Next events', 'cosplay-event-attendees-manager' ); ?></h2>
					<?php if ( empty( $summary['next_events'] ) ) : ?>
						<p><?php esc_html_e( 'No upcoming events.', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events' ) ); ?>"><?php esc_html_e( 'Create an event', 'cosplay-event-attendees-manager' ); ?></a></p>
					<?php else : ?>
						<ul class="ceam-next-events">
							<?php foreach ( $summary['next_events'] as $event ) : ?>
								<li>
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-events', 'event_id' => (int) $event->id ), admin_url( 'admin.php' ) ) ); ?>"><strong><?php echo esc_html( $event->title ); ?></strong></a><br>
									<span><?php echo esc_html( CEAM_Admin_Navigation::event_date_text( $event ) ); ?> &middot; <?php echo esc_html( CEAM_Admin_Navigation::event_state_text( $event ) ); ?> &middot; <?php echo esc_html( sprintf( _n( '%d confirmed', '%d confirmed', (int) $event->confirmed, 'cosplay-event-attendees-manager' ), (int) $event->confirmed ) ); ?> &middot; <a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-events', 'event_id' => (int) $event->id ), admin_url( 'admin.php' ) ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Edit %s', 'cosplay-event-attendees-manager' ), $event->title ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a></span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
				<section class="ceam-overview-panel">
					<h2><?php esc_html_e( 'New here?', 'cosplay-event-attendees-manager' ); ?></h2>
					<ol>
						<li><?php esc_html_e( 'Check Needs doing', 'cosplay-event-attendees-manager' ); ?></li>
						<li><?php esc_html_e( 'Open an event', 'cosplay-event-attendees-manager' ); ?></li>
						<li><?php esc_html_e( 'Review registrations', 'cosplay-event-attendees-manager' ); ?></li>
						<li><?php esc_html_e( 'Use Help for this screen', 'cosplay-event-attendees-manager' ); ?></li>
					</ol>
					<p><a class="button" href="<?php echo esc_url( CEAM_Admin_Help::section_url( '12-navigation-and-the-tab-bar' ) ); ?>"><?php esc_html_e( 'Getting started', 'cosplay-event-attendees-manager' ); ?></a> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-admin-help' ) ); ?>"><?php esc_html_e( 'Admin Help', 'cosplay-event-attendees-manager' ); ?></a></p>
				</section>
			</div>
			<?php // 0.93.0: the Allstars in numbers panel, under the Overview grid. It applies its own switches and renders nothing while it is off.
			CEAM_Stats::render_overview_panel(); ?>
			<p class="description"><?php echo esc_html( sprintf( __( 'Plugin version %1$s. Database version %2$s.', 'cosplay-event-attendees-manager' ), CEAM_VERSION, $summary['ready'] ? get_option( 'ceam_db_version' ) : __( 'not ready', 'cosplay-event-attendees-manager' ) ) ); ?></p>
		</div>
		<?php
	}

	/**
	 * The existing safeguarded reset form, on the Advanced tab.
	 *
	 * This is a separate admin-post form. It does not touch the Settings
	 * API form, its option group or any option. Handler, capability,
	 * nonce, two step confirmation and protected events are unchanged.
	 *
	 * @return void
	 */
	private function render_reset_event_data() {
		?>
		<?php if ( isset( $_GET['ceam_reset'] ) && 'done' === sanitize_key( wp_unslash( $_GET['ceam_reset'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only. ?>
			<div class="notice notice-success inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-014', sprintf( __( 'Event data reset complete: %1$d event(s) deleted. %2$d protected event(s) were skipped - events with imported history entries, and frozen archived events, are never touched by the reset.', 'cosplay-event-attendees-manager' ), isset( $_GET['ceam_reset_deleted'] ) ? absint( $_GET['ceam_reset_deleted'] ) : 0, isset( $_GET['ceam_reset_skipped'] ) ? absint( $_GET['ceam_reset_skipped'] ) : 0 ) ) ); ?></p></div>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Reset event data', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-015', __( 'Delete ALL event data - every event, activity, registration and question - and start from new, for example after testing. The character catalogue, character proposals, members and their claimed characters, settings and the sent-mail log are NOT cleared. Event enquiries, organisers and venues are NOT deleted either: a converted enquiry is unlinked and kept, so enquiry personal data remains after a reset. Events with imported history entries, and frozen archived events, are protected and skipped: the imported history is never deleted.', 'cosplay-event-attendees-manager' ) ) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_reset_event_data">
			<?php wp_nonce_field( 'ceam_reset_event_data' ); ?>
			<button type="submit" class="button ceam-confirm-submit" data-confirm-label="<?php esc_attr_e( 'Click again to reset ALL event data', 'cosplay-event-attendees-manager' ); ?>"><?php esc_html_e( 'Reset all event data', 'cosplay-event-attendees-manager' ); ?></button>
		</form>
		<?php echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data. ?>
		<?php
	}
}
