<?php

/**
 * Bricks element and control schema validation.
 *
 * @package MJCDesignsAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Read the element names Bricks actually registered, including installed custom elements. */
function mjcdesigns_ai_proposal_studio_registered_element_names() {
	$names = array();
	$class = '\\Bricks\\Elements';
	if ( class_exists( $class ) && property_exists( $class, 'elements' ) ) {
		try {
			$property = new ReflectionProperty( $class, 'elements' );
			if ( $property->isStatic() && $property->isPublic() ) {
				$registered = $property->getValue();
				if ( is_array( $registered ) ) {
					foreach ( $registered as $key => $element ) {
						$name = is_string( $key ) ? $key : ( is_object( $element ) && isset( $element->name ) ? $element->name : '' );
						if ( is_string( $name ) && preg_match( '/^[a-z0-9-]+$/', $name ) && ! in_array( $name, array( 'code', 'svg', 'html', 'php' ), true ) ) {
							$names[] = $name;
						}
					}
				}
			}
		} catch ( Throwable $error ) {
			$names = array(); // Use the conservative fallback if Bricks hides its registry.
		}
	}
	if ( ! $names ) {
		$names = array( 'heading', 'text-basic', 'button', 'div', 'block', 'container', 'image' );
	}
	sort( $names );
	return array_values( array_unique( $names ) );
}

/** Resolve Bricks' complete live element schema, including canonical nestable children. */
function mjcdesigns_ai_proposal_studio_element_schema( $element_name ) {
	static $cache = array();
	$element_name = sanitize_key( $element_name );
	if ( isset( $cache[ $element_name ] ) ) {
		return $cache[ $element_name ];
	}
	if ( ! function_exists( 'wp_get_ability' ) ) {
		return new WP_Error( 'mjcdesigns_ai_schema_api', __( 'Bricks element schema lookup requires the WordPress Abilities API.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$ability = wp_get_ability( 'bricks/get-element-schema' );
	if ( ! $ability ) {
		return new WP_Error( 'mjcdesigns_ai_schema_ability', __( 'Bricks could not provide its element schema. Enable the “Get element schema” ability under Bricks → AI → Abilities.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$input_schema = $ability->get_input_schema();
	$properties   = isset( $input_schema['properties'] ) && is_array( $input_schema['properties'] ) ? $input_schema['properties'] : array();
	$input        = array();
	foreach ( $properties as $key => $definition ) {
		$normalized = strtolower( preg_replace( '/[^a-z]/i', '', $key ) );
		if ( in_array( $normalized, array( 'name', 'element', 'elementname', 'elementtype' ), true ) ) {
			$input[ $key ] = $element_name;
			break;
		}
	}
	$required = isset( $input_schema['required'] ) && is_array( $input_schema['required'] ) ? $input_schema['required'] : array();
	foreach ( $required as $key ) {
		if ( ! array_key_exists( $key, $input ) ) {
			return new WP_Error( 'mjcdesigns_ai_schema_input', __( 'This Bricks version uses an unsupported element-schema input.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
		}
	}
	$result = $ability->execute( $input );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( is_object( $result ) ) {
		$result = json_decode( wp_json_encode( $result ), true );
	}
	if ( ! is_array( $result ) ) {
		/* translators: %s: Bricks element name. */
		return new WP_Error( 'mjcdesigns_ai_schema_empty', sprintf( __( 'Bricks returned no schema for the “%s” element.', 'mjcdesigns-ai-proposal-studio' ), $element_name ), array( 'status' => 400 ) );
	}
	$cache[ $element_name ] = $result;
	return $result;
}
/** Resolve Bricks' registered controls from the cached complete schema. */
function mjcdesigns_ai_proposal_studio_element_controls( $element_name ) {
	static $cache = array();
	$element_name = sanitize_key( $element_name );
	if ( isset( $cache[ $element_name ] ) ) {
		return $cache[ $element_name ];
	}
	$result = mjcdesigns_ai_proposal_studio_element_schema( $element_name );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$controls = array();
	mjcdesigns_ai_proposal_studio_collect_element_controls( $result, $controls );
	if ( ! $controls ) {
		/* translators: %s: Bricks element name. */
		return new WP_Error( 'mjcdesigns_ai_schema_empty', sprintf( __( 'Bricks returned no setting controls for the “%s” element.', 'mjcdesigns-ai-proposal-studio' ), $element_name ), array( 'status' => 400 ) );
	}
	$cache[ $element_name ] = $controls;
	return $controls;
}
/** Find schema property. */
function mjcdesigns_ai_proposal_studio_find_schema_property( $schema, $property_name, $depth = 0 ) {
	if ( $depth > 16 || ! is_array( $schema ) ) {
		return null;
	}
	foreach ( $schema as $key => $value ) {
		if ( is_string( $key ) && 0 === strcasecmp( $key, $property_name ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			$found = mjcdesigns_ai_proposal_studio_find_schema_property( $value, $property_name, $depth + 1 );
			if ( null !== $found ) {
				return $found;
			}
		}
	}
	return null;
}
/** Collect element controls. */
function mjcdesigns_ai_proposal_studio_collect_element_controls( $data, &$controls, $depth = 0 ) {
	if ( $depth > 12 || ! is_array( $data ) ) {
		return;
	}
	foreach ( $data as $key => $value ) {
		if ( 'controls' === strtolower( (string) $key ) && is_array( $value ) ) {
			mjcdesigns_ai_proposal_studio_collect_control_entries( $value, $controls, $depth + 1 );
		} elseif ( is_array( $value ) ) {
			mjcdesigns_ai_proposal_studio_collect_element_controls( $value, $controls, $depth + 1 );
		}
	}
}
/** Collect control entries. */
function mjcdesigns_ai_proposal_studio_collect_control_entries( $entries, &$controls, $depth = 0 ) {
	if ( $depth > 12 || ! is_array( $entries ) ) {
		return;
	}
	foreach ( $entries as $key => $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$control_key = is_string( $key ) ? $key : ( isset( $entry['key'] ) ? $entry['key'] : ( isset( $entry['name'] ) ? $entry['name'] : '' ) );
		if ( '_interactions' !== $control_key && is_string( $control_key ) && preg_match( '/^[A-Za-z_][A-Za-z0-9_:-]{0,100}$/', $control_key ) && ( isset( $entry['type'] ) || isset( $entry['controlType'] ) ) ) {
			$type_value = isset( $entry['type'] ) ? $entry['type'] : ( isset( $entry['controlType'] ) ? $entry['controlType'] : '' );
			$type       = is_string( $type_value ) ? strtolower( $type_value ) : '';
			// Only typed native Bricks controls are writable by AI proposals.
			if ( 'code' !== $type && ! in_array( $control_key, array( '_cssCustom', '_attributes' ), true ) ) {
				$controls[ $control_key ] = $entry;
			}
		} else {
			mjcdesigns_ai_proposal_studio_collect_control_entries( $entry, $controls, $depth + 1 );
		}
	}
}
/** Return the documented value shape for Bricks controls with composite values. */
function mjcdesigns_ai_proposal_studio_control_value_shape( $type ) {
	$color   = array( '@type' => 'color' );
	$spacing = array(
		'top'    => 'string',
		'right'  => 'string',
		'bottom' => 'string',
		'left'   => 'string',
	);
	$shapes  = array(
		'typography'    => array(
			'font-family'     => 'string',
			'font-size'       => 'string',
			'font-weight'     => 'string|integer',
			'font-style'      => 'enum:normal|italic|oblique',
			'line-height'     => 'string',
			'letter-spacing'  => 'string',
			'text-align'      => 'enum:left|center|right|justify',
			'text-transform'  => 'enum:none|uppercase|lowercase|capitalize',
			'text-decoration' => 'string',
			'text-shadow'     => array(
				'values' => array(
					'@type'  => 'list',
					'@items' => array(
						'color' => $color,
						'h'     => 'string',
						'v'     => 'string',
						'blur'  => 'string',
					),
				),
			),
			'color'           => $color,
		),
		'spacing'       => $spacing,
		'border'        => array(
			'width'  => $spacing,
			'style'  => 'enum:none|solid|dashed|dotted|double|groove|ridge|inset|outset',
			'color'  => $color,
			'radius' => $spacing,
		),
		'background'    => array(
			'color'      => $color,
			'image'      => array(
				'id'             => 'string|integer',
				'filename'       => 'string',
				'url'            => 'string',
				'size'           => 'string',
				'full'           => 'string',
				'useDynamicData' => 'string',
			),
			'video'      => array(
				'source'    => 'enum:media|youtube|vimeo|url',
				'id'        => 'string|integer',
				'url'       => 'string',
				'youtubeId' => 'string',
				'vimeoId'   => 'string',
				'autoplay'  => 'boolean',
				'loop'      => 'boolean',
				'muted'     => 'boolean',
				'controls'  => 'boolean',
			),
			'size'       => 'string',
			'position'   => 'string',
			'repeat'     => 'enum:repeat|repeat-x|repeat-y|no-repeat',
			'attachment' => 'enum:scroll|fixed|local',
		),
		'box-shadow'    => array(
			'values' => array(
				'@type'  => 'list',
				'@items' => array(
					'inset'  => 'boolean',
					'color'  => $color,
					'h'      => 'string',
					'v'      => 'string',
					'blur'   => 'string',
					'spread' => 'string',
				),
			),
		),
		'text-shadow'   => array(
			'values' => array(
				'@type'  => 'list',
				'@items' => array(
					'color' => $color,
					'h'     => 'string',
					'v'     => 'string',
					'blur'  => 'string',
				),
			),
		),
		'transform'     => array(
			'translateX'  => 'string',
			'translateY'  => 'string',
			'translateZ'  => 'string',
			'scaleX'      => 'string',
			'scaleY'      => 'string',
			'scaleZ'      => 'string',
			'rotateX'     => 'string',
			'rotateY'     => 'string',
			'rotateZ'     => 'string',
			'skewX'       => 'string',
			'skewY'       => 'string',
			'perspective' => 'string',
		),
		'image'         => array(
			'id'             => 'string|integer',
			'filename'       => 'string',
			'url'            => 'string',
			'size'           => 'string',
			'full'           => 'string',
			'useDynamicData' => 'string',
		),
		'image-gallery' => array(
			'images' => array(
				'@type'  => 'list',
				'@items' => array(
					'id'             => 'string|integer',
					'filename'       => 'string',
					'url'            => 'string',
					'size'           => 'string',
					'full'           => 'string',
					'useDynamicData' => 'string',
				),
			),
		),
		'link'          => array(
			'type'         => 'string',
			'url'          => 'string',
			'postId'       => 'string|integer',
			'newTab'       => 'boolean',
			'rel'          => 'string',
			'title'        => 'string',
			'ariaLabel'    => 'string',
			'lightboxId'   => 'string',
			'lightboxType' => 'string',
		),
		'icon'          => array(
			'library' => 'string',
			'icon'    => 'string',
			'svg'     => array( '@type' => 'object-any' ),
		),
		'color'         => $color,
	);
	return isset( $shapes[ $type ] ) ? $shapes[ $type ] : null;
}
/** Store proposed colors in the object shape used by native Bricks controls. */
function mjcdesigns_ai_proposal_studio_normalize_color_shape( $value, $shape ) {
	if ( isset( $shape['@type'] ) && 'color' === $shape['@type'] ) {
		return is_string( $value ) && '' !== trim( $value ) ? array( 'raw' => $value ) : $value;
	}
	if ( ! is_array( $value ) || ! is_array( $shape ) ) {
		return $value;
	}
	if ( isset( $shape['@type'] ) && 'list' === $shape['@type'] ) {
		if ( ! mjcdesigns_ai_proposal_studio_is_list_array( $value ) ) {
			return $value;
		}
		foreach ( $value as $index => $item ) {
			$value[ $index ] = mjcdesigns_ai_proposal_studio_normalize_color_shape( $item, $shape['@items'] );
		}
		return $value;
	}
	foreach ( $value as $key => $item ) {
		if ( isset( $shape[ $key ] ) ) {
			$value[ $key ] = mjcdesigns_ai_proposal_studio_normalize_color_shape( $item, $shape[ $key ] );
		}
	}
	return $value;
}
/** Expand an unambiguous CSS spacing shorthand into Bricks' four-side object. */
function mjcdesigns_ai_proposal_studio_normalize_spacing_shape( $value ) {
	if ( is_string( $value ) ) {
		$single = trim( $value );
		if ( '' === $single ) {
			return $value;
		}
		$parts = array();
		$part  = '';
		$depth = 0;
		for ( $i = 0, $length = strlen( $single ); $i < $length; $i++ ) {
			$character = $single[ $i ];
			if ( '(' === $character ) {
				++$depth;
			} elseif ( ')' === $character ) {
				--$depth;
				if ( $depth < 0 ) {
					return $value;
				}
			}
			if ( 0 === $depth && preg_match( '/\s/', $character ) ) {
				if ( '' !== $part ) {
					$parts[] = $part;
					$part    = '';
				}
			} else {
				$part .= $character;
			}
		}
		if ( 0 !== $depth ) {
			return $value;
		}
		if ( '' !== $part ) {
			$parts[] = $part;
		}
		$value = $parts;
	} elseif ( 0 === $value || 0.0 === $value ) {
		$value = array( '0' );
	} elseif ( is_array( $value ) && ! mjcdesigns_ai_proposal_studio_is_list_array( $value ) && 1 === count( $value ) && isset( $value['value'] ) && is_string( $value['value'] ) ) {
		return mjcdesigns_ai_proposal_studio_normalize_spacing_shape( $value['value'] );
	}
	if ( ! is_array( $value ) || ! mjcdesigns_ai_proposal_studio_is_list_array( $value ) || count( $value ) < 1 || count( $value ) > 4 ) {
		return $value;
	}
	foreach ( $value as $part ) {
		if ( ! is_string( $part ) || '' === trim( $part ) ) {
			return $value;
		}
	}
	$top   = $value[0];
	$right = isset( $value[1] ) ? $value[1] : $top;
	return array(
		'top'    => $top,
		'right'  => $right,
		'bottom' => isset( $value[2] ) ? $value[2] : $top,
		'left'   => isset( $value[3] ) ? $value[3] : $right,
	);
}
/** Normalize common AI aliases to the documented Bricks control value format. */
function mjcdesigns_ai_proposal_studio_normalize_control_value( $element_name, $setting_key, $value ) {
	$controls = mjcdesigns_ai_proposal_studio_element_controls( $element_name );
	if ( is_wp_error( $controls ) ) {
		return $value;
	}
	$base_key = false !== strpos( $setting_key, ':' ) ? strtok( $setting_key, ':' ) : $setting_key;
	if ( ! isset( $controls[ $base_key ] ) ) {
		return $value;
	}
	$type_value = isset( $controls[ $base_key ]['type'] ) ? $controls[ $base_key ]['type'] : ( isset( $controls[ $base_key ]['controlType'] ) ? $controls[ $base_key ]['controlType'] : '' );
	$type       = strtolower( (string) $type_value );
	if ( 'spacing' === $type ) {
		$value = mjcdesigns_ai_proposal_studio_normalize_spacing_shape( $value );
	} elseif ( 'typography' === $type && is_array( $value ) ) {
		$aliases = array(
			'fontFamily'     => 'font-family',
			'fontSize'       => 'font-size',
			'fontWeight'     => 'font-weight',
			'fontStyle'      => 'font-style',
			'lineHeight'     => 'line-height',
			'letterSpacing'  => 'letter-spacing',
			'textAlign'      => 'text-align',
			'textTransform'  => 'text-transform',
			'textDecoration' => 'text-decoration',
		);
		foreach ( $aliases as $alias => $canonical ) {
			if ( array_key_exists( $alias, $value ) ) {
				if ( ! array_key_exists( $canonical, $value ) ) {
					$value[ $canonical ] = $value[ $alias ];
				}
				unset( $value[ $alias ] );
			}
		}
	} elseif ( 'link' === $type && is_array( $value ) && isset( $value['type'] ) && 'url' === $value['type'] ) {
		// Bricks names a regular URL link "external", not "url".
		$value['type'] = 'external';
	} elseif ( 'gradient' === $type && is_array( $value ) && array_key_exists( 'angle', $value ) ) {
		// Bricks stores the angle as a number without a CSS degree suffix.
		if ( is_string( $value['angle'] ) && preg_match( '/^\s*([+-]?(?:\d+(?:\.\d+)?|\.\d+))\s*deg\s*$/i', $value['angle'], $angle_match ) ) {
			$value['angle'] = $angle_match[1];
		} elseif ( is_int( $value['angle'] ) || is_float( $value['angle'] ) ) {
			$value['angle'] = (string) $value['angle'];
		}
	}
	$shape = mjcdesigns_ai_proposal_studio_control_value_shape( $type );
	return null !== $shape ? mjcdesigns_ai_proposal_studio_normalize_color_shape( $value, $shape ) : $value;
}
/** Merge a partial typography update while replacing list values such as text-shadow values. */
function mjcdesigns_ai_proposal_studio_merge_control_object( $current, $proposed ) {
	if ( ! is_array( $current ) || mjcdesigns_ai_proposal_studio_is_list_array( $current ) || ! is_array( $proposed ) || mjcdesigns_ai_proposal_studio_is_list_array( $proposed ) ) {
		return $proposed;
	}
	foreach ( $proposed as $key => $value ) {
		$current[ $key ] = isset( $current[ $key ] ) && is_array( $current[ $key ] ) && is_array( $value ) && ! mjcdesigns_ai_proposal_studio_is_list_array( $value )
			? mjcdesigns_ai_proposal_studio_merge_control_object( $current[ $key ], $value )
			: $value;
	}
	return $current;
}
/** Check whether list array. */
function mjcdesigns_ai_proposal_studio_is_list_array( $value ) {
	if ( ! is_array( $value ) ) {
		return false;
	}
	if ( array() === $value ) {
		return true;
	}
	return array_keys( $value ) === range( 0, count( $value ) - 1 );
}
/** Check a value against a compact control schema; reject unregistered object properties. */
function mjcdesigns_ai_proposal_studio_validate_control_shape( $value, $shape, $path = '' ) {
	if ( is_string( $shape ) ) {
		if ( 0 === strpos( $shape, 'enum:' ) ) {
			$allowed = explode( '|', substr( $shape, 5 ) );
			/* translators: %s: Bricks setting path, such as typography.fontSize. */
			return is_string( $value ) && in_array( $value, $allowed, true ) ? true : new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The value for “%s” is not one of the values registered by Bricks.', 'mjcdesigns-ai-proposal-studio' ), $path ) );
		}
		$types = explode( '|', $shape );
		foreach ( $types as $expected ) {
			if ( ( 'string' === $expected && is_string( $value ) ) || ( 'integer' === $expected && is_int( $value ) ) || ( 'boolean' === $expected && is_bool( $value ) ) || ( 'number' === $expected && is_numeric( $value ) ) ) {
				return true;
			}
		}
		/* translators: %s: Bricks setting path, such as typography.fontSize. */
		return new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The value for “%s” does not match the registered Bricks control value type.', 'mjcdesigns-ai-proposal-studio' ), $path ) );
	}
	if ( isset( $shape['@type'] ) && 'color' === $shape['@type'] ) {
		if ( is_string( $value ) || is_numeric( $value ) ) {
			return true;
		}
		if ( ! is_array( $value ) || mjcdesigns_ai_proposal_studio_is_list_array( $value ) || 1 !== count( $value ) ) {
			/* translators: %s: Bricks setting path that expects a color value. */
			return new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The color value for “%s” must be a CSS string or one Bricks color object.', 'mjcdesigns-ai-proposal-studio' ), $path ) );
		}
		$color_key = key( $value );
		if ( ! in_array( $color_key, array( 'hex', 'rgb', 'hsl', 'raw' ), true ) || ! is_string( $value[ $color_key ] ) ) {
			/* translators: %s: Bricks setting path that expects a color value. */
			return new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The color value for “%s” must use hex, rgb, hsl, or raw.', 'mjcdesigns-ai-proposal-studio' ), $path ) );
		}
		return true;
	}
	if ( isset( $shape['@type'] ) && 'object-any' === $shape['@type'] ) {
		/* translators: %s: Bricks setting path that expects an object. */
		return is_array( $value ) && ! mjcdesigns_ai_proposal_studio_is_list_array( $value ) ? true : new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The value for “%s” must be an object in the Bricks control format.', 'mjcdesigns-ai-proposal-studio' ), $path ) );
	}
	if ( isset( $shape['@type'] ) && 'list' === $shape['@type'] ) {
		if ( ! is_array( $value ) || ! mjcdesigns_ai_proposal_studio_is_list_array( $value ) ) {
			/* translators: %s: Bricks setting path that expects a list. */
			return new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The value for “%s” must be a list in the registered Bricks control format.', 'mjcdesigns-ai-proposal-studio' ), $path ) );
		}
		foreach ( $value as $index => $item ) {
			$check = mjcdesigns_ai_proposal_studio_validate_control_shape( $item, $shape['@items'], $path . '[' . $index . ']' );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		}
		return true;
	}
	if ( ! is_array( $value ) || mjcdesigns_ai_proposal_studio_is_list_array( $value ) ) {
		/* translators: %s: Bricks setting path that expects an object. */
		return new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The value for “%s” must be an object using Bricks’ documented property names.', 'mjcdesigns-ai-proposal-studio' ), $path ) );
	}
	foreach ( $value as $key => $item ) {
		if ( ! array_key_exists( $key, $shape ) ) {
			/* translators: 1: Unrecognized property key. 2: Bricks control path containing that property. */
			return new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( '“%1$s” is not a registered property inside the Bricks “%2$s” control.', 'mjcdesigns-ai-proposal-studio' ), (string) $key, $path ) );
		}
		$check = mjcdesigns_ai_proposal_studio_validate_control_shape( $item, $shape[ $key ], $path . '.' . $key );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
	}
	return true;
}
/** Keep page requests focused on controls used for native layout and content. */
function mjcdesigns_ai_proposal_studio_design_control_relevant( $key, $control, $prompt ) {
	$type = isset( $control['type'] ) ? $control['type'] : ( isset( $control['controlType'] ) ? $control['controlType'] : '' );
	if ( in_array( strtolower( (string) $type ), array( 'separator', 'heading', 'info', 'description' ), true ) ) {
		return false;
	}
	$design_terms   = array(
		'text',
		'content',
		'tag',
		'link',
		'image',
		'icon',
		'button',
		'background',
		'gradient',
		'color',
		'typography',
		'font',
		'border',
		'radius',
		'shadow',
		'padding',
		'margin',
		'width',
		'height',
		'size',
		'aspect',
		'objectfit',
		'display',
		'direction',
		'align',
		'justify',
		'gap',
		'grid',
		'flex',
		'column',
		'row',
		'overflow',
		'position',
		'opacity',
		'order',
		'zindex',
		'source',
		'media',
		'file',
		'src',
		'url',
		'alt',
		'caption',
		'query',
		'loop',
	);
	$normalized_key = strtolower( str_replace( array( '_', '-' ), '', $key ) );
	foreach ( $design_terms as $term ) {
		if ( false !== strpos( $normalized_key, $term ) ) {
			return true;
		}
	}
	$label = isset( $control['label'] ) && is_string( $control['label'] ) ? strtolower( $control['label'] ) : '';
	return '' !== $prompt && ( false !== strpos( $prompt, strtolower( $key ) ) || ( '' !== $label && false !== strpos( $prompt, $label ) ) );
}

/** Send each composite value shape once instead of repeating it for every control. */
function mjcdesigns_ai_proposal_studio_shared_control_value_shapes( $schemas ) {
	$shapes = array();
	foreach ( $schemas as $element_schema ) {
		foreach ( $element_schema as $control ) {
			if ( ! is_array( $control ) || empty( $control['value_shape'] ) || ! is_string( $control['value_shape'] ) ) {
				continue;
			}
			$type            = $control['value_shape'];
			$shapes[ $type ] = mjcdesigns_ai_proposal_studio_control_value_shape( $type );
		}
	}
	return $shapes;
}

/** Process element schemas. */
function mjcdesigns_ai_proposal_studio_relevant_element_schemas( $elements, $prompt, $compact = false ) {
	$names      = array();
	$registered = mjcdesigns_ai_proposal_studio_registered_element_names();
	// Visual requests need the core element schemas even when the existing page
	// and the user's wording do not explicitly mention those element names.
	foreach ( array( 'section', 'container', 'block', 'div', 'heading', 'text-basic', 'image', 'button', 'icon' ) as $base_name ) {
		if ( in_array( $base_name, $registered, true ) ) {
			$names[] = $base_name;
		}
	}
	foreach ( $elements as $element ) {
		$name = isset( $element['name'] ) ? (string) $element['name'] : '';
		if ( in_array( $name, $registered, true ) ) {
			$names[] = $name;
		}
	}
	$prompt = strtolower( $prompt );
	foreach ( $registered as $name ) {
		$terms = explode( '-', str_replace( '_', '-', $name ) );
		foreach ( $terms as $term ) {
			if ( strlen( $term ) >= 3 && false !== strpos( $prompt, $term ) ) {
				$names[] = $name;
				break;
			}
		}
	}
	if ( preg_match( '/\b(query|loop|blog|blogs|post|posts|article|articles|masonry|grid|testimonial|testimonials|review|reviews)\b/', $prompt ) ) {
		foreach ( array( 'container', 'block', 'section', 'div', 'posts', 'heading', 'text-basic', 'image', 'button' ) as $layout_name ) {
			if ( in_array( $layout_name, $registered, true ) ) {
				$names[] = $layout_name;
			}
		}
	}
	if ( preg_match( '/\b(contact|form|inquiry|enquiry)\b/', $prompt ) && in_array( 'form', $registered, true ) ) {
		$names[] = 'form';
	}
	$names   = array_values( array_unique( $names ) );
	$schemas = array();
	foreach ( array_slice( $names, 0, 35 ) as $name ) {
		$compact_controls = $compact && in_array( $name, array( 'section', 'container', 'block', 'div', 'heading', 'text-basic', 'image', 'button', 'icon' ), true );
		$controls         = mjcdesigns_ai_proposal_studio_element_controls( $name );
		if ( is_wp_error( $controls ) ) {
			return $controls;
		}
		if ( $compact_controls ) {
			$included = array();
			foreach ( $controls as $key => $control ) {
				if ( mjcdesigns_ai_proposal_studio_design_control_relevant( $key, $control, $prompt ) ) {
					$included[ $key ] = true;
				}
			}
			// Keep prerequisites for selected controls, even when their key is not
			// a visual term. The AI needs both controls to satisfy Bricks rules.
			do {
				$previous_count = count( $included );
				foreach ( array_keys( $included ) as $key ) {
					$required = isset( $controls[ $key ]['required'] ) ? $controls[ $key ]['required'] : array();
					if ( is_array( $required ) && isset( $required[0] ) && is_string( $required[0] ) && isset( $controls[ $required[0] ] ) ) {
						$included[ $required[0] ] = true;
					}
				}
				$included_count = count( $included );
			} while ( $included_count > $previous_count );
			$controls = array_intersect_key( $controls, $included );
		}
		$schemas[ $name ] = array();
		$full_schema      = mjcdesigns_ai_proposal_studio_element_schema( $name );
		if ( is_wp_error( $full_schema ) ) {
			return $full_schema;
		}
		$nestable_children = mjcdesigns_ai_proposal_studio_find_schema_property( $full_schema, 'nestableChildren' );
		if ( null !== $nestable_children ) {
			$schemas[ $name ]['__nestableChildren'] = $nestable_children;
		}
		foreach ( $controls as $key => $control ) {
			$summary = array( 'type' => isset( $control['type'] ) ? $control['type'] : ( isset( $control['controlType'] ) ? $control['controlType'] : 'value' ) );
			if ( 'text' === $key && in_array( $name, array( 'heading', 'text-basic', 'text', 'button', 'button-nested', 'nav-link' ), true ) ) {
				$summary['rendered_content'] = true;
			}
			$css_properties = array();
			if ( isset( $control['css'] ) ) {
				mjcdesigns_ai_proposal_studio_collect_control_css_properties( $control['css'], $css_properties );
			}
			if ( $css_properties && ! $compact_controls ) {
				$summary['css_properties'] = array_values( array_unique( $css_properties ) );
			}
			if ( isset( $control['unit'] ) && is_string( $control['unit'] ) && '' !== $control['unit'] ) {
				$summary['unit'] = $control['unit'];
			}
			if ( isset( $control['units'] ) && is_array( $control['units'] ) ) {
				$summary['units'] = mjcdesigns_ai_proposal_studio_is_list_array( $control['units'] ) ? array_values( array_filter( $control['units'], 'is_string' ) ) : array_values( array_filter( array_keys( $control['units'] ), 'is_string' ) );
			}
			if ( isset( $control['unitless'] ) && is_bool( $control['unitless'] ) ) {
				$summary['unitless'] = $control['unitless'];
			}
			$type_value = isset( $control['type'] ) ? $control['type'] : ( isset( $control['controlType'] ) ? $control['controlType'] : '' );
			if ( 'gradient' === strtolower( (string) $type_value ) ) {
				$summary['angle_format'] = 'When setting angle, use a unitless numeric string from 0 to 360, for example {"angle":"90"}; never use "90deg".';
			}
			if ( 'number' === strtolower( (string) $type_value ) && $css_properties ) {
				$unitless_properties               = array( 'opacity', 'z-index', 'font-weight', 'line-height', 'order', 'flex', 'flex-grow', 'flex-shrink', 'animation-iteration-count', 'column-count', 'fill-opacity', 'stroke-opacity', 'zoom', 'scale' );
				$requires_unit                     = (bool) array_diff( $css_properties, $unitless_properties );
				$summary['requires_explicit_unit'] = isset( $control['unitless'] ) && true === $control['unitless'] ? false : $requires_unit;
				if ( $summary['requires_explicit_unit'] && ! $compact_controls ) {
					$summary['value_format'] = 'CSS dimension string with an explicit unit suffix, for example "100%", "1200px", or "2rem"; this remains a string even though the control type is number';
				}
			}
			$value_shape = mjcdesigns_ai_proposal_studio_control_value_shape( strtolower( (string) $summary['type'] ) );
			if ( null !== $value_shape ) {
				$summary['value_shape'] = strtolower( (string) $summary['type'] );
			}
			if ( mjcdesigns_ai_proposal_studio_control_supports_breakpoints( $name, $key, $control ) ) {
				$summary['supports_breakpoints'] = true;
			}
			if ( 0 === strpos( $key, '_' ) ) {
				$summary['supports_responsive_and_state_variants'] = true;
			}
			$required = isset( $control['required'] ) ? $control['required'] : null;
			// Bricks also uses nested arrays for combined requirements. Only describe a simple condition here.
			if (
				is_array( $required )
				&& 3 === count( $required )
				&& isset( $required[0], $required[1], $required[2] )
				&& is_string( $required[0] )
				&& is_string( $required[1] )
			) {
				$summary['required_when'] = array(
					'setting'  => $required[0],
					'operator' => $required[1],
					'value'    => $required[2],
				);
			}
			if ( isset( $control['label'] ) && is_string( $control['label'] ) ) {
				$summary['label'] = sanitize_text_field( $control['label'] );
			}
			$options = isset( $control['options'] ) && is_array( $control['options'] ) ? $control['options'] : ( isset( $control['values'] ) && is_array( $control['values'] ) ? $control['values'] : array() );
			if ( 'direction' === strtolower( (string) $type_value ) && ! $options ) {
				$options = array_fill_keys( array( 'row', 'row-reverse', 'column', 'column-reverse' ), '' );
			}
			if ( $options ) {
				$summary['allowed_values'] = array_slice( array_keys( $options ), 0, 30 );
			}
			$schemas[ $name ][ $key ] = $summary;
		}
	}
	return $schemas;
}
/** Process definitions. */
function mjcdesigns_ai_proposal_studio_breakpoint_definitions() {
	$defaults   = array(
		array(
			'key'   => 'desktop',
			'label' => 'Desktop',
			'base'  => true,
			'width' => 1279,
		),
		array(
			'key'   => 'tablet_portrait',
			'label' => 'Tablet portrait',
			'base'  => false,
			'width' => 991,
		),
		array(
			'key'   => 'mobile_landscape',
			'label' => 'Mobile landscape',
			'base'  => false,
			'width' => 767,
		),
		array(
			'key'   => 'mobile_portrait',
			'label' => 'Mobile portrait',
			'base'  => false,
			'width' => 478,
		),
	);
	$registered = array();
	if ( class_exists( '\Bricks\Breakpoints' ) && is_callable( array( '\Bricks\Breakpoints', 'get_breakpoints' ) ) ) {
		$registered = \Bricks\Breakpoints::get_breakpoints();
	} elseif ( class_exists( '\Bricks\Database' ) && is_callable( array( '\Bricks\Database', 'get_setting' ) ) && \Bricks\Database::get_setting( 'customBreakpoints', false ) ) {
		$registered = get_option( 'bricks_breakpoints', array() );
	}
	if ( ! is_array( $registered ) || ! $registered ) {
		return $defaults;
	}
	$breakpoints = array();
	foreach ( $registered as $index => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$key = isset( $item['key'] ) ? (string) $item['key'] : ( is_string( $index ) ? $index : '' );
		if ( '' === $key || ! preg_match( '/^[a-z][a-z0-9_-]{0,60}$/', $key ) ) {
			continue;
		}
		$breakpoints[] = array(
			'key'           => $key,
			'label'         => isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : $key,
			'base'          => ! empty( $item['base'] ),
			'width'         => isset( $item['width'] ) ? absint( $item['width'] ) : 0,
			'width_builder' => isset( $item['widthBuilder'] ) ? absint( $item['widthBuilder'] ) : 0,
			'paused'        => ! empty( $item['paused'] ),
		);
	}
	return $breakpoints ? $breakpoints : $defaults;
}
/** Process summary. */
function mjcdesigns_ai_proposal_studio_breakpoint_summary() {
	return array_map(
		function ( $breakpoint ) {
			return array_filter(
				array(
					'key'   => $breakpoint['key'],
					'label' => $breakpoint['label'],
					'base'  => $breakpoint['base'],
					'width' => $breakpoint['width'] ? $breakpoint['width'] : null,
				),
				function ( $value ) {
						return null !== $value;
				}
			);
		},
		mjcdesigns_ai_proposal_studio_breakpoint_definitions()
	);
}
/** Resolve breakpoint. */
function mjcdesigns_ai_proposal_studio_resolve_breakpoint( $requested ) {
	$requested   = sanitize_key( str_replace( ' ', '_', strtolower( (string) $requested ) ) );
	$breakpoints = mjcdesigns_ai_proposal_studio_breakpoint_definitions();
	foreach ( $breakpoints as $breakpoint ) {
		if ( $breakpoint['key'] === $requested ) {
			return $breakpoint;
		}
	}
	$aliases = array(
		'desktop' => array( 'desktop' ),
		'tablet'  => array( 'tablet_portrait', 'tablet_landscape' ),
		'mobile'  => array( 'mobile_portrait', 'mobile_landscape' ),
	);
	if ( isset( $aliases[ $requested ] ) ) {
		foreach ( $aliases[ $requested ] as $candidate ) {
			foreach ( $breakpoints as $breakpoint ) {
				if ( $breakpoint['key'] === $candidate ) {
					return $breakpoint;
				}
			}
		}
		foreach ( $breakpoints as $breakpoint ) {
			if ( false !== strpos( strtolower( $breakpoint['label'] ), $requested ) ) {
				return $breakpoint;
			}
		}
	}
	return null;
}
/** Process supports breakpoints. */
function mjcdesigns_ai_proposal_studio_control_supports_breakpoints( $element_name, $key, $control ) {
	if ( 0 === strpos( (string) $key, '_' ) ) {
		return true;
	}
	foreach ( array( 'breakpoints', 'supportsBreakpoints', 'supports_breakpoints', 'responsive' ) as $flag ) {
		if ( isset( $control[ $flag ] ) && ( true === $control[ $flag ] || 1 === $control[ $flag ] || ( is_array( $control[ $flag ] ) && $control[ $flag ] ) ) ) {
			return true;
		}
	}
	// Bricks documents these slider-nested controls as breakpoint responsive.
	$slider_controls = array( 'direction', 'keyboard', 'height', 'gap', 'perPage', 'perMove', 'speed', 'focus' );
	return 'slider-nested' === $element_name && in_array( $key, $slider_controls, true );
}
/** Process key for element. */
function mjcdesigns_ai_proposal_studio_setting_key_for_element( $element_name, $key ) {
	$controls = mjcdesigns_ai_proposal_studio_element_controls( $element_name );
	if ( is_wp_error( $controls ) ) {
		return $controls;
	}
	if ( array_key_exists( $key, $controls ) ) {
		return $key;
	}
	// Translate the common AI spelling only when this element registers the
	// equivalent Bricks direction control. Never write an unregistered key.
	$key_parts = explode( ':', (string) $key );
	if ( '_flexDirection' === $key_parts[0] ) {
		foreach ( array( '_direction', 'direction' ) as $direction_key ) {
			if ( array_key_exists( $direction_key, $controls ) ) {
				$key = $direction_key . ( isset( $key_parts[1] ) ? ':' . implode( ':', array_slice( $key_parts, 1 ) ) : '' );
				break;
			}
		}
	}
	if ( array_key_exists( $key, $controls ) ) {
		return $key;
	}
	// Bricks calls the general layout gap control _gridGap, not the generic _gap.
	if ( '_gap' === $key && array_key_exists( '_gridGap', $controls ) ) {
		return '_gridGap';
	}
	if ( 0 === strpos( $key, '_gap:' ) && array_key_exists( '_gridGap', $controls ) ) {
		$key = '_gridGap' . substr( $key, strlen( '_gap' ) );
	}
	if ( false !== strpos( $key, ':' ) ) {
		$parts = explode( ':', $key );
		$base  = array_shift( $parts );
		if ( array_key_exists( $base, $controls ) ) {
			$is_css               = 0 === strpos( $base, '_' );
			$control              = $controls[ $base ];
			$supports_breakpoints = mjcdesigns_ai_proposal_studio_control_supports_breakpoints( $element_name, $base, $control );
			$suffix               = mjcdesigns_ai_proposal_studio_normalize_setting_variants( $parts, $supports_breakpoints, $is_css );
			if ( false !== $suffix ) {
				return '' === $suffix ? $base : $base . ':' . $suffix;
			}
		}
	}
	/* translators: 1: Bricks setting key, 2: Bricks element name. */
	return new WP_Error( 'mjcdesigns_ai_invalid_element_setting', sprintf( __( 'Bricks does not register “%1$s” for the “%2$s” element.', 'mjcdesigns-ai-proposal-studio' ), $key, $element_name ), array( 'status' => 400 ) );
}
/** Prevent AI proposals from overriding Bricks global Container widths with max-width. */
function mjcdesigns_ai_proposal_studio_validate_container_width_setting( $element_name, $key, $value ) {
	if ( 'container' !== sanitize_key( (string) $element_name ) ) {
		return true;
	}
	$parts = explode( ':', (string) $key );
	$base  = strtolower( (string) reset( $parts ) );
	if ( preg_match( '/^_?max[-_]?width$/', $base ) || ( '_csscustom' === $base && is_string( $value ) && preg_match( '/\bmax-width\s*:/i', $value ) ) ) {
		return new WP_Error( 'mjcdesigns_ai_container_max_width', __( 'Do not set max-width on a Bricks Container. Preserve the site-wide Container width setting and use a fluid layout or an appropriate child element instead.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	return true;
}
/** Collect CSS properties emitted by a Bricks control, including nested rules. */
function mjcdesigns_ai_proposal_studio_collect_control_css_properties( $value, &$properties, $depth = 0 ) {
	if ( $depth > 10 || ! is_array( $value ) ) {
		return;
	}
	foreach ( $value as $key => $item ) {
		if ( 'property' === $key && is_string( $item ) ) {
			$properties[] = strtolower( $item );
		} elseif ( is_array( $item ) ) {
			mjcdesigns_ai_proposal_studio_collect_control_css_properties( $item, $properties, $depth + 1 );
		}
	}
}
/** Require explicit units for dimensional CSS number controls so values like 100 cannot become 100px accidentally. */
function mjcdesigns_ai_proposal_studio_validate_css_number_units( $control, $key, $value ) {
	$type = isset( $control['type'] ) ? $control['type'] : ( isset( $control['controlType'] ) ? $control['controlType'] : '' );
	if ( 'number' !== strtolower( (string) $type ) ) {
		return true;
	}
	$properties = array();
	if ( isset( $control['css'] ) ) {
		mjcdesigns_ai_proposal_studio_collect_control_css_properties( $control['css'], $properties );
	}
	$unitless_properties = array( 'opacity', 'z-index', 'font-weight', 'line-height', 'order', 'flex', 'flex-grow', 'flex-shrink', 'animation-iteration-count', 'column-count', 'fill-opacity', 'stroke-opacity', 'zoom', 'scale' );
	$requires_unit       = false;
	foreach ( $properties as $property ) {
		if ( ! in_array( $property, $unitless_properties, true ) ) {
			$requires_unit = true;
			break;
		}
	}
	$has_unit_config = ( isset( $control['unit'] ) && is_string( $control['unit'] ) && '' !== $control['unit'] ) || ( isset( $control['units'] ) && ! empty( $control['units'] ) );
	if ( $properties && ! $requires_unit ) {
		return true;
	}
	if ( ! $requires_unit && ! $has_unit_config ) {
		return true;
	}
	if ( isset( $control['unitless'] ) && true === $control['unitless'] ) {
		return true;
	}
	if ( is_numeric( $value ) ) {
		if ( 0.0 === (float) $value ) {
			return true;
		}
		/* translators: %s: Bricks CSS setting key that needs an explicit CSS unit. */
		return new WP_Error( 'mjcdesigns_ai_missing_css_unit', sprintf( __( 'The CSS value for “%s” needs an explicit unit, such as %%, px, em, or rem. Use a value like “100%%” when full width is intended; a bare 100 is not 100%%.', 'mjcdesigns-ai-proposal-studio' ), $key ), array( 'status' => 400 ) );
	}
	if ( ! is_string( $value ) ) {
		return true;
	}
	$value = trim( $value );
	if ( '' === $value ) {
		return true;
	}
	if ( is_numeric( $value ) ) {
		if ( 0.0 === (float) $value ) {
			return true;
		}
		/* translators: %s: Bricks CSS setting key that needs an explicit CSS unit. */
		return new WP_Error( 'mjcdesigns_ai_missing_css_unit', sprintf( __( 'The CSS value for “%s” needs an explicit unit, such as %%, px, em, or rem. Use a value like “100%%” when full width is intended; a bare 100 is not 100%%.', 'mjcdesigns-ai-proposal-studio' ), $key ), array( 'status' => 400 ) );
	}
	if ( preg_match( '/^var\(/i', $value ) || ( preg_match( '/^(?:calc|min|max|clamp)\(/i', $value ) && preg_match( '/(?:\d+(?:\.\d*)?|\.\d+)\s*(?:%|[a-z]+)/i', $value ) ) || in_array( strtolower( $value ), array( 'auto', 'none', 'min-content', 'max-content', 'fit-content', 'inherit', 'initial', 'unset' ), true ) ) {
		return true;
	}
	if ( preg_match( '/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)\s*([a-z%]+)$/i', $value, $matches ) ) {
		$unit             = strtolower( trim( $matches[1] ) );
		$registered_units = array();
		if ( isset( $control['units'] ) && is_array( $control['units'] ) && $control['units'] ) {
			$registered_units = mjcdesigns_ai_proposal_studio_is_list_array( $control['units'] ) ? array_map( 'strtolower', array_map( 'strval', $control['units'] ) ) : array_map( 'strtolower', array_map( 'strval', array_keys( $control['units'] ) ) );
		}
		$common_units  = array( 'px', '%', 'em', 'rem', 'vw', 'vh', 'vmin', 'vmax', 'ch', 'ex', 'cm', 'mm', 'in', 'pt', 'pc', 'svh', 'lvh', 'dvh', 'svw', 'lvw', 'dvw', 'fr', 'lh', 'rlh', 'cap', 'ic', 's', 'ms', 'deg' );
		$allowed_units = $registered_units ? array_unique( $registered_units ) : $common_units;
		if ( in_array( $unit, $allowed_units, true ) ) {
			return true;
		}
	}
	/* translators: %s: Bricks CSS setting key that needs an explicit CSS unit. */
	return new WP_Error( 'mjcdesigns_ai_missing_css_unit', sprintf( __( 'The CSS value for “%s” needs an explicit supported unit, such as %%, px, em, or rem. Use a value like “100%%” when full width is intended; a bare 100 is not 100%%.', 'mjcdesigns-ai-proposal-studio' ), $key ), array( 'status' => 400 ) );
}
/** Normalize setting variants. */
function mjcdesigns_ai_proposal_studio_normalize_setting_variants( $parts, $supports_breakpoints, $supports_states ) {
	if ( ! is_array( $parts ) || count( $parts ) < 1 || count( $parts ) > 2 ) {
		return false;
	}
	$parts      = array_values( array_map( 'strval', $parts ) );
	$states     = array( 'hover', 'focus', 'focus-visible', 'focus-within', 'active', 'visited', 'checked', 'disabled', 'enabled', 'before', 'after', 'first-child', 'last-child', 'only-child' );
	$breakpoint = mjcdesigns_ai_proposal_studio_resolve_breakpoint( $parts[0] );
	if ( 1 === count( $parts ) ) {
		if ( $breakpoint && $supports_breakpoints ) {
			return ! empty( $breakpoint['base'] ) ? '' : $breakpoint['key'];
		}
		if ( $supports_states && in_array( $parts[0], $states, true ) ) {
			return $parts[0];
		}
	}
	if ( 2 === count( $parts ) && $breakpoint && $supports_breakpoints && $supports_states && in_array( $parts[1], $states, true ) && empty( $breakpoint['base'] ) ) {
		return $breakpoint['key'] . ':' . $parts[1];
	}
	return false;
}
/** Bricks' query control requires an objectType even when AI omits it. */
function mjcdesigns_ai_proposal_studio_normalize_query_setting( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	if ( empty( $value['objectType'] ) ) {
		$type                = isset( $value['type'] ) ? sanitize_key( (string) $value['type'] ) : '';
		$value['objectType'] = in_array( $type, array( 'term', 'terms' ), true ) ? 'term' : ( in_array( $type, array( 'user', 'users' ), true ) ? 'user' : 'post' );
	} else {
		$type                = sanitize_key( (string) $value['objectType'] );
		$value['objectType'] = array(
			'posts' => 'post',
			'terms' => 'term',
			'users' => 'user',
		)[ $type ] ?? $type;
	}
	return $value;
}
/** Normalize existing queries. */
function mjcdesigns_ai_proposal_studio_normalize_existing_queries( &$elements ) {
	foreach ( $elements as &$element ) {
		if ( isset( $element['settings']['query'] ) && is_array( $element['settings']['query'] ) ) {
			$element['settings']['query'] = mjcdesigns_ai_proposal_studio_normalize_query_setting( $element['settings']['query'] );
		}
	}
	unset( $element );
}
/** Normalize element settings. */
function mjcdesigns_ai_proposal_studio_normalize_element_settings( &$node ) {
	if ( ! is_array( $node ) ) {
		return;
	}
	$name = isset( $node['name'] ) ? sanitize_key( $node['name'] ) : '';
	if ( $name && isset( $node['settings'] ) && is_array( $node['settings'] ) ) {
		$settings = array();
		foreach ( $node['settings'] as $key => $value ) {
			if ( 'query' === (string) $key ) {
				$value = mjcdesigns_ai_proposal_studio_normalize_query_setting( $value );
			}
			$resolved = mjcdesigns_ai_proposal_studio_setting_key_for_element( $name, (string) $key );
			if ( ! is_wp_error( $resolved ) ) {
				$value = mjcdesigns_ai_proposal_studio_normalize_control_value( $name, $resolved, $value );
			}
			$settings[ is_wp_error( $resolved ) ? $key : $resolved ] = $value;
		}
		$node['settings'] = $settings;
	}
	if ( isset( $node['children'] ) && is_array( $node['children'] ) ) {
		foreach ( $node['children'] as &$child ) {
			mjcdesigns_ai_proposal_studio_normalize_element_settings( $child );
		}
		unset( $child );
	}
}
/** Put a generated grid span on a registered layout wrapper, never on an image that lacks that control. */
function mjcdesigns_ai_proposal_studio_rehome_image_grid_span( &$node ) {
	if ( ! is_array( $node ) ) {
		return;
	}
	if ( isset( $node['children'] ) && is_array( $node['children'] ) ) {
		foreach ( $node['children'] as &$child ) {
			mjcdesigns_ai_proposal_studio_rehome_image_grid_span( $child );
		}
		unset( $child );
	}
	if ( 'image' !== ( isset( $node['name'] ) ? sanitize_key( $node['name'] ) : '' ) || ! isset( $node['settings'] ) || ! is_array( $node['settings'] ) || ! array_key_exists( '_gridItemColumnSpan', $node['settings'] ) ) {
		return;
	}
	$image_check = mjcdesigns_ai_proposal_studio_validate_setting_for_element( 'image', '_gridItemColumnSpan', $node['settings']['_gridItemColumnSpan'] );
	if ( ! is_wp_error( $image_check ) ) {
		return;
	}
	$container_check = mjcdesigns_ai_proposal_studio_validate_setting_for_element( 'container', '_gridItemColumnSpan', $node['settings']['_gridItemColumnSpan'] );
	if ( is_wp_error( $container_check ) ) {
		return;
	}
	$span = $node['settings']['_gridItemColumnSpan'];
	unset( $node['settings']['_gridItemColumnSpan'] );
	$image_node = $node;
	$node       = array(
		'name'     => 'container',
		'settings' => array( '_gridItemColumnSpan' => $span ),
		'children' => array( $image_node ),
		'label'    => 'Image layout item',
	);
}
/** Normalize proposal settings. */
function mjcdesigns_ai_proposal_studio_normalize_proposal_settings( &$operations, $elements ) {
	$index = array();
	foreach ( $elements as $element ) {
		if ( isset( $element['id'], $element['name'] ) ) {
			$index[ (string) $element['id'] ] = (string) $element['name'];
		}
	}
	foreach ( $operations as &$operation ) {
		if ( ! is_array( $operation ) ) {
			continue;
		}
		if ( 'set_setting' === ( isset( $operation['type'] ) ? $operation['type'] : '' ) && isset( $operation['element_id'], $operation['setting'] ) && isset( $index[ (string) $operation['element_id'] ] ) ) {
			if ( 'query' === (string) $operation['setting'] && array_key_exists( 'value', $operation ) ) {
				$operation['value'] = mjcdesigns_ai_proposal_studio_normalize_query_setting( $operation['value'] );
			}
			$resolved = mjcdesigns_ai_proposal_studio_setting_key_for_element( $index[ (string) $operation['element_id'] ], (string) $operation['setting'] );
			if ( ! is_wp_error( $resolved ) ) {
				$operation['setting'] = $resolved;
				if ( array_key_exists( 'value', $operation ) ) {
					$operation['value'] = mjcdesigns_ai_proposal_studio_normalize_control_value( $index[ (string) $operation['element_id'] ], $resolved, $operation['value'] );
				}
			}
		} elseif ( 'add_element' === ( isset( $operation['type'] ) ? $operation['type'] : '' ) && isset( $operation['element'] ) ) {
			mjcdesigns_ai_proposal_studio_normalize_element_settings( $operation['element'] );
			mjcdesigns_ai_proposal_studio_rehome_image_grid_span( $operation['element'] );
		}
	}
	unset( $operation );
}
/**
 * Keep native style values from becoming an arbitrary stylesheet or asset loader.
 *
 * This is a boundary check, not a CSS parser. Native variables, sizing functions,
 * and dynamic tags remain supported. Structured media is checked separately
 * against the saved document's assets before a proposal can be previewed.
 *
 * @param mixed $value Proposed native style value.
 * @param int   $depth Current nesting depth.
 * @return true|WP_Error
 */
function mjcdesigns_ai_proposal_studio_validate_native_style_value( $value, $depth = 0 ) {
	if ( $depth > 12 ) {
		return new WP_Error( 'mjcdesigns_ai_value_depth', __( 'A proposed setting is nested too deeply.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			if ( in_array( $key, array( 'image', 'images', 'media', 'video' ), true ) ) {
				continue;
			}
			$check = mjcdesigns_ai_proposal_studio_validate_native_style_value( $item, $depth + 1 );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		}
		return true;
	}
	if ( ! is_string( $value ) ) {
		return true;
	}
	// Remove only bounded tag tokens. CSS delimiters cannot be hidden in a tag.
	$literal = preg_replace( '/\{[a-z_][a-z0-9_-]{1,80}(?:[: @][^{};<>]{0,100})?\}/i', '', $value );
	if ( false !== strpbrk( $literal, ';{}\\' ) || preg_match( '/\/\*|\*\/|(?:url|image-set|expression)\s*\(/i', $literal ) ) {
		return new WP_Error( 'mjcdesigns_ai_unsafe_style_value', __( 'A proposed style value contains custom CSS syntax or an embedded asset URL. Use native Bricks controls and saved page images instead.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	return true;
}

/** Validate setting for element. */
function mjcdesigns_ai_proposal_studio_validate_setting_for_element( $element_name, $key, $value = null ) {
	if ( ! mjcdesigns_ai_proposal_studio_allowed_setting( $key ) ) {
		return new WP_Error( 'mjcdesigns_ai_bad_setting', __( 'The proposed setting name is not supported.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$container_width_check = mjcdesigns_ai_proposal_studio_validate_container_width_setting( $element_name, $key, $value );
	if ( is_wp_error( $container_width_check ) ) {
		return $container_width_check;
	}
	$controls = mjcdesigns_ai_proposal_studio_element_controls( $element_name );
	if ( is_wp_error( $controls ) ) {
		return $controls;
	}
	$resolved_key = mjcdesigns_ai_proposal_studio_setting_key_for_element( $element_name, $key );
	if ( is_wp_error( $resolved_key ) ) {
		return $resolved_key;
	}
	$control_key      = false !== strpos( $resolved_key, ':' ) ? strtok( $resolved_key, ':' ) : $resolved_key;
	$control          = $controls[ $control_key ];
	$type_value       = isset( $control['type'] ) ? $control['type'] : ( isset( $control['controlType'] ) ? $control['controlType'] : '' );
	$type             = is_string( $type_value ) ? strtolower( $type_value ) : '';
	$is_media_control = in_array( $type, array( 'image', 'image-gallery', 'link', 'icon' ), true );
	if ( ! $is_media_control && ( 0 === strpos( $control_key, '_' ) || ! empty( $control['css'] ) ) ) {
		$style_check = mjcdesigns_ai_proposal_studio_validate_native_style_value( $value );
		if ( is_wp_error( $style_check ) ) {
			return $style_check;
		}
	}
	$unit_check = mjcdesigns_ai_proposal_studio_validate_css_number_units( $control, $resolved_key, $value );
	if ( is_wp_error( $unit_check ) ) {
		return $unit_check;
	}
	if ( 'gradient' === $type && is_array( $value ) && array_key_exists( 'angle', $value ) ) {
		$angle = $value['angle'];
		if ( ! is_string( $angle ) || ! preg_match( '/^(?:\d+(?:\.\d+)?|\.\d+)$/', $angle ) || (float) $angle > 360 ) {
			return new WP_Error( 'mjcdesigns_ai_invalid_gradient_angle', __( 'A Bricks gradient angle must be a numeric string from 0 to 360 without “deg”, such as “90”.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
	}
	$shape = mjcdesigns_ai_proposal_studio_control_value_shape( $type );
	if ( null !== $shape && null !== $value ) {
		$normalized_value = mjcdesigns_ai_proposal_studio_normalize_control_value( $element_name, $resolved_key, $value );
		$shape_check      = mjcdesigns_ai_proposal_studio_validate_control_shape( $normalized_value, $shape, $resolved_key );
		if ( is_wp_error( $shape_check ) ) {
			return $shape_check;
		}
	}
	$scalar_types = array( 'align-items', 'checkbox', 'code', 'datepicker', 'direction', 'editor', 'number', 'radio', 'select', 'text', 'text-align', 'text-decoration', 'text-transform', 'textarea' );
	if ( in_array( $type, $scalar_types, true ) && is_array( $value ) ) {
		$label = isset( $control['label'] ) && is_string( $control['label'] ) ? sanitize_text_field( $control['label'] ) : $key;
		/* translators: 1: Bricks control label, 2: Bricks element name, 3: expected value type. */
		return new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The “%1$s” control on the “%2$s” element expects a single %3$s, not an object or list.', 'mjcdesigns-ai-proposal-studio' ), $label, $element_name, 'direction' === $type ? __( 'string such as “row”', 'mjcdesigns-ai-proposal-studio' ) : __( 'scalar value', 'mjcdesigns-ai-proposal-studio' ) ), array( 'status' => 400 ) );
	}
	if ( null !== $value && ! is_array( $value ) ) {
		$valid_scalar = ( in_array( $type, array( 'checkbox' ), true ) && ( is_bool( $value ) || 0 === $value || 1 === $value ) )
			|| ( in_array( $type, array( 'number' ), true ) && ( is_numeric( $value ) || is_string( $value ) ) )
			|| ( in_array( $type, array( 'direction', 'radio', 'select', 'text', 'textarea', 'editor', 'datepicker', 'text-align', 'text-decoration', 'text-transform', 'align-items', 'justify-content' ), true ) && is_string( $value ) );
		if ( in_array( $type, array( 'checkbox', 'number', 'direction', 'radio', 'select', 'text', 'textarea', 'editor', 'datepicker', 'text-align', 'text-decoration', 'text-transform', 'align-items', 'justify-content' ), true ) && ! $valid_scalar ) {
			/* translators: 1: Bricks control or setting key. 2: Bricks element name. */
			return new WP_Error( 'mjcdesigns_ai_invalid_setting_shape', sprintf( __( 'The value for Bricks “%1$s” on “%2$s” must be a single value of the registered control type.', 'mjcdesigns-ai-proposal-studio' ), $key, $element_name ), array( 'status' => 400 ) );
		}
	}
	if ( 'direction' === $type && null !== $value && '' !== $value ) {
		$directions = array( 'row', 'row-reverse', 'column', 'column-reverse' );
		if ( ! is_string( $value ) || ! in_array( $value, $directions, true ) ) {
			return new WP_Error( 'mjcdesigns_ai_invalid_direction', __( 'A Bricks Direction control must use one of these exact string values: row, row-reverse, column, or column-reverse.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
	}
	if ( 'code' === $type ) {
		return new WP_Error( 'mjcdesigns_ai_unsupported_code_control', __( 'AI proposals can change registered native Bricks controls, not code or Custom CSS controls.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$options = isset( $control['options'] ) && is_array( $control['options'] ) ? $control['options'] : ( isset( $control['values'] ) && is_array( $control['values'] ) ? $control['values'] : array() );
	if ( $options && null !== $value && '' !== $value && ! is_array( $value ) ) {
		$option_keys   = array_map( 'strval', array_keys( $options ) );
		$option_values = array();
		foreach ( $options as $option ) {
			if ( is_scalar( $option ) ) {
				$option_values[] = (string) $option;
			}
		}
		if ( ! in_array( (string) $value, $option_keys, true ) && ! in_array( (string) $value, $option_values, true ) ) {
			/* translators: 1: Rejected value, 2: Bricks setting key, 3: Bricks element name. */
			return new WP_Error( 'mjcdesigns_ai_invalid_setting_value', sprintf( __( '“%1$s” is not an allowed value for “%2$s” on the “%3$s” element.', 'mjcdesigns-ai-proposal-studio' ), (string) $value, $key, $element_name ), array( 'status' => 400 ) );
		}
	}
	return true;
}

/** Validate nestable scaffold. */
function mjcdesigns_ai_proposal_studio_validate_nestable_scaffold( $node, $depth = 0 ) {
	if ( $depth > 12 ) {
		return new WP_Error( 'mjcdesigns_ai_element_tree_limit', __( 'The proposed element tree is nested too deeply.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	if ( ! is_array( $node ) ) {
		return true;
	}
	$name = isset( $node['name'] ) ? sanitize_key( $node['name'] ) : '';
	if ( 'nav-nested' === $name ) {
		$has_items_wrapper = false;
		foreach ( (array) ( isset( $node['children'] ) ? $node['children'] : array() ) as $child ) {
			$classes = isset( $child['settings']['_hidden']['_cssClasses'] ) ? $child['settings']['_hidden']['_cssClasses'] : '';
			if ( is_array( $classes ) ) {
				$classes = implode( ' ', array_map( 'strval', $classes ) );
			}
			if ( is_string( $classes ) && preg_match( '/(?:^|\\s)brx-nav-nested-items(?:\\s|$)/', $classes ) ) {
				$has_items_wrapper = true;
				break;
			}
		}
		if ( ! $has_items_wrapper ) {
			return new WP_Error( 'mjcdesigns_ai_nav_scaffold', __( 'A nav-nested element needs Bricks’ canonical direct child items wrapper. Read element_control_schemas.nav-nested.__nestableChildren and include the direct child wrapper with settings._hidden._cssClasses containing “brx-nav-nested-items”.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
	}
	foreach ( (array) ( isset( $node['children'] ) ? $node['children'] : array() ) as $child ) {
		$valid = mjcdesigns_ai_proposal_studio_validate_nestable_scaffold( $child, $depth + 1 );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
	}
	return true;
}

/** Require rendered copy on newly added common text elements when Bricks registers their text control. */
function mjcdesigns_ai_proposal_studio_validate_new_element_content( $element_name, $settings ) {
	if ( ! in_array( sanitize_key( (string) $element_name ), array( 'heading', 'text-basic', 'text', 'button', 'button-nested', 'nav-link' ), true ) ) {
		return true;
	}
	$controls = mjcdesigns_ai_proposal_studio_element_controls( $element_name );
	if ( is_wp_error( $controls ) || ! array_key_exists( 'text', $controls ) ) {
		return true;
	}
	if ( isset( $settings['text'] ) && is_scalar( $settings['text'] ) && '' !== trim( (string) $settings['text'] ) ) {
		return true;
	}
	/* translators: 1: Bricks element type. */
	return new WP_Error( 'mjcdesigns_ai_missing_rendered_content', sprintf( __( 'The new “%s” element has no rendered text. Add concise, non-empty placeholder copy in its registered “text” control; the element label does not appear on the page.', 'mjcdesigns-ai-proposal-studio' ), sanitize_key( (string) $element_name ) ), array( 'status' => 400 ) );
}

/** Process element node. */
function mjcdesigns_ai_proposal_studio_add_element_node( &$elements, &$index, $parent_id, $node, &$added, &$root_id, $depth = 0 ) {
	if ( $depth > 12 || ++$added > 100 || ! is_array( $node ) ) {
		return new WP_Error( 'mjcdesigns_ai_element_tree_limit', __( 'The proposed element tree is too large or nested too deeply.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$name = isset( $node['name'] ) ? sanitize_key( $node['name'] ) : '';
	if ( ! in_array( $name, mjcdesigns_ai_proposal_studio_registered_element_names(), true ) ) {
		return new WP_Error( 'mjcdesigns_ai_bad_element', __( 'The proposed element type is not registered in this Bricks installation.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$scaffold_check = mjcdesigns_ai_proposal_studio_validate_nestable_scaffold( $node );
	if ( is_wp_error( $scaffold_check ) ) {
		return $scaffold_check;
	}
	$settings       = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
	$clean_settings = array();
	foreach ( $settings as $setting => $setting_value ) {
		$setting = (string) $setting;
		if ( 'query' === $setting ) {
			$setting_value = mjcdesigns_ai_proposal_studio_normalize_query_setting( $setting_value );
		}
		if ( ! mjcdesigns_ai_proposal_studio_allowed_setting( $setting ) ) {
			/* translators: %s: Unsupported Bricks setting key in a proposed element. */
			return new WP_Error( 'mjcdesigns_ai_bad_setting', sprintf( __( 'The proposed setting “%s” is not supported. Remove code, Custom CSS, interactions, and custom HTML attributes from the proposal.', 'mjcdesigns-ai-proposal-studio' ), $setting ), array( 'status' => 400 ) );
		}
		$resolved_setting = mjcdesigns_ai_proposal_studio_setting_key_for_element( $name, $setting );
		if ( ! is_wp_error( $resolved_setting ) ) {
			$setting_value = mjcdesigns_ai_proposal_studio_normalize_control_value( $name, $resolved_setting, $setting_value );
		}
		$schema_check = mjcdesigns_ai_proposal_studio_validate_setting_for_element( $name, $setting, $setting_value );
		if ( is_wp_error( $schema_check ) ) {
			return $schema_check;
		}
		$setting = $resolved_setting;
		$clean   = mjcdesigns_ai_proposal_studio_clean_value( $setting_value, 0, mjcdesigns_ai_proposal_studio_inline_text_control( $name, $setting ) );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$clean_settings[ $setting ] = $clean;
	}
	$content_check = mjcdesigns_ai_proposal_studio_validate_new_element_content( $name, $clean_settings );
	if ( is_wp_error( $content_check ) ) {
		return $content_check;
	}
	do {
		$id = wp_generate_password( 6, false, false );
	} while ( isset( $index[ $id ] ) );
	if ( 0 === $depth ) {
		$root_id = $id;
	}
	$parent_pos = isset( $index[ (string) $parent_id ] ) ? $index[ (string) $parent_id ] : null;
	// Bricks root content can contain multiple sections/containers, including on populated pages.
	$root_add = null === $parent_pos && in_array( (string) $parent_id, array( '', '0' ), true ) && in_array( $name, array( 'section', 'container' ), true );
	if ( null === $parent_pos && ! $root_add ) {
		return new WP_Error( 'mjcdesigns_ai_bad_parent', __( 'The proposed element parent is missing.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$position   = count( $elements );
	$elements[] = array(
		'id'       => $id,
		'name'     => $name,
		'parent'   => (string) $parent_id,
		'children' => array(),
		'settings' => $clean_settings,
		'label'    => isset( $node['label'] ) ? sanitize_text_field( $node['label'] ) : '',
	);
	if ( ! $root_add ) {
		$elements[ $parent_pos ]['children']   = isset( $elements[ $parent_pos ]['children'] ) && is_array( $elements[ $parent_pos ]['children'] ) ? $elements[ $parent_pos ]['children'] : array();
		$elements[ $parent_pos ]['children'][] = $id;
	}
	$index[ $id ] = $position;
	$children     = isset( $node['children'] ) && is_array( $node['children'] ) ? $node['children'] : array();
	foreach ( $children as $child ) {
		$result = mjcdesigns_ai_proposal_studio_add_element_node( $elements, $index, $id, $child, $added, $root_id, $depth + 1 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	return true;
}
