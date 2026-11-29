<?php
/**
 * Public-facing component.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Public {

	/**
	 * Register public hooks.
	 *
	 * Public shortcodes will be registered as their corresponding features
	 * are implemented. Version 0.1.0 does not expose unfinished forms.
	 *
	 * @return void
	 */
	public function init() {
		// No public output is enabled in the foundation release.
	}
}
