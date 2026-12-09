<?php
/**
 * One-time move of stored files (0.8.0).
 *
 * Before 0.8.0, HTML tools lived in uploads/egydevinfo-paid-content/ and private videos in
 * wp-content/egydevinfo-private-videos/. Both now live in uploads/egydevinfo-paid-content-access-for-woocommerce/
 * (tools/ and videos/), with a random part in every file name. This class moves the old files there once,
 * renames them and updates the items that point to them.
 *
 * @package EgyDevInfo_Paid_Content_Access
 */

defined( 'ABSPATH' ) || exit;

class EgyDevInfo_Paid_Content_Migrate {

	const OPTION  = 'egydevinfo_pca_storage_version';
	const FAILED  = 'egydevinfo_pca_storage_failed';
	const LOCK    = 'egydevinfo_pca_storage_lock';
	const TARGET  = 2;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_run' ) );
	}

	/**
	 * Runs the move once. Files that could not be moved are kept in the FAILED option and tried again on the next
	 * admin page load; the version is only recorded when nothing is left.
	 *
	 * @return bool True when the storage is up to date after this call.
	 */
	public static function maybe_run() {
		if ( (int) get_option( self::OPTION, 0 ) >= self::TARGET ) {
			return true;
		}
		if ( get_transient( self::LOCK ) ) {
			return false;
		}
		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );

		$failed = array_merge( self::move_tools(), self::move_videos() );

		delete_transient( self::LOCK );
		delete_transient( 'egydevinfo_pc_probe' );

		if ( array() === $failed ) {
			update_option( self::OPTION, self::TARGET, false );
			delete_option( self::FAILED );
			return true;
		}
		update_option( self::FAILED, array_values( $failed ), false );
		return false;
	}

	/**
	 * Old tools folder: uploads/egydevinfo-paid-content/.
	 */
	public static function legacy_tools_dir() {
		$upload = wp_upload_dir( null, false );
		return trailingslashit( $upload['basedir'] ) . EgyDevInfo_Paid_Content_Storage::LEGACY_DIR_NAME;
	}

	/**
	 * Old private videos folder. Only read here, to move its files out; nothing is written there any more.
	 */
	public static function legacy_videos_dir() {
		return trailingslashit( WP_CONTENT_DIR ) . 'egydevinfo-private-videos';
	}

	/**
	 * @return string[] Names of the files that could not be moved.
	 */
	private static function move_tools() {
		$old = self::legacy_tools_dir();
		if ( ! is_dir( $old ) ) {
			return array();
		}
		if ( ! EgyDevInfo_Paid_Content_Storage::ensure_dir() ) {
			return array( 'tools' );
		}

		$map    = array();
		$failed = array();
		foreach ( self::files_in( $old ) as $name ) {
			if ( ! EgyDevInfo_Paid_Content_Storage::is_valid_tool_filename( $name ) ) {
				continue;
			}
			$new = 'tool-' . EgyDevInfo_Paid_Content_Storage::slug_part( pathinfo( $name, PATHINFO_FILENAME ), 'file' ) . '-' . EgyDevInfo_Paid_Content_Storage::random_part() . '.html';
			if ( self::move( $old . '/' . $name, EgyDevInfo_Paid_Content_Storage::base_dir() . '/' . $new ) ) {
				$map[ $name ] = $new;
			} else {
				$failed[] = 'tools/' . $name;
			}
		}

		foreach ( self::item_ids() as $item_id ) {
			$tools = get_post_meta( $item_id, EgyDevInfo_Paid_Content_Storage::META_TOOLS, true );
			if ( ! is_array( $tools ) ) {
				continue;
			}
			$changed = false;
			foreach ( $tools as $i => $tool ) {
				if ( is_array( $tool ) && isset( $tool['file'] ) && isset( $map[ $tool['file'] ] ) ) {
					$tools[ $i ]['file'] = $map[ $tool['file'] ];
					$changed             = true;
				}
			}
			if ( $changed ) {
				update_post_meta( $item_id, EgyDevInfo_Paid_Content_Storage::META_TOOLS, $tools );
			}
		}

		if ( array() === $failed ) {
			self::remove_dir( $old, array( '.htaccess', 'index.php' ) );
		}
		return $failed;
	}

	/**
	 * @return string[] Names of the files that could not be moved.
	 */
	private static function move_videos() {
		$old = self::legacy_videos_dir();
		if ( ! is_dir( $old ) ) {
			return array();
		}
		// A site that chose its own folder with the egydevinfo_pc_private_dir filter keeps it; nothing is moved.
		if ( wp_normalize_path( EgyDevInfo_Paid_Content_Stream::dir() ) !== wp_normalize_path( EgyDevInfo_Paid_Content_Stream::default_dir() ) ) {
			return array();
		}
		if ( ! EgyDevInfo_Paid_Content_Stream::ensure_dir() ) {
			return array( 'videos' );
		}

		$map    = array();
		$failed = array();
		$dir    = EgyDevInfo_Paid_Content_Stream::dir();
		foreach ( self::files_in( $old ) as $name ) {
			if ( '.part' === substr( $name, -5 ) ) {
				wp_delete_file( $old . '/' . $name ); // An upload that never finished.
				continue;
			}
			if ( ! EgyDevInfo_Paid_Content_Stream::valid_name( $name ) ) {
				continue;
			}
			$new = EgyDevInfo_Paid_Content_Stream::random_name( $name );
			if ( self::move( $old . '/' . $name, $dir . '/' . $new ) ) {
				$map[ $name ] = $new;
			} else {
				$failed[] = 'videos/' . $name;
			}
		}

		foreach ( self::item_ids() as $item_id ) {
			$videos = get_post_meta( $item_id, EgyDevInfo_Paid_Content_Item::META_VIDEOS, true );
			if ( ! is_array( $videos ) ) {
				continue;
			}
			$changed = false;
			foreach ( $videos as $i => $video ) {
				if ( is_array( $video ) && isset( $video['provider'], $video['id'] ) && 'private' === $video['provider'] && isset( $map[ $video['id'] ] ) ) {
					$videos[ $i ]['id'] = $map[ $video['id'] ];
					$changed            = true;
				}
			}
			if ( $changed ) {
				update_post_meta( $item_id, EgyDevInfo_Paid_Content_Item::META_VIDEOS, $videos );
			}
		}

		if ( array() === $failed ) {
			self::remove_dir( $old, array( '.htaccess', 'index.php', 'probe.txt' ) );
		}
		return $failed;
	}

	/**
	 * @return int[] Every paid content item, whatever its status.
	 */
	private static function item_ids() {
		$ids = get_posts(
			array(
				'post_type'      => EgyDevInfo_Paid_Content_Item::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * @return string[] Plain file names (no dot files) in a folder.
	 */
	private static function files_in( $dir ) {
		$names = array();
		$found = glob( $dir . '/*' );
		foreach ( is_array( $found ) ? $found : array() as $path ) {
			if ( is_file( $path ) ) {
				$names[] = basename( $path );
			}
		}
		return $names;
	}

	/**
	 * Moves one file. A video can be several GB, so it is renamed, not read and written again.
	 */
	private static function move( $from, $to ) {
		return rename( $from, $to ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- one-time move of the plugin's own files, possibly several GB; WP_Filesystem would copy them through memory.
	}

	/**
	 * Deletes the guard files of an emptied old folder, then the folder if nothing else is left in it.
	 */
	private static function remove_dir( $dir, $guards ) {
		if ( array() !== array_diff( self::files_in( $dir ), $guards ) ) {
			return; // Something else is still in there: leave the folder alone.
		}
		foreach ( $guards as $guard ) {
			if ( file_exists( $dir . '/' . $guard ) ) {
				wp_delete_file( $dir . '/' . $guard );
			}
		}
		$fs = EgyDevInfo_Paid_Content_Storage::fs();
		if ( $fs ) {
			$fs->rmdir( $dir, false );
		}
	}
}
