<?php
/** Shared provider-independent generation accounting and safeguards. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep counters within this PHP request; never store prompts or credentials. */
function &mjcdesigns_ai_proposal_studio_request_metrics() {
	static $metrics = array();
	return $metrics;
}

/** Generate with a bounded text payload and inspect the provider's result metadata. */
function mjcdesigns_ai_proposal_studio_request_result( $builder, $text, $stage, $has_image = false ) {
	$metrics = &mjcdesigns_ai_proposal_studio_request_metrics();
	$stopped = mjcdesigns_ai_proposal_studio_generation_stopped();
	if ( $stopped ) {
		return $stopped;
	}
	$bytes = strlen( $text );
	$limit = max( 16384, (int) apply_filters( 'mjcdesigns_ai_proposal_studio_request_byte_limit', 384 * 1024 ) );
	$total = max( $limit, (int) apply_filters( 'mjcdesigns_ai_proposal_studio_generation_byte_limit', 768 * 1024 ) );
	if ( $bytes > $limit || $metrics['text_bytes'] + $bytes > $total ) {
		return new WP_Error( 'mjcdesigns_ai_context_budget', __( 'This generation exceeds the design-context budget. No proposal was saved. Try a smaller section request. Text-size budgets are safeguards, not exact provider token limits.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 422 ) );
	}
	$started = microtime( true );
	try {
		$result = $builder->generate_text_result();
	} catch ( Throwable $error ) {
		$result = new WP_Error( 'mjcdesigns_ai_request_failed', __( 'The provider could not complete this AI request. Try again later or choose another model.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 502 ) );
	}
	$entry                  = array(
		'stage'      => $stage,
		'text_bytes' => $bytes,
		'has_image'  => $has_image,
		'seconds'    => round( microtime( true ) - $started, 2 ),
		'input'      => null,
		'output'     => null,
		'thinking'   => null,
		'finish'     => '',
	);
	$metrics['text_bytes'] += $bytes;
	if ( ! is_wp_error( $result ) ) {
		try {
			$usage             = $result->getTokenUsage();
			$entry['input']    = $usage->getPromptTokens();
			$entry['output']   = $usage->getCompletionTokens();
			$entry['thinking'] = method_exists( $usage, 'getThoughtTokens' ) ? $usage->getThoughtTokens() : null;
			if ( 0 === $entry['input'] && 0 === $entry['output'] ) {
				$entry['input']  = null;
				$entry['output'] = null;
			}
		} catch ( Throwable $error ) {
			// A provider may omit usage metadata. Never infer a cost.
			$entry['input']    = null;
			$entry['output']   = null;
			$entry['thinking'] = null;
		}
		try {
			$candidates      = $result->getCandidates();
			$entry['finish'] = $candidates ? (string) $candidates[0]->getFinishReason() : '';
		} catch ( Throwable $error ) {
			$entry['finish'] = '';
		}
	}
	$metrics['calls'][] = $entry;
	$stopped            = mjcdesigns_ai_proposal_studio_generation_stopped();
	if ( $stopped ) {
		return $stopped;
	}
	if ( is_wp_error( $result ) && preg_match( '/\b429\b|too many requests|quota exceeded/i', $result->get_error_message() ) ) {
		return new WP_Error( 'mjcdesigns_ai_rate_limit', __( 'The AI provider reached a usage limit. No proposal was saved. Wait before retrying, or choose another model with suitable limits. Provider detail: ', 'mjcdesigns-ai-proposal-studio' ) . sanitize_text_field( $result->get_error_message() ), array( 'status' => 429 ) );
	}
	if ( in_array( $entry['finish'], array( 'length', 'content_filter', 'error', 'tool_calls' ), true ) ) {
		$messages = array(
			'length'         => __( 'The AI reached its output limit before finishing. No preview was created. Try a smaller request or a model with a larger output allowance.', 'mjcdesigns-ai-proposal-studio' ),
			'content_filter' => __( 'The AI provider declined this response through its content filter. No preview was created. Review your request and reference image before retrying.', 'mjcdesigns-ai-proposal-studio' ),
			'error'          => __( 'The provider reported an interrupted generation. No preview was created. Try again later or choose another model.', 'mjcdesigns-ai-proposal-studio' ),
			'tool_calls'     => __( 'The AI requested a tool instead of returning the required proposal data. No preview was created. Try another compatible model.', 'mjcdesigns-ai-proposal-studio' ),
		);
		return new WP_Error(
			'mjcdesigns_ai_incomplete_result',
			$messages[ $entry['finish'] ],
			array(
				'status'        => 422,
				'finish_reason' => $entry['finish'],
			)
		);
	}
	return $result;
}

/** Delete only the exact lock observed, including when reclaiming an expired lock. */
function mjcdesigns_ai_proposal_studio_release_generation_lock( $key, $lock ) {
	global $wpdb;
	// delete_option() cannot condition deletion on the observed lock value.
	// Compare and delete atomically so an expired request cannot release a newer lock.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Atomic lock release requires a value comparison; the option cache is invalidated below.
	$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s AND option_value = %s", $key, maybe_serialize( $lock ) ) );
	if ( $deleted ) {
		wp_cache_delete( $key, 'options' );
	}
}

/** Identify one generation without exposing its prompt or provider details. */
function mjcdesigns_ai_proposal_studio_generation_stop_key( $user_id, $post_id ) {
	return 'mjcps_stop_' . md5( $user_id . ':' . $post_id );
}

/** Check the stop signal between provider calls and before returning a proposal. */
function mjcdesigns_ai_proposal_studio_generation_stopped( $stop_key = '', $request_id = '' ) {
	global $wpdb;
	$metrics    = &mjcdesigns_ai_proposal_studio_request_metrics();
	$stop_key   = $stop_key ? $stop_key : ( $metrics['stop_key'] ?? '' );
	$request_id = $request_id ? $request_id : ( $metrics['request_id'] ?? '' );
	if ( ! $stop_key || ! $request_id ) {
		return false;
	}
	$stopped = wp_using_ext_object_cache() ? wp_cache_get( $stop_key, 'transient', true ) : get_transient( $stop_key );
	if ( ! wp_using_ext_object_cache() ) {
		// The active PHP request may have cached an older marker list before
		// another request records Stop. Read the database for a fresh signal.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cancellation needs a fresh cross-request read.
		$expires = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", '_transient_timeout_' . $stop_key ) );
		if ( $expires && (int) $expires > time() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The marker list must reflect a concurrent Stop request.
			$stored  = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", '_transient_' . $stop_key ) );
			$stopped = maybe_unserialize( $stored );
		} else {
			$stopped = false;
		}
	}
	if ( ! is_array( $stopped ) || ! in_array( $request_id, $stopped, true ) ) {
		return false;
	}
	return new WP_Error( 'mjcdesigns_ai_generation_stopped', __( 'Generation was stopped. A provider request already in progress may still complete and count toward usage.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
}

/** Stop only the current user's matching request for the editable document. */
function mjcdesigns_ai_proposal_studio_stop_generation( $request ) {
	$post_id = absint( $request->get_param( 'post_id' ) );
	$doc     = mjcdesigns_ai_proposal_studio_editable_doc( $post_id );
	if ( is_wp_error( $doc ) ) {
		return $doc;
	}
	$request_id = strtolower( (string) $request->get_param( 'request_id' ) );
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $request_id ) ) {
		return new WP_Error( 'mjcdesigns_ai_bad_request_id', __( 'The generation request could not be identified.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$key      = 'mjcdesigns_ai_proposal_studio_lock_' . get_current_user_id() . '_' . $post_id;
	$stop_key = mjcdesigns_ai_proposal_studio_generation_stop_key( get_current_user_id(), $post_id );
	$current  = get_option( $key );
	if ( is_array( $current ) && isset( $current['token'] ) && ! hash_equals( $current['token'], $request_id ) ) {
		return new WP_Error( 'mjcdesigns_ai_generation_busy', __( 'A different design request is running for this page.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
	}
	$stopped   = wp_using_ext_object_cache() ? wp_cache_get( $stop_key, 'transient', true ) : get_transient( $stop_key );
	$stopped   = is_array( $stopped ) ? $stopped : array();
	$stopped[] = $request_id;
	$stopped   = array_values( array_unique( $stopped ) );
	if ( count( $stopped ) > 64 ) {
		return new WP_Error( 'mjcdesigns_ai_stop_limit', __( 'Too many stop requests were made for this page. Try again later.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 429 ) );
	}
	if ( ! set_transient( $stop_key, $stopped, 15 * MINUTE_IN_SECONDS ) && ! mjcdesigns_ai_proposal_studio_generation_stopped( $stop_key, $request_id ) ) {
		return new WP_Error( 'mjcdesigns_ai_stop_failed', __( 'WordPress could not record the stop request. The AI request may still finish.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
	}
	if ( is_array( $current ) && isset( $current['token'] ) && hash_equals( $current['token'], $request_id ) ) {
		mjcdesigns_ai_proposal_studio_release_generation_lock( $key, $current );
	}
	return rest_ensure_response( array( 'stopped' => true ) );
}

/** Prevent concurrent generation for the same user and document across tabs. */
function mjcdesigns_ai_proposal_studio_generate( $request ) {
	$post_id = absint( $request->get_param( 'post_id' ) );
	$doc     = mjcdesigns_ai_proposal_studio_editable_doc( $post_id );
	if ( is_wp_error( $doc ) ) {
		return $doc;
	}
	$key   = 'mjcdesigns_ai_proposal_studio_lock_' . get_current_user_id() . '_' . $post_id;
	$token = strtolower( (string) $request->get_param( 'request_id' ) );
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
		return new WP_Error( 'mjcdesigns_ai_bad_request_id', __( 'The generation request could not be identified.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$stop_key = mjcdesigns_ai_proposal_studio_generation_stop_key( get_current_user_id(), $post_id );
	$stopped  = mjcdesigns_ai_proposal_studio_generation_stopped( $stop_key, $token );
	if ( $stopped ) {
		return $stopped;
	}
	$lock = array(
		'token'   => $token,
		'expires' => time() + 900,
	);
	$old  = get_option( $key );
	if ( is_array( $old ) && (int) ( $old['expires'] ?? 0 ) < time() ) {
		mjcdesigns_ai_proposal_studio_release_generation_lock( $key, $old );
	}
	if ( ! add_option( $key, $lock, '', false ) ) {
		return new WP_Error( 'mjcdesigns_ai_generation_busy', __( 'A design request is already running for this page in your account. Wait for it to finish before generating again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 429 ) );
	}
	wp_schedule_single_event( $lock['expires'], 'mjcdesigns_ai_proposal_studio_expire_lock', array( $key, $lock ) );
	$metrics = &mjcdesigns_ai_proposal_studio_request_metrics();
	$metrics = array(
		'text_bytes' => 0,
		'calls'      => array(),
		'stop_key'   => $stop_key,
		'request_id' => $token,
	);
	try {
		$result = mjcdesigns_ai_proposal_studio_generation_stopped();
		if ( ! $result ) {
			$result = mjcdesigns_ai_proposal_studio_generate_proposal( $request );
		}
		$stopped = mjcdesigns_ai_proposal_studio_generation_stopped();
		if ( $stopped ) {
			$result = $stopped;
		}
		$usage = $metrics;
		unset( $usage['stop_key'], $usage['request_id'] );
		if ( is_wp_error( $result ) ) {
			$data          = $result->get_error_data();
			$data          = is_array( $data ) ? $data : array();
			$data['usage'] = $usage;
			$result->add_data( $data );
		} else {
			$result        = rest_ensure_response( $result );
			$data          = $result->get_data();
			$data['usage'] = $usage;
			$result->set_data( $data );
		}
		return $result;
	} finally {
		wp_clear_scheduled_hook( 'mjcdesigns_ai_proposal_studio_expire_lock', array( $key, $lock ) );
		$current = get_option( $key );
		if ( is_array( $current ) && ( $current['token'] ?? '' ) === $token ) {
			mjcdesigns_ai_proposal_studio_release_generation_lock( $key, $current );
		}
	}
}

/** Share identical control descriptions without merging element-specific rules. */
function mjcdesigns_ai_proposal_studio_deduplicate_schemas( $schemas ) {
	$counts = array();
	foreach ( $schemas as $controls ) {
		foreach ( $controls as $key => $control ) {
			if ( 0 === strpos( $key, '__' ) ) {
				continue;
			}
			$hash            = md5( wp_json_encode( $control ) );
			$counts[ $hash ] = ( $counts[ $hash ] ?? 0 ) + 1;
		}
	}
	$original    = $schemas;
	$definitions = array();
	$ids         = array();
	foreach ( $schemas as &$controls ) {
		foreach ( $controls as $key => &$control ) {
			$hash = md5( wp_json_encode( $control ) );
			if ( 0 !== strpos( $key, '__' ) && ( $counts[ $hash ] ?? 0 ) > 1 ) {
				if ( ! isset( $ids[ $hash ] ) ) {
					$ids[ $hash ] = 'c' . ( count( $ids ) + 1 );
				}
				$id                 = $ids[ $hash ];
				$definitions[ $id ] = $control;
				$control            = array( 'control_ref' => $id );
			}
		}
		unset( $control );
	}
	unset( $controls );
	if ( strlen( wp_json_encode( array( $schemas, $definitions ) ) ) >= strlen( wp_json_encode( $original ) ) ) {
		return array(
			'schemas'     => $original,
			'definitions' => array(),
		);
	}
	return array(
		'schemas'     => $schemas,
		'definitions' => $definitions,
	);
}
