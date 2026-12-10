<?php
/**
 * Which posts are case studies, and which of them sit beside one as its related jobs. A case study has two halves: the
 * hard checks (is_case_study(), cached by ids()) and the visitor gate (is_public(), the filter, run at use time as an
 * anonymous visitor and never cached). The list, Related and the REST route reach both through visible(), so they all
 * mean the same thing. Case studies are found by the block's comment in the content (no meta flag), so posts 0.1.0
 * wrote count at once.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Related {

	/** The query var that turns on where() for one WP_Query. */
	public const QUERY_VAR = 'aiwm_case_study';

	/** The filter a membership or paywall plugin hooks to keep a locked post out of every set. */
	public const PUBLIC_FILTER = 'ai_with_me_case_studies_is_public';

	/** The transient holding the hard-checked ids, so a site with no persistent object cache scans once per change. */
	public const TRANSIENT = 'aiwm_cs_ids';

	/** The most ids one walk checks, so a site with thousands of case studies pays a bounded cost. */
	public const WALK_CAP = 200;

	/** How many visitor scopes are open, so a nested one runs without switching again. */
	private static int $depth = 0;

	/** How many posts one walk primes in a single query. */
	private const PRIME_BATCH = 20;

	/**
	 * The hard checks: a published `post` with no password whose own content holds the block with a video that passes
	 * the rules. These alone are cached (ids()).
	 */
	public static function is_case_study( \WP_Post $post ): bool {
		if ( 'post' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}
		$attrs = Block::attrs_of( $post );
		$video = isset( $attrs['video'] ) && is_array( $attrs['video'] ) ? $attrs['video'] : null;
		return null !== $video && null !== Video::parse( $video, Video::ANY_READER );
	}

	/**
	 * The visitor gate: the hard checks first, so a filter answering true can never admit a draft, then PUBLIC_FILTER.
	 * It does not switch users; visible() calls it inside as_visitor().
	 */
	public static function is_public( \WP_Post $post ): bool {
		return self::is_case_study( $post ) && (bool) apply_filters( self::PUBLIC_FILTER, true, $post );
	}

	/**
	 * Runs $scope as an anonymous visitor (user 0), so what a member may read never reaches what everyone sees. The saved
	 * WP_User object itself is put back after, even when $scope throws.
	 *
	 * @return mixed What $scope returns.
	 */
	public static function as_visitor( callable $scope ) {
		$outer = 0 === self::$depth; // Only the outermost scope switches and restores.
		$saved = $outer ? wp_get_current_user() : null; // Before the count goes up: a lookup that throws leaves nothing open.
		++self::$depth;
		try {
			if ( $outer ) {
				wp_set_current_user( 0 );
			}
			return $scope();
		} finally {
			--self::$depth; // First, so the counter comes down even if the restore throws.
			if ( $outer ) {
				wp_set_current_user( $saved->ID );
				$GLOBALS['current_user'] = $saved;
			}
		}
	}

	/**
	 * Every id the hard checks pass, newest first. One content-match query, kept by is_case_study(), stored in the
	 * TRANSIENT (12 hours) until forget() drops it on any post change. Never the filter: see is_public().
	 *
	 * @return int[]
	 */
	public static function ids(): array {
		$ids = get_transient( self::TRANSIENT );
		if ( is_array( $ids ) ) {
			return array_map( 'intval', $ids );
		}
		$query = new \WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'has_password'        => false,
				self::QUERY_VAR       => true,
				'posts_per_page'      => -1,
				'orderby'             => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);

		$ids = array();
		foreach ( $query->posts as $post ) {
			if ( self::is_case_study( $post ) ) {
				$ids[] = (int) $post->ID;
			}
		}
		set_transient( self::TRANSIENT, $ids, 12 * HOUR_IN_SECONDS );
		return $ids;
	}

	/**
	 * On clean_post_cache, which core runs for every save, trash, delete and scheduled post going live (and so for a
	 * password edit or a block removed): the stored ids are recomputed on the next read.
	 */
	public static function forget( int $post_id, \WP_Post $post ): void {
		if ( 'post' === $post->post_type ) {
			delete_transient( self::TRANSIENT );
		}
	}

	/**
	 * Up to $limit of $ordered_ids a visitor may see, in the order given: each must pass is_case_study() then
	 * is_public(). One walk as a visitor, posts primed in batches, at most WALK_CAP ids checked; past the cap it returns
	 * what it found, possibly nothing.
	 *
	 * @param int[] $ordered_ids Post ids, newest first.
	 * @return int[]
	 */
	public static function visible( array $ordered_ids, int $limit ): array {
		if ( $limit < 1 ) {
			return array();
		}
		return self::as_visitor(
			static function () use ( $ordered_ids, $limit ): array {
				$found = array();
				foreach ( array_chunk( array_slice( array_values( $ordered_ids ), 0, self::WALK_CAP ), self::PRIME_BATCH ) as $batch ) {
					_prime_post_caches( $batch, false, false );
					foreach ( $batch as $id ) {
						$post = get_post( $id );
						if ( $post instanceof \WP_Post && self::is_public( $post ) ) {
							$found[] = (int) $id;
							if ( count( $found ) >= $limit ) {
								return $found;
							}
						}
					}
				}
				return $found;
			}
		);
	}

	/**
	 * Up to $limit case studies beside this post: those sharing a location with it first, then the rest, each group
	 * newest first. Never the post itself.
	 *
	 * @return \WP_Post[]
	 */
	public static function for_post( int $post_id, int $limit = 4 ): array {
		$others = array_values( array_diff( self::ids(), array( $post_id ) ) );
		$near   = array();
		$terms  = wp_get_object_terms( $post_id, Location::TAXONOMY, array( 'fields' => 'ids' ) );
		if ( is_array( $terms ) && array() !== $terms ) {
			$here   = array_values( array_filter( $others, static fn( int $id ) => has_term( $terms, Location::TAXONOMY, $id ) ) );
			$near   = self::visible( $here, $limit );
			$others = array_values( array_diff( $others, $here ) );
		}
		$rest = self::visible( $others, $limit - count( $near ) );
		return array_map( 'get_post', array_merge( $near, $rest ) );
	}

	/** On posts_where: for a query carrying QUERY_VAR, only posts whose content holds the block's opening comment. */
	public static function where( string $where, \WP_Query $query ): string {
		if ( ! $query->get( self::QUERY_VAR ) ) {
			return $where;
		}
		global $wpdb;
		return $where . $wpdb->prepare( " AND {$wpdb->posts}.post_content LIKE %s", '%' . $wpdb->esc_like( '<!-- wp:' . Block::NAME . ' ' ) . '%' );
	}
}
