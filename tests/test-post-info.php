<?php
/**
 * Class Tests_WP_To_Twitter_Post_Info
 *
 * @package XPoster
 */

/**
 * Verify post information reads request data only from valid core save requests.
 */
class Tests_WP_To_Twitter_Post_Info extends WP_UnitTestCase {
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	/**
	 * The unsaved title should only be used when the core post-save nonce is valid.
	 */
	public function test_post_title_fallback_requires_valid_core_nonce() {
		$post_id       = self::factory()->post->create( array( 'post_title' => '' ) );
		$original_post = $_POST;

		try {
			$_POST     = array(
				'title'    => 'Submitted title',
				'_wpnonce' => wp_create_nonce( 'update-post_' . $post_id ),
			);
			$post_info = wpt_post_info( $post_id );
			$this->assertSame( 'Submitted title', $post_info['postTitle'] );

			$_POST['_wpnonce'] = 'invalid';
			$post_info         = wpt_post_info( $post_id );
			$this->assertSame( '', $post_info['postTitle'] );
		} finally {
			$_POST = $original_post;
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}
