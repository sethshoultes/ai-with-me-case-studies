<?php
/**
 * The location term follows the block's `location` attribute on a published post on wp_after_insert_post, after any
 * terms the editor sends, comes back with a restored revision, leaves revisions, autosaves and other posts alone, and
 * is made new only by someone who can manage_categories. A post that is not published, or has a password, has no term, the 0.2.0
 * upgrade detaches the terms 0.1.0 put on drafts once and deletes none, and the public REST term list hides unused terms.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;
use AIWithMeCaseStudies\Location;

class LocationTest extends WP_UnitTestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
	}

	public function test_saving_a_case_study_sets_its_one_term(): void {
		$post = $this->case_study( 'Northside' );
		$this->assertSame( array( 'Northside' ), self::terms( $post ) );
	}

	public function test_changing_the_location_moves_the_term(): void {
		$post = $this->case_study( 'Northside' );
		$this->update( $post, 'Southside' );
		$this->assertSame( array( 'Southside' ), self::terms( $post ) );
	}

	public function test_clearing_the_location_clears_the_term(): void {
		$post = $this->case_study( 'Northside' );
		$this->update( $post, '' );
		$this->assertSame( array(), self::terms( $post ) );
	}

	public function test_restoring_a_revision_brings_back_the_attribute_and_the_term(): void {
		$post = $this->case_study( 'Northside' );
		wp_save_post_revision( $post );
		$this->update( $post, 'Southside' );
		$this->assertSame( array( 'Southside' ), self::terms( $post ) );

		$earlier = null;
		foreach ( wp_get_post_revisions( $post ) as $revision ) {
			if ( str_contains( $revision->post_content, '"location":"Northside"' ) ) {
				$earlier = $revision;
			}
		}
		$this->assertNotNull( $earlier, 'a revision holds the Northside content' );

		wp_restore_post_revision( $earlier->ID );
		$this->assertSame( 'Northside', parse_blocks( get_post( $post )->post_content )[0]['attrs']['location'] );
		$this->assertSame( array( 'Northside' ), self::terms( $post ) );
	}

	public function test_a_revision_is_left_untouched(): void {
		$post     = $this->case_study( 'Northside' );
		$revision = _wp_put_post_revision( get_post( $post ) );
		$this->assertIsInt( $revision );
		wp_delete_object_term_relationships( $post, Location::TAXONOMY );

		Location::sync( $revision );
		$this->assertSame( array(), self::terms( $revision ) );
		$this->assertSame( array(), self::terms( $post ), 'nor its post' );
	}

	public function test_an_autosave_is_left_untouched(): void {
		$post     = $this->case_study( 'Northside' );
		$autosave = _wp_put_post_revision( get_post( $post ), true );
		$this->assertIsInt( $autosave );
		$this->assertNotFalse( wp_is_post_autosave( $autosave ) );
		wp_delete_object_term_relationships( $post, Location::TAXONOMY );

		Location::sync( $autosave );
		$this->assertSame( array(), self::terms( $autosave ) );
		$this->assertSame( array(), self::terms( $post ), 'nor its post' );
	}

	public function test_a_post_with_no_case_study_block_is_left_untouched(): void {
		$post = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>A homeowner wrote in.</p><!-- /wp:paragraph -->' ) );
		wp_set_object_terms( $post, array( 'Eastside' ), Location::TAXONOMY );

		Location::sync( $post );
		$this->assertSame( array( 'Eastside' ), self::terms( $post ) );
	}

	public function test_a_writer_without_manage_categories_gets_an_existing_term_or_none(): void {
		wp_insert_term( 'Uptown', Location::TAXONOMY );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->assertFalse( current_user_can( 'manage_categories' ) );

		$new = $this->case_study( 'Westside', $author );
		$this->assertSame( array(), self::terms( $new ), 'no new term' );
		$this->assertEmpty( term_exists( 'Westside', Location::TAXONOMY ) );
		$this->assertSame( 'Westside', parse_blocks( get_post( $new )->post_content )[0]['attrs']['location'], 'the block keeps the attribute' );

		$existing = $this->case_study( 'Uptown', $author );
		$this->assertSame( array( 'Uptown' ), self::terms( $existing ) );
	}

	public function test_the_taxonomy_has_its_own_capabilities(): void {
		$tax = get_taxonomy( Location::TAXONOMY );
		$this->assertSame( 'manage_categories', $tax->cap->manage_terms );
		$this->assertSame( 'edit_posts', $tax->cap->assign_terms );
		$this->assertFalse( $tax->meta_box_cb, 'no editor panel to fight the attribute' );
		$this->assertTrue( $tax->show_in_rest );
	}

	public function test_a_rest_save_that_sends_another_term_ends_with_the_attributes_term(): void {
		$post      = $this->case_study( 'Northside' );
		$eastside  = wp_insert_term( 'Eastside', Location::TAXONOMY )['term_id'];
		$rest_base = get_taxonomy( Location::TAXONOMY )->rest_base ? get_taxonomy( Location::TAXONOMY )->rest_base : Location::TAXONOMY;

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post );
		$request->set_body_params(
			array(
				'content'  => Block::content(
					array(
						'video'    => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
						'location' => 'Southside',
						'problem'  => 'A homeowner heard a bang.',
					)
				),
				$rest_base => array( $eastside ),
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );

		$this->assertSame( array( 'Southside' ), self::terms( $post ), 'the attribute wins over the term the editor sent' );
	}

	public function test_a_draft_gets_no_term(): void {
		$post = $this->case_study( 'Northside', 0, 'draft' );
		$this->assertSame( array(), self::terms( $post ) );
		$this->assertEmpty( term_exists( 'Northside', Location::TAXONOMY ), 'a draft\'s location never reaches the term list' );
	}

	public function test_a_password_post_gets_no_term(): void {
		$post = $this->case_study( 'Northside', 0, 'publish', array( 'post_password' => 'a-password' ) );
		$this->assertSame( array(), self::terms( $post ) );
		$this->assertEmpty( term_exists( 'Northside', Location::TAXONOMY ), 'a password post\'s location never reaches the term list' );

		$listed = $this->case_study( 'Southside' );
		$this->assertSame( array( 'Southside' ), self::terms( $listed ) );
		wp_update_post(
			array(
				'ID'            => $listed,
				'post_password' => 'a-password',
			)
		);
		$this->assertSame( array(), self::terms( $listed ), 'adding a password removes it' );
	}

	public function test_publishing_a_draft_sets_its_term(): void {
		$post = $this->case_study( 'Northside', 0, 'draft' );
		wp_publish_post( $post );
		$this->assertSame( array( 'Northside' ), self::terms( $post ) );
	}

	public function test_unpublishing_removes_the_term(): void {
		$post = $this->case_study( 'Northside' );
		wp_update_post(
			array(
				'ID'          => $post,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( array(), self::terms( $post ) );
	}

	public function test_the_upgrade_detaches_draft_terms_once_and_deletes_none(): void {
		$published = $this->case_study( 'Northside' );
		$draft     = $this->case_study( 'Southside', 0, 'draft' );
		$sharing   = $this->case_study( 'Northside', 0, 'pending' );
		$protected = $this->case_study( 'Northside', 0, 'publish', array( 'post_password' => 'a-password' ) );
		// As 0.1.0 left them: terms on unpublished and password posts, and a term an editor made that nothing uses yet.
		wp_set_object_terms( $draft, array( 'Southside' ), Location::TAXONOMY );
		wp_set_object_terms( $sharing, array( 'Northside' ), Location::TAXONOMY );
		wp_set_object_terms( $protected, array( 'Northside' ), Location::TAXONOMY );
		wp_insert_term( 'Eastside', Location::TAXONOMY );
		delete_option( Location::DB_VERSION_OPTION );

		Location::upgrade_020();
		$this->assertSame( array( 'Northside' ), self::terms( $published ) );
		$this->assertSame( array(), self::terms( $draft ), 'detached from the draft' );
		$this->assertSame( array(), self::terms( $sharing ) );
		$this->assertSame( array(), self::terms( $protected ), 'detached from the password post' );
		$this->assertNotEmpty( term_exists( 'Southside', Location::TAXONOMY ), 'the term itself stays' );
		$this->assertNotEmpty( term_exists( 'Eastside', Location::TAXONOMY ), 'an editor\'s own term stays' );
		$this->assertNotEmpty( term_exists( 'Northside', Location::TAXONOMY ) );
		$this->assertSame( '0.2.0', get_option( Location::DB_VERSION_OPTION ) );

		wp_set_object_terms( $draft, array( 'Westside' ), Location::TAXONOMY );
		Location::upgrade_020();
		$this->assertSame( array( 'Westside' ), self::terms( $draft ), 'it runs once' );
	}

	public function test_the_upgrade_runs_on_admin_init_not_on_a_visit(): void {
		$this->assertFalse( has_action( 'init', array( Location::class, 'upgrade_020' ) ), 'not on init, which every visit runs' );
		$this->assertFalse( has_action( 'wp_loaded', array( Location::class, 'upgrade_020' ) ) );
		$this->assertFalse( has_action( 'template_redirect', array( Location::class, 'upgrade_020' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( Location::class, 'upgrade_020' ) ) );

		$draft = $this->case_study( 'Southside', 0, 'draft' );
		wp_set_object_terms( $draft, array( 'Southside' ), Location::TAXONOMY );
		delete_option( Location::DB_VERSION_OPTION );
		$this->assertSame( array( 'Southside' ), self::terms( $draft ), 'a visit leaves it' );
		Location::upgrade_020(); // As admin_init calls it; the whole action would run core's admin redirects too.
		$this->assertSame( array(), self::terms( $draft ), 'the admin_init callback detaches' );
		$this->assertSame( '0.2.0', get_option( Location::DB_VERSION_OPTION ) );
	}

	public function test_a_signed_out_visitor_lists_only_terms_with_published_posts(): void {
		$this->terms_in_use();
		wp_set_current_user( 0 );
		$this->assertSame( array( 'Northside' ), self::rest_term_names() );
	}

	public function test_an_editor_lists_every_term(): void {
		$this->terms_in_use();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( array( 'Eastside', 'Northside', 'Southside' ), self::rest_term_names() );
	}

	public function test_a_signed_out_visitor_gets_404_for_an_empty_term_as_for_a_missing_one(): void {
		$this->terms_in_use();
		$empty = (int) get_term_by( 'name', 'Southside', Location::TAXONOMY )->term_id;
		$used  = (int) get_term_by( 'name', 'Northside', Location::TAXONOMY )->term_id;

		wp_set_current_user( 0 );
		$hidden  = self::rest_term( $empty );
		$missing = self::rest_term( $empty + 1000 );
		$this->assertSame( 404, $hidden->get_status(), 'an empty term is not found' );
		$this->assertSame( 'rest_term_invalid', $hidden->get_data()['code'] ?? null );
		$this->assertSame( $missing->get_status(), $hidden->get_status() );
		$this->assertSame( $missing->get_data(), $hidden->get_data(), 'the same answer as a missing id' );
		$this->assertSame( 200, self::rest_term( $used )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 200, self::rest_term( $empty )->get_status(), 'an editor sees it' );
	}

	public function test_a_signed_out_visitor_gets_an_unused_locations_archive_and_feed_exactly_as_a_missing_ones(): void {
		$this->terms_in_use();
		$unused = get_term_by( 'name', 'Southside', Location::TAXONOMY )->slug;
		$used   = get_term_by( 'name', 'Northside', Location::TAXONOMY )->slug;
		$forms  = array(
			'archive'       => '/?' . Location::TAXONOMY . '=%s',
			'rss2'          => '/?' . Location::TAXONOMY . '=%s&feed=rss2',
			'atom'          => '/?' . Location::TAXONOMY . '=%s&feed=atom',
			'taxonomy+term' => '/?taxonomy=' . Location::TAXONOMY . '&term=%s',
			'taxonomy feed' => '/?taxonomy=' . Location::TAXONOMY . '&term=%s&feed=rss2',
			'array'         => '/?' . Location::TAXONOMY . '[]=%s',
			'array feed'    => '/?' . Location::TAXONOMY . '[]=%s&feed=rss2',
		);
		// What a visitor can learn from the response: found or not, feed or not, which posts, which term, and the title
		// the page or feed would print.
		$seen = function ( string $form, string $slug ): array {
			$this->go_to( home_url( sprintf( $form, $slug ) ) );
			$term = get_queried_object();
			return array(
				'404'   => is_404(),
				'feed'  => is_feed(),
				'posts' => wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ),
				'term'  => $term instanceof \WP_Term ? $term->slug : null,
				'title' => get_wp_title_rss(),
			);
		};

		wp_set_current_user( 0 );
		foreach ( $forms as $kind => $form ) {
			$this->assertSame( $seen( $form, 'zz-no-such-place' ), $seen( $form, $unused ), "$kind: an unused location answers as a missing one" );
		}
		// Values WordPress reads differently from a naive split: ?term= is one slug whole ("south,side" is southside), it sorts the comma pieces before it splits on "+", an array with a nested element joins as "Array",
		// a space in ?term= becomes a dash ("old town" is old-town), and a tab inside a piece is dropped ("south<TAB>side" is southside). Each is checked as core reads it.
		wp_insert_term( 'Old Town', Location::TAXONOMY );
		$as_core = array(
			'term with a comma'     => array( '/?taxonomy=' . Location::TAXONOMY . '&term=%s', 'south,side', 'no-such,place' ),
			'term with a space'     => array( '/?taxonomy=' . Location::TAXONOMY . '&term=%s', 'old%20town', 'new%20place' ),
			'a tab in the list'     => array( '/?' . Location::TAXONOMY . '=%s&feed=rss2', 'south%09side', 'no-such%09place' ),
			'a tab in an array'     => array( '/?' . Location::TAXONOMY . '[]=%s', 'south%09side', 'no-such%09place' ),
			'a plus after the sort' => array( '/?' . Location::TAXONOMY . '=%s', '~side%2Bx,south', '~place%2Bx,no-such' ),
			'nested and scalar'     => array( '/?' . Location::TAXONOMY . '[]=%s&' . Location::TAXONOMY . '[a][]=1', 'southside', 'no-such-place' ),
			// A mixed list's queried term is its first piece after core's sort, so the missing slug sorts on the same side
			// of the used one as the unused slug does: eastside before northside, southside after.
			'mixed, unused first'   => array( '/?' . Location::TAXONOMY . '=%s,' . $used, 'eastside', 'aa-no-such-place' ),
			'mixed, unused last'    => array( '/?' . Location::TAXONOMY . '=%s,' . $used, 'southside', 'zz-no-such-place' ),
			'mixed feed, first'     => array( '/?' . Location::TAXONOMY . '=%s,' . $used . '&feed=rss2', 'eastside', 'aa-no-such-place' ),
			'mixed feed, last'      => array( '/?' . Location::TAXONOMY . '=%s,' . $used . '&feed=rss2', 'southside', 'zz-no-such-place' ),
		);
		foreach ( $as_core as $kind => list( $form, $hidden, $missing ) ) {
			// A nested array element makes WordPress's own request parsing warn "Array to string conversion" for any
			// slug; in production that is only a warning, so it is set aside here and nothing else is.
			set_error_handler( static fn( int $no, string $message ): bool => E_WARNING === $no && 'Array to string conversion' === $message );
			try {
				$this->assertSame( $seen( $form, $missing ), $seen( $form, $hidden ), "$kind: an unused location answers as a missing one" );
			} finally {
				restore_error_handler();
			}
		}
		$this->assertNotSame( $seen( $forms['archive'], 'no-such-place' ), $seen( $forms['archive'], $used ), 'control: a used location is told apart' );
		$this->assertNotSame( $seen( $forms['rss2'], 'no-such-place' ), $seen( $forms['rss2'], $used ), 'control: a used location has its feed' );
		$this->assertStringNotContainsString( 'Southside', $seen( $forms['rss2'], $unused )['title'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNotSame( $seen( $forms['archive'], 'no-such-place' ), $seen( $forms['archive'], $unused ), 'an editor sees it' );
	}

	public function test_a_signed_out_term_search_leaves_out_empty_locations_and_nothing_else(): void {
		$this->terms_in_use();
		$empty = (int) get_term_by( 'name', 'Southside', Location::TAXONOMY )->term_id;
		$this->assertIsInt( wp_insert_term( 'Unused Category', 'category' )['term_id'] );

		wp_set_current_user( 0 );
		$this->assertSame( array(), self::search_names( array( 'search' => 'Southside' ), Location::TAXONOMY ), 'an empty location is not found' );
		$this->assertSame( array(), self::search_names( array( 'include' => array( $empty ) ), Location::TAXONOMY ), 'nor through include' );
		$this->assertSame( array( 'Northside' ), self::search_names( array( 'search' => 'Northside' ), Location::TAXONOMY ) );
		$this->assertSame( array( 'Unused Category' ), self::search_names( array( 'search' => 'Unused Category' ), 'category' ), 'other taxonomies are untouched' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( array( 'Southside' ), self::search_names( array( 'search' => 'Southside' ), Location::TAXONOMY ), 'an editor finds it' );
	}

	/** @return string[] The titles a /wp/v2/search?type=term request answers with in this taxonomy. */
	private static function search_names( array $params, string $taxonomy ): array {
		$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
		$request->set_query_params( array( 'type' => 'term' ) + $params );
		$response = rest_do_request( $request );
		$names    = array();
		foreach ( (array) $response->get_data() as $item ) {
			if ( isset( $item['type'] ) && $taxonomy === $item['type'] ) {
				$names[] = $item['title'];
			}
		}
		return $names;
	}

	private static function rest_term( int $id ): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . Location::TAXONOMY . '/' . $id ) );
	}

	/** Northside on a published post, Southside once on a draft (as 0.1.0 left it, then detached), Eastside unused. */
	private function terms_in_use(): void {
		$this->case_study( 'Northside' );
		$draft = $this->case_study( 'Southside', 0, 'draft' );
		wp_set_object_terms( $draft, array( 'Southside' ), Location::TAXONOMY );
		wp_delete_object_term_relationships( $draft, Location::TAXONOMY );
		wp_insert_term( 'Eastside', Location::TAXONOMY );
	}

	/** @return string[] The names a REST GET of the term list answers with, sorted. */
	private static function rest_term_names(): array {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . Location::TAXONOMY ) );
		$names    = array_map( static fn( $term ) => $term['name'], $response->get_data() );
		sort( $names );
		return $names;
	}

	/**
	 * A post (default: published) holding one case-study block with this location, saved as this user (default: the
	 * admin), with any other wp_insert_post() fields in $fields.
	 */
	private function case_study( string $location, int $author = 0, string $status = 'publish', array $fields = array() ): int {
		return self::factory()->post->create(
			$fields + array(
				'post_author'  => $author ? $author : $this->admin,
				'post_status'  => $status,
				'post_content' => Block::content(
					array(
						'video'    => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
						'location' => $location,
						'problem'  => 'A homeowner heard a bang.',
					)
				),
			)
		);
	}

	private function update( int $post, string $location ): void {
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => Block::content(
					array(
						'video'    => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
						'location' => $location,
						'problem'  => 'A homeowner heard a bang.',
					)
				),
			)
		);
	}

	/** @return string[] The post's location term names. */
	private static function terms( int $post ): array {
		$names = wp_get_object_terms( $post, Location::TAXONOMY, array( 'fields' => 'names' ) );
		return is_wp_error( $names ) ? array() : $names;
	}
}
