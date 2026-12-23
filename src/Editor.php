<?php
/**
 * The way into the guided form: "Add case study" in the admin menu opens a new post that already holds it, and the
 * title above it asks for the customer's question.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Editor {

	/** The new-post address's own argument. */
	private const FLAG = 'aiwm-case-study';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_filter( 'default_content', array( self::class, 'content' ), 10, 2 );
		add_filter( 'enter_title_here', array( self::class, 'title_hint' ), 10, 2 );
	}

	/** On admin_menu. */
	public static function menu(): void {
		if ( ! use_block_editor_for_post_type( 'post' ) ) {
			return; // The form is a block: the classic editor would show its markup instead.
		}
		add_menu_page( '', __( 'Add case study', 'ai-with-me-case-studies' ), 'edit_posts', 'post-new.php?' . self::FLAG . '=1', '', 'dashicons-format-gallery', 6 );
	}

	/** On default_content: a new post opened from the menu starts with the form. */
	public static function content( $content, $post ) {
		return self::asked( $post ) && use_block_editor_for_post( $post ) ? Block::content( array() ) : $content;
	}

	/** On enter_title_here: what the title is for, on a case study. */
	public static function title_hint( $text, $post ) {
		return $post instanceof \WP_Post && ( self::asked( $post ) || has_block( Block::NAME, $post ) )
			? __( 'The customer\'s question, such as: Why won\'t my garage door open?', 'ai-with-me-case-studies' )
			: $text;
	}

	/** Whether this is a new post opened from the menu item. */
	private static function asked( $post ): bool {
		return $post instanceof \WP_Post && 'post' === $post->post_type && 'auto-draft' === $post->post_status
			&& isset( $_GET[ self::FLAG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- it only chooses what an empty new post starts with.
	}
}
