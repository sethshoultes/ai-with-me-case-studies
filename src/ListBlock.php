<?php
/**
 * The "Case study list" block (direction A): a kicker, a heading, an intro and a banner over case-study cards, newest
 * (or oldest) first, optionally from one location. `layout` "row" (the default) puts them in a sideways scroll row;
 * "cards" shows at most three in one row, the first open and wide and the others narrow columns, each card widening
 * where it sits when opened (a stack on a narrow list; Cards::stack()). Dynamic: render.php calls render(), so a new case study shows
 * at once. The posts come only from Related::visible(), so a draft, a private, password or locked post never shows.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class ListBlock {

	public const NAME = 'ai-with-me-case-studies/case-study-list';

	/** In the kicker, the block's location by its display name. */
	public const LOCATION_TOKEN = '{location}';

	/**
	 * The most code points each text attribute may hold; over it, that field renders nothing. The kicker's is counted
	 * after {location} is filled in, and is 80 so "Real jobs in {location}" still shows with a location name of up to 60
	 * (Block::LIMITS['location']).
	 */
	public const LIMITS = array(
		'kicker'  => 80,
		'heading' => 120,
		'intro'   => 400,
		'banner'  => 160,
	);

	/** On init, after Cards::register(). */
	public static function register(): void {
		register_block_type( dirname( AIWM_CASE_STUDIES_FILE ) . '/blocks/case-study-list' );
		// As Cards::register() does for the stack script: the stylesheet's time joins its version, so a CDN that keeps
		// ?ver= URLs for years still gets each build of it.
		$style = wp_styles()->query( generate_block_asset_handle( self::NAME, 'style' ), 'registered' );
		$mtime = filemtime( dirname( AIWM_CASE_STUDIES_FILE ) . '/blocks/case-study-list/style.css' );
		if ( $style instanceof \_WP_Dependency && false !== $mtime ) {
			$style->ver = ( is_string( $style->ver ) ? $style->ver : '' ) . '.' . $mtime;
		}
	}

	/**
	 * What render.php prints: the list through Cards::allowed_html(), then one VideoObject per card (VideoSchema), which
	 * is outside the kses pass as kses would strip the script tag; its JSON can't close the tag.
	 *
	 * @param array $attrs The block's attributes.
	 */
	public static function output( array $attrs ): string {
		$list = self::build( $attrs );
		if ( '' === $list['html'] ) {
			return '';
		}
		$schema = '';
		foreach ( $list['posts'] as $shown ) {
			$schema .= VideoSchema::script( $shown[0], $shown[1] );
		}
		return wp_kses( $list['html'], Cards::allowed_html() ) . $schema;
	}

	/**
	 * The list, or '' when no case study matches. Every value is escaped here; render.php passes the result through
	 * Cards::allowed_html() as a second net.
	 *
	 * @param array $attrs The block's attributes.
	 */
	public static function render( array $attrs ): string {
		return self::build( $attrs )['html'];
	}

	/**
	 * The list's HTML ('' when no case study matches) and each post it shows with its block's attributes.
	 *
	 * @param array $attrs The block's attributes.
	 * @return array{html: string, posts: array<int, array{0: \WP_Post, 1: array}>}
	 */
	private static function build( array $attrs ): array {
		$ids    = Related::ids(); // Newest first.
		$layout = isset( $attrs['layout'] ) && 'cards' === $attrs['layout'] ? 'cards' : 'row';
		$count  = isset( $attrs['count'] ) && is_int( $attrs['count'] ) ? min( 12, max( 1, $attrs['count'] ) ) : 6;
		if ( 'cards' === $layout ) {
			$count = min( $count, Cards::STACK_MAX ); // At most three, whatever the count.
		}
		$location = isset( $attrs['location'] ) && is_string( $attrs['location'] ) ? sanitize_title( $attrs['location'] ) : '';
		if ( '' !== $location ) {
			$ids = array_values( array_filter( $ids, static fn( int $id ) => has_term( $location, Location::TAXONOMY, $id ) ) );
		}
		if ( isset( $attrs['newestFirst'] ) && false === $attrs['newestFirst'] ) {
			$ids = array_reverse( $ids );
		}

		// Related::visible() is the one gate (hard checks, then the visitor filter), run as an anonymous visitor.
		$cards = array();
		$posts = array();
		foreach ( Related::visible( $ids, $count ) as $id ) {
			$post = get_post( $id );
			$own  = $post instanceof \WP_Post ? Block::attrs_of( $post ) ?? array() : array();
			// A list filtered to one place names it already: its cards don't repeat it.
			$card = $post instanceof \WP_Post ? Cards::card( $post, $own, '' === $location ) : '';
			if ( '' !== $card ) {
				$cards[] = $card;
				$posts[] = array( $post, $own );
			}
		}
		if ( array() === $cards ) {
			return array(
				'html'  => '',
				'posts' => array(),
			);
		}

		$id      = wp_unique_id( 'aiwm-cs-list-' );
		$html    = '<div class="wp-block-ai-with-me-case-studies-case-study-list aiwm-cs-list' . ( 'cards' === $layout ? ' aiwm-cs-list--cards' : '' ) . ' alignwide">';
		$kicker  = self::kicker( $attrs, $location );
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
		return array(
			'html'  => $html . ( 'cards' === $layout ? Cards::stack( $cards ) : Cards::scroller( $id, $cards, 'row' ) ) . '</div>',
			'posts' => $posts,
		);
	}

	/**
	 * The kicker, its {location} filled with the display name of the block's location. With no location, a kicker such
	 * as "Real jobs in {location}" drops " in {location}" (or near, around, across), so it reads "Real jobs", and any
	 * other {location} is left out. Plain text, '' when over its limit; escape it where it is printed.
	 *
	 * @param array  $attrs The block's attributes.
	 * @param string $slug  The block's location, as a term slug, or ''.
	 */
	private static function kicker( array $attrs, string $slug ): string {
		$value = isset( $attrs['kicker'] ) && is_string( $attrs['kicker'] ) ? trim( Block::decode( $attrs['kicker'] ) ) : '';
		if ( str_contains( $value, self::LOCATION_TOKEN ) ) {
			$name = self::location_name( $slug );
			if ( '' === $name ) {
				$value = (string) preg_replace( '/\s*\b(?:in|near|around|across)\s+' . preg_quote( self::LOCATION_TOKEN, '/' ) . '/iu', '', $value );
			}
			$value = str_replace( self::LOCATION_TOKEN, $name, $value );
			// Spaces run together, and no dash, colon or comma left hanging at either end.
			$value = (string) preg_replace( '/^[\s\-–—:|,·]+|[\s\-–—:|,·]+$/u', '', (string) preg_replace( '/\s+/u', ' ', $value ) );
		}
		return mb_strlen( $value, 'UTF-8' ) <= self::LIMITS['kicker'] ? $value : '';
	}

	/**
	 * The display name of a location term, as plain text, or '' when there is none.
	 *
	 * @param string $slug A term slug, or ''.
	 */
	private static function location_name( string $slug ): string {
		$term = '' !== $slug ? get_term_by( 'slug', $slug, Location::TAXONOMY ) : false;
		return $term instanceof \WP_Term ? trim( Block::decode( $term->name ) ) : '';
	}

	/** A text attribute decoded and trimmed, or '' when it is missing, not a string or over its limit. */
	private static function text( array $attrs, string $key ): string {
		$value = isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) ? trim( Block::decode( $attrs[ $key ] ) ) : '';
		return mb_strlen( $value, 'UTF-8' ) <= self::LIMITS[ $key ] ? $value : '';
	}
}
