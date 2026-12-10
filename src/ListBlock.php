<?php
/**
 * The "Case study list" block (direction A): a kicker, a heading, an intro and a banner over a row of case-study cards,
 * newest (or oldest) first, optionally from one location. Dynamic: render.php calls render(), so a new case study shows
 * at once. The posts come only from Related::visible(), so a draft, a private, password or locked post never shows.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class ListBlock {

	public const NAME = 'ai-with-me-case-studies/case-study-list';

	/** The most code points each text attribute may hold; over it, that field renders nothing. */
	public const LIMITS = array(
		'kicker'  => 40,
		'heading' => 120,
		'intro'   => 400,
		'banner'  => 160,
	);

	/** On init, after Cards::register(). */
	public static function register(): void {
		register_block_type( dirname( AIWM_CASE_STUDIES_FILE ) . '/blocks/case-study-list' );
	}

	/**
	 * The list, or '' when no case study matches. Every value is escaped here; render.php passes the result through
	 * Cards::allowed_html() as a second net.
	 *
	 * @param array $attrs The block's attributes.
	 */
	public static function render( array $attrs ): string {
		$ids      = Related::ids(); // Newest first.
		$count    = isset( $attrs['count'] ) && is_int( $attrs['count'] ) ? min( 12, max( 1, $attrs['count'] ) ) : 6;
		$location = isset( $attrs['location'] ) && is_string( $attrs['location'] ) ? sanitize_title( $attrs['location'] ) : '';
		if ( '' !== $location ) {
			$ids = array_values( array_filter( $ids, static fn( int $id ) => has_term( $location, Location::TAXONOMY, $id ) ) );
		}
		if ( isset( $attrs['newestFirst'] ) && false === $attrs['newestFirst'] ) {
			$ids = array_reverse( $ids );
		}

		// Related::visible() is the one gate (hard checks, then the visitor filter), run as an anonymous visitor.
		$cards = array();
		foreach ( Related::visible( $ids, $count ) as $id ) {
			$post = get_post( $id );
			$card = $post instanceof \WP_Post ? Cards::card( $post, Block::attrs_of( $post ) ?? array() ) : '';
			if ( '' !== $card ) {
				$cards[] = $card;
			}
		}
		if ( array() === $cards ) {
			return '';
		}

		$id      = wp_unique_id( 'aiwm-cs-list-' );
		$html    = '<div class="wp-block-ai-with-me-case-studies-case-study-list aiwm-cs-list alignwide">';
		$kicker  = self::text( $attrs, 'kicker' );
		$heading = self::text( $attrs, 'heading' );
		$intro   = self::text( $attrs, 'intro' );
		$banner  = self::text( $attrs, 'banner' );
		if ( '' !== $kicker ) {
			$html .= '<p class="aiwm-cs-kicker">' . esc_html( $kicker ) . '</p>';
		}
		// The region is labelled by this heading, so with none to show it still names the list, for screen readers only.
		$html .= '' !== $heading
			? '<h2 id="' . esc_attr( $id ) . '">' . esc_html( $heading ) . '</h2>'
			: '<h2 id="' . esc_attr( $id ) . '" class="screen-reader-text">' . esc_html__( 'Case studies', 'ai-with-me-case-studies' ) . '</h2>';
		if ( '' !== $intro ) {
			$html .= '<p class="aiwm-cs-intro">' . esc_html( $intro ) . '</p>';
		}
		if ( '' !== $banner ) {
			$html .= '<p class="aiwm-cs-banner">' . esc_html( $banner ) . '</p>';
		}
		return $html . Cards::scroller( $id, $cards, 'row' ) . '</div>';
	}

	/** A text attribute decoded and trimmed, or '' when it is missing, not a string or over its limit. */
	private static function text( array $attrs, string $key ): string {
		$value = isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) ? trim( Block::decode( $attrs[ $key ] ) ) : '';
		return mb_strlen( $value, 'UTF-8' ) <= self::LIMITS[ $key ] ? $value : '';
	}
}
