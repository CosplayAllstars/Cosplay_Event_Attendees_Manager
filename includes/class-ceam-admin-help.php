<?php
/**
 * Admin Help: the bundled admin guide and fault-code
 * register (0.53.0).
 *
 * Plain WordPress admin, administrators only, and
 * read-only: it reads docs/admin-help/admin-guide.md and
 * the register in CEAM_Faults, both bundled with the
 * plugin, and writes nothing at all. The guide is shown
 * one section at a time with the contents beside it, so
 * no screen ever renders the whole guide; the fault
 * register chapter is split one area per section for the
 * same reason, and every code also has its own page. The
 * search is an ordinary GET form - no JavaScript needed -
 * and searches the whole guide and the whole register by
 * words or by code.
 *
 * Nothing in the guide file is ever printed as markup.
 * The small Markdown renderer below escapes everything
 * first and then recognises only headings, paragraphs,
 * lists, tables, block quotes, fenced and inline code,
 * bold, italic and links to a guide anchor or an
 * http, https or mailto address. Raw HTML in the file
 * would be shown as the text it is, not run.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Admin_Help {

	/** The admin page slug. */
	const PAGE_SLUG = 'ceam-admin-help';

	/** The bundled guide, relative to the plugin folder. */
	const GUIDE_FILE = 'docs/admin-help/admin-guide.md';

	/** Results of each kind shown for one search. */
	const SEARCH_LIMIT = 50;

	/**
	 * The parsed guide, cached for the request.
	 *
	 * @var array|null 'sections' and 'anchors'.
	 */
	private static $guide = null;

	/**
	 * Register hooks.
	 *
	 * The submenu is added late so Admin Help sits at the
	 * end of the Event Attendees menu, after the screens it
	 * describes, and the assets late enough that the shared
	 * admin stylesheet is already registered.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
	}

	/**
	 * Add Admin Help to the Event Attendees menu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Admin Help', 'cosplay-event-attendees-manager' ),
			__( 'Admin Help', 'cosplay-event-attendees-manager' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Which guide section is about a CEAM admin screen.
	 *
	 * Every screen under the Event Attendees menu maps to
	 * the section that describes it, which is where the
	 * "Help for this screen" button in the shared tab bar
	 * goes. Screens the guide covers together share a
	 * section: event files, gallery and information are
	 * one section, as are history entries, the historical
	 * import and previous events. Admin Help itself maps
	 * to the navigation section, which is where Admin Help
	 * is described.
	 *
	 * @param string $page Admin page slug.
	 * @return string|null Guide section ID, or null when
	 *                     the screen is not a CEAM screen.
	 */
	public static function section_for_page( $page ) {
		$map = array(
			'ceam-dashboard'            => '13-the-overview-screen',
			'ceam-settings'             => '15-settings',
			'ceam-email-templates'      => '41-email-settings-templates-and-announcements',
			'ceam-announcements'        => '41-email-settings-templates-and-announcements',
			'ceam-mail-log'             => '42-mail-log',
			'ceam-mail-queue'           => '42-mail-log',
			'ceam-enquiries'            => '313-event-appearance-enquiries',
			'ceam-events'               => '31-creating-a-dated-event',
			'ceam-slots'                => '34-activities',
			'ceam-event-fields'         => '36-registration-questions',
			'ceam-event-files'          => '37-event-information-files-and-gallery',
			'ceam-event-gallery'        => '37-event-information-files-and-gallery',
			'ceam-event-info'           => '37-event-information-files-and-gallery',
			'ceam-slot-character-rules' => '35-activity-character-rules',
			'ceam-character-cards'      => '312-character-cards',
			'ceam-registrations'        => '310-managing-registrations',
			'ceam-members'              => '18-the-members-screen',
			'ceam-onboarding'           => '16-how-people-become-members',
			'ceam-member-finder'        => '19-member-character-finder',
			'ceam-birthdays'            => '18-the-members-screen',
			'ceam-characters'           => '21-the-character-catalogue',
			'ceam-catalogue-tools'      => '23-catalogue-tools',
			'ceam-proposals'            => '24-character-proposals',
			'ceam-groups'               => '26-groups-directory',
			'ceam-awards'               => '27-awards',
			'ceam-member-help'          => '45-member-help-faqs',
			'ceam-history'              => '44-history-previous-events-and-account-association',
			'ceam-history-import'       => '44-history-previous-events-and-account-association',
			'ceam-previous-events'      => '44-history-previous-events-and-account-association',
			'ceam-history-queries'      => '44-history-previous-events-and-account-association',
			'ceam-reports'              => '46-reports-and-exports',
			self::PAGE_SLUG             => '12-navigation-and-the-tab-bar',
		);
		return isset( $map[ $page ] ) ? $map[ $page ] : null;
	}

	/**
	 * The Admin Help address for one guide section.
	 *
	 * @param string $section_id Guide section ID.
	 * @param string $anchor     Optional heading anchor
	 *                           inside the section.
	 * @return string Admin URL, unescaped.
	 */
	public static function section_url( $section_id, $anchor = '' ) {
		$url = add_query_arg(
			array(
				'page'              => self::PAGE_SLUG,
				'ceam_help_section' => $section_id,
			),
			admin_url( 'admin.php' )
		);
		return '' === $anchor ? $url : $url . '#' . $anchor;
	}

	/**
	 * Load the fault-code link script on CEAM admin screens.
	 *
	 * CEAM screens only, administrators only, and nothing
	 * else in the WordPress admin is touched. The script
	 * turns a code in square brackets in the screen's text
	 * into a link to its register entry; without JavaScript
	 * the code is still printed, ready to copy into the
	 * Admin Help search. The shared admin stylesheet is
	 * loaded on Admin Help itself only, so no other screen
	 * gains styling it did not already load.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which screen is showing.
		if ( ! CEAM_Admin::is_ceam_admin_page( $page ) ) {
			return;
		}
		if ( self::PAGE_SLUG === $page ) {
			wp_enqueue_style( 'ceam-admin' );
		}
		$path  = CEAM_PATH . 'assets/js/ceam-admin-help.js';
		$mtime = @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the version fallback below is the point.
		wp_enqueue_script( 'ceam-admin-help', CEAM_URL . 'assets/js/ceam-admin-help.js', array(), false !== $mtime ? (string) $mtime : CEAM_VERSION, true );
		wp_localize_script(
			'ceam-admin-help',
			'ceamAdminHelp',
			array(
				'helpUrl'   => add_query_arg( array( 'page' => self::PAGE_SLUG ), admin_url( 'admin.php' ) ),
				/* translators: %s: fault code, for example CEAM-EVENT-005. */
				'codeLabel' => __( 'Look up fault code %s in Admin Help', 'cosplay-event-attendees-manager' ),
			)
		);
	}

	/**
	 * Render Admin Help.
	 *
	 * One of three views beside the contents: a fault code
	 * (ceam_help_code), search results (ceam_help_q), or
	 * one guide section (ceam_help_section, the
	 * introduction by default). All three are ordinary GET
	 * addresses, so every section and every code can be
	 * linked to, bookmarked and reached without JavaScript.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ),
				esc_html__( 'Cosplay Event Attendees Manager', 'cosplay-event-attendees-manager' ),
				array( 'response' => 403 )
			);
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: which section, code or search to show. Nothing is changed.
		$query      = isset( $_GET['ceam_help_q'] ) && is_string( $_GET['ceam_help_q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['ceam_help_q'] ) ) ) : '';
		$code       = isset( $_GET['ceam_help_code'] ) && is_string( $_GET['ceam_help_code'] ) ? strtoupper( trim( sanitize_text_field( wp_unslash( $_GET['ceam_help_code'] ) ), " \t\n\r\0\x0B[]" ) ) : '';
		$section_id = isset( $_GET['ceam_help_section'] ) && is_string( $_GET['ceam_help_section'] ) ? sanitize_key( wp_unslash( $_GET['ceam_help_section'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( mb_strlen( $query ) > 200 ) {
			$query = mb_substr( $query, 0, 200 );
		}
		$guide = self::guide();
		?>
		<div class="wrap ceam-admin-help">
			<h1><?php esc_html_e( 'Admin Help', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><?php esc_html_e( 'The administrator guide and the fault-code register bundled with this version of the plugin. Search by words from a message, or by a code such as CEAM-EVENT-005, with or without its square brackets. This screen changes nothing.', 'cosplay-event-attendees-manager' ); ?></p>
			<form class="ceam-admin-help-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" role="search">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
				<label for="ceam-help-q"><?php esc_html_e( 'Search the guide and fault codes', 'cosplay-event-attendees-manager' ); ?></label>
				<input type="search" id="ceam-help-q" name="ceam_help_q" value="<?php echo esc_attr( $query ); ?>">
				<?php submit_button( __( 'Search', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
				<?php if ( '' !== $query || '' !== $code ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => self::PAGE_SLUG ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Clear', 'cosplay-event-attendees-manager' ); ?></a>
				<?php endif; ?>
			</form>
			<?php
			if ( empty( $guide['sections'] ) ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-HELP-007', __( 'The admin guide bundled with the plugin could not be read, so Admin Help has nothing to show. Check that the plugin files are complete, in particular docs/admin-help/admin-guide.md, and reinstall the plugin if they are not. No data has been changed.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
				echo '</div>';
				return;
			}
			$current = '' === $query && '' === $code ? self::find_section( $guide, $section_id ) : null;
			?>
			<div class="ceam-admin-help-layout">
				<?php $this->render_contents( $guide, $current ); ?>
				<div class="ceam-admin-help-main">
					<?php
					if ( '' !== $code ) {
						$this->render_fault( $guide, $code );
					} elseif ( '' !== $query ) {
						$this->render_search( $guide, $query );
					} else {
						if ( '' !== $section_id && $current['id'] !== $section_id ) {
							echo '<div class="notice notice-warning inline"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-HELP-008', __( 'That guide section was not found, so the introduction is shown instead. Use the contents or the search above.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
						}
						$this->render_section( $guide, $current );
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The contents, beside whatever is being read.
	 *
	 * Chapters link to their own opening section, so the
	 * text between a chapter heading and its first section
	 * is reachable too, and nothing in the guide is left
	 * out of the contents.
	 *
	 * @param array      $guide   Parsed guide.
	 * @param array|null $current Section being read, if any.
	 * @return void
	 */
	private function render_contents( $guide, $current ) {
		echo '<nav class="ceam-admin-help-contents" aria-label="' . esc_attr__( 'Admin Help contents', 'cosplay-event-attendees-manager' ) . '">';
		echo '<h2>' . esc_html__( 'Contents', 'cosplay-event-attendees-manager' ) . '</h2>';
		$open_list = false;
		foreach ( $guide['sections'] as $section ) {
			if ( $section['is_chapter'] ) {
				if ( $open_list ) {
					echo '</ul>';
					$open_list = false;
				}
				echo '<h3>' . self::contents_link( $section, $current ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in contents_link().
				continue;
			}
			if ( ! $open_list ) {
				echo '<ul>';
				$open_list = true;
			}
			echo '<li>' . self::contents_link( $section, $current ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in contents_link().
		}
		if ( $open_list ) {
			echo '</ul>';
		}
		echo '</nav>';
	}

	/**
	 * One contents link, marked when it is the section open.
	 *
	 * @param array      $section Section.
	 * @param array|null $current Section being read, if any.
	 * @return string Escaped HTML.
	 */
	private static function contents_link( $section, $current ) {
		$is_current = null !== $current && $current['id'] === $section['id'];
		return '<a href="' . esc_url( self::section_url( $section['id'] ) ) . '"'
			. ( $is_current ? ' class="ceam-admin-help-current" aria-current="page"' : '' )
			. '>' . esc_html( $section['title'] ) . '</a>';
	}

	/**
	 * One guide section, with the sections either side.
	 *
	 * @param array $guide   Parsed guide.
	 * @param array $section Section to show.
	 * @return void
	 */
	private function render_section( $guide, $section ) {
		if ( '' !== $section['chapter'] && ! $section['is_chapter'] ) {
			echo '<p class="ceam-admin-help-chapter">' . esc_html( $section['chapter'] ) . '</p>';
		}
		echo '<h2 id="' . esc_attr( $section['id'] ) . '">' . esc_html( $section['title'] ) . '</h2>';
		echo self::render_markdown( $section['body'], $guide, $section['level'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes everything and builds only its own tags.

		$index    = $section['index'];
		$previous = isset( $guide['sections'][ $index - 1 ] ) ? $guide['sections'][ $index - 1 ] : null;
		$next     = isset( $guide['sections'][ $index + 1 ] ) ? $guide['sections'][ $index + 1 ] : null;
		if ( null === $previous && null === $next ) {
			return;
		}
		echo '<nav class="ceam-admin-help-pager" aria-label="' . esc_attr__( 'Guide sections', 'cosplay-event-attendees-manager' ) . '">';
		if ( null !== $previous ) {
			/* translators: %s: guide section title. */
			echo '<a class="button" href="' . esc_url( self::section_url( $previous['id'] ) ) . '">' . esc_html( sprintf( __( 'Previous: %s', 'cosplay-event-attendees-manager' ), $previous['title'] ) ) . '</a> ';
		}
		if ( null !== $next ) {
			/* translators: %s: guide section title. */
			echo '<a class="button" href="' . esc_url( self::section_url( $next['id'] ) ) . '">' . esc_html( sprintf( __( 'Next: %s', 'cosplay-event-attendees-manager' ), $next['title'] ) ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * One fault code from the register.
	 *
	 * @param array  $guide Parsed guide, for the register
	 *                      section the code sits in.
	 * @param string $code  Code asked for.
	 * @return void
	 */
	private function render_fault( $guide, $code ) {
		$entry = CEAM_Faults::get( $code );
		if ( null === $entry ) {
			echo '<h2>' . esc_html__( 'Fault code not found', 'cosplay-event-attendees-manager' ) . '</h2>';
			echo '<div class="notice notice-warning inline"><p>'
				/* translators: %s: fault code as typed. */
				. esc_html( CEAM_Faults::tag( 'CEAM-HELP-009', sprintf( __( 'There is no fault code %s in the register bundled with this version. Check the code against the message it came from, or search above for words from the message instead.', 'cosplay-event-attendees-manager' ), $code ) ) )
				. '</p></div>';
			if ( empty( CEAM_Faults::register() ) ) {
				echo '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-HELP-010', __( 'The fault-code register bundled with the plugin could not be read at all, which points at incomplete plugin files rather than a wrong code: check docs/admin-help/ceam-fault-codes.json.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
			}
			return;
		}
		echo '<h2>' . esc_html( $entry['code'] ) . '</h2>';
		echo '<p><strong>' . esc_html( $entry['message'] ) . '</strong></p>';
		$rows = array(
			__( 'Severity', 'cosplay-event-attendees-manager' )   => $entry['severity'],
			__( 'Who sees it', 'cosplay-event-attendees-manager' ) => $entry['audience'],
			__( 'When', 'cosplay-event-attendees-manager' )       => $entry['condition'],
			__( 'Why', 'cosplay-event-attendees-manager' )        => $entry['why'],
			__( 'How to fix', 'cosplay-event-attendees-manager' ) => $entry['fix'],
			__( 'Source', 'cosplay-event-attendees-manager' )     => $entry['source_file'],
			__( 'Status', 'cosplay-event-attendees-manager' )     => $entry['status'],
		);
		echo '<table class="widefat striped ceam-admin-help-fault"><tbody>';
		foreach ( $rows as $label => $value ) {
			if ( '' === $value ) {
				continue;
			}
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$anchor = strtolower( $entry['code'] );
		if ( isset( $guide['anchors'][ $anchor ] ) ) {
			$target = $guide['anchors'][ $anchor ];
			echo '<p><a href="' . esc_url( self::section_url( $target['section'], $target['anchor'] ) ) . '">'
				. esc_html__( 'Read this code in the guide register, with the codes around it', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
	}

	/**
	 * Search the whole guide and the whole register.
	 *
	 * Every word must be found, in any order, in a section
	 * or in a register entry; a code is one word, and its
	 * square brackets are ignored. Fault codes come first,
	 * because a code or a message is usually what was
	 * typed, then guide sections with an excerpt around the
	 * first match. The whole guide and register are always
	 * searched; only how many results are printed is
	 * bounded, and the screen says so when it bites.
	 *
	 * @param array  $guide Parsed guide.
	 * @param string $query Search as typed.
	 * @return void
	 */
	private function render_search( $guide, $query ) {
		$terms = array();
		foreach ( preg_split( '/\s+/', $query ) as $term ) {
			$term = trim( $term );
			if ( '' === $term ) {
				continue;
			}
			if ( 1 === preg_match( '/^\[?(CEAM-[A-Z]+-[0-9]{3})\]?$/i', $term, $matches ) ) {
				$term = strtoupper( $matches[1] );
			}
			$terms[] = $term;
		}
		echo '<h2>' . esc_html__( 'Search results', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( empty( $terms ) ) {
			echo '<p>' . esc_html__( 'Type some words from a message, or a fault code, and search again.', 'cosplay-event-attendees-manager' ) . '</p>';
			return;
		}

		$faults = array();
		foreach ( CEAM_Faults::register() as $entry ) {
			if ( self::matches( implode( ' ', $entry ), $terms ) ) {
				$faults[] = $entry;
			}
		}
		$sections = array();
		foreach ( $guide['sections'] as $section ) {
			if ( self::matches( $section['chapter'] . ' ' . $section['title'] . ' ' . $section['body'], $terms ) ) {
				$sections[] = $section;
			}
		}

		if ( empty( $faults ) && empty( $sections ) ) {
			echo '<p>'
				/* translators: %s: search as typed. */
				. esc_html( sprintf( __( 'Nothing in the guide or the fault-code register matches "%s". Try fewer words, or the code from the end of the message.', 'cosplay-event-attendees-manager' ), $query ) )
				. '</p>';
			return;
		}

		if ( ! empty( $faults ) ) {
			echo '<h3>' . esc_html__( 'Fault codes', 'cosplay-event-attendees-manager' ) . '</h3><ul class="ceam-admin-help-results">';
			foreach ( array_slice( $faults, 0, self::SEARCH_LIMIT ) as $entry ) {
				echo '<li><a href="' . esc_url( CEAM_Faults::url( $entry['code'] ) ) . '"><strong>' . esc_html( $entry['code'] ) . '</strong></a>'
					. ' <span class="description">' . esc_html( $entry['severity'] ) . '</span><br>'
					. self::highlight( self::excerpt( $entry['message'] . ' ' . $entry['fix'], $terms ), $terms ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- highlight() escapes every part.
			}
			echo '</ul>';
			self::more_results( count( $faults ) );
		}

		if ( ! empty( $sections ) ) {
			echo '<h3>' . esc_html__( 'Guide sections', 'cosplay-event-attendees-manager' ) . '</h3><ul class="ceam-admin-help-results">';
			foreach ( array_slice( $sections, 0, self::SEARCH_LIMIT ) as $section ) {
				echo '<li><a href="' . esc_url( self::section_url( $section['id'] ) ) . '"><strong>' . esc_html( $section['title'] ) . '</strong></a>';
				if ( '' !== $section['chapter'] && ! $section['is_chapter'] ) {
					echo ' <span class="description">' . esc_html( $section['chapter'] ) . '</span>';
				}
				echo '<br>' . self::highlight( self::excerpt( self::plain_text( $section['body'] ), $terms ), $terms ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- highlight() escapes every part.
			}
			echo '</ul>';
			self::more_results( count( $sections ) );
		}
	}

	/**
	 * Say when a search found more than is printed.
	 *
	 * @param int $total Results found.
	 * @return void
	 */
	private static function more_results( $total ) {
		if ( $total > self::SEARCH_LIMIT ) {
			echo '<p class="description">'
				/* translators: 1: results shown, 2: results found. */
				. esc_html( sprintf( __( 'Showing the first %1$d of %2$d. Add a word to narrow the search.', 'cosplay-event-attendees-manager' ), self::SEARCH_LIMIT, $total ) )
				. '</p>';
		}
	}

	/**
	 * Whether every search word appears in a text.
	 *
	 * @param string   $text  Text to search.
	 * @param string[] $terms Search words.
	 * @return bool
	 */
	private static function matches( $text, $terms ) {
		foreach ( $terms as $term ) {
			if ( false === mb_stripos( $text, $term ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A short plain-text excerpt around the first match.
	 *
	 * @param string   $text  Plain text.
	 * @param string[] $terms Search words.
	 * @return string
	 */
	private static function excerpt( $text, $terms ) {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( mb_strlen( $text ) <= 280 ) {
			return $text;
		}
		$first = null;
		foreach ( $terms as $term ) {
			$position = mb_stripos( $text, $term );
			if ( false !== $position && ( null === $first || $position < $first ) ) {
				$first = $position;
			}
		}
		$start = null === $first ? 0 : max( 0, $first - 90 );
		$cut   = mb_substr( $text, $start, 280 );
		return ( $start > 0 ? '... ' : '' ) . trim( $cut ) . ( $start + 280 < mb_strlen( $text ) ? ' ...' : '' );
	}

	/**
	 * Escape an excerpt, marking the words searched for.
	 *
	 * The text is split before anything is escaped and
	 * every part is escaped on its own, so a search word
	 * can never break out of the text or into the markup.
	 *
	 * @param string   $text  Plain text.
	 * @param string[] $terms Search words.
	 * @return string Escaped HTML.
	 */
	private static function highlight( $text, $terms ) {
		$quoted = array();
		foreach ( $terms as $term ) {
			$quoted[] = preg_quote( $term, '/' );
		}
		usort(
			$quoted,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$pattern = '/(' . implode( '|', $quoted ) . ')/i';
		$html    = '';
		foreach ( preg_split( $pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
			$html .= 1 === preg_match( '/^' . substr( $pattern, 1, -2 ) . '$/i', $part )
				? '<mark>' . esc_html( $part ) . '</mark>'
				: esc_html( $part );
		}
		return $html;
	}

	/**
	 * Guide Markdown as the plain text a search excerpt wants.
	 *
	 * @param string $markdown Guide text.
	 * @return string
	 */
	private static function plain_text( $markdown ) {
		$text = preg_replace( '/\[([^\]]+)\]\([^)\s]+\)/', '$1', $markdown );
		$text = preg_replace( '/^#{1,6}\s+/m', '', $text );
		$text = str_replace( array( '**', '`', '|', '>' ), ' ', $text );
		return trim( preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * One section by ID, or the introduction.
	 *
	 * @param array  $guide      Parsed guide.
	 * @param string $section_id Section asked for.
	 * @return array
	 */
	private static function find_section( $guide, $section_id ) {
		foreach ( $guide['sections'] as $section ) {
			if ( $section['id'] === $section_id ) {
				return $section;
			}
		}
		return $guide['sections'][0];
	}

	/**
	 * The bundled guide, parsed into sections and anchors.
	 *
	 * A section is the introduction, a chapter opening, a
	 * numbered section, or - inside the fault register,
	 * which would otherwise be one enormous screen - one
	 * register area. Section IDs are the guide's own heading
	 * anchors, so a link in the guide and a link to Admin
	 * Help name the same thing, and every heading, section
	 * or not, is recorded as an anchor in the section that
	 * holds it. A fault heading is recorded under its code
	 * as well. Read once per request; an unreadable file is
	 * an empty guide, which the screen says plainly.
	 *
	 * @return array 'sections' in guide order and 'anchors'
	 *               as anchor => section and anchor.
	 */
	private static function guide() {
		if ( null !== self::$guide ) {
			return self::$guide;
		}
		self::$guide = array(
			'sections' => array(),
			'anchors'  => array(),
		);
		$path = CEAM_PATH . self::GUIDE_FILE;
		if ( ! is_readable( $path ) ) {
			return self::$guide;
		}
		$lines = preg_split( '/\r\n|\r|\n/', (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file bundled with the plugin, not a remote address.

		$sections    = array();
		$anchors     = array();
		$chapter     = '';
		$in_register = false;
		$in_code     = false;
		$seen_title  = false;

		$start = function ( $id, $title, $level, $is_chapter ) use ( &$sections, &$anchors, &$chapter ) {
			$sections[] = array(
				'id'         => $id,
				'title'      => $title,
				'level'      => $level,
				'chapter'    => $chapter,
				'is_chapter' => $is_chapter,
				'index'      => count( $sections ),
				'body'       => '',
			);
			$anchors[ $id ] = array(
				'section' => $id,
				'anchor'  => $id,
			);
		};

		foreach ( $lines as $line ) {
			if ( 1 === preg_match( '/^```/', $line ) ) {
				$in_code = ! $in_code;
			} elseif ( ! $in_code && 1 === preg_match( '/^(#{1,6})\s+(.+?)\s*$/', $line, $matches ) ) {
				$level = strlen( $matches[1] );
				$title = $matches[2];
				$id    = self::anchor( $title );
				if ( 1 === $level && ! $seen_title ) {
					// The guide's own title: what follows it,
					// up to the contents, is the introduction.
					$seen_title = true;
					$start( 'introduction', __( 'Introduction', 'cosplay-event-attendees-manager' ), 1, false );
					$anchors[ $id ] = array(
						'section' => 'introduction',
						'anchor'  => 'introduction',
					);
					continue;
				}
				if ( 1 === $level ) {
					$chapter     = $title;
					$in_register = false;
					$start( $id, $title, 1, true );
					continue;
				}
				if ( 2 === $level ) {
					$in_register = 'the-register' === $id;
					$start( $id, $title, 2, false );
					continue;
				}
				if ( 3 === $level && $in_register ) {
					$start( $id, $title, 3, false );
					continue;
				}
				if ( ! empty( $sections ) ) {
					$owner          = $sections[ count( $sections ) - 1 ]['id'];
					$anchors[ $id ] = array(
						'section' => $owner,
						'anchor'  => $id,
					);
					if ( 1 === preg_match( '/^(CEAM-[A-Z]+-[0-9]{3})\b/', $title, $code ) ) {
						$anchors[ strtolower( $code[1] ) ] = array(
							'section' => $owner,
							'anchor'  => strtolower( $code[1] ),
						);
					}
				}
			}
			if ( ! empty( $sections ) ) {
				$sections[ count( $sections ) - 1 ]['body'] .= $line . "\n";
			}
		}

		self::$guide = array(
			'sections' => $sections,
			'anchors'  => $anchors,
		);
		return self::$guide;
	}

	/**
	 * A heading's anchor, as the guide's own links spell it.
	 *
	 * @param string $title Heading text.
	 * @return string
	 */
	private static function anchor( $title ) {
		$anchor = strtolower( trim( $title ) );
		$anchor = preg_replace( '/[^a-z0-9 _-]/', '', $anchor );
		return str_replace( ' ', '-', $anchor );
	}

	/**
	 * Render one section's Markdown, safely and bounded.
	 *
	 * Headings, paragraphs, lists, tables, block quotes and
	 * fenced code; anything else is a paragraph of escaped
	 * text. Heading levels are shifted so the section title
	 * is the screen's h2 and what is under it follows in
	 * order, which is what keeps a register area's fault
	 * codes one level below the area, not two.
	 *
	 * @param string $markdown Section body.
	 * @param array  $guide    Parsed guide, for links.
	 * @param int    $level    The section heading's own level.
	 * @return string Escaped HTML.
	 */
	private static function render_markdown( $markdown, $guide, $level ) {
		$lines = preg_split( '/\r\n|\r|\n/', $markdown );
		$html  = '';
		$count = count( $lines );
		$i     = 0;
		while ( $i < $count ) {
			$line = $lines[ $i ];
			if ( '' === trim( $line ) ) {
				$i++;
				continue;
			}
			if ( 1 === preg_match( '/^```/', $line ) ) {
				$code = array();
				$i++;
				while ( $i < $count && 1 !== preg_match( '/^```/', $lines[ $i ] ) ) {
					$code[] = $lines[ $i ];
					$i++;
				}
				$i++;
				$html .= '<pre><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
				continue;
			}
			if ( 1 === preg_match( '/^(#{1,6})\s+(.+?)\s*$/', $line, $matches ) ) {
				$shown = max( 3, min( 6, strlen( $matches[1] ) - $level + 2 ) );
				$title = $matches[2];
				if ( 1 === preg_match( '/^(CEAM-[A-Z]+-[0-9]{3})\b/', $title, $code ) ) {
					$html .= '<span id="' . esc_attr( strtolower( $code[1] ) ) . '"></span>';
				}
				$html .= '<h' . $shown . ' id="' . esc_attr( self::anchor( $title ) ) . '">' . self::render_inline( $title, $guide ) . '</h' . $shown . '>';
				$i++;
				continue;
			}
			if ( self::is_table_start( $lines, $i ) ) {
				$header = self::table_cells( $line );
				$i     += 2;
				$rows   = array();
				while ( $i < $count && 1 === preg_match( '/^\s*\|/', $lines[ $i ] ) && '' !== trim( $lines[ $i ] ) ) {
					$rows[] = self::table_cells( $lines[ $i ] );
					$i++;
				}
				$html .= '<div class="ceam-admin-help-table" tabindex="0"><table class="widefat striped"><thead><tr>';
				foreach ( $header as $cell ) {
					$html .= '<th scope="col">' . self::render_inline( $cell, $guide ) . '</th>';
				}
				$html .= '</tr></thead><tbody>';
				foreach ( $rows as $row ) {
					$html .= '<tr>';
					for ( $cell_index = 0; $cell_index < count( $header ); $cell_index++ ) {
						$html .= '<td>' . self::render_inline( isset( $row[ $cell_index ] ) ? $row[ $cell_index ] : '', $guide ) . '</td>';
					}
					$html .= '</tr>';
				}
				$html .= '</tbody></table></div>';
				continue;
			}
			if ( 1 === preg_match( '/^\s*>\s?/', $line ) ) {
				$quoted = array();
				while ( $i < $count && 1 === preg_match( '/^\s*>\s?(.*)$/', $lines[ $i ], $matches ) ) {
					$quoted[] = $matches[1];
					$i++;
				}
				$html .= '<blockquote><p>' . self::render_inline( implode( ' ', $quoted ), $guide ) . '</p></blockquote>';
				continue;
			}
			if ( null !== self::list_item( $line ) ) {
				$items = array();
				while ( $i < $count && null !== self::list_item( $lines[ $i ] ) ) {
					$items[] = self::list_item( $lines[ $i ] );
					$i++;
				}
				$html .= self::render_list( $items, $guide );
				continue;
			}
			$paragraph = array( trim( $line ) );
			$i++;
			while (
				$i < $count
				&& '' !== trim( $lines[ $i ] )
				&& 1 !== preg_match( '/^(#{1,6}\s|```|\s*>)/', $lines[ $i ] )
				&& null === self::list_item( $lines[ $i ] )
				&& ! self::is_table_start( $lines, $i )
			) {
				$paragraph[] = trim( $lines[ $i ] );
				$i++;
			}
			$html .= '<p>' . self::render_inline( implode( ' ', $paragraph ), $guide ) . '</p>';
		}
		return $html;
	}

	/**
	 * Whether a line opens a table: a row, then its rule.
	 *
	 * @param string[] $lines Section lines.
	 * @param int      $i     Line being looked at.
	 * @return bool
	 */
	private static function is_table_start( $lines, $i ) {
		return isset( $lines[ $i + 1 ] )
			&& 1 === preg_match( '/^\s*\|.*\|\s*$/', $lines[ $i ] )
			&& 1 === preg_match( '/^\s*\|?[\s:|-]+\|?\s*$/', $lines[ $i + 1 ] )
			&& false !== strpos( $lines[ $i + 1 ], '-' );
	}

	/**
	 * One table row's cells.
	 *
	 * @param string $line Table row.
	 * @return string[]
	 */
	private static function table_cells( $line ) {
		$line = trim( $line );
		$line = trim( $line, '|' );
		return array_map( 'trim', explode( '|', $line ) );
	}

	/**
	 * One list line, or null when the line is not one.
	 *
	 * @param string $line Section line.
	 * @return array|null 'indent', 'ordered' and 'text'.
	 */
	private static function list_item( $line ) {
		if ( 1 !== preg_match( '/^(\s*)(?:(-)|[0-9]+\.)\s+(.*)$/', $line, $matches ) ) {
			return null;
		}
		return array(
			'indent'  => strlen( $matches[1] ),
			'ordered' => '' === $matches[2],
			'text'    => trim( $matches[3] ),
		);
	}

	/**
	 * Render a run of list lines, nesting by indentation.
	 *
	 * @param array[] $items List lines.
	 * @param array   $guide Parsed guide, for links.
	 * @return string Escaped HTML.
	 */
	private static function render_list( $items, $guide ) {
		$html = '';
		$i    = 0;
		while ( $i < count( $items ) ) {
			$html .= self::render_list_level( $items, $i, $items[ $i ]['indent'], $guide );
		}
		return $html;
	}

	/**
	 * One list at one indentation, and what nests under it.
	 *
	 * @param array[] $items  List lines.
	 * @param int     $i      Line reached, moved on as lines
	 *                        are used.
	 * @param int     $indent This list's indentation.
	 * @param array   $guide  Parsed guide, for links.
	 * @return string Escaped HTML.
	 */
	private static function render_list_level( $items, &$i, $indent, $guide ) {
		$ordered = $items[ $i ]['ordered'];
		$html    = $ordered ? '<ol>' : '<ul>';
		while ( $i < count( $items ) && $items[ $i ]['indent'] === $indent && $items[ $i ]['ordered'] === $ordered ) {
			$html .= '<li>' . self::render_inline( $items[ $i ]['text'], $guide );
			$i++;
			while ( $i < count( $items ) && $items[ $i ]['indent'] > $indent ) {
				$html .= self::render_list_level( $items, $i, $items[ $i ]['indent'], $guide );
			}
			$html .= '</li>';
		}
		return $html . ( $ordered ? '</ol>' : '</ul>' );
	}

	/**
	 * Render the inside of a paragraph, cell or heading.
	 *
	 * Inline code, links, bold and italic, and nothing else:
	 * the text is split on those four shapes and every part
	 * is escaped, so markup in the guide file is shown as
	 * text. A link goes only to a heading anchor the guide
	 * really has - resolved to the Admin Help section that
	 * holds it - or to an http, https or mailto address;
	 * anything else keeps its words and loses its address.
	 *
	 * @param string $text  Guide text.
	 * @param array  $guide Parsed guide, for links.
	 * @return string Escaped HTML.
	 */
	private static function render_inline( $text, $guide ) {
		$html = '';
		$parts = preg_split( '/(`[^`]+`|\[[^\]]+\]\([^)\s]+\)|\*\*[^*]+\*\*|\*[^*]+\*)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( 1 === preg_match( '/^`([^`]+)`$/', $part, $matches ) ) {
				$html .= '<code>' . esc_html( $matches[1] ) . '</code>';
			} elseif ( 1 === preg_match( '/^\[([^\]]+)\]\(([^)\s]+)\)$/', $part, $matches ) ) {
				$html .= self::render_link( $matches[1], $matches[2], $guide );
			} elseif ( 1 === preg_match( '/^\*\*([^*]+)\*\*$/', $part, $matches ) ) {
				$html .= '<strong>' . self::render_inline( $matches[1], $guide ) . '</strong>';
			} elseif ( 1 === preg_match( '/^\*([^*]+)\*$/', $part, $matches ) ) {
				$html .= '<em>' . self::render_inline( $matches[1], $guide ) . '</em>';
			} else {
				$html .= esc_html( $part );
			}
		}
		return $html;
	}

	/**
	 * One guide link, when its address is one we will print.
	 *
	 * @param string $text    Link words.
	 * @param string $address Address as written.
	 * @param array  $guide   Parsed guide.
	 * @return string Escaped HTML.
	 */
	private static function render_link( $text, $address, $guide ) {
		$words = self::render_inline( $text, $guide );
		if ( 1 === preg_match( '/^#([a-z0-9-]+)$/', $address, $matches ) ) {
			if ( ! isset( $guide['anchors'][ $matches[1] ] ) ) {
				return $words;
			}
			$target = $guide['anchors'][ $matches[1] ];
			return '<a href="' . esc_url( self::section_url( $target['section'], $target['anchor'] ) ) . '">' . $words . '</a>';
		}
		if ( 1 === preg_match( '/^(https?|mailto):/i', $address ) ) {
			$url = esc_url( $address );
			return '' === $url ? $words : '<a href="' . $url . '">' . $words . '</a>';
		}
		return $words;
	}
}
