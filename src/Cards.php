<?php
/**
 * The case-study card and the scroll row that holds cards, shared by the list block and (from Task 3) Related, plus
 * the one sanitiser every 0.2.0 render passes through. A card's cover and title are real links, so the list works with
 * JavaScript off; the cover is 0.1.0's click-to-load link, so nothing loads from YouTube before a click.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Cards {

	/** The handle of the scroller's script and of its style. */
	public const SCROLLER = 'aiwm-cs-scroller';

	/** On init: the scroller's style (both block.json files list it) and its script (enqueued by scroller()). */
	public static function register(): void {
		$base  = plugin_dir_url( AIWM_CASE_STUDIES_FILE ) . 'assets/';
		$asset = require dirname( AIWM_CASE_STUDIES_FILE ) . '/assets/scroller.asset.php';
		wp_register_style( self::SCROLLER, $base . 'scroller.css', array(), $asset['version'] );
		wp_register_script(
			self::SCROLLER,
			$base . 'scroller.js',
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			self::SCROLLER,
			'aiwmCsScroller',
			array(
				'previous'      => __( 'Previous', 'ai-with-me-case-studies' ),
				'next'          => __( 'Next', 'ai-with-me-case-studies' ),
				'previousLabel' => __( 'Previous jobs', 'ai-with-me-case-studies' ),
				'nextLabel'     => __( 'Next jobs', 'ai-with-me-case-studies' ),
			)
		);
	}

	/**
	 * The one sanitiser for 0.2.0 markup: what post content may hold, plus tabindex on div, aside and ul (post kses
	 * drops it, and the scroll region and the single view need it).
	 */
	public static function allowed_html(): array {
		$allowed = wp_kses_allowed_html( 'post' );
		foreach ( array( 'div', 'aside', 'ul' ) as $tag ) {
			$allowed[ $tag ]             = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] ) ? $allowed[ $tag ] : array();
			$allowed[ $tag ]['tabindex'] = true;
		}
		return $allowed;
	}

	/**
	 * Text for a card: decoded, its whitespace runs as single spaces, and when longer than $max code points cut at the
	 * last space within them, with "…" after. A text with no space in reach is cut at $max.
	 */
	public static function shorten( string $text, int $max = 140 ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', Block::decode( $text ) ) );
		if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max + 1, 'UTF-8' );
		$space = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		$cut   = false === $space || 0 === $space ? mb_substr( $text, 0, $max, 'UTF-8' ) : mb_substr( $cut, 0, $space, 'UTF-8' );
		return rtrim( $cut ) . '…';
	}

	/**
	 * One case study as a card: the click-to-load cover, the location as an eyebrow, the title linking to the post, and
	 * the three parts shortened. Empty when the video fails the rules. Every value is escaped here.
	 *
	 * @param \WP_Post $post  The case study.
	 * @param array    $attrs Its block's attributes (Block::attrs_of()).
	 */
	public static function card( \WP_Post $post, array $attrs ): string {
		$video = Video::parse( isset( $attrs['video'] ) && is_array( $attrs['video'] ) ? $attrs['video'] : array(), Video::ANY_READER );
		if ( null === $video ) {
			return '';
		}
		$body     = '';
		$location = Block::text( $attrs, 'location' );
		if ( '' !== $location && ! preg_match( '/[\r\n]/', $location ) ) {
			$body .= '<p class="aiwm-cs-eyebrow">' . esc_html( Block::decode( $location ) ) . '</p>';
		}
		$body .= '<h3 class="aiwm-cs-card-title"><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( Block::display_title( $post->ID ) ) . '</a></h3>';

		$parts    = '';
		$headings = Block::headings();
		foreach ( Block::PARTS as $key ) {
			$text = self::shorten( Block::text( $attrs, $key ) );
			if ( '' !== $text ) {
				$parts .= '<div><dt>' . esc_html( $headings[ $key ] ) . '</dt><dd>' . esc_html( $text ) . '</dd></div>';
			}
		}
		if ( '' !== $parts ) {
			$body .= '<dl class="aiwm-cs-parts">' . $parts . '</dl>';
		}
		return '<article class="aiwm-cs-card"><figure class="aiwm-cs-clip"><div class="aiwm-cs-frame">' . Block::cover( $video, $attrs ) . '</div></figure>'
			. '<div class="aiwm-cs-card-body">' . $body . '</div></article>';
	}

	/**
	 * Items as a list. One item is a plain list with nothing focusable; more sit in a scroll region labelled by
	 * $label_id, keyboard-focusable, and enqueue the scroller's script. Items are markup already escaped.
	 *
	 * @param string   $label_id The id of the heading that names the region.
	 * @param string[] $items    One card (or Related item) each.
	 * @param string   $variant  "row" (sideways) or "column" (Related's column at full width).
	 */
	public static function scroller( string $label_id, array $items, string $variant ): string {
		$list = '<ul class="aiwm-cs-items">';
		foreach ( $items as $item ) {
			$list .= '<li>' . $item . '</li>';
		}
		$list .= '</ul>';
		if ( count( $items ) < 2 ) {
			return $list;
		}
		wp_enqueue_script( self::SCROLLER );
		$variant = 'column' === $variant ? 'column' : 'row';
		return '<div class="aiwm-cs-scroller aiwm-cs-scroller--' . $variant . '" role="region" tabindex="0" aria-labelledby="' . esc_attr( $label_id ) . '">' . $list . '</div>';
	}
}
