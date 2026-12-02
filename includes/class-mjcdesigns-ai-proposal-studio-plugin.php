<?php

/** Main plugin integration for the Bricks editor and proposal records. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MJCDesigns_AI_Proposal_Studio_Plugin {

	private static $instance;
	private $admin_hooks = array();

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_record_type' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_builder_panel' ), 99 );
		add_action( 'template_redirect', array( $this, 'protect_preview' ), 0 );
		add_filter( 'map_meta_cap', array( $this, 'protect_preview_capabilities' ), 10, 4 );
		add_filter( 'wp_insert_post_data', array( $this, 'keep_preview_draft' ), 10, 2 );
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_init', array( 'MJCDesigns_AI_Proposal_Studio_Admin_Pages', 'register_privacy_policy_content' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'mjcdesigns_ai_proposal_studio_cleanup', array( $this, 'cleanup_records' ) );
		add_action( 'init', array( $this, 'schedule_cleanup' ) );
	}

	public function register_record_type() {
		register_post_type(
			'mjcps_record',
			array(
				'labels'              => array( 'name' => __( 'Proposal Studio Records', 'mjcdesigns-ai-proposal-studio' ) ),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title', 'author' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	public function schedule_cleanup() {
		if ( ! wp_next_scheduled( 'mjcdesigns_ai_proposal_studio_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mjcdesigns_ai_proposal_studio_cleanup' );
		}
	}

	public function cleanup_records() {
		do {
			$records = get_posts(
				array(
					'post_type'   => 'mjcps_record',
					'post_status' => 'private',
					'numberposts' => 100,
					'fields'      => 'ids',
					'date_query'  => array(
						array(
							'column' => 'post_date_gmt',
							'before' => '30 days ago',
						),
					),
				)
			);
			$deleted = 0;
			foreach ( $records as $record_id ) {
				if ( wp_delete_post( $record_id, true ) ) {
					++$deleted;
				}
			}
			$record_count = count( $records );
		} while ( 100 === $record_count && $deleted );
	}

	public function protect_preview() {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = absint( get_queried_object_id() );
		if ( ! $post_id || 'mjcdesigns_ai_proposal_studio_preview' !== get_post_meta( $post_id, '_mjcdesigns_ai_proposal_studio_preview', true ) ) {
			return;
		}
		$created = absint( get_post_meta( $post_id, '_mjcdesigns_ai_proposal_studio_preview_created', true ) );
		if ( ! $created || time() - $created >= HOUR_IN_SECONDS ) {
			wp_delete_post( $post_id, true );
			nocache_headers();
			wp_die( esc_html__( 'This private proposal preview has expired. Generate a new proposal to review it.', 'mjcdesigns-ai-proposal-studio' ), esc_html__( 'Expired proposal preview', 'mjcdesigns-ai-proposal-studio' ), array( 'response' => 410 ) );
		}
		$source_id = absint( get_post_meta( $post_id, '_mjcdesigns_ai_proposal_studio_preview_source', true ) );
		$owner_id  = (int) get_post_field( 'post_author', $post_id );
		if ( ! is_user_logged_in() || get_current_user_id() !== $owner_id || ! $source_id || ! current_user_can( 'edit_post', $source_id ) ) {
			nocache_headers();
			wp_die( esc_html__( 'This proposal preview is private. Sign in with the account that created it and can edit the source Bricks document.', 'mjcdesigns-ai-proposal-studio' ), esc_html__( 'Private proposal preview', 'mjcdesigns-ai-proposal-studio' ), array( 'response' => 403 ) );
		}
		nocache_headers();
	}

	/** Keep temporary previews limited to their creator across WordPress and Bricks routes. */
	public function protect_preview_capabilities( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'read_post', 'edit_post', 'delete_post' ), true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$preview_id = absint( $args[0] );
		$post       = get_post( $preview_id );
		if ( ! $post || ! mjcdesigns_ai_proposal_studio_is_preview_post( $preview_id ) ) {
			return $caps;
		}
		$source_id = absint( get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_source', true ) );
		$created   = absint( get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_created', true ) );
		if ( ! $created || time() - $created >= HOUR_IN_SECONDS || (int) $post->post_author !== (int) $user_id || ! $source_id || $source_id === $preview_id || mjcdesigns_ai_proposal_studio_is_preview_post( $source_id ) || ! user_can( $user_id, 'edit_post', $source_id ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/** A temporary preview cannot be published through another WordPress editor. */
	public function keep_preview_draft( $data, $postarr ) {
		$preview_id = isset( $postarr['ID'] ) ? absint( $postarr['ID'] ) : 0;
		if ( $preview_id && mjcdesigns_ai_proposal_studio_is_preview_post( $preview_id ) ) {
			$data['post_status'] = 'draft';
			$data['post_author'] = (int) get_post_field( 'post_author', $preview_id );
		}
		return $data;
	}

	public function register_routes() {
		$permission        = function ( $request ) {
			$post_id = absint( $request->get_param( 'post_id' ) );
			return $post_id && current_user_can( 'edit_post', $post_id );
		};
		$record_permission = function ( $request ) use ( $permission ) {
			if ( ! $permission( $request ) ) {
				return false;
			}
			$record_id = absint( $request->get_param( 'id' ) );
			if ( ! $record_id ) {
				$record_id = absint( $request->get_param( 'proposal_id' ) );
			}
			$record = $this->authorized_record( $record_id, absint( $request->get_param( 'post_id' ) ) );
			return is_wp_error( $record ) ? $record : true;
		};
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/abilities',
			array(
				'methods'             => 'GET',
				'permission_callback' => $permission,
				'callback'            => function () {
					nocache_headers();
					return rest_ensure_response( mjcdesigns_ai_proposal_studio_context_ability_status() );
				},
			)
		);
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/proposal',
			array(
				'methods'             => 'POST',
				'permission_callback' => $permission,
				'callback'            => array( $this, 'create_proposal' ),
			)
		);
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/page-records',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => $permission,
				'callback'            => array( $this, 'clear_page_records' ),
			)
		);
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/proposal/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => $record_permission,
				'callback'            => array( $this, 'reject_proposal' ),
			)
		);
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/proposal/(?P<id>\d+)/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => $record_permission,
				'callback'            => array( $this, 'proposal_status' ),
			)
		);
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/proposal/(?P<id>\d+)/changes',
			array(
				'methods'             => 'GET',
				'permission_callback' => $record_permission,
				'callback'            => array( $this, 'proposal_changes' ),
				'args'                => array(
					'page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100000,
						'default' => 1,
					),
					'filter' => array(
						'type'    => 'string',
						'enum'    => array( 'all', 'added', 'removed', 'updated', 'moved', 'reordered' ),
						'default' => 'all',
					),
				),
			)
		);
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/proposal/apply',
			array(
				'methods'             => 'POST',
				'permission_callback' => $record_permission,
				'callback'            => array( $this, 'apply_proposal' ),
			)
		);
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/recovery/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => $record_permission,
				'callback'            => array( $this, 'restore_backup' ),
			)
		);
		register_rest_route(
			'mjcdesigns-ai-proposal-studio/v1',
			'/recovery/(?P<id>\d+)/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => $record_permission,
				'callback'            => array( $this, 'recovery_status' ),
			)
		);
	}

	private function record( $title, $post_id, $kind, $data ) {
		$record_id = wp_insert_post(
			array(
				'post_type'   => 'mjcps_record',
				'post_status' => 'private',
				'post_author' => get_current_user_id(),
				'post_title'  => sanitize_text_field( $title ),
			),
			true
		);
		if ( is_wp_error( $record_id ) ) {
			return $record_id;
		}
		update_post_meta( $record_id, '_mjc_proposal_studio_kind', sanitize_key( $kind ) );
		update_post_meta( $record_id, '_mjc_proposal_studio_source', absint( $post_id ) );
		update_post_meta( $record_id, '_mjc_proposal_studio_created', time() );
		foreach ( $data as $key => $value ) {
			update_post_meta( $record_id, '_mjc_proposal_studio_' . sanitize_key( $key ), $value );
		}
		return $record_id;
	}

	private function authorized_record( $record_id, $source_id = 0 ) {
		$record = get_post( absint( $record_id ) );
		if ( ! $record || 'mjcps_record' !== $record->post_type || 'private' !== $record->post_status ) {
			return new WP_Error( 'mjc_proposal_record_missing', __( 'This proposal or recovery record is no longer available.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 404 ) );
		}
		$source = absint( get_post_meta( $record->ID, '_mjc_proposal_studio_source', true ) );
		if ( $source_id && absint( $source_id ) !== $source ) {
			return new WP_Error( 'mjc_proposal_record_mismatch', __( 'This record belongs to a different Bricks document.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
		}
		if ( ! $source || get_current_user_id() !== (int) $record->post_author || ! current_user_can( 'edit_post', $source ) ) {
			return new WP_Error( 'mjc_proposal_record_forbidden', __( 'You cannot access this proposal record.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
		}
		return $record;
	}

	/** Delete the private temporary preview linked to a proposal record. */
	private function delete_proposal_preview( $record ) {
		$preview_id = absint( get_post_meta( $record->ID, '_mjc_proposal_studio_preview_id', true ) );
		if ( ! $preview_id ) {
			$preview_url = (string) get_post_meta( $record->ID, '_mjc_proposal_studio_preview_url', true );
			$query       = wp_parse_url( $preview_url, PHP_URL_QUERY );
			$query_args  = array();
			if ( is_string( $query ) ) {
				wp_parse_str( $query, $query_args );
			}
			$preview_id = isset( $query_args['preview_id'] ) ? absint( $query_args['preview_id'] ) : 0;
		}
		if ( ! $preview_id ) {
			update_post_meta( $record->ID, '_mjc_proposal_studio_preview_id', 0 );
			update_post_meta( $record->ID, '_mjc_proposal_studio_preview_url', '' );
			return true;
		}
		$source_id         = absint( get_post_meta( $record->ID, '_mjc_proposal_studio_source', true ) );
		$preview_source_id = absint( get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_source', true ) );
		$preview_author_id = (int) get_post_field( 'post_author', $preview_id );
		if ( 'mjcdesigns_ai_proposal_studio_preview' !== get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview', true ) || $preview_source_id !== $source_id || $preview_author_id !== (int) $record->post_author ) {
			update_post_meta( $record->ID, '_mjc_proposal_studio_preview_id', 0 );
			update_post_meta( $record->ID, '_mjc_proposal_studio_preview_url', '' );
			return true;
		}
		if ( ! wp_delete_post( $preview_id, true ) ) {
			return false;
		}
		wp_clear_scheduled_hook( 'mjcdesigns_ai_proposal_studio_expire_preview', array( $preview_id ) );
		$transient_key = mjcdesigns_ai_proposal_studio_preview_transient_key( $record->post_author, $source_id );
		if ( absint( get_transient( $transient_key ) ) === $preview_id ) {
			delete_transient( $transient_key );
		}
		update_post_meta( $record->ID, '_mjc_proposal_studio_preview_id', 0 );
		update_post_meta( $record->ID, '_mjc_proposal_studio_preview_url', '' );
		return true;
	}

	/** An apply requires the same live private preview that was offered for review. */
	private function proposal_preview_available( $record ) {
		$preview_id    = absint( get_post_meta( $record->ID, '_mjc_proposal_studio_preview_id', true ) );
		$preview       = $preview_id ? get_post( $preview_id ) : null;
		$source_id     = absint( get_post_meta( $record->ID, '_mjc_proposal_studio_source', true ) );
		$transient_key = mjcdesigns_ai_proposal_studio_preview_transient_key( $record->post_author, $source_id );
		$created       = $preview_id ? absint( get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_created', true ) ) : 0;
		return $preview && 'draft' === $preview->post_status
			&& $created && time() - $created < HOUR_IN_SECONDS
			&& 'mjcdesigns_ai_proposal_studio_preview' === get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview', true )
			&& absint( get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_source', true ) ) === $source_id
			&& (int) $record->post_author === (int) $preview->post_author
			&& absint( get_transient( $transient_key ) ) === $preview_id;
	}

	public function create_proposal( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$source  = mjcdesigns_ai_proposal_studio_editable_doc( $post_id );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$read = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$elements    = $request->get_param( 'elements' );
		$hash        = sanitize_text_field( (string) $request->get_param( 'hash' ) );
		$bricks_hash = sanitize_text_field( (string) $request->get_param( 'bricks_hash' ) );
		if ( ! is_array( $elements ) || ! hash_equals( $hash, mjcdesigns_ai_proposal_studio_elements_hash( $elements ) ) || ! hash_equals( mjcdesigns_ai_proposal_studio_elements_hash( $read['elements'] ), $hash ) || ( '' !== $read['bricks_hash'] && ! hash_equals( $read['bricks_hash'], $bricks_hash ) ) ) {
			return new WP_Error( 'mjc_proposal_stale_generation', __( 'The saved page changed during generation. Capture the latest saved version and try again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		$operations = $request->get_param( 'operations' );
		if ( ! is_array( $operations ) || count( $operations ) > 40 ) {
			return new WP_Error( 'mjc_proposal_invalid', __( 'The generated proposal is invalid.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		if ( ! $operations ) {
			return new WP_Error( 'mjc_proposal_no_changes', __( 'No Bricks changes were proposed, so no preview was created.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 422 ) );
		}
		$media_check = mjcdesigns_ai_proposal_studio_check_media_references( $operations, $elements );
		if ( is_wp_error( $media_check ) ) {
			return $media_check;
		}
		$proposed = mjcdesigns_ai_proposal_studio_apply_operations( $elements, $operations );
		if ( is_wp_error( $proposed ) ) {
			return $proposed;
		}
		$special_context = mjcdesigns_ai_proposal_studio_optional_ability_context( $post_id, $proposed, '', true );
		$reference_check = mjcdesigns_ai_proposal_studio_validate_special_references( $elements, $proposed, $special_context );
		if ( is_wp_error( $reference_check ) ) {
			return $reference_check;
		}
		if ( hash_equals( $hash, mjcdesigns_ai_proposal_studio_elements_hash( $proposed ) ) ) {
			return new WP_Error( 'mjc_proposal_no_changes', __( 'The proposed edits would leave the saved Bricks page unchanged, so no preview was created.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 422 ) );
		}
		$summary   = sanitize_text_field( (string) $request->get_param( 'summary' ) );
		$record_id = $this->record(
			/* translators: %s: source document title. */
			sprintf( __( 'Proposal for %s', 'mjcdesigns-ai-proposal-studio' ), get_the_title( $post_id ) ),
			$post_id,
			'proposal',
			array(
				'elements'      => $elements,
				'operations'    => $operations,
				'proposed'      => $proposed,
				'hash'          => $hash,
				'bricks_hash'   => $bricks_hash,
				'summary'       => $summary,
				'proposed_hash' => mjcdesigns_ai_proposal_studio_elements_hash( $proposed ),
			)
		);
		if ( is_wp_error( $record_id ) ) {
			return $record_id;
		}
		$preview_request = new WP_REST_Request( 'POST' );
		$preview_request->set_param( 'post_id', $post_id );
		$preview_request->set_param( 'hash', $hash );
		$preview_request->set_param( 'operations', $operations );
		$preview = mjcdesigns_ai_proposal_studio_preview( $preview_request );
		if ( is_wp_error( $preview ) ) {
			wp_delete_post( $record_id, true );
			return $preview;
		}
		$data = $preview instanceof WP_REST_Response ? $preview->get_data() : $preview;
		update_post_meta( $record_id, '_mjc_proposal_studio_preview_url', esc_url_raw( $data['url'] ) );
		update_post_meta( $record_id, '_mjc_proposal_studio_preview_id', absint( $data['id'] ?? 0 ) );
		return rest_ensure_response(
			array(
				'id'          => $record_id,
				'summary'     => $summary,
				'preview_url' => $data['url'],
				'expires_in'  => $data['expires_in'],
			)
		);
	}

	/** Return a bounded, read-only review of the recorded proposal snapshots. */
	public function proposal_changes( $request ) {
		nocache_headers();
		$post_id = absint( $request->get_param( 'post_id' ) );
		$record  = $this->authorized_record( absint( $request['id'] ), $post_id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( 'proposal' !== get_post_meta( $record->ID, '_mjc_proposal_studio_kind', true ) ) {
			return new WP_Error( 'mjc_proposal_not_applicable', __( 'This record is not a design proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		if ( get_post_meta( $record->ID, '_mjc_proposal_studio_applied', true ) || ! $this->proposal_preview_available( $record ) ) {
			return new WP_Error( 'mjc_proposal_review_unavailable', __( 'This proposal is no longer available for review. Generate a new proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 410 ) );
		}
		$before = get_post_meta( $record->ID, '_mjc_proposal_studio_elements', true );
		$after  = get_post_meta( $record->ID, '_mjc_proposal_studio_proposed', true );
		if ( ! is_array( $before ) || ! is_array( $after ) || ! hash_equals( (string) get_post_meta( $record->ID, '_mjc_proposal_studio_hash', true ), mjcdesigns_ai_proposal_studio_elements_hash( $before ) ) || ! hash_equals( (string) get_post_meta( $record->ID, '_mjc_proposal_studio_proposed_hash', true ), mjcdesigns_ai_proposal_studio_elements_hash( $after ) ) ) {
			return new WP_Error( 'mjc_proposal_integrity', __( 'The proposal data failed its integrity check. Generate a new proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		$review = mjcdesigns_ai_proposal_studio_review_changes( $before, $after );
		if ( is_wp_error( $review ) ) {
			return $review;
		}
		$all_total = $review['change_total'];
		$filter    = sanitize_key( (string) $request->get_param( 'filter' ) );
		if ( '' === $filter ) {
			$filter = 'all';
		}
		$kinds = array(
			'added'     => 'added',
			'removed'   => 'removed',
			'updated'   => 'setting',
			'moved'     => 'moved',
			'reordered' => 'reordered',
		);
		if ( 'all' !== $filter && ! isset( $kinds[ $filter ] ) ) {
			return new WP_Error( 'mjc_proposal_review_filter_invalid', __( 'Choose a valid change filter.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		$matching = $review['items'];
		if ( 'all' !== $filter ) {
			$matching = array_values(
				array_filter(
					$matching,
					static function ( $item ) use ( $filter, $kinds ) {
						return $kinds[ $filter ] === $item['kind'];
					}
				)
			);
		}
		$total    = count( $matching );
		$per_page = 40;
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$page     = min( $pages, max( 1, absint( $request->get_param( 'page' ) ) ) );
		$items    = array_slice( $matching, ( $page - 1 ) * $per_page, $per_page );
		foreach ( $items as &$item ) {
			if ( isset( $item['changes'] ) ) {
				foreach ( $item['changes'] as &$change ) {
					foreach ( array( 'before', 'after' ) as $side ) {
						$change[ $side ] = mjcdesigns_ai_proposal_studio_review_display_value( $change[ $side ] ?? null );
					}
				}
				unset( $change );
			} else {
				foreach ( array( 'before', 'after' ) as $side ) {
					$item[ $side ] = mjcdesigns_ai_proposal_studio_review_display_value( $item[ $side ] ?? null );
				}
			}
		}
		unset( $item );
		$summary = mjcdesigns_ai_proposal_studio_review_display_value( sanitize_text_field( (string) get_post_meta( $record->ID, '_mjc_proposal_studio_summary', true ) ) );
		return rest_ensure_response(
			array(
				'id'        => $record->ID,
				'summary'   => $summary,
				'items'     => $items,
				'totals'    => $review['totals'],
				'total'     => $total,
				'all_total' => $all_total,
				'filter'    => $filter,
				'page'      => $page,
				'pages'     => $pages,
			)
		);
	}

	public function proposal_status( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$record  = $this->authorized_record( absint( $request['id'] ), $post_id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( 'proposal' !== get_post_meta( $record->ID, '_mjc_proposal_studio_kind', true ) ) {
			return new WP_Error( 'mjc_proposal_not_applicable', __( 'This record is not a design proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		$applied   = (bool) get_post_meta( $record->ID, '_mjc_proposal_studio_applied', true );
		$available = ! $applied && $this->proposal_preview_available( $record );
		if ( ! $available ) {
			$this->delete_proposal_preview( $record );
		}
		return rest_ensure_response(
			array(
				'available' => (bool) $available,
				'applied'   => $applied,
			)
		);
	}

	/**
	 * Remove this user's private proposal, recovery, preview, and chat data for one page.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clear_page_records( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$user_id = get_current_user_id();
		if ( ! $post_id || ! $user_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'mjc_proposal_clear_forbidden', __( 'You cannot clear records for this page.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 403 ) );
		}

		$matching_ids = array();
		$page_number  = 1;
		do {
			$batch = get_posts(
				array(
					'post_type'        => 'mjcps_record',
					'post_status'      => 'private',
					'author'           => $user_id,
					'posts_per_page'   => 100,
					'paged'            => $page_number,
					'fields'           => 'ids',
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'no_found_rows'    => true,
					'suppress_filters' => false,
				)
			);
			foreach ( $batch as $record_id ) {
				$record = get_post( $record_id );
				if ( ! $record || 'mjcps_record' !== $record->post_type || 'private' !== $record->post_status || $user_id !== (int) $record->post_author ) {
					continue;
				}
				if ( absint( get_post_meta( $record_id, '_mjc_proposal_studio_source', true ) ) !== $post_id ) {
					continue;
				}
				$kind = get_post_meta( $record_id, '_mjc_proposal_studio_kind', true );
				if ( in_array( $kind, array( 'proposal', 'backup' ), true ) ) {
					$matching_ids[] = $record_id;
				}
			}
			$batch_count = count( $batch );
			++$page_number;
		} while ( 100 === $batch_count );

		$deleted = 0;
		foreach ( $matching_ids as $record_id ) {
			$record = get_post( $record_id );
			if ( ! $record ) {
				continue;
			}
			if ( 'proposal' === get_post_meta( $record_id, '_mjc_proposal_studio_kind', true ) && ! $this->delete_proposal_preview( $record ) ) {
				return new WP_Error( 'mjc_proposal_clear_failed', __( 'Some private previews could not be removed. Your chat was kept; try clearing again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
			}
			if ( ! wp_delete_post( $record_id, true ) ) {
				return new WP_Error( 'mjc_proposal_clear_failed', __( 'Some private records could not be removed. Your chat was kept; try clearing again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
			}
			++$deleted;
		}
		$transient_key = mjcdesigns_ai_proposal_studio_preview_transient_key( $user_id, $post_id );
		$preview_id    = absint( get_transient( $transient_key ) );
		if ( $preview_id ) {
			$preview = get_post( $preview_id );
			if ( $preview && $user_id === (int) $preview->post_author && absint( get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_source', true ) ) === $post_id && 'mjcdesigns_ai_proposal_studio_preview' === get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview', true ) ) {
				if ( ! wp_delete_post( $preview_id, true ) ) {
					return new WP_Error( 'mjc_proposal_clear_failed', __( 'A private preview could not be removed. Your chat was kept; try clearing again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
				}
				wp_clear_scheduled_hook( 'mjcdesigns_ai_proposal_studio_expire_preview', array( $preview_id ) );
				delete_transient( $transient_key );
			}
		}

		$chat_key = mjcdesigns_ai_proposal_studio_chat_meta_key( $post_id );
		if ( metadata_exists( 'user', $user_id, $chat_key ) && ! delete_user_meta( $user_id, $chat_key ) ) {
			return new WP_Error( 'mjc_proposal_clear_failed', __( 'The WordPress chat could not be removed. Try clearing again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response(
			array(
				'cleared'         => true,
				'deleted_records' => $deleted,
			)
		);
	}

	public function reject_proposal( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$record  = $this->authorized_record( absint( $request['id'] ), $post_id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( 'proposal' !== get_post_meta( $record->ID, '_mjc_proposal_studio_kind', true ) ) {
			return new WP_Error( 'mjc_proposal_not_applicable', __( 'This record is not an applicable proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		if ( get_post_meta( $record->ID, '_mjc_proposal_studio_applied', true ) ) {
			return new WP_Error( 'mjc_proposal_already_applied', __( 'An applied proposal cannot be rejected.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		if ( ! $this->delete_proposal_preview( $record ) ) {
			return new WP_Error( 'mjc_proposal_reject_preview_failed', __( 'The private preview could not be removed. The proposal was kept so you can try rejecting it again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
		}
		if ( ! wp_delete_post( $record->ID, true ) ) {
			return new WP_Error( 'mjc_proposal_reject_failed', __( 'The preview was removed, but its proposal record could not be deleted. Try rejecting it again.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	public function apply_proposal( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$record  = $this->authorized_record( absint( $request->get_param( 'proposal_id' ) ), $post_id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( 'proposal' !== get_post_meta( $record->ID, '_mjc_proposal_studio_kind', true ) ) {
			return new WP_Error( 'mjc_proposal_not_applicable', __( 'This record is not an applicable proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		if ( get_post_meta( $record->ID, '_mjc_proposal_studio_applied', true ) ) {
			return new WP_Error( 'mjc_proposal_already_applied', __( 'This proposal has already been applied. Refresh the Bricks editor to load the saved design.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		if ( ! $this->proposal_preview_available( $record ) ) {
			$this->delete_proposal_preview( $record );
			return new WP_Error( 'mjc_proposal_preview_unavailable', __( 'This private preview is no longer available. Generate a new proposal before applying.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 410 ) );
		}
		$source = mjcdesigns_ai_proposal_studio_editable_doc( $post_id );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$read = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$baseline_hash        = (string) get_post_meta( $record->ID, '_mjc_proposal_studio_hash', true );
		$baseline_bricks_hash = (string) get_post_meta( $record->ID, '_mjc_proposal_studio_bricks_hash', true );
		$mismatch             = ! hash_equals( $baseline_hash, mjcdesigns_ai_proposal_studio_elements_hash( $read['elements'] ) ) || ( '' !== $baseline_bricks_hash && '' !== $read['bricks_hash'] && ! hash_equals( $baseline_bricks_hash, $read['bricks_hash'] ) );
		$overwrite            = (bool) $request->get_param( 'overwrite' );
		if ( $mismatch && ! $overwrite ) {
			return new WP_Error( 'mjc_proposal_page_changed', __( 'The saved page changed after this proposal was generated.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		$current = $read['elements'];
		if ( $mismatch ) {
			$updated = get_post_meta( $record->ID, '_mjc_proposal_studio_proposed', true );
			if ( ! is_array( $updated ) || ! hash_equals( (string) get_post_meta( $record->ID, '_mjc_proposal_studio_proposed_hash', true ), mjcdesigns_ai_proposal_studio_elements_hash( $updated ) ) ) {
				return new WP_Error( 'mjc_proposal_integrity', __( 'The proposal data failed its integrity check. Generate a new proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
			}
			$baseline = get_post_meta( $record->ID, '_mjc_proposal_studio_elements', true );
			if ( ! is_array( $baseline ) || ! hash_equals( $baseline_hash, mjcdesigns_ai_proposal_studio_elements_hash( $baseline ) ) ) {
				return new WP_Error( 'mjc_proposal_integrity', __( 'The proposal data failed its integrity check. Generate a new proposal.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
			}
			// Recheck the original operations against current controls and safeguards.
			// Keep the reviewed snapshot: add operations allocate new IDs when checked.
			$operations = get_post_meta( $record->ID, '_mjc_proposal_studio_operations', true );
			$validated  = mjcdesigns_ai_proposal_studio_apply_operations( $baseline, $operations );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
		} else {
			$operations = get_post_meta( $record->ID, '_mjc_proposal_studio_operations', true );
			$updated    = mjcdesigns_ai_proposal_studio_apply_operations( $current, $operations );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
		$backup_id = $this->record(
			/* translators: %s: source document title. */
			sprintf( __( 'Recovery backup for %s', 'mjcdesigns-ai-proposal-studio' ), get_the_title( $post_id ) ),
			$post_id,
			'backup',
			array(
				'elements'    => $current,
				'hash'        => mjcdesigns_ai_proposal_studio_elements_hash( $current ),
				'bricks_hash' => $read['bricks_hash'],
			)
		);
		if ( is_wp_error( $backup_id ) ) {
			return $backup_id;
		}
		$write = mjcdesigns_ai_proposal_studio_write_with_bricks( $post_id, $updated, $read['bricks_hash'], $current );
		if ( is_wp_error( $write ) ) {
			wp_delete_post( $backup_id, true );
			return $write;
		}
		mjcdesigns_ai_proposal_studio_touch_document_after_bricks_write( $post_id );
		$after = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
		update_post_meta( $backup_id, '_mjc_proposal_studio_after_hash', mjcdesigns_ai_proposal_studio_elements_hash( is_wp_error( $after ) ? $updated : $after['elements'] ) );
		update_post_meta( $backup_id, '_mjc_proposal_studio_after_bricks_hash', is_wp_error( $after ) ? '' : $after['bricks_hash'] );
		update_post_meta( $record->ID, '_mjc_proposal_studio_applied', time() );
		update_post_meta( $record->ID, '_mjc_proposal_studio_backup', $backup_id );
		$preview_removed = $this->delete_proposal_preview( $record );
		clean_post_cache( $post_id );
		return rest_ensure_response(
			array(
				'success'          => true,
				'backup_id'        => $backup_id,
				'preview_removed'  => $preview_removed,
				'cleanup_warning'  => $preview_removed ? '' : __( 'The design was applied, but the temporary preview could not be removed immediately. It remains protected by its expiry and scheduled cleanup.', 'mjcdesigns-ai-proposal-studio' ),
				'refresh_required' => true,
			)
		);
	}

	public function restore_backup( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$record  = $this->authorized_record( absint( $request['id'] ), $post_id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( 'backup' !== get_post_meta( $record->ID, '_mjc_proposal_studio_kind', true ) ) {
			return new WP_Error( 'mjc_proposal_not_backup', __( 'This record is not a recovery backup.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 400 ) );
		}
		if ( get_post_meta( $record->ID, '_mjc_proposal_studio_restored', true ) ) {
			return new WP_Error( 'mjc_proposal_backup_used', __( 'This recovery backup has already been restored.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		$created = absint( get_post_meta( $record->ID, '_mjc_proposal_studio_created', true ) );
		if ( ! $created || time() - $created >= 30 * DAY_IN_SECONDS ) {
			return new WP_Error( 'mjc_proposal_backup_expired', __( 'This recovery backup has expired.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 410 ) );
		}
		$read = mjcdesigns_ai_proposal_studio_read_with_bricks( $post_id );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( ! hash_equals( (string) get_post_meta( $record->ID, '_mjc_proposal_studio_after_hash', true ), mjcdesigns_ai_proposal_studio_elements_hash( $read['elements'] ) ) || ( '' !== (string) get_post_meta( $record->ID, '_mjc_proposal_studio_after_bricks_hash', true ) && ! hash_equals( (string) get_post_meta( $record->ID, '_mjc_proposal_studio_after_bricks_hash', true ), $read['bricks_hash'] ) ) ) {
			return new WP_Error( 'mjc_proposal_restore_stale', __( 'The page changed after the proposal was applied. Restore was stopped to protect newer edits.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		$elements = get_post_meta( $record->ID, '_mjc_proposal_studio_elements', true );
		if ( ! is_array( $elements ) || ! hash_equals( (string) get_post_meta( $record->ID, '_mjc_proposal_studio_hash', true ), mjcdesigns_ai_proposal_studio_elements_hash( $elements ) ) ) {
			return new WP_Error( 'mjc_proposal_restore_integrity', __( 'The recovery backup failed its integrity check.', 'mjcdesigns-ai-proposal-studio' ), array( 'status' => 409 ) );
		}
		$write = mjcdesigns_ai_proposal_studio_write_with_bricks( $post_id, $elements, $read['bricks_hash'], $read['elements'] );
		if ( is_wp_error( $write ) ) {
			return $write;
		}
		mjcdesigns_ai_proposal_studio_touch_document_after_bricks_write( $post_id );
		update_post_meta( $record->ID, '_mjc_proposal_studio_restored', time() );
		wp_delete_post( $record->ID, true );
		return rest_ensure_response(
			array(
				'success'          => true,
				'refresh_required' => true,
			)
		);
	}

	public function recovery_status( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$record  = $this->authorized_record( absint( $request['id'] ), $post_id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$created   = absint( get_post_meta( $record->ID, '_mjc_proposal_studio_created', true ) );
		$available = 'backup' === get_post_meta( $record->ID, '_mjc_proposal_studio_kind', true )
			&& ! get_post_meta( $record->ID, '_mjc_proposal_studio_restored', true )
			&& (string) get_post_meta( $record->ID, '_mjc_proposal_studio_after_hash', true )
			&& $created && time() - $created < 30 * DAY_IN_SECONDS;
		return rest_ensure_response( array( 'available' => (bool) $available ) );
	}

	private function editor_document_id() {
		global $post;
		$post_id = filter_input( INPUT_GET, 'post', FILTER_VALIDATE_INT );
		if ( false !== $post_id && null !== $post_id ) {
			return absint( $post_id );
		}
		$post_id = filter_input( INPUT_GET, 'post_id', FILTER_VALIDATE_INT );
		if ( false !== $post_id && null !== $post_id ) {
			return absint( $post_id );
		}
		if ( isset( $post->ID ) ) {
			return absint( $post->ID );
		}
		return absint( get_queried_object_id() );
	}

	public function enqueue_builder_panel() {
		if ( ! function_exists( 'bricks_is_builder' ) || ! bricks_is_builder() || ! is_user_logged_in() ) {
			return;
		}
		$post_id = $this->editor_document_id();
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		wp_enqueue_style( 'mjcdesigns-ai-proposal-studio-panel', MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/css/builder-panel.css', array(), (string) filemtime( MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'assets/css/builder-panel.css' ) );
		wp_enqueue_script( 'mjcdesigns-ai-proposal-studio-panel-ui', MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/js/panel-ui.js', array(), (string) filemtime( MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'assets/js/panel-ui.js' ), true );
		wp_enqueue_script( 'mjcdesigns-ai-proposal-studio-change-review', MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/js/change-review.js', array( 'mjcdesigns-ai-proposal-studio-panel-ui' ), (string) filemtime( MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'assets/js/change-review.js' ), true );
		wp_enqueue_script( 'mjcdesigns-ai-proposal-studio-panel', MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/js/builder-panel.js', array( 'mjcdesigns-ai-proposal-studio-panel-ui', 'mjcdesigns-ai-proposal-studio-change-review' ), (string) filemtime( MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'assets/js/builder-panel.js' ), true );
		wp_localize_script(
			'mjcdesigns-ai-proposal-studio-panel',
			'MJCProposalStudio',
			array(
				'postId'           => $post_id,
				'chatHistoryLimit' => MJCDESIGNS_AI_PROPOSAL_STUDIO_CHAT_LIMIT,
				'userId'           => get_current_user_id(),
				'theme'            => get_user_meta( get_current_user_id(), 'mjcdesigns_ai_proposal_studio_theme', true ),
				'restUrl'          => esc_url_raw( rest_url( 'mjcdesigns-ai-proposal-studio/v1/' ) ),
				'studioRestUrl'    => esc_url_raw( rest_url( 'mjcdesigns-ai-proposal-studio/v1/' ) ),
				'restNonce'        => wp_create_nonce( 'wp_rest' ),
				'settingsUrl'      => admin_url( 'options-connectors.php' ),
				'adminUrl'         => admin_url( 'admin.php?page=mjcdesigns-ai-proposal-studio' ),
				'abilitiesUrl'     => admin_url( 'admin.php?page=bricks-ai&tab=abilities' ),
				'logoUrl'          => MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/images/logo-mjc-designs-ai.svg',
				'iconUrl'          => MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/images/mjc-designs-ai-icon-animated.gif',
				'iconsUrl'         => MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/images/icons/',
				'changeReview'     => mjcdesigns_ai_proposal_studio_review_labels(),
				'i18n'             => array( 'connectorsMissing' => __( 'No compatible AI model is configured. Set up a provider in Settings → Connectors.', 'mjcdesigns-ai-proposal-studio' ) ),
			)
		);
	}

	public function register_admin_page() {
		$menu_icon           = MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/images/icons/admin-menu.svg';
		$parent              = 'mjcdesigns-ai-proposal-studio';
		$this->admin_hooks[] = add_menu_page( __( 'MJC Designs AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' ), __( 'AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' ), 'edit_posts', $parent, array( $this, 'render_admin_page' ), $menu_icon, 58 );
		$this->admin_hooks[] = add_submenu_page( $parent, __( 'MJC Designs AI Proposal Studio Dashboard', 'mjcdesigns-ai-proposal-studio' ), __( 'Dashboard', 'mjcdesigns-ai-proposal-studio' ), 'edit_posts', $parent, array( $this, 'render_admin_page' ) );
		$this->admin_hooks[] = add_submenu_page( $parent, __( 'About MJC Designs AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' ), __( 'About', 'mjcdesigns-ai-proposal-studio' ), 'edit_posts', $parent . '-about', array( 'MJCDesigns_AI_Proposal_Studio_Admin_Pages', 'render_about' ) );
		$this->admin_hooks[] = add_submenu_page( $parent, __( 'MJC Designs AI Proposal Studio Capabilities', 'mjcdesigns-ai-proposal-studio' ), __( 'Capabilities', 'mjcdesigns-ai-proposal-studio' ), 'edit_posts', $parent . '-capabilities', array( 'MJCDesigns_AI_Proposal_Studio_Admin_Pages', 'render_capabilities' ) );
		$this->admin_hooks[] = add_submenu_page( $parent, __( 'MJC Designs AI Proposal Studio Privacy', 'mjcdesigns-ai-proposal-studio' ), __( 'Privacy', 'mjcdesigns-ai-proposal-studio' ), 'edit_posts', $parent . '-privacy', array( 'MJCDesigns_AI_Proposal_Studio_Admin_Pages', 'render_privacy' ) );
		$this->admin_hooks[] = add_submenu_page( $parent, __( 'MJC Designs AI Proposal Studio Terms and Conditions', 'mjcdesigns-ai-proposal-studio' ), __( 'Terms and Conditions', 'mjcdesigns-ai-proposal-studio' ), 'edit_posts', $parent . '-terms', array( 'MJCDesigns_AI_Proposal_Studio_Admin_Pages', 'render_terms' ) );
		$this->admin_hooks[] = add_submenu_page( $parent, __( 'MJC Designs AI Proposal Studio Frequently Asked Questions', 'mjcdesigns-ai-proposal-studio' ), __( 'FAQ', 'mjcdesigns-ai-proposal-studio' ), 'edit_posts', $parent . '-faq', array( 'MJCDesigns_AI_Proposal_Studio_Admin_Pages', 'render_faq' ) );
	}

	public function enqueue_admin_assets( $hook ) {
		wp_enqueue_style( 'mjcdesigns-ai-proposal-studio-menu', MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/css/admin-menu.css', array(), (string) filemtime( MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'assets/css/admin-menu.css' ) );
		if ( ! in_array( $hook, $this->admin_hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'mjcdesigns-ai-proposal-studio-admin', MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/css/admin-page.css', array(), (string) filemtime( MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'assets/css/admin-page.css' ) );
		if ( 'toplevel_page_mjcdesigns-ai-proposal-studio' !== $hook ) {
			wp_enqueue_style( 'mjcdesigns-ai-proposal-studio-subpages', MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/css/admin-subpages.css', array( 'mjcdesigns-ai-proposal-studio-admin' ), (string) filemtime( MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'assets/css/admin-subpages.css' ) );
		}
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'mjcdesigns-ai-proposal-studio' ) );
		}
		$history_items      = array(
			__( 'A focused prompt panel in the Bricks editor with a searchable model selector, prompt presets, and up to 100 page-specific chat messages saved privately in WordPress, with a retry notice if saving fails.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Saved-version capture, private previews, a movable Change Review window with category filters and grouped settings showing actual element changes and before/after values, and explicit confirmation before Apply, Reject, or overwrite.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'A movable launcher, draggable panel, detachable prompt area, and six color themes saved to the WordPress account.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Page-specific design planning for recognized full-page requests and optional image reference guidance.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Registered Bricks control validation, default desktop-to-mobile guidance against clipping and overflow, optional design and dynamic-data context, supported live query loops, static blog-card layouts, and extra coverage checks for sparse pages.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'An independent Activity window for action and error details, with local timestamps, unread counts, and stable chat updates that preserve open usage reports. Minimizing the assistant also minimizes its open windows.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Provider-reported request usage, a Stop generating control, shared control descriptions, text-size budgets, concurrent-generation protection, and specific guidance for incomplete responses and timeouts.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'A one-time recovery backup after Apply, Refresh page actions after applying or restoring, and availability checks for proposal and restore controls.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'A confirmed Clear data action for your private proposals, previews, recovery backups, and WordPress chat on the open page.', 'mjcdesigns-ai-proposal-studio' ),
			__( 'A WordPress dashboard with a Quick Guide, Connector setup, and About, Capabilities, Privacy, Terms and Conditions, and FAQ pages, plus personal data tools.', 'mjcdesigns-ai-proposal-studio' ),
		);
		$history_more_label = sprintf(
			/* translators: %d: Number of additional features in this version's release notes. */
			__( 'Read more (%d)', 'mjcdesigns-ai-proposal-studio' ),
			count( $history_items ) - 3
		);
		?>
		<div id="mjc-proposal-studio-admin" class="mjc-proposal-studio-admin">
			<main class="mjc-proposal-admin-content">
				<div class="mjc-proposal-admin-hero"><img src="<?php echo esc_url( MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'assets/images/logo-mjc-designs-ai.svg' ); ?>" width="200" height="50" alt="" /><h1><?php esc_html_e( 'MJC Designs AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' ); ?></h1><span class="mjc-proposal-admin-version"><?php echo esc_html( 'v' . MJCDESIGNS_AI_PROPOSAL_STUDIO_VERSION ); ?></span></div>
				<?php MJCDesigns_AI_Proposal_Studio_Admin_Pages::render_navigation( 'dashboard' ); ?>
				<div class="mjc-proposal-admin-grid">
					<section class="mjc-proposal-admin-card mjc-proposal-admin-connectors"><div class="mjc-proposal-admin-card-heading"><span class="mjc-proposal-admin-card-icon" aria-hidden="true">01</span><div><span><?php esc_html_e( 'AI PROVIDER', 'mjcdesigns-ai-proposal-studio' ); ?></span><h2><?php esc_html_e( 'Connect your model', 'mjcdesigns-ai-proposal-studio' ); ?></h2></div></div><p><?php esc_html_e( 'Provider credentials and model access are managed by WordPress Connectors. Prompts, attached reference images, and the Bricks design data needed to create a proposal are sent to the provider and model you select.', 'mjcdesigns-ai-proposal-studio' ); ?></p><a class="mjc-proposal-admin-button" href="<?php echo esc_url( admin_url( 'options-connectors.php' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Settings → Connectors', 'mjcdesigns-ai-proposal-studio' ); ?> <span aria-hidden="true">↗</span></a></section>
					<section class="mjc-proposal-admin-card mjc-proposal-admin-guide"><div class="mjc-proposal-admin-card-heading"><span class="mjc-proposal-admin-card-icon" aria-hidden="true">02</span><div><span><?php esc_html_e( 'GET STARTED', 'mjcdesigns-ai-proposal-studio' ); ?></span><h2><?php esc_html_e( 'Quick guide', 'mjcdesigns-ai-proposal-studio' ); ?></h2></div></div><ol>
						<li><?php esc_html_e( 'Open an editable page or template in Bricks and open the MJC Designs panel.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
						<li><?php esc_html_e( 'Capture the latest saved version. Unsaved editor changes are not included.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
						<li><?php esc_html_e( 'Enter a request, optionally attach a reference image, and confirm generation. Use Stop generating if needed; review any private preview at desktop and mobile sizes.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
						<li><?php esc_html_e( 'Apply the proposal when ready. If the page changed, cancel and regenerate or explicitly overwrite; then refresh Bricks.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
					</ol></section>
					<section class="mjc-proposal-admin-card mjc-proposal-admin-history">
						<div class="mjc-proposal-admin-card-heading"><span class="mjc-proposal-admin-card-icon" aria-hidden="true">03</span><div><span><?php esc_html_e( 'RELEASE NOTES', 'mjcdesigns-ai-proposal-studio' ); ?></span><h2><?php esc_html_e( 'Version history', 'mjcdesigns-ai-proposal-studio' ); ?></h2></div></div>
						<div class="mjc-proposal-history-intro"><h3><?php esc_html_e( 'Release timeline', 'mjcdesigns-ai-proposal-studio' ); ?></h3><p><?php esc_html_e( 'The first release and its included features.', 'mjcdesigns-ai-proposal-studio' ); ?></p></div>
						<div class="mjc-proposal-history-legend" aria-label="Change types"><span><i class="is-change"></i><?php esc_html_e( 'Improvements', 'mjcdesigns-ai-proposal-studio' ); ?></span><span><i class="is-fix"></i><?php esc_html_e( 'Fixes', 'mjcdesigns-ai-proposal-studio' ); ?></span></div>
						<div class="mjc-proposal-history-table-wrap"><table class="mjc-proposal-history-table"><thead><tr><th scope="col"><?php esc_html_e( 'Version', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'Released (Asia/Manila · UTC+8)', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'Type', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'Features', 'mjcdesigns-ai-proposal-studio' ); ?></th></tr></thead><tbody>
							<tr><th scope="row"><span class="mjc-proposal-history-version">1.0.0</span></th><td class="mjc-proposal-history-date"><span class="mjc-proposal-history-date-unknown"><?php esc_html_e( 'Not recorded', 'mjcdesigns-ai-proposal-studio' ); ?></span></td><td class="mjc-proposal-history-type-cell"><span class="mjc-proposal-history-type is-release"><i></i><?php esc_html_e( 'Plugin Release', 'mjcdesigns-ai-proposal-studio' ); ?></span></td><td><ul class="mjc-proposal-history-items">
								<?php
								foreach ( array_slice( $history_items, 0, 3, true ) as $index => $item ) :
									?>
									<li><span class="mjc-proposal-history-item-number"><?php echo esc_html( (string) ( $index + 1 ) ); ?>.</span><span><?php echo esc_html( $item ); ?></span></li>
									<?php
								endforeach;
								?>
								<li class="mjc-proposal-history-more-item"><details class="mjc-proposal-history-more"><summary><span class="mjc-proposal-history-more-label"><?php echo esc_html( $history_more_label ); ?></span><span class="mjc-proposal-history-less-label"><?php esc_html_e( 'Show less', 'mjcdesigns-ai-proposal-studio' ); ?></span><span class="mjc-proposal-history-chevron" aria-hidden="true"></span></summary><ul>
								<?php
								foreach ( array_slice( $history_items, 3, null, true ) as $index => $item ) :
									?>
									<li><span class="mjc-proposal-history-item-number"><?php echo esc_html( (string) ( $index + 1 ) ); ?>.</span><span><?php echo esc_html( $item ); ?></span></li>
									<?php
								endforeach;
								?>
								</ul></details></li>
							</ul></td></tr>
						</tbody></table></div>
					</section>
				</div>
				<?php MJCDesigns_AI_Proposal_Studio_Admin_Pages::render_recommendation(); ?>
				<?php MJCDesigns_AI_Proposal_Studio_Admin_Pages::render_footer(); ?>
			</main>
		</div>
		<?php
	}
}
