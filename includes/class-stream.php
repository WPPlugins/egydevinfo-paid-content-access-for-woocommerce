<?php
/**
 * Private videos (0.6.0): video files kept in a folder nobody can open by address, played only through
 * this class after checking that the visitor has bought the item.
 *
 * The folder is uploads/egydevinfo-paid-content-access-for-woocommerce/videos/ (per site on multisite; change
 * it with the egydevinfo_pc_private_dir filter). It is closed with .htaccess and an empty index, stored files get
 * a random part in their name, and the item editor warns when the folder can still be reached from the web.
 *
 * @package EgyDevInfo_Paid_Content_Access
 */

defined( 'ABSPATH' ) || exit;

class EgyDevInfo_Paid_Content_Stream {

	const QUERY = 'egydevinfo_pc_video';
	const MAX_BYTES = 8589934592; // 8 GB per file.
	const CHUNK = 524288; // 512 KB per read, so memory stays flat for multi-GB files.

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_stream' ), 20 );
	}

	/**
	 * Absolute path of the private folder, no trailing slash.
	 */
	public static function dir() {
		return untrailingslashit( (string) apply_filters( 'egydevinfo_pc_private_dir', self::default_dir() ) );
	}

	/**
	 * Default private folder, inside the plugin's uploads folder.
	 */
	public static function default_dir() {
		return EgyDevInfo_Paid_Content_Storage::root_dir() . '/videos';
	}

	/**
	 * A plain file name with a video extension: no slashes, no "..", nothing hidden.
	 */
	public static function valid_name( $name ) {
		$name = (string) $name;
		return 1 === preg_match( '/^[A-Za-z0-9][A-Za-z0-9 ._()\-]{0,150}\.(mp4|m4v|webm|ogv)$/i', $name ) && false === strpos( $name, '..' );
	}

	/**
	 * Turns any file name from the browser into one valid_name() accepts (0.7.2): Arabic or other non-Latin letters,
	 * symbols, emoji, very long names and leading dots/dashes are replaced or trimmed instead of refusing the upload.
	 * The same input always gives the same output, so every piece of one upload lands in the same file.
	 *
	 * @param string $name Name as the browser reports it.
	 * @return string Clean name, or '' when the extension is not a supported video type.
	 */
	public static function safe_name( $name ) {
		$name = trim( wp_basename( str_replace( '\\', '/', (string) $name ) ) );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'mp4', 'm4v', 'webm', 'ogv' ), true ) ) {
			return '';
		}
		$base = pathinfo( $name, PATHINFO_FILENAME );
		$base = preg_replace( '/[^A-Za-z0-9._() \-]+/u', '-', $base );
		$base = preg_replace( '/\.{2,}/', '.', (string) $base );
		$base = preg_replace( '/-{2,}/', '-', (string) $base );
		$base = trim( (string) $base, " .-_" );
		$base = substr( $base, 0, 100 );
		$base = rtrim( $base, " .-_" );
		if ( '' === $base || 1 !== preg_match( '/^[A-Za-z0-9]/', $base ) ) {
			$base = 'video-' . ( '' === $base ? substr( md5( (string) $name ), 0, 8 ) : $base );
		}
		return $base . '.' . $ext;
	}

	/**
	 * "name.mp4" becomes "name-RANDOM.mp4". The base is shortened so the result still passes valid_name().
	 */
	public static function random_name( $name ) {
		$base = rtrim( substr( pathinfo( $name, PATHINFO_FILENAME ), 0, 100 ), ' .-_' );
		$base = '' === $base ? 'video' : $base;
		return $base . '-' . EgyDevInfo_Paid_Content_Storage::random_part() . '.' . strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	}

	/**
	 * Real path of a private file, or '' when the name is invalid, the file is missing, or it resolves outside the folder.
	 */
	public static function path_for( $name ) {
		if ( ! self::valid_name( $name ) ) {
			return '';
		}
		$base = realpath( self::dir() );
		$real = realpath( self::dir() . '/' . $name );
		if ( false === $base || false === $real || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) || ! is_file( $real ) || ! is_readable( $real ) ) {
			return '';
		}
		return $real;
	}

	/**
	 * Names of the video files sitting in the folder (for the editor's picker).
	 *
	 * @return string[]
	 */
	public static function list_files() {
		$found = glob( self::dir() . '/*' );
		$names = array();
		if ( is_array( $found ) ) {
			foreach ( $found as $path ) {
				$name = basename( $path );
				if ( is_file( $path ) && self::valid_name( $name ) ) {
					$names[] = $name;
				}
			}
		}
		natcasesort( $names );
		return array_values( $names );
	}

	/**
	 * Creates the folder and closes it. Safe to call again and again.
	 */
	public static function ensure_dir() {
		$root = EgyDevInfo_Paid_Content_Storage::root_dir();
		if ( 0 === strpos( wp_normalize_path( self::dir() ), wp_normalize_path( $root ) . '/' ) && ! EgyDevInfo_Paid_Content_Storage::guard_dir( $root ) ) {
			return false;
		}
		return EgyDevInfo_Paid_Content_Storage::guard_dir( self::dir(), array( 'probe.txt' => 'egydevinfo-probe' ) );
	}

	/**
	 * Can the folder be opened from the web? Fetches the probe file once every few hours.
	 *
	 * @return string 'ok' (closed), 'exposed' (reachable: fix before selling) or 'unknown'.
	 */
	public static function exposure() {
		$cached = get_transient( 'egydevinfo_pc_probe' );
		if ( in_array( $cached, array( 'ok', 'exposed', 'unknown' ), true ) ) {
			return $cached;
		}
		$dir     = wp_normalize_path( self::dir() );
		$upload  = wp_upload_dir( null, false );
		$basedir = untrailingslashit( wp_normalize_path( $upload['basedir'] ) );
		if ( 0 !== strpos( $dir, $basedir . '/' ) || ! file_exists( self::dir() . '/probe.txt' ) ) {
			$state = 'unknown'; // A folder elsewhere (set with the filter) has no address we can test, so it is not assumed safe.
		} else {
			$res = wp_remote_get( untrailingslashit( $upload['baseurl'] ) . substr( $dir, strlen( $basedir ) ) . '/probe.txt', array( 'timeout' => 8 ) );
			if ( is_wp_error( $res ) ) {
				$state = 'unknown';
			} else {
				$state = ( 200 === (int) wp_remote_retrieve_response_code( $res ) && false !== strpos( (string) wp_remote_retrieve_body( $res ), 'egydevinfo-probe' ) ) ? 'exposed' : 'ok';
			}
		}
		set_transient( 'egydevinfo_pc_probe', $state, 'exposed' === $state ? 5 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS );
		return $state;
	}

	/**
	 * The address the player uses. It carries no file name and only works for a logged-in buyer.
	 */
	public static function url( $item_id, $index ) {
		return add_query_arg(
			array(
				self::QUERY => (int) $item_id,
				'n'         => (int) $index,
			),
			home_url( '/' )
		);
	}

	/**
	 * Works out which bytes a Range header asks for.
	 *
	 * @param string $header Raw Range header ('' when absent).
	 * @param int    $size   File size.
	 * @return array array( status, start, end ). status 200 = whole file, 206 = partial, 416 = not satisfiable.
	 */
	public static function parse_range( $header, $size ) {
		$size = (int) $size;
		$full = array( 200, 0, max( 0, $size - 1 ) );
		if ( '' === $header || $size <= 0 || 1 !== preg_match( '/^bytes=(\d*)-(\d*)$/', trim( $header ), $m ) || ( '' === $m[1] && '' === $m[2] ) ) {
			return $full; // Absent or unsupported (e.g. several ranges): send everything.
		}
		if ( '' === $m[1] ) {
			$length = (int) $m[2];
			if ( $length <= 0 ) {
				return array( 416, 0, 0 );
			}
			return array( 206, max( 0, $size - $length ), $size - 1 );
		}
		$start = (int) $m[1];
		$end   = '' === $m[2] ? $size - 1 : min( (int) $m[2], $size - 1 );
		if ( $start >= $size || $start > $end ) {
			return array( 416, 0, 0 );
		}
		return array( 206, $start, $end );
	}

	/**
	 * Is this kind of request allowed to receive the video?
	 *
	 * @param string $dest Value of the Sec-Fetch-Dest header ('' when the browser sends none).
	 * @return bool
	 */
	public static function dest_allowed( $dest ) {
		$dest = strtolower( trim( (string) $dest ) );
		if ( '' === $dest ) {
			return true; // Older browsers send nothing; refusing them would break playback.
		}
		/**
		 * Filters whether a request may receive a private video. Return true to allow everything (for example if a
		 * browser or app you support plays videos with another destination).
		 *
		 * @param bool   $allowed Default: only video/audio players.
		 * @param string $dest    Sec-Fetch-Dest value.
		 */
		return (bool) apply_filters( 'egydevinfo_pc_stream_dest_allowed', in_array( $dest, array( 'video', 'audio' ), true ), $dest );
	}

	/**
	 * Answers /?egydevinfo_pc_video=ITEM&n=INDEX. No access, no bytes.
	 */
	public static function maybe_stream() {
		if ( ! isset( $_GET[ self::QUERY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a video player cannot send a nonce; access is decided below by the logged-in buyer's purchase.
			return;
		}
		$item_id = absint( wp_unslash( $_GET[ self::QUERY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same reason: read-only request, access is checked against the buyer below.
		$index   = isset( $_GET['n'] ) ? absint( wp_unslash( $_GET['n'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same reason: a number that only picks which video of an item to send.

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- fixed name caching plugins read literally.
		}
		nocache_headers();

		if ( EgyDevInfo_Paid_Content_Item::POST_TYPE !== get_post_type( $item_id ) || ! EgyDevInfo_Paid_Content_Access::has_access( get_current_user_id(), $item_id ) ) {
			status_header( 403 );
			exit( esc_html__( 'You do not have access to this content.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		// A video player asks for the file with "Sec-Fetch-Dest: video". A download menu, "save link as" or a pasted
		// address does not, so those are refused. Old browsers that send no such header are allowed (see dest_allowed()).
		$dest = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';
		if ( ! self::dest_allowed( $dest ) ) {
			status_header( 403 );
			exit( esc_html__( 'This video can only be played on its page.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$videos = get_post_meta( $item_id, EgyDevInfo_Paid_Content_Item::META_VIDEOS, true );
		$video  = ( is_array( $videos ) && isset( $videos[ $index ] ) && is_array( $videos[ $index ] ) ) ? $videos[ $index ] : array();
		$path   = ( isset( $video['provider'], $video['id'] ) && 'private' === $video['provider'] ) ? self::path_for( $video['id'] ) : '';
		if ( '' === $path ) {
			status_header( 404 );
			exit( esc_html__( 'This video is not available.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		self::send_file( $path );
	}

	private static function send_file( $path ) {
		$size   = (int) filesize( $path );
		$ext    = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$types  = array(
			'mp4'  => 'video/mp4',
			'm4v'  => 'video/mp4',
			'webm' => 'video/webm',
			'ogv'  => 'video/ogg',
		);
		$header = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		list( $status, $start, $end ) = self::parse_range( $header, $size );

		if ( 416 === $status ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			exit;
		}

		status_header( $status );
		header( 'Content-Type: ' . ( isset( $types[ $ext ] ) ? $types[ $ext ] : 'application/octet-stream' ) );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . ( $end - $start + 1 ) );
		if ( 206 === $status ) {
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}
		header( 'Content-Disposition: inline' );
		header( 'Cache-Control: private, no-transform, max-age=0' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Accel-Buffering: no' );
		header( 'X-Robots-Tag: noindex' );

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( 'HEAD' === $method ) {
			exit;
		}

		ignore_user_abort( false );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a long video must not be cut off by the script time limit.
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a multi-GB file in chunks; WP_Filesystem cannot stream.
		if ( false === $handle ) {
			exit;
		}
		fseek( $handle, $start );
		$left = $end - $start + 1;
		while ( $left > 0 && ! feof( $handle ) && 0 === connection_aborted() ) {
			$chunk = fread( $handle, (int) min( self::CHUNK, $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see fopen above.
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$left -= strlen( $chunk );
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw video bytes.
			flush();
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen above.
		exit;
	}

	/**
	 * Adds one piece of an upload to the file being built (0.7.0). Browsers send big videos in small pieces, so
	 * the PHP upload limits never apply to the whole file. The unfinished file is NAME.part, which can never be
	 * played or listed; it becomes NAME when the last piece arrives.
	 *
	 * @param string $name   Clean file name (already through valid_name()).
	 * @param int    $offset Bytes already stored by the browser's count.
	 * @param int    $total  Size of the whole file.
	 * @param string $tmp    Path of the uploaded piece.
	 * @return array array( 'ok' => bool, 'code' => string, 'size' => int bytes stored, 'done' => bool, 'name' => final name )
	 */
	public static function append_chunk( $name, $offset, $total, $tmp ) {
		$fail = array(
			'ok'   => false,
			'code' => '',
			'size' => 0,
			'done' => false,
			'name' => '',
		);
		if ( ! self::valid_name( $name ) ) {
			$fail['code'] = 'type';
			return $fail;
		}
		if ( $total <= 0 || $total > self::MAX_BYTES || ! is_file( $tmp ) ) {
			$fail['code'] = 'size';
			return $fail;
		}
		if ( ! self::ensure_dir() ) {
			$fail['code'] = 'folder';
			return $fail;
		}

		$dir  = self::dir();
		$part = $dir . '/' . $name . '.part';
		clearstatcache( true, $part );
		$have = is_file( $part ) ? (int) filesize( $part ) : 0;
		if ( 0 === $offset ) {
			$have = 0;
		} elseif ( $offset !== $have ) {
			$fail['code'] = 'offset';
			$fail['size'] = $have; // The browser resumes from here.
			return $fail;
		}

		$piece = (int) filesize( $tmp );
		if ( $have + $piece > $total ) {
			$fail['code'] = 'size';
			return $fail;
		}
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- some hosts disable the function; false means "unknown".
		if ( false !== $free && $free < $piece + 52428800 ) {
			$fail['code'] = 'disk';
			return $fail;
		}

		$out = fopen( $part, 0 === $offset ? 'wb' : 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- appending pieces of a multi-GB upload.
		$in  = fopen( $tmp, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- see above.
		if ( false === $out || false === $in ) {
			$fail['code'] = 'write';
			return $fail;
		}
		flock( $out, LOCK_EX );
		stream_copy_to_stream( $in, $out );
		fflush( $out );
		flock( $out, LOCK_UN );
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.

		clearstatcache( true, $part );
		$size = (int) filesize( $part );
		if ( $size < $total ) {
			return array(
				'ok'   => true,
				'code' => '',
				'size' => $size,
				'done' => false,
				'name' => '',
			);
		}

		// Last piece: give the file its final name, with a random part so its name cannot be guessed.
		$final = self::random_name( $name );
		for ( $i = 0; file_exists( $dir . '/' . $final ) && $i < 5; $i++ ) {
			$final = self::random_name( $name );
		}
		if ( $size !== $total || ! rename( $part, $dir . '/' . $final ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- same private uploads folder; renames the finished upload, which can be several GB.
			$fail['code'] = 'size';
			return $fail;
		}
		return array(
			'ok'   => true,
			'code' => '',
			'size' => $size,
			'done' => true,
			'name' => $final,
		);
	}
}
