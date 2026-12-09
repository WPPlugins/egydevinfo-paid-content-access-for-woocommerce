<?php
/**
 * Protected file storage for HTML tools.
 *
 * Files live in uploads/egydevinfo-paid-content-access-for-woocommerce/tools/, a folder that Apache is told
 * to deny, under random names. They are only ever served by Frontend::maybe_serve_tool(), after an access check.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EgyDevInfo_Paid_Content_Storage {

	const DIR_NAME        = 'egydevinfo-paid-content-access-for-woocommerce';
	const LEGACY_DIR_NAME = 'egydevinfo-paid-content'; // Tools folder before 0.8.0.
	const MAX_BYTES       = 5242880; // 5 MB per tool file.
	const META_TOOLS      = '_pc_tools';

	/**
	 * The plugin's own folder inside uploads (per site on multisite), no trailing slash.
	 */
	public static function root_dir() {
		$upload = wp_upload_dir( null, false );
		return trailingslashit( $upload['basedir'] ) . self::DIR_NAME;
	}

	/**
	 * Folder of the HTML tools.
	 */
	public static function base_dir() {
		return self::root_dir() . '/tools';
	}

	/**
	 * Loads WP_Filesystem (also on the front end, where wp-admin/includes is not loaded).
	 *
	 * @return WP_Filesystem_Base|false
	 */
	public static function fs() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! $wp_filesystem && ! WP_Filesystem() ) {
			return false;
		}
		return $wp_filesystem;
	}

	/**
	 * Creates a folder and closes it to the web: a deny rule for Apache and an empty index against listings.
	 * Safe to call again and again.
	 *
	 * @param string $dir   Absolute path.
	 * @param array  $extra More files to create, name => content.
	 * @return bool
	 */
	public static function guard_dir( $dir, $extra = array() ) {
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$fs = self::fs();
		if ( ! $fs ) {
			return false;
		}
		$files = array_merge(
			array(
				'.htaccess' => "# Private files: nothing here may be opened by address.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
				'index.php' => "<?php\n// Silence is golden.\n",
			),
			(array) $extra
		);
		foreach ( $files as $name => $content ) {
			$path = trailingslashit( $dir ) . $name;
			if ( ! file_exists( $path ) ) {
				$fs->put_contents( $path, $content, FS_CHMOD_FILE );
			}
		}
		return true;
	}

	/**
	 * Creates the plugin folder and the tools folder.
	 */
	public static function ensure_dir() {
		return self::guard_dir( self::root_dir() ) && self::guard_dir( self::base_dir() );
	}

	/**
	 * A random part for stored file names, so a file's address cannot be guessed.
	 */
	public static function random_part() {
		return strtolower( wp_generate_password( 16, false, false ) );
	}

	/**
	 * Lowercase a-z0-9 and dashes from any text, for the readable start of a stored name.
	 */
	public static function slug_part( $text, $fallback ) {
		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $text ) ), '-' );
		$slug = substr( $slug, 0, 60 );
		return '' === $slug ? $fallback : rtrim( $slug, '-' );
	}

	/**
	 * Only plain names like "tool-1-abcd.html" are accepted. A name that
	 * contains a path separator or "..", or that is not .html, is refused.
	 */
	public static function is_valid_tool_filename( $name ) {
		return (bool) preg_match( '/^[a-z0-9][a-z0-9._-]{0,190}\.html$/i', (string) $name );
	}

	/**
	 * Full path for a stored tool, or false. realpath() is used so a symlink
	 * or traversal can never point outside the protected folder.
	 */
	public static function resolve_tool_path( $name ) {
		if ( ! self::is_valid_tool_filename( $name ) ) {
			return false;
		}

		$dir = realpath( self::base_dir() );
		if ( false === $dir ) {
			return false;
		}

		$path = realpath( $dir . DIRECTORY_SEPARATOR . $name );
		if ( false === $path || 0 !== strpos( $path, $dir . DIRECTORY_SEPARATOR ) ) {
			return false;
		}

		return $path;
	}

	/**
	 * Stores an uploaded HTML tool in the protected folder.
	 *
	 * The file is read from PHP's upload temp file and written with WP_Filesystem under a random name. It never
	 * goes through the Media Library, and no file type is added to the site's allowed uploads (upload_mimes).
	 *
	 * @return array|WP_Error array( 'file' => basename, 'label' => string ) or error.
	 */
	public static function save_uploaded_tool( $item_id, $file_array ) {
		$error = isset( $file_array['error'] ) ? (int) $file_array['error'] : UPLOAD_ERR_NO_FILE;
		$tmp   = isset( $file_array['tmp_name'] ) ? (string) $file_array['tmp_name'] : '';
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'pc_upload_failed', __( 'The tool file was not received. Try again.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$size = isset( $file_array['size'] ) ? (int) $file_array['size'] : 0;
		if ( $size <= 0 || $size > self::MAX_BYTES ) {
			return new WP_Error( 'pc_bad_size', __( 'The tool file must be between 1 byte and 5 MB.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$name = isset( $file_array['name'] ) ? sanitize_file_name( $file_array['name'] ) : '';
		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'html', 'htm' ), true ) ) {
			return new WP_Error( 'pc_bad_type', __( 'Only .html files can be uploaded as tools.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		if ( ! self::ensure_dir() ) {
			return new WP_Error( 'pc_no_dir', __( 'The protected folder could not be created. Check uploads permissions.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$fs      = self::fs();
		$content = $fs ? $fs->get_contents( $tmp ) : false;
		if ( false === $content || '' === $content ) {
			return new WP_Error( 'pc_upload_failed', __( 'The tool file could not be read.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$file = 'tool-' . self::slug_part( pathinfo( $name, PATHINFO_FILENAME ), 'file' ) . '-' . self::random_part() . '.html';
		if ( ! self::is_valid_tool_filename( $file ) || ! $fs->put_contents( self::base_dir() . '/' . $file, $content, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'pc_upload_failed', __( 'The tool file could not be saved. Check uploads permissions.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		return array(
			'file'  => $file,
			'label' => sanitize_text_field( pathinfo( $name, PATHINFO_FILENAME ) ),
		);
	}

	public static function delete_file( $name ) {
		$path = self::resolve_tool_path( $name );
		if ( false === $path ) {
			return false;
		}
		return wp_delete_file( $path ) || ! file_exists( $path );
	}
}
