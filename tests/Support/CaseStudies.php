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
}
