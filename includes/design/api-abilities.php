<?php

/** Optional, read-only Bricks abilities used to inform proposals. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The abilities used by the proposal workflow, beyond its required three. */
function mjcdesigns_ai_proposal_studio_context_abilities() {
	return array(
		'bricks/get-design-context'     => __( 'Site design context', 'mjcdesigns-ai-proposal-studio' ),
		'bricks/list-breakpoints'       => __( 'Responsive breakpoints', 'mjcdesigns-ai-proposal-studio' ),
		'bricks/list-element-types'     => __( 'Registered element types', 'mjcdesigns-ai-proposal-studio' ),
		'bricks/get-page-structure'     => __( 'Page structure', 'mjcdesigns-ai-proposal-studio' ),
		'bricks/get-page-settings'      => __( 'Page settings', 'mjcdesigns-ai-proposal-studio' ),
		'bricks/list-dynamic-data-tags' => __( 'Dynamic data tags', 'mjcdesigns-ai-proposal-studio' ),
		'bricks/list-query-loop-types'  => __( 'Query loop types', 'mjcdesigns-ai-proposal-studio' ),
	);
}

/** All Bricks abilities this plugin calls, grouped by their Bricks AI category. */
function mjcdesigns_ai_proposal_studio_tracked_abilities() {
	return array(
		'bricks/list-breakpoints'       => 'bricks-breakpoints',
		'bricks/get-design-context'     => 'bricks-design',
		'bricks/list-color-palettes'    => 'bricks-design',
		'bricks/list-global-variables'  => 'bricks-design',
		'bricks/list-global-classes'    => 'bricks-design',
		'bricks/list-components'        => 'bricks-design',
		'bricks/get-component'          => 'bricks-design',
		'bricks/list-theme-styles'      => 'bricks-design',
		'bricks/get-theme-styles'       => 'bricks-design',
		'bricks/get-page-structure'     => 'bricks-elements',
		'bricks/get-page-settings'      => 'bricks-elements',
		'bricks/get-page-elements'      => 'bricks-elements',
		'bricks/set-page-elements'      => 'bricks-elements',
		'bricks/list-element-types'     => 'bricks-reference',
		'bricks/get-element-schema'     => 'bricks-reference',
		'bricks/list-dynamic-data-tags' => 'bricks-reference',
		'bricks/list-query-loop-types'  => 'bricks-reference',
	);
}

/** Bricks registers disabled abilities as shims, so registration alone is not an enabled check. */
function mjcdesigns_ai_proposal_studio_ability_is_enabled( $name ) {
	return class_exists( '\\Bricks\\Abilities\\Manager' )
		&& \Bricks\Abilities\Manager::is_enabled()
		&& ! \Bricks\Abilities\Manager::is_ability_disabled( $name )
		&& function_exists( 'wp_get_ability' )
		&& (bool) wp_get_ability( $name );
}

/** Return availability for the current user without executing the abilities. */
function mjcdesigns_ai_proposal_studio_context_ability_status() {
	$statuses = array();
	foreach ( mjcdesigns_ai_proposal_studio_tracked_abilities() as $name => $category ) {
		$ability    = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
		$enabled    = $ability && ! is_wp_error( $ability ) && mjcdesigns_ai_proposal_studio_ability_is_enabled( $name );
		$statuses[] = array(
			'name'        => $name,
			'category'    => $ability && method_exists( $ability, 'get_category' ) ? $ability->get_category() : $category,
			'description' => $ability && method_exists( $ability, 'get_description' ) ? $ability->get_description() : '',
			'enabled'     => (bool) $enabled,
			'required'    => in_array( $name, array( 'bricks/get-page-elements', 'bricks/get-element-schema', 'bricks/set-page-elements' ), true ),
		);
	}
	return $statuses;
}

/**
 * A blog card layout alone does not ask Bricks to fetch live posts.
 *
 * @param string $prompt User's design request.
 * @return bool
 */
function mjcdesigns_ai_proposal_studio_query_loop_requested( $prompt ) {
	return (bool) preg_match( '/\b(query loops?|repeaters?|(?:posts?|products?|articles?) (?:grid|list|listing)|(?:latest|recent|existing) (?:blog )?(?:posts?|products?|articles?)|(?:show|display|list|fetch|pull) (?:the )?(?:blog )?(?:posts?|products?|articles?)|dynamic (?:blog|posts?|articles?)|blog posts?|blog feed|archives?)\b/i', $prompt );
}

/**
 * Detect whether the saved page or the request needs dynamic or query references.
 *
 * @param array  $elements Saved Bricks elements.
 * @param string $prompt   User's design request.
 * @return array
 */
function mjcdesigns_ai_proposal_studio_special_context_needed( $elements, $prompt ) {
	$dynamic = (bool) preg_match( '/\b(dynamic (?:data|tag|content)|custom fields?|acf|jetengine|metabox|woocommerce data)\b|\{[a-z_][a-z0-9_-]{1,80}\}/i', $prompt );
	$query   = mjcdesigns_ai_proposal_studio_query_loop_requested( $prompt )
		|| (bool) preg_match( '/\b(?:blogs?|articles?|posts?)\b/i', $prompt );
	foreach ( $elements as $element ) {
		$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
		if ( ! empty( $settings['hasLoop'] ) || ! empty( $settings['query'] ) ) {
			$query = true;
		}
		if ( ! $dynamic ) {
			$encoded = wp_json_encode( $settings );
			$dynamic = is_string( $encoded ) && (bool) preg_match( '/\{[a-z_][a-z0-9_-]{1,80}(?:[: @][^{}]{0,100})?\}/i', $encoded );
		}
		if ( $dynamic && $query ) {
			break;
		}
	}
	return array(
		'dynamic' => $dynamic,
		'query'   => $query,
	);
}

/** Fetch optional context. A disabled or denied ability never blocks generation. */
function mjcdesigns_ai_proposal_studio_optional_ability_context( $post_id, $elements, $prompt, $only_special = false ) {
	$context = array();
	if ( ! function_exists( 'wp_get_ability' ) ) {
		return $context;
	}
	$needed = mjcdesigns_ai_proposal_studio_special_context_needed( $elements, $prompt );
	$brief  = $only_special ? array() : mjcdesigns_ai_proposal_studio_design_brief( $prompt );
	foreach ( array_keys( mjcdesigns_ai_proposal_studio_context_abilities() ) as $name ) {
		if ( $only_special && ! in_array( $name, array( 'bricks/list-dynamic-data-tags', 'bricks/list-query-loop-types' ), true ) ) {
			continue;
		}
		// The detailed site brief already covers the design system. Keep the
		// overview ability as a fallback when those details are unavailable.
		if ( 'bricks/get-design-context' === $name && $brief ) {
			continue;
		}
		if ( ( 'bricks/list-dynamic-data-tags' === $name && ! $needed['dynamic'] ) || ( 'bricks/list-query-loop-types' === $name && ! $needed['query'] ) ) {
			continue;
		}
		if ( ! mjcdesigns_ai_proposal_studio_ability_is_enabled( $name ) ) {
			continue;
		}
		$ability = wp_get_ability( $name );
		if ( ! $ability || is_wp_error( $ability ) ) {
			continue;
		}
		$input = array();
		if ( 'bricks/get-design-context' === $name ) {
			$input = array(
				'responseFormat' => 'summary',
				'limit'          => 20,
			);
		} elseif ( 'bricks/list-element-types' === $name ) {
			$input = array( 'perPage' => 60 );
		} elseif ( 'bricks/get-page-structure' === $name ) {
			$input = array(
				'postId'   => $post_id,
				'maxDepth' => 4,
			);
		} elseif ( 'bricks/get-page-settings' === $name ) {
			$input = array( 'postId' => $post_id );
		} elseif ( 'bricks/list-dynamic-data-tags' === $name ) {
			$input = array(
				'postId'  => $post_id,
				'perPage' => 100,
			);
		}
		try {
			$result = $ability->execute( $input );
		} catch ( Throwable $error ) {
			continue;
		}
		if ( is_wp_error( $result ) || ! is_array( $result ) ) {
			continue;
		}
		// These abilities can return ownership metadata and complete catalogs.
		// The model only needs the design-facing summary; the original saved
		// elements and complete schemas remain on the server for validation.
		if ( 'bricks/list-breakpoints' === $name ) {
			$breakpoints = isset( $result['breakpoints'] ) && is_array( $result['breakpoints'] ) ? $result['breakpoints'] : array();
			$result      = array(
				'isMobileFirst' => ! empty( $result['isMobileFirst'] ),
				'baseKey'       => $result['baseKey'] ?? '',
				'breakpoints'   => array_values(
					array_map(
						static function ( $breakpoint ) {
							return array_intersect_key( $breakpoint, array_flip( array( 'key', 'label', 'width', 'base', 'paused' ) ) );
						},
						array_filter( $breakpoints, 'is_array' )
					)
				),
			);
		} elseif ( 'bricks/list-element-types' === $name ) {
			$items  = isset( $result['items'] ) && is_array( $result['items'] ) ? $result['items'] : array();
			$names  = array_map(
				static function ( $item ) {
					return is_array( $item ) && isset( $item['name'] ) ? (string) $item['name'] : '';
				},
				$items
			);
			$result = array(
				'names'   => array_values( array_filter( $names ) ),
				'hasMore' => ! empty( $result['hasMore'] ),
			);
		} elseif ( 'bricks/get-page-structure' === $name ) {
			$roots  = isset( $result['tree'] ) && is_array( $result['tree'] ) ? $result['tree'] : array();
			$result = array(
				'roots'       => array_values(
					array_map(
						static function ( $root ) {
							return array(
								'id'          => (string) ( $root['id'] ?? '' ),
								'name'        => (string) ( $root['name'] ?? '' ),
								'label'       => (string) ( $root['label'] ?? '' ),
								'child_count' => is_array( $root['children'] ?? null ) ? count( $root['children'] ) : 0,
							);
						},
						array_filter( array_slice( $roots, 0, 20 ), 'is_array' )
					)
				),
				'total_roots' => count( $roots ),
			);
		} elseif ( 'bricks/get-page-settings' === $name ) {
			$settings = isset( $result['settings'] ) && is_array( $result['settings'] ) ? $result['settings'] : array();
			$result   = array( 'settings' => array_intersect_key( $settings, array_flip( array( 'bodyClasses', 'headerDisabled', 'footerDisabled', 'disableLazyLoad', 'popupDisabled', 'siteLayout', 'siteBackground', 'contentMargin' ) ) ) );
		} elseif ( 'bricks/list-dynamic-data-tags' === $name ) {
			$items  = isset( $result['items'] ) && is_array( $result['items'] ) ? array_slice( $result['items'], 0, 80 ) : array();
			$result = array(
				'items'   => array_map(
					static function ( $item ) {
						return array(
							'tag'      => $item['tag'] ?? '',
							'provider' => $item['provider'] ?? '',
						);
					},
					$items
				),
				'total'   => $result['total'] ?? count( $items ),
				'limited' => ! empty( $result['hasMore'] ) || count( $items ) < ( $result['total'] ?? 0 ),
			);
		} elseif ( 'bricks/list-query-loop-types' === $name ) {
			$items  = isset( $result['items'] ) && is_array( $result['items'] ) ? array_slice( $result['items'], 0, 100 ) : array();
			$result = array(
				'items' => array_map(
					static function ( $item ) {
						return array(
							'objectType' => $item['objectType'] ?? '',
							'label'      => $item['label'] ?? '',
						);
					},
					$items
				),
			);
		}
		$encoded = wp_json_encode( $result );
		if ( false !== $encoded && strlen( $encoded ) <= 12000 ) {
			$context[ substr( $name, 7 ) ] = $result;
		}
	}
	if ( $brief ) {
		$context['site-design-brief'] = $brief;
	}
	return $context;
}

/** Execute an enabled read-only Bricks ability without blocking proposal generation. */
function mjcdesigns_ai_proposal_studio_read_design_ability( $name, $input = array() ) {
	if ( ! mjcdesigns_ai_proposal_studio_ability_is_enabled( $name ) ) {
		return array();
	}
	$ability = wp_get_ability( $name );
	if ( ! $ability || is_wp_error( $ability ) ) {
		return array();
	}
	try {
		$result = $ability->execute( $input );
	} catch ( Throwable $error ) {
		return array();
	}
	return is_array( $result ) && ! is_wp_error( $result ) ? $result : array();
}

/** Collect short visual values from an unconditional Theme Style. */
function mjcdesigns_ai_proposal_studio_collect_theme_values( $value, $path, &$values, $depth = 0 ) {
	if ( count( $values ) >= 15 || $depth > 5 ) {
		return;
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$key = (string) $key;
			if ( preg_match( '/(?:custom.?css|script|code|html|condition|url)/i', $key ) ) {
				continue;
			}
			mjcdesigns_ai_proposal_studio_collect_theme_values( $item, '' === $path ? $key : $path . '.' . $key, $values, $depth + 1 );
		}
		return;
	}
	if ( ! is_scalar( $value ) || ! preg_match( '/(?:font|typography|color|background|spacing|padding|margin|width|container|body|button|link)/i', $path ) ) {
		return;
	}
	$text = trim( (string) $value );
	if ( '' !== $text && strlen( $text ) <= 120 && ! preg_match( '/[<>]|url\s*\(/i', $text ) ) {
		$values[ $path ] = $text;
	}
}

/** A capped design-system brief; the user request remains the design authority. */
function mjcdesigns_ai_proposal_studio_design_brief( $prompt = '' ) {
	$brief    = array();
	$palettes = mjcdesigns_ai_proposal_studio_read_design_ability( 'bricks/list-color-palettes', array( 'perPage' => 4 ) );
	foreach ( array_slice( $palettes['items'] ?? array(), 0, 4 ) as $palette ) {
		if ( ! is_array( $palette ) ) {
			continue;
		}
		$colors = array();
		foreach ( array_slice( $palette['colors'] ?? array(), 0, 8 ) as $color ) {
			if ( is_array( $color ) && is_string( $color['raw'] ?? null ) && strlen( $color['raw'] ) <= 80 ) {
				$colors[] = array(
					'name'  => (string) ( $color['name'] ?? '' ),
					'value' => $color['raw'],
				);
			}
		}
		if ( $colors ) {
			$brief['palettes'][] = array(
				'name'   => (string) ( $palette['name'] ?? '' ),
				'colors' => $colors,
			);
		}
	}
	$variables = mjcdesigns_ai_proposal_studio_read_design_ability( 'bricks/list-global-variables', array( 'perPage' => 24 ) );
	foreach ( array_slice( $variables['items'] ?? array(), 0, 24 ) as $variable ) {
		if ( is_array( $variable ) && is_string( $variable['name'] ?? null ) && is_scalar( $variable['value'] ?? null ) && strlen( (string) $variable['value'] ) <= 100 ) {
			$brief['variables'][] = array(
				'name'  => $variable['name'],
				'value' => (string) $variable['value'],
			);
		}
	}
	$classes = mjcdesigns_ai_proposal_studio_read_design_ability( 'bricks/list-global-classes', array( 'perPage' => 24 ) );
	foreach ( array_slice( $classes['items'] ?? array(), 0, 24 ) as $class ) {
		if ( ! is_array( $class ) || ! is_string( $class['name'] ?? null ) ) {
			continue;
		}
		$values = array();
		mjcdesigns_ai_proposal_studio_collect_theme_values( $class['settings'] ?? array(), '', $values );
		$brief['global_classes'][] = array(
			'id'       => (string) ( $class['id'] ?? '' ),
			'name'     => $class['name'],
			'category' => (string) ( $class['category'] ?? '' ),
			'values'   => array_slice( $values, 0, 5, true ),
		);
	}
	$components           = mjcdesigns_ai_proposal_studio_read_design_ability( 'bricks/list-components', array( 'perPage' => 20 ) );
	$inspected_components = 0;
	foreach ( array_slice( $components['items'] ?? array(), 0, 12 ) as $component ) {
		if ( ! is_array( $component ) ) {
			continue;
		}
		$id    = (string) ( $component['id'] ?? '' );
		$label = (string) ( $component['label'] ?? '' );
		if ( '' === $id || '' === $label ) {
			continue;
		}
		$entry = array(
			'id'          => $id,
			'label'       => $label,
			'description' => substr( (string) ( $component['desc'] ?? '' ), 0, 180 ),
			'variants'    => array_slice(
				array_map(
					static function ( $variant ) {
						return (string) ( $variant['name'] ?? '' );
					},
					array_filter( $component['variants'] ?? array(), 'is_array' )
				),
				0,
				4
			),
		);
		if ( $inspected_components < 2 && '' !== $prompt && false !== stripos( $prompt, $label ) ) {
			$detail = mjcdesigns_ai_proposal_studio_read_design_ability( 'bricks/get-component', array( 'componentId' => $id ) );
			if ( $detail ) {
				++$inspected_components;
				$entry['structure'] = array_slice(
					array_map(
						static function ( $element ) {
							return array(
								'name'   => (string) ( $element['name'] ?? '' ),
								'parent' => (string) ( $element['parent'] ?? '' ),
							);
						},
						array_filter( $detail['component']['elements'] ?? array(), 'is_array' )
					),
					0,
					16
				);
			}
		}
		$brief['components'][] = $entry;
	}
	$style_list = mjcdesigns_ai_proposal_studio_read_design_ability( 'bricks/list-theme-styles', array( 'perPage' => 12 ) );
	foreach ( array_slice( $style_list['items'] ?? array(), 0, 12 ) as $style ) {
		if ( is_array( $style ) ) {
			$brief['theme_styles'][] = array(
				'id'         => (string) ( $style['id'] ?? '' ),
				'label'      => (string) ( $style['label'] ?? '' ),
				'conditions' => array_slice( is_array( $style['conditions'] ?? null ) ? $style['conditions'] : array(), 0, 3 ),
			);
		}
	}
	$styles = mjcdesigns_ai_proposal_studio_read_design_ability( 'bricks/get-theme-styles' );
	foreach ( $styles['styles'] ?? array() as $id => $style ) {
		if ( ! is_array( $style ) || ! empty( $style['conditions'] ) || count( $brief['theme_style_defaults'] ?? array() ) >= 2 ) {
			continue;
		}
		$full     = mjcdesigns_ai_proposal_studio_read_design_ability( 'bricks/get-theme-styles', array( 'style' => (string) $id ) );
		$settings = $full['styles'][ $id ]['settings'] ?? array();
		$values   = array();
		mjcdesigns_ai_proposal_studio_collect_theme_values( $settings, '', $values );
		if ( $values ) {
			$brief['theme_style_defaults'][] = array(
				'label'  => (string) ( $style['label'] ?? $id ),
				'values' => $values,
			);
		}
	}
	$encoded       = wp_json_encode( $brief );
	$encoded_bytes = is_string( $encoded ) ? strlen( $encoded ) : 0;
	while ( $encoded_bytes > 12000 ) {
		if ( ! empty( $brief['global_classes'] ) ) {
			array_pop( $brief['global_classes'] );
		} elseif ( ! empty( $brief['components'] ) ) {
			array_pop( $brief['components'] );
		} elseif ( ! empty( $brief['theme_styles'] ) ) {
			array_pop( $brief['theme_styles'] );
		} else {
			break;
		}
		$encoded       = wp_json_encode( $brief );
		$encoded_bytes = is_string( $encoded ) ? strlen( $encoded ) : 0;
	}
	return is_string( $encoded ) && strlen( $encoded ) <= 12000 ? $brief : array();
}

/** Collect dynamic tag names from native element setting values. */
function mjcdesigns_ai_proposal_studio_collect_dynamic_tags( $value, &$tags ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $item ) {
			mjcdesigns_ai_proposal_studio_collect_dynamic_tags( $item, $tags );
		}
	} elseif ( is_string( $value ) && preg_match_all( '/\{([a-z_][a-z0-9_-]{1,80})(?:[: @][^{}]{0,100})?\}/i', $value, $matches ) ) {
		foreach ( $matches[1] as $tag ) {
			$tags[ strtolower( $tag ) ] = true;
		}
	}
}

/** Summarize dynamic tags and query object types in a Bricks element tree. */
function mjcdesigns_ai_proposal_studio_special_references( $elements ) {
	$tags  = array();
	$types = array();
	foreach ( $elements as $element ) {
		$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
		mjcdesigns_ai_proposal_studio_collect_dynamic_tags( $settings, $tags );
		if ( isset( $settings['query']['objectType'] ) && is_string( $settings['query']['objectType'] ) ) {
			$types[ $settings['query']['objectType'] ] = true;
		}
	}
	return array(
		'tags'  => $tags,
		'types' => $types,
	);
}

/** Reject new bindings that are absent from Bricks' available catalogs. */
function mjcdesigns_ai_proposal_studio_validate_special_references( $original, $proposed, $context ) {
	$before       = mjcdesigns_ai_proposal_studio_special_references( $original );
	$after        = mjcdesigns_ai_proposal_studio_special_references( $proposed );
	$allowed_tags = array();
	foreach ( $context['list-dynamic-data-tags']['items'] ?? array() as $item ) {
		if ( isset( $item['tag'] ) && preg_match( '/^\{?([a-z_][a-z0-9_-]{1,80})/i', (string) $item['tag'], $match ) ) {
			$allowed_tags[ strtolower( $match[1] ) ] = true;
		}
	}
	foreach ( array_diff_key( $after['tags'], $before['tags'] ) as $tag => $unused ) {
		if ( 'echo' === $tag || ! isset( $allowed_tags[ $tag ] ) ) {
			/* translators: %s: Bricks dynamic data tag name. */
			return new WP_Error( 'mjcdesigns_ai_unavailable_dynamic_tag', sprintf( __( 'The proposed dynamic tag %s is not in the available Bricks tag list. No preview was created.', 'mjcdesigns-ai-proposal-studio' ), $tag ), array( 'status' => 422 ) );
		}
	}
	$allowed_types = array();
	foreach ( $context['list-query-loop-types']['items'] ?? array() as $item ) {
		if ( isset( $item['objectType'] ) && is_string( $item['objectType'] ) ) {
			$allowed_types[ $item['objectType'] ] = true;
		}
	}
	foreach ( array_diff_key( $after['types'], $before['types'] ) as $type => $unused ) {
		if ( ! isset( $allowed_types[ $type ] ) ) {
			/* translators: %s: Bricks query loop object type. */
			return new WP_Error( 'mjcdesigns_ai_unavailable_query_type', sprintf( __( 'The proposed query loop type %s is not available in Bricks. No preview was created.', 'mjcdesigns-ai-proposal-studio' ), $type ), array( 'status' => 422 ) );
		}
	}
	return true;
}
