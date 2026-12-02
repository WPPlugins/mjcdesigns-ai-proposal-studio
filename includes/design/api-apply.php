<?php

/**
 * Validated Bricks proposal operations and page writes.
 *
 * @package MJCDesignsAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Check setting. */
function mjcdesigns_ai_proposal_studio_allowed_setting( $key ) {
	if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_:-]{0,100}$/', $key ) ) {
		return false;
	}
	$base_key = explode( ':', $key, 2 )[0];
	// Custom attributes can carry inline styles and event handlers without using
	// a code control. Keep those authoring paths outside the proposal workflow.
	return ! in_array( $base_key, array( '_cssCustom', '_attributes' ), true )
		&& 0 !== strpos( $key, '_interactions' )
		&& ! preg_match( '/(php|javascript|html|code|svg)/i', $key );
}
/** Only rendered text controls may contain the small inline formatting set. */
function mjcdesigns_ai_proposal_studio_inline_text_control( $element_name, $setting ) {
	return 'text' === $setting && in_array( $element_name, array( 'text-basic', 'text' ), true );
}
/** Clean value. */
function mjcdesigns_ai_proposal_studio_clean_value( $value, $depth = 0, $allow_inline_text = false ) {
	if ( $depth > 12 ) {
		return new WP_Error( 'mjcdesigns_ai_value_depth', __( 'A proposed setting is nested too deeply.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	if ( is_string( $value ) ) {
		if ( preg_match( '/<(script|iframe|object|embed|svg|style)\b|javascript\s*:|data\s*:\s*text\/html|on[a-z]+\s*=/i', $value ) ) {
			return new WP_Error( 'mjcdesigns_ai_unsafe_value', __( 'A proposed value contains markup or executable content that is not supported.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		if ( $allow_inline_text ) {
			$allowed_tags = array(
				'strong' => array(),
				'em'     => array(),
				'a'      => array( 'href' => true ),
			);
			$clean_text   = wp_kses( $value, $allowed_tags, array( 'http', 'https', 'mailto' ) );
			if ( html_entity_decode( $clean_text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) !== html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) {
				return new WP_Error( 'mjcdesigns_ai_unsupported_inline_markup', __( 'Rendered text may contain only bold, italic, and safe links. Remove other markup or link attributes.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			return $clean_text;
		}
		return wp_strip_all_tags( $value );
	}
	if ( is_array( $value ) ) {
		$clean = array();
		foreach ( $value as $key => $item ) {
			$clean_item = mjcdesigns_ai_proposal_studio_clean_value( $item, $depth + 1 );
			if ( is_wp_error( $clean_item ) ) {
				return $clean_item;
			}
			$clean[ $key ] = $clean_item;
		}
		return $clean;
	}
	if ( is_numeric( $value ) || is_bool( $value ) || null === $value ) {
		return $value;
	}
	return new WP_Error( 'mjcdesigns_ai_unsupported_value', __( 'A proposed value format is not supported.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
}
/** Collect subtree ids. */
function mjcdesigns_ai_proposal_studio_collect_subtree_ids( $elements, $root_id, &$ids ) {
	$root_id = (string) $root_id;
	if ( isset( $ids[ $root_id ] ) ) {
		return;
	}
	$index = array();
	foreach ( $elements as $position => $element ) {
		if ( isset( $element['id'] ) ) {
			$index[ (string) $element['id'] ] = $position;
		}
	}
	if ( ! isset( $index[ $root_id ] ) ) {
		return;
	}
	$ids[ $root_id ] = true;
	$node            = $elements[ $index[ $root_id ] ];
	foreach ( (array) ( isset( $node['children'] ) ? $node['children'] : array() ) as $child_id ) {
		mjcdesigns_ai_proposal_studio_collect_subtree_ids( $elements, $child_id, $ids );
	}
}
/** Move element node. */
function mjcdesigns_ai_proposal_studio_move_element_node( &$elements, $element_id, $new_parent_id, $after_element_id = '', $before_element_id = '' ) {
	$index = array();
	foreach ( $elements as $position => $element ) {
		if ( isset( $element['id'] ) ) {
			$index[ (string) $element['id'] ] = $position;
		}
	}
	$element_id        = (string) $element_id;
	$new_parent_id     = in_array( (string) $new_parent_id, array( '', '0' ), true ) ? '0' : (string) $new_parent_id;
	$after_element_id  = (string) $after_element_id;
	$before_element_id = (string) $before_element_id;
	if ( $after_element_id && $before_element_id ) {
		return new WP_Error( 'mjcdesigns_ai_move_position', __( 'Choose either a before or after position for a move.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	if ( ! isset( $index[ $element_id ] ) ) {
		return new WP_Error( 'mjcdesigns_ai_move_missing', __( 'The element to move is no longer on this page.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$source_pos    = $index[ $element_id ];
	$source_parent = isset( $elements[ $source_pos ]['parent'] ) ? (string) $elements[ $source_pos ]['parent'] : '0';
	$moving_ids    = array();
	mjcdesigns_ai_proposal_studio_collect_subtree_ids( $elements, $element_id, $moving_ids );
	if ( '0' !== $new_parent_id ) {
		if ( ! isset( $index[ $new_parent_id ] ) || isset( $moving_ids[ $new_parent_id ] ) ) {
			return new WP_Error( 'mjcdesigns_ai_move_parent', __( 'The new parent is missing or is inside the element being moved.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		$parent_name = isset( $elements[ $index[ $new_parent_id ] ]['name'] ) ? (string) $elements[ $index[ $new_parent_id ] ]['name'] : '';
		if ( ! preg_match( '/(?:^|-)nested$|^(section|container|block|div|wrapper|slider)$/', $parent_name ) ) {
			return new WP_Error( 'mjcdesigns_ai_move_parent', __( 'The selected Bricks element cannot contain other elements.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
	}
	$position_reference = $after_element_id ? $after_element_id : $before_element_id;
	if ( $position_reference && ( ! isset( $index[ $position_reference ] ) || isset( $moving_ids[ $position_reference ] ) ) ) {
		return new WP_Error( 'mjcdesigns_ai_move_position', __( 'The requested position is invalid.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	if ( $position_reference ) {
		$reference_parent = isset( $elements[ $index[ $position_reference ] ]['parent'] ) ? (string) $elements[ $index[ $position_reference ] ]['parent'] : '0';
		if ( $reference_parent !== $new_parent_id ) {
			return new WP_Error( 'mjcdesigns_ai_move_position', __( 'The reference element is not at the requested destination level.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
	}
	$source = $elements[ $source_pos ];
	if ( $source_parent && '0' !== $source_parent && isset( $index[ $source_parent ] ) ) {
		$old_children                                     = isset( $elements[ $index[ $source_parent ] ]['children'] ) && is_array( $elements[ $index[ $source_parent ] ]['children'] ) ? $elements[ $index[ $source_parent ] ]['children'] : array();
		$elements[ $index[ $source_parent ] ]['children'] = array_values( array_diff( $old_children, array( $element_id ) ) );
	}
	$destination_children = array();
	if ( '0' !== $new_parent_id ) {
		$destination_children = isset( $elements[ $index[ $new_parent_id ] ]['children'] ) && is_array( $elements[ $index[ $new_parent_id ] ]['children'] ) ? array_values( $elements[ $index[ $new_parent_id ] ]['children'] ) : array();
		$destination_children = array_values( array_diff( $destination_children, array( $element_id ) ) );
		$insert_at            = count( $destination_children );
		if ( $after_element_id ) {
			$after_pos = array_search( $after_element_id, array_map( 'strval', $destination_children ), true );
			if ( false === $after_pos ) {
				return new WP_Error( 'mjcdesigns_ai_move_position', __( 'The requested position is not a child of the destination.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			$insert_at = $after_pos + 1;
		} elseif ( $before_element_id ) {
			$before_pos = array_search( $before_element_id, array_map( 'strval', $destination_children ), true );
			if ( false === $before_pos ) {
				return new WP_Error( 'mjcdesigns_ai_move_position', __( 'The requested position is not a child of the destination.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			$insert_at = $before_pos;
		}
			array_splice( $destination_children, $insert_at, 0, array( $element_id ) );
			$elements[ $index[ $new_parent_id ] ]['children'] = $destination_children;
	}
	$moving_nodes     = array_values(
		array_filter(
			$elements,
			function ( $node ) use ( $moving_ids ) {
				return isset( $node['id'] ) && isset( $moving_ids[ (string) $node['id'] ] );
			}
		)
	);
	$elements         = array_values(
		array_filter(
			$elements,
			function ( $node ) use ( $moving_ids ) {
				return ! isset( $node['id'] ) || ! isset( $moving_ids[ (string) $node['id'] ] );
			}
		)
	);
	$source['parent'] = '0' === $new_parent_id ? 0 : $new_parent_id;
	foreach ( $moving_nodes as &$node ) {
		if ( isset( $node['id'] ) && (string) $node['id'] === $element_id ) {
			$node = $source;
			break;
		}
	}
	unset( $node );
	$index = array();
	foreach ( $elements as $position => $node ) {
		if ( isset( $node['id'] ) ) {
			$index[ (string) $node['id'] ] = $position;
		}
	}
	$reference_id = $after_element_id;
	if ( ! $reference_id && '0' !== $new_parent_id && $destination_children ) {
		$reference_id = (string) end( $destination_children );
	}
	if ( $before_element_id && isset( $index[ $before_element_id ] ) ) {
		$insert_at = $index[ $before_element_id ];
	} elseif ( $reference_id && isset( $index[ $reference_id ] ) ) {
		$reference_ids = array();
		mjcdesigns_ai_proposal_studio_collect_subtree_ids( $elements, $reference_id, $reference_ids );
		$insert_at = 0;
		foreach ( array_keys( $reference_ids ) as $reference_sub_id ) {
			if ( isset( $index[ $reference_sub_id ] ) ) {
				$insert_at = max( $insert_at, $index[ $reference_sub_id ] + 1 );
			}
		}
	} elseif ( '0' !== $new_parent_id && isset( $index[ $new_parent_id ] ) ) {
		$insert_at = $index[ $new_parent_id ] + 1;
	} else {
		$insert_at = count( $elements );
	}
	array_splice( $elements, $insert_at, 0, $moving_nodes );
	return true;
}
/** Check registered Bricks control prerequisites for settings affected by a proposal. */
function mjcdesigns_ai_proposal_studio_validate_changed_control_requirements( $before, $after ) {
	if ( ! is_array( $before ) || ! is_array( $after ) ) {
		return true;
	}
	$before_by_id = array();
	foreach ( $before as $node ) {
		if ( is_array( $node ) && isset( $node['id'] ) ) {
			$before_by_id[ (string) $node['id'] ] = $node;
		}
	}
	foreach ( $after as $node ) {
		if ( ! is_array( $node ) || empty( $node['id'] ) || empty( $node['name'] ) ) {
			continue;
		}
		$id           = (string) $node['id'];
		$settings     = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
		$old_settings = isset( $before_by_id[ $id ]['settings'] ) && is_array( $before_by_id[ $id ]['settings'] ) ? $before_by_id[ $id ]['settings'] : array();
		$changed      = array();
		foreach ( array_unique( array_merge( array_keys( $old_settings ), array_keys( $settings ) ) ) as $setting_key ) {
			$old_value = array_key_exists( $setting_key, $old_settings ) ? $old_settings[ $setting_key ] : null;
			$new_value = array_key_exists( $setting_key, $settings ) ? $settings[ $setting_key ] : null;
			if ( wp_json_encode( $old_value ) !== wp_json_encode( $new_value ) ) {
				$changed[ (string) $setting_key ] = true;
			}
		}
		if ( ! $changed ) {
			continue;
		}
		$element_name = sanitize_key( (string) $node['name'] );
		$controls     = mjcdesigns_ai_proposal_studio_element_controls( $element_name );
		if ( is_wp_error( $controls ) ) {
			return $controls;
		}
		foreach ( $settings as $setting_key => $setting_value ) {
			$setting_key = (string) $setting_key;
			$control_key = false !== strpos( $setting_key, ':' ) ? strtok( $setting_key, ':' ) : $setting_key;
			if ( ! isset( $controls[ $control_key ]['required'] ) || ! is_array( $controls[ $control_key ]['required'] ) || 3 !== count( $controls[ $control_key ]['required'] ) ) {
				continue;
			}
			$required = array_values( $controls[ $control_key ]['required'] );
			if ( ! isset( $required[0], $required[1], $required[2] ) || ! is_string( $required[0] ) || ! is_string( $required[1] ) ) {
				continue;
			}
			$variant        = false !== strpos( $setting_key, ':' ) ? substr( $setting_key, strpos( $setting_key, ':' ) ) : '';
			$dependency_key = $required[0] . $variant;
			if ( ! array_key_exists( $dependency_key, $settings ) ) {
				$dependency_key = $required[0];
			}
			$control_changed    = isset( $changed[ $setting_key ] );
			$dependency_changed = isset( $changed[ $dependency_key ] );
			if ( ! $control_changed && ! $dependency_changed ) {
				continue;
			}
			if ( ! array_key_exists( $dependency_key, $settings ) ) {
				continue;
			}
			$actual          = $settings[ $dependency_key ];
			$expected_values = is_array( $required[2] ) ? $required[2] : array( $required[2] );
			$matches         = null;
			if ( in_array( $required[1], array( '=', '==' ), true ) ) {
				$matches = in_array( $actual, $expected_values, true );
			} elseif ( '!=' === $required[1] ) {
				$matches = ! in_array( $actual, $expected_values, true );
			}
			if ( null === $matches || $matches ) {
				continue;
			}
				$expected_label = implode(
					' or ',
					array_map(
						function ( $value ) {
							return is_scalar( $value ) ? (string) $value : wp_json_encode( $value );
						},
						$expected_values
					)
				);
			$control_label      = isset( $controls[ $control_key ]['label'] ) && is_string( $controls[ $control_key ]['label'] ) ? sanitize_text_field( $controls[ $control_key ]['label'] ) : $control_key;
			/* translators: 1: Bricks control label. 2: Bricks element name. 3: dependent setting key. 4: allowed prerequisite value or values. */
			return new WP_Error( 'mjcdesigns_ai_control_requirement', sprintf( __( 'The Bricks “%1$s” control on “%2$s” requires “%3$s” to be “%4$s” at the same breakpoint. Set that registered prerequisite or remove the dependent value.', 'mjcdesigns-ai-proposal-studio' ), $control_label, $element_name, $dependency_key, $expected_label ), array( 'status' => 400 ) );
		}
	}
	return true;
}

/** Apply operations. */
function mjcdesigns_ai_proposal_studio_apply_operations( $elements, $operations ) {
	mjcdesigns_ai_proposal_studio_normalize_existing_queries( $elements );
	$initial_elements = $elements;
	$index            = array();
	foreach ( $elements as $i => $element ) {
		if ( isset( $element['id'] ) ) {
			$index[ (string) $element['id'] ] = $i;
		}
	}
	$operation_number = 0;
	foreach ( $operations as $operation ) {
		++$operation_number;
		if ( ! is_array( $operation ) || empty( $operation['type'] ) ) {
			/* translators: %d: position of the malformed operation in the AI response. */
			$message = sprintf( __( 'Proposed change %d is missing its operation type. Use a typed add_element, set_setting, wrap_element, move_element, or remove_element operation.', 'mjcdesigns-ai-proposal-studio' ), $operation_number );
			return new WP_Error( 'mjcdesigns_ai_bad_operation', $message, array( 'status' => 400 ) );
		}
		if ( 'set_setting' === $operation['type'] ) {
			$id  = isset( $operation['element_id'] ) ? (string) $operation['element_id'] : '';
			$key = isset( $operation['setting'] ) ? (string) $operation['setting'] : '';
			if ( ! isset( $index[ $id ] ) || ! mjcdesigns_ai_proposal_studio_allowed_setting( $key ) || ! array_key_exists( 'value', $operation ) ) {
				return new WP_Error( 'mjcdesigns_ai_bad_setting', __( 'A proposed setting is unsupported or targets an unknown element.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			$element_name  = isset( $elements[ $index[ $id ] ]['name'] ) ? (string) $elements[ $index[ $id ] ]['name'] : '';
			$setting_value = 'query' === $key ? mjcdesigns_ai_proposal_studio_normalize_query_setting( $operation['value'] ) : $operation['value'];
			$key           = mjcdesigns_ai_proposal_studio_setting_key_for_element( $element_name, $key );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$setting_value = mjcdesigns_ai_proposal_studio_normalize_control_value( $element_name, $key, $setting_value );
			$control_key   = false !== strpos( $key, ':' ) ? strtok( $key, ':' ) : $key;
			$controls      = mjcdesigns_ai_proposal_studio_element_controls( $element_name );
			$control       = ! is_wp_error( $controls ) && isset( $controls[ $control_key ] ) ? $controls[ $control_key ] : array();
			$control_type  = isset( $control['type'] ) ? $control['type'] : ( isset( $control['controlType'] ) ? $control['controlType'] : '' );
			$current_value = isset( $elements[ $index[ $id ] ]['settings'][ $key ] ) ? $elements[ $index[ $id ] ]['settings'][ $key ] : null;
			$schema_check  = mjcdesigns_ai_proposal_studio_validate_setting_for_element( $element_name, $key, $setting_value );
			if ( is_wp_error( $schema_check ) ) {
				return $schema_check;
			}
			// Validate only the proposed typography properties. Existing Bricks
			// values may use richer color objects and remain unchanged by this edit.
			if ( 'typography' === strtolower( (string) $control_type ) && is_array( $current_value ) && is_array( $setting_value ) ) {
				$setting_value = mjcdesigns_ai_proposal_studio_merge_control_object( $current_value, $setting_value );
			}
			$value = mjcdesigns_ai_proposal_studio_clean_value( $setting_value, 0, mjcdesigns_ai_proposal_studio_inline_text_control( $element_name, $key ) );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			if ( is_string( $value ) && strlen( $value ) > 3000 ) {
				return new WP_Error( 'mjcdesigns_ai_value_long', __( 'A proposed setting value is too long.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			if ( ! is_string( $value ) && ! is_numeric( $value ) && ! is_bool( $value ) && ! is_array( $value ) && null !== $value ) {
				return new WP_Error( 'mjcdesigns_ai_bad_value', __( 'A proposed setting value has an unsupported format.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			if ( ! isset( $elements[ $index[ $id ] ]['settings'] ) || ! is_array( $elements[ $index[ $id ] ]['settings'] ) ) {
				$elements[ $index[ $id ] ]['settings'] = array();
			}
			$elements[ $index[ $id ] ]['settings'][ $key ] = $value;
		} elseif ( 'add_element' === $operation['type'] ) {
			$parent_id       = isset( $operation['parent_id'] ) ? (string) $operation['parent_id'] : '';
			$parent_name     = isset( $index[ $parent_id ] ) && isset( $elements[ $index[ $parent_id ] ]['name'] ) ? $elements[ $index[ $parent_id ] ]['name'] : '';
			$element         = isset( $operation['element'] ) && is_array( $operation['element'] ) ? $operation['element'] : array();
			$nestable_parent = (bool) preg_match( '/(?:^|-)nested$|^(section|container|block|div|wrapper|slider)$/', (string) $parent_name );
			$root_add        = in_array( $parent_id, array( '', '0' ), true ) && in_array( isset( $element['name'] ) ? sanitize_key( $element['name'] ) : '', array( 'section', 'container' ), true );
			if ( ( ! isset( $index[ $parent_id ] ) && ! $root_add ) || ( ! $nestable_parent && ! $root_add ) ) {
				return new WP_Error( 'mjcdesigns_ai_bad_element', __( 'A proposed element has an unsupported type or parent.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			$added         = 0;
			$added_root_id = '';
			$add_result    = mjcdesigns_ai_proposal_studio_add_element_node( $elements, $index, $parent_id, $element, $added, $added_root_id );
			if ( is_wp_error( $add_result ) ) {
				return $add_result;
			}
			$after_id  = isset( $operation['after_element_id'] ) ? (string) $operation['after_element_id'] : '';
			$before_id = isset( $operation['before_element_id'] ) ? (string) $operation['before_element_id'] : '';
			if ( $after_id || $before_id ) {
				$position_result = mjcdesigns_ai_proposal_studio_move_element_node( $elements, $added_root_id, $parent_id, $after_id, $before_id );
				if ( is_wp_error( $position_result ) ) {
					return $position_result;
				}
				$index = array();
				foreach ( $elements as $i => $el ) {
					if ( isset( $el['id'] ) ) {
						$index[ (string) $el['id'] ] = $i;
					}
				}
			}
		} elseif ( 'move_element' === $operation['type'] ) {
			$id          = isset( $operation['element_id'] ) ? (string) $operation['element_id'] : '';
			$parent_id   = isset( $operation['parent_id'] ) ? (string) $operation['parent_id'] : '0';
			$after_id    = isset( $operation['after_element_id'] ) ? (string) $operation['after_element_id'] : '';
			$before_id   = isset( $operation['before_element_id'] ) ? (string) $operation['before_element_id'] : '';
			$move_result = mjcdesigns_ai_proposal_studio_move_element_node( $elements, $id, $parent_id, $after_id, $before_id );
			if ( is_wp_error( $move_result ) ) {
				return $move_result;
			}
			$index = array();
			foreach ( $elements as $i => $el ) {
				if ( isset( $el['id'] ) ) {
					$index[ (string) $el['id'] ] = $i;
				}
			}
		} elseif ( 'wrap_element' === $operation['type'] ) {
			$id      = isset( $operation['element_id'] ) ? (string) $operation['element_id'] : '';
			$wrapper = isset( $operation['wrapper'] ) && is_array( $operation['wrapper'] ) ? $operation['wrapper'] : array();
			$name    = isset( $wrapper['name'] ) ? sanitize_key( $wrapper['name'] ) : '';
			if ( ! isset( $index[ $id ] ) || ! in_array( $name, mjcdesigns_ai_proposal_studio_registered_element_names(), true ) || ! preg_match( '/(?:^|-)nested$|^(section|container|block|div|wrapper|slider)$/', $name ) ) {
				return new WP_Error( 'mjcdesigns_ai_wrap_invalid', __( 'The requested wrapper or element is unavailable or cannot contain elements.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			$source_pos = $index[ $id ];
			$parent_id  = isset( $elements[ $source_pos ]['parent'] ) && '' !== (string) $elements[ $source_pos ]['parent'] ? (string) $elements[ $source_pos ]['parent'] : '0';
			$siblings   = array();
			if ( '0' === $parent_id || ! isset( $index[ $parent_id ] ) ) {
				foreach ( $elements as $item ) {
					if ( isset( $item['id'] ) && ( empty( $item['parent'] ) || '0' === (string) $item['parent'] ) ) {
						$siblings[] = (string) $item['id'];
					}
				}
			} else {
				$siblings = array_values( array_map( 'strval', (array) ( isset( $elements[ $index[ $parent_id ] ]['children'] ) ? $elements[ $index[ $parent_id ] ]['children'] : array() ) ) );
			}
			$sibling_pos         = array_search( $id, $siblings, true );
			$before_id           = false !== $sibling_pos && isset( $siblings[ $sibling_pos + 1 ] ) ? $siblings[ $sibling_pos + 1 ] : '';
			$after_id            = $before_id ? '' : ( false !== $sibling_pos && $sibling_pos > 0 ? $siblings[ $sibling_pos - 1 ] : '' );
			$wrapper['children'] = array();
			$added               = 0;
			$wrapper_id          = '';
			$add_result          = mjcdesigns_ai_proposal_studio_add_element_node( $elements, $index, $parent_id, $wrapper, $added, $wrapper_id );
			if ( is_wp_error( $add_result ) ) {
				return $add_result;
			}
			$index = array();
			foreach ( $elements as $i => $el ) {
				if ( isset( $el['id'] ) ) {
					$index[ (string) $el['id'] ] = $i;
				}
			}
			$move_result = mjcdesigns_ai_proposal_studio_move_element_node( $elements, $id, $wrapper_id );
			if ( is_wp_error( $move_result ) ) {
				return $move_result;
			}
			$position_result = mjcdesigns_ai_proposal_studio_move_element_node( $elements, $wrapper_id, $parent_id, $after_id, $before_id );
			if ( is_wp_error( $position_result ) ) {
				return $position_result;
			}
			$index = array();
			foreach ( $elements as $i => $el ) {
				if ( isset( $el['id'] ) ) {
					$index[ (string) $el['id'] ] = $i;
				}
			}
		} elseif ( 'remove_element' === $operation['type'] ) {
			$id = isset( $operation['element_id'] ) ? (string) $operation['element_id'] : '';
			if ( ! isset( $index[ $id ] ) ) {
				return new WP_Error( 'mjcdesigns_ai_bad_remove', __( 'A proposed removal targets an unknown element.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
			}
			$remove       = array( $id );
			$remove_count = count( $remove );
			for ( $cursor = 0; $cursor < $remove_count; $cursor++ ) {
				$pos = $index[ $remove[ $cursor ] ];
				foreach ( (array) ( isset( $elements[ $pos ]['children'] ) ? $elements[ $pos ]['children'] : array() ) as $child ) {
					if ( isset( $index[ $child ] ) ) {
						$remove[] = $child;
						++$remove_count;
					}
				}
			}
			$parent = isset( $elements[ $index[ $id ] ]['parent'] ) ? (string) $elements[ $index[ $id ] ]['parent'] : '';
			if ( isset( $index[ $parent ] ) && isset( $elements[ $index[ $parent ] ]['children'] ) ) {
				$elements[ $index[ $parent ] ]['children'] = array_values( array_diff( $elements[ $index[ $parent ] ]['children'], $remove ) );
			}
			$elements = array_values(
				array_filter(
					$elements,
					function ( $el ) use ( $remove ) {
						return ! in_array( isset( $el['id'] ) ? (string) $el['id'] : '', $remove, true );
					}
				)
			);
			$index    = array();
			foreach ( $elements as $i => $el ) {
				if ( isset( $el['id'] ) ) {
					$index[ (string) $el['id'] ] = $i;
				}
			}
		} else {
			return new WP_Error( 'mjcdesigns_ai_unknown_operation', __( 'The AI proposed a change type this plugin does not support.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
	}
	$requirements_check = mjcdesigns_ai_proposal_studio_validate_changed_control_requirements( $initial_elements, $elements );
	if ( is_wp_error( $requirements_check ) ) {
		return $requirements_check;
	}
	return $elements;
}

/** Execute Bricks' own write ability so builder permissions and revisions are honored. */
function mjcdesigns_ai_proposal_studio_write_with_bricks( $post_id, $elements, $expected_hash, $before_elements = null ) {
	if ( ! function_exists( 'wp_get_ability' ) ) {
		return new WP_Error( 'mjcdesigns_ai_abilities_api', __( 'Bricks AI editing requires the WordPress Abilities API (WordPress 7.0+) and Bricks 2.4 or later.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$ability = wp_get_ability( 'bricks/set-page-elements' );
	if ( ! $ability ) {
		return new WP_Error( 'mjcdesigns_ai_bricks_abilities', __( 'Enable Bricks AI abilities under Bricks → AI, then reload the editor.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$input = mjcdesigns_ai_proposal_studio_ability_input( $ability, $post_id, $elements, $expected_hash );
	if ( is_wp_error( $input ) ) {
		return $input;
	}
	$result = $ability->execute( $input );
	if ( is_wp_error( $result ) ) {
		$baseline = is_array( $before_elements ) ? $before_elements : mjcdesigns_ai_proposal_studio_elements( $post_id );
		if ( false !== stripos( $result->get_error_message(), 'CSS-generating setting' ) ) {
			$compatible = mjcdesigns_ai_proposal_studio_write_non_css_responsive_settings( $ability, $post_id, $baseline, $elements, $expected_hash );
			if ( null !== $compatible ) {
				return $compatible;
			}
		}
		// Bricks' set-page-elements currently rejects some registered responsive
		// controls because its ability validator only accepts CSS-generating keys.
		// Permit a metadata fallback only for isolated, schema-registered breakpoint
		// value changes; every structural or other content edit still uses Bricks.
		if ( false !== stripos( $result->get_error_message(), 'CSS-generating setting' ) && mjcdesigns_ai_proposal_studio_is_responsive_only_update( $baseline, $elements ) ) {
			$fresh = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			if ( ! hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $baseline ), mjcdesigns_ai_proposal_studio_elements_hash( $fresh['elements'] ) ) || ( '' !== $expected_hash && '' !== $fresh['bricks_hash'] && ! hash_equals( $expected_hash, $fresh['bricks_hash'] ) ) ) {
				return new WP_Error( 'mjcdesigns_ai_stale_fallback', __( 'The saved Bricks document changed during the update. Reload the editor before applying again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
			}
			$raw_before = mjcdesigns_ai_proposal_studio_elements( $post_id );
			$verified   = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
			if ( is_wp_error( $verified ) ) {
				return $verified;
			}
			if ( ! $raw_before || ! hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $baseline ), mjcdesigns_ai_proposal_studio_elements_hash( $verified['elements'] ) ) || ( '' !== $expected_hash && ! hash_equals( $expected_hash, $verified['bricks_hash'] ) ) ) {
				return new WP_Error( 'mjcdesigns_ai_stale_fallback', __( 'The saved Bricks document changed during the update. Reload the editor before applying again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
			}
			// The previous raw value makes this final metadata write conditional.
			$updated = update_post_meta( $post_id, mjcdesigns_ai_proposal_studio_meta_key(), wp_slash( $elements ), $raw_before );
			$saved   = mjcdesigns_ai_proposal_studio_elements( $post_id );
			if ( $updated && hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $elements ), mjcdesigns_ai_proposal_studio_elements_hash( $saved ) ) ) {
				mjcdesigns_ai_proposal_studio_set_bricks_editor_mode( $post_id, $elements );
				clean_post_cache( $post_id );
				return true;
			}
			return new WP_Error( 'mjcdesigns_ai_stale_fallback', __( 'The saved Bricks document changed during the update. Reload the editor before applying again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		return $result;
	}
	if ( null === $result || false === $result ) {
		return new WP_Error( 'mjcdesigns_ai_bricks_write', __( 'Bricks did not accept the page update. Check this user’s Bricks builder permissions and enabled AI abilities.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
	}
	// The set-page-elements ability writes the element array, but an empty page
	// may not yet have Bricks' editor-mode marker. Without it, frontend templates
	// can continue rendering the WordPress editor content until a manual builder save.
	mjcdesigns_ai_proposal_studio_set_bricks_editor_mode( $post_id, $elements );
	clean_post_cache( $post_id );
	return $result;
}

/** Let Bricks write the page, then add only registered non-CSS breakpoint values it rejects. */
function mjcdesigns_ai_proposal_studio_write_non_css_responsive_settings( $ability, $post_id, $before, $after, $expected_hash ) {
	$before_by_id = array();
	foreach ( $before as $node ) {
		if ( is_array( $node ) && isset( $node['id'] ) ) {
			$before_by_id[ (string) $node['id'] ] = $node;
		}
	}
	$compatible = $after;
	$deferred   = 0;
	foreach ( $compatible as $index => $node ) {
		if ( ! is_array( $node ) || ! isset( $node['id'], $node['name'], $node['settings'] ) || ! is_array( $node['settings'] ) ) {
			continue;
		}
		$id           = (string) $node['id'];
		$element_name = (string) $node['name'];
		$old_node     = isset( $before_by_id[ $id ] ) && $before_by_id[ $id ]['name'] === $element_name ? $before_by_id[ $id ] : array();
		$old_settings = isset( $old_node['settings'] ) && is_array( $old_node['settings'] ) ? $old_node['settings'] : array();
		$controls     = mjcdesigns_ai_proposal_studio_element_controls( $element_name );
		if ( is_wp_error( $controls ) ) {
			return $controls;
		}
		foreach ( $node['settings'] as $key => $value ) {
			if ( ! is_string( $key ) || false === strpos( $key, ':' ) || false !== strpos( $key, '|' ) || array_key_exists( $key, $old_settings ) ) {
				continue;
			}
			$base    = strtok( $key, ':' );
			$variant = substr( $key, strlen( $base ) + 1 );
			if ( false !== strpos( $variant, ':' ) || ! isset( $controls[ $base ] ) || ! is_array( $controls[ $base ] ) || ! empty( $controls[ $base ]['css'] ) ) {
				continue;
			}
			$breakpoint = mjcdesigns_ai_proposal_studio_resolve_breakpoint( $variant );
			if ( ! $breakpoint || ! empty( $breakpoint['base'] ) || ! mjcdesigns_ai_proposal_studio_control_supports_breakpoints( $element_name, $base, $controls[ $base ] ) ) {
				continue;
			}
			$valid = mjcdesigns_ai_proposal_studio_validate_setting_for_element( $element_name, $key, $value );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			$permission = isset( $controls[ $base ]['tab'] ) && 'style' === $controls[ $base ]['tab'] ? 'access_element_styles' : 'access_element_content';
			if ( ! class_exists( '\Bricks\Builder_Permissions' ) || ! \Bricks\Builder_Permissions::user_has_permission( $permission ) || ( $old_node && ! \Bricks\Builder_Permissions::user_has_permission( 'edit_element_' . $element_name ) ) ) {
				return new WP_Error( 'mjcdesigns_ai_bricks_setting_permission', __( 'Your Bricks builder permissions do not allow this responsive setting change.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
			}
			unset( $compatible[ $index ]['settings'][ $key ] );
			++$deferred;
		}
	}
	if ( ! $deferred ) {
		return null;
	}
	$fresh = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
	if ( is_wp_error( $fresh ) ) {
		return $fresh;
	}
	if ( ! hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $before ), mjcdesigns_ai_proposal_studio_elements_hash( $fresh['elements'] ) ) || ( '' !== $expected_hash && '' !== $fresh['bricks_hash'] && ! hash_equals( $expected_hash, $fresh['bricks_hash'] ) ) ) {
		return new WP_Error( 'mjcdesigns_ai_stale_compatible_write', __( 'The saved Bricks document changed during the update. Reload the editor before applying again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
	}
	$input = mjcdesigns_ai_proposal_studio_ability_input( $ability, $post_id, $compatible, $expected_hash );
	if ( is_wp_error( $input ) ) {
		return $input;
	}
	$result = $ability->execute( $input );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( null === $result || false === $result ) {
		return new WP_Error( 'mjcdesigns_ai_bricks_compatible_write', __( 'Bricks did not accept the page update.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
	}
	$written = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
	if ( is_wp_error( $written ) ) {
		return new WP_Error( 'mjcdesigns_ai_bricks_compatible_unverified', __( 'Bricks wrote the page, but the result could not be verified. Check the saved design before continuing.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
	}
	if ( ! hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $compatible ), mjcdesigns_ai_proposal_studio_elements_hash( $written['elements'] ) ) ) {
		$restored = mjcdesigns_ai_proposal_studio_rollback_compatible_write( $ability, $post_id, $before, $written['bricks_hash'] );
		$message  = $restored ? __( 'Bricks changed the proposed design during the update. The original saved design was restored; reload before trying again.', 'mjcdesigns-ai-proposal-studio' ) : __( 'Bricks changed the proposed design during the update, and automatic recovery failed. Check the saved design and recovery backup before continuing.', 'mjcdesigns-ai-proposal-studio' );
		return new WP_Error( 'mjcdesigns_ai_bricks_compatible_mismatch', $message, array( 'status' => 409 ) );
	}
	$raw_before = mjcdesigns_ai_proposal_studio_elements( $post_id );
	$verified   = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
	if ( is_wp_error( $verified ) ) {
		return new WP_Error( 'mjcdesigns_ai_bricks_compatible_unverified', __( 'Bricks wrote part of the proposed design, but the saved page could not be verified. Check the current design before continuing.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
	}
	if ( ! $raw_before || ! hash_equals( $written['bricks_hash'], $verified['bricks_hash'] ) || ! hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $compatible ), mjcdesigns_ai_proposal_studio_elements_hash( $verified['elements'] ) ) ) {
		return new WP_Error( 'mjcdesigns_ai_stale_compatible_write', __( 'The saved Bricks document changed during the update. Check the current design before trying again; part of this proposal may have been saved.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
	}
	// Bricks checked its digest; condition the deferred metadata write too.
	$updated = update_post_meta( $post_id, mjcdesigns_ai_proposal_studio_meta_key(), wp_slash( $after ), $raw_before );
	$saved   = mjcdesigns_ai_proposal_studio_elements( $post_id );
	if ( ! $updated || ! hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $after ), mjcdesigns_ai_proposal_studio_elements_hash( $saved ) ) ) {
		$latest = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
		if ( is_wp_error( $latest ) || ! hash_equals( $written['bricks_hash'], $latest['bricks_hash'] ) ) {
			return new WP_Error( 'mjcdesigns_ai_stale_compatible_write', __( 'The saved Bricks document changed during the update. Check the current design before trying again; part of this proposal may have been saved.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		$restored = mjcdesigns_ai_proposal_studio_rollback_compatible_write( $ability, $post_id, $before, $written['bricks_hash'] );
		$message  = $restored ? __( 'The responsive settings could not be saved. The original saved design was restored; reload before trying again.', 'mjcdesigns-ai-proposal-studio' ) : __( 'The responsive settings could not be saved, and automatic recovery failed. Check the saved design and recovery backup before continuing.', 'mjcdesigns-ai-proposal-studio' );
		return new WP_Error( 'mjcdesigns_ai_bricks_compatible_meta', $message, array( 'status' => 500 ) );
	}
	mjcdesigns_ai_proposal_studio_set_bricks_editor_mode( $post_id, $after );
	clean_post_cache( $post_id );
	return true;
}

/** Restore the original tree if Bricks' compatible write cannot be completed. */
function mjcdesigns_ai_proposal_studio_rollback_compatible_write( $ability, $post_id, $before, $expected_hash ) {
	$input = mjcdesigns_ai_proposal_studio_ability_input( $ability, $post_id, $before, $expected_hash );
	if ( is_wp_error( $input ) ) {
		return false;
	}
	$result = $ability->execute( $input );
	if ( is_wp_error( $result ) || null === $result || false === $result ) {
		return false;
	}
	$read = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
	return ! is_wp_error( $read ) && hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $before ), mjcdesigns_ai_proposal_studio_elements_hash( $read['elements'] ) );
}

/** Trigger WordPress' normal save hooks after Bricks writes element metadata outside the builder. */
function mjcdesigns_ai_proposal_studio_touch_document_after_bricks_write( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		clean_post_cache( $post_id );
		return false;
	}
	$modified     = current_time( 'mysql' );
	$modified_gmt = current_time( 'mysql', true );
	$result       = wp_update_post(
		array(
			'ID'                => $post->ID,
			'post_date'         => $post->post_date,
			'post_date_gmt'     => $post->post_date_gmt,
			'post_modified'     => $modified,
			'post_modified_gmt' => $modified_gmt,
			'edit_date'         => true,
		),
		true
	);
	clean_post_cache( $post_id );
	return ! is_wp_error( $result ) && (int) $result === (int) $post_id;
}

/** Confirm that every changed value is an explicitly responsive, registered Bricks control. */
function mjcdesigns_ai_proposal_studio_is_responsive_only_update( $before, $after ) {
	if ( ! is_array( $before ) || ! is_array( $after ) || count( $before ) !== count( $after ) ) {
		return false;
	}
	$old = array();
	$new = array();
	foreach ( $before as $node ) {
		if ( ! is_array( $node ) || ! isset( $node['id'] ) ) {
			return false;
		}
		$old[ (string) $node['id'] ] = $node;
	}
	foreach ( $after as $node ) {
		if ( ! is_array( $node ) || ! isset( $node['id'] ) ) {
			return false;
		}
		$new[ (string) $node['id'] ] = $node;
	}
	ksort( $old );
	ksort( $new );
	if ( array_keys( $old ) !== array_keys( $new ) ) {
		return false;
	}
	$changed = false;
	foreach ( $old as $id => $old_node ) {
		$new_node     = $new[ $id ];
		$old_settings = isset( $old_node['settings'] ) && is_array( $old_node['settings'] ) ? $old_node['settings'] : array();
		$new_settings = isset( $new_node['settings'] ) && is_array( $new_node['settings'] ) ? $new_node['settings'] : array();
		$old_other    = $old_node;
		$new_other    = $new_node;
		unset( $old_other['settings'], $new_other['settings'] );
		if ( $old_other !== $new_other ) {
			return false;
		}
		$keys         = array_unique( array_merge( array_keys( $old_settings ), array_keys( $new_settings ) ) );
		$changed_keys = array();
		foreach ( $keys as $key ) {
			$old_value = array_key_exists( $key, $old_settings ) ? $old_settings[ $key ] : null;
			$new_value = array_key_exists( $key, $new_settings ) ? $new_settings[ $key ] : null;
			if ( wp_json_encode( $old_value ) === wp_json_encode( $new_value ) ) {
				continue;
			}
			$changed_keys[] = (string) $key;
		}
		if ( ! $changed_keys ) {
			continue;
		}
		$element_name = isset( $old_node['name'] ) ? (string) $old_node['name'] : '';
		$controls     = mjcdesigns_ai_proposal_studio_element_controls( $element_name );
		if ( is_wp_error( $controls ) ) {
			return false;
		}
		$responsive_bases = array();
		foreach ( $changed_keys as $key ) {
			if ( false !== strpos( $key, ':' ) ) {
				$responsive_bases[ strtok( $key, ':' ) ] = true;
			}
		}
		foreach ( $changed_keys as $key ) {
			$new_value    = array_key_exists( $key, $new_settings ) ? $new_settings[ $key ] : null;
			$has_variant  = false !== strpos( $key, ':' );
			$base         = $has_variant ? strtok( $key, ':' ) : $key;
			$variant      = $has_variant ? substr( $key, strlen( $base ) + 1 ) : '';
			$breakpoint   = $has_variant ? mjcdesigns_ai_proposal_studio_resolve_breakpoint( $variant ) : null;
			$element_name = isset( $old_node['name'] ) ? (string) $old_node['name'] : '';
			// CSS controls should stay exclusively on Bricks' ability path. This
			// fallback is for non-CSS, element-specific controls such as perPage.
			if ( 0 === strpos( $base, '_' ) ) {
				return false;
			}
			if ( ! isset( $controls[ $base ] ) || ! mjcdesigns_ai_proposal_studio_control_supports_breakpoints( $element_name, $base, $controls[ $base ] ) ) {
				return false;
			}
			if ( $has_variant && ( ! $breakpoint || ! empty( $breakpoint['base'] ) ) ) {
				return false;
			}
			// A bare/base value is allowed only as part of the same responsive control
			// changing at one or more non-base breakpoints (e.g. desktop + tablet + mobile).
			if ( ! $has_variant && empty( $responsive_bases[ $base ] ) ) {
				return false;
			}
			if ( array_key_exists( $key, $new_settings ) ) {
				$valid = mjcdesigns_ai_proposal_studio_validate_setting_for_element( $element_name, (string) $key, $new_value );
				if ( is_wp_error( $valid ) ) {
					return false;
				}
			}
			$changed = true;
		}
	}
	return $changed;
}
