<?php
/**
 * Button style settings (0.90.0).
 *
 * The design system programme's second stage: the members
 * area button look lives in Settings, not in the plugin
 * stylesheet. This class owns the Buttons tab's options
 * (group ceam_settings_buttons, one ceam_btn_ option per
 * control), their defaults (the agreed Comic Pop system),
 * their sanitisers, and the CSS variables those values
 * become on the front end. assets/css/ceam-buttons.css
 * holds the one visual rule set and consumes nothing but
 * these variables, with the same defaults written in as
 * fallbacks, and ceam-gallery.css consumes them too.
 *
 * A theme can still override any single variable with its
 * own :root declaration; the settings stay the source of
 * truth, and a theme change cannot take the button look
 * with it, which is the point of the programme.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Button_Style {

	/** The Buttons tab's settings group. */
	const GROUP = 'ceam_settings_buttons';

	/**
	 * Every Buttons control: its kind, default and, for
	 * numbers, its range. The defaults are the agreed
	 * system (Simon's rulings, December 2026): primary
	 * pink, secondary blue, neutral white, accent yellow
	 * for Edit profile shortcuts, danger red, a muted
	 * disabled pair, a 2px dark border, 8px corners, a
	 * hard offset shadow at 2px, press in on hover and
	 * focus, bold text, 44px targets (48px for a form's
	 * main submit) and 7 by 12 compact padding.
	 *
	 * @return array Option name to spec.
	 */
	public static function specs() {
		return array(
			'ceam_btn_primary_bg'       => array( 'kind' => 'color', 'default' => '#EA4FB1' ),
			'ceam_btn_primary_text'     => array( 'kind' => 'color', 'default' => '#FFFFFF' ),
			'ceam_btn_secondary_bg'     => array( 'kind' => 'color', 'default' => '#0685E3' ),
			'ceam_btn_secondary_text'   => array( 'kind' => 'color', 'default' => '#FFFFFF' ),
			'ceam_btn_neutral_bg'       => array( 'kind' => 'color', 'default' => '#FFFFFF' ),
			'ceam_btn_neutral_text'     => array( 'kind' => 'color', 'default' => '#1C1C1C' ),
			'ceam_btn_accent_bg'        => array( 'kind' => 'color', 'default' => '#FBE006' ),
			'ceam_btn_accent_text'      => array( 'kind' => 'color', 'default' => '#1C1C1C' ),
			'ceam_btn_danger_bg'        => array( 'kind' => 'color', 'default' => '#C1272D' ),
			'ceam_btn_danger_text'      => array( 'kind' => 'color', 'default' => '#FFFFFF' ),
			'ceam_btn_disabled_bg'      => array( 'kind' => 'color', 'default' => '#6B5560' ),
			'ceam_btn_disabled_text'    => array( 'kind' => 'color', 'default' => '#FFFFFF' ),
			'ceam_btn_border_color'     => array( 'kind' => 'color', 'default' => '#1C1C1C' ),
			'ceam_btn_border_width'     => array( 'kind' => 'range', 'default' => 2, 'min' => 0, 'max' => 4 ),
			'ceam_btn_radius'           => array( 'kind' => 'range', 'default' => 8, 'min' => 0, 'max' => 20 ),
			'ceam_btn_shadow'           => array( 'kind' => 'yesno', 'default' => 'yes' ),
			'ceam_btn_shadow_offset'    => array( 'kind' => 'range', 'default' => 2, 'min' => 0, 'max' => 6 ),
			'ceam_btn_press'            => array( 'kind' => 'yesno', 'default' => 'yes' ),
			'ceam_btn_bold'             => array( 'kind' => 'yesno', 'default' => 'yes' ),
			'ceam_btn_min_height'       => array( 'kind' => 'range', 'default' => 44, 'min' => 32, 'max' => 56 ),
			'ceam_btn_min_height_large' => array( 'kind' => 'range', 'default' => 48, 'min' => 32, 'max' => 64 ),
			'ceam_btn_compact_padding_v' => array( 'kind' => 'range', 'default' => 7, 'min' => 0, 'max' => 20 ),
			'ceam_btn_compact_padding_h' => array( 'kind' => 'range', 'default' => 12, 'min' => 0, 'max' => 32 ),
		);
	}

	/**
	 * Option name to default value, in registration order.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array();
		foreach ( self::specs() as $option => $spec ) {
			$defaults[ $option ] = $spec['default'];
		}
		return $defaults;
	}

	/**
	 * The button types, in tab order, with the option
	 * suffixes their two colours use.
	 *
	 * @return array Type key to label.
	 */
	public static function types() {
		return array(
			'primary'   => __( 'Primary', 'cosplay-event-attendees-manager' ),
			'secondary' => __( 'Secondary', 'cosplay-event-attendees-manager' ),
			'neutral'   => __( 'Neutral', 'cosplay-event-attendees-manager' ),
			'accent'    => __( 'Accent', 'cosplay-event-attendees-manager' ),
			'danger'    => __( 'Danger', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * One control's current value: the stored row run back
	 * through its own sanitiser, or the default where no
	 * valid row is stored. A fresh install, or a site where
	 * the Buttons tab was never opened, reads the full
	 * agreed system from the defaults alone.
	 *
	 * @param string $option Option name.
	 * @return mixed Colour string, int or 'yes'/'no'.
	 */
	public static function value( $option ) {
		$specs = self::specs();
		if ( ! isset( $specs[ $option ] ) ) {
			return null;
		}
		$stored = get_option( $option, $specs[ $option ]['default'] );
		return self::sanitize_value( $option, $stored );
	}

	/**
	 * Every control's current value, keyed by option name.
	 *
	 * @return array
	 */
	public static function values() {
		$values = array();
		foreach ( array_keys( self::specs() ) as $option ) {
			$values[ $option ] = self::value( $option );
		}
		return $values;
	}

	/**
	 * Sanitise one control's submitted value by its kind.
	 * Registered as every ceam_btn_ option's sanitize
	 * callback through a closure in CEAM_Admin, so each
	 * option's own default is its fallback, as the design
	 * system plan requires. (The house pattern elsewhere is
	 * a named method per setting; one dispatch method here
	 * keeps 23 controls to one code path, and the Settings
	 * suite proves the dispatch on every option.)
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Submitted value.
	 * @return mixed Sanitised value.
	 */
	public static function sanitize_value( $option, $value ) {
		$specs = self::specs();
		if ( ! isset( $specs[ $option ] ) ) {
			return $value;
		}
		$spec = $specs[ $option ];
		if ( 'color' === $spec['kind'] ) {
			return self::sanitize_color( $value, $spec['default'] );
		}
		if ( 'range' === $spec['kind'] ) {
			return self::sanitize_range( $value, $spec['min'], $spec['max'], $spec['default'] );
		}
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Keep a colour to a hex value, or its default. Three
	 * and six digit hex are accepted, with or without the
	 * leading hash; anything else stores the default, so a
	 * typo can never reach the page as CSS.
	 *
	 * @param mixed  $value   Submitted value.
	 * @param string $default The control's default colour.
	 * @return string Hex colour with a leading hash.
	 */
	public static function sanitize_color( $value, $default ) {
		if ( ! is_string( $value ) ) {
			return $default;
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return $default;
		}
		if ( function_exists( 'sanitize_hex_color' ) ) {
			$clean = sanitize_hex_color( $value );
			if ( null !== $clean && '' !== $clean ) {
				return $clean;
			}
		}
		if ( preg_match( '/^#?([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $value, $m ) ) {
			return '#' . $m[1];
		}
		return $default;
	}

	/**
	 * Keep a number inside its range. Anything that is not
	 * a number at all (including the null an absent field
	 * becomes in options.php) stores the default rather
	 * than a clamped zero, so a missing control can never
	 * silently shrink a button.
	 *
	 * @param mixed $value   Submitted value.
	 * @param int   $min     Lowest allowed.
	 * @param int   $max     Highest allowed.
	 * @param int   $default The control's default.
	 * @return int
	 */
	public static function sanitize_range( $value, $min, $max, $default ) {
		if ( ! is_numeric( $value ) ) {
			return $default;
		}
		$number = (int) $value;
		if ( $number < $min ) {
			return $min;
		}
		if ( $number > $max ) {
			return $max;
		}
		return $number;
	}

	/**
	 * The CSS variables the current values become, keyed
	 * by variable name. The shadow and press values are
	 * computed here, from the shadow, offset and press
	 * controls together, so the stylesheets stay static
	 * and every combination of the three switches renders
	 * coherently: shadow off means no shadow in either
	 * state, press off means the hover state equals the
	 * resting state.
	 *
	 * @return array Variable name to CSS value.
	 */
	public static function variables() {
		$v      = self::values();
		$offset = (int) $v['ceam_btn_shadow_offset'];
		$border = $v['ceam_btn_border_color'];
		$shadow = 'none';
		if ( 'yes' === $v['ceam_btn_shadow'] && $offset > 0 ) {
			$shadow = $offset . 'px ' . $offset . 'px 0 ' . $border;
		}
		$pressed = $shadow;
		$shift   = 'none';
		$filter  = 'none';
		if ( 'yes' === $v['ceam_btn_press'] && 'none' !== $shadow ) {
			$in      = max( $offset - 1, 0 );
			$pressed = $in . 'px ' . $in . 'px 0 ' . $border;
			$shift   = 'translate(' . ( $offset - $in ) . 'px, ' . ( $offset - $in ) . 'px)';
			$filter  = 'brightness(1.07)';
		}
		return array(
			'--ceam-btn-primary-bg'     => $v['ceam_btn_primary_bg'],
			'--ceam-btn-primary-text'   => $v['ceam_btn_primary_text'],
			'--ceam-btn-secondary-bg'   => $v['ceam_btn_secondary_bg'],
			'--ceam-btn-secondary-text' => $v['ceam_btn_secondary_text'],
			'--ceam-btn-neutral-bg'     => $v['ceam_btn_neutral_bg'],
			'--ceam-btn-neutral-text'   => $v['ceam_btn_neutral_text'],
			'--ceam-btn-accent-bg'      => $v['ceam_btn_accent_bg'],
			'--ceam-btn-accent-text'    => $v['ceam_btn_accent_text'],
			'--ceam-btn-danger-bg'      => $v['ceam_btn_danger_bg'],
			'--ceam-btn-danger-text'    => $v['ceam_btn_danger_text'],
			'--ceam-btn-disabled-bg'    => $v['ceam_btn_disabled_bg'],
			'--ceam-btn-disabled-text'  => $v['ceam_btn_disabled_text'],
			'--ceam-btn-border-color'   => $border,
			'--ceam-btn-border-width'   => ( (int) $v['ceam_btn_border_width'] ) . 'px',
			'--ceam-btn-radius'         => ( (int) $v['ceam_btn_radius'] ) . 'px',
			'--ceam-btn-shadow'         => $shadow,
			'--ceam-btn-shadow-pressed' => $pressed,
			'--ceam-btn-press-transform' => $shift,
			'--ceam-btn-press-filter'   => $filter,
			'--ceam-btn-font-weight'    => 'yes' === $v['ceam_btn_bold'] ? '700' : '400',
			'--ceam-btn-min-height'     => ( (int) $v['ceam_btn_min_height'] ) . 'px',
			'--ceam-btn-min-height-large' => ( (int) $v['ceam_btn_min_height_large'] ) . 'px',
			'--ceam-btn-compact-padding' => ( (int) $v['ceam_btn_compact_padding_v'] ) . 'px ' . ( (int) $v['ceam_btn_compact_padding_h'] ) . 'px',
		);
	}

	/**
	 * The variables as one :root block, values only, no
	 * selectors and no rules: safe to print through
	 * wp_add_inline_style and into the secure enquiry
	 * pages' own stylesheet alike. Every value in it has
	 * been through its sanitiser on the way in and is
	 * escaped for CSS context here.
	 *
	 * @return string
	 */
	public static function variables_css() {
		$lines = array();
		foreach ( self::variables() as $name => $value ) {
			$lines[] = $name . ':' . str_replace( array( ';', '{', '}', '<' ), '', (string) $value );
		}
		return ':root{' . implode( ';', $lines ) . '}';
	}

	/**
	 * The miniature button rules for contexts that never
	 * load the front end stylesheets: the secure enquiry
	 * pages, whose only button types are primary and
	 * danger. Generated from the same variables, so the
	 * values can never drift from the members area.
	 *
	 * @return string
	 */
	public static function secure_page_css() {
		$css  = self::variables_css();
		$css .= '.ceam-button{background:var(--ceam-btn-neutral-bg);color:var(--ceam-btn-neutral-text);border:var(--ceam-btn-border-width) solid var(--ceam-btn-border-color);border-radius:var(--ceam-btn-radius);box-shadow:var(--ceam-btn-shadow);font-weight:var(--ceam-btn-font-weight);min-height:var(--ceam-btn-min-height);padding:.6rem 1rem;cursor:pointer}';
		$css .= '.ceam-button--primary{background:var(--ceam-btn-primary-bg);color:var(--ceam-btn-primary-text)}';
		$css .= '.ceam-button--danger{background:var(--ceam-btn-danger-bg);color:var(--ceam-btn-danger-text)}';
		$css .= '.ceam-button:hover,.ceam-button:focus-visible{box-shadow:var(--ceam-btn-shadow-pressed);transform:var(--ceam-btn-press-transform);filter:var(--ceam-btn-press-filter)}';
		$css .= '.ceam-button:focus-visible{outline:3px solid #0b6ec2;outline-offset:2px}';
		$css .= '.ceam-button:disabled{background:var(--ceam-btn-disabled-bg);color:var(--ceam-btn-disabled-text);box-shadow:none;transform:none;cursor:wait}';
		return $css;
	}

	/**
	 * Delete every Buttons option. Because every read
	 * falls back to the registered defaults, deleting the
	 * rows is a complete reset to the agreed system.
	 *
	 * @return void
	 */
	public static function reset() {
		foreach ( array_keys( self::specs() ) as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Front end delivery (0.90.1): ceam-buttons is a
	 * registered dependency of ceam-public (see
	 * CEAM_Plugin::register_public_assets()), so
	 * WordPress prints it wherever and whenever
	 * ceam-public prints, in the head or in the footer
	 * print that follows a late shortcode enqueue, and
	 * ceam-gallery's own dependency list pulls both in.
	 * The variables ride on the ceam-public handle as an
	 * inline block, printed immediately after
	 * ceam-public.css and so after ceam-buttons.css:
	 * that order is safe because CSS variables resolve
	 * where they are used, not where they are declared,
	 * and every rule in ceam-buttons.css also carries
	 * its agreed default as a fallback. The 0.90.0
	 * delivery, a wp_print_styles timing check in this
	 * class that enqueued ceam-buttons when it caught
	 * ceam-public or ceam-gallery mid print, is removed:
	 * it missed exactly the late enqueue case the
	 * dependency now covers (proved live on the member
	 * dashboard, whose portal links rendered unstyled),
	 * and every case it did catch is one the dependency
	 * already guarantees, so keeping it would leave two
	 * mechanisms owning one delivery.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'add_variables' ), 20 );
	}

	/** Print the variables block on the public handle. */
	public static function add_variables() {
		if ( wp_style_is( 'ceam-public', 'registered' ) ) {
			wp_add_inline_style( 'ceam-public', self::variables_css() );
		}
	}
}
