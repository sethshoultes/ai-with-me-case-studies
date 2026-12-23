<?php
/**
 * The picture a YouTube video shows before it plays, when the person chose none. A page never loads anything from
 * YouTube before a click, so the site itself fetches the video's still once, when the case study is saved, and keeps it
 * in the Media Library.
 *
 * The post is not changed: the site remembers which picture belongs to which video (OPTION), so an open editor never
 * disagrees with what was saved, and two case studies with one video share its picture.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Stills {

	/** Option: YouTube video id => the Media Library id of its still. */
	public const OPTION = 'aiwm_case_studies_stills';

	/** Transient, with the video's id after it: its still could not be had a moment ago, so a save does not ask again yet. */
	public const FAILED = 'aiwm_cs_no_still_';

	/** The largest file taken. YouTube's own stills are well under this. */
	private const MAX_BYTES = 2097152;

	/** YouTube's stills, best first: 1280 x 720, which not every video has, then 480 x 360, which every one has. */
	private const FILES = array( 'maxresdefault', 'hqdefault' );

	/** The saved still of this block's YouTube video, or 0. */
	public static function of( array $attrs ): int {
		$id    = self::youtube( $attrs );
		$still = null === $id ? 0 : (int) ( self::all()[ $id ] ?? 0 );
		return $still > 0 && Photos::is_image( $still ) ? $still : 0;
	}

	/**
	 * On wp_after_insert_post: fetches the still when the saved post's case study has a YouTube video, no chosen picture
	 * and no still yet. Only for someone who may add files to the site; for anyone else it waits for a save by someone
	 * who may. A failure is remembered for ten minutes and never stops the save.
	 *
	 * @param int      $post_id The saved post.
	 * @param \WP_Post $post    The same.
	 */
	public static function save( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || in_array( $post->post_type, array( 'revision', 'attachment' ), true ) || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) || ! has_block( Block::NAME, $post ) ) {
			return;
		}
		$attrs = Block::attrs_of( $post ) ?? array();
		$video = self::youtube( $attrs );
		if ( null === $video || Block::picture( $attrs ) > 0 || ! current_user_can( 'upload_files' ) || false !== get_transient( self::FAILED . $video ) ) {
			return;
		}
		$still = self::fetch( $video, (int) $post_id );
		if ( 0 === $still ) {
			set_transient( self::FAILED . $video, 1, 10 * MINUTE_IN_SECONDS );
			return;
		}
		update_option( self::OPTION, array( $video => $still ) + self::all(), false );
	}

	/** @return array<string,int> */
	private static function all(): array {
		return (array) get_option( self::OPTION, array() );
	}

	private static function youtube( array $attrs ): ?string {
		$video = Video::parse( isset( $attrs['video'] ) && is_array( $attrs['video'] ) ? $attrs['video'] : array(), Video::ANY_READER );
		return null !== $video && 'youtube' === $video['kind'] ? $video['id'] : null;
	}

	/** Puts the video's still in the Media Library, attached to the post, and returns its id, or 0 when it can't be had. */
	private static function fetch( string $video, int $post_id ): int {
		foreach ( self::FILES as $file ) {
			$response = wp_safe_remote_get(
				'https://i.ytimg.com/vi/' . $video . '/' . $file . '.jpg',
				array(
					'timeout'             => 5,
					'redirection'         => 0,
					'limit_response_size' => self::MAX_BYTES,
					'user-agent'          => 'AI With Me Case Studies', // WordPress's own would name the site.
				)
			);
			if ( is_wp_error( $response ) ) {
				return 0; // YouTube can't be reached, so the second file would only make the save wait twice.
			}
			$bytes = 200 === wp_remote_retrieve_response_code( $response ) ? wp_remote_retrieve_body( $response ) : '';
			$size  = '' === $bytes || strlen( $bytes ) >= self::MAX_BYTES ? false : getimagesizefromstring( $bytes );
			// A missing still can come as a small grey stand-in, 120 x 90.
			if ( is_array( $size ) && IMAGETYPE_JPEG === $size[2] && $size[0] >= 320 ) {
				return self::keep( $bytes, $video, $post_id );
			}
		}
		return 0;
	}

	private static function keep( string $bytes, string $video, int $post_id ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( 'youtube-' . $video . '.jpg' );
		if ( false === file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			wp_delete_file( $tmp );
			return 0;
		}
		$id = media_handle_sideload(
			array(
				'name'     => 'youtube-' . $video . '.jpg',
				'tmp_name' => $tmp,
			),
			$post_id,
			null,
			array(
				// Never the case study's title: the Media Library would show a draft's, and go on showing it after a change.
				/* translators: %s: a YouTube video's id. */
				'post_title'   => sprintf( __( 'YouTube video picture %s', 'ai-with-me-case-studies' ), $video ),
				/* translators: %s: a YouTube link. */
				'post_content' => sprintf( __( 'Saved from YouTube for the video %s', 'ai-with-me-case-studies' ), 'https://www.youtube.com/watch?v=' . $video ),
			)
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		return $id;
	}
}
