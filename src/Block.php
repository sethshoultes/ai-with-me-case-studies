<?php
/**
 * The "Video case study" block: the content a tool writes (serialize_block() of the attributes and an escaped fallback),
 * and the layout the block renders, with every attribute re-checked at render time.
 *
 * The fallback is what a post shows when this add-on is switched off. editor.js's save() builds the same markup from
 * the same attributes, byte for byte (tests/fixtures/fallback.json holds both sides to it), so the editor never calls
 * the block invalid. A later change to the fallback adds a `deprecated` entry holding the old save(); never edit it in place.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Block {

	public const NAME = 'ai-with-me-case-studies/video-case-study';

	/** The three parts, in the layout's order, each under its heading. */
	public const PARTS = array( 'problem', 'work', 'take' );

	/** The most code points each text attribute may hold. */
	public const LIMITS = array(
		'problem'  => 600,
		'work'     => 600,
		'take'     => 600,
		'writeup'  => 4000,
		'location' => 60,
	);

	/**
	 * The fallback's headings and link text. Saved markup can't follow the site's or the editor's language (the editor
	 * would call the block invalid when either changes), so these stay as written; the rendered block translates its own.
	 */
	private const FALLBACK_LABELS = array(
		'problem' => 'What happened',
		'work'    => 'What the technician did',
		'take'    => "Expert's take",
		'link'    => 'Watch the video',
	);

	/** On init. */
	public static function register(): void {
		register_block_type( dirname( AIWM_CASE_STUDIES_FILE ) . '/blocks/video-case-study' );
	}

	/**
	 * The post content for one case study: serialize_block() of its attributes and its fallback.
	 *
	 * @param array $attrs The block's attributes; unknown keys and empty values are left out.
	 */
	public static function content( array $attrs ): string {
		$clean = array();
		$video = isset( $attrs['video'] ) && is_array( $attrs['video'] ) ? $attrs['video'] : array();
		if ( isset( $video['attachment_id'] ) && is_int( $video['attachment_id'] ) ) {
			// The fallback links to the file, and editor.js's save() can only read what the attributes hold.
			$url            = wp_get_attachment_url( $video['attachment_id'] );
			$clean['video'] = array_filter(
				array(
					'attachment_id' => $video['attachment_id'],
					'url'           => is_string( $url ) ? $url : '',
				)
			);
		} elseif ( isset( $video['url'] ) && is_string( $video['url'] ) && '' !== $video['url'] ) {
			$clean['video'] = array( 'url' => $video['url'] );
		}
		if ( isset( $attrs['poster'] ) && is_int( $attrs['poster'] ) && $attrs['poster'] > 0 ) {
			$clean['poster'] = $attrs['poster'];
		}
		foreach ( array_keys( self::LIMITS ) as $key ) {
			if ( isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) && '' !== $attrs[ $key ] ) {
				$clean[ $key ] = $attrs[ $key ];
			}
		}
		// editor.js's serializer puts the saved markup on its own lines between the comments; this matches it.
		$inner = "\n" . self::fallback( $clean ) . "\n";
		return serialize_block(
			array(
				'blockName'    => self::NAME,
				'attrs'        => $clean,
				'innerBlocks'  => array(),
				'innerHTML'    => $inner,
				'innerContent' => array( $inner ),
			)
		);
	}

	/**
	 * The saved fallback: the location, each part as an h2 and its paragraphs, the write-up, then a plain link to the
	 * video. Every value is escaped. editor.js's fallback() is the same function; change both or neither.
	 */
	public static function fallback( array $attrs ): string {
		$html     = '';
		$location = isset( $attrs['location'] ) && is_string( $attrs['location'] ) ? trim( $attrs['location'], " \t\n" ) : '';
		if ( '' !== $location ) {
			$html .= '<p class="aiwm-cs-location">' . self::escape( $location ) . '</p>';
		}
		foreach ( self::PARTS as $key ) {
			$paragraphs = self::paragraphs( $attrs[ $key ] ?? null );
			if ( '' !== $paragraphs ) {
				$html .= '<h2>' . self::escape( self::FALLBACK_LABELS[ $key ] ) . '</h2>' . $paragraphs;
			}
		}
		$html .= self::paragraphs( $attrs['writeup'] ?? null );
		$url   = isset( $attrs['video']['url'] ) && is_string( $attrs['video']['url'] ) ? trim( $attrs['video']['url'], " \t\n" ) : '';
		if ( str_starts_with( $url, 'https://' ) ) {
			$html .= '<p><a href="' . self::escape( $url ) . '">' . self::escape( self::FALLBACK_LABELS['link'] ) . '</a></p>';
		}
		return '<div class="wp-block-ai-with-me-case-studies-video-case-study">' . $html . '</div>';
	}

	/**
	 * The rendered layout (direction B): the location as an eyebrow, a row of the click-to-load video cover and the
	 * parts, then the write-up. A video that fails the rules renders nothing; a field that fails its limit is left out
	 * with its heading. Never a `read_post` check: see Video::ANY_READER.
	 */
	public static function render( array $attrs ): string {
		$video = Video::parse( isset( $attrs['video'] ) && is_array( $attrs['video'] ) ? $attrs['video'] : array(), Video::ANY_READER );
		if ( null === $video ) {
			return '';
		}
		$headings = array(
			'problem' => __( 'What happened', 'ai-with-me-case-studies' ),
			'work'    => __( 'What the technician did', 'ai-with-me-case-studies' ),
			'take'    => __( 'Expert’s take', 'ai-with-me-case-studies' ),
		);

		$parts = '';
		foreach ( self::PARTS as $key ) {
			$text = self::text( $attrs, $key );
			if ( '' !== $text ) {
				$parts .= '<div class="aiwm-cs-part"><h2>' . esc_html( $headings[ $key ] ) . '</h2>' . wpautop( esc_html( $text ) ) . '</div>';
			}
		}

		$html     = '<div class="wp-block-ai-with-me-case-studies-video-case-study aiwm-cs">';
		$location = self::text( $attrs, 'location' );
		if ( '' !== $location && ! preg_match( '/[\r\n]/', $location ) ) {
			$html .= '<p class="aiwm-cs-eyebrow">' . esc_html( $location ) . '</p>';
		}
		$html .= '<div class="aiwm-cs-row"><figure class="aiwm-cs-clip"><div class="aiwm-cs-frame">' . self::cover( $video, $attrs ) . '</div></figure>';
		if ( '' !== $parts ) {
			$html .= '<div class="aiwm-cs-parts">' . $parts . '</div>';
		}
		$html   .= '</div>';
		$writeup = self::text( $attrs, 'writeup' );
		if ( '' !== $writeup ) {
			$html .= '<div class="aiwm-cs-writeup">' . wpautop( esc_html( $writeup ) ) . '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * The click-to-load cover: a real link to the video (so it leads somewhere with JavaScript off), holding the poster
	 * image or a plain play card. view.js swaps it for the player on click; nothing loads from YouTube before that.
	 */
	private static function cover( array $video, array $attrs ): string {
		$href   = 'youtube' === $video['kind'] ? 'https://www.youtube.com/watch?v=' . $video['id'] : $video['url'];
		$poster = '';
		$id     = isset( $attrs['poster'] ) && is_int( $attrs['poster'] ) ? $attrs['poster'] : 0;
		if ( $id > 0 && 'trash' !== get_post_status( $id ) && wp_attachment_is_image( $id ) ) {
			$poster = wp_get_attachment_image(
				$id,
				'large',
				false,
				array(
					'class'    => 'aiwm-cs-poster',
					'alt'      => '',
					'loading'  => 'lazy',
					'decoding' => 'async',
				)
			);
		}
		return '<a class="aiwm-cs-play" href="' . esc_url( $href ) . '">' . $poster
			. '<span class="aiwm-cs-play-icon" aria-hidden="true"></span>'
			. '<span class="screen-reader-text">' . esc_html__( 'Play the video', 'ai-with-me-case-studies' ) . '</span></a>';
	}

	/** A text attribute trimmed, or '' when it is missing, not a string or over its limit. */
	private static function text( array $attrs, string $key ): string {
		$value = isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) ? trim( $attrs[ $key ] ) : '';
		// Counted as text: kses stores "&" as "&amp;", and a field at its limit must not drop for that.
		return mb_strlen( self::decode( $value ), 'UTF-8' ) <= self::LIMITS[ $key ] ? $value : '';
	}

	/** The fallback's paragraphs: blank lines split them, single line breaks become <br>. As editor.js's paragraphs(). */
	private static function paragraphs( $text ): string {
		if ( ! is_string( $text ) ) {
			return '';
		}
		$html = '';
		foreach ( preg_split( '/\n[ \t]*\n/', str_replace( array( "\r\n", "\r" ), "\n", $text ) ) as $paragraph ) {
			$paragraph = trim( $paragraph, " \t\n" );
			if ( '' !== $paragraph ) {
				$html .= '<p>' . str_replace( "\n", '<br>', self::escape( $paragraph ) ) . '</p>';
			}
		}
		return $html;
	}

	/**
	 * &, <, >, " and ' as &amp; &lt; &gt; &quot; &apos;, after decode(): editor.js's escape() does exactly this.
	 * Entity-idempotent, so a value kses rewrote on save ("&" to "&amp;", "&amp;" to "&amp;amp;") gives the same
	 * fallback as the value before. Only named references, which kses keeps on WordPress 6.9 and 7.2 alike: 6.9 pads a
	 * numeric one to &#039; and 7.2 strips it to &#39;, so no numeric form is stable on both.
	 */
	private static function escape( string $text ): string {
		return htmlspecialchars( self::decode( $text ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * The five named entities (&amp; &lt; &gt; &quot; &apos;) and numeric ones (&#39; &#x27;) as their characters,
	 * again and again until none is left, so any depth of re-encoding comes back to the text. A numeric entity outside
	 * Unicode, a surrogate or NUL stays as written. As editor.js's decode().
	 */
	public static function decode( string $text ): string {
		$named = array(
			'amp'  => '&',
			'lt'   => '<',
			'gt'   => '>',
			'quot' => '"',
			'apos' => "'",
		);
		do {
			$before = $text;
			$text   = (string) preg_replace_callback(
				'/&(?:(amp|lt|gt|quot|apos)|#([0-9]{1,7})|#[xX]([0-9a-fA-F]{1,6}));/',
				static function ( array $m ) use ( $named ): string {
					if ( '' !== $m[1] ) {
						return $named[ $m[1] ];
					}
					$code = (int) ( isset( $m[3] ) ? hexdec( $m[3] ) : $m[2] );
					$char = self::utf8( $code );
					return null === $char ? $m[0] : $char;
				},
				$text
			);
		} while ( $text !== $before );
		return $text;
	}

	/**
	 * The UTF-8 bytes of a code point, or null for 0, a surrogate (D800 to DFFF) or anything past 10FFFF. Plain PHP,
	 * as String.fromCodePoint in editor.js: mb_chr needs ext-mbstring, and WordPress polyfills it only from 7.1.
	 */
	private static function utf8( int $code ): ?string {
		if ( $code < 1 || $code > 0x10FFFF || ( $code >= 0xD800 && $code <= 0xDFFF ) ) {
			return null;
		}
		if ( $code < 0x80 ) {
			return chr( $code );
		}
		if ( $code < 0x800 ) {
			return chr( 0xC0 | ( $code >> 6 ) ) . chr( 0x80 | ( $code & 0x3F ) );
		}
		if ( $code < 0x10000 ) {
			return chr( 0xE0 | ( $code >> 12 ) ) . chr( 0x80 | ( ( $code >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $code & 0x3F ) );
		}
		return chr( 0xF0 | ( $code >> 18 ) ) . chr( 0x80 | ( ( $code >> 12 ) & 0x3F ) ) . chr( 0x80 | ( ( $code >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $code & 0x3F ) );
	}
}
