<?php
/**
 * Test site credentials supplied by PHP constants.
 *
 * @package XPoster
 */

/**
 * Exercise credential precedence and connection controls.
 */
class Tests_WP_To_Twitter_Constant_Credentials extends WP_UnitTestCase {
	/**
	 * Constant credentials are verified, used, and can be disconnected without disclosure.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_constant_credentials_connect_and_disconnect() {
		define( 'WPT_BLUESKY_USERNAME', '@Example.bsky.social' );
		define( 'WPT_BLUESKY_TOKEN', 'blue-secret' );
		define( 'WPT_MASTODON_INSTANCE', 'mastodon.example' );
		define( 'WPT_MASTODON_TOKEN', 'mastodon-secret' );
		define( 'WPT_X_CONSUMER_KEY', 'consumer-key' );
		define( 'WPT_X_CONSUMER_SECRET', 'consumer-secret' );
		define( 'WPT_X_ACCESS_TOKEN', 'access-token' );
		define( 'WPT_X_ACCESS_TOKEN_SECRET', 'access-secret' );
		define( 'WPT_X_BEARER_TOKEN', 'bearer-secret' );

		$requests = array();
		$filter   = function ( $preempt, $args, $url ) use ( &$requests ) {
			$requests[] = array( $url, $args );
			if ( false !== strpos( $url, 'bsky.social' ) ) {
				$body = '{"active":true,"accessJwt":"session"}';
			} elseif ( false !== strpos( $url, 'mastodon.example' ) ) {
				$body = '{"username":"example"}';
			} else {
				$body = '{"screen_name":"example"}';
			}
			return array(
				'body'     => $body,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'headers'  => array(),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );
		update_option( 'wp_debug_oauth', '1' );
		$nonce = wp_create_nonce( 'wp-to-twitter-nonce' );
		$forms = array(
			array( 'bluesky', 'wpt_update_bluesky_settings', 'wtt_connect_bluesky', 'wpt_bluesky_connection', 'wtt_bluesky_disconnect' ),
			array( 'mastodon', 'wpt_update_mastodon_settings', 'wtt_connect_mastodon', 'wpt_mastodon_connection', 'wtt_mastodon_disconnect' ),
			array( 'oauth', 'wpt_update_oauth_settings', 'wtt_connect_oauth', 'wpt_oauth_connection', 'wtt_twitter_disconnect' ),
		);
		foreach ( $forms as $form ) {
			list( $service, $update, $render, $connection, $disconnect ) = $form;
			$field = $service . '_settings';
			$this->assertFalse( $connection() );
			ob_start();
			$render();
			$html = ob_get_clean();
			$this->assertStringContainsString( 'Not connected', $html );
			$this->assertStringNotContainsString( 'class="tokens auth-fields"', $html );
			ob_start();
			$result = $update(
				false,
				array(
					$field                 => 'wtt_oauth_test',
					'_wpnonce'             => $nonce,
					'wpt_bluesky_token'    => 'posted-secret',
					'wpt_mastodon_token'   => 'posted-secret',
					'wtt_app_consumer_key' => 'posted-secret',
					'wtt_bearer_token'     => 'posted-secret',
				)
			);
			$output = ob_get_clean();
			$this->assertSame( 'success', $result );
			$this->assertStringNotContainsString( 'secret', $output );
			$this->assertNotFalse( $connection() );
			ob_start();
			$render();
			$html = ob_get_clean();
			$this->assertStringContainsString( 'Connected using credentials configured in PHP constants.', $html );
			$this->assertStringNotContainsString( 'blue-secret', $html );
			$this->assertStringNotContainsString( 'mastodon-secret', $html );
			$this->assertStringNotContainsString( 'consumer-secret', $html );
			$this->assertSame(
				'cleared',
				$update(
					false,
					array(
						$field     => $disconnect,
						'_wpnonce' => $nonce,
					)
				)
			);
			$this->assertFalse( $connection() );
			$this->assertSame(
				'success',
				$update(
					false,
					array(
						$field     => 'wtt_oauth_test',
						'_wpnonce' => $nonce,
					)
				)
			);
			$this->assertNotFalse( $connection() );
		}
		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 'example.bsky.social', json_decode( $requests[0][1]['body'], true )['identifier'] );
		$this->assertSame( 'blue-secret', json_decode( $requests[0][1]['body'], true )['password'] );
		$this->assertSame( 'https://mastodon.example/api/v1/accounts/verify_credentials', $requests[2][0] );
		$this->assertSame( 'Bearer mastodon-secret', $requests[2][1]['headers']['Authorization'] );
		$this->assertStringContainsString( 'oauth_consumer_key=consumer-key', $requests[4][0] );
		$this->assertSame( '', get_option( 'wpt_bluesky_token', '' ) );
		$this->assertSame( '', get_option( 'wpt_mastodon_token', '' ) );
		$this->assertSame( '', get_option( 'app_consumer_key', '' ) );
	}

	/**
	 * A single constant overrides only its own field and never user credentials.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_partial_constants_preserve_other_fields_and_users() {
		define( 'WPT_BLUESKY_TOKEN', 'constant-password' );
		update_option( 'wpt_bluesky_token', 'saved-password' );
		update_option( 'wpt_bluesky_username', 'saved.example' );
		$user = self::factory()->user->create();
		update_user_meta( $user, 'wpt_bluesky_token', 'user-password' );

		$this->assertSame( 'constant-password', wpt_get_credential( 'wpt_bluesky_token' ) );
		$this->assertSame( 'saved.example', wpt_get_credential( 'wpt_bluesky_username' ) );
		$this->assertSame( 'user-password', wpt_get_credential( 'wpt_bluesky_token', $user ) );
		ob_start();
		wtt_connect_bluesky();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'name="wpt_bluesky_username"', $html );
		$this->assertStringNotContainsString( 'name="wpt_bluesky_token"', $html );
		$this->assertStringNotContainsString( 'constant-password', $html );

		$filter = function ( $preempt, $args ) {
			$body = json_decode( $args['body'], true );
			$this->assertSame( 'saved.example', $body['identifier'] );
			$this->assertSame( 'constant-password', $body['password'] );
			return array( 'body' => '{"active":true}' );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );
		$this->assertSame(
			'success',
			wpt_update_bluesky_settings(
				false,
				array(
					'bluesky_settings'     => 'wtt_oauth_test',
					'wpt_bluesky_username' => wpt_mask_attr( 'saved.example' ),
					'_wpnonce'             => wp_create_nonce( 'wp-to-twitter-nonce' ),
				)
			)
		);
		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertSame( 'saved.example', get_option( 'wpt_bluesky_username' ) );
	}

	/**
	 * Empty constants must not fall back to previously saved credentials.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_empty_constant_cannot_connect_with_saved_value() {
		define( 'WPT_MASTODON_TOKEN', '' );
		update_option( 'wpt_mastodon_token', 'saved-password' );
		update_option( 'wpt_mastodon_instance', 'https://mastodon.example' );

		$this->assertSame(
			'nodata',
			wpt_update_mastodon_settings(
				false,
				array(
					'mastodon_settings'  => 'wtt_oauth_test',
					'wpt_mastodon_token' => 'submitted-password',
					'_wpnonce'           => wp_create_nonce( 'wp-to-twitter-nonce' ),
				)
			)
		);
		$this->assertSame( 'saved-password', get_option( 'wpt_mastodon_token' ) );
		$this->assertFalse( wpt_mastodon_connection() );
	}

	/**
	 * Existing database-backed connections do not need the new connection flags.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_saved_credentials_remain_connected() {
		update_option( 'wpt_bluesky_username', 'saved.example' );
		update_option( 'wpt_bluesky_token', 'saved-password' );
		update_option( 'wpt_mastodon_instance', 'https://mastodon.example' );
		update_option( 'wpt_mastodon_token', 'saved-token' );
		$this->assertNotFalse( wpt_bluesky_connection() );
		$this->assertNotFalse( wpt_mastodon_connection() );
	}

	/**
	 * A failed constant-backed verification must not enable posting.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_failed_verification_stays_disconnected() {
		define( 'WPT_MASTODON_TOKEN', 'invalid-token' );
		define( 'WPT_MASTODON_INSTANCE', 'https://mastodon.example' );
		$filter = function () {
			return array( 'body' => '{"error":"invalid token"}' );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );
		$this->assertSame(
			'noconnection',
			wpt_update_mastodon_settings(
				false,
				array(
					'mastodon_settings' => 'wtt_oauth_test',
					'_wpnonce'          => wp_create_nonce( 'wp-to-twitter-nonce' ),
				)
			)
		);
		remove_filter( 'pre_http_request', $filter, 10 );
		$this->assertFalse( wpt_mastodon_connection() );
	}
}
