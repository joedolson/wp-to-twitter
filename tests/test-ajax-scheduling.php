<?php
/**
 * Class Tests_WP_To_Twitter_Ajax_Scheduling
 *
 * @package XPoster
 */

/**
 * Test AJAX scheduling conditions.
 */
class Tests_WP_To_Twitter_Ajax_Scheduling extends WP_UnitTestCase {
	/**
	 * Schedule the requested text and inspect the event passed to WordPress.
	 *
	 * @dataProvider scheduled_template_provider
	 *
	 * @param string|null $custom_text Custom text, or null when the field is absent.
	 * @param string      $expected Expected scheduled template.
	 */
	public function test_scheduled_template( $custom_text, $expected ) {
		update_option(
			'wpt_post_types',
			array(
				'post' => array(
					'post-published-update' => '1',
					'post-published-text'   => 'New: #title#',
					'post-edited-update'    => '1',
					'post-edited-text'      => 'Edited: #title#',
				),
			)
		);
		$previous_user = get_current_user_id();
		$user          = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'wpt_can_tweet' );
		$user->add_cap( 'wpt_tweet_now' );
		wp_set_current_user( $user->ID );
		$post_id  = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$request  = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_REQUEST = array(
			'security'       => wp_create_nonce( 'wpt-tweet-nonce' ),
			'tweet_action'   => 'schedule',
			'tweet_post_id'  => $post_id,
			'tweet_schedule' => '2030-01-01 12:00:00',
		);
		if ( null !== $custom_text ) {
			$_REQUEST['tweet_text'] = $custom_text;
		}

		$scheduled = null;
		$capture   = function ( $pre, $event ) use ( &$scheduled ) {
			$scheduled = $event;
			throw new RuntimeException( 'Scheduled event captured' );
		};
		add_filter( 'pre_schedule_event', $capture, 10, 2 );
		try {
			wpt_ajax_tweet();
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Scheduled event captured', $exception->getMessage() );
		} finally {
			remove_filter( 'pre_schedule_event', $capture, 10 );
			$_REQUEST = $request;
			wp_set_current_user( $previous_user );
		}

		$this->assertNotNull( $scheduled );
		$this->assertSame( 'wpt_schedule_tweet_action', $scheduled->hook );
		$this->assertSame( $expected, $scheduled->args['sentence'] );
	}

	/**
	 * Generate test cases that changing the scheduled text requires a new preview.
	 *
	 * @dataProvider scheduled_template_provider
	 * @return array Test cases for missing, empty, and custom text.
	 */
	public function scheduled_template_provider() {
		return array(
			'missing text' => array( null, 'New: #title#' ),
			'empty text'   => array( '', 'New: #title#' ),
			'custom text'  => array( 'Custom: #title#', 'Custom: #title#' ),
		);
	}
}
