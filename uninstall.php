<?php
/**
 * Remove private Proposal Studio data after uninstall.
 *
 * @package MJCDesignsAIProposalStudio
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Single events carry request-specific arguments. Remove every event under
// these plugin-owned hooks, regardless of its original argument list.
wp_unschedule_hook( 'mjcdesigns_ai_proposal_studio_cleanup' );
wp_unschedule_hook( 'mjcdesigns_ai_proposal_studio_expire_lock' );
wp_unschedule_hook( 'mjcdesigns_ai_proposal_studio_expire_preview' );

// Exact plugin prefix, used only to remove temporary generation locks on uninstall.
global $wpdb;
// WordPress has no Options API method to list names by prefix. This one-time
// lookup must read current names; delete_option() below handles cache invalidation.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uncached uninstall-only discovery of plugin-owned option names; deletion uses the Options API.
$mjcdesigns_ai_proposal_studio_lock_names = $wpdb->get_col(
	$wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( 'mjcdesigns_ai_proposal_studio_lock_' ) . '%' )
);
foreach ( $mjcdesigns_ai_proposal_studio_lock_names as $mjcdesigns_ai_proposal_studio_lock_name ) {
	delete_option( $mjcdesigns_ai_proposal_studio_lock_name );
}

// Remove database-backed, short-lived Stop markers. Persistent cache markers
// have their own 15-minute expiry and cannot be enumerated by the Options API.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall-only discovery; deletion uses the Transients API.
$mjcdesigns_ai_proposal_studio_stop_names = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_mjcps_stop_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_mjcps_stop_' ) . '%'
	)
);
foreach ( $mjcdesigns_ai_proposal_studio_stop_names as $mjcdesigns_ai_proposal_studio_stop_name ) {
	if ( 1 === preg_match( '/^_transient_(?:timeout_)?(mjcps_stop_[a-f0-9]{32})$/', $mjcdesigns_ai_proposal_studio_stop_name, $mjcdesigns_ai_proposal_studio_stop_match ) ) {
		$mjcdesigns_ai_proposal_studio_stop_key = $mjcdesigns_ai_proposal_studio_stop_match[1];
		delete_transient( $mjcdesigns_ai_proposal_studio_stop_key );
		delete_option( '_transient_' . $mjcdesigns_ai_proposal_studio_stop_key );
		delete_option( '_transient_timeout_' . $mjcdesigns_ai_proposal_studio_stop_key );
	}
}

// A preview can be deleted before its transient expires. Sweep database-backed
// preview markers independently of the preview posts found below.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall-only discovery of plugin-owned preview transient names.
$mjcdesigns_ai_proposal_studio_preview_names = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_mjcdesigns_ai_proposal_studio_preview_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_mjcdesigns_ai_proposal_studio_preview_' ) . '%'
	)
);
foreach ( $mjcdesigns_ai_proposal_studio_preview_names as $mjcdesigns_ai_proposal_studio_preview_name ) {
	if ( 1 === preg_match( '/^_transient_(?:timeout_)?(mjcdesigns_ai_proposal_studio_preview_[1-9][0-9]*_[1-9][0-9]*)$/', $mjcdesigns_ai_proposal_studio_preview_name, $mjcdesigns_ai_proposal_studio_preview_match ) ) {
		$mjcdesigns_ai_proposal_studio_preview_key = $mjcdesigns_ai_proposal_studio_preview_match[1];
		delete_transient( $mjcdesigns_ai_proposal_studio_preview_key );
		delete_option( '_transient_' . $mjcdesigns_ai_proposal_studio_preview_key );
		delete_option( '_transient_timeout_' . $mjcdesigns_ai_proposal_studio_preview_key );
	}
}

$mjcdesigns_ai_proposal_studio_records = get_posts(
	array(
		'post_type'   => 'mjcps_record',
		'post_status' => array_values( get_post_stati() ),
		'numberposts' => -1,
		'fields'      => 'ids',
	)
);
foreach ( $mjcdesigns_ai_proposal_studio_records as $mjcdesigns_ai_proposal_studio_record_id ) {
	wp_delete_post( $mjcdesigns_ai_proposal_studio_record_id, true );
}

// get_post_types() omits types that are no longer registered. Find only posts
// bearing this plugin's exact marker, even when their source type is gone.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time, exact-marker uninstall lookup across registered and removed post types.
$mjcdesigns_ai_proposal_studio_previews = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT DISTINCT posts.ID FROM $wpdb->posts AS posts INNER JOIN $wpdb->postmeta AS meta ON meta.post_id = posts.ID WHERE meta.meta_key = %s AND meta.meta_value = %s",
		'_mjcdesigns_ai_proposal_studio_preview',
		'mjcdesigns_ai_proposal_studio_preview'
	)
);
foreach ( $mjcdesigns_ai_proposal_studio_previews as $mjcdesigns_ai_proposal_studio_preview_id ) {
	if ( 'mjcdesigns_ai_proposal_studio_preview' !== get_post_meta( $mjcdesigns_ai_proposal_studio_preview_id, '_mjcdesigns_ai_proposal_studio_preview', true ) ) {
		continue;
	}
	$mjcdesigns_ai_proposal_studio_source_id = absint( get_post_meta( $mjcdesigns_ai_proposal_studio_preview_id, '_mjcdesigns_ai_proposal_studio_preview_source', true ) );
	$mjcdesigns_ai_proposal_studio_author_id = absint( get_post_field( 'post_author', $mjcdesigns_ai_proposal_studio_preview_id ) );
	if ( $mjcdesigns_ai_proposal_studio_source_id && $mjcdesigns_ai_proposal_studio_author_id ) {
		delete_transient( 'mjcdesigns_ai_proposal_studio_preview_' . $mjcdesigns_ai_proposal_studio_author_id . '_' . $mjcdesigns_ai_proposal_studio_source_id );
	}
	wp_delete_post( $mjcdesigns_ai_proposal_studio_preview_id, true );
}

$mjcdesigns_ai_proposal_studio_users = get_users(
	array(
		'fields'   => 'ids',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time uninstall query for this plugin's model preference.
		'meta_key' => 'mjcdesigns_ai_proposal_studio_model_preference',
	)
);
foreach ( $mjcdesigns_ai_proposal_studio_users as $mjcdesigns_ai_proposal_studio_user_id ) {
	delete_user_meta( $mjcdesigns_ai_proposal_studio_user_id, 'mjcdesigns_ai_proposal_studio_model_preference' );
}

$mjcdesigns_ai_proposal_studio_theme_users = get_users(
	array(
		'fields'   => 'ids',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time uninstall query for this plugin's theme preference.
		'meta_key' => 'mjcdesigns_ai_proposal_studio_theme',
	)
);
foreach ( $mjcdesigns_ai_proposal_studio_theme_users as $mjcdesigns_ai_proposal_studio_user_id ) {
	delete_user_meta( $mjcdesigns_ai_proposal_studio_user_id, 'mjcdesigns_ai_proposal_studio_theme' );
}

$mjcdesigns_ai_proposal_studio_chat_users = get_users(
	array(
		'fields'     => 'ids',
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time uninstall lookup for plugin-owned chat keys.
			array(
				'key'         => 'mjcdesigns_ai_proposal_studio_chat_',
				'compare_key' => 'LIKE',
			),
		),
	)
);
foreach ( $mjcdesigns_ai_proposal_studio_chat_users as $mjcdesigns_ai_proposal_studio_user_id ) {
	foreach ( array_keys( get_user_meta( $mjcdesigns_ai_proposal_studio_user_id ) ) as $mjcdesigns_ai_proposal_studio_key ) {
		if ( 1 === preg_match( '/^mjcdesigns_ai_proposal_studio_chat_[1-9][0-9]*$/', $mjcdesigns_ai_proposal_studio_key ) ) {
			delete_user_meta( $mjcdesigns_ai_proposal_studio_user_id, $mjcdesigns_ai_proposal_studio_key );
		}
	}
}
