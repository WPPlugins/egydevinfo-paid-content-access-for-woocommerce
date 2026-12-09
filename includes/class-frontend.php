<?php
/**
 * Front end: the paid item page, the "My paid content" account tab, and the
 * protected tool endpoint.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EgyDevInfo_Paid_Content_Frontend {

	const ENDPOINT    = 'paid-content';
	const QUERY_TOOL  = 'egydevinfo_pc_tool';
	const QUERY_INDEX = 'egydevinfo_pc_index';
	const TEXT_DOMAIN = 'egydevinfo-paid-content-access-for-woocommerce';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_endpoints' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_tool' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_login' ) );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
		add_shortcode( 'egydevinfo_pc_access_link', array( __CLASS__, 'access_link_shortcode' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'account_menu' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'account_page' ) );
	}

	public static function add_endpoints() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_TOOL;
		$vars[] = self::QUERY_INDEX;
		return $vars;
	}

	/**
	 * Tools for an item, keeping only entries with a valid stored file name.
	 *
	 * @return array[] each array( 'label' => string, 'file' => string )
	 */
	public static function tools_for( $item_id ) {
		$raw   = get_post_meta( (int) $item_id, EgyDevInfo_Paid_Content_Storage::META_TOOLS, true );
		$tools = array();

		if ( ! is_array( $raw ) ) {
			return $tools;
		}

		foreach ( $raw as $tool ) {
			if ( ! is_array( $tool ) || empty( $tool['file'] ) ) {
				continue;
			}
			if ( ! EgyDevInfo_Paid_Content_Storage::is_valid_tool_filename( $tool['file'] ) ) {
				continue;
			}
			$tools[] = array(
				'label' => isset( $tool['label'] ) ? (string) $tool['label'] : '',
				'file'  => (string) $tool['file'],
			);
		}

		return $tools;
	}

	/**
	 * Path of a tool file the user may open, or false. Checks, in order:
	 * the item is published, the user has access, the index exists, and the
	 * file resolves inside the protected folder.
	 */
	public static function tool_path_for( $user_id, $item_id, $index, $now = null ) {
		$item_id = (int) $item_id;

		if ( 'publish' !== get_post_status( $item_id ) ) {
			return false;
		}
		if ( ! EgyDevInfo_Paid_Content_Access::has_access( $user_id, $item_id, $now ) ) {
			return false;
		}

		$tools = self::tools_for( $item_id );
		$index = (int) $index;
		if ( ! isset( $tools[ $index ] ) ) {
			return false;
		}

		return EgyDevInfo_Paid_Content_Storage::resolve_tool_path( $tools[ $index ]['file'] );
	}

	public static function tool_url( $item_id, $index ) {
		return add_query_arg(
			array(
				self::QUERY_TOOL  => (int) $item_id,
				self::QUERY_INDEX => (int) $index,
			),
			home_url( '/' )
		);
	}

	/**
	 * Serves a tool file only to users with access. Runs on template_redirect,
	 * before any theme output.
	 */
	/** Result of the last on-page login attempt (this request only). */
	private static $login_failed = false;
	private static $login_user   = '';

	public static function login_state() {
		return array(
			'failed' => self::$login_failed,
			'user'   => self::$login_user,
		);
	}

	/**
	 * On-page login (0.3.3): the form on a locked item page posts back here, so visitors never see
	 * WordPress's own login screen. Success reloads the item page; failure keeps the visitor on it
	 * with a message. The page carries a nonce, so it is never cached.
	 */
	public static function maybe_login() {
		if ( is_user_logged_in() || ! is_singular( EgyDevInfo_Paid_Content_Item::POST_TYPE ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- fixed name caching plugins read literally.
		}
		nocache_headers();

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method || empty( $_POST['egydevinfo_pc_login'] ) ) {
			return;
		}

		$nonce = isset( $_POST['egydevinfo_pc_login_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['egydevinfo_pc_login_nonce'] ) ) : '';
		$login = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
		$pass  = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password must reach wp_signon unaltered.

		self::$login_user = $login;
		if ( ! wp_verify_nonce( $nonce, 'egydevinfo_pc_login' ) || '' === $login || '' === $pass ) {
			self::$login_failed = true;
			return;
		}

		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $pass,
				'remember'      => ! empty( $_POST['rememberme'] ),
			),
			is_ssl()
		);
		if ( is_wp_error( $user ) ) {
			self::$login_failed = true;
			return;
		}

		wp_safe_redirect( get_permalink( get_queried_object_id() ) );
		exit;
	}

	public static function maybe_serve_tool() {
		$raw_item = get_query_var( self::QUERY_TOOL );
		if ( '' === (string) $raw_item ) {
			return;
		}

		// Never let a cache store a per-user response.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- fixed name caching plugins read literally.
		}
		nocache_headers();

		$item_id = absint( $raw_item );
		$index   = absint( get_query_var( self::QUERY_INDEX ) );
		$user_id = get_current_user_id();

		if ( ! EgyDevInfo_Paid_Content_Access::has_access( $user_id, $item_id ) ) {
			if ( 0 === $user_id ) {
				wp_safe_redirect( get_permalink( $item_id ) ); // The item page has the on-page login form.
				exit;
			}
			status_header( 403 );
			exit( esc_html__( 'You do not have access to this content.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		$path = self::tool_path_for( $user_id, $item_id, $index );
		if ( false === $path ) {
			status_header( 404 );
			exit( esc_html__( 'This tool is not available.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		// WP_Filesystem() lives in wp-admin/includes and is not loaded on the front
		// end, so calling it here was a fatal error. $path is already validated by
		// resolve_tool_path() (realpath inside the protected folder), so a plain read is enough.
		$html = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file inside the protected folder.
		if ( false === $html ) {
			status_header( 500 );
			exit( esc_html__( 'The tool could not be read.', 'egydevinfo-paid-content-access-for-woocommerce' ) );
		}

		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( "Content-Security-Policy: frame-ancestors 'self'" );
		header( 'Cache-Control: private, no-store' );

		// The file is the admin's own uploaded HTML tool, served as-is.
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw HTML tool, access already checked.
		exit;
	}

	/**
	 * Embed URL for a validated video, or '' when the provider or ID is unknown.
	 */
	public static function video_embed_url( $provider, $id ) {
		if ( 'youtube' === $provider && preg_match( '/^[A-Za-z0-9_-]{6,20}$/', $id ) ) {
			return 'https://www.youtube-nocookie.com/embed/' . $id;
		}
		if ( 'vimeo' === $provider && preg_match( '/^[0-9]{6,12}$/', $id ) ) {
			return 'https://player.vimeo.com/video/' . $id;
		}
		return '';
	}

	/**
	 * Playable source for a video line: YouTube/Vimeo embed URL, or a validated
	 * self-hosted file URL. '' when the line is not usable.
	 */
	/**
	 * Player for a video file: the <video> with its own controls (works without JavaScript) plus the cover
	 * button that tabs.js reveals (picture and a big play button).
	 */
	private static function file_player( $src, $title, $poster ) {
		$html = '<video src="' . esc_url( $src ) . '" controls preload="none" playsinline controlslist="nodownload noplaybackrate" disablepictureinpicture disableremoteplayback title="' . esc_attr( $title ) . '"'
			. ( '' !== $poster ? ' poster="' . esc_url( $poster ) . '"' : '' ) . '></video>';

		$label = sprintf(
			/* translators: %s: video title */
			__( 'Play: %s', 'egydevinfo-paid-content-access-for-woocommerce' ),
			$title
		);
		$html .= '<button type="button" class="egydevinfo-pc-cover" hidden aria-label="' . esc_attr( $label ) . '">';
		if ( '' !== $poster ) {
			$html .= '<img class="egydevinfo-pc-cover__img" src="' . esc_url( $poster ) . '" alt="" loading="lazy" decoding="async">';
		}
		$html .= '<span class="egydevinfo-pc-cover__play" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" focusable="false"><path fill="currentColor" d="M8 5.2v13.6a1 1 0 0 0 1.5.86l11-6.8a1 1 0 0 0 0-1.72l-11-6.8A1 1 0 0 0 8 5.2z"/></svg></span></button>';
		return $html;
	}

	/**
	 * Picture shown on a hosted video before it plays (0.5.0): the item's featured image, or whatever a theme
	 * returns from the filter. Empty string = no picture, and the big play button sits on a plain panel.
	 */
	public static function video_poster( $item_id ) {
		$url = has_post_thumbnail( $item_id ) ? (string) get_the_post_thumbnail_url( $item_id, 'large' ) : '';
		/**
		 * Filters the picture shown before a hosted video plays.
		 *
		 * @param string $url     Image URL ('' for none).
		 * @param int    $item_id Paid item ID.
		 */
		return (string) apply_filters( 'egydevinfo_pc_video_poster', $url, (int) $item_id );
	}

	public static function video_src( $provider, $id ) {
		if ( 'private' === $provider ) {
			// Only a well-formed file name is accepted; the real address is built per request by the stream class.
			return EgyDevInfo_Paid_Content_Stream::valid_name( $id ) ? 'private:' . $id : '';
		}
		if ( 'hosted' === $provider ) {
			return self::hosted_video_url( $id );
		}
		return self::video_embed_url( $provider, $id );
	}

	/**
	 * A self-hosted video must be an http(s) file on this site with a video extension.
	 * Other hosts are refused so the field cannot point the player at third-party files.
	 */
	public static function hosted_video_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url() );
		if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || empty( $parts['path'] ) || empty( $home['host'] ) ) {
			return '';
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || strtolower( $parts['host'] ) !== strtolower( $home['host'] ) ) {
			return '';
		}
		$ext = strtolower( pathinfo( $parts['path'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'mp4', 'm4v', 'webm', 'ogv' ), true ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * What a visitor without access sees about the item: the featured image (poster) and the excerpt.
	 * A theme or another plugin can replace it with the egydevinfo_pc_locked_intro filter (HTML, escape it yourself).
	 *
	 * @param int $item_id Paid item ID.
	 * @return string HTML
	 */
	public static function locked_intro( $item_id ) {
		$item_id = (int) $item_id;
		$html    = '';
		$poster  = has_post_thumbnail( $item_id ) ? get_the_post_thumbnail( $item_id, 'large', array( 'class' => 'egydevinfo-pc-locked__poster-img' ) ) : '';
		$excerpt = has_excerpt( $item_id ) ? get_the_excerpt( $item_id ) : '';
		if ( '' !== $poster || '' !== $excerpt ) {
			$html = '<div class="egydevinfo-pc-locked__intro">'
				. ( '' !== $poster ? '<div class="egydevinfo-pc-locked__poster">' . $poster . '</div>' : '' )
				. ( '' !== $excerpt ? '<div class="egydevinfo-pc-locked__text">' . wpautop( esc_html( $excerpt ) ) . '</div>' : '' )
				. '</div>';
		}
		/**
		 * Filters the "what is this" block shown to visitors without access.
		 *
		 * @param string $html    Default block (may be empty).
		 * @param int    $item_id Paid item ID.
		 */
		return (string) apply_filters( 'egydevinfo_pc_locked_intro', $html, $item_id );
	}

	/**
	 * HTML shown on the item page. Videos and tools are only added for users
	 * with access; everyone else gets a login or product prompt instead.
	 */
	public static function render_item( $item_id, $user_id ) {
		$item_id = (int) $item_id;
		$user_id = (int) $user_id;

		if ( ! EgyDevInfo_Paid_Content_Access::has_access( $user_id, $item_id ) ) {
			// Visitors without access still see what the item is (poster and a short description),
			// then either the login prompt (guests) or a link to the product (logged-in, not bought).
			// The login (or "not in your account") card comes first, then what the item is.
			$lock   = '<svg class="egydevinfo-pc-locked__icon" width="26" height="26" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M7 11V8a5 5 0 0 1 10 0v3M6 11h12a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1z"/></svg>';
			$intro  = self::locked_intro( $item_id );
			if ( 0 === $user_id ) {
				return '<div class="egydevinfo-pc-locked"><div class="egydevinfo-pc-locked__actions">' . $lock
					. '<h2 class="egydevinfo-pc-locked__title">' . esc_html__( 'Log in to watch the content', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</h2>'
					. EgyDevInfo_Paid_Content_Integrations::login_prompt( get_permalink( $item_id ) )
					. '</div>' . $intro . '</div>';
			}

			$product_id = (int) get_post_meta( $item_id, EgyDevInfo_Paid_Content_Item::META_PRODUCT, true );
			$buy        = $product_id ? get_permalink( $product_id ) : '';

			$html = '<div class="egydevinfo-pc-locked"><div class="egydevinfo-pc-locked__actions">' . $lock
				. '<h2 class="egydevinfo-pc-locked__title">' . esc_html__( 'This content is not in your account yet.', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</h2>';
			if ( $buy ) {
				$html .= '<a class="egydevinfo-pc-locked__buy" href="' . esc_url( $buy ) . '">' . esc_html__( 'View the product', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</a>';
			}
			return $html . '</div>' . $intro . '</div>';
		}

		// Videos are tabs (assets/js/tabs.js). Without JavaScript every video simply shows one under the
		// other, so nothing is lost when the script does not run. Hosted files use preload="none" and
		// iframes are lazy, so a video only loads when its tab is shown.
		$html   = '<div class="egydevinfo-pc-content">';
		$parts  = array();
		$videos = get_post_meta( $item_id, EgyDevInfo_Paid_Content_Item::META_VIDEOS, true );
		if ( is_array( $videos ) ) {
			foreach ( $videos as $vi => $video ) {
				$provider = isset( $video['provider'] ) ? $video['provider'] : '';
				$src      = self::video_src( $provider, isset( $video['id'] ) ? $video['id'] : '' );
				if ( '' === $src ) {
					continue;
				}
				if ( 'private' === $provider ) {
					// A private file is never linked directly: the player gets a per-request address that checks access first.
					if ( '' === EgyDevInfo_Paid_Content_Stream::path_for( $video['id'] ) ) {
						continue;
					}
					$src = EgyDevInfo_Paid_Content_Stream::url( $item_id, (int) $vi );
				}
				$parts[] = array(
					'title'    => isset( $video['title'] ) ? (string) $video['title'] : '',
					'provider' => $provider,
					'src'      => $src,
				);
			}
		}

		if ( ! empty( $parts ) ) {
			$total  = count( $parts );
			$bar    = '';
			$panels = '';
			foreach ( $parts as $i => $part ) {
				$n     = $i + 1;
				$title = '' !== $part['title'] ? $part['title'] : sprintf(
					/* translators: %d: video number */
					__( 'Video %d', 'egydevinfo-paid-content-access-for-woocommerce' ),
					$n
				);
				if ( 'hosted' === $part['provider'] || 'private' === $part['provider'] ) {
					$player = self::file_player( $part['src'], $title, self::video_poster( $item_id ) );
				} else {
					$player = '<iframe src="' . esc_url( $part['src'] ) . '" title="' . esc_attr( $title ) . '" loading="lazy" allow="fullscreen; picture-in-picture" allowfullscreen></iframe>';
				}
				$bar    .= '<button type="button" class="egydevinfo-pc-tab" role="tab" id="egydevinfo-pc-tab-' . (int) $n . '" aria-controls="egydevinfo-pc-panel-' . (int) $n . '" aria-selected="false" tabindex="-1">'
					. '<span class="egydevinfo-pc-tab__num" aria-hidden="true">' . (int) $n . '</span>'
					. '<span class="egydevinfo-pc-tab__label">' . esc_html( $title ) . '</span></button>';
				$panels .= '<div class="egydevinfo-pc-panel" role="tabpanel" id="egydevinfo-pc-panel-' . (int) $n . '" aria-labelledby="egydevinfo-pc-tab-' . (int) $n . '">'
					. '<div class="egydevinfo-pc-panel__head"><p class="egydevinfo-pc-panel__count">'
					. esc_html(
						sprintf(
							/* translators: 1: current video number, 2: total number of videos */
							__( 'Video %1$d of %2$d', 'egydevinfo-paid-content-access-for-woocommerce' ),
							$n,
							$total
						)
					)
					. '</p><h3 class="egydevinfo-pc-panel__title">' . esc_html( $title ) . '</h3></div>'
					. '<div class="egydevinfo-pc-frame">' . $player . '</div>'
					. '<div class="egydevinfo-pc-panel__nav">'
					. '<button type="button" class="egydevinfo-pc-step egydevinfo-pc-step--prev" data-step="-1"><span class="egydevinfo-pc-step__icon" aria-hidden="true"></span>' . esc_html__( 'Previous video', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</button>'
					. '<button type="button" class="egydevinfo-pc-step egydevinfo-pc-step--next" data-step="1">' . esc_html__( 'Next video', 'egydevinfo-paid-content-access-for-woocommerce' ) . '<span class="egydevinfo-pc-step__icon" aria-hidden="true"></span></button>'
					. '</div></div>';
			}
			$html .= '<section class="egydevinfo-pc-videos" data-egydevinfo-pc-tabs>'
				. '<h2 class="egydevinfo-pc-heading">' . esc_html__( 'Videos', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</h2>'
				. '<div class="egydevinfo-pc-tabs" role="tablist" aria-label="' . esc_attr__( 'Videos', 'egydevinfo-paid-content-access-for-woocommerce' ) . '">' . $bar . '</div>'
				. $panels . '</section>';
		}

		// Tools: the "Open in a new tab" link sits on the card itself, so it is there before and after the tool is shown inline.
		$tools = self::tools_for( $item_id );
		if ( ! empty( $tools ) ) {
			$html .= '<section class="egydevinfo-pc-tools"><h2 class="egydevinfo-pc-heading">' . esc_html__( 'Tools', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</h2><div class="egydevinfo-pc-tools__list">';
			foreach ( $tools as $index => $tool ) {
				$url   = self::tool_url( $item_id, $index );
				$html .= '<div class="egydevinfo-pc-tool">'
					. '<div class="egydevinfo-pc-tool__head"><h3 class="egydevinfo-pc-tool__title">' . esc_html( $tool['label'] ) . '</h3>'
					. '<a class="egydevinfo-pc-tool__open" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" aria-label="'
					. esc_attr(
						sprintf(
							/* translators: %s: tool name */
							__( 'Open %s in a new tab', 'egydevinfo-paid-content-access-for-woocommerce' ),
							$tool['label']
						)
					) . '">' . esc_html__( 'Open in a new tab', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</a></div>'
					. '<details class="egydevinfo-pc-tool__more"><summary class="egydevinfo-pc-tool__toggle">' . esc_html__( 'Show here on the page', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</summary>'
					. '<div class="egydevinfo-pc-frame egydevinfo-pc-frame--tool"><iframe src="' . esc_url( $url )
					. '" title="' . esc_attr( $tool['label'] ) . '" loading="lazy"></iframe></div></details>'
					. '</div>';
			}
			$html .= '</div></section>';
		}

		return $html . '</div>';
	}

	public static function filter_content( $content ) {
		if ( ! is_singular( EgyDevInfo_Paid_Content_Item::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		return self::render_item( get_the_ID(), get_current_user_id() );
	}

	/**
	 * [egydevinfo_pc_access_link slug="..." label="..."]
	 * Shows a button to the item for logged-in users who have access. Outputs nothing otherwise.
	 */
	public static function access_link_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'slug'  => '',
				'label' => __( 'Open', 'egydevinfo-paid-content-access-for-woocommerce' ),
			),
			$atts,
			'egydevinfo_pc_access_link'
		);
		if ( ! is_user_logged_in() || '' === $atts['slug'] ) {
			return '';
		}
		// get_page_by_path() resolves Arabic slugs the same way permalinks do.
		$found = get_page_by_path( $atts['slug'], OBJECT, EgyDevInfo_Paid_Content_Item::POST_TYPE );
		$items = ( $found && 'publish' === $found->post_status ) ? array( $found ) : array();
		if ( empty( $items ) || ! EgyDevInfo_Paid_Content_Access::has_access( get_current_user_id(), $items[0]->ID ) ) {
			return '';
		}
		return '<div class="egydevinfo-pc-enter"><p class="egydevinfo-pc-enter__text">'
			. esc_html__( 'Your access is active.', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</p>'
			. '<a class="egydevinfo-pc-enter__button" href="' . esc_url( get_permalink( $items[0] ) ) . '">'
			. esc_html( $atts['label'] ) . '</a></div>';
	}

	public static function enqueue_styles() {
		if ( is_singular( EgyDevInfo_Paid_Content_Item::POST_TYPE ) || is_account_page() ) {
			wp_enqueue_style(
				'egydevinfo-paid-content',
				plugins_url( 'assets/css/frontend.css', EGYDEVINFO_PCA_MAIN ),
				array(),
				EGYDEVINFO_PCA_VERSION
			);
		}
		if ( is_singular( EgyDevInfo_Paid_Content_Item::POST_TYPE ) ) {
			wp_enqueue_script(
				'egydevinfo-paid-content',
				plugins_url( 'assets/js/tabs.js', EGYDEVINFO_PCA_MAIN ),
				array(),
				EGYDEVINFO_PCA_VERSION,
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
	}

	public static function account_menu( $items ) {
		$new = array();
		foreach ( $items as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'orders' === $key ) {
				$new[ self::ENDPOINT ] = __( 'My paid content', 'egydevinfo-paid-content-access-for-woocommerce' );
			}
		}
		if ( ! isset( $new[ self::ENDPOINT ] ) ) {
			$new[ self::ENDPOINT ] = __( 'My paid content', 'egydevinfo-paid-content-access-for-woocommerce' );
		}
		return $new;
	}

	public static function account_page() {
		$user_id = get_current_user_id();
		$grants  = EgyDevInfo_Paid_Content_Access::get_grants( $user_id );
		$lines   = array();

		foreach ( array_keys( $grants ) as $item_id ) {
			$item_id = (int) $item_id;
			if ( 'publish' !== get_post_status( $item_id ) || ! EgyDevInfo_Paid_Content_Access::has_access( $user_id, $item_id ) ) {
				continue;
			}
			$lines[] = '<li><a href="' . esc_url( get_permalink( $item_id ) ) . '">' . esc_html( get_the_title( $item_id ) ) . '</a></li>';
		}

		if ( empty( $lines ) ) {
			echo '<p>' . esc_html__( 'You have no paid content yet.', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</p>';
			return;
		}

		echo '<ul class="egydevinfo-pc-list">' . implode( '', $lines ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every line is escaped above.
	}
}
