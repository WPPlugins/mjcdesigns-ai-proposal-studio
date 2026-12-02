<?php
/**
 * WordPress privacy tools for Proposal Studio's user-owned records.
 *
 * @package MJCDesignsAIProposalStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Connect private Proposal Studio records to the WordPress privacy tools. */
final class MJCDesigns_AI_Proposal_Studio_Privacy {
	private const BATCH_SIZE      = 50;
	private const CHAT_KEY_PREFIX = 'mjcdesigns_ai_proposal_studio_chat_';

	/** Register callbacks for privacy requests and user deletion. */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'delete_user', array( __CLASS__, 'delete_user_data' ) );
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['mjcdesigns-ai-proposal-studio'] = array(
			'exporter_friendly_name' => __( 'MJC Designs AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' ),
			'callback'               => array( __CLASS__, 'export_user_data' ),
		);
		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['mjcdesigns-ai-proposal-studio'] = array(
			'eraser_friendly_name' => __( 'MJC Designs AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' ),
			'callback'             => array( __CLASS__, 'erase_user_data' ),
		);
		return $erasers;
	}

	/**
	 * Fetch bounded batches so a privacy request does not load every saved design.
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $page    Batch number.
	 * @return int[]
	 */
	private static function records_for_user( $user_id, $page ) {
		return get_posts(
			array(
				'post_type'        => 'mjcps_record',
				'post_status'      => 'private',
				'author'           => $user_id,
				'posts_per_page'   => self::BATCH_SIZE,
				'paged'            => $page,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);
	}

	/**
	 * Include orphaned previews that no longer have a proposal record.
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $page    Batch number.
	 * @return int[]
	 */
	private static function previews_for_user( $user_id, $page ) {
		return get_posts(
			array(
				// "any" excludes non-searchable types, including private Bricks templates.
				'post_type'        => array_values( get_post_types() ),
				'post_status'      => array_values( get_post_stati() ),
				'author'           => $user_id,
				'posts_per_page'   => self::BATCH_SIZE,
				'paged'            => $page,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded privacy lookup for this plugin's private previews.
				'meta_key'         => '_mjcdesigns_ai_proposal_studio_preview',
			)
		);
	}

	/**
	 * Confirm a preview belongs to this plugin and user.
	 *
	 * @param int $preview_id Preview post ID.
	 * @param int $user_id    WordPress user ID.
	 * @return bool
	 */
	private static function is_owned_preview( $preview_id, $user_id ) {
		return (int) get_post_field( 'post_author', $preview_id ) === (int) $user_id
			&& 'mjcdesigns_ai_proposal_studio_preview' === get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview', true );
	}

	/**
	 * Confirm a record belongs to this plugin and user.
	 *
	 * @param int $record_id Record post ID.
	 * @param int $user_id   WordPress user ID.
	 * @return bool
	 */
	private static function is_owned_record( $record_id, $user_id ) {
		$record = get_post( $record_id );
		return $record && 'mjcps_record' === $record->post_type
			&& 'private' === $record->post_status
			&& (int) $record->post_author === (int) $user_id;
	}

	/**
	 * Return only this plugin's page-specific chat metadata keys.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string[]
	 */
	private static function chat_keys_for_user( $user_id ) {
		$keys = array_keys( get_user_meta( $user_id ) );
		return array_values(
			array_filter(
				$keys,
				function ( $key ) {
					return 1 === preg_match( '/^' . self::CHAT_KEY_PREFIX . '[1-9][0-9]*$/', $key );
				}
			)
		);
	}

	/**
	 * Export user preferences and record details, without copies of site pages.
	 *
	 * @param string $email_address Requested user's email address.
	 * @param int    $page          Batch number.
	 * @return array
	 */
	public static function export_user_data( $email_address, $page = 1 ) {
		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$page     = max( 1, absint( $page ) );
		$data     = array();
		$group    = 'mjcdesigns-ai-proposal-studio';
		$label    = __( 'MJC Designs AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' );
		$records  = self::records_for_user( $user->ID, $page );
		$previews = self::previews_for_user( $user->ID, $page );

		$chat_keys = array_slice( self::chat_keys_for_user( $user->ID ), ( $page - 1 ) * self::BATCH_SIZE, self::BATCH_SIZE );

		if ( 1 === $page ) {
			$preferences = array();
			$model       = get_user_meta( $user->ID, 'mjcdesigns_ai_proposal_studio_model_preference', true );
			$theme       = get_user_meta( $user->ID, 'mjcdesigns_ai_proposal_studio_theme', true );
			$model_value = '';
			if ( is_array( $model ) ) {
				$provider_id = isset( $model['provider_id'] ) && is_string( $model['provider_id'] ) ? sanitize_text_field( $model['provider_id'] ) : '';
				$model_id    = isset( $model['model_id'] ) && is_string( $model['model_id'] ) ? sanitize_text_field( $model['model_id'] ) : '';
				$model_value = implode( ' / ', array_filter( array( $provider_id, $model_id ), 'strlen' ) );
			} elseif ( is_string( $model ) ) {
				$model_value = sanitize_text_field( $model );
			}
			if ( '' !== $model_value ) {
				$preferences[] = array(
					'name'  => __( 'Selected AI model', 'mjcdesigns-ai-proposal-studio' ),
					'value' => $model_value,
				);
			}
			if ( '' !== $theme ) {
				$preferences[] = array(
					'name'  => __( 'Panel color theme', 'mjcdesigns-ai-proposal-studio' ),
					'value' => sanitize_text_field( $theme ),
				);
			}
			if ( $preferences ) {
				$data[] = array(
					'group_id'    => $group,
					'group_label' => $label,
					'item_id'     => 'mjcps-user-' . $user->ID,
					'data'        => $preferences,
				);
			}
		}

		foreach ( $records as $record_id ) {
			if ( ! self::is_owned_record( $record_id, $user->ID ) ) {
				continue;
			}
			$source_id = absint( get_post_meta( $record_id, '_mjc_proposal_studio_source', true ) );
			$kind      = sanitize_key( get_post_meta( $record_id, '_mjc_proposal_studio_kind', true ) );
			$details   = array(
				array(
					'name'  => __( 'Record type', 'mjcdesigns-ai-proposal-studio' ),
					'value' => $kind,
				),
				array(
					'name'  => __( 'Source document ID', 'mjcdesigns-ai-proposal-studio' ),
					'value' => (string) $source_id,
				),
				array(
					'name'  => __( 'Created (UTC)', 'mjcdesigns-ai-proposal-studio' ),
					'value' => get_post_time( DATE_ATOM, true, $record_id ),
				),
			);
			if ( 'proposal' === $kind ) {
				$summary = get_post_meta( $record_id, '_mjc_proposal_studio_summary', true );
				if ( is_string( $summary ) && '' !== $summary ) {
					$details[] = array(
						'name'  => __( 'Proposal summary', 'mjcdesigns-ai-proposal-studio' ),
						'value' => sanitize_text_field( $summary ),
					);
				}
			}
			$data[] = array(
				'group_id'    => $group,
				'group_label' => $label,
				'item_id'     => 'mjcps-record-' . $record_id,
				'data'        => $details,
			);
		}

		foreach ( $previews as $preview_id ) {
			if ( ! self::is_owned_preview( $preview_id, $user->ID ) ) {
				continue;
			}
			$data[] = array(
				'group_id'    => $group,
				'group_label' => $label,
				'item_id'     => 'mjcps-preview-' . $preview_id,
				'data'        => array(
					array(
						'name'  => __( 'Record type', 'mjcdesigns-ai-proposal-studio' ),
						'value' => __( 'Temporary preview', 'mjcdesigns-ai-proposal-studio' ),
					),
					array(
						'name'  => __( 'Source document ID', 'mjcdesigns-ai-proposal-studio' ),
						'value' => (string) absint( get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_source', true ) ),
					),
					array(
						'name'  => __( 'Created (UTC)', 'mjcdesigns-ai-proposal-studio' ),
						'value' => get_post_time( DATE_ATOM, true, $preview_id ),
					),
				),
			);
		}

		foreach ( $chat_keys as $key ) {
			$source_id = absint( substr( $key, strlen( self::CHAT_KEY_PREFIX ) ) );
			$history   = get_user_meta( $user->ID, $key, true );
			if ( ! is_array( $history ) ) {
				continue;
			}
			$details = array(
				array(
					'name'  => __( 'Source document ID', 'mjcdesigns-ai-proposal-studio' ),
					'value' => (string) $source_id,
				),
			);
			foreach ( $history as $index => $message ) {
				if ( ! is_array( $message ) || empty( $message['text'] ) || ! isset( $message['role'] ) ) {
					continue;
				}
				$details[] = array(
					/* translators: 1: Chat message number, 2: sender role. */
					'name'  => sprintf( __( 'Message %1$d (%2$s)', 'mjcdesigns-ai-proposal-studio' ), $index + 1, sanitize_key( $message['role'] ) ),
					'value' => sanitize_textarea_field( (string) $message['text'] ),
				);
				if ( ! empty( $message['extra']['usageSummary'] ) ) {
					$details[] = array(
						'name'  => __( 'AI request usage', 'mjcdesigns-ai-proposal-studio' ),
						'value' => sanitize_textarea_field( (string) $message['extra']['usageSummary'] ),
					);
				}
				if ( ! empty( $message['time'] ) ) {
					$details[] = array(
						'name'  => __( 'Message time (UTC)', 'mjcdesigns-ai-proposal-studio' ),
						'value' => gmdate( DATE_ATOM, (int) floor( absint( $message['time'] ) / 1000 ) ),
					);
				}
			}
			$data[] = array(
				'group_id'    => $group,
				'group_label' => $label,
				'item_id'     => 'mjcps-chat-' . $user->ID . '-' . $source_id,
				'data'        => $details,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $records ) < self::BATCH_SIZE && count( $previews ) < self::BATCH_SIZE && count( $chat_keys ) < self::BATCH_SIZE,
		);
	}

	/**
	 * Remove a bounded batch of this user's private records and previews.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array
	 */
	private static function erase_batch( $user_id ) {
		$removed  = false;
		$retained = false;
		$previews = self::previews_for_user( $user_id, 1 );

		foreach ( $previews as $preview_id ) {
			if ( ! self::is_owned_preview( $preview_id, $user_id ) ) {
				$retained = true;
				continue;
			}
			$source_id = absint( get_post_meta( $preview_id, '_mjcdesigns_ai_proposal_studio_preview_source', true ) );
			$key       = mjcdesigns_ai_proposal_studio_preview_transient_key( $user_id, $source_id );
			if ( ! wp_delete_post( $preview_id, true ) ) {
				$retained = true;
				continue;
			}
			$removed = true;
			wp_clear_scheduled_hook( 'mjcdesigns_ai_proposal_studio_expire_preview', array( $preview_id ) );
			if ( absint( get_transient( $key ) ) === (int) $preview_id ) {
				delete_transient( $key );
			}
		}

		// Query the first page again after deletion so later batches cannot skip rows.
		$remaining_previews = self::previews_for_user( $user_id, 1 );
		if ( $remaining_previews ) {
			return array(
				'removed'  => $removed,
				'retained' => $retained,
				'done'     => $retained || ! $removed,
			);
		}

		$records = self::records_for_user( $user_id, 1 );
		foreach ( $records as $record_id ) {
			if ( ! self::is_owned_record( $record_id, $user_id ) ) {
				$retained = true;
				continue;
			}
			if ( wp_delete_post( $record_id, true ) ) {
				$removed = true;
			} else {
				$retained = true;
			}
		}

		$remaining_records = self::records_for_user( $user_id, 1 );
		return array(
			'removed'  => $removed,
			'retained' => $retained,
			'done'     => $retained || ! $remaining_records,
		);
	}

	/**
	 * Erase user-owned plugin data through WordPress's confirmed privacy request.
	 *
	 * @param string $email_address Requested user's email address.
	 * @param int    $page          Batch number, used to avoid repeating preference deletion.
	 * @return array
	 */
	public static function erase_user_data( $email_address, $page = 1 ) {
		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$removed  = false;
		$retained = false;
		if ( 1 === max( 1, absint( $page ) ) ) {
			foreach ( array( 'mjcdesigns_ai_proposal_studio_model_preference', 'mjcdesigns_ai_proposal_studio_theme' ) as $key ) {
				if ( metadata_exists( 'user', $user->ID, $key ) ) {
					if ( delete_user_meta( $user->ID, $key ) ) {
						$removed = true;
					} else {
						$retained = true;
					}
				}
			}
			foreach ( self::chat_keys_for_user( $user->ID ) as $key ) {
				if ( delete_user_meta( $user->ID, $key ) ) {
					$removed = true;
				} else {
					$retained = true;
				}
			}
		}
		$result   = self::erase_batch( $user->ID );
		$retained = $retained || $result['retained'];
		return array(
			'items_removed'  => $removed || $result['removed'],
			'items_retained' => $retained,
			'messages'       => $retained ? array( __( 'Some Proposal Studio data could not be removed. Try the erasure again.', 'mjcdesigns-ai-proposal-studio' ) ) : array(),
			'done'           => $result['done'],
		);
	}

	/**
	 * Delete private plugin records before WordPress can reassign their author.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public static function delete_user_data( $user_id ) {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return;
		}
		do {
			$result = self::erase_batch( $user_id );
		} while ( ! $result['done'] );
	}
}
