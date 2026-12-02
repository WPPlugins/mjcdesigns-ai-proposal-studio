<?php

/**
 * Core design API routes and document helpers.
 *
 * @package MJCDesignsAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Process key. */
function mjcdesigns_ai_proposal_studio_meta_key() {
	return defined( 'BRICKS_DB_PAGE_CONTENT' ) ? BRICKS_DB_PAGE_CONTENT : '_bricks_page_content_2';
}
/** Mark documents with Bricks elements to render their content through Bricks on the frontend. */
function mjcdesigns_ai_proposal_studio_set_bricks_editor_mode( $post_id, $elements ) {
	if ( empty( $elements ) ) {
		return;
	}
	$mode_key = defined( 'BRICKS_DB_EDITOR_MODE' ) ? BRICKS_DB_EDITOR_MODE : '_bricks_editor_mode';
	update_post_meta( $post_id, $mode_key, 'bricks' );
}
/** Process elements. */
function mjcdesigns_ai_proposal_studio_elements( $post_id ) {
	$data = get_post_meta( $post_id, mjcdesigns_ai_proposal_studio_meta_key(), true );
	return is_array( $data ) ? $data : array();
}
/** Identify a temporary preview created by this plugin. */
function mjcdesigns_ai_proposal_studio_is_preview_post( $post_id ) {
	return 'mjcdesigns_ai_proposal_studio_preview' === get_post_meta( $post_id, '_mjcdesigns_ai_proposal_studio_preview', true );
}
/** Register api. */
function mjcdesigns_ai_proposal_studio_register_api() {
	$permission = function () {
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
	};
	register_rest_route(
		'mjcdesigns-ai-proposal-studio/v1',
		'/document/(?P<id>\d+)',
		array(
			'methods'             => 'GET',
			'permission_callback' => $permission,
			'callback'            => 'mjcdesigns_ai_proposal_studio_document',
		)
	);
	register_rest_route(
		'mjcdesigns-ai-proposal-studio/v1',
		'/generate',
		array(
			'methods'             => 'POST',
			'permission_callback' => $permission,
			'callback'            => 'mjcdesigns_ai_proposal_studio_generate',
		)
	);
	register_rest_route(
		'mjcdesigns-ai-proposal-studio/v1',
		'/generate/stop',
		array(
			'methods'             => 'POST',
			'permission_callback' => $permission,
			'callback'            => 'mjcdesigns_ai_proposal_studio_stop_generation',
		)
	);
	register_rest_route(
		'mjcdesigns-ai-proposal-studio/v1',
		'/models',
		array(
			'methods'             => 'GET',
			'permission_callback' => $permission,
			'callback'            => 'mjcdesigns_ai_proposal_studio_ai_models',
		)
	);
	register_rest_route(
		'mjcdesigns-ai-proposal-studio/v1',
		'/model-preference',
		array(
			'methods'             => 'POST',
			'permission_callback' => $permission,
			'callback'            => 'mjcdesigns_ai_proposal_studio_save_model_preference',
		)
	);
	register_rest_route(
		'mjcdesigns-ai-proposal-studio/v1',
		'/theme-preference',
		array(
			'methods'             => 'POST',
			'permission_callback' => $permission,
			'callback'            => 'mjcdesigns_ai_proposal_studio_save_theme_preference',
		)
	);
}
add_action( 'rest_api_init', 'mjcdesigns_ai_proposal_studio_register_api' );

/** Store a validated color theme for the current WordPress user. */
function mjcdesigns_ai_proposal_studio_save_theme_preference( $request ) {
	$theme   = sanitize_key( (string) $request->get_param( 'theme' ) );
	$allowed = array( 'purple', 'ocean', 'forest', 'strawberry-milk', 'saffron-yellow', 'lilac-mist' );
	if ( ! in_array( $theme, $allowed, true ) ) {
		return new WP_Error( 'mjcdesigns_ai_theme_invalid', __( 'Choose a valid panel theme.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	update_user_meta( get_current_user_id(), 'mjcdesigns_ai_proposal_studio_theme', $theme );
	return rest_ensure_response( array( 'theme' => $theme ) );
}

/** Build model requirements for text proposals that return JSON. */
function mjcdesigns_ai_proposal_studio_ai_model_requirements( $with_image = false ) {
	if ( ! class_exists( '\WordPress\\AiClient\\Providers\\Models\\DTO\\ModelRequirements' ) ) {
		return new WP_Error( 'mjcdesigns_ai_client_missing', __( 'The WordPress AI Client is unavailable. Use WordPress 7.0 or later.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$input_modalities = array( \WordPress\AiClient\Messages\Enums\ModalityEnum::text() );
	if ( $with_image ) {
		$input_modalities[] = \WordPress\AiClient\Messages\Enums\ModalityEnum::image();
	}
	return new \WordPress\AiClient\Providers\Models\DTO\ModelRequirements(
		array( \WordPress\AiClient\Providers\Models\Enums\CapabilityEnum::textGeneration() ),
		array(
			new \WordPress\AiClient\Providers\Models\DTO\RequiredOption( \WordPress\AiClient\Providers\Models\Enums\OptionEnum::inputModalities(), $input_modalities ),
			new \WordPress\AiClient\Providers\Models\DTO\RequiredOption( \WordPress\AiClient\Providers\Models\Enums\OptionEnum::outputMimeType(), 'application/json' ),
		)
	);
}
/** Return configured provider models compatible with the assistant's JSON proposal format. */
function mjcdesigns_ai_proposal_studio_ai_models() {
	if ( ! function_exists( 'wp_ai_client_prompt' ) || ! class_exists( '\WordPress\\AiClient\\AiClient' ) ) {
		return new WP_Error( 'mjcdesigns_ai_client_missing', __( 'Model selection requires WordPress 7.0 and at least one compatible AI provider configured under Settings → Connectors.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$registry           = \WordPress\AiClient\AiClient::defaultRegistry();
	$requirements       = mjcdesigns_ai_proposal_studio_ai_model_requirements( false );
	$image_requirements = mjcdesigns_ai_proposal_studio_ai_model_requirements( true );
	if ( is_wp_error( $requirements ) || is_wp_error( $image_requirements ) ) {
		return is_wp_error( $requirements ) ? $requirements : $image_requirements;
	}
	$providers = array();
	try {
		foreach ( $registry->findModelsMetadataForSupport( $requirements ) as $provider_models ) {
			$provider = $provider_models->getProvider();
			$models   = array();
			foreach ( $provider_models->getModels() as $model ) {
				$models[] = array(
					'id'                       => $model->getId(),
					'name'                     => $model->getName(),
					'supports_reference_image' => $image_requirements->areMetBy( $model ),
				);
			}
			if ( $models ) {
				$providers[] = array(
					'id'     => $provider->getId(),
					'name'   => $provider->getName(),
					'models' => $models,
				);
			}
		}
	} catch ( Throwable $error ) {
		return new WP_Error( 'mjcdesigns_ai_model_discovery', __( 'WordPress could not discover compatible models from the configured providers.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
	}
	$preference = get_user_meta( get_current_user_id(), 'mjcdesigns_ai_proposal_studio_model_preference', true );
	return rest_ensure_response(
		array(
			'providers' => $providers,
			'selected'  => is_array( $preference ) ? $preference : null,
		)
	);
}
/** Save a user's model choice only if it is still available and compatible. */
function mjcdesigns_ai_proposal_studio_save_model_preference( $request ) {
	$provider_id = sanitize_text_field( (string) $request->get_param( 'provider_id' ) );
	$model_id    = sanitize_text_field( (string) $request->get_param( 'model_id' ) );
	if ( ! $provider_id || ! $model_id ) {
		return new WP_Error( 'mjcdesigns_ai_model_invalid', __( 'Choose an available AI provider and model.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$models = mjcdesigns_ai_proposal_studio_ai_models();
	if ( is_wp_error( $models ) ) {
		return $models;
	}
	$available = false;
	foreach ( $models->get_data()['providers'] as $provider ) {
		if ( $provider_id !== $provider['id'] ) {
			continue;
		}
		foreach ( $provider['models'] as $model ) {
			if ( hash_equals( $model['id'], $model_id ) ) {
				$available = true;
				break 2;
			}
		}
	}
	if ( ! $available ) {
		return new WP_Error( 'mjcdesigns_ai_model_unavailable', __( 'That provider model is no longer available. Refresh the model list and choose another.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
	}
	$preference = array(
		'provider_id' => $provider_id,
		'model_id'    => $model_id,
	);
	update_user_meta( get_current_user_id(), 'mjcdesigns_ai_proposal_studio_model_preference', $preference );
	return rest_ensure_response( array( 'selected' => $preference ) );
}

/** Process doc. */
function mjcdesigns_ai_proposal_studio_editable_doc( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'mjcdesigns_ai_forbidden', __( 'You cannot edit this document.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
	}
	if ( in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
		return new WP_Error( 'mjcdesigns_ai_unsupported_document_type', __( 'This Bricks document is not available for editing.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	if ( mjcdesigns_ai_proposal_studio_is_preview_post( $post_id ) ) {
		return new WP_Error( 'mjcdesigns_ai_proposal_studio_preview_document', __( 'Temporary frontend previews cannot be edited as source documents.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$elements = mjcdesigns_ai_proposal_studio_elements( $post_id );
	return array( $post, $elements );
}
/** Process hash. */
function mjcdesigns_ai_proposal_studio_elements_hash( $elements ) {
	return hash( 'sha256', wp_json_encode( $elements ) );
}
/** Process input. */
function mjcdesigns_ai_proposal_studio_ability_input( $ability, $post_id, $elements = null, $expected_hash = '' ) {
	$schema              = $ability->get_input_schema();
	$properties          = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();
	$input               = array();
	$has_document_digest = false;
	foreach ( $properties as $name => $definition ) {
		$normalized = strtolower( preg_replace( '/[^a-z]/i', '', $name ) );
		if ( 'expecteddocumentdigest' === $normalized ) {
			$has_document_digest = true;
		}
		if ( in_array( $normalized, array( 'postid', 'pageid', 'documentid' ), true ) ) {
			$input[ $name ] = $post_id;
		} elseif ( in_array( $normalized, array( 'elements', 'pageelements' ), true ) && null !== $elements ) {
			$input[ $name ] = $elements;
		} elseif ( in_array( $normalized, array( 'expecteddocumentdigest', 'expectedhash', 'contenthash' ), true ) && '' !== $expected_hash ) {
				$input[ $name ] = $expected_hash;
		} elseif ( in_array( $normalized, array( 'area', 'contentarea', 'documentpurpose' ), true ) ) {
				$enum           = isset( $definition['enum'] ) && is_array( $definition['enum'] ) ? $definition['enum'] : array();
				$input[ $name ] = in_array( 'page-content', $enum, true ) ? 'page-content' : ( in_array( 'content', $enum, true ) ? 'content' : ( isset( $definition['default'] ) ? $definition['default'] : 'content' ) );
		}
	}
	if ( null !== $elements && $has_document_digest && ! preg_match( '/^[a-f0-9]{64}$/i', (string) $expected_hash ) ) {
		return new WP_Error( 'mjcdesigns_ai_missing_document_digest', __( 'Bricks did not provide a valid saved-document digest. Reload the editor before changing this design.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
	}
	$required = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
	foreach ( $required as $name ) {
		if ( ! array_key_exists( $name, $input ) ) {
			return new WP_Error( 'mjcdesigns_ai_ability_schema', __( 'This Bricks version uses an unsupported ability input schema.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
		}
	}
	return $input;
}
/** Read with bricks. */
function mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id ) {
	if ( ! function_exists( 'wp_get_ability' ) ) {
		return new WP_Error( 'mjcdesigns_ai_abilities_api', __( 'Bricks AI editing requires WordPress 7.0+ and Bricks 2.4 or later.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$ability = wp_get_ability( 'bricks/get-page-elements' );
	if ( ! $ability ) {
		return new WP_Error( 'mjcdesigns_ai_bricks_abilities', __( 'Enable Bricks AI abilities under Bricks → AI, then reload the editor.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
	}
	$input = mjcdesigns_ai_proposal_studio_ability_input( $ability, $post_id );
	if ( is_wp_error( $input ) ) {
		return $input;
	}
	$result = $ability->execute( $input );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( ! is_array( $result ) || ! isset( $result['elements'] ) || ! is_array( $result['elements'] ) ) {
		return new WP_Error( 'mjcdesigns_ai_ability_read', __( 'Bricks did not return page elements. Check builder permissions and the enabled AI abilities.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
	}
	// Keep the established response field name; Bricks 2.4 calls this value
	// documentDigest and accepts it as expectedDocumentDigest when saving.
	return array(
		'elements'    => $result['elements'],
		'bricks_hash' => isset( $result['documentDigest'] ) ? (string) $result['documentDigest'] : ( isset( $result['contentHash'] ) ? (string) $result['contentHash'] : ( isset( $result['content_hash'] ) ? (string) $result['content_hash'] : '' ) ),
	);
}

/** Return the current document's latest saved Bricks state. */
function mjcdesigns_ai_proposal_studio_document( $request ) {
	$result = mjcdesigns_ai_proposal_studio_editable_doc( absint( $request['id'] ) );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$post = $result[0];
	$read = mjcdesigns_ai_proposal_studio_read_with_bricks( $post->ID );
	if ( is_wp_error( $read ) ) {
		return $read;
	}
	$elements = $read['elements'];
	return rest_ensure_response(
		array(
			'elements'    => $elements,
			'hash'        => mjcdesigns_ai_proposal_studio_elements_hash( $elements ),
			'bricks_hash' => $read['bricks_hash'],
		)
	);
}
