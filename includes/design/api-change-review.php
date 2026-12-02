<?php
/**
 * Read-only comparisons of captured and proposed Bricks snapshots.
 *
 * @package MJCDesignsAIProposalStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Compare objects independent of key order, while retaining list order and types. */
function mjcdesigns_ai_proposal_studio_review_canonical_value( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	if ( array_values( $value ) !== $value ) {
		ksort( $value );
	}
	foreach ( $value as &$item ) {
		$item = mjcdesigns_ai_proposal_studio_review_canonical_value( $item );
	}
	unset( $item );
	return $value;
}

/** Index a recorded flat tree; do not silently omit malformed or duplicate IDs. */
function mjcdesigns_ai_proposal_studio_review_index( $elements ) {
	$index = array();
	foreach ( $elements as $element ) {
		$id = is_array( $element ) && isset( $element['id'] ) && is_scalar( $element['id'] ) ? (string) $element['id'] : '';
		if ( '' === $id || '0' === $id || isset( $index[ $id ] ) ) {
			return new WP_Error( 'mjc_proposal_review_invalid', __( 'The recorded proposal data cannot be compared. Generate a new proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		$index[ $id ] = $element;
	}
	return $index;
}

/** Describe an element without evaluating its content or dynamic data. */
function mjcdesigns_ai_proposal_studio_review_element( $id, $index ) {
	if ( '0' === (string) $id || '' === (string) $id ) {
		return array(
			'id'    => '0',
			'name'  => 'page',
			'label' => __( 'Page', 'mjcdesigns-ai-proposal-studio' ),
		);
	}
	$element = $index[ $id ] ?? array();
	$name    = sanitize_text_field( (string) ( $element['name'] ?? 'element' ) );
	$label   = sanitize_text_field( (string) ( $element['label'] ?? '' ) );
	return array(
		'id'    => (string) $id,
		'name'  => $name,
		'label' => '' !== $label ? $label : $name,
	);
}

/** Order siblings by their parent's children list, using flat order at the root. */
function mjcdesigns_ai_proposal_studio_review_orders( $index ) {
	$orders = array();
	foreach ( $index as $id => $element ) {
		$parent              = (string) ( $element['parent'] ?? '0' );
		$parent              = '' === $parent ? '0' : $parent;
		$orders[ $parent ][] = (string) $id;
	}
	foreach ( $index as $id => $element ) {
		if ( empty( $orders[ $id ] ) || ! isset( $element['children'] ) || ! is_array( $element['children'] ) ) {
			continue;
		}
		$children      = array_map( 'strval', $element['children'] );
		$explicit      = array_values( array_intersect( $children, $orders[ $id ] ) );
		$orders[ $id ] = array_values( array_unique( array_merge( $explicit, $orders[ $id ] ) ) );
	}
	return $orders;
}

/** Build actual changes; an insertion/removal alone does not reorder other siblings. */
function mjcdesigns_ai_proposal_studio_review_changes( $before, $after ) {
	$old = mjcdesigns_ai_proposal_studio_review_index( $before );
	$new = mjcdesigns_ai_proposal_studio_review_index( $after );
	if ( is_wp_error( $old ) || is_wp_error( $new ) ) {
		return is_wp_error( $old ) ? $old : $new;
	}
	$items   = array();
	$totals  = array(
		'added'     => 0,
		'removed'   => 0,
		'updated'   => 0,
		'moved'     => 0,
		'reordered' => 0,
	);
	$updated = array();
	foreach ( $new as $id => $element ) {
		$description = mjcdesigns_ai_proposal_studio_review_element( $id, $new );
		if ( ! isset( $old[ $id ] ) ) {
			$items[] = array(
				'kind'          => 'added',
				'element'       => $description,
				'after'         => $element['settings'] ?? array(),
				'after_present' => true,
			);
			++$totals['added'];
			continue;
		}
		$old_settings = is_array( $old[ $id ]['settings'] ?? null ) ? $old[ $id ]['settings'] : array();
		$new_settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
		$keys         = array_unique( array_merge( array_keys( $old_settings ), array_keys( $new_settings ) ) );

		$setting_changes = array();
		foreach ( $keys as $key ) {
			$was_set = array_key_exists( $key, $old_settings );
			$is_set  = array_key_exists( $key, $new_settings );
			$prior   = $was_set ? $old_settings[ $key ] : null;
			$next    = $is_set ? $new_settings[ $key ] : null;
			if ( $was_set === $is_set && mjcdesigns_ai_proposal_studio_review_canonical_value( $prior ) === mjcdesigns_ai_proposal_studio_review_canonical_value( $next ) ) {
				continue;
			}
			$setting_changes[] = array(
				'kind'           => 'setting',
				'element'        => $description,
				'setting'        => (string) $key,
				'before'         => $prior,
				'after'          => $next,
				'before_present' => $was_set,
				'after_present'  => $is_set,
			);
		}
		if ( $setting_changes ) {
			$updated[ $id ] = true;
			if ( 1 === count( $setting_changes ) ) {
				$items[] = $setting_changes[0];
			} else {
				$items[] = array(
					'kind'    => 'setting',
					'element' => $description,
					'changes' => $setting_changes,
				);
			}
		}
		$old_parent = (string) ( $old[ $id ]['parent'] ?? '0' );
		$new_parent = (string) ( $element['parent'] ?? '0' );
		$old_parent = '' === $old_parent ? '0' : $old_parent;
		$new_parent = '' === $new_parent ? '0' : $new_parent;
		if ( $old_parent !== $new_parent ) {
			$items[] = array(
				'kind'           => 'moved',
				'element'        => $description,
				'before'         => mjcdesigns_ai_proposal_studio_review_element( $old_parent, $old ),
				'after'          => mjcdesigns_ai_proposal_studio_review_element( $new_parent, $new ),
				'before_present' => true,
				'after_present'  => true,
			);
			++$totals['moved'];
		}
	}
	foreach ( $old as $id => $element ) {
		if ( ! isset( $new[ $id ] ) ) {
			$items[] = array(
				'kind'           => 'removed',
				'element'        => mjcdesigns_ai_proposal_studio_review_element( $id, $old ),
				'before'         => $element['settings'] ?? array(),
				'before_present' => true,
			);
			++$totals['removed'];
		}
	}
	$old_orders = mjcdesigns_ai_proposal_studio_review_orders( $old );
	$new_orders = mjcdesigns_ai_proposal_studio_review_orders( $new );
	foreach ( $old_orders as $parent => $siblings ) {
		$next       = $new_orders[ $parent ] ?? array();
		$old_shared = array_values( array_intersect( $siblings, $next ) );
		$new_shared = array_values( array_intersect( $next, $siblings ) );
		if ( $old_shared !== $new_shared ) {
			$items[] = array(
				'kind'           => 'reordered',
				'element'        => mjcdesigns_ai_proposal_studio_review_element( $parent, $new ),
				'before'         => array_map(
					static function ( $id ) use ( $old ) {
						return mjcdesigns_ai_proposal_studio_review_element( $id, $old );
					},
					$old_shared
				),
				'after'          => array_map(
					static function ( $id ) use ( $new ) {
						return mjcdesigns_ai_proposal_studio_review_element( $id, $new );
					},
					$new_shared
				),
				'before_present' => true,
				'after_present'  => true,
			);
			++$totals['reordered'];
		}
	}
	$totals['updated'] = count( $updated );
	$change_total      = count( $items );
	foreach ( $items as $item ) {
		if ( isset( $item['changes'] ) ) {
			$change_total += count( $item['changes'] ) - 1;
		}
	}
	return array(
		'items'        => $items,
		'totals'       => $totals,
		'change_total' => $change_total,
	);
}

/** Bound each displayed value; no generated markup is rendered or executed. */
function mjcdesigns_ai_proposal_studio_review_display_value( $value ) {
	$text = is_string( $value ) && '' !== $value ? $value : wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
	$text = wp_check_invalid_utf8( (string) $text, true );
	preg_match( '/^.{0,2000}/us', $text, $matches );
	$display = $matches[0] ?? '';
	return array(
		'text'      => $display,
		'truncated' => $display !== $text,
	);
}

/** Translated labels for the locally packaged Change Review surface. */
function mjcdesigns_ai_proposal_studio_review_labels() {
	return array(
		'button'    => __( 'Changes', 'mjcdesigns-ai-proposal-studio' ),
		'title'     => __( 'Change Review', 'mjcdesigns-ai-proposal-studio' ),
		'subtitle'  => __( 'Proposed changes', 'mjcdesigns-ai-proposal-studio' ),
		'baseline'  => __( 'Compared with the saved version used for this proposal. Unsaved editor changes are excluded.', 'mjcdesigns-ai-proposal-studio' ),
		'minimize'  => __( 'Minimize Change Review', 'mjcdesigns-ai-proposal-studio' ),
		'move'      => __( 'Move Change Review with Shift and arrow keys or drag this header', 'mjcdesigns-ai-proposal-studio' ),
		'resize'    => __( 'Resize Change Review with arrow keys or drag', 'mjcdesigns-ai-proposal-studio' ),
		'list'      => __( 'Proposed element and setting changes', 'mjcdesigns-ai-proposal-studio' ),
		'filters'   => __( 'Filter proposed changes', 'mjcdesigns-ai-proposal-studio' ),
		'all'       => __( 'All', 'mjcdesigns-ai-proposal-studio' ),
		'loading'   => __( 'Loading proposed changes…', 'mjcdesigns-ai-proposal-studio' ),
		'empty'     => __( 'This proposal has no recorded Bricks changes.', 'mjcdesigns-ai-proposal-studio' ),
		'previous'  => __( 'Previous', 'mjcdesigns-ai-proposal-studio' ),
		'next'      => __( 'Next', 'mjcdesigns-ai-proposal-studio' ),
		'page'      => __( 'Change review page', 'mjcdesigns-ai-proposal-studio' ),
		'retry'     => __( 'Try again', 'mjcdesigns-ai-proposal-studio' ),
		'invalid'   => __( 'The change review could not be loaded. Try again.', 'mjcdesigns-ai-proposal-studio' ),
		'added'     => __( 'Added', 'mjcdesigns-ai-proposal-studio' ),
		'removed'   => __( 'Removed', 'mjcdesigns-ai-proposal-studio' ),
		'updated'   => __( 'Elements edited', 'mjcdesigns-ai-proposal-studio' ),
		'updated1'  => __( 'Element edited', 'mjcdesigns-ai-proposal-studio' ),
		'setting'   => __( 'Setting changed', 'mjcdesigns-ai-proposal-studio' ),
		'settings'  => __( 'changed settings', 'mjcdesigns-ai-proposal-studio' ),
		'moved'     => __( 'Moved', 'mjcdesigns-ai-proposal-studio' ),
		'reordered' => __( 'Child order changed', 'mjcdesigns-ai-proposal-studio' ),
		'before'    => __( 'Before', 'mjcdesigns-ai-proposal-studio' ),
		'after'     => __( 'Proposed', 'mjcdesigns-ai-proposal-studio' ),
		'notSet'    => __( 'Not present', 'mjcdesigns-ai-proposal-studio' ),
		'values'    => __( 'Recorded settings', 'mjcdesigns-ai-proposal-studio' ),
		'shortened' => __( 'Value shortened for display.', 'mjcdesigns-ai-proposal-studio' ),
	);
}
