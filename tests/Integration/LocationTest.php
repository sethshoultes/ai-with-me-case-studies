<?php
/**
 * The location term follows the block's `location` attribute on wp_after_insert_post, after any terms the editor
 * sends, comes back with a restored revision, leaves revisions, autosaves and other posts alone, and is made new only
 * by someone who can manage_categories.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;
use AIWithMeCaseStudies\Location;

class LocationTest extends WP_UnitTestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
	}

	public function test_saving_a_case_study_sets_its_one_term(): void {
		$post = $this->case_study( 'Northside' );
		$this->assertSame( array( 'Northside' ), self::terms( $post ) );
	}

	public function test_changing_the_location_moves_the_term(): void {
		$post = $this->case_study( 'Northside' );
		$this->update( $post, 'Southside' );
		$this->assertSame( array( 'Southside' ), self::terms( $post ) );
	}

	public function test_clearing_the_location_clears_the_term(): void {
		$post = $this->case_study( 'Northside' );
		$this->update( $post, '' );
		$this->assertSame( array(), self::terms( $post ) );
	}

	public function test_restoring_a_revision_brings_back_the_attribute_and_the_term(): void {
		$post = $this->case_study( 'Northside' );
		wp_save_post_revision( $post );
		$this->update( $post, 'Southside' );
		$this->assertSame( array( 'Southside' ), self::terms( $post ) );

		$earlier = null;
		foreach ( wp_get_post_revisions( $post ) as $revision ) {
			if ( str_contains( $revision->post_content, '"location":"Northside"' ) ) {
				$earlier = $revision;
			}
		}
		$this->assertNotNull( $earlier, 'a revision holds the Northside content' );

		wp_restore_post_revision( $earlier->ID );
		$this->assertSame( 'Northside', parse_blocks( get_post( $post )->post_content )[0]['attrs']['location'] );
		$this->assertSame( array( 'Northside' ), self::terms( $post ) );
	}

	public function test_a_revision_is_left_untouched(): void {
		$post     = $this->case_study( 'Northside' );
		$revision = _wp_put_post_revision( get_post( $post ) );
		$this->assertIsInt( $revision );
		wp_delete_object_term_relationships( $post, Location::TAXONOMY );

		Location::sync( $revision );
		$this->assertSame( array(), self::terms( $revision ) );
		$this->assertSame( array(), self::terms( $post ), 'nor its post' );
	}

	public function test_an_autosave_is_left_untouched(): void {
		$post     = $this->case_study( 'Northside' );
		$autosave = _wp_put_post_revision( get_post( $post ), true );
		$this->assertIsInt( $autosave );
		$this->assertNotFalse( wp_is_post_autosave( $autosave ) );
		wp_delete_object_term_relationships( $post, Location::TAXONOMY );

		Location::sync( $autosave );
		$this->assertSame( array(), self::terms( $autosave ) );
		$this->assertSame( array(), self::terms( $post ), 'nor its post' );
	}

	public function test_a_post_with_no_case_study_block_is_left_untouched(): void {
		$post = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>A homeowner wrote in.</p><!-- /wp:paragraph -->' ) );
		wp_set_object_terms( $post, array( 'Eastside' ), Location::TAXONOMY );

		Location::sync( $post );
		$this->assertSame( array( 'Eastside' ), self::terms( $post ) );
	}

	public function test_a_writer_without_manage_categories_gets_an_existing_term_or_none(): void {
		wp_insert_term( 'Uptown', Location::TAXONOMY );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->assertFalse( current_user_can( 'manage_categories' ) );

		$new = $this->case_study( 'Westside', $author );
		$this->assertSame( array(), self::terms( $new ), 'no new term' );
		$this->assertEmpty( term_exists( 'Westside', Location::TAXONOMY ) );
		$this->assertSame( 'Westside', parse_blocks( get_post( $new )->post_content )[0]['attrs']['location'], 'the block keeps the attribute' );

		$existing = $this->case_study( 'Uptown', $author );
		$this->assertSame( array( 'Uptown' ), self::terms( $existing ) );
	}

	public function test_the_taxonomy_has_its_own_capabilities(): void {
		$tax = get_taxonomy( Location::TAXONOMY );
		$this->assertSame( 'manage_categories', $tax->cap->manage_terms );
		$this->assertSame( 'edit_posts', $tax->cap->assign_terms );
		$this->assertFalse( $tax->meta_box_cb, 'no editor panel to fight the attribute' );
		$this->assertTrue( $tax->show_in_rest );
	}

	public function test_a_rest_save_that_sends_another_term_ends_with_the_attributes_term(): void {
		$post      = $this->case_study( 'Northside' );
		$eastside  = wp_insert_term( 'Eastside', Location::TAXONOMY )['term_id'];
		$rest_base = get_taxonomy( Location::TAXONOMY )->rest_base ? get_taxonomy( Location::TAXONOMY )->rest_base : Location::TAXONOMY;

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post );
		$request->set_body_params(
			array(
				'content'  => Block::content(
					array(
						'video'    => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
						'location' => 'Southside',
						'problem'  => 'A homeowner heard a bang.',
					)
				),
				$rest_base => array( $eastside ),
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );

		$this->assertSame( array( 'Southside' ), self::terms( $post ), 'the attribute wins over the term the editor sent' );
	}

	/** A draft holding one case-study block with this location, saved as this user (default: the admin). */
	private function case_study( string $location, int $author = 0 ): int {
		return self::factory()->post->create(
			array(
				'post_author'  => $author ? $author : $this->admin,
				'post_status'  => 'draft',
				'post_content' => Block::content(
					array(
						'video'    => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
						'location' => $location,
						'problem'  => 'A homeowner heard a bang.',
					)
				),
			)
		);
	}

	private function update( int $post, string $location ): void {
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => Block::content(
					array(
						'video'    => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
						'location' => $location,
						'problem'  => 'A homeowner heard a bang.',
					)
				),
			)
		);
	}

	/** @return string[] The post's location term names. */
	private static function terms( int $post ): array {
		$names = wp_get_object_terms( $post, Location::TAXONOMY, array( 'fields' => 'names' ) );
		return is_wp_error( $names ) ? array() : $names;
	}
}
