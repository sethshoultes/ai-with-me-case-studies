<?php
/**
 * A case study's photos: Media Library images by id, in the order they show. Checked again at render time, so a photo
 * that was deleted, or is no longer an image, is left out.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Photos {

	/** The most photos one case study shows. */
	public const MAX = 6;

	/**
	 * The attribute for these photos. It reads `"photos":{"ids":[1,2]}` in the post, as `"ids":[...]` is what AI With Me
	 * looks for before an Undo deletes an image an app added: any other name, and Undo would delete a photo in use.
	 *
	 * @param int[] $ids Media Library ids.
	 * @return array{ids: int[]}
	 */
	public static function attribute( array $ids ): array {
		return array( 'ids' => self::clean( $ids ) );
	}

	/**
	 * The ids the attribute holds, whether or not each can show.
	 *
	 * @param array $attrs The block's attributes.
	 * @return int[]
	 */
	public static function stored( array $attrs ): array {
		return isset( $attrs['photos']['ids'] ) && is_array( $attrs['photos']['ids'] ) ? self::clean( $attrs['photos']['ids'] ) : array();
	}

	/**
	 * Whole numbers above zero, each once, at most MAX.
	 *
	 * @param array $ids Any list.
	 * @return int[]
	 */
	public static function clean( array $ids ): array {
		$ids = array_filter( $ids, static fn( $id ) => is_int( $id ) && $id > 0 );
		return array_slice( array_values( array_unique( $ids ) ), 0, self::MAX );
	}

	/**
	 * The photos that can show now.
	 *
	 * @param array $attrs The block's attributes.
	 * @return int[]
	 */
	public static function ids( array $attrs ): array {
		return array_values( array_filter( self::stored( $attrs ), array( self::class, 'is_image' ) ) );
	}

	/** Whether this is an image in the Media Library, not in the trash. */
	public static function is_image( int $id ): bool {
		return 'attachment' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) && wp_attachment_is_image( $id );
	}

	/** One photo with its own alt text, or '' when it can't be read. */
	public static function image( int $id, string $size, string $css_class = '', string $sizes = '' ): string {
		return wp_get_attachment_image(
			$id,
			$size,
			false,
			array_filter(
				array(
					'class'    => $css_class,
					'sizes'    => $sizes,
					'loading'  => 'lazy',
					'decoding' => 'async',
				)
			)
		);
	}

	/**
	 * Photos as a grid, or '' for none.
	 *
	 * @param int[] $ids Photos from ids().
	 */
	public static function grid( array $ids ): string {
		$items = '';
		foreach ( $ids as $id ) {
			$items .= '<li>' . self::image( $id, 'large', '', '(max-width: 599px) 100vw, 340px' ) . '</li>';
		}
		return '' === $items ? '' : '<ul class="aiwm-cs-photos">' . $items . '</ul>';
	}
}
