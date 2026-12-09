<?php
/**
 * Admin screens for a paid item: settings (product, access model, videos),
 * HTML tool upload and removal, and manual grants for offline payments.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EgyDevInfo_Paid_Content_Admin {

	const MAX_VIDEOS = 20;

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_boxes' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_egydevinfo_pc_upload_chunk', array( __CLASS__, 'ajax_upload_chunk' ) );
		add_action( 'post_edit_form_tag', array( __CLASS__, 'form_tag' ) );
		add_action( 'save_post_' . EgyDevInfo_Paid_Content_Item::POST_TYPE, array( __CLASS__, 'save_settings' ), 10, 2 );
		add_action( 'admin_post_egydevinfo_pc_upload_tool', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_egydevinfo_pc_delete_tool', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_egydevinfo_pc_manual_grant', array( __CLASS__, 'handle_manual_grant' ) );
	}

	/**
	 * Accepts a bare ID or a pasted YouTube/Vimeo link and returns the ID.
	 */
	public static function normalize_video_id( $provider, $raw ) {
		$raw = trim( (string) $raw );
		if ( 'youtube' === $provider && preg_match( '~(?:v=|youtu\.be/|embed/)([A-Za-z0-9_-]{6,20})~', $raw, $m ) ) {
			return $m[1];
		}
		if ( 'vimeo' === $provider && preg_match( '~vimeo\.com/(?:video/)?([0-9]{6,12})~', $raw, $m ) ) {
			return $m[1];
		}
		if ( 'private' === $provider ) {
			return preg_replace( '/^private:/i', '', $raw );
		}
		if ( 'hosted' === $provider ) {
			return esc_url_raw( $raw );
		}
		return $raw;
	}

	/**
	 * Parses "provider|id|title" lines. Invalid lines are dropped silently.
	 *
	 * @return array[] each array( 'provider' => ..., 'id' => ..., 'title' => ... )
	 */
	public static function parse_videos( $text ) {
		$videos = array();
		$text   = is_string( $text ) ? $text : '';
		$lines  = preg_split( '/\r\n|\r|\n/', $text );

		foreach ( $lines as $line ) {
			if ( count( $videos ) >= self::MAX_VIDEOS ) {
				break;
			}
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 2 ) {
				continue;
			}

			$provider = strtolower( $parts[0] );
			$id       = self::normalize_video_id( $provider, $parts[1] );
			if ( '' === EgyDevInfo_Paid_Content_Frontend::video_src( $provider, $id ) ) {
				continue;
			}

			$title    = isset( $parts[2] ) && '' !== $parts[2] ? sanitize_text_field( $parts[2] ) : sprintf( 'Video %d', count( $videos ) + 1 );
			$videos[] = array(
				'provider' => $provider,
				'id'       => $id,
				'title'    => $title,
			);
		}

		return $videos;
	}

	/**
	 * Clean settings from raw input. Every field has a safe fallback.
	 */
	public static function sanitize_item_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		return array(
			'product_id' => isset( $raw['product_id'] ) ? absint( $raw['product_id'] ) : 0,
			'model'      => EgyDevInfo_Paid_Content_Item::sanitize_model( isset( $raw['model'] ) ? $raw['model'] : '' ),
			'days'       => EgyDevInfo_Paid_Content_Item::sanitize_days( isset( $raw['days'] ) ? $raw['days'] : 0 ),
			'videos'     => self::parse_videos( isset( $raw['videos'] ) ? $raw['videos'] : '' ),
		);
	}

	/**
	 * The item editor form must be multipart for the tool file to be sent.
	 */
	public static function form_tag( $post ) {
		if ( $post && EgyDevInfo_Paid_Content_Item::POST_TYPE === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	public static function add_boxes() {
		$screen = EgyDevInfo_Paid_Content_Item::POST_TYPE;
		add_meta_box( 'egydevinfo_pc_settings', __( 'Paid item settings', 'egydevinfo-paid-content-access-for-woocommerce' ), array( __CLASS__, 'render_settings' ), $screen, 'normal', 'high' );
		add_meta_box( 'egydevinfo_pc_tools', __( 'HTML tools', 'egydevinfo-paid-content-access-for-woocommerce' ), array( __CLASS__, 'render_tools' ), $screen, 'normal', 'default' );
		add_meta_box( 'egydevinfo_pc_grants', __( 'Manual access', 'egydevinfo-paid-content-access-for-woocommerce' ), array( __CLASS__, 'render_grants' ), $screen, 'side', 'default' );
	}

	/**
	 * Admin script and style, on the item edit screen only. The script adds, moves and removes video rows
	 * and uploads videos in pieces; the page works without it, but rows can then only be edited.
	 */
	public static function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || EgyDevInfo_Paid_Content_Item::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'egydevinfo-paid-content-admin', plugins_url( 'assets/css/admin.css', EGYDEVINFO_PCA_MAIN ), array(), EGYDEVINFO_PCA_VERSION );
		wp_enqueue_script( 'egydevinfo-paid-content-admin', plugins_url( 'assets/js/admin.js', EGYDEVINFO_PCA_MAIN ), array(), EGYDEVINFO_PCA_VERSION, true );
		$chunk = (int) max( 262144, min( 8388608, floor( wp_max_upload_size() / 2 ) ) );
		wp_localize_script(
			'egydevinfo-paid-content-admin',
			'egydevinfoPcAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'egydevinfo_pc_upload' ),
				'chunkSize' => $chunk,
				'text'      => array(
					'uploading' => __( 'Uploading… keep this page open.', 'egydevinfo-paid-content-access-for-woocommerce' ),
					'done'      => __( 'Uploaded. Save the item to keep it.', 'egydevinfo-paid-content-access-for-woocommerce' ),
					'failed'    => __( 'Upload failed:', 'egydevinfo-paid-content-access-for-woocommerce' ),
					'cancelled' => __( 'Upload cancelled.', 'egydevinfo-paid-content-access-for-woocommerce' ),
					'cancel'    => __( 'Cancel', 'egydevinfo-paid-content-access-for-woocommerce' ),
					'badType'   => __( 'Choose an .mp4, .m4v, .webm or .ogv video.', 'egydevinfo-paid-content-access-for-woocommerce' ),
					'codes'     => array(
						'type'   => __( 'This file is not a supported video (.mp4, .m4v, .webm, .ogv).', 'egydevinfo-paid-content-access-for-woocommerce' ),
						'size'   => __( 'The file size does not match, or it is larger than 8 GB. Try again.', 'egydevinfo-paid-content-access-for-woocommerce' ),
						'disk'   => __( 'The server has no free space left for this video.', 'egydevinfo-paid-content-access-for-woocommerce' ),
						'folder' => __( 'The private videos folder could not be created. Check the folder permissions.', 'egydevinfo-paid-content-access-for-woocommerce' ),
						'write'  => __( 'The video could not be saved on the server.', 'egydevinfo-paid-content-access-for-woocommerce' ),
						'chunk'  => __( 'A piece of the upload did not arrive. Try again.', 'egydevinfo-paid-content-access-for-woocommerce' ),
						'cap'    => __( 'Your account is not allowed to upload files.', 'egydevinfo-paid-content-access-for-woocommerce' ),
						'0'      => __( 'The upload was blocked (security plugin or server rule). Check Network in the browser tools.', 'egydevinfo-paid-content-access-for-woocommerce' ),
					),
					'network'   => __( 'The connection was interrupted. Try again; the upload resumes where it stopped.', 'egydevinfo-paid-content-access-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Receives one piece of a video upload (see EgyDevInfo_Paid_Content_Stream::append_chunk()).
	 */
	public static function ajax_upload_chunk() {
		check_ajax_referer( 'egydevinfo_pc_upload', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'code' => 'cap' ), 403 );
		}

		$name   = isset( $_POST['name'] ) ? EgyDevInfo_Paid_Content_Stream::safe_name( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '';
		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$total  = isset( $_POST['total'] ) ? absint( wp_unslash( $_POST['total'] ) ) : 0;
		$error  = isset( $_FILES['chunk']['error'] ) ? (int) $_FILES['chunk']['error'] : UPLOAD_ERR_NO_FILE;
		$tmp    = isset( $_FILES['chunk']['tmp_name'] ) ? sanitize_text_field( $_FILES['chunk']['tmp_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a server-made temp path, checked with is_uploaded_file().

		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			wp_send_json_error( array( 'code' => 'chunk' ), 400 );
		}

		$result = EgyDevInfo_Paid_Content_Stream::append_chunk( $name, $offset, $total, $tmp );
		if ( ! $result['ok'] ) {
			wp_send_json_error( $result, 'offset' === $result['code'] ? 409 : 400 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Which provider a pasted link or ID belongs to.
	 */
	public static function detect_provider( $src ) {
		$src = trim( (string) $src );
		if ( 0 === stripos( $src, 'private:' ) ) {
			return 'private';
		}
		if ( preg_match( '~(?:youtube\.com|youtu\.be)~i', $src ) ) {
			return 'youtube';
		}
		if ( preg_match( '~vimeo\.com~i', $src ) ) {
			return 'vimeo';
		}
		if ( preg_match( '~^https?://~i', $src ) ) {
			return 'hosted';
		}
		return preg_match( '~^[0-9]{6,12}$~', $src ) ? 'vimeo' : 'youtube';
	}

	/**
	 * Turns the posted rows (link/ID + title) into the "provider|id|title" text that parse_videos() reads,
	 * so every video goes through the same validation as before.
	 *
	 * @param string[] $sources Links or IDs.
	 * @param string[] $titles  Names, same order.
	 * @return array array( 'text' => string, 'rows' => int ) rows = non-empty rows submitted.
	 */
	public static function rows_to_text( $sources, $titles ) {
		$lines = array();
		$rows  = 0;
		foreach ( array_values( (array) $sources ) as $i => $src ) {
			$src = trim( str_replace( array( '|', "\r", "\n" ), ' ', (string) $src ) );
			if ( '' === $src ) {
				continue;
			}
			++$rows;
			$title   = isset( $titles[ $i ] ) ? trim( str_replace( array( '|', "\r", "\n" ), ' ', (string) $titles[ $i ] ) ) : '';
			$lines[] = self::detect_provider( $src ) . '|' . $src . '|' . $title;
		}
		return array(
			'text' => implode( "\n", $lines ),
			'rows' => $rows,
		);
	}

	private static function private_files() {
		static $files = null;
		if ( null === $files ) {
			$files = EgyDevInfo_Paid_Content_Stream::list_files();
		}
		return $files;
	}

	/**
	 * Status line under the video list: where private files go, and a warning when that folder is reachable from the web.
	 */
	private static function render_private_note() {
		EgyDevInfo_Paid_Content_Stream::ensure_dir();
		$state = EgyDevInfo_Paid_Content_Stream::exposure();
		$dir   = str_replace( wp_normalize_path( untrailingslashit( ABSPATH ) ) . '/', '', wp_normalize_path( EgyDevInfo_Paid_Content_Stream::dir() ) );
		?>
		<p class="description">
			<strong><?php esc_html_e( 'Protected videos:', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></strong>
			<?php
			printf(
				/* translators: %s: folder path */
				esc_html__( 'use “Upload video” on a row (big files are sent in pieces, so the server upload limit does not matter), or put the files in %s with File Manager or SFTP and pick them from the “Private file…” list. Only customers who bought this item can play them, and nobody can open the file by its address.', 'egydevinfo-paid-content-access-for-woocommerce' ),
				'<code>' . esc_html( $dir ) . '/</code>'
			);
			?>
			<?php esc_html_e( 'Files from the Media Library, YouTube or Vimeo links are not protected this way.', 'egydevinfo-paid-content-access-for-woocommerce' ); ?>
		</p>
		<?php
		$failed = get_option( EgyDevInfo_Paid_Content_Migrate::FAILED, array() );
		if ( is_array( $failed ) && array() !== $failed ) :
			?>
			<div class="notice notice-error inline"><p>
				<?php
				printf(
					/* translators: 1: number of files, 2: old folder, 3: new folder */
					esc_html__( '%1$d file(s) could not be moved from the old folders (%2$s) to %3$s. Move them by hand, then pick them again on the items that use them.', 'egydevinfo-paid-content-access-for-woocommerce' ),
					count( $failed ),
					'<code>' . esc_html( implode( ', ', array_map( 'strval', $failed ) ) ) . '</code>',
					'<code>' . esc_html( str_replace( wp_normalize_path( untrailingslashit( ABSPATH ) ) . '/', '', wp_normalize_path( EgyDevInfo_Paid_Content_Storage::root_dir() ) ) ) . '/</code>'
				);
				?>
			</p></div>
		<?php endif; ?>
		<?php if ( 'exposed' === $state ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'Warning: the private videos folder can be opened from the web, so files in it are NOT protected. Ask your host to deny access to that folder, or move it outside the public web folder with the egydevinfo_pc_private_dir filter, before selling this content.', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></p></div>
		<?php elseif ( 'unknown' === $state ) : ?>
			<p class="description"><?php esc_html_e( 'Could not check whether the private videos folder is closed to the web. Open one of its files by address in a private window: it must NOT play.', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * One editable video row.
	 */
	private static function render_video_row( $src, $title ) {
		?>
		<div class="egydevinfo-pc-vrow">
			<span class="egydevinfo-pc-vrow__n" aria-hidden="true"></span>
			<div class="egydevinfo-pc-vrow__fields">
				<input type="text" class="widefat" name="pc_video_title[]" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Video name (shown on its tab)', 'egydevinfo-paid-content-access-for-woocommerce' ); ?>">
				<span class="egydevinfo-pc-vrow__link">
					<input type="text" class="widefat" name="pc_video_src[]" value="<?php echo esc_attr( $src ); ?>" dir="ltr" placeholder="<?php esc_attr_e( 'Paste the video link', 'egydevinfo-paid-content-access-for-woocommerce' ); ?>">
					<?php if ( self::private_files() ) : ?>
						<select class="egydevinfo-pc-private" aria-label="<?php esc_attr_e( 'Private files', 'egydevinfo-paid-content-access-for-woocommerce' ); ?>">
							<option value=""><?php esc_html_e( 'Private file…', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></option>
							<?php foreach ( self::private_files() as $file ) : ?>
								<option value="<?php echo esc_attr( $file ); ?>"><?php echo esc_html( $file ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>
					<button type="button" class="button button-primary egydevinfo-pc-upload"><?php esc_html_e( 'Upload video', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></button>
					<input type="file" class="egydevinfo-pc-file" accept=".mp4,.m4v,.webm,.ogv,video/mp4,video/webm,video/ogg" hidden>
				</span>
			</div>
			<span class="egydevinfo-pc-vrow__ctl">
				<button type="button" class="button egydevinfo-pc-up" aria-label="<?php esc_attr_e( 'Move up', 'egydevinfo-paid-content-access-for-woocommerce' ); ?>">&uarr;</button>
				<button type="button" class="button egydevinfo-pc-down" aria-label="<?php esc_attr_e( 'Move down', 'egydevinfo-paid-content-access-for-woocommerce' ); ?>">&darr;</button>
				<button type="button" class="button egydevinfo-pc-remove" aria-label="<?php esc_attr_e( 'Remove', 'egydevinfo-paid-content-access-for-woocommerce' ); ?>">&times;</button>
			</span>
		</div>
		<?php
	}

	public static function render_settings( $post ) {
		$product_id = (int) get_post_meta( $post->ID, EgyDevInfo_Paid_Content_Item::META_PRODUCT, true );
		$model      = (string) get_post_meta( $post->ID, EgyDevInfo_Paid_Content_Item::META_MODEL, true );
		$days       = (int) get_post_meta( $post->ID, EgyDevInfo_Paid_Content_Item::META_DAYS, true );
		$videos     = get_post_meta( $post->ID, EgyDevInfo_Paid_Content_Item::META_VIDEOS, true );

		$rows = array();
		if ( is_array( $videos ) ) {
			foreach ( $videos as $video ) {
				$src = $video['id'];
				if ( 'youtube' === $video['provider'] ) {
					$src = 'https://youtu.be/' . $video['id'];
				} elseif ( 'vimeo' === $video['provider'] ) {
					$src = 'https://vimeo.com/' . $video['id'];
				} elseif ( 'private' === $video['provider'] ) {
					$src = 'private:' . $video['id'];
				}
				$rows[] = array( $src, $video['title'] );
			}
		}

		$products = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		wp_nonce_field( 'egydevinfo_pc_save_item', 'egydevinfo_pc_meta_nonce' );
		self::render_notice();
		?>
		<p>
			<label for="pc_product_id"><strong><?php esc_html_e( 'WooCommerce product', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></strong></label><br>
			<select id="pc_product_id" name="pc_product_id" class="widefat">
				<option value="0"><?php esc_html_e( '— Choose a product —', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></option>
				<?php foreach ( $products as $pid ) : ?>
					<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( $product_id, (int) $pid ); ?>><?php echo esc_html( get_the_title( $pid ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="pc_access_model"><strong><?php esc_html_e( 'Access', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></strong></label><br>
			<select id="pc_access_model" name="pc_access_model">
				<option value="lifetime" <?php selected( $model, 'lifetime' ); ?>><?php esc_html_e( 'Lifetime', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></option>
				<option value="timed" <?php selected( $model, 'timed' ); ?>><?php esc_html_e( 'Timed (days)', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></option>
			</select>
			<label for="pc_duration_days"><?php esc_html_e( 'Days (timed only)', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></label>
			<input type="number" id="pc_duration_days" name="pc_duration_days" min="1" max="<?php echo esc_attr( EgyDevInfo_Paid_Content_Item::MAX_DAYS ); ?>" value="<?php echo esc_attr( $days > 0 ? $days : 30 ); ?>">
		</p>
		<div class="egydevinfo-pc-videos">
			<p><strong><?php esc_html_e( 'Videos', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></strong></p>
			<p class="description"><?php esc_html_e( 'Give each video a name and paste its link: press “Upload video” (protected), or paste a YouTube or Vimeo link.', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></p>
			<div class="egydevinfo-pc-vlist">
				<?php
				foreach ( $rows as $row ) {
					self::render_video_row( $row[0], $row[1] );
				}
				if ( ! $rows ) {
					self::render_video_row( '', '' );
				}
				?>
			</div>
			<p><button type="button" class="button button-secondary egydevinfo-pc-add"><?php esc_html_e( 'Add a video', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></button></p>
			<?php self::render_private_note(); ?>
			<template id="egydevinfo-pc-vrow-tpl">
				<?php self::render_video_row( '', '' ); ?>
			</template>
		</div>
		<?php
	}

	public static function render_tools( $post ) {
		$tools = EgyDevInfo_Paid_Content_Frontend::tools_for( $post->ID );
		self::render_notice();
		?>
		<?php if ( empty( $tools ) ) : ?>
			<p><?php esc_html_e( 'No tools uploaded yet.', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></p>
		<?php else : ?>
			<?php wp_nonce_field( 'egydevinfo_pc_tool_move', 'egydevinfo_pc_move_nonce' ); ?>
			<ol>
				<?php $last = count( $tools ) - 1; ?>
				<?php foreach ( $tools as $index => $tool ) : ?>
					<li>
						<?php echo esc_html( $tool['label'] ); ?>
						—
						<button type="submit" name="pc_tool_move" value="<?php echo esc_attr( $index ); ?>:up" class="button-link" <?php disabled( 0, $index ); ?>><?php esc_html_e( 'Up', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></button>
						<button type="submit" name="pc_tool_move" value="<?php echo esc_attr( $index ); ?>:down" class="button-link" <?php disabled( $last, $index ); ?>><?php esc_html_e( 'Down', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></button>
						—
						<a href="<?php echo esc_url( self::delete_url( $post->ID, $index ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this tool?', 'egydevinfo-paid-content-access-for-woocommerce' ) ); ?>');"><?php esc_html_e( 'Delete', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></a>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>

		<?php
		// No nested <form> here (see render_grants). The file goes up with the post save.
		wp_nonce_field( 'egydevinfo_pc_upload_tool', 'egydevinfo_pc_upload_nonce' );
		?>
		<p>
			<input type="file" name="pc_tool_file" accept=".html,text/html">
			<button type="submit" name="pc_mode" value="upload_tool" class="button button-secondary"><?php esc_html_e( 'Upload tool', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></button>
		</p>
		<p class="description"><?php esc_html_e( 'HTML files only, up to 5 MB. Files are stored in a protected folder and served only to users with access. Upload saves the item too.', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></p>
		<?php
	}

	public static function render_grants( $post ) {
		// No <form> tag here: this box sits inside the post editor's own form.
		// A nested form is ignored by browsers, and its hidden "action" field
		// would overwrite WordPress's "editpost" action, so the post is never saved.
		self::render_notice();
		wp_nonce_field( 'egydevinfo_pc_manual_grant', 'egydevinfo_pc_grant_nonce' );
		?>
		<p>
			<label for="pc_user"><?php esc_html_e( 'Customer email or user ID', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></label>
			<input type="text" id="pc_user" name="pc_user" class="widefat" autocomplete="off">
		</p>
		<p>
			<label for="pc_grant_model"><?php esc_html_e( 'Access', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></label>
			<select id="pc_grant_model" name="pc_grant_model">
				<option value="lifetime"><?php esc_html_e( 'Lifetime', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></option>
				<option value="timed"><?php esc_html_e( 'Timed (days)', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></option>
			</select>
			<input type="number" name="pc_grant_days" min="1" max="<?php echo esc_attr( EgyDevInfo_Paid_Content_Item::MAX_DAYS ); ?>" value="30">
		</p>
		<p>
			<button type="submit" name="pc_mode" value="grant" class="button button-primary"><?php esc_html_e( 'Grant', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></button>
			<button type="submit" name="pc_mode" value="revoke" class="button"><?php esc_html_e( 'Revoke', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></button>
		</p>
		<p class="description"><?php esc_html_e( 'Customers who paid in the store get access automatically. Use this only for payments made outside the store. Grant or Revoke saves the item too.', 'egydevinfo-paid-content-access-for-woocommerce' ); ?></p>
		<?php
	}

	private static function notice_messages() {
		return array(
			'saved'          => __( 'Saved.', 'egydevinfo-paid-content-access-for-woocommerce' ),
			'uploaded'       => __( 'Tool uploaded.', 'egydevinfo-paid-content-access-for-woocommerce' ),
			'deleted'        => __( 'Tool deleted.', 'egydevinfo-paid-content-access-for-woocommerce' ),
			'granted'        => __( 'Access granted.', 'egydevinfo-paid-content-access-for-woocommerce' ),
			'videos_skipped' => __( 'Some videos were not saved because their link is not valid. Use a private file, a YouTube or Vimeo link, or the link of an .mp4, .m4v, .webm or .ogv file on this site.', 'egydevinfo-paid-content-access-for-woocommerce' ),
			'revoked'        => __( 'Access removed.', 'egydevinfo-paid-content-access-for-woocommerce' ),
			'user_not_found' => __( 'No customer matches that email or ID.', 'egydevinfo-paid-content-access-for-woocommerce' ),
			'upload_failed'  => __( 'The tool was not uploaded. Check the file type and size.', 'egydevinfo-paid-content-access-for-woocommerce' ),
		);
	}

	private static function render_notice() {
		$key = isset( $_GET['pc_notice'] ) ? sanitize_key( wp_unslash( $_GET['pc_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only message key, sanitized and matched against a fixed list; nothing is saved or changed.
		if ( '' === $key ) {
			$flash = get_transient( 'egydevinfo_pc_notice_' . get_current_user_id() );
			if ( is_string( $flash ) ) {
				$key = sanitize_key( $flash );
				delete_transient( 'egydevinfo_pc_notice_' . get_current_user_id() );
			}
		}
		$map = self::notice_messages();
		if ( '' === $key || ! isset( $map[ $key ] ) ) {
			return;
		}
		$class = in_array( $key, array( 'user_not_found', 'upload_failed', 'videos_skipped' ), true ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice inline ' . esc_attr( $class ) . '"><p>' . esc_html( $map[ $key ] ) . '</p></div>';
	}

	private static function delete_url( $item_id, $index ) {
		$url = add_query_arg(
			array(
				'action' => 'egydevinfo_pc_delete_tool',
				'item_id' => (int) $item_id,
				'index'   => (int) $index,
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, 'egydevinfo_pc_delete_' . (int) $item_id . '_' . (int) $index );
	}

	private static function back_url( $item_id, $notice ) {
		return add_query_arg(
			array(
				'post'      => (int) $item_id,
				'action'    => 'edit',
				'pc_notice' => $notice,
			),
			admin_url( 'post.php' )
		);
	}

	/**
	 * Saves settings on the normal post save. Nonce and capability first.
	 */
	public static function save_settings( $post_id, $post ) {
		if ( ! isset( $_POST['egydevinfo_pc_meta_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['egydevinfo_pc_meta_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'egydevinfo_pc_save_item' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		$video_src    = isset( $_POST['pc_video_src'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['pc_video_src'] ) ) : array();
		$video_titles = isset( $_POST['pc_video_title'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['pc_video_title'] ) ) : array();
		$video_rows   = self::rows_to_text( $video_src, $video_titles );

		$clean = self::sanitize_item_settings(
			array(
				'product_id' => isset( $_POST['pc_product_id'] ) ? absint( wp_unslash( $_POST['pc_product_id'] ) ) : 0,
				'model'      => isset( $_POST['pc_access_model'] ) ? sanitize_key( wp_unslash( $_POST['pc_access_model'] ) ) : '',
				'days'       => isset( $_POST['pc_duration_days'] ) ? sanitize_text_field( wp_unslash( $_POST['pc_duration_days'] ) ) : 0,
				'videos'     => $video_rows['text'],
			)
		);

		update_post_meta( $post_id, EgyDevInfo_Paid_Content_Item::META_PRODUCT, $clean['product_id'] );
		update_post_meta( $post_id, EgyDevInfo_Paid_Content_Item::META_MODEL, $clean['model'] );
		update_post_meta( $post_id, EgyDevInfo_Paid_Content_Item::META_DAYS, $clean['days'] );
		update_post_meta( $post_id, EgyDevInfo_Paid_Content_Item::META_VIDEOS, $clean['videos'] );

		if ( $video_rows['rows'] > count( $clean['videos'] ) ) {
			self::set_flash_notice( 'videos_skipped' );
		}

		self::maybe_apply_manual_grant( $post_id );
		self::maybe_upload_tool( $post_id );
		self::maybe_move_tool( $post_id );
	}

	/**
	 * Moves one HTML tool up or down. The button sends "index:up" or "index:down".
	 */
	private static function maybe_move_tool( $item_id ) {
		if ( ! isset( $_POST['pc_tool_move'] ) ) {
			return;
		}
		$nonce = isset( $_POST['egydevinfo_pc_move_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['egydevinfo_pc_move_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'egydevinfo_pc_tool_move' ) || ! current_user_can( 'edit_post', $item_id ) ) {
			return;
		}
		$value = sanitize_text_field( wp_unslash( $_POST['pc_tool_move'] ) );
		if ( ! preg_match( '/^(\d+):(up|down)$/', $value, $m ) ) {
			return;
		}
		$from  = (int) $m[1];
		$to    = 'up' === $m[2] ? $from - 1 : $from + 1;
		$tools = EgyDevInfo_Paid_Content_Frontend::tools_for( $item_id );
		if ( ! isset( $tools[ $from ] ) || ! isset( $tools[ $to ] ) ) {
			return;
		}
		$tmp           = $tools[ $from ];
		$tools[ $from ] = $tools[ $to ];
		$tools[ $to ]   = $tmp;
		update_post_meta( $item_id, EgyDevInfo_Paid_Content_Storage::META_TOOLS, array_values( $tools ) );
	}

	/**
	 * Stores an HTML tool sent with the post save (Upload tool button).
	 */
	private static function maybe_upload_tool( $item_id ) {
		if ( ! isset( $_POST['pc_mode'] ) || 'upload_tool' !== sanitize_key( wp_unslash( $_POST['pc_mode'] ) ) ) {
			return;
		}
		$nonce = isset( $_POST['egydevinfo_pc_upload_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['egydevinfo_pc_upload_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'egydevinfo_pc_upload_tool' ) || ! current_user_can( 'edit_post', $item_id ) ) {
			return;
		}

		$raw  = isset( $_FILES['pc_tool_file'] ) && is_array( $_FILES['pc_tool_file'] ) ? $_FILES['pc_tool_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the array is only read here; every field is sanitized one by one below.
		$file = array(
			'name'     => isset( $raw['name'] ) ? sanitize_file_name( wp_unslash( $raw['name'] ) ) : '',
			'type'     => isset( $raw['type'] ) ? sanitize_text_field( wp_unslash( $raw['type'] ) ) : '',
			'tmp_name' => isset( $raw['tmp_name'] ) ? sanitize_text_field( wp_unslash( $raw['tmp_name'] ) ) : '',
			'error'    => isset( $raw['error'] ) ? absint( $raw['error'] ) : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $raw['size'] ) ? absint( $raw['size'] ) : 0,
		);

		$result = EgyDevInfo_Paid_Content_Storage::save_uploaded_tool( $item_id, $file );
		if ( is_wp_error( $result ) ) {
			self::set_flash_notice( 'upload_failed' );
			return;
		}

		$tools   = EgyDevInfo_Paid_Content_Frontend::tools_for( $item_id );
		$tools[] = $result;
		update_post_meta( $item_id, EgyDevInfo_Paid_Content_Storage::META_TOOLS, $tools );
		self::set_flash_notice( 'uploaded' );
	}

	/**
	 * Grant or revoke a manual access from the Manual access box. Runs inside the
	 * normal post save, so it needs its own nonce and capability check.
	 */
	private static function maybe_apply_manual_grant( $item_id ) {
		if ( ! isset( $_POST['pc_mode'] ) ) {
			return;
		}
		$mode = sanitize_key( wp_unslash( $_POST['pc_mode'] ) );
		if ( ! in_array( $mode, array( 'grant', 'revoke' ), true ) ) {
			return;
		}
		$nonce = isset( $_POST['egydevinfo_pc_grant_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['egydevinfo_pc_grant_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'egydevinfo_pc_manual_grant' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$who  = isset( $_POST['pc_user'] ) ? sanitize_text_field( wp_unslash( $_POST['pc_user'] ) ) : '';
		$user = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'id', absint( $who ) );
		if ( ! $user ) {
			self::set_flash_notice( 'user_not_found' );
			return;
		}

		if ( 'revoke' === $mode ) {
			EgyDevInfo_Paid_Content_Access::revoke_manual( $user->ID, $item_id );
			self::set_flash_notice( 'revoked' );
			return;
		}

		$model = isset( $_POST['pc_grant_model'] ) ? sanitize_key( wp_unslash( $_POST['pc_grant_model'] ) ) : '';
		$days  = isset( $_POST['pc_grant_days'] ) ? sanitize_text_field( wp_unslash( $_POST['pc_grant_days'] ) ) : '';
		EgyDevInfo_Paid_Content_Access::grant_manual(
			$user->ID,
			$item_id,
			EgyDevInfo_Paid_Content_Item::sanitize_model( $model ),
			EgyDevInfo_Paid_Content_Item::sanitize_days( $days )
		);
		self::set_flash_notice( 'granted' );
	}

	/**
	 * Keeps a notice for this user's next editor load, because a post save
	 * redirects to the editor and the notice must survive that redirect.
	 */
	private static function set_flash_notice( $key ) {
		set_transient( 'egydevinfo_pc_notice_' . get_current_user_id(), $key, 60 );
	}

	public static function handle_upload() {
		$item_id = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;
		check_admin_referer( 'egydevinfo_pc_upload_' . $item_id );

		if ( ! $item_id || ! current_user_can( 'edit_post', $item_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$raw  = isset( $_FILES['pc_tool_file'] ) && is_array( $_FILES['pc_tool_file'] ) ? $_FILES['pc_tool_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the array is only read here; every field is sanitized one by one below.
		$file = array(
			'name'     => isset( $raw['name'] ) ? sanitize_file_name( wp_unslash( $raw['name'] ) ) : '',
			'type'     => isset( $raw['type'] ) ? sanitize_text_field( wp_unslash( $raw['type'] ) ) : '',
			'tmp_name' => isset( $raw['tmp_name'] ) ? sanitize_text_field( wp_unslash( $raw['tmp_name'] ) ) : '',
			'error'    => isset( $raw['error'] ) ? absint( $raw['error'] ) : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $raw['size'] ) ? absint( $raw['size'] ) : 0,
		);

		$result = EgyDevInfo_Paid_Content_Storage::save_uploaded_tool( $item_id, $file );
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( self::back_url( $item_id, 'upload_failed' ) );
			exit;
		}

		$tools   = EgyDevInfo_Paid_Content_Frontend::tools_for( $item_id );
		$tools[] = $result;
		update_post_meta( $item_id, EgyDevInfo_Paid_Content_Storage::META_TOOLS, $tools );

		wp_safe_redirect( self::back_url( $item_id, 'uploaded' ) );
		exit;
	}

	public static function handle_delete() {
		$item_id = isset( $_GET['item_id'] ) ? absint( wp_unslash( $_GET['item_id'] ) ) : 0;
		$index   = isset( $_GET['index'] ) ? absint( wp_unslash( $_GET['index'] ) ) : 0;
		check_admin_referer( 'egydevinfo_pc_delete_' . $item_id . '_' . $index );

		if ( ! $item_id || ! current_user_can( 'edit_post', $item_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$tools = EgyDevInfo_Paid_Content_Frontend::tools_for( $item_id );
		if ( isset( $tools[ $index ] ) ) {
			EgyDevInfo_Paid_Content_Storage::delete_file( $tools[ $index ]['file'] );
			unset( $tools[ $index ] );
			update_post_meta( $item_id, EgyDevInfo_Paid_Content_Storage::META_TOOLS, array_values( $tools ) );
		}

		wp_safe_redirect( self::back_url( $item_id, 'deleted' ) );
		exit;
	}

	public static function handle_manual_grant() {
		check_admin_referer( 'egydevinfo_pc_manual_grant' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$item_id = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;
		$who     = isset( $_POST['pc_user'] ) ? sanitize_text_field( wp_unslash( $_POST['pc_user'] ) ) : '';
		$mode    = isset( $_POST['pc_mode'] ) ? sanitize_key( wp_unslash( $_POST['pc_mode'] ) ) : '';
		$model   = isset( $_POST['pc_grant_model'] ) ? sanitize_key( wp_unslash( $_POST['pc_grant_model'] ) ) : '';
		$days    = isset( $_POST['pc_grant_days'] ) ? sanitize_text_field( wp_unslash( $_POST['pc_grant_days'] ) ) : '';

		$user = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'id', absint( $who ) );
		if ( ! $item_id || ! $user ) {
			wp_safe_redirect( self::back_url( $item_id, 'user_not_found' ) );
			exit;
		}

		if ( 'revoke' === $mode ) {
			EgyDevInfo_Paid_Content_Access::revoke_manual( $user->ID, $item_id );
			wp_safe_redirect( self::back_url( $item_id, 'revoked' ) );
			exit;
		}

		EgyDevInfo_Paid_Content_Access::grant_manual(
			$user->ID,
			$item_id,
			EgyDevInfo_Paid_Content_Item::sanitize_model( $model ),
			EgyDevInfo_Paid_Content_Item::sanitize_days( $days )
		);
		wp_safe_redirect( self::back_url( $item_id, 'granted' ) );
		exit;
	}
}
