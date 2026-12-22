<?php
/**
 * VideoObject markup (schema.org, as JSON-LD) for a case study, so a search engine or an AI answer can name the video,
 * its question and its problem. The single block and each card of the list block print one, after their HTML and
 * outside the kses pass: the JSON is built by wp_json_encode() with every <, >, &, ' and " written as \u escapes, so no
 * value can close the script tag. A post gets one VideoObject per request, however many blocks show it.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class VideoSchema {

	/** The most code points of the problem the description holds. */
	public const DESCRIPTION = 300;

	/** wp_json_encode() flags: safe inside a script tag, and readable links and words. */
	private const FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

	/**
	 * The posts whose VideoObject this request has printed (reset on `wp`).
	 *
	 * @var array<int,true>
	 */
	private static array $seen = array();

	/** On `wp`: nothing printed yet this request. */
	public static function reset(): void {
		self::$seen = array();
	}

	/**
	 * The post's VideoObject as a script tag, or '' when it has none or this request already printed it.
	 *
	 * @param \WP_Post $post  The case study.
	 * @param array    $attrs Its block's attributes.
	 */
	public static function script( \WP_Post $post, array $attrs ): string {
		if ( isset( self::$seen[ $post->ID ] ) ) {
			return '';
		}
		$data = self::data( $post, $attrs );
		$json = null === $data ? false : wp_json_encode( $data, self::FLAGS );
		if ( ! is_string( $json ) ) {
			return '';
		}
		self::$seen[ $post->ID ] = true;
		return '<script type="application/ld+json">' . $json . '</script>';
	}

	/**
	 * The VideoObject: name is the post's title as shown (the customer's question), description the problem shortened,
	 * thumbnailUrl the poster or else YouTube's own still, embedUrl (YouTube) or contentUrl (a file), and uploadDate the
	 * post's publish date. Null for a post that isn't published or has a password, a video that fails the rules, or
	 * when a field search engines require (name, thumbnailUrl, uploadDate) is missing.
	 *
	 * @param \WP_Post $post  The case study.
	 * @param array    $attrs Its block's attributes.
	 * @return array<string,string>|null
	 */
	public static function data( \WP_Post $post, array $attrs ): ?array {
		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return null;
		}
		$video = Video::parse( isset( $attrs['video'] ) && is_array( $attrs['video'] ) ? $attrs['video'] : array(), Video::ANY_READER );
		$name  = trim( Block::display_title( $post->ID ) );
		$date  = get_post_time( 'c', true, $post );
		$thumb = self::thumbnail( $video, $attrs );
		if ( null === $video || '' === $name || ! is_string( $date ) || '' === $thumb ) {
			return null;
		}
		$data = array(
			'@context'     => 'https://schema.org',
			'@type'        => 'VideoObject',
			'name'         => $name,
			'description'  => Cards::shorten( Block::text( $attrs, 'problem' ), self::DESCRIPTION ),
			'thumbnailUrl' => $thumb,
			'uploadDate'   => $date,
		);
		if ( '' === $data['description'] ) {
			unset( $data['description'] );
		}
		if ( 'youtube' === $video['kind'] ) {
			$data['embedUrl'] = 'https://www.youtube.com/embed/' . $video['id'];
		} else {
			$data['contentUrl']     = $video['url'];
			$data['encodingFormat'] = $video['mime'];
		}
		return $data;
	}

	/**
	 * The poster's URL when it is an image in the Media Library, else YouTube's own still for a YouTube video, else ''.
	 *
	 * @param array|null $video A video Video::parse() accepted, or null.
	 * @param array      $attrs The block's attributes, for the poster.
	 */
	private static function thumbnail( ?array $video, array $attrs ): string {
		$poster = isset( $attrs['poster'] ) && is_int( $attrs['poster'] ) ? $attrs['poster'] : 0;
		if ( $poster > 0 && 'trash' !== get_post_status( $poster ) && wp_attachment_is_image( $poster ) ) {
			$url = wp_get_attachment_image_url( $poster, 'large' );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		return null !== $video && 'youtube' === $video['kind'] ? 'https://i.ytimg.com/vi/' . $video['id'] . '/hqdefault.jpg' : '';
	}
}
