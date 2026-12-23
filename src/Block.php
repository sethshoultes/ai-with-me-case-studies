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
		'job_type' => 60,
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

	/** The handle of the in-pane swap script, enqueued only by a single view that has Related jobs. */
	public const SWAP = 'aiwm-cs-swap';

	/** How many related jobs a single view shows. */
	private const RELATED = 4;

	/** Whether a single view has rendered this request (reset on `wp`). */
	private static bool $single_done = false;

	/** On init: the swap script's handle (its scroller dependency is registered by Cards::register()), then the block. */
	public static function register(): void {
		$dir   = dirname( AIWM_CASE_STUDIES_FILE ) . '/blocks/video-case-study';
		$asset = require $dir . '/swap.asset.php';
		wp_register_script(
			self::SWAP,
			plugin_dir_url( AIWM_CASE_STUDIES_FILE ) . 'blocks/video-case-study/swap.js',
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		register_block_type( $dir );
	}

	/** On `wp`: no single view has rendered yet this request. */
	public static function reset_single(): void {
		self::$single_done = false;
	}

	/** The attributes of the post's first top-level case-study block, or null when it has none. */
	public static function attrs_of( \WP_Post $post ): ?array {
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			if ( self::NAME === $block['blockName'] ) {
				return $block['attrs'];
			}
		}
		return null;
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
		$photos = Photos::stored( $attrs );
		if ( array() !== $photos ) {
			$clean['photos'] = Photos::attribute( $photos );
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
	 * The saved fallback: the location, the job type, each part as an h2 and its paragraphs, the write-up, then a plain link to the
	 * video. Every value is escaped. editor.js's fallback() is the same function; change both or neither.
	 */
	public static function fallback( array $attrs ): string {
		$html     = '';
		$location = isset( $attrs['location'] ) && is_string( $attrs['location'] ) ? trim( $attrs['location'], " \t\n" ) : '';
		if ( '' !== $location ) {
			$html .= '<p class="aiwm-cs-location">' . self::escape( $location ) . '</p>';
		}
		$job_type = isset( $attrs['job_type'] ) && is_string( $attrs['job_type'] ) ? trim( $attrs['job_type'], " \t\n" ) : '';
		if ( '' !== $job_type ) {
			$html .= '<p class="aiwm-cs-job-type">' . self::escape( $job_type ) . '</p>';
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
	 * What render.php prints: render() through Cards::allowed_html(), then the post's VideoObject (VideoSchema), which
	 * is outside the kses pass as kses would strip the script tag; its JSON can't close the tag. Nothing when the block
	 * renders nothing or has no post.
	 *
	 * @param array $attrs   The block's attributes, as the render file gets them.
	 * @param int   $post_id The post the block renders for (its `postId` context), 0 when unknown.
	 */
	public static function output( array $attrs, int $post_id = 0 ): string {
		$html = wp_kses( self::render( $attrs, $post_id ), Cards::allowed_html() );
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( '' === trim( $html ) || ! $post instanceof \WP_Post ) {
			return $html;
		}
		return $html . VideoSchema::script( $post, $attrs );
	}

	/**
	 * What the block renders: the single view with its Related jobs column when this is the queried post's own block and
	 * the first one this request (single_mode()), else 0.1.0's layout (pane()).
	 *
	 * @param array $attrs   The block's attributes, as the render file gets them.
	 * @param int   $post_id The post the block renders for (its `postId` context), 0 when unknown.
	 */
	public static function render( array $attrs, int $post_id = 0 ): string {
		if ( ! self::single_mode( $attrs, $post_id ) ) {
			return self::pane( $attrs, $post_id );
		}
		$html = self::single( $attrs, $post_id );
		if ( '' !== $html ) {
			self::$single_done = true;
		}
		return $html;
	}

	/**
	 * Single mode: the queried single post's own block, attributes equal to its content's own once both
	 * have been through the same prepare step, and no single view yet this request. A second block, a Query Loop of the
	 * same post, or a synced pattern gets the plain layout.
	 */
	private static function single_mode( array $attrs, int $post_id ): bool {
		if ( $post_id < 1 || self::$single_done || ! is_singular( 'post' ) || get_queried_object_id() !== $post_id ) {
			return false;
		}
		$post = get_post( $post_id );
		$own  = $post instanceof \WP_Post ? self::attrs_of( $post ) : null;
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( self::NAME );
		// Both sides through prepare_attributes_for_render(), so a wrongly typed or `metadata` attribute doesn't differ.
		// Loose on purpose: key order and int-or-float spellings of one value are the same attributes.
		return null !== $own && null !== $type && $attrs == $type->prepare_attributes_for_render( $own ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	/**
	 * The single view: the pane (0.1.0's layout) and, when the post has related jobs, an aside with them as a scroll
	 * region of real links. Related is up to RELATED other case studies a visitor may see (Related::for_post()). Empty
	 * when there is no video or photo to show. Escaped here; the render file and single_html() sanitise it again.
	 */
	public static function single( array $attrs, int $post_id ): string {
		$pane = self::pane( $attrs, $post_id );
		if ( '' === $pane ) {
			return '';
		}
		$title   = self::display_title( $post_id );
		$related = Related::for_post( $post_id, self::RELATED );
		$aside   = '';
		if ( array() !== $related ) {
			$label = 'aiwm-cs-related-' . $post_id;
			$items = array();
			foreach ( $related as $post ) {
				$items[] = self::related_item( $post );
			}
			$aside = '<aside class="aiwm-cs-related"><h2 id="' . esc_attr( $label ) . '">' . esc_html__( 'Related jobs', 'ai-with-me-case-studies' ) . '</h2>'
				. Cards::scroller( $label, $items, 'column' ) . '</aside>';
			wp_enqueue_script( self::SWAP );
		}
		// A classic theme draws its own title, breadcrumb, date and post links outside the block, which a swap would leave
		// on the first job, so there the view carries no REST address: swap.js still gives Related its buttons, and a
		// click is a normal page load.
		$rest = wp_is_block_theme() ? '" data-aiwm-cs-rest="' . esc_url( rest_url( 'ai-with-me-case-studies/v1/case-studies/' ) ) : '';
		return '<div class="aiwm-cs-single alignwide" data-aiwm-cs-id="' . (int) $post_id . '" data-aiwm-cs-title="' . esc_attr( $title )
			. $rest . '" tabindex="-1" aria-label="' . esc_attr( $title ) . '">'
			. $pane . $aside . '</div>';
	}

	/** The page's own layout for attributes that may not be saved yet, without Related jobs: the editor's preview. */
	public static function preview( array $attrs ): string {
		$pane = self::pane( $attrs );
		return '' === $pane ? '' : wp_kses( '<div class="aiwm-cs-single">' . $pane . '</div>', Cards::allowed_html() );
	}

	/** The single view through the one sanitiser, which the REST answer returns as it is. */
	public static function single_html( array $attrs, int $post_id ): string {
		return wp_kses( self::single( $attrs, $post_id ), Cards::allowed_html() );
	}

	/** One related job: a real link to the post holding its picture() or first photo if it has one (never loaded from YouTube), its location and its title. */
	private static function related_item( \WP_Post $post ): string {
		$attrs    = self::attrs_of( $post ) ?? array();
		$picture  = self::picture( $attrs );
		$poster   = $picture > 0 ? $picture : ( Photos::ids( $attrs )[0] ?? 0 );
		$image    = '';
		$location = self::text( $attrs, 'location' );
		if ( $poster > 0 ) {
			$image = '<span class="aiwm-cs-related-thumb">' . wp_get_attachment_image(
				$poster,
				'medium',
				false,
				array(
					'alt'      => '',
					'loading'  => 'lazy',
					'decoding' => 'async',
				)
			) . '</span>';
		}
		return '<a class="aiwm-cs-related-item" href="' . esc_url( get_permalink( $post ) ) . '" data-aiwm-cs-id="' . (int) $post->ID . '">' . $image
			. '<span class="aiwm-cs-related-text">'
			. ( '' !== $location && ! preg_match( '/[\r\n]/', $location ) ? '<span class="aiwm-cs-related-location">' . esc_html( self::decode( $location ) ) . '</span>' : '' )
			. '<span class="aiwm-cs-related-title">' . esc_html( self::display_title( $post->ID ) ) . '</span></span></a>';
	}

	/**
	 * The layout (direction B): the location as an eyebrow, a row of the click-to-load video cover and the
	 * parts, then the write-up and the photos. With no video that passes the rules the first photo leads, and with
	 * neither it renders nothing; a field that fails its limit is left out with its heading. Never a `read_post` check: see Video::ANY_READER.
	 */
	private static function pane( array $attrs, int $post_id = 0 ): string {
		$lead = self::lead( $attrs, $post_id );
		if ( '' === $lead ) {
			return '';
		}
		$headings = self::headings();

		$parts = '';
		foreach ( self::PARTS as $key ) {
			$text = self::text( $attrs, $key );
			if ( '' !== $text ) {
				$parts .= '<div class="aiwm-cs-part"><h2>' . esc_html( $headings[ $key ] ) . '</h2>' . wpautop( esc_html( $text ) ) . '</div>';
			}
		}

		$html    = '<div class="wp-block-ai-with-me-case-studies-video-case-study aiwm-cs">';
		$eyebrow = self::eyebrow( $attrs );
		if ( '' !== $eyebrow ) {
			$html .= '<p class="aiwm-cs-eyebrow">' . esc_html( $eyebrow ) . '</p>';
		}
		$html .= '<div class="aiwm-cs-row">' . $lead;
		if ( '' !== $parts ) {
			$html .= '<div class="aiwm-cs-parts">' . $parts . '</div>';
		}
		$html   .= '</div>';
		$writeup = self::text( $attrs, 'writeup' );
		if ( '' !== $writeup ) {
			$html .= '<div class="aiwm-cs-writeup">' . wpautop( esc_html( $writeup ) ) . '</div>';
		}
		// With no video the first photo already leads the page.
		return $html . Photos::grid( array_slice( Photos::ids( $attrs ), null === self::video( $attrs ) ? 1 : 0 ) ) . '</div>';
	}

	/** The video a visitor may play, as Video::parse() gives it, or null. */
	private static function video( array $attrs ): ?array {
		return Video::parse( isset( $attrs['video'] ) && is_array( $attrs['video'] ) ? $attrs['video'] : array(), Video::ANY_READER );
	}

	/** Whether there is a video or a photo to show. Without one, a case study shows nowhere. */
	public static function shows( array $attrs ): bool {
		return null !== self::video( $attrs ) || array() !== Photos::ids( $attrs );
	}

	/** What a page or a card opens with: the video's cover, else the first photo, else ''. */
	public static function lead( array $attrs, int $post_id = 0 ): string {
		$video = self::video( $attrs );
		if ( null !== $video ) {
			return '<figure class="aiwm-cs-clip"><div class="aiwm-cs-frame">' . self::cover( $video, $attrs, $post_id ) . '</div></figure>';
		}
		$photos = Photos::ids( $attrs );
		return array() === $photos ? ''
			: '<figure class="aiwm-cs-clip aiwm-cs-clip--photo"><div class="aiwm-cs-frame aiwm-cs-frame--photo">' . Photos::image( $photos[0], 'large', 'aiwm-cs-poster' ) . '</div></figure>';
	}

	/** The small line above a case study: the place, then the job type. Each only when it is one line. Not escaped. */
	public static function eyebrow( array $attrs, bool $place = true ): string {
		$words = array( $place ? self::text( $attrs, 'location' ) : '', self::text( $attrs, 'job_type' ) );
		return implode( ' · ', array_filter( $words, static fn( string $s ) => '' !== $s && ! preg_match( '/[\r\n]/', $s ) ) );
	}

	/**
	 * The rendered headings of the three parts, translated, keyed as PARTS. The layout and the cards both use them. The
	 * saved fallback keeps its own words (FALLBACK_LABELS), as changing saved markup would make old blocks invalid.
	 */
	public static function headings(): array {
		return array(
			'problem' => __( 'Problem', 'ai-with-me-case-studies' ),
			'work'    => __( 'Solution', 'ai-with-me-case-studies' ),
			'take'    => __( 'Result', 'ai-with-me-case-studies' ),
		);
	}

	/**
	 * The post's title as the theme shows it, as plain text: the_title's filters (curly quotes, dashes), then no tags and
	 * no entities. Escape it where it is printed.
	 */
	public static function display_title( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}
		$title = (string) apply_filters( 'the_title', $post->post_title, $post->ID );
		return html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * The Media Library picture shown before a video plays: the poster the person chose, else the still saved from YouTube
	 * (Stills), else the featured image of the post when it is given; 0 for none.
	 */
	public static function picture( array $attrs, int $post_id = 0 ): int {
		$poster = isset( $attrs['poster'] ) && is_int( $attrs['poster'] ) ? $attrs['poster'] : 0;
		foreach ( array( $poster, Stills::of( $attrs ), $post_id > 0 ? (int) get_post_thumbnail_id( $post_id ) : 0 ) as $id ) {
			if ( $id > 0 && Photos::is_image( $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * The click-to-load cover: a real link to the video (so it leads somewhere with JavaScript off), holding its
	 * picture() or a plain play card. view.js swaps it for the player on click; nothing loads from YouTube before that.
	 *
	 * @param array $video   A video Video::parse() accepted.
	 * @param array $attrs   The block's attributes, for the picture.
	 * @param int   $post_id The case study, for its featured image and its title; 0 when unknown.
	 */
	public static function cover( array $video, array $attrs, int $post_id = 0 ): string {
		$href   = 'youtube' === $video['kind'] ? 'https://www.youtube.com/watch?v=' . $video['id'] : $video['url'];
		$poster = '';
		$id     = self::picture( $attrs, $post_id );
		if ( $id > 0 ) {
			$large  = wp_get_attachment_image_src( $id, 'large' );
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
				// The frame is tall, so a wide picture is scaled by its height. A browser chooses a copy by the frame's
				// width alone and would stretch one far too small, so a wide picture offers only its large copy.
				+ ( is_array( $large ) && $large[1] > $large[2] ? array( 'srcset' => $large[0] . ' 1x' ) : array() )
			);
		}
		// Named, so the play links on a page of several case studies can be told apart by ear.
		$title = $post_id > 0 ? self::display_title( $post_id ) : '';
		$label = '' === $title ? __( 'Play the video', 'ai-with-me-case-studies' )
			/* translators: %s: the title of the case study. */
			: sprintf( __( 'Play the video: %s', 'ai-with-me-case-studies' ), $title );
		return '<a class="aiwm-cs-play" href="' . esc_url( $href ) . '">' . $poster
			. '<span class="aiwm-cs-play-icon" aria-hidden="true"></span>'
			. '<span class="screen-reader-text">' . esc_html( $label ) . '</span></a>';
	}

	/** A text attribute trimmed, or '' when it is missing, not a string or over its limit. */
	public static function text( array $attrs, string $key ): string {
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
