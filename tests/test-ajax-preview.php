<?php
/**
 * Verify manual update previews.
 *
 * @package XPoster
 */

/**
 * Test AJAX preview functionality.
 */
class Tests_WP_To_Twitter_Ajax_Preview extends WP_Ajax_UnitTestCase {
	/**
	 * Post used for the preview.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Configure local connection fixtures and an authorized user.
	 */
	public function setUp(): void {
		parent::setUp();
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'wpt_can_tweet' );
		$user->add_cap( 'wpt_tweet_now' );
		wp_set_current_user( $user->ID );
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
		update_option( 'wpt_disabled_services', array() );
		update_option( 'wpt_mastodon_token', 'test-token' );
		update_option( 'wpt_mastodon_instance', 'https://example.test' );
		update_option( 'jd_post_excerpt', 200 );
		$this->post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Preview title',
			)
		);
	}

	/**
	 * Preview generation expands the selected service's text without sending it.
	 */
	public function test_preview_renders_service_template() {
		$response = $this->request_preview();

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'Mastodon: Preview title', $response['data']['previews'][0]['text'] );
		$this->assertSame( '', get_post_meta( $this->post_id, '_wpt_post_template_mastodon', true ) );
		$saved = get_transient( 'wpt_preview_' . get_current_user_id() . '_' . $response['data']['token'] );
		$this->assertSame( 'Mastodon: Preview title', $saved['statuses']['main']['mastodon'] );
	}

	/**
	 * Changing an update after preview prevents confirmation from sending it.
	 */
	public function test_changed_update_requires_another_preview() {
		$response               = $this->request_preview();
		$_POST['tweet_action']  = 'tweet';
		$_POST['preview_token'] = $response['data']['token'];
		$_POST['mastodon_text'] = 'Changed: #title#';
		$this->_last_response   = '';

		$this->expectException( 'WPAjaxDieStopException' );
		$this->expectExceptionMessage( 'preview has expired or the update has changed' );
		$this->_handleAjax( 'wpt_post_update' );
	}

	/**
	 * Users with only the general send capability cannot use manual send actions.
	 */
	public function test_preview_requires_manual_send_capability() {
		$user = wp_get_current_user();
		$user->remove_cap( 'wpt_can_tweet' );
		$user->remove_cap( 'wpt_tweet_now' );
		$_POST = array(
			'security'      => wp_create_nonce( 'wpt-tweet-nonce' ),
			'tweet_action'  => 'preview',
			'tweet_post_id' => $this->post_id,
		);

		$this->expectException( 'WPAjaxDieStopException' );
		$this->_handleAjax( 'wpt_post_update' );
	}

	/**
	 * Submit a preview request and decode its response.
	 *
	 * @return array
	 */
	private function request_preview() {
		$_POST = array(
			'security'      => wp_create_nonce( 'wpt-tweet-nonce' ),
			'tweet_action'  => 'preview',
			'tweet_post_id' => $this->post_id,
			'tweet_text'    => '',
			'mastodon_text' => 'Mastodon: #title#',
			'omit'          => array( 'mastodon' ),
		);
		try {
			$this->_handleAjax( 'wpt_post_update' );
		} catch ( WPAjaxDieContinueException $exception ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// WordPress terminates a successful AJAX response through wp_die().
		}

		return json_decode( $this->_last_response, true );
	}
}
