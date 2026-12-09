<?php
/**
 * Removes this plugin's data when it is deleted from the Plugins screen.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes the access records, the paid content items and the plugin's uploads folder (tools and private videos).
 * Kept inside a function so no variable is left in the global scope.
 */
function egydevinfo_pca_uninstall() {
	delete_metadata( 'user', 0, 'egydevinfo_pc_access', '', true );
	delete_metadata( 'post', 0, '_pc_product_id', '', true );
	delete_metadata( 'post', 0, '_pc_access_model', '', true );
	delete_metadata( 'post', 0, '_pc_duration_days', '', true );
	delete_metadata( 'post', 0, '_pc_videos', '', true );
	delete_metadata( 'post', 0, '_pc_tools', '', true );
	delete_option( 'egydevinfo_pca_storage_version' );
	delete_option( 'egydevinfo_pca_storage_failed' );
	delete_transient( 'egydevinfo_pca_storage_lock' );
	delete_transient( 'egydevinfo_pc_probe' );

	$items = get_posts(
		array(
			'post_type'      => 'egydevinfo_pc_item',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	foreach ( (array) $items as $item_id ) {
		wp_delete_post( (int) $item_id, true );
	}

	$upload = wp_upload_dir( null, false );
	$base   = trailingslashit( $upload['basedir'] );
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		// Current folder, and the tools folder used before 0.8.0.
		foreach ( array( 'egydevinfo-paid-content-access-for-woocommerce', 'egydevinfo-paid-content' ) as $name ) {
			if ( is_dir( $base . $name ) ) {
				$wp_filesystem->delete( $base . $name, true );
			}
		}
	}
}

egydevinfo_pca_uninstall();
