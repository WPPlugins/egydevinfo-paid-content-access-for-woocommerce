<?php
/**
 * Paid items: each item (a course, lesson set or workshop) is linked to one WooCommerce product
 * and carries its own access model (lifetime or timed).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EgyDevInfo_Paid_Content_Item {

	const POST_TYPE    = 'egydevinfo_pc_item';
	const META_PRODUCT = '_pc_product_id';
	const META_MODEL   = '_pc_access_model';
	const META_DAYS    = '_pc_duration_days';
	const META_VIDEOS  = '_pc_videos';
	const MAX_DAYS     = 3650;

	const MODEL_LIFETIME = 'lifetime';
	const MODEL_TIMED    = 'timed';


	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'         => __( 'Paid content', 'egydevinfo-paid-content-access-for-woocommerce' ),
				'public'        => true,
				'publicly_queryable' => true,
				'exclude_from_search' => true,
				'has_archive'   => false,
				'rewrite'       => array( 'slug' => 'paid-content' ),
				'show_ui'       => true,
				'show_in_menu'  => true,
				'supports'      => array( 'title', 'thumbnail', 'excerpt' ),
				'menu_icon'     => 'dashicons-welcome-learn-more',
			)
		);
	}

	/**
	 * Unknown or missing values fall back to lifetime, the only model
	 * that needs no duration.
	 */
	public static function sanitize_model( $value ) {
		$value = is_string( $value ) ? $value : '';
		return in_array( $value, array( self::MODEL_LIFETIME, self::MODEL_TIMED ), true )
			? $value
			: self::MODEL_LIFETIME;
	}

	/**
	 * Clamp to 1..MAX_DAYS. A zero or garbage value becomes 1 day, never 0,
	 * so a timed grant can never be created already expired.
	 */
	public static function sanitize_days( $value ) {
		// Not absint(): it turns -40 into 40, which would silently grant 40 days.
		$days = is_numeric( $value ) ? (int) $value : 0;
		if ( $days < 1 ) {
			return 1;
		}
		return min( $days, self::MAX_DAYS );
	}

	/**
	 * Published items linked to a WooCommerce product ID.
	 *
	 * @return int[]
	 */
	public static function find_by_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return array();
		}

		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META_PRODUCT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small private post type; runs only when an order is paid or checked, never on page views.
				'meta_value'     => $product_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- same lookup as above, returns IDs only.
				'no_found_rows'  => true,
			)
		);

		return array_map( 'intval', (array) $ids );
	}
}
