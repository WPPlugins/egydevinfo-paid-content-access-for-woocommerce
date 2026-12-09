<?php
/**
 * Connects WooCommerce order status changes to paid-content access.
 *
 * Access opens only when the order is Completed (0.7.3). "Processing" is not proof
 * of payment: cash on delivery, manual transfers and some gateways reach it before
 * any money arrives. To keep real payments instant, orders that contain only paid
 * content products do not need processing, so WooCommerce completes them by itself
 * when a gateway confirms the payment.
 * Revoke on cancelled/failed/refunded, and when a granted order is moved back to
 * pending/on-hold/processing. The redirect back to the site is never used as proof.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EgyDevInfo_Paid_Content_Orders {

	public static function init() {
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_paid' ), 20, 1 );

		add_action( 'woocommerce_order_status_pending', array( __CLASS__, 'on_unpaid' ), 20, 1 );
		add_action( 'woocommerce_order_status_on-hold', array( __CLASS__, 'on_unpaid' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_unpaid' ), 20, 1 );
		add_filter( 'woocommerce_order_item_needs_processing', array( __CLASS__, 'item_needs_processing' ), 20, 3 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'on_unpaid' ), 20, 1 );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'on_unpaid' ), 20, 1 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'on_unpaid' ), 20, 1 );
	}

	/**
	 * A paid content product is delivered on the site: nothing to pack or ship, so the order
	 * can complete as soon as the payment is confirmed. Only affects products linked to an item.
	 *
	 * @param bool       $needs      Whether WooCommerce thinks the line needs processing.
	 * @param WC_Product $product    The product on the line.
	 * @param int        $order_id   The order ID.
	 * @return bool
	 */
	public static function item_needs_processing( $needs, $product, $order_id = 0 ) {
		if ( ! $needs || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return $needs;
		}
		$id = (int) $product->get_id();
		if ( method_exists( $product, 'get_parent_id' ) && (int) $product->get_parent_id() > 0 ) {
			$id = (int) $product->get_parent_id();
		}
		if ( $id > 0 && array() !== EgyDevInfo_Paid_Content_Item::find_by_product( $id ) ) {
			return false;
		}
		return $needs;
	}

	public static function on_paid( $order_id, $now = null ) {
		$order = self::get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 ) {
			$order->add_order_note(
				__( 'Access was not granted: this order has no customer account.', 'egydevinfo-paid-content-access-for-woocommerce' )
			);
			return;
		}

		foreach ( self::items_in_order( $order ) as $item_id ) {
			$model = EgyDevInfo_Paid_Content_Item::sanitize_model(
				get_post_meta( $item_id, EgyDevInfo_Paid_Content_Item::META_MODEL, true )
			);
			$days  = EgyDevInfo_Paid_Content_Item::sanitize_days(
				get_post_meta( $item_id, EgyDevInfo_Paid_Content_Item::META_DAYS, true )
			);

			EgyDevInfo_Paid_Content_Access::grant_for_order(
				$user_id,
				$item_id,
				(int) $order->get_id(),
				$model,
				$days,
				$now
			);
		}
	}

	public static function on_unpaid( $order_id ) {
		$order = self::get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 ) {
			return;
		}

		foreach ( self::items_in_order( $order ) as $item_id ) {
			EgyDevInfo_Paid_Content_Access::revoke_for_order( $user_id, $item_id, (int) $order->get_id() );
		}
	}

	/**
	 * Unique item IDs for every product line in the order.
	 *
	 * @return int[]
	 */
	public static function items_in_order( $order ) {
		$ids = array();
		foreach ( $order->get_items() as $item ) {
			foreach ( EgyDevInfo_Paid_Content_Item::find_by_product( $item->get_product_id() ) as $item_id ) {
				$ids[] = (int) $item_id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	private static function get_order( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return false;
		}
		return wc_get_order( (int) $order_id );
	}
}
