<?php
/**
 * The `aiwm_location` taxonomy, which follows the block's `location` attribute: the attribute is the one source, and
 * on wp_after_insert_post the post's term is set to its value. That hook runs after the REST controller sets the terms
 * the editor sent, so they can't override the attribute, and on a restored revision (core's Undo of an edit), so the
 * term comes back with the content. The editor shows no panel for it. The tools never set the term themselves.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Location {

	public const TAXONOMY = 'aiwm_location';

	/** On init. Its own capabilities: managing terms is an editor's, assigning one is any writer's. */
	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			'post',
			array(
				'labels'            => array(
					'name'          => __( 'Case study locations', 'ai-with-me-case-studies' ),
					'singular_name' => __( 'Case study location', 'ai-with-me-case-studies' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'meta_box_cb'       => false,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'case-study-location' ),
				'capabilities'      => array(
					'manage_terms' => 'manage_categories',
					'edit_terms'   => 'manage_categories',
					'delete_terms' => 'manage_categories',
					'assign_terms' => 'edit_posts',
				),
			)
		);
	}

	/**
	 * On wp_after_insert_post: sets the post's location term to its case-study block's `location`. Returns at once for a
	 * revision, an autosave, or a post with no case-study block. A new term is made only when the saving user can
	 * manage_categories; otherwise an existing term of that name, or none.
	 */
	public static function sync( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type || ! has_block( Block::NAME, $post ) ) {
			return;
		}
		$attrs = null;
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			if ( Block::NAME === $block['blockName'] ) {
				$attrs = $block['attrs'];
				break;
			}
		}
		if ( null === $attrs ) {
			return;
		}
		$name = isset( $attrs['location'] ) && is_string( $attrs['location'] ) ? trim( $attrs['location'] ) : '';
		wp_set_object_terms( $post_id, self::term_ids( $name ), self::TAXONOMY );
	}

	/**
	 * For a tool's answer after the save: a warning, in plain words, when the post has a location but sync could not
	 * list it under its term (a person who can't add a new location, or a failed term write). Null when it is listed.
	 */
	public static function problem( int $post_id, string $location ): ?string {
		$name = trim( $location );
		if ( '' === $name ) {
			return null;
		}
		// By term id, through the same lookup sync() uses: it ignores case and reads "&" as WordPress stores it ("&amp;").
		$term = get_term_by( 'name', $name, self::TAXONOMY );
		$ids  = wp_get_object_terms( $post_id, self::TAXONOMY, array( 'fields' => 'ids' ) );
		if ( $term instanceof \WP_Term && is_array( $ids ) && in_array( $term->term_id, array_map( 'intval', $ids ), true ) ) {
			return null;
		}
		return __( 'The draft is saved and shows its location, but the location could not be added to the site\'s list of case-study locations. Someone who can manage categories can add it in WordPress.', 'ai-with-me-case-studies' );
	}

	/** The one term for this location name, or none. */
	private static function term_ids( string $name ): array {
		if ( '' === $name || mb_strlen( Block::decode( $name ), 'UTF-8' ) > Block::LIMITS['location'] || preg_match( '/[\r\n]/', $name ) ) {
			return array();
		}
		$term = get_term_by( 'name', $name, self::TAXONOMY );
		if ( $term instanceof \WP_Term ) {
			return array( $term->term_id );
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return array();
		}
		$made = wp_insert_term( $name, self::TAXONOMY );
		return is_wp_error( $made ) ? array() : array( (int) $made['term_id'] );
	}
}
