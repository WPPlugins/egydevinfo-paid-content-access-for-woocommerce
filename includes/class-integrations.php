<?php
/**
 * Optional integration with EgyDevInfo Sign In with Google.
 *
 * Only its documented public shortcode is used. Nothing here calls the
 * other plugin's internal code, and the plugin still works without it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EgyDevInfo_Paid_Content_Integrations {

	const SIWG_SHORTCODE = 'egydevinfo_siwg_button';

	/**
	 * HTML for the "log in to access this content" prompt shown to guests.
	 * Uses the Google button when that plugin is active, otherwise a plain
	 * password login link. Both return the visitor to $return_url.
	 */
	public static function login_prompt( $return_url ) {
		$html = '';
		if ( shortcode_exists( self::SIWG_SHORTCODE ) ) {
			$html .= do_shortcode( '[' . self::SIWG_SHORTCODE . ']' )
				. '<div class="egydevinfo-pc-locked__or"><span>' . esc_html__( 'or', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</span></div>';
		}

		// The login form sits on the page itself (0.3.3) and posts back to it; WordPress's own login screen is never used.
		$html .= self::login_form( $return_url );
		return $html;
	}

	/**
	 * The on-page login form. Posts back to the same item page (handled in
	 * EgyDevInfo_Paid_Content_Frontend::maybe_login()), shows a wrong-details
	 * message right above the fields and links to the WooCommerce My Account
	 * page for creating an account or resetting a password.
	 */
	public static function login_form( $return_url ) {
		$state   = EgyDevInfo_Paid_Content_Frontend::login_state();
		$account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
		$lost    = function_exists( 'wc_lostpassword_url' ) ? wc_lostpassword_url() : '';

		$out = '<div class="egydevinfo-pc-locked__form">';
		if ( $state['failed'] ) {
			$out .= '<div class="egydevinfo-pc-locked__error" role="alert"><p>'
				. esc_html__( 'The email or password is not correct. Check your details, or create a new account.', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</p>';
			if ( $account ) {
				$out .= '<a href="' . esc_url( $account ) . '">' . esc_html__( 'Create a new account', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</a>';
			}
			$out .= '</div>';
		}
		$out .= '<form method="post" action="' . esc_url( $return_url ) . '">'
			. '<p class="login-username"><label for="egydevinfo-pc-log">' . esc_html__( 'Email or username', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</label>'
			. '<input type="text" name="log" id="egydevinfo-pc-log" value="' . esc_attr( $state['user'] ) . '" autocomplete="username" required></p>'
			. '<p class="login-password"><label for="egydevinfo-pc-pwd">' . esc_html__( 'Password', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</label>'
			. '<input type="password" name="pwd" id="egydevinfo-pc-pwd" autocomplete="current-password" required></p>'
			. '<p class="login-remember"><label><input type="checkbox" name="rememberme" value="forever"> ' . esc_html__( 'Remember me', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</label></p>'
			. wp_nonce_field( 'egydevinfo_pc_login', 'egydevinfo_pc_login_nonce', true, false )
			. '<input type="hidden" name="egydevinfo_pc_login" value="1">'
			. '<p class="login-submit"><button type="submit">' . esc_html__( 'Log in', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</button></p>'
			. '</form>';
		$links = '';
		if ( $lost ) {
			$links .= '<a href="' . esc_url( $lost ) . '">' . esc_html__( 'Forgot your password?', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</a>';
		}
		if ( $account ) {
			$links .= '<a href="' . esc_url( $account ) . '">' . esc_html__( 'Create a new account', 'egydevinfo-paid-content-access-for-woocommerce' ) . '</a>';
		}
		if ( $links ) {
			$out .= '<p class="egydevinfo-pc-locked__links">' . $links . '</p>';
		}
		return $out . '</div>';
	}
}
