<?php
/**
 * Makes case-study posts for the tests: a published post holding one case-study block, written by Block::content() as
 * the tools write it. Location::sync() runs on the save, so a new `location` gets its term only when the current user
 * can manage_categories (set an administrator first).
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;

trait Aiwm_Case_Studies_Case_Studies {

	/**
	 * A post holding one case-study block.
	 *
	 * @param array $attrs Block attributes, over a YouTube video and one part.
	 * @param array $post  wp_insert_post() fields, over a published post.
	 * @return int The post id.
	 */
	protected function make( array $attrs, array $post = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_status'  => 'publish',
					'post_content' => Block::content(
						array_merge(
							array(
								'video'   => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
								'problem' => 'A homeowner heard a bang.',
							),
							$attrs
						)
					),
				),
				$post
			)
		);
	}

	/** The HTML with every VideoObject script taken out, for checks on what a visitor sees and what loads. */
	protected static function without_schema( string $html ): string {
		return (string) preg_replace( '#<script type="application/ld\+json">.*?</script>#s', '', $html );
	}

	/**
	 * Each VideoObject script's JSON, decoded, in order; a script whose JSON doesn't decode is null.
	 *
	 * @return array<int, array|null>
	 */
	protected static function video_objects( string $html ): array {
		preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $m );
		return array_map( static fn( string $json ) => json_decode( $json, true ), $m[1] );
	}

	/** Runs $fn with $theme active (the test suite's own theme is classic), and puts the old one back. */
	private function in_theme( string $theme, callable $fn ): string {
		$was = get_stylesheet();
		switch_theme( $theme );
		try {
			$this->assertSame( 'twentytwentyone' !== $theme, wp_is_block_theme(), $theme . ' is the kind of theme the test needs' );
			return $fn();
		} finally {
			switch_theme( $was );
		}
	}
}
