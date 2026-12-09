<?php
/**
 * Access grants stored per user, one entry per item:
 *
 *   user meta 'egydevinfo_pc_access' => array(
 *       <item_id> => array(
 *           'source'     => 'order' | 'manual',
 *           'order_id'   => int (0 for manual),
 *           'granted_at' => int (unix time),
 *           'expires'    => int (unix time, 0 = never),
 *       ),
 *   )
 *
 * Nothing here trusts the front end. Every check reads the server-side store.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EgyDevInfo_Paid_Content_Access {

	const META_KEY      = 'egydevinfo_pc_access';
	const SOURCE_ORDER  = 'order';
	const SOURCE_MANUAL = 'manual';
	const DAY           = 86400;

	public static function get_grants( $user_id ) {
		$grants = get_user_meta( (int) $user_id, self::META_KEY, true );
		return is_array( $grants ) ? $grants : array();
	}

	/**
	 * @return array|null
	 */
	public static function get_grant( $user_id, $item_id ) {
		$grants = self::get_grants( $user_id );
		$wid    = (int) $item_id;
		return ( isset( $grants[ $wid ] ) && is_array( $grants[ $wid ] ) ) ? $grants[ $wid ] : null;
	}

	public static function has_access( $user_id, $item_id, $now = null ) {
		if ( (int) $user_id <= 0 || (int) $item_id <= 0 ) {
			return false;
		}

		$grant = self::get_grant( $user_id, $item_id );
		if ( null === $grant ) {
			return false;
		}

		$expires = isset( $grant['expires'] ) ? (int) $grant['expires'] : 0;
		if ( 0 === $expires ) {
			return true;
		}

		$now = null === $now ? time() : (int) $now;
		return $expires > $now;
	}

	/**
	 * Grant access because a paid order contains the item's product.
	 * Safe to call repeatedly for the same order (processing, then completed).
	 */
	public static function grant_for_order( $user_id, $item_id, $order_id, $model, $days, $now = null ) {
		return self::write_grant( $user_id, $item_id, self::SOURCE_ORDER, (int) $order_id, $model, $days, $now );
	}

	/**
	 * Admin grant for payments taken outside the site.
	 */
	public static function grant_manual( $user_id, $item_id, $model, $days, $now = null ) {
		return self::write_grant( $user_id, $item_id, self::SOURCE_MANUAL, 0, $model, $days, $now );
	}

	/**
	 * Remove an order-based grant, only if it came from this exact order.
	 * Manual grants are never removed here.
	 */
	public static function revoke_for_order( $user_id, $item_id, $order_id ) {
		$grant = self::get_grant( $user_id, $item_id );
		if ( null === $grant ) {
			return false;
		}

		$source = isset( $grant['source'] ) ? $grant['source'] : '';
		$oid    = isset( $grant['order_id'] ) ? (int) $grant['order_id'] : 0;

		if ( self::SOURCE_ORDER !== $source || $oid !== (int) $order_id ) {
			return false;
		}

		self::save_grant( $user_id, $item_id, null );
		return true;
	}

	public static function revoke_manual( $user_id, $item_id ) {
		$grant = self::get_grant( $user_id, $item_id );
		if ( null === $grant || ( isset( $grant['source'] ) ? $grant['source'] : '' ) !== self::SOURCE_MANUAL ) {
			return false;
		}

		self::save_grant( $user_id, $item_id, null );
		return true;
	}

	private static function write_grant( $user_id, $item_id, $source, $order_id, $model, $days, $now ) {
		$user_id    = (int) $user_id;
		$item_id = (int) $item_id;

		if ( $user_id <= 0 || $item_id <= 0 ) {
			return false;
		}

		$now     = null === $now ? time() : (int) $now;
		$model   = EgyDevInfo_Paid_Content_Item::sanitize_model( $model );
		$days    = EgyDevInfo_Paid_Content_Item::sanitize_days( $days );
		$current = self::get_grant( $user_id, $item_id );

		// Same order again (processing, then completed): nothing to change.
		if ( null !== $current && self::SOURCE_ORDER === $source ) {
			$cur_source = isset( $current['source'] ) ? $current['source'] : '';
			$cur_order  = isset( $current['order_id'] ) ? (int) $current['order_id'] : 0;
			if ( self::SOURCE_ORDER === $cur_source && $cur_order === $order_id ) {
				return true;
			}
		}

		$expires = 0;
		if ( EgyDevInfo_Paid_Content_Item::MODEL_TIMED === $model ) {
			$cur_expires = ( null === $current || ! isset( $current['expires'] ) ) ? 0 : (int) $current['expires'];

			if ( null !== $current && 0 === $cur_expires ) {
				// Already lifetime: a timed purchase must never shorten it.
				$expires = 0;
			} else {
				// Repeat purchase extends from the later of now or the current expiry.
				$base    = max( $now, $cur_expires );
				$expires = $base + ( $days * self::DAY );
			}
		}

		self::save_grant(
			$user_id,
			$item_id,
			array(
				'source'     => $source,
				'order_id'   => $order_id,
				'granted_at' => $now,
				'expires'    => $expires,
			)
		);

		return true;
	}

	private static function save_grant( $user_id, $item_id, $grant ) {
		$grants = self::get_grants( $user_id );
		$wid    = (int) $item_id;

		if ( null === $grant ) {
			unset( $grants[ $wid ] );
		} else {
			$grants[ $wid ] = $grant;
		}

		update_user_meta( (int) $user_id, self::META_KEY, $grants );
	}
}
