<?php
/**
 * The video rules: which links and Media Library items a case study may show. The block re-checks them at render time
 * and the tools check them at write time, when they also ask whether the person may read the Media Library item.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Video {

	/**
	 * The user id the block passes at render time: the rules that don't depend on who is looking, and no `read_post`.
	 * A logged-out reader is user 0 and has no `read`, so a permission check there would hide every Media Library video.
	 */
	public const ANY_READER = 0;

	/** The Media Library and uploads file types a case study may show, by extension. */
	private const FILE_TYPES = array(
		'mp4'  => 'video/mp4',
		'webm' => 'video/webm',
	);

	private const YOUTUBE_HOSTS = array( 'youtube.com', 'www.youtube.com', 'm.youtube.com' );

	private const YOUTUBE_ID = '/^[A-Za-z0-9_-]{11}$/D';

	/**
	 * What a block's `video` attribute shows, or null when it may show nothing.
	 *
	 * @param array $video   `{url}` or `{attachment_id}` (an attachment id wins when both are there).
	 * @param int   $user_id Who must be able to read a Media Library item, or ANY_READER at render time.
	 * @return array|null `{kind: youtube, id}` or `{kind: file, url, mime}`.
	 */
	public static function parse( array $video, int $user_id ): ?array {
		if ( array_key_exists( 'attachment_id', $video ) ) {
			return is_int( $video['attachment_id'] ) ? self::attachment( $video['attachment_id'], $user_id ) : null;
		}
		if ( ! isset( $video['url'] ) || ! is_string( $video['url'] ) ) {
			return null;
		}
		$id = self::youtube_id( $video['url'] );
		if ( null !== $id ) {
			return array(
				'kind' => 'youtube',
				'id'   => $id,
			);
		}
		return self::upload( $video['url'] );
	}

	/** The 11-character id of a YouTube watch, youtu.be, shorts/ or embed/ link over https, or null for any other link. */
	public static function youtube_id( string $url ): ?string {
		$parts = self::https_parts( $url );
		if ( null === $parts ) {
			return null;
		}
		$host = strtolower( $parts['host'] );
		$path = $parts['path'] ?? '';
		$id   = null;
		if ( 'youtu.be' === $host ) {
			$id = substr( $path, 1 );
		} elseif ( in_array( $host, self::YOUTUBE_HOSTS, true ) ) {
			if ( '/watch' === $path || '/watch/' === $path ) {
				parse_str( $parts['query'] ?? '', $query );
				$id = isset( $query['v'] ) && is_string( $query['v'] ) ? $query['v'] : null;
			} elseif ( preg_match( '#^/(?:shorts|embed)/([^/]+)/?$#', $path, $m ) ) {
				$id = $m[1];
			}
		}
		return ( null !== $id && preg_match( self::YOUTUBE_ID, $id ) ) ? $id : null;
	}

	/** A Media Library item of an allowed type, which this user may read (unless ANY_READER). */
	private static function attachment( int $id, int $user_id ): ?array {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'attachment' !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$mime = (string) $post->post_mime_type;
		if ( ! in_array( $mime, self::FILE_TYPES, true ) ) {
			return null;
		}
		if ( self::ANY_READER !== $user_id && ! user_can( $user_id, 'read_post', $id ) ) {
			return null;
		}
		$url = wp_get_attachment_url( $id );
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		return array(
			'kind' => 'file',
			'url'  => $url,
			'mime' => $mime,
		);
	}

	/** An https .mp4 or .webm link under this site's own uploads URL. */
	private static function upload( string $url ): ?array {
		$parts = self::https_parts( $url, true ); // A port only as this site's own uploads URL has one; the prefix check below pins it.
		if ( null === $parts ) {
			return null;
		}
		$path = $parts['path'] ?? '';
		if ( str_contains( $path, '/../' ) || str_contains( $path, '/./' ) || ! preg_match( '/\.([a-z0-9]+)$/i', $path, $m ) ) {
			return null;
		}
		$ext = strtolower( $m[1] );
		if ( ! isset( self::FILE_TYPES[ $ext ] ) ) {
			return null;
		}
		$base = trailingslashit( set_url_scheme( wp_get_upload_dir()['baseurl'], 'https' ) );
		if ( ! str_starts_with( $url, $base ) ) {
			return null;
		}
		return array(
			'kind' => 'file',
			'url'  => $url,
			'mime' => self::FILE_TYPES[ $ext ],
		);
	}

	/** The parts of a well-formed https URL with a host and no login, and no port unless $port is true, or null. */
	private static function https_parts( string $url, bool $port = false ): ?array {
		if ( false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return null;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) ) {
			return null;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || ( ! $port && isset( $parts['port'] ) ) ) {
			return null;
		}
		return $parts;
	}
}
