<?php
/**
 * The way into the guided form, and that nothing changes for any other post.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;

class EditorTest extends WP_UnitTestCase {

	use Aiwm_Case_Studies_Case_Studies;

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/post.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	public function tear_down(): void {
		unset( $_GET['aiwm-case-study'] );
		parent::tear_down();
	}

	private static function title_hint( WP_Post $post ): string {
		return apply_filters( 'enter_title_here', 'Add title', $post ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's filter.
	}

	public function test_a_new_post_from_the_menu_holds_the_form_and_asks_for_the_question(): void {
		$_GET['aiwm-case-study'] = '1';
		$post                    = get_default_post_to_edit( 'post', true );
		$this->assertTrue( has_block( Block::NAME, $post->post_content ) );
		$this->assertStringStartsWith( 'The customer\'s question', self::title_hint( $post ) );
		$this->assertSame( '', get_default_post_to_edit( 'page', true )->post_content, 'only a post' );
	}

	public function test_the_classic_editor_gets_no_block_markup_and_no_menu_item(): void {
		$_GET['aiwm-case-study'] = '1';
		add_filter( 'use_block_editor_for_post', '__return_false' );
		$this->assertSame( '', get_default_post_to_edit( 'post', true )->post_content );

		add_filter( 'use_block_editor_for_post_type', '__return_false' );
		$GLOBALS['menu'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- what a request starts with.
		\AIWithMeCaseStudies\Editor::menu();
		$this->assertSame( array(), $GLOBALS['menu'] );
		remove_filter( 'use_block_editor_for_post_type', '__return_false' );
		\AIWithMeCaseStudies\Editor::menu();
		$this->assertCount( 1, $GLOBALS['menu'] );
	}

	public function test_any_other_new_post_is_left_alone(): void {
		$post = get_default_post_to_edit( 'post', true );
		$this->assertSame( '', $post->post_content );
		$this->assertSame( 'Add title', self::title_hint( $post ) );
	}

	public function test_a_saved_case_study_asks_for_the_question_too(): void {
		$this->assertStringStartsWith( 'The customer\'s question', self::title_hint( get_post( $this->make( array() ) ) ) );
	}
}
