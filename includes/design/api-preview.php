<?php

/**
 * Temporary proposal previews and page-image checks.
 *
 * @package MJCDesignsAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep one short-lived proposal preview per user and source document. */
function mjcdesigns_ai_proposal_studio_preview_transient_key( $user_id, $post_id ) {
	return 'mjcdesigns_ai_proposal_studio_preview_' . absint( $user_id ) . '_' . absint( $post_id );
}
/** Delete preview. */
function mjcdesigns_ai_proposal_studio_delete_preview( $user_id, $post_id ) {
	$key        = mjcdesigns_ai_proposal_studio_preview_transient_key( $user_id, $post_id );
	$preview_id = absint( get_transient( $key ) );
	if ( $preview_id && (int) get_post_field( 'post_author', $preview_id ) === (int) $user_id && mjcdesigns_ai_proposal_studio_is_preview_post( $preview_id ) ) {
		wp_delete_post( $preview_id, true );
	}
	delete_transient( $key );
}
/** Expire preview. */
function mjcdesigns_ai_proposal_studio_expire_preview( $preview_id ) {
	$preview_id = absint( $preview_id );
	if ( $preview_id && mjcdesigns_ai_proposal_studio_is_preview_post( $preview_id ) ) {
		wp_delete_post( $preview_id, true );
	}
}
add_action( 'mjcdesigns_ai_proposal_studio_expire_preview', 'mjcdesigns_ai_proposal_studio_expire_preview' );

/** Make a private, temporary WordPress copy so the review screen can render the proposed Bricks page on the real frontend. */
function mjcdesigns_ai_proposal_studio_preview( $request ) {
	$post_id = absint( $request->get_param( 'post_id' ) );
	$source  = mjcdesigns_ai_proposal_studio_editable_doc( $post_id );
	if ( is_wp_error( $source ) ) {
		return $source;
	}
	$post = $source[0];
	$read = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
	if ( is_wp_error( $read ) ) {
		return $read;
	}
	$hash = sanitize_text_field( (string) $request->get_param( 'hash' ) );
	if ( ! hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $read['elements'] ), $hash ) ) {
		return new WP_Error( 'mjcdesigns_ai_proposal_studio_preview_stale', __( 'The page changed after this suggestion. Reload it before previewing.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
	}
	$operations = $request->get_param( 'operations' );
	if ( ! is_array( $operations ) || count( $operations ) > 40 ) {
		return new WP_Error( 'mjcdesigns_ai_bad_operations', __( 'The proposed changes are invalid.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$elements = mjcdesigns_ai_proposal_studio_apply_operations( $read['elements'], $operations );
	if ( is_wp_error( $elements ) ) {
		return $elements;
	}
	$user_id = get_current_user_id();
	mjcdesigns_ai_proposal_studio_delete_preview( $user_id, $post_id );
	$preview_id = wp_insert_post(
		wp_slash(
			array(
				'post_type'      => $post->post_type,
				'post_status'    => 'draft',
				'post_author'    => $user_id,
				/* translators: %s: Original page title shown in the temporary preview title. */
				'post_title'     => sprintf( __( 'Preview: %s', 'mjcdesigns-ai-proposal-studio' ), get_the_title( $post ) ),
				'post_content'   => $post->post_content,
				'post_excerpt'   => $post->post_excerpt,
				'post_parent'    => $post->post_parent,
				'menu_order'     => $post->menu_order,
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		),
		true
	);
	if ( is_wp_error( $preview_id ) || ! $preview_id ) {
		return new WP_Error( 'mjcdesigns_ai_proposal_studio_preview_create', __( 'WordPress could not create a temporary preview page.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
	}
	// Mark the draft before copying page data so other editors cannot read it
	// through ordinary WordPress or Bricks post permissions while it is built.
	$source_marked  = update_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_source', $post_id );
	$created_marked = update_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_created', time() );
	$preview_marked = update_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview', 'mjcdesigns_ai_proposal_studio_preview' );
	if ( ! $source_marked || ! $created_marked || ! $preview_marked ) {
		wp_delete_post( $preview_id, true );
		return new WP_Error( 'mjcdesigns_ai_proposal_studio_preview_protection', __( 'WordPress could not protect the temporary preview. No proposal was saved.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
	}
	$meta = get_post_meta( $post_id );
	$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_trash_meta_status', '_wp_trash_meta_time' );
	foreach ( $meta as $meta_key => $values ) {
		if ( in_array( $meta_key, $skip, true ) || 0 === strpos( $meta_key, '_mjcdesigns_ai_' ) ) {
			continue;
		}
		foreach ( $values as $value ) {
			add_post_meta( $preview_id, $meta_key, maybe_unserialize( $value ) );
		}
	}
	// Mark an otherwise metadata-free blank canvas as a Bricks document before
	// invoking the builder abilities on its temporary copy.
	if ( ! metadata_exists( 'post', $preview_id, mjcdesigns_ai_proposal_studio_meta_key() ) ) {
		update_post_meta( $preview_id, mjcdesigns_ai_proposal_studio_meta_key(), array() );
	}
	$preview_read = mjcdesigns_ai_proposal_studio_read_with_bricks( $preview_id );
	if ( is_wp_error( $preview_read ) ) {
		wp_delete_post( $preview_id, true );
		return $preview_read;
	}
	$write = mjcdesigns_ai_proposal_studio_write_with_bricks( $preview_id, $elements, $preview_read['bricks_hash'], $preview_read['elements'] );
	if ( is_wp_error( $write ) ) {
		wp_delete_post( $preview_id, true );
		return $write;
	}
	// Bricks' write ability may leave the just-created draft in WordPress's
	// post/meta cache. Clear it before the frontend iframe requests this URL.
	clean_post_cache( $preview_id );
	$preview_saved = mjcdesigns_ai_proposal_studio_read_with_bricks( $preview_id );
	if ( is_wp_error( $preview_saved ) ) {
		wp_delete_post( $preview_id, true );
		return $preview_saved;
	}
	if ( $elements && empty( $preview_saved['elements'] ) ) {
		wp_delete_post( $preview_id, true );
		return new WP_Error( 'mjcdesigns_ai_proposal_studio_preview_empty', __( 'Bricks accepted the temporary preview update but returned no page elements. Reload the editor and try again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
	}
	set_transient( mjcdesigns_ai_proposal_studio_preview_transient_key( $user_id, $post_id ), $preview_id, HOUR_IN_SECONDS );
	wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'mjcdesigns_ai_proposal_studio_expire_preview', array( $preview_id ) );
	$url = get_preview_post_link(
		$preview_id,
		array(
			'preview_id'    => $preview_id,
			'preview_nonce' => wp_create_nonce( 'post_preview_' . $preview_id ),
		)
	);
	if ( ! $url ) {
		wp_delete_post( $preview_id, true );
		return new WP_Error( 'mjcdesigns_ai_proposal_studio_preview_url', __( 'WordPress could not create a preview link for this document.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
	}
	return rest_ensure_response(
		array(
			'id'         => $preview_id,
			'url'        => $url,
			'expires_in' => HOUR_IN_SECONDS,
		)
	);
}
/** Collect image-control references without treating ordinary links as images. */
function mjcdesigns_ai_proposal_studio_collect_image_references( $value, $context, &$ids, &$urls ) {
	if ( ! is_array( $value ) ) {
		return;
	}
	// Breakpoint and state suffixes describe the same image control. Check the
	// base name on both saved and proposed data so variants cannot bypass the guard.
	$base_context       = explode( ':', (string) $context, 2 )[0];
	$normalized_context = strtolower( preg_replace( '/[^a-z]/i', '', $base_context ) );
	if ( in_array( $normalized_context, array( 'image', 'backgroundimage', 'media' ), true ) ) {
		if ( isset( $value['id'] ) && is_scalar( $value['id'] ) && '' !== (string) $value['id'] ) {
			$ids[ (string) $value['id'] ] = true;
		}
		foreach ( array( 'url', 'full' ) as $url_key ) {
			if ( isset( $value[ $url_key ] ) && is_string( $value[ $url_key ] ) && '' !== $value[ $url_key ] ) {
				$urls[ $value[ $url_key ] ] = true;
			}
		}
	}
	foreach ( $value as $key => $child ) {
		$next_context = 'images' === $normalized_context && is_int( $key ) ? 'image' : ( is_string( $key ) ? $key : '' );
		mjcdesigns_ai_proposal_studio_collect_image_references( $child, $next_context, $ids, $urls );
	}
}

/** Keep proposed image references within the saved page's existing assets. */
function mjcdesigns_ai_proposal_studio_check_media_references( $operations, $elements ) {
	$allowed_ids   = array();
	$allowed_urls  = array();
	$proposed_ids  = array();
	$proposed_urls = array();
	mjcdesigns_ai_proposal_studio_collect_image_references( $elements, '', $allowed_ids, $allowed_urls );
	foreach ( $operations as $operation ) {
		mjcdesigns_ai_proposal_studio_collect_image_references( $operation, '', $proposed_ids, $proposed_urls );
		if ( isset( $operation['setting'], $operation['value'] ) && is_string( $operation['setting'] ) ) {
			$base_key = explode( ':', $operation['setting'], 2 )[0];
			mjcdesigns_ai_proposal_studio_collect_image_references( $operation['value'], $base_key, $proposed_ids, $proposed_urls );
		}
	}
	foreach ( $proposed_ids as $id => $_unused ) {
		if ( ! isset( $allowed_ids[ (string) $id ] ) ) {
			return new WP_Error( 'mjcdesigns_ai_unapproved_media', __( 'The proposal included an image outside the saved page assets.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
	}
	foreach ( $proposed_urls as $url => $_unused ) {
		if ( ! isset( $allowed_urls[ $url ] ) ) {
			return new WP_Error( 'mjcdesigns_ai_unapproved_media', __( 'The proposal included an image URL outside the saved page assets.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
	}
	return true;
}
