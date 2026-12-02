<?php
/**
 * Private, page-specific chat history for the Bricks editor panel.
 *
 * @package MJCDesignsAIProposalStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the user meta key for a Bricks document's chat.
 *
 * @param int $post_id Bricks document ID.
 * @return string
 */
function mjcdesigns_ai_proposal_studio_chat_meta_key( $post_id ) {
	return 'mjcdesigns_ai_proposal_studio_chat_' . absint( $post_id );
}

/**
 * Check access to a chat's source document.
 *
 * @param WP_REST_Request $request REST request.
 * @return int|WP_Error
 */
function mjcdesigns_ai_proposal_studio_chat_document( $request ) {
	$post_id = absint( $request->get_param( 'post_id' ) );
	if ( ! $post_id || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || mjcdesigns_ai_proposal_studio_is_preview_post( $post_id ) ) {
		return new WP_Error( 'mjcps_chat_forbidden', __( 'You cannot access chat history for this document.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
	}
	return $post_id;
}

/**
 * Return at most the configured number of private messages for this user and document.
 *
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response|WP_Error
 */
function mjcdesigns_ai_proposal_studio_get_chat_history( $request ) {
	$post_id = mjcdesigns_ai_proposal_studio_chat_document( $request );
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}
	nocache_headers();
	$history = get_user_meta( get_current_user_id(), mjcdesigns_ai_proposal_studio_chat_meta_key( $post_id ), true );
	return rest_ensure_response( array( 'history' => is_array( $history ) ? array_values( array_slice( $history, -MJCDESIGNS_AI_PROPOSAL_STUDIO_CHAT_LIMIT ) ) : array() ) );
}

/**
 * Keep only the fields rendered by the panel; browser data is never trusted.
 *
 * @param mixed $message Submitted chat message.
 * @return array|null
 */
function mjcdesigns_ai_proposal_studio_clean_chat_message( $message ) {
	if ( ! is_array( $message ) || ! isset( $message['role'], $message['text'] ) ) {
		return null;
	}
	$role = sanitize_key( $message['role'] );
	if ( ! in_array( $role, array( 'user', 'assistant', 'error' ), true ) || ! is_scalar( $message['text'] ) ) {
		return null;
	}
	$text = sanitize_textarea_field( (string) $message['text'] );
	if ( '' === $text || strlen( $text ) > 12000 ) {
		return null;
	}
	$time  = isset( $message['time'] ) ? absint( $message['time'] ) : 0;
	$clean = array(
		'role'  => $role,
		'text'  => $text,
		'time'  => $time ? $time : (int) round( microtime( true ) * 1000 ),
		'extra' => array(),
	);
	$extra = isset( $message['extra'] ) && is_array( $message['extra'] ) ? $message['extra'] : array();
	foreach ( array( 'proposalId', 'backupId' ) as $key ) {
		if ( isset( $extra[ $key ] ) ) {
			$clean['extra'][ $key ] = absint( $extra[ $key ] );
		}
	}
	foreach ( array( 'applied', 'rejected', 'restored', 'previewUnavailable', 'timeout', 'activity', 'restoreNotice' ) as $key ) {
		if ( isset( $extra[ $key ] ) ) {
			$clean['extra'][ $key ] = (bool) $extra[ $key ];
		}
	}
	if ( isset( $extra['elapsed'] ) ) {
		$clean['extra']['elapsed'] = substr( sanitize_text_field( (string) $extra['elapsed'] ), 0, 80 );
	}
	if ( isset( $extra['usageSummary'] ) && is_string( $extra['usageSummary'] ) ) {
		$clean['extra']['usageSummary'] = substr( sanitize_textarea_field( $extra['usageSummary'] ), 0, 2400 );
	}
	if ( isset( $extra['retryPrompt'] ) && is_scalar( $extra['retryPrompt'] ) ) {
		$clean['extra']['retryPrompt'] = substr( sanitize_textarea_field( (string) $extra['retryPrompt'] ), 0, 6000 );
	}
	if ( isset( $extra['preview'] ) && is_string( $extra['preview'] ) ) {
		$url = esc_url_raw( $extra['preview'] );
		if ( $url && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$clean['extra']['preview'] = $url;
		}
	}
	return $clean;
}

/**
 * Replace one user's chat for the document with a bounded, sanitized history.
 *
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response|WP_Error
 */
function mjcdesigns_ai_proposal_studio_save_chat_history( $request ) {
	$post_id = mjcdesigns_ai_proposal_studio_chat_document( $request );
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}
	$submitted = $request->get_param( 'history' );
	if ( ! is_array( $submitted ) || count( $submitted ) > MJCDESIGNS_AI_PROPOSAL_STUDIO_CHAT_LIMIT ) {
		return new WP_Error( 'mjcps_chat_invalid', __( 'Chat history must contain no more than 100 messages.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$history = array();
	foreach ( $submitted as $message ) {
		$clean = mjcdesigns_ai_proposal_studio_clean_chat_message( $message );
		if ( null === $clean ) {
			return new WP_Error( 'mjcps_chat_invalid', __( 'Chat history contains an invalid message.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		$history[] = $clean;
	}
	$key     = mjcdesigns_ai_proposal_studio_chat_meta_key( $post_id );
	$user_id = get_current_user_id();
	if ( $history ) {
		$saved = update_user_meta( $user_id, $key, wp_slash( $history ) );
		if ( false === $saved && get_user_meta( $user_id, $key, true ) !== $history ) {
			return new WP_Error( 'mjcps_chat_save_failed', __( 'WordPress could not save the chat history. Try again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
		}
	} else {
		$deleted = delete_user_meta( $user_id, $key );
		if ( ! $deleted && metadata_exists( 'user', $user_id, $key ) ) {
			return new WP_Error( 'mjcps_chat_save_failed', __( 'WordPress could not save the chat history. Try again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
		}
	}
	return rest_ensure_response(
		array(
			'saved' => true,
			'count' => count( $history ),
		)
	);
}

/** Register private chat routes. WordPress verifies the REST cookie nonce. */
function mjcdesigns_ai_proposal_studio_register_chat_routes() {
	register_rest_route(
		'mjcdesigns-ai-proposal-studio/v1',
		'/chat-history',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => 'is_user_logged_in',
				'callback'            => 'mjcdesigns_ai_proposal_studio_get_chat_history',
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => 'is_user_logged_in',
				'callback'            => 'mjcdesigns_ai_proposal_studio_save_chat_history',
			),
		)
	);
}
add_action( 'rest_api_init', 'mjcdesigns_ai_proposal_studio_register_chat_routes' );
