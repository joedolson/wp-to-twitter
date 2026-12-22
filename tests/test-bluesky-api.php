<?php
/**
 * Test Bluesky authentication responses.
 *
 * @package XPoster
 */

/**
 * Verify that authenticated requests handle failed sessions safely.
 */
class Tests_WP_To_Twitter_Bluesky_Api extends WP_UnitTestCase {
	/**
	 * Provide invalid session responses.
	 *
	 * @return array Authentication failure fixtures.
	 */
	public function invalid_session_responses() {
		return array(
			'api error'       => array( '{"error":"AuthFailed","message":"Invalid credentials"}', 'Invalid credentials' ),
			'json string'     => array( '"unexpected response"', null ),
			'invalid json'    => array( 'not json', null ),
			'missing token'   => array( '{}', null ),
			'empty token'     => array( '{"accessJwt":""}', null ),
			'whitespace'      => array( '{"accessJwt":"  "}', null ),
			'nonstring token' => array( '{"accessJwt":[]}', null ),
			'transport error' => array( new WP_Error( 'http_error', 'Connection failed' ), 'Connection failed' ),
		);
	}

	/**
	 * Failed authentication must stop both kinds of authenticated request.
	 *
	 * @dataProvider invalid_session_responses
	 *
	 * @param string|WP_Error $session_response Mock session response.
	 * @param string|null     $message Expected error detail.
	 */
	public function test_failed_authentication_stops_posts_and_uploads( $session_response, $message ) {
		foreach ( array(
			array( 'text' => 'Hello' ),
			array(
				'content-type' => 'image/png',
				'data'         => 'image',
			),
		) as $data ) {
			$requests = array();
			$filter   = function ( $preempt, $args, $url ) use ( $session_response, &$requests ) {
				$requests[] = $url;
				if ( is_wp_error( $session_response ) ) {
					return $session_response;
				}
				return array( 'body' => $session_response );
			};
			add_filter( 'pre_http_request', $filter, 10, 3 );
			try {
				$api    = new Wpt_Bluesky_Api( 'example.test', 'password' );
				$result = $api->call_api( 'https://bsky.social/xrpc/test', $data );
			} finally {
				remove_filter( 'pre_http_request', $filter, 10 );
			}

			$this->assertSame( array( 'https://bsky.social/xrpc/com.atproto.server.createSession' ), $requests );
			$this->assertSame( 'Bluesky authentication failed.', $result['error'] );
			if ( null !== $message ) {
				$this->assertSame( $message, $result['message'] );
			}
		}
	}

	/**
	 * Successful sessions authorize both JSON and media requests.
	 */
	public function test_valid_session_authorizes_posts_and_uploads() {
		foreach ( array(
			array( 'text' => 'Hello' ),
			array(
				'content-type' => 'image/png',
				'data'         => 'image',
			),
		) as $data ) {
			$requests = array();
			$filter   = function ( $preempt, $args, $url ) use ( &$requests ) {
				$requests[] = array(
					'url'  => $url,
					'args' => $args,
				);
				$body       = 1 === count( $requests ) ? '{"accessJwt":"test-token"}' : '{"cid":"created"}';
				return array( 'body' => $body );
			};
			add_filter( 'pre_http_request', $filter, 10, 3 );
			try {
				$api    = new Wpt_Bluesky_Api( 'example.test', 'password' );
				$result = $api->call_api( 'https://bsky.social/xrpc/test', $data );
			} finally {
				remove_filter( 'pre_http_request', $filter, 10 );
			}

			$this->assertCount( 2, $requests );
			$this->assertSame( 'Bearer test-token', $requests[1]['args']['headers']['Authorization'] );
			$this->assertSame( array( 'cid' => 'created' ), $result );
		}
	}
}
