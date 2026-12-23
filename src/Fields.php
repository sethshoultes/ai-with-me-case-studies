<?php
/**
 * The two tools' input rules, checked before anything is read or written. The tools file's schemas say the same, and
 * WordPress checks those first for an app's call; these hold for any caller and name the rule that was broken.
 * Whether a video or a poster may be used is the tools' check (Tools), since it needs the site.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Fields {

	public const TITLE_MAX   = 191;
	public const EXCERPT_MAX = 1000;
	public const URL_MAX     = 2048;

	/** The keys each tool takes. */
	private const DRAFT_KEYS = array( 'title', 'video', 'poster', 'photos', 'problem', 'work', 'take', 'writeup', 'location', 'job_type', 'excerpt' );

	/** Line breaks and the bidirectional controls that can make one line read as another. */
	private const NOT_ONE_LINE = '/[\r\n\x{0085}\x{2028}\x{2029}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

	/**
	 * What is wrong with a tool's input, in words for the app, or null when nothing is.
	 *
	 * @param array<string,mixed> $input  The tool's input.
	 * @param bool                $create True for case-study-draft, false for case-study-update.
	 */
	public static function problem( array $input, bool $create ): ?string {
		$keys    = $create ? self::DRAFT_KEYS : array_merge( array( 'post_id' ), self::DRAFT_KEYS );
		$unknown = array_diff( array_keys( $input ), $keys );
		if ( array() !== $unknown ) {
			/* translators: %s: a field name the tool does not take. */
			return sprintf( __( 'This tool does not take "%s".', 'ai-with-me-case-studies' ), (string) reset( $unknown ) );
		}
		if ( $create && ! isset( $input['title'] ) ) {
			return __( 'A case study needs a title.', 'ai-with-me-case-studies' );
		}
		if ( $create && ! isset( $input['video'] ) && empty( $input['photos'] ) ) {
			return self::needs_media();
		}
		if ( ! $create && ( ! is_int( $input['post_id'] ?? null ) || $input['post_id'] < 1 ) ) {
			return __( 'post_id is the id of the case-study draft to change.', 'ai-with-me-case-studies' );
		}
		foreach ( $input as $key => $value ) {
			$problem = self::field( (string) $key, $value );
			if ( null !== $problem ) {
				return $problem;
			}
		}
		return null;
	}

	public static function needs_media(): string {
		return __( 'A case study needs a video or at least one photo.', 'ai-with-me-case-studies' );
	}

	private static function field( string $key, mixed $value ): ?string {
		switch ( $key ) {
			case 'title':
				return self::one_line( $value, self::TITLE_MAX ) ? null
					/* translators: %d: the most characters a title may have. */
					: sprintf( __( 'title is 1 to %d characters, on one line.', 'ai-with-me-case-studies' ), self::TITLE_MAX );
			case 'location':
				return self::one_line( $value, Block::LIMITS['location'] ) ? null
					/* translators: %d: the most characters a location may have. */
					: sprintf( __( 'location is 1 to %d characters, on one line.', 'ai-with-me-case-studies' ), Block::LIMITS['location'] );
			case 'job_type':
				return self::one_line( $value, Block::LIMITS['job_type'] ) ? null
					/* translators: %d: the most characters a job type may have. */
					: sprintf( __( 'job_type is 1 to %d characters, on one line.', 'ai-with-me-case-studies' ), Block::LIMITS['job_type'] );
			case 'photos':
				return self::photos( $value ) ? null
					/* translators: %d: the most photos a case study may have. */
					: sprintf( __( 'photos is a list of at most %d Media Library image ids, each once.', 'ai-with-me-case-studies' ), Photos::MAX );
			case 'problem':
			case 'work':
			case 'take':
			case 'writeup':
				return self::text( $value, Block::LIMITS[ $key ] ) ? null
					/* translators: 1: a field name, 2: the most characters it may have. */
					: sprintf( __( '%1$s is text of at most %2$d characters.', 'ai-with-me-case-studies' ), $key, Block::LIMITS[ $key ] );
			case 'excerpt':
				return self::text( $value, self::EXCERPT_MAX ) ? null
					/* translators: 1: a field name, 2: the most characters it may have. */
					: sprintf( __( '%1$s is text of at most %2$d characters.', 'ai-with-me-case-studies' ), $key, self::EXCERPT_MAX );
			case 'video':
				return self::video( $value ) ? null
					: __( 'video is either {url}, a YouTube link or a video file link, or {attachment_id}, a Media Library video.', 'ai-with-me-case-studies' );
			case 'poster':
				return is_int( $value ) && $value > 0 ? null
					: __( 'poster is the id of a Media Library image.', 'ai-with-me-case-studies' );
		}
		return null;
	}

	/** A string of 1 to $max characters with no line break and no bidirectional control. */
	private static function one_line( mixed $value, int $max ): bool {
		return is_string( $value ) && '' !== trim( $value ) && self::text( $value, $max ) && ! preg_match( self::NOT_ONE_LINE, $value );
	}

	/** A string of valid UTF-8 and at most $max characters. */
	private static function text( mixed $value, int $max ): bool {
		return is_string( $value ) && mb_check_encoding( $value, 'UTF-8' ) && mb_strlen( $value, 'UTF-8' ) <= $max;
	}

	/** A list of at most Photos::MAX different ids. */
	private static function photos( mixed $value ): bool {
		return is_array( $value ) && array_is_list( $value ) && count( $value ) <= Photos::MAX && Photos::clean( $value ) === $value;
	}

	/** Exactly one of {url} (a non-empty string) or {attachment_id} (a positive whole number). */
	private static function video( mixed $value ): bool {
		if ( ! is_array( $value ) || 1 !== count( $value ) ) {
			return false;
		}
		if ( array_key_exists( 'attachment_id', $value ) ) {
			return is_int( $value['attachment_id'] ) && $value['attachment_id'] > 0;
		}
		return isset( $value['url'] ) && is_string( $value['url'] ) && '' !== $value['url'] && strlen( $value['url'] ) <= self::URL_MAX;
	}
}
