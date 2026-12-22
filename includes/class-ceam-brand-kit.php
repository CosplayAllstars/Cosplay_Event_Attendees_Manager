<?php
/**
 * Brand kit (0.91.0).
 *
 * The design system programme's third stage: a single
 * admin screen that renders every standard front end
 * component from its real classes, styled by the real
 * front end stylesheets and the live Buttons settings,
 * as a design reference and a one minute visual
 * regression check after any plugin update or theme
 * change. The class contract it demonstrates is written
 * down in docs/class-contract.md.
 *
 * The screen's frame is plain WordPress admin, as every
 * admin screen in this plugin is: ordinary headings,
 * paragraphs and tables, and nothing in ceam-admin.css
 * knows this screen exists. The examples inside the
 * frame are front end components, so for this page only
 * the screen enqueues the front end stylesheets
 * (ceam-buttons through ceam-public, and ceam-gallery)
 * and prints the settings variables block on the public
 * handle exactly as the front end prints it, through
 * CEAM_Button_Style::variables_css(). No value is
 * copied into this class: the examples are styled by
 * the same files and the same generated variables as
 * the members area, and the values table at the foot
 * of the screen is read live from CEAM_Button_Style.
 * Change a colour on the Buttons tab and this screen
 * changes with it.
 *
 * Nothing on the screen is editable and nothing on it
 * submits: every example button is type="button", the
 * filter bar example cannot submit, and there is no
 * form. It is a reference and a check, not a second
 * settings surface.
 *
 * One known gap, recorded rather than papered over:
 * ceam-buttons.css defines the pressed in treatment
 * only on the hover, focus-visible and active states
 * and has no utility class that forces it, so the
 * states section cannot show a standing pressed
 * example on a touch device. The caption there says
 * the states are live on the examples themselves. No
 * new public class was invented in this release to
 * fill that gap.
 *
 * The screen sits in the Settings section of the admin
 * navigation, beside Settings and Admin Help, because
 * it belongs with the Buttons tab it demonstrates.
 * Adding or renaming a standard class updates this
 * screen's template and docs/class-contract.md in the
 * same release, so the kit cannot silently fall
 * behind the system it documents.
 *
 * No database change and no new options: the screen
 * reads settings that already exist.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Brand_Kit {

	/** The screen's slug. */
	const PAGE_SLUG = 'ceam-brand-kit';

	/** @var string Hook suffix returned when the screen was registered. */
	private static $page_hook = '';

	/**
	 * Register the screen and its one page of styles.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
	}

	/**
	 * Add Brand kit under Event Attendees, in the
	 * Settings section, on the same capability as the
	 * other screens. The returned hook suffix is kept
	 * so the front end styles load on this page only.
	 *
	 * @return void
	 */
	public static function add_menu_page() {
		$hook = CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Brand kit', 'cosplay-event-attendees-manager' ),
			__( 'Brand kit', 'cosplay-event-attendees-manager' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_admin' )
		);
		if ( is_string( $hook ) ) {
			self::$page_hook = $hook;
		}
	}

	/**
	 * Load the front end styles on this screen only,
	 * exactly as the front end gets them.
	 *
	 * The public handles are registered on
	 * wp_enqueue_scripts, which never fires in the
	 * admin, so they are registered here first, with
	 * the same paths and the same dependencies the
	 * front end registration uses: ceam-buttons under
	 * ceam-public, and ceam-gallery over both. The
	 * settings variables block is then printed on the
	 * ceam-public handle through the same method the
	 * front end uses, so the examples wear the current
	 * Buttons settings, not a copy of them. The admin
	 * stylesheet is untouched by this: the frame keeps
	 * the ordinary WordPress look the admin registration
	 * gives it, and only the examples carry the front
	 * end classes.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_styles( $hook ) {
		if ( '' === self::$page_hook || $hook !== self::$page_hook ) {
			return;
		}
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
	}

	/**
	 * Asset version for a stylesheet: the file's
	 * modification time, so a browser cannot keep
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
	 * the Buttons tab words them, keyed by option name.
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
	 * Render the screen.
	 *
	 * @return void
	 */
	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$buttons_tab_url = add_query_arg( array( 'page' => 'ceam-settings', 'ceam_tab' => 'buttons' ), admin_url( 'admin.php' ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Brand kit', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><?php esc_html_e( 'This screen is the reference for the standard front end components the members area and public plugin content are built from: the buttons, headings, notices and filter bar below, each rendered from its real classes. It is a check, not a settings screen, and nothing on it is editable. The button look itself is set on the Buttons tab of Settings and stored with the plugin, so it stays in place if the site theme changes.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'The frame of this screen is plain WordPress admin, like every other admin screen. The examples inside it are front end components, and for this page only the front end stylesheets and the current settings values are loaded, so the examples wear exactly the treatment members see. That is the point of the screen. After a plugin update or a theme change, open this page: if the examples look right against the values table at the foot of the screen, every surface built from the standard classes looks right.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $buttons_tab_url ); ?>"><?php esc_html_e( 'Open the Buttons tab in Settings', 'cosplay-event-attendees-manager' ); ?></a></p>

			<h2><?php esc_html_e( 'Buttons', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Every standard button carries the base class and exactly one type, with the label it carries in live use. Every example on this screen is inert: the buttons are type="button" and do nothing when clicked.', 'cosplay-event-attendees-manager' ); ?></p>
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
				<label><?php esc_html_e( 'Search', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="ceam_brand_kit_search" value=""></label>
				<label><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?> <select name="ceam_brand_kit_event"><option value=""><?php esc_html_e( 'All events', 'cosplay-event-attendees-manager' ); ?></option><option value="example"><?php esc_html_e( 'Example event', 'cosplay-event-attendees-manager' ); ?></option></select></label>
				<button type="button" class="ceam-button ceam-button--primary"><?php esc_html_e( 'Filter', 'cosplay-event-attendees-manager' ); ?></button>
			</form>
			<p><code>ceam-view-filters</code></p>

			<h2><?php esc_html_e( 'Result message OK button', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><button type="button" class="ceam-modal-ok ceam-button ceam-button--primary"><?php esc_html_e( 'Close', 'cosplay-event-attendees-manager' ); ?></button> <code>ceam-modal-ok ceam-button ceam-button--primary</code></p>
			<p><?php esc_html_e( 'The OK button on the front end result message is built by the plugin script with exactly these classes. The first class is the script\'s own hook and carries no styling of its own: the look is the standard primary button, and inside the message the button takes the taller main submit height, like a form\'s main submit.', 'cosplay-event-attendees-manager' ); ?></p>

			<h2><?php esc_html_e( 'Current values', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Every Buttons control, read live from the same settings the Buttons tab saves. Change a value there and this table, and every example above, change with it.', 'cosplay-event-attendees-manager' ); ?></p>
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
		</div>
		<?php
	}
}
