<?php
/**
 * Character catalogue import/export and demonstration data tools.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Catalogue_Tools {
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_ceam_catalogue_export', array( $this, 'export_csv' ) );
		add_action( 'admin_post_ceam_catalogue_import', array( $this, 'import_csv' ) );
		add_action( 'admin_post_ceam_seed_demo', array( $this, 'seed_demo' ) );
	}

	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Catalogue tools', 'cosplay-event-attendees-manager' ), __( 'Catalogue tools', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-catalogue-tools', array( $this, 'render' ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$msg = isset( $_GET['ceam_tool_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_tool_message'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Character catalogue tools', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( $msg ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $this->message( $msg ) ); ?></p></div>
			<?php endif; ?>
			<?php $report = get_option( 'ceam_import_report' ); if ( $report ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( $report ); ?></p></div>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Export catalogue', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Export active and archived characters to UTF-8 CSV. Image attachment IDs are included for same-site reference, not portable image transfer.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_catalogue_export"><?php wp_nonce_field( 'ceam_catalogue_export' ); ?>
				<?php submit_button( __( 'Download catalogue CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>
			<hr>
			<h2><?php esc_html_e( 'Import catalogue', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'CSV headers: character_name, franchise, description, allocation_type, allocation_limit, is_wanted, status, image_attachment_id, search_aliases. The search_aliases column (0.88.0) is optional on import: files without it import as before and leave existing aliases untouched; where it is present it carries the character\'s search aliases, separated by | or new lines inside the quoted cell. Existing records are matched by character name and franchise. Import updates the first matching record, or creates a new one. Import does not delete or archive records.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_catalogue_import"><?php wp_nonce_field( 'ceam_catalogue_import' ); ?>
				<input type="file" name="ceam_csv" accept=".csv,text/csv" required>
				<p><label><input type="checkbox" name="ceam_update_existing" value="1" checked> <?php esc_html_e( 'Update matching existing records', 'cosplay-event-attendees-manager' ); ?></label></p>
				<?php submit_button( __( 'Import CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>
			<hr>
			<h2><?php esc_html_e( 'Demo dataset', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Create a sample open event with three attendance activities and 20 test characters from Star Wars, Marvel, DC and Pixar. The demo event and characters are labelled in their descriptions. Existing catalogue records are not changed.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_seed_demo"><?php wp_nonce_field( 'ceam_seed_demo' ); ?>
				<?php submit_button( __( 'Create demo dataset', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
			</form>
			<p class="description"><?php esc_html_e( 'Demo creation is safe to run more than once: it will not create a second demo event if the existing demo event is found. Characters are created only when an identical active character/franchise entry is not already present.', 'cosplay-event-attendees-manager' ); ?></p>
		</div>
		<?php
	}

	private function message( $key ) {
		$messages = array(
			'exported' => __( 'CSV export started.', 'cosplay-event-attendees-manager' ),
			'imported' => __( 'CSV import completed. Review the import report.', 'cosplay-event-attendees-manager' ),
			'bad_file' => CEAM_Faults::tag( 'CEAM-CHAR-029', __( 'CSV file could not be read or its headers were invalid.', 'cosplay-event-attendees-manager' ) ),
			'file_too_large' => CEAM_Faults::tag( 'CEAM-CHAR-030', __( 'The CSV file is larger than the 5 MB import limit. No records were imported.', 'cosplay-event-attendees-manager' ) ),
			'demo_created' => __( 'Demo event, three attendance slots and sample characters have been created or checked.', 'cosplay-event-attendees-manager' ),
			'demo_exists' => CEAM_Faults::tag( 'CEAM-CHAR-032', __( 'The demo event already exists. No duplicate event was created.', 'cosplay-event-attendees-manager' ) ),
		);
		return isset( $messages[ $key ] ) ? $messages[ $key ] : '';
	}

	private function access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( $nonce_action );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	public function export_csv() {
		$this->access( 'ceam_catalogue_export' );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$rows = $wpdb->get_results( "SELECT character_name,franchise,description,allocation_type,allocation_limit,is_wanted,status,image_attachment_id,search_aliases FROM {$t['characters']} ORDER BY franchise,character_name,id", ARRAY_A );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ceam-character-catalogue.csv' );
		header( 'Pragma: no-cache' );
		$out = fopen( 'php://output', 'w' );
		fputs( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'character_name','franchise','description','allocation_type','allocation_limit','is_wanted','status','image_attachment_id','search_aliases' ) );
		foreach ( $rows as $row ) {
			// 0.25.0: every cell passes the shared formula-
			// injection guard, as in the Stage 9 exports - a
			// character name starting with =, +, -, @, a tab or
			// a carriage return must not be read as a formula
			// when the file is opened in a spreadsheet.
			// 0.88.0: aliases are exported one per | so the
			// cell stays on one spreadsheet row; the importer
			// accepts | and new lines alike.
			if ( isset( $row['search_aliases'] ) ) {
				$row['search_aliases'] = implode( ' | ', CEAM_Character_Picker::alias_list( (object) $row ) );
			}
			fputcsv( $out, array_map( array( 'CEAM_Reports', 'csv_cell' ), $row ) );
		}
		fclose( $out );
		exit;
	}

	public function import_csv() {
		$this->access( 'ceam_catalogue_import' );
		if ( empty( $_FILES['ceam_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['ceam_csv']['tmp_name'] ) ) {
			$this->redirect( 'bad_file' );
		}
		// 0.27.0 (Stage 10): import ceilings - a file over 5 MB is
		// refused up front, and at most 5,000 data rows are
		// processed (rows past the cap are counted as skipped and
		// the report says so). Both importers carry the same
		// limits; they are robustness guards on an admin-only
		// tool, not security boundaries.
		if ( isset( $_FILES['ceam_csv']['size'] ) && (int) $_FILES['ceam_csv']['size'] > 5 * MB_IN_BYTES ) {
			$this->redirect( 'file_too_large' );
		}
		$file = fopen( $_FILES['ceam_csv']['tmp_name'], 'r' );
		if ( ! $file ) {
			$this->redirect( 'bad_file' );
		}
		$headers = fgetcsv( $file );
		if ( ! is_array( $headers ) ) {
			fclose( $file );
			$this->redirect( 'bad_file' );
		}
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] );
		$headers = array_map( function( $h ) { return strtolower( trim( $h ) ); }, $headers );
		$required = array( 'character_name','franchise','description','allocation_type','allocation_limit','is_wanted','status' );
		if ( array_diff( $required, $headers ) ) {
			fclose( $file );
			$this->redirect( 'bad_file' );
		}
		$update = ! empty( $_POST['ceam_update_existing'] );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$now = current_time( 'mysql' );
		$added = 0; $changed = 0; $skipped = 0;
		$rows = 0; $capped = false;
		while ( ( $data = fgetcsv( $file ) ) !== false ) {
			++$rows;
			if ( $rows > 5000 ) { $capped = true; ++$skipped; continue; }
			if ( count( $data ) !== count( $headers ) ) { ++$skipped; continue; }
			$row = array_combine( $headers, $data );
			$name = sanitize_text_field( $row['character_name'] );
			$franchise = sanitize_text_field( $row['franchise'] );
			$type = sanitize_key( $row['allocation_type'] );
			$status = sanitize_key( $row['status'] );
			$limit = absint( $row['allocation_limit'] );
			$wanted = in_array( strtolower( trim( $row['is_wanted'] ) ), array( '1','yes','true','wanted' ), true ) ? 1 : 0;
			if ( ! $name || ! in_array( $type, array( 'single','multiple','capped' ), true ) || ! in_array( $status, array( 'active','archived' ), true ) || ( 'capped' === $type && $limit < 1 ) ) { ++$skipped; continue; }
			$existing_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['characters']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND LOWER(TRIM(franchise))=LOWER(TRIM(%s)) ORDER BY id ASC LIMIT 1", $name, $franchise ) );
			if ( $existing_id && ! $update ) { ++$skipped; continue; }
			$image = isset( $row['image_attachment_id'] ) ? absint( $row['image_attachment_id'] ) : 0;
			if ( $image && ( 'attachment' !== get_post_type( $image ) || ! wp_attachment_is_image( $image ) ) ) { $image = 0; }
			$record = array(
				'character_name'=>$name,'franchise'=>$franchise,'description'=>wp_kses_post( $row['description'] ),
				'allocation_type'=>$type,'allocation_limit'=>'multiple' === $type ? 0 : ( 'single' === $type ? 1 : $limit ),
				'is_wanted'=>$wanted,'status'=>$status,'image_attachment_id'=>$image,'updated_at'=>$now,
			);
			// 0.88.0: the search aliases column is optional.
			// Only a file that carries the column touches
			// aliases at all, so an older export reimported
			// can never wipe aliases an administrator added
			// on the edit screen. | and new lines both work
			// as separators; the shared cleaner stores one
			// alias per line.
			if ( array_key_exists( 'search_aliases', $row ) ) {
				$record['search_aliases'] = CEAM_Character_Picker::clean_aliases( str_replace( '|', "\n", (string) $row['search_aliases'] ) );
			}
			// Apply the active duplicate-entry capacity rule before saving.
			if ( 'active' === $status && 'multiple' !== $type ) {
				$cap = 'single' === $type ? 1 : $limit;
				$active_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['characters']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND LOWER(TRIM(franchise))=LOWER(TRIM(%s)) AND status='active' AND id != %d", $name, $franchise, $existing_id ) );
				if ( $active_count >= $cap ) { ++$skipped; continue; }
			}
			if ( $existing_id ) {
				$wpdb->update( $t['characters'], $record, array( 'id'=>$existing_id ) );
				++$changed;
			} else {
				$record['created_at'] = $now;
				if ( false !== $wpdb->insert( $t['characters'], $record ) ) { ++$added; } else { ++$skipped; }
			}
		}
		fclose( $file );
		$report = sprintf( 'Import results: %d added, %d updated, %d skipped.', $added, $changed, $skipped );
		if ( $capped ) { $report = CEAM_Faults::tag( 'CEAM-CHAR-031', $report . ' ' . __( 'The file had more than 5,000 rows; rows past the limit were counted as skipped and not imported.', 'cosplay-event-attendees-manager' ) ); }
		update_option( 'ceam_import_report', $report, false );
		$this->redirect( 'imported' );
	}

	public function seed_demo() {
		$this->access( 'ceam_seed_demo' );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['events']} WHERE slug = %s LIMIT 1", 'ceam-demo-event' ) );
		if ( $existing ) { $this->redirect( 'demo_exists' ); }
		$characters = array(
			array('Luke Skywalker','Star Wars','Single',1),array('Leia Organa','Star Wars','Single',1),array('Darth Vader','Star Wars','Single',1),array('Han Solo','Star Wars','Single',1),array('Chewbacca','Star Wars','Single',1),
			array('Obi-Wan Kenobi','Star Wars','Capped',2),array('Ahsoka Tano','Star Wars','Single',1),
			array('Spider-Man','Marvel','Single',1),array('Iron Man','Marvel','Single',1),array('Captain America','Marvel','Single',1),array('Thor','Marvel','Single',1),array('Loki','Marvel','Capped',2),
			array('Deadpool','Marvel','Multiple',0),array('Black Widow','Marvel','Single',1),
			array('Batman','DC','Single',1),array('Superman','DC','Single',1),array('Wonder Woman','DC','Single',1),array('Harley Quinn','DC','Capped',2),
			array('Buzz Lightyear','Pixar','Multiple',0)
		);
		$now = current_time( 'mysql' );
		$day1 = ( new DateTime( 'now', wp_timezone() ) )->modify( '+14 days' );
		$day2 = clone $day1; $day2->modify( '+1 day' );
		$day3 = clone $day1; $day3->modify( '+2 days' );
		$start = $day1->format( 'Y-m-d' ); $end = $day2->format( 'Y-m-d' );
		$event = array('title'=>'Cosplay Allstars Demonstration Event','slug'=>'ceam-demo-event','description'=>'Demonstration event for test registrations only.','start_date'=>$start,'end_date'=>$end,'registration_open'=>null,'registration_close'=>null,'status'=>'open','created_by'=>get_current_user_id(),'created_at'=>$now,'updated_at'=>$now);
		if ( false === $wpdb->insert( $t['events'], $event ) ) { $this->redirect( 'bad_file' ); }
		$event_id = (int) $wpdb->insert_id;
		$slots = array(
			array('Demo Day 1','Community meetup', $day1->format('Y-m-d'),'10:00:00','12:00:00',1),
			array('Demo Day 1','Parade', $day1->format('Y-m-d'),'13:00:00','16:00:00',2),
			array('Demo Day 2','Stage and photo sessions', $day2->format('Y-m-d'),'11:00:00','15:00:00',3),
		);
		foreach($slots as $slot){
			$wpdb->insert($t['slots'],array('event_id'=>$event_id,'slot_name'=>$slot[0],'slot_date'=>$slot[2],'activity'=>$slot[1],'start_time'=>$slot[3],'end_time'=>$slot[4],'sort_order'=>$slot[5],'status'=>'active','created_at'=>$now,'updated_at'=>$now));
		}
		foreach($characters as $item){
			$found=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND LOWER(TRIM(franchise))=LOWER(TRIM(%s)) AND status='active' LIMIT 1",$item[0],$item[1]));
			if($found) continue;
			$type=strtolower($item[2]);$lim=(int)$item[3];
			$wpdb->insert($t['characters'],array('character_name'=>$item[0],'franchise'=>$item[1],'description'=>'Demo catalogue record.','image_attachment_id'=>0,'allocation_type'=>$type,'allocation_limit'=>$lim,'is_wanted'=>0,'status'=>'active','admin_notes'=>'Created by CEAM demonstration dataset.','created_at'=>$now,'updated_at'=>$now));
		}
		$this->redirect( 'demo_created' );
	}

	private function redirect( $key ) {
		wp_safe_redirect( add_query_arg( array( 'page'=>'ceam-catalogue-tools','ceam_tool_message'=>$key ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
