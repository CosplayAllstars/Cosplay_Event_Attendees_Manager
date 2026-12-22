<?php
/**
 * Branding (0.94.0).
 *
 * The design system programme's editor and reference in
 * one screen. The Buttons tab of Settings (0.90.0) and
 * the Brand kit screen (0.91.0) are retired, and this
 * screen holds both halves: the button settings editor
 * in the left column and the rendered examples in the
 * right, in the spirit of the WordPress Customizer
 * arrangement. Simon settled the merge on 2026-12-22:
 * one screen, a clean slug, and no legacy address kept,
 * because only he and Reggie use it.
 *
 * The editor is the retired tab's form moved whole. It
 * posts to the same settings group (ceam_settings_buttons,
 * CEAM_Button_Style::GROUP), carries the same ceam_btn_
 * options with the same registered defaults and the same
 * sanitiser, and its reset to defaults is the same
 * admin-post action, returning here instead of to the
 * tab. No option name, default or stored value changes,
 * CEAM_Button_Style itself is untouched, and the front
 * end output is exactly what it was: this release moves
 * admin furniture only.
 *
 * The right column is what the Brand kit rendered: every
 * standard front end component from its real classes,
 * styled by the real front end stylesheets and the saved
 * settings, with the values table at its foot read live
 * from CEAM_Button_Style::specs() and values(). The
 * preview follows the saved values. It does not refresh
 * as the fields change: a live preview without saving
 * was left out of this release on purpose, a separate
 * decision if it is ever wanted. Save in the editor and
 * the examples and the table show the new look.
 *
 * The screen's frame is plain WordPress admin, as every
 * admin screen in this plugin is. For this page only,
 * the screen also loads the shared admin stylesheet (for
 * the two column layout and the Settings panels the
 * editor is built from) and the front end stylesheets
 * (ceam-buttons through ceam-public, and ceam-gallery),
 * and prints the settings variables block on the public
 * handle exactly as the front end prints it, through
 * CEAM_Button_Style::variables_css(). The unsaved
 * changes warning script the Settings screen uses is
 * loaded too, because the editor form carries the same
 * data attribute it binds to.
 *
 * One known gap, carried from the Brand kit and recorded
 * rather than papered over: ceam-buttons.css defines the
 * pressed in treatment only on the hover, focus-visible
 * and active states and has no utility class that forces
 * it, so the states section cannot show a standing
 * pressed example on a touch device. The caption there
 * says the states are live on the examples themselves.
 * No new public class was invented to fill that gap.
 *
 * The screen sits in the Settings section of the admin
 * navigation, beside Settings and Admin Help, where the
 * Brand kit sat. Adding or renaming a standard class
 * updates this screen's template and docs/class-contract.md
 * in the same release, so the screen cannot silently fall
 * behind the system it documents.
 *
 * No database change and no new options: the screen
 * reads and writes settings that already exist.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Branding {

	/** The screen's slug. */
	const PAGE_SLUG = 'ceam-branding';

	/** @var string Hook suffix returned when the screen was registered. */
	private static $page_hook = '';

	/**
	 * Register the screen and its styles.
	 *
	 * The enqueue runs at priority 20, after the plugin
	 * has registered the shared admin stylesheet, as the
	 * Settings screen's own enqueue does.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ), 20 );
	}

	/**
	 * Add Branding under Event Attendees, in the Settings
	 * section, on the same capability as the other
	 * screens. The returned hook suffix is kept so the
	 * styles load on this page only.
	 *
	 * @return void
	 */
	public static function add_menu_page() {
		$hook = CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Branding', 'cosplay-event-attendees-manager' ),
			__( 'Branding', 'cosplay-event-attendees-manager' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_admin' )
		);
		if ( is_string( $hook ) ) {
			self::$page_hook = $hook;
		}
	}

	/**
	 * Load this screen's styles and its one script.
	 *
	 * The shared admin stylesheet carries the two column
	 * layout and the Settings panels the editor is built
	 * from. The front end styles load exactly as the
	 * front end gets them: the public handles are
	 * registered on wp_enqueue_scripts, which never fires
	 * in the admin, so they are registered here first,
	 * with the same paths and the same dependencies the
	 * front end registration uses: ceam-buttons under
	 * ceam-public, and ceam-gallery over both. The
	 * settings variables block is then printed on the
	 * ceam-public handle through the same method the
	 * front end uses, so the examples wear the current
	 * saved settings, not a copy of them. The unsaved
	 * changes warning script is the Settings screen's
	 * own, registered here with the same path and version
	 * approach, because the editor form below is a
	 * settings form like any tab's.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_styles( $hook ) {
		if ( '' === self::$page_hook || $hook !== self::$page_hook ) {
			return;
		}
		wp_enqueue_style( 'ceam-admin' );
		if ( ! wp_style_is( 'ceam-buttons', 'registered' ) ) {
			wp_register_style( 'ceam-buttons', CEAM_URL . 'assets/css/ceam-buttons.css', array(), self::asset_version( 'assets/css/ceam-buttons.css' ) );
		}
		if ( ! wp_style_is( 'ceam-public', 'registered' ) ) {
			wp_register_style( 'ceam-public', CEAM_URL . 'assets/css/ceam-public.css', array( 'ceam-buttons' ), self::asset_version( 'assets/css/ceam-public.css' ) );
		}
		if ( ! wp_style_is( 'ceam-gallery', 'registered' ) ) {
			wp_register_style( 'ceam-gallery', CEAM_URL . 'assets/css/ceam-gallery.css', array( 'ceam-public', 'ceam-buttons' ), self::asset_version( 'assets/css/ceam-gallery.css' ) );
		}
		wp_enqueue_style( 'ceam-public' );
		wp_enqueue_style( 'ceam-gallery' );
		wp_add_inline_style( 'ceam-public', CEAM_Button_Style::variables_css() );
		if ( ! wp_script_is( 'ceam-settings', 'registered' ) ) {
			wp_register_script( 'ceam-settings', CEAM_URL . 'assets/js/ceam-settings.js', array(), self::asset_version( 'assets/js/ceam-settings.js' ), true );
		}
		wp_enqueue_script( 'ceam-settings' );
	}

	/**
	 * Asset version for a stylesheet or script: the
	 * file's modification time, so a browser cannot keep
	 * serving a cached copy from an earlier build, with
	 * the plugin version as the fallback. The same
	 * approach CEAM_Plugin::asset_version() takes for
	 * the front end registration.
	 *
	 * @param string $relative_path Path under the plugin folder.
	 * @return string
	 */
	private static function asset_version( $relative_path ) {
		$mtime = @filemtime( CEAM_PATH . $relative_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable file falls back to the version.
		return false !== $mtime ? (string) $mtime : CEAM_VERSION;
	}

	/**
	 * The button types and the real label each one
	 * carries in live use, in display order.
	 *
	 * @return array List of modifier suffix, label and classes.
	 */
	private static function button_examples() {
		return array(
			array( 'primary', __( 'Save', 'cosplay-event-attendees-manager' ) ),
			array( 'secondary', __( 'Dismiss', 'cosplay-event-attendees-manager' ) ),
			array( 'neutral', __( 'Remove', 'cosplay-event-attendees-manager' ) ),
			array( 'accent', __( 'Edit profile', 'cosplay-event-attendees-manager' ) ),
			array( 'danger', __( 'Close my account', 'cosplay-event-attendees-manager' ) ),
			array( 'danger-outline', __( 'Withdraw from event', 'cosplay-event-attendees-manager' ) ),
		);
	}

	/**
	 * Human label for every Buttons control, worded as
	 * the editor words them, keyed by option name.
	 * Labels only: every value on the screen is read
	 * live from CEAM_Button_Style.
	 *
	 * @return array Option name to label.
	 */
	private static function control_labels() {
		$labels = array();
		foreach ( CEAM_Button_Style::types() as $type => $type_label ) {
			/* translators: %s: button type, for example Primary. */
			$labels[ 'ceam_btn_' . $type . '_bg' ] = sprintf( __( '%s background', 'cosplay-event-attendees-manager' ), $type_label );
			/* translators: %s: button type, for example Primary. */
			$labels[ 'ceam_btn_' . $type . '_text' ] = sprintf( __( '%s text', 'cosplay-event-attendees-manager' ), $type_label );
		}
		$labels['ceam_btn_disabled_bg']       = __( 'Disabled background', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_disabled_text']     = __( 'Disabled text', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_border_color']      = __( 'Border colour', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_border_width']      = __( 'Border width (px)', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_radius']            = __( 'Corner radius (px)', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_shadow']            = __( 'Drop shadow', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_shadow_offset']     = __( 'Shadow offset (px)', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_press']             = __( 'Press in effect on hover and focus', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_bold']              = __( 'Bold button text', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_min_height']        = __( 'Minimum height (px)', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_min_height_large']  = __( 'Main submit height (px)', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_compact_padding_v'] = __( 'Compact padding, vertical (px)', 'cosplay-event-attendees-manager' );
		$labels['ceam_btn_compact_padding_h'] = __( 'Compact padding, horizontal (px)', 'cosplay-event-attendees-manager' );
		return $labels;
	}

	/**
	 * A colour swatch for a hex value, or nothing. The
	 * one inline style on this screen, for the swatches
	 * in the values table only.
	 *
	 * @param mixed $value A control's value.
	 * @return string
	 */
	private static function swatch( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $value ) ) {
			return '';
		}
		return '<span aria-hidden="true" style="display:inline-block;width:14px;height:14px;margin-right:6px;vertical-align:-2px;border:1px solid #1c1c1c;background:' . esc_attr( $value ) . '"></span>';
	}

	/**
	 * One save button for the editor form. The same
	 * words the Buttons tab's button carried, because
	 * the form is the tab's form moved whole. Long
	 * columns print the same button above and below the
	 * panels, in the same form.
	 *
	 * @return void
	 */
	private static function save_button() {
		?>
		<p class="ceam-settings-save"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Buttons settings', 'cosplay-event-attendees-manager' ); ?></button></p>
		<?php
	}

	/**
	 * Render the screen: the editor on the left, the
	 * examples on the right, stacked in that order where
	 * the screen is too narrow for two columns.
	 *
	 * @return void
	 */
	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Branding', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php settings_errors(); ?>
			<?php if ( isset( $_GET['ceam_buttons_reset'] ) && 'done' === sanitize_key( wp_unslash( $_GET['ceam_buttons_reset'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only. ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Button styling reset: every button setting is back to its default.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'This screen sets the standard button look for the members area and public plugin content, and shows the result beside the settings. The editor on the left writes the real button settings, stored with the plugin rather than the theme, so the look stays in place if the site theme changes. The examples on the right are the standard front end components rendered from their real classes, styled by the front end stylesheets and the saved settings, exactly as members see them.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'Change a value in the editor and save, and the examples and the values table at the foot of the right hand column show the new look. The preview follows the saved values: it does not change while you type. After a plugin update or a theme change, this screen is also the one minute check: if the examples look right against the values table, every surface built from the standard classes looks right.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'The frame of this screen is plain WordPress admin, like every other admin screen. The examples are front end components, so for this page only the front end stylesheets are loaded alongside the admin ones. That is the point of the screen.', 'cosplay-event-attendees-manager' ); ?></p>
			<div class="ceam-branding-layout">
				<div class="ceam-branding-editor">
					<?php self::render_editor(); ?>
				</div>
				<div class="ceam-branding-preview">
					<?php self::render_preview(); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The editor column: the retired Buttons tab's form
	 * moved whole, then its reset to defaults panel.
	 *
	 * The form posts to the same settings group as the
	 * tab did, so options.php walks the same 23 options
	 * and nothing else, under the one group per form rule
	 * the Settings tabs follow. The reset is its own
	 * admin-post form below the settings form, as it was
	 * on the tab.
	 *
	 * @return void
	 */
	private static function render_editor() {
		?>
		<form method="post" action="options.php" data-ceam-settings-form="1">
			<?php settings_fields( CEAM_Button_Style::GROUP ); ?>
			<?php self::save_button(); ?>
			<section class="ceam-settings-panel ceam-settings-panel-wide">
		<h2><?php esc_html_e( 'Button colours', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'These settings style the buttons in the members area and on public plugin content: the registration, profile, proposal and enquiry forms, the character pickers, the directories, the events lists and the gallery. They are stored with the plugin, not with the theme, so the button look stays in place if the site theme changes; a theme can still override any one value, but it never has to. The account panel in the site header is not styled here: its four links are named destinations with their own colours (Dashboard, My profile, My registrations, Log out), not button types.', 'cosplay-event-attendees-manager' ); ?></p>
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
			<?php self::save_button(); ?>
		</form>
		<section class="ceam-settings-panel">
		<h2><?php esc_html_e( 'Reset button styling', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Put every setting in the editor back to its default. The stored values are deleted and the defaults take over, which is the whole reset; nothing on the Settings screen is touched.', 'cosplay-event-attendees-manager' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_reset_button_style">
			<?php wp_nonce_field( 'ceam_reset_button_style' ); ?>
			<?php submit_button( __( 'Reset button styling to defaults', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		</section>
		<?php
	}

	/**
	 * The preview column: what the Brand kit rendered,
	 * the standard components from their real classes
	 * and the saved settings, with the values table at
	 * its foot.
	 *
	 * Every example here is inert: the buttons are
	 * type="button", the filter bar example cannot
	 * submit, and nothing on this side of the screen is
	 * a working control. The editor on the left is the
	 * screen's only settings surface.
	 *
	 * @return void
	 */
	private static function render_preview() {
		?>
		<h2><?php esc_html_e( 'Buttons', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Every standard button carries the base class and exactly one type, with the label it carries in live use. Every example on this side of the screen is inert: the buttons are type="button" and do nothing when clicked.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php foreach ( self::button_examples() as $example ) : ?>
			<p><button type="button" class="ceam-button ceam-button--<?php echo esc_attr( $example[0] ); ?>"><?php echo esc_html( $example[1] ); ?></button> <code>ceam-button ceam-button--<?php echo esc_html( $example[0] ); ?></code></p>
		<?php endforeach; ?>

		<h2><?php esc_html_e( 'Buttons, compact size', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'The compact size adds one more class to the same base and type. It is the size the picker rows and the small promoted action links use.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php foreach ( self::button_examples() as $example ) : ?>
			<p><button type="button" class="ceam-button ceam-button--<?php echo esc_attr( $example[0] ); ?> ceam-button--compact"><?php echo esc_html( $example[1] ); ?></button> <code>ceam-button ceam-button--<?php echo esc_html( $example[0] ); ?> ceam-button--compact</code></p>
		<?php endforeach; ?>

		<h2><?php esc_html_e( 'Button states', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><button type="button" class="ceam-button ceam-button--primary" disabled><?php esc_html_e( 'Save', 'cosplay-event-attendees-manager' ); ?></button> <code>ceam-button ceam-button--primary</code> <?php esc_html_e( 'with the native disabled state: the muted pair from the settings, no shadow and no movement.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><button type="button" class="ceam-button ceam-button--primary"><?php esc_html_e( 'Save', 'cosplay-event-attendees-manager' ); ?></button> <?php esc_html_e( 'The pressed in state is live on every example on this screen: hover one, or tab to one, and the shadow shrinks as the button shifts onto it. The stylesheet defines that treatment only on the hover, focus and active states and has no class that forces it, so on a touch device, where nothing hovers, the pressed look cannot be shown standing still.', 'cosplay-event-attendees-manager' ); ?></p>

		<h2><?php esc_html_e( 'Headings', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'The standard heading class inside a member portal wrapper, as the members area prints it. The plugin sets only the spacing on these headings: the words take their typeface, size, weight and colour from whatever surrounds them, the site theme on the front end and the WordPress admin styles here, which is what makes this a check that heading inheritance is intact.', 'cosplay-event-attendees-manager' ); ?></p>
		<div class="ceam-member-portal">
			<h1 class="ceam-title"><?php esc_html_e( 'Example heading one', 'cosplay-event-attendees-manager' ); ?></h1>
			<h2 class="ceam-title"><?php esc_html_e( 'Example heading two', 'cosplay-event-attendees-manager' ); ?></h2>
		</div>
		<p><code>ceam-title</code> <?php esc_html_e( 'on an h1 and an h2 inside', 'cosplay-event-attendees-manager' ); ?> <code>ceam-member-portal</code></p>

		<h2><?php esc_html_e( 'Notices', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'The notice family: one base class and a variant for each kind. The words are examples.', 'cosplay-event-attendees-manager' ); ?></p>
		<div class="ceam-notice" role="status"><p><?php esc_html_e( 'Your profile has been saved.', 'cosplay-event-attendees-manager' ); ?></p></div>
		<p><code>ceam-notice</code></p>
		<div class="ceam-notice ceam-notice--success" role="status"><p><?php esc_html_e( 'Your changes have been saved.', 'cosplay-event-attendees-manager' ); ?></p></div>
		<p><code>ceam-notice ceam-notice--success</code></p>
		<div class="ceam-notice ceam-notice--error" role="alert"><p><?php esc_html_e( 'Your changes could not be saved. Please try again.', 'cosplay-event-attendees-manager' ); ?></p></div>
		<p><code>ceam-notice ceam-notice--error</code></p>
		<div class="ceam-notice ceam-notice--info" role="status"><p><?php esc_html_e( 'Registrations for the next event open soon.', 'cosplay-event-attendees-manager' ); ?></p></div>
		<p><code>ceam-notice ceam-notice--info</code></p>

		<h2><?php esc_html_e( 'Filter bar', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'The shared filter bar the Events, Members, Registrations and Directory views are built from: labelled fields and a standard primary button. This example cannot submit anything.', 'cosplay-event-attendees-manager' ); ?></p>
		<form class="ceam-view-filters" method="get">
			<label><?php esc_html_e( 'Search', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="ceam_branding_search" value=""></label>
			<label><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?> <select name="ceam_branding_event"><option value=""><?php esc_html_e( 'All events', 'cosplay-event-attendees-manager' ); ?></option><option value="example"><?php esc_html_e( 'Example event', 'cosplay-event-attendees-manager' ); ?></option></select></label>
			<button type="button" class="ceam-button ceam-button--primary"><?php esc_html_e( 'Filter', 'cosplay-event-attendees-manager' ); ?></button>
		</form>
		<p><code>ceam-view-filters</code></p>

		<h2><?php esc_html_e( 'Result message OK button', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><button type="button" class="ceam-modal-ok ceam-button ceam-button--primary"><?php esc_html_e( 'Close', 'cosplay-event-attendees-manager' ); ?></button> <code>ceam-modal-ok ceam-button ceam-button--primary</code></p>
		<p><?php esc_html_e( 'The OK button on the front end result message is built by the plugin script with exactly these classes. The first class is the script\'s own hook and carries no styling of its own: the look is the standard primary button, and inside the message the button takes the taller main submit height, like a form\'s main submit.', 'cosplay-event-attendees-manager' ); ?></p>

		<h2><?php esc_html_e( 'Current values', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Every Buttons control, read live from the same settings the editor on the left saves. Save a change there and this table, and every example above, change with it.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php $labels = self::control_labels(); $values = CEAM_Button_Style::values(); ?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Setting', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Option', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Current value', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Default', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( CEAM_Button_Style::specs() as $option => $spec ) : ?>
				<tr>
					<td><?php echo esc_html( isset( $labels[ $option ] ) ? $labels[ $option ] : $option ); ?></td>
					<td><code><?php echo esc_html( $option ); ?></code></td>
					<td><?php echo self::swatch( $values[ $option ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed span whose only variable part is an escaped, pattern checked hex. ?><code><?php echo esc_html( (string) $values[ $option ] ); ?></code></td>
					<td><?php echo self::swatch( $spec['default'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed span whose only variable part is an escaped, pattern checked hex. ?><code><?php echo esc_html( (string) $spec['default'] ); ?></code></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p><?php esc_html_e( 'The full class contract, including the named exceptions that deliberately sit outside this system, is in docs/class-contract.md in the plugin. Adding or renaming a standard class updates this screen and that document in the same release.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php
	}
}
