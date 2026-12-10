<?php
/**
 * The `aiwm_location` taxonomy, which follows the block's `location` attribute on published posts only: the attribute
 * is the one source, and on wp_after_insert_post a published post's term is set to its value, while a post in any
 * other status has none (a draft's location stays private). That hook runs after the REST controller sets the terms
 * the editor sent, so they can't override the attribute, and on a restored revision (core's Undo of an edit), so the
 * term comes back with the content. The editor shows no panel for it. The tools never set the term themselves.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Location {

	public const TAXONOMY = 'aiwm_location';

	/** The option holding the data version upgrade_020() last brought the site to. */
	public const DB_VERSION_OPTION = 'aiwm_cs_db_version';

	/** On init. Its own capabilities: managing terms is an editor's, assigning one is any writer's. */
	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			'post',
			array(
				'labels'             => array(
					'name'          => __( 'Case study locations', 'ai-with-me-case-studies' ),
					'singular_name' => __( 'Case study location', 'ai-with-me-case-studies' ),
				),
				'public'             => true,
				'publicly_queryable' => false, // No front-end archive or feed: the list block and Related show the jobs.
				'query_var'          => false,
				'hierarchical'       => false,
				'show_in_rest'       => true,
				'meta_box_cb'        => false,
				'show_admin_column'  => true,
				'show_in_nav_menus'  => false, // A menu link would go to an address that no longer exists.
				'show_tagcloud'      => false,
				'rewrite'            => false,
				'capabilities'       => array(
					'manage_terms' => 'manage_categories',
					'edit_terms'   => 'manage_categories',
					'delete_terms' => 'manage_categories',
					'assign_terms' => 'edit_posts',
				),
			)
		);
	}

	/**
	 * On wp_after_insert_post: a published post with no password has its location term set to its case-study block's
	 * `location`; any other post loses its location terms, so a draft's or a password post's location never reaches the
	 * public term list. Returns at once for a revision, an autosave, or a published post with no case-study block. A new
	 * term is made only when the saving user can manage_categories; otherwise an existing term of that name, or none.
	 */
	public static function sync( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type ) {
			return;
		}
		if ( ! self::is_listed( $post ) ) {
			wp_delete_object_term_relationships( $post_id, self::TAXONOMY );
			return;
		}
		$attrs = has_block( Block::NAME, $post ) ? Block::attrs_of( $post ) : null;
		if ( null === $attrs ) {
			return;
		}
		$name = isset( $attrs['location'] ) && is_string( $attrs['location'] ) ? trim( $attrs['location'] ) : '';
		wp_set_object_terms( $post_id, self::term_ids( $name ), self::TAXONOMY );
	}

	/**
	 * On admin_init, once per site: 0.1.0 put location terms on drafts. admin_init never runs on a front-end page view,
	 * but it does fire on admin-ajax.php and admin-post.php, including an anonymous visitor's request there; the work
	 * is the same whoever triggers it, and it runs once. This detaches them
	 * from every post that is not published or has a password, and records 0.2.0 so it never runs again. It deletes no
	 * term (an editor may have made one by hand); the REST filters below keep the unused ones from the public.
	 */
	public static function upgrade_020(): void {
		if ( version_compare( (string) get_option( self::DB_VERSION_OPTION, '0' ), '0.2.0', '>=' ) ) {
			return;
		}
		$tagged = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => get_post_stati(),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array(
					array(
						'taxonomy' => self::TAXONOMY,
						'operator' => 'EXISTS',
					),
				),
			)
		);
		foreach ( $tagged as $id ) {
			$post = get_post( (int) $id );
			if ( $post && ! self::is_listed( $post ) ) {
				wp_delete_object_term_relationships( $post->ID, self::TAXONOMY );
			}
		}
		update_option( self::DB_VERSION_OPTION, '0.2.0' );
	}

	/** Whether a post may carry a location term: published, with no password. */
	private static function is_listed( \WP_Post $post ): bool {
		return 'publish' === $post->post_status && '' === $post->post_password;
	}

	/**
	 * On rest_aiwm_location_query: someone who can't edit_posts sees only terms a published post uses, so a location
	 * that only drafts once used, or that an editor made ahead of time, stays private. Editors see every term.
	 *
	 * @param array            $args    get_terms() arguments for the REST term list.
	 * @param \WP_REST_Request $request The request.
	 */
	public static function rest_query( array $args, \WP_REST_Request $request ): array {
		if ( ! current_user_can( 'edit_posts' ) ) {
			$args['hide_empty'] = true;
		}
		return $args;
	}

	/**
	 * On rest_term_search_query (/wp/v2/search?type=term): for someone who can't edit_posts, a search that spans this
	 * taxonomy leaves out its terms no published post uses. Only those ids are excluded; the search's own hide_empty
	 * stays as core set it, so categories and tags answer as before. WP_Term_Query ignores `exclude` when `include` is
	 * given, so the ids come out of `include` too.
	 *
	 * @param array            $args    WP_Term_Query arguments for the search.
	 * @param \WP_REST_Request $request The request.
	 */
	public static function rest_search( array $args, \WP_REST_Request $request ): array {
		if ( current_user_can( 'edit_posts' ) || ! in_array( self::TAXONOMY, (array) ( $args['taxonomy'] ?? array() ), true ) ) {
			return $args;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
			)
		);
		$empty = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( 0 === (int) $term->count ) {
				$empty[] = (int) $term->term_id;
			}
		}
		if ( array() === $empty ) {
			return $args;
		}
		$args['exclude'] = array_values( array_unique( array_merge( wp_parse_id_list( $args['exclude'] ?? array() ), $empty ) ) );
		if ( ! empty( $args['include'] ) ) {
			$include = array_values( array_diff( wp_parse_id_list( $args['include'] ), $empty ) );
			// An empty include means "every term" to WP_Term_Query, so a list left empty becomes one that matches none.
			$args['include'] = array() === $include ? array( 0 ) : $include;
		}
		return $args;
	}

	/**
	 * On rest_prepare_aiwm_location: a term no published post uses answers someone who can't edit_posts exactly as a
	 * missing id does, so its item route gives nothing away either. The front end has no location archive at all, and
	 * wp-sitemaps leaves a taxonomy that isn't publicly queryable out.
	 *
	 * @param \WP_REST_Response $response The prepared term.
	 * @param \WP_Term          $term     The term.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_prepare( \WP_REST_Response $response, \WP_Term $term ): \WP_REST_Response|\WP_Error {
		if ( 0 === (int) $term->count && ! current_user_can( 'edit_posts' ) ) {
			// WordPress's own words for a missing term, in its own text domain, so both answers match.
			return new \WP_Error( 'rest_term_invalid', __( 'Term does not exist.' ), array( 'status' => 404 ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		}
		return $response;
	}

	/**
	 * On wp_loaded, after every plugin's rules are registered: 0.2.0 had a public archive at /case-study-location/<slug>/,
	 * and WordPress keeps its stored rules until something flushes them. While that rule is stored, the old address
	 * would match and fall through to the home page; with it gone, it is a 404 like any missing address. So when the
	 * stored rules still hold it (under index.php/ too, on a site with no server rewrites), they are rebuilt, once: after
	 * that the rule is not there to find. An update by WP-CLI or auto-update never passes admin_init, hence wp_loaded.
	 */
	public static function forget_archive_rules(): void {
		$rules = get_option( 'rewrite_rules' );
		if ( is_array( $rules ) && array() !== preg_grep( '#(^|/)case-study-location/#', array_keys( $rules ) ) ) {
			flush_rewrite_rules( false );
		}
	}

	/** The one term for this location name, or none. */
	private static function term_ids( string $name ): array {
		if ( '' === $name || mb_strlen( Block::decode( $name ), 'UTF-8' ) > Block::LIMITS['location'] || preg_match( '/[\r\n]/', $name ) ) {
			return array();
		}
		$term = get_term_by( 'name', $name, self::TAXONOMY );
		if ( $term instanceof \WP_Term ) {
			return array( $term->term_id );
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return array();
		}
		$made = wp_insert_term( $name, self::TAXONOMY );
		return is_wp_error( $made ) ? array() : array( (int) $made['term_id'] );
	}
}
