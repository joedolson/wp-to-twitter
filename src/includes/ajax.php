<?php
/**
 * AJAX action runners.
 *
 * @category AJAX
 * @package  XPoster
 * @author   Joe Dolson
 * @license  GPLv2
 * @link     https://www.joedolson.com/wp-to-twitter/
 */

add_action( 'wp_ajax_wpt_post_update', 'wpt_ajax_tweet' );
/**
 * Handle updates sent via Ajax Update Now/Schedule Update buttons.
 */
function wpt_ajax_tweet() {
	if ( ! check_ajax_referer( 'wpt-tweet-nonce', 'security', false ) ) {
		wp_die( esc_html__( 'XPoster: Invalid Security Check', 'wp-to-twitter' ) );
	}
	$action = ( isset( $_REQUEST['tweet_action'] ) ) ? sanitize_text_field( wp_unslash( $_REQUEST['tweet_action'] ) ) : false;
	if ( ! $action ) {
		return;
	}
	$post_ID = isset( $_REQUEST['tweet_post_id'] ) ? absint( $_REQUEST['tweet_post_id'] ) : 0;
	if (
		! in_array( $action, array( 'preview', 'tweet', 'schedule' ), true )
		|| ! $post_ID
		|| ! current_user_can( 'wpt_can_tweet' )
		|| ( ! current_user_can( 'wpt_tweet_now' ) && ! current_user_can( 'manage_options' ) )
		|| ! current_user_can( 'edit_post', $post_ID )
	) {
		wp_die( esc_html__( 'You are not authorized to perform this action', 'wp-to-twitter' ), '', array( 'response' => 403 ) );
	}
	$authors      = ( isset( $_REQUEST['tweet_auth'] ) && null !== $_REQUEST['tweet_auth'] ) ? map_deep( wp_unslash( $_REQUEST['tweet_auth'] ), 'sanitize_text_field' ) : false;
	$upload       = ( isset( $_REQUEST['tweet_upload'] ) && null !== $_REQUEST['tweet_upload'] ) ? (int) $_REQUEST['tweet_upload'] : '1';
	$current_user = wp_get_current_user();
	if ( function_exists( 'wpt_pro_exists' ) && wpt_pro_exists() ) {
		$acct     = $current_user->ID;
		$verified = wpt_check_connections( $acct );
		if ( $verified ) {
			$auth = $current_user->ID;
		} else {
			$auth = false;
		}
	} else {
		$auth = false;
	}
	$authors = ( is_array( $authors ) && ! empty( $authors ) ) ? $authors : array( $auth );

	foreach ( $authors as $author ) {
		if ( 'main' !== $author && false !== $author && absint( $author ) !== $current_user->ID && ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You are not authorized to send from this account', 'wp-to-twitter' ), '', array( 'response' => 403 ) );
		}
	}
	if ( current_user_can( 'wpt_can_tweet' ) ) {
		$options  = get_option( 'wpt_post_types' );
		$image_id = ( isset( $_REQUEST['image_id'] ) && null !== $_REQUEST['image_id'] ) ? (int) $_REQUEST['image_id'] : false;
		$omitted  = ( isset( $_REQUEST['omit'] ) ) ? map_deep( wp_unslash( $_REQUEST['omit'] ), 'sanitize_text_field' ) : array();
		$services = wpt_check_connections( false, true );
		$omit     = array();
		// The interface has you choose what you want; the DB represents what's omitted.
		foreach ( array_keys( $services ) as $service ) {
			if ( ! in_array( $service, $omitted, true ) ) {
				$omit[] = $service;
			}
		}
		$type           = get_post_type( $post_ID );
		$default_key    = ( 'schedule' === $action ) ? 'post-published-text' : 'post-edited-text';
		$default        = ( isset( $options[ $type ][ $default_key ] ) ) ? $options[ $type ][ $default_key ] : '';
		$sentence       = ( isset( $_REQUEST['tweet_text'] ) && ! empty( $_REQUEST['tweet_text'] ) ) ? sanitize_textarea_field( wp_unslash( $_REQUEST['tweet_text'] ) ) : $default;
		$variants       = array();
		$variant_fields = array();
		foreach ( array( 'x', 'mastodon', 'bluesky' ) as $service ) {
			$field                      = $service . '_text';
			$variant_fields[ $service ] = ! empty( $_REQUEST[ $field ] );
			$variants[ $service ]       = $variant_fields[ $service ] ? sanitize_textarea_field( wp_unslash( $_REQUEST[ $field ] ) ) : '';
		}
		$context  = array(
			'post_id'        => $post_ID,
			'authors'        => $authors,
			'omit'           => $omit,
			'upload'         => $upload,
			'image_id'       => $image_id,
			'sentence'       => $sentence,
			'variants'       => $variants,
			'variant_fields' => $variant_fields,
		);
		$rendered = null;
		if ( 'preview' === $action ) {
			wpt_ajax_preview_statuses( $context );
		} elseif ( 'tweet' === $action ) {
			$token = isset( $_REQUEST['preview_token'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['preview_token'] ) ) : '';
			$key   = 'wpt_preview_' . get_current_user_id() . '_' . $token;
			$saved = preg_match( '/^[a-f0-9-]{36}$/', $token ) ? get_transient( $key ) : false;
			if ( ! is_array( $saved ) || $saved['context'] !== $context ) {
				wp_die( esc_html__( 'The preview has expired or the update has changed. Please preview it again.', 'wp-to-twitter' ) );
			}
			delete_transient( $key );
			$rendered = $saved['statuses'];
		}
		if ( $image_id ) {
			update_post_meta( $post_ID, '_wpt_custom_image', $image_id );
		}
		update_post_meta( $post_ID, '_wpt_omit_services', $omit );
		$schedule       = ( isset( $_REQUEST['tweet_schedule'] ) ) ? strtotime( sanitize_text_field( wp_unslash( $_REQUEST['tweet_schedule'] ) ) ) : wp_rand( 60, 240 );
		$print_schedule = date_i18n( get_option( 'date_format' ) . ' @ ' . get_option( 'time_format' ), $schedule );
		$offset         = ( 60 * 60 * get_option( 'gmt_offset' ) );
		$schedule       = $schedule - $offset;
		$media          = ( '1' === $upload ) ? false : true; // this is correct; the boolean logic is reversed. Blah.

		foreach ( $variants as $service => $template ) {
			if ( $variant_fields[ $service ] ) {
				update_post_meta( $post_ID, '_wpt_post_template_' . $service, $template );
			}
		}
		foreach ( $authors as $auth ) {
			$notice = '';
			$auth   = ( 'main' === $auth ) ? false : $auth;
			switch ( $action ) {
				case 'tweet':
					$account  = $auth ? (string) $auth : 'main';
					$statuses = isset( $rendered[ $account ] ) ? $rendered[ $account ] : array();
					$results  = wpt_post_to_service( $sentence, $auth, $post_ID, $media, $statuses );
					if ( is_array( $results ) ) {
						foreach ( $results as $result ) {
							$notice .= ( '' === $notice ) ? $result['notice'] : '; ' . $result['notice'];
						}
					}
					break;
				case 'schedule':
					wp_schedule_single_event(
						$schedule,
						'wpt_schedule_tweet_action',
						array(
							'id'       => $auth,
							'sentence' => $sentence,
							'rt'       => 0,
							'post_id'  => $post_ID,
						)
					);
					break;
			}
			$log = wpt_get_log( 'wpt_status_message', $post_ID );
			if ( $notice ) {
				$message = $notice;
			} else {
				$message = is_array( $log ) ? $log['message'] : $log;
			}
			if ( 'tweet' === $action && empty( $message ) ) {
				$message = __( 'The update was not sent. Check the update history for details.', 'wp-to-twitter' );
			}
			// Translators: Full text of Update, time scheduled for.
			$return = ( 'tweet' === $action ) ? $message : sprintf( __( 'Update scheduled: %1$s for %2$s', 'wp-to-twitter' ), '"' . $sentence . '"', $print_schedule );
			echo esc_html( $return );
			if ( count( $authors ) > 1 ) {
				echo '<br />';
			}
		}
	} else {
		esc_html_e( 'You are not authorized to perform this action', 'wp-to-twitter' );
	}
	die;
}

/**
 * Render and save the exact status text for a manual update confirmation.
 *
 * @param array $context Sanitized update settings.
 */
function wpt_ajax_preview_statuses( $context ) {
	$post_ID = $context['post_id'];
	if ( 'publish' !== get_post_status( $post_ID ) ) {
		wp_send_json_error( __( 'This post is no longer published or has been deleted.', 'wp-to-twitter' ) );
	}

	$statuses = array();
	$previews = array();
	$disabled = get_option( 'wpt_disabled_services', array() );
	foreach ( $context['authors'] as $author ) {
		$auth    = ( 'main' === $author || ! $author ) ? false : $author;
		$account = $auth ? (string) $auth : 'main';
		$user    = $auth ? get_userdata( $auth ) : false;
		// Translators: user ID for the account label.
		$label    = $auth ? ( $user ? sprintf( '%1$s (#%2$s)', $user->display_name, $auth ) : sprintf( __( 'User %s', 'wp-to-twitter' ), $auth ) ) : __( 'Main account', 'wp-to-twitter' );
		$services = wpt_check_connections( $auth, true );
		foreach ( $services as $service => $connected ) {
			$enabled = ! in_array( $service, $context['omit'], true ) && ! in_array( $service, array_keys( $disabled ), true );
			$enabled = apply_filters( 'wpt_service_enabled', $enabled, $post_ID, $service );
			if ( ! $connected || ! $enabled ) {
				continue;
			}
			$template = $context['variants'][ $service ];
			if ( ! $context['variant_fields'][ $service ] ) {
				$template = get_post_meta( $post_ID, '_wpt_post_template_' . $service, true );
			}
			if ( '' === $template ) {
				$template = $context['sentence'];
			}
			$text = wpt_truncate_status( $template, array(), $post_ID, false, $auth, $service, true );
			if ( ! is_string( $text ) || '' === $text ) {
				wp_send_json_error( __( 'The update is empty and cannot be sent.', 'wp-to-twitter' ) );
			}
			$statuses[ $account ][ $service ] = $text;
			$previews[]                       = array(
				/* translators: 1: account name, 2: service name. */
				'label' => sprintf( __( '%1$s - %2$s', 'wp-to-twitter' ), $label, ucfirst( $service ) ),
				'text'  => $text,
			);
		}
	}
	if ( empty( $previews ) ) {
		wp_send_json_error( __( 'No connected services are selected for this update.', 'wp-to-twitter' ) );
	}

	$token = wp_generate_uuid4();
	$key   = 'wpt_preview_' . get_current_user_id() . '_' . $token;
	if ( ! set_transient(
		$key,
		array(
			'context'  => $context,
			'statuses' => $statuses,
		),
		10 * MINUTE_IN_SECONDS
	) ) {
		wp_send_json_error( __( 'The preview could not be saved. Please try again.', 'wp-to-twitter' ) );
	}
	wp_send_json_success(
		array(
			'token'    => $token,
			'previews' => $previews,
		)
	);
}
