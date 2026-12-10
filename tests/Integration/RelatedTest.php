<?php
/**
 * Related and the one definition of a case study: those sharing the post's location first, then the newest others, at
 * most four, never the post itself, never short for a post that fails the check, and only published, password-free
 * posts holding the block with a video that passes the rules and which the public filter leaves public. The ids are
 * cached until a post changes.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Related;

class RelatedTest extends WP_UnitTestCase {

	use Aiwm_Case_Studies_Case_Studies;

	public function set_up(): void {
		parent::set_up();
		// Location::sync() makes a new location term only for someone who can manage_categories.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_it_leaves_out_the_current_job(): void {
		$older   = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$current = $this->make( array(), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$newer   = $this->make( array(), array( 'post_date' => '2026-03-01 09:00:00' ) );

		$this->assertSame( array( $newer, $older ), self::ids( Related::for_post( $current ) ) );
	}

	public function test_same_location_comes_first_then_newest(): void {
		$current         = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-07-01 09:00:00' ) );
		$older_north     = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$newer_north     = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$newer_south     = $this->make( array( 'location' => 'Southside' ), array( 'post_date' => '2026-06-01 09:00:00' ) );
		$without_a_place = $this->make( array(), array( 'post_date' => '2026-05-01 09:00:00' ) );

		$this->assertSame(
			array( $newer_north, $older_north, $newer_south, $without_a_place ),
			self::ids( Related::for_post( $current ) )
		);
	}

	public function test_a_same_location_post_the_filter_hides_is_not_related(): void {
		$current = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-07-01 09:00:00' ) );
		$hidden  = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$shown   = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$south   = $this->make( array( 'location' => 'Southside' ), array( 'post_date' => '2026-06-01 09:00:00' ) );
		add_filter( Related::PUBLIC_FILTER, static fn( bool $is_public, \WP_Post $post ): bool => $is_public && $hidden !== $post->ID, 10, 2 );

		$this->assertSame( array( $shown, $south ), self::ids( Related::for_post( $current ) ), 'the same-location group goes through the filter too' );
	}

	public function test_it_caps_at_four(): void {
		$current = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$made    = array();
		for ( $month = 2; $month <= 8; $month++ ) {
			$made[] = $this->make( array(), array( 'post_date' => sprintf( '2026-%02d-01 09:00:00', $month ) ) );
		}

		$this->assertSame( array_slice( array_reverse( $made ), 0, 4 ), self::ids( Related::for_post( $current ) ) );
	}

	public function test_one_invalid_newer_post_still_gives_four(): void {
		$current = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$valid   = array();
		for ( $month = 2; $month <= 6; $month++ ) {
			$valid[] = $this->make( array(), array( 'post_date' => sprintf( '2026-%02d-01 09:00:00', $month ) ) );
		}
		$mov     = set_url_scheme( wp_get_upload_dir()['baseurl'], 'https' ) . '/2026/12/a-job.mov';
		$invalid = $this->make( array( 'video' => array( 'url' => $mov ) ), array( 'post_date' => '2026-09-01 09:00:00' ) );

		$this->assertSame( array_slice( array_reverse( $valid ), 0, 4 ), self::ids( Related::for_post( $current ) ) );
		$this->assertFalse( Related::is_case_study( get_post( $invalid ) ), 'a .mov video fails the rules' );
	}

	public function test_drafts_private_password_and_blockless_posts_are_left_out(): void {
		$current = $this->make( array() );
		$public  = $this->make( array() );
		$hidden  = array(
			'draft'     => $this->make( array(), array( 'post_status' => 'draft' ) ),
			'pending'   => $this->make( array(), array( 'post_status' => 'pending' ) ),
			'private'   => $this->make( array(), array( 'post_status' => 'private' ) ),
			'password'  => $this->make( array(), array( 'post_password' => 'a-password' ) ),
			'blockless' => self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>A homeowner wrote in.</p><!-- /wp:paragraph -->' ) ),
			'page'      => $this->make( array(), array( 'post_type' => 'page' ) ),
		);

		$this->assertSame( array( $public ), self::ids( Related::for_post( $current ) ), 'even for an administrator' );
		$this->assertEqualsCanonicalizing( array( $current, $public ), Related::ids() );
		$this->assertTrue( Related::is_case_study( get_post( $public ) ) );
		foreach ( $hidden as $why => $id ) {
			$this->assertFalse( Related::is_case_study( get_post( $id ) ), $why );
		}
	}

	public function test_a_post_the_filter_hides_is_left_out(): void {
		$current = $this->make( array() );
		$shown   = $this->make( array() );
		$locked  = $this->make( array() );
		$seen    = array();
		add_filter(
			Related::PUBLIC_FILTER,
			static function ( bool $is_public, WP_Post $post ) use ( $locked, &$seen ) {
				$seen[] = $post->ID;
				return $post->ID === $locked ? false : $is_public;
			},
			10,
			2
		);

		$this->assertSame( array( $shown ), self::ids( Related::for_post( $current ) ) );
		$this->assertTrue( Related::is_case_study( get_post( $locked ) ), 'the hard checks pass' );
		$this->assertFalse( Related::is_public( get_post( $locked ) ) );
		$this->assertContains( $locked, $seen, 'the filter is asked about each post' );
	}

	public function test_a_post_with_no_location_gets_newest_first(): void {
		$current = $this->make( array(), array( 'post_date' => '2026-04-01 09:00:00' ) );
		$north   = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$south   = $this->make( array( 'location' => 'Southside' ), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$plain   = $this->make( array(), array( 'post_date' => '2026-02-01 09:00:00' ) );

		$this->assertSame( array( $south, $plain, $north ), self::ids( Related::for_post( $current ) ) );
	}

	public function test_ids_are_cached_until_a_post_changes(): void {
		$first   = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$queries = $this->count_scans();

		$this->assertSame( array( $first ), Related::ids() );
		$this->assertSame( 1, $queries->n );
		wp_cache_flush(); // Only the transient can answer now, as on a site with no persistent object cache.
		$this->assertSame( array( $first ), Related::ids() );
		$this->assertSame( 1, $queries->n, 'the second call runs no query' );

		$second = $this->make( array(), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$this->assertSame( array( $second, $first ), Related::ids() );
		$this->assertSame( 2, $queries->n, 'publishing a post runs one' );
	}

	public function test_trash_password_and_block_removal_each_recompute(): void {
		$trashed  = $this->make( array(), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$password = $this->make( array(), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$emptied  = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$this->assertSame( array( $trashed, $password, $emptied ), Related::ids() );

		wp_trash_post( $trashed );
		$this->assertSame( array( $password, $emptied ), Related::ids(), 'trash' );

		wp_update_post(
			array(
				'ID'            => $password,
				'post_password' => 'a-password',
			)
		);
		$this->assertSame( array( $emptied ), Related::ids(), 'a password edit' );

		wp_update_post(
			array(
				'ID'           => $emptied,
				'post_content' => '<!-- wp:paragraph --><p>The technician wrote it up.</p><!-- /wp:paragraph -->',
			)
		);
		$this->assertSame( array(), Related::ids(), 'the block removed' );
	}

	public function test_the_cache_never_holds_the_filters_answer(): void {
		$locked = $this->make( array() );
		$open   = $this->make( array() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$lock = static fn( bool $is_public, \WP_Post $post ): bool => $is_public && $locked !== $post->ID;
		add_filter( Related::PUBLIC_FILTER, $lock, 10, 2 );

		// The ids are computed with the filter on, as a member; the filter hides one post today.
		$this->assertSame( array( $open, $locked ), Related::ids(), 'the cached ids are the hard checks alone' );
		$this->assertSame( array( $open ), Related::visible( Related::ids(), 4 ) );

		// The membership changes: the same cache now shows the post, with no post change to clear it.
		remove_filter( Related::PUBLIC_FILTER, $lock, 10 );
		$this->assertSame( array( $open, $locked ), Related::visible( Related::ids(), 4 ) );
	}

	public function test_a_throwing_restore_does_not_leave_a_scope_open(): void {
		$ids    = array( $this->make( array() ) );
		$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $member );
		// Throws only on the way back to the member, so the restore in the finally is what fails.
		$throw = static function ( ...$args ) use ( $member ) {
			if ( get_current_user_id() === $member ) {
				throw new RuntimeException( 'a session plugin broke' );
			}
		};
		add_action( 'set_current_user', $throw );
		try {
			Related::visible( $ids, 4 );
			$this->fail( 'the exception should escape the restore' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'a session plugin broke', $e->getMessage() );
		}
		remove_action( 'set_current_user', $throw );

		wp_set_current_user( $member );
		$saw = null;
		add_filter(
			Related::PUBLIC_FILTER,
			static function ( bool $is_public ) use ( &$saw ) {
				$saw = get_current_user_id();
				return $is_public;
			}
		);
		Related::visible( $ids, 4 );
		$this->assertSame( 0, $saw, 'the next walk still switches to the visitor' );
	}

	public function test_a_member_computed_cache_still_hides_a_locked_post_from_visitors(): void {
		$current = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$open    = $this->make( array(), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$locked  = $this->make( array(), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$member  = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$users   = array();

		// The ids are computed while a member is signed in, before the membership plugin's filter is even there.
		wp_set_current_user( $member );
		$this->assertContains( $locked, Related::ids(), 'the hard checks pass' );
		add_filter(
			Related::PUBLIC_FILTER,
			static function ( bool $is_public, WP_Post $post ) use ( $locked, &$users ) {
				if ( $post->ID !== $locked ) {
					return $is_public;
				}
				$users[] = get_current_user_id();
				return is_user_logged_in(); // A locked post: members only.
			},
			10,
			2
		);

		$this->assertSame( array( $open ), self::ids( Related::for_post( $current ) ), 'a member reads what a visitor reads' );
		$this->assertSame( $member, get_current_user_id(), 'the member is restored' );
		wp_set_current_user( 0 );
		$this->assertSame( array( $open ), self::ids( Related::for_post( $current ) ), 'a visitor never gets the locked post' );
		$this->assertSame( array( 0, 0 ), $users, 'the filter saw user 0 both times' );
	}

	public function test_a_scheduled_post_going_live_recomputes(): void {
		$live      = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$scheduled = $this->make(
			array(),
			array(
				'post_status' => 'future',
				'post_date'   => '2999-01-01 09:00:00',
			)
		);
		$this->assertSame( array( $live ), Related::ids() );

		wp_publish_post( $scheduled );
		$this->assertSame( array( $scheduled, $live ), Related::ids() );
	}

	public function test_a_page_change_keeps_the_cache(): void {
		$this->make( array() );
		$queries = $this->count_scans();
		Related::ids();
		$this->assertSame( 1, $queries->n );

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		wp_update_post(
			array(
				'ID'         => $page,
				'post_title' => 'Renamed',
			)
		);
		Related::ids();
		$this->assertSame( 1, $queries->n, 'a page insert and update run no new scan' );
	}

	public function test_one_user_switch_per_walk(): void {
		$ids = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$ids[] = $this->make( array(), array( 'post_date' => sprintf( '2026-01-%02d 09:00:00', $i ) ) );
		}
		$switches = 0;
		add_action(
			'set_current_user',
			static function () use ( &$switches ) {
				++$switches;
			}
		);

		$this->assertSame( $ids, Related::visible( $ids, 5 ) );
		$this->assertSame( 2, $switches, 'to the visitor once, back once' );
	}

	public function test_a_throwing_filter_leaves_the_previous_user(): void {
		$ids    = array( $this->make( array() ) );
		$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $member );
		add_filter(
			Related::PUBLIC_FILTER,
			static function () {
				throw new RuntimeException( 'a membership plugin broke' );
			}
		);

		try {
			Related::visible( $ids, 4 );
			$this->fail( 'the exception should escape the walk' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'a membership plugin broke', $e->getMessage() );
		}
		$this->assertSame( $member, get_current_user_id() );
	}

	public function test_a_throwing_scope_does_not_leave_a_scope_open(): void {
		$ids    = array( $this->make( array() ) );
		$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $member );
		add_filter(
			Related::PUBLIC_FILTER,
			static function () {
				throw new RuntimeException( 'a membership plugin broke' );
			}
		);

		try {
			Related::as_visitor( static fn() => Related::visible( $ids, 4 ) );
			$this->fail( 'the exception should escape the nested walk' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'a membership plugin broke', $e->getMessage() );
		}

		remove_all_filters( Related::PUBLIC_FILTER );
		$switches = 0;
		$saw      = null;
		add_action(
			'set_current_user',
			static function () use ( &$switches ) {
				++$switches;
			}
		);
		add_filter(
			Related::PUBLIC_FILTER,
			static function ( bool $is_public ) use ( &$saw ) {
				$saw = get_current_user_id();
				return $is_public;
			}
		);

		Related::visible( $ids, 4 );

		$this->assertSame( 2, $switches, 'the next walk is an outer scope: to the visitor once, back once' );
		$this->assertSame( 0, $saw, 'the filter ran as a visitor' );
		$this->assertSame( $member, get_current_user_id() );
	}

	public function test_a_throwing_first_user_lookup_does_not_leave_a_scope_open(): void {
		$ids    = array( $this->make( array() ) );
		$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		// No user looked up yet this request, so the scope's own lookup runs determine_current_user, which throws once.
		$GLOBALS['current_user'] = null;
		$throw                   = static function () {
			throw new RuntimeException( 'a sign-in plugin broke' );
		};
		add_filter( 'determine_current_user', $throw, 1 );
		try {
			Related::visible( $ids, 4 );
			$this->fail( 'the exception should escape the walk' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'a sign-in plugin broke', $e->getMessage() );
		}
		remove_filter( 'determine_current_user', $throw, 1 );

		wp_set_current_user( $member );
		$saw = null;
		add_filter(
			Related::PUBLIC_FILTER,
			static function ( bool $is_public ) use ( &$saw ) {
				$saw = get_current_user_id();
				return $is_public;
			}
		);
		$this->assertSame( $ids, Related::visible( $ids, 4 ) );
		$this->assertSame( 0, $saw, 'the next walk still switches to the visitor' );
		$this->assertSame( $member, get_current_user_id() );
	}

	public function test_a_member_still_reads_as_a_member_after_a_walk(): void {
		$ids    = array( $this->make( array() ) );
		$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $member );

		Related::visible( $ids, 4 );
		$this->assertSame( $member, get_current_user_id() );
		$this->assertTrue( is_user_logged_in() );
		$this->assertTrue( current_user_can( 'read' ) );
	}

	public function test_the_visitor_scope_restores_the_same_user_object(): void {
		$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $member );
		$before = wp_get_current_user();

		$seen = Related::as_visitor( static fn() => get_current_user_id() );

		$this->assertSame( 0, $seen );
		$this->assertSame( $before, wp_get_current_user() );
	}

	public function test_a_nested_scope_switches_once(): void {
		$ids    = array( $this->make( array() ) );
		$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $member );
		$switches = 0;
		add_action(
			'set_current_user',
			static function () use ( &$switches ) {
				++$switches;
			}
		);

		$inside = Related::as_visitor(
			static fn() => array( get_current_user_id(), Related::visible( $ids, 4 ), get_current_user_id() )
		);

		$this->assertSame( array( 0, $ids, 0 ), $inside, 'the inner walk stays a visitor and does not restore early' );
		$this->assertSame( 2, $switches, 'to the visitor once, back once' );
		$this->assertSame( $member, get_current_user_id() );

		// An open scope only runs the callback: a nested one never resets the user the outer one is running as.
		$other  = self::factory()->user->create( array( 'role' => 'author' ) );
		$nested = Related::as_visitor(
			static function () use ( $other ) {
				wp_set_current_user( $other );
				return Related::as_visitor( static fn() => get_current_user_id() );
			}
		);
		$this->assertSame( $other, $nested, 'the inner scope did not switch' );
		$this->assertSame( $member, get_current_user_id() );
	}

	public function test_the_walk_stops_at_the_cap(): void {
		$hidden  = array();
		$allowed = array();
		for ( $i = 0; $i < Related::WALK_CAP; $i++ ) {
			$hidden[] = $this->make( array(), array( 'post_date' => gmdate( 'Y-m-d H:i:s', 1760000000 - $i ) ) );
		}
		for ( $i = 0; $i < 3; $i++ ) {
			$allowed[] = $this->make( array(), array( 'post_date' => gmdate( 'Y-m-d H:i:s', 1700000000 - $i ) ) );
		}
		$ordered = array_merge( $hidden, $allowed );
		$calls   = 0;
		$pass    = array();
		add_filter(
			Related::PUBLIC_FILTER,
			static function ( bool $is_public, WP_Post $post ) use ( &$calls, &$pass ) {
				++$calls;
				return in_array( $post->ID, $pass, true );
			},
			10,
			2
		);
		$pass = $allowed;

		$this->assertSame( array(), Related::visible( $ordered, 4 ) );
		$this->assertSame( Related::WALK_CAP, $calls, 'the 200th id is the last one checked' );

		$calls = 0;
		$pass  = array( $hidden[3], $hidden[150] );
		$this->assertSame( $pass, Related::visible( $ordered, 4 ) );
		$this->assertSame( Related::WALK_CAP, $calls );
	}

	public function test_an_always_true_filter_never_admits_a_draft(): void {
		$current = $this->make( array() );
		$shown   = $this->make( array() );
		$draft   = $this->make( array(), array( 'post_status' => 'draft' ) );
		$seen = array();
		add_filter(
			Related::PUBLIC_FILTER,
			static function ( bool $public, \WP_Post $post ) use ( &$seen ): bool {
				$seen[] = $post->ID;
				return true;
			},
			10,
			2
		);

		$this->assertSame( array( $shown ), Related::visible( array( $draft, $shown ), 2 ) );
		$this->assertNotContains( $draft, $seen, 'the filter never runs on a post the hard checks refuse' );
		$this->assertFalse( Related::is_public( get_post( $draft ) ) );
		$this->assertTrue( Related::is_public( get_post( $shown ) ) );
		$this->assertSame( array( $shown ), self::ids( Related::for_post( $current ) ) );
	}

	/** A counter of the case-study scans (WP_Query requests carrying QUERY_VAR), read as ->n. */
	private function count_scans(): object {
		$count = (object) array( 'n' => 0 );
		add_filter(
			'posts_request',
			static function ( string $sql, WP_Query $query ) use ( $count ) {
				if ( $query->get( Related::QUERY_VAR ) ) {
					++$count->n;
				}
				return $sql;
			},
			10,
			2
		);
		return $count;
	}

	/** @return int[] */
	private static function ids( array $posts ): array {
		return array_map( static fn( WP_Post $post ) => $post->ID, $posts );
	}
}
