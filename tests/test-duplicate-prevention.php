<?php
/**
 * Class Tests_WP_To_Twitter_Duplicate_Prevention
 *
 * @package XPoster
 */

/**
 * Verify duplicate-prevention logic for status updates.
 */
class Tests_WP_To_Twitter_Duplicate_Prevention extends WP_UnitTestCase {
	/**
	 * Clean option/transient state before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		delete_option( 'wpt_disabled_services' );
		delete_option( 'wpt_last_x' );
		update_option( 'wtt_twitter_username', 'siteacct' );
		update_option( 'wpt_x_length', 1000 );
		update_option( 'jd_post_excerpt', 200 );
	}

	/**
	 * Clean persisted state after each test.
	 */
	public function tearDown(): void {
		delete_option( 'wpt_last_x' );

		parent::tearDown();
	}

	/**
	 * Build a simple published post fixture.
	 *
	 * @return int
	 */
	protected function create_published_post() {
		return self::factory()->post->create(
			array(
				'post_title'   => 'Duplicate Test Post',
				'post_content' => 'Content for duplicate prevention testing.',
				'post_excerpt' => 'Duplicate excerpt',
				'post_status'  => 'publish',
			)
		);
	}

	/**
	 * The second immediate check should be blocked by the recent transient gate.
	 */
	public function test_recent_transient_blocks_immediate_duplicate() {
		$post_id = $this->create_published_post();

		$this->assertFalse( wpt_check_recent_tweet( $post_id, false ) );
		$this->assertTrue( wpt_check_recent_tweet( $post_id, false ) );
	}

	/**
	 * If rendered status matches last sent value, the service should be blocked.
	 */
	public function test_prepare_post_blocks_identical_last_sent_status() {
		$post_id  = $this->create_published_post();
		$template = 'New post: #title# #url#';
		$status   = wpt_truncate_status( $template, array(), $post_id, false, false, 'x' );
		$services = array( 'x' => true );

		update_option( 'wpt_last_x', $status );

		$checks = wpt_prepare_post( $post_id, false, $template, $services );

		$this->assertArrayHasKey( 'x', $checks );
		$this->assertFalse( $checks['x'] );
	}

	/**
	 * If rendered status does not match the last sent value, the service should be allowed.
	 */
	public function test_prepare_post_allows_non_identical_last_sent_status() {
		$post_id  = $this->create_published_post();
		$template = 'New post: #title# #url#';
		$services = array( 'x' => true );

		update_option( 'wpt_last_x', 'This is a different prior status' );

		$checks = wpt_prepare_post( $post_id, false, $template, $services );

		$this->assertArrayHasKey( 'x', $checks );
		$this->assertNotFalse( $checks['x'] );
		$this->assertSame( wpt_truncate_status( $template, array(), $post_id, false, false, 'x' ), $checks['x'] );
	}

	/**
	 * Confirmed previews are sent unchanged and do not enable unpreviewed services.
	 */
	public function test_prepare_post_uses_confirmed_preview() {
		$post_id = $this->create_published_post();
		update_post_meta( $post_id, '_wpt_post_template_x', 'A different template' );

		$checks = wpt_prepare_post(
			$post_id,
			false,
			'New post: #title#',
			array(
				'x'        => true,
				'mastodon' => true,
			),
			array( 'x' => 'The confirmed update' )
		);

		$this->assertSame( 'The confirmed update', $checks['x'] );
		$this->assertFalse( $checks['mastodon'] );
	}

	/**
	 * One service's custom template must not become another service's default.
	 */
	public function test_prepare_post_keeps_service_templates_separate() {
		$post_id  = $this->create_published_post();
		$template = 'New post: #title#';
		update_post_meta( $post_id, '_wpt_post_template_x', 'X only: #title#' );

		$checks = wpt_prepare_post(
			$post_id,
			false,
			$template,
			array(
				'x'        => true,
				'mastodon' => true,
			)
		);

		$this->assertSame( wpt_truncate_status( $template, array(), $post_id, false, false, 'mastodon' ), $checks['mastodon'] );
		$this->assertNotSame( $checks['x'], $checks['mastodon'] );
	}
}
