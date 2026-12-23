<?php
/**
 * The list block, through its render file: the newest (or oldest) case studies as cards, from one location or all,
 * only those Related::is_case_study() passes, each cover and title a real link, nothing from YouTube, parts shortened,
 * hostile text as text, and a labelled focusable scroll region (with the scroller's script) only for two cards or more.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;
use AIWithMeCaseStudies\Cards;
use AIWithMeCaseStudies\ListBlock;
use AIWithMeCaseStudies\Related;
use AIWithMeCaseStudies\VideoSchema;

class ListBlockTest extends WP_UnitTestCase {

	use Aiwm_Case_Studies_Case_Studies;

	public function set_up(): void {
		parent::set_up();
		// Location::sync() makes a new location term only for someone who can manage_categories.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_dequeue_script( Cards::SCROLLER );
		wp_dequeue_script( Block::SWAP ); // A single view enqueues it, and it depends on the scroller.
		VideoSchema::reset();
		Block::reset_single();
	}

	public function test_it_renders_n_cards_newest_first(): void {
		$made = array();
		for ( $month = 1; $month <= 5; $month++ ) {
			$made[] = $this->make( array(), array( 'post_date' => sprintf( '2026-%02d-01 09:00:00', $month ) ) );
		}

		$this->assertSame( self::permalinks( array( $made[4], $made[3], $made[2] ) ), self::links( $this->render( array( 'count' => 3 ) ) ) );
	}

	public function test_oldest_first_when_newest_first_is_off(): void {
		$made = array();
		for ( $month = 1; $month <= 3; $month++ ) {
			$made[] = $this->make( array(), array( 'post_date' => sprintf( '2026-%02d-01 09:00:00', $month ) ) );
		}

		$this->assertSame( self::permalinks( $made ), self::links( $this->render( array( 'newestFirst' => false ) ) ) );
	}

	public function test_it_filters_by_location(): void {
		$older_north = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$newer_north = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$this->make( array( 'location' => 'Southside' ), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$this->make( array(), array( 'post_date' => '2026-04-01 09:00:00' ) );

		$this->assertSame( self::permalinks( array( $newer_north, $older_north ) ), self::links( $this->render( array( 'location' => 'northside' ) ) ) );
		$this->assertSame( 4, count( self::links( $this->render( array( 'location' => '' ) ) ) ), 'no location: all of them' );
		$this->assertSame( '', trim( $this->render( array( 'location' => 'westside' ) ) ), 'a location with none renders nothing' );
	}

	public function test_a_list_filtered_to_one_place_does_not_repeat_it_on_each_card(): void {
		$this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$bad = array();
		foreach ( array( 'row', 'cards' ) as $layout ) {
			foreach ( array( 'northside' => 0, '' => 2 ) as $location => $eyebrows ) {
				$html = $this->render( array( 'layout' => $layout, 'location' => $location ) );
				$got  = substr_count( $html, '<p class="aiwm-cs-eyebrow">Northside</p>' );
				if ( 2 !== substr_count( $html, 'class="aiwm-cs-card"' ) || $got !== $eyebrows ) {
					$bad[] = "$layout, location \"$location\": $got eyebrows, want $eyebrows";
				}
			}
		}
		$this->assertSame( array(), $bad );
	}

	public function test_a_loosely_typed_location_still_matches_its_term(): void {
		$north = $this->make( array( 'location' => 'Northside' ) );
		$this->make( array( 'location' => 'Southside' ) );

		$this->assertSame( self::permalinks( array( $north ) ), self::links( $this->render( array( 'location' => 'NorthSide ' ) ) ), 'cased and spaced, it is read as the slug' );
	}

	public function test_the_count_is_held_between_1_and_12(): void {
		for ( $i = 0; $i < 13; $i++ ) {
			$this->make( array(), array( 'post_date' => sprintf( '2026-01-%02d 09:00:00', $i + 1 ) ) );
		}

		// Through the block, WordPress checks count against block.json (1 to 12) and gives the default 6 when it fails.
		$this->assertCount( 6, self::links( $this->render( array( 'count' => 50 ) ) ), 'the block: over 12 is the default' );
		$this->assertCount( 6, self::links( $this->render( array( 'count' => 0 ) ) ), 'the block: under 1 is the default' );
		// Called directly, ListBlock::render() holds count to 1..12 itself.
		$this->assertCount( 12, self::links( ListBlock::render( array( 'count' => 50 ) ) ), 'direct: over 12 is 12' );
		$this->assertCount( 1, self::links( ListBlock::render( array( 'count' => 0 ) ) ), 'direct: under 1 is 1' );
		$this->assertCount( 1, self::links( ListBlock::render( array( 'count' => -5 ) ) ) );
		$this->assertCount( 6, self::links( ListBlock::render( array( 'count' => '9' ) ) ), 'direct: not an integer is the default 6' );
	}

	public function test_each_text_attribute_renders_at_its_limit_and_nothing_over_it(): void {
		$this->make( array() );
		$where = array(
			'kicker'  => '//p[@class="aiwm-cs-kicker"]',
			'heading' => '//h2[not(@class)]',
			'intro'   => '//p[@class="aiwm-cs-intro"]',
			'banner'  => '//p[@class="aiwm-cs-banner"]',
		);
		foreach ( ListBlock::LIMITS as $key => $limit ) {
			$at   = str_repeat( 'é', $limit ); // Code points, not bytes: é is two bytes.
			$over = $at . 'é';
			$this->assertSame( $at, self::element( $this->render( array( $key => $at ) ), $where[ $key ] )['#text'] ?? null, "$key at $limit renders" );
			$this->assertSame( array(), self::element( $this->render( array( $key => $over ) ), $where[ $key ] ), "$key over $limit renders nothing" );
		}
	}

	public function test_the_kicker_fills_location_with_its_display_name(): void {
		$this->make( array( 'location' => 'Reno' ) );
		$term      = static fn( int $id ) => wp_get_object_terms( $id, 'aiwm_location' )[0];
		$smith     = $term( $this->make( array( 'location' => 'Smith Park' ) ) );
		wp_update_term( $smith->term_id, 'aiwm_location', array( 'name' => 'Smith & "Sons" < Park' ) );
		$hostile = Block::decode( get_term( $smith->term_id )->name );
		$long      = str_repeat( 'é', 60 );
		$long_slug = $term( $this->make( array( 'location' => $long ) ) )->slug;

		// kicker, location slug, the kicker's text ('' for no kicker at all).
		$rows = array(
			array( 'Real Jobs in {location}', 'reno', 'Real Jobs in Reno' ),
			array( 'Real Jobs in {location}', '', 'Real Jobs' ),
			array( 'Jobs near {location}', '', 'Jobs' ),
			array( '{location}: real jobs', 'reno', 'Reno: real jobs' ),
			array( '{location}: real jobs', '', 'real jobs' ),
			array( '{location}', '', '' ),
			array( 'Real jobs', 'reno', 'Real jobs' ),
			array( 'Real Jobs in {location}', $smith->slug, 'Real Jobs in ' . $hostile ),
			array( 'Real Jobs in {location}', $long_slug, 'Real Jobs in ' . $long ),
			array( str_repeat( 'x', 75 ) . ' {location}', 'reno', str_repeat( 'x', 75 ) . ' Reno' ),
			array( str_repeat( 'x', 76 ) . ' {location}', 'reno', '' ),
		);
		$bad = array();
		foreach ( $rows as $i => [ $kicker, $location, $text ] ) {
			$html = $this->render(
				array(
					'kicker'   => $kicker,
					'location' => $location,
				)
			);
			$doc  = new DOMDocument();
			if ( ! $doc->loadXML( '<root>' . $html . '</root>' ) ) {
				$bad[] = "$i: not balanced";
				continue;
			}
			$node = ( new DOMXPath( $doc ) )->query( '//p[@class="aiwm-cs-kicker"]' )->item( 0 );
			$got  = null === $node ? '' : $node->textContent;
			if ( $got !== $text || ( null !== $node && 0 !== $node->getElementsByTagName( '*' )->length ) ) {
				$bad[] = "$i: \"$kicker\" with \"$location\" gave \"$got\", not \"$text\"";
			}
			if ( str_contains( $html, '{location}' ) ) {
				$bad[] = "$i: the raw token shows";
			}
		}
		$this->assertSame( array(), $bad );
		$this->assertSame( 'Smith & "Sons" < Park', $hostile, 'the term name holds & " and <, which the row above shows as text' );
	}

	public function test_drafts_private_password_and_blockless_posts_never_show(): void {
		$public = $this->make( array(), array( 'post_title' => 'The public job' ) );
		$hidden = array(
			'draft'     => $this->make( array(), array( 'post_status' => 'draft' ) ),
			'pending'   => $this->make( array(), array( 'post_status' => 'pending' ) ),
			'private'   => $this->make( array(), array( 'post_status' => 'private' ) ),
			'future'    => $this->make(
				array(),
				array(
					'post_status' => 'future',
					'post_date'   => '2036-01-01 09:00:00',
				)
			),
			'password'  => $this->make( array(), array( 'post_password' => 'a-password' ) ),
			'blockless' => self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>A homeowner wrote in.</p><!-- /wp:paragraph -->' ) ),
			'page'      => $this->make( array(), array( 'post_type' => 'page' ) ),
		);

		$this->assertSame( self::permalinks( array( $public ) ), self::links( $this->render() ), 'even for an administrator' );

		// The content-match query also asks for published, password-free posts. Widen it to every status, password and
		// type, with no content match, so the list shows only what is_case_study() itself lets through.
		remove_filter( 'posts_where', array( Related::class, 'where' ) );
		add_action(
			'pre_get_posts',
			static function ( WP_Query $query ) {
				if ( $query->get( Related::QUERY_VAR ) ) {
					$query->set( 'post_type', 'any' );
					$query->set( 'post_status', 'any' );
					$query->set( 'has_password', null );
				}
			}
		);
		wp_cache_set_last_changed( 'posts' );
		$this->assertSame( self::permalinks( array( $public ) ), self::links( $this->render() ), 'is_case_study() keeps them out on its own' );

		foreach ( $hidden as $why => $id ) {
			$this->assertFalse( Related::is_case_study( get_post( $id ) ), $why );
		}
	}

	public function test_a_post_the_filter_hides_never_shows(): void {
		$shown  = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		$locked = $this->make( array(), array( 'post_date' => '2026-02-01 09:00:00' ) );
		add_filter(
			Related::PUBLIC_FILTER,
			static fn( bool $is_public, WP_Post $post ) => $post->ID === $locked ? false : $is_public,
			10,
			2
		);

		$this->assertSame( self::permalinks( array( $shown ) ), self::links( $this->render() ) );
		$this->assertTrue( Related::is_case_study( get_post( $locked ) ), 'a case study the filter alone hides' );

		// A location-filtered, oldest-first list still returns `count` posts, walking past the one the filter hides.
		$north = array(
			$this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-03-01 09:00:00' ) ),
			$this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-04-01 09:00:00' ) ),
			$this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-05-01 09:00:00' ) ),
		);
		$this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-02-15 09:00:00' ) );
		add_filter(
			Related::PUBLIC_FILTER,
			static fn( bool $is_public, WP_Post $post ) => $post->ID === $north[0] ? false : $is_public,
			10,
			2
		);

		$html = $this->render(
			array(
				'location'    => 'northside',
				'newestFirst' => false,
				'count'       => 2,
			)
		);
		$this->assertCount( 2, self::links( $html ) );
		$this->assertStringNotContainsString( esc_url( get_permalink( $north[0] ) ), $html );
		$this->assertStringNotContainsString( esc_url( get_permalink( $locked ) ), $html );
	}

	public function test_a_list_past_the_cap_shows_the_empty_state(): void {
		$hidden = array();
		for ( $i = 0; $i < Related::WALK_CAP; $i++ ) {
			$hidden[] = $this->make( array(), array( 'post_date' => gmdate( 'Y-m-d H:i:s', strtotime( '2026-06-01 09:00:00' ) + $i * 60 ) ) );
		}
		$this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );
		add_filter(
			Related::PUBLIC_FILTER,
			static fn( bool $is_public, WP_Post $post ) => in_array( $post->ID, $hidden, true ) ? false : $is_public,
			10,
			2
		);

		$this->assertSame( '', trim( $this->render() ), 'the cap is spent on hidden posts, so visitors get nothing' );

		// The editor's text for an empty render lives in editor.js (ServerSideRender's empty placeholder).
		$editor = file_get_contents( dirname( __DIR__, 2 ) . '/blocks/case-study-list/editor.js' );
		$this->assertStringContainsString( 'EmptyResponsePlaceholder', $editor );
		$this->assertStringContainsString( "'No published case studies match these settings.'", $editor );
	}

	public function test_each_card_cover_is_a_link_and_nothing_loads_from_youtube(): void {
		$this->make( array() );
		$this->make( array() );
		$with = $this->render();
		$html = self::without_schema( $with );

		$this->assertCount( 2, self::video_objects( $with ), 'YouTube is named in the VideoObjects too, which load nothing' );
		$this->assertSame( 2, substr_count( $html, '<a class="aiwm-cs-play" href="https://www.youtube.com/watch?v=AbCdEfGhIjK">' ) );
		$this->assertStringNotContainsStringIgnoringCase( 'iframe', $html );
		$this->assertStringNotContainsString( 'ytimg', $html );
		$this->assertStringNotContainsString( 'youtube-nocookie', $html );
		$this->assertSame( 2, substr_count( $html, 'youtube' ), 'only the cover links name YouTube' );
	}

	public function test_each_card_title_links_to_its_post(): void {
		$quote = $this->make( array(), array( 'post_title' => 'A homeowner\'s door "stuck" -- fixed' ) );
		$plain = $this->make( array(), array( 'post_title' => 'A noisy opener' ) );
		$html  = $this->render();

		foreach ( array( $quote, $plain ) as $id ) {
			$this->assertStringContainsString(
				'<h3 class="aiwm-cs-card-title"><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( Block::display_title( $id ) ) . '</a></h3>',
				$html
			);
		}
		$this->assertStringContainsString( '’', Block::display_title( $quote ), 'the title as the theme shows it' );
	}

	public function test_parts_are_shortened_to_140_with_an_ellipsis(): void {
		$long = trim( str_repeat( 'A spring snapped. ', 20 ) );
		$this->make(
			array(
				'problem' => $long,
				'work'    => 'The technician adjusted the door.',
			)
		);
		$html = $this->render();
		preg_match_all( '#<dt>(.*?)</dt>#', $html, $dt );
		$this->assertSame( array( 'Problem', 'Solution' ), $dt[1], 'each part under its heading; an empty part has none' );
		preg_match_all( '#<dd>(.*?)</dd>#', $html, $dd );
		$texts = array_map( static fn( string $t ) => html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $dd[1] );

		$this->assertCount( 2, $texts );
		$this->assertStringEndsWith( '…', $texts[0] );
		$kept = mb_substr( $texts[0], 0, -1, 'UTF-8' );
		$this->assertLessThanOrEqual( 140, mb_strlen( $kept, 'UTF-8' ) );
		$this->assertGreaterThan( 120, mb_strlen( $kept, 'UTF-8' ), 'cut at the last space in reach, not earlier' );
		$this->assertStringStartsWith( $kept . ' ', $long, 'cut at a space' );
		$this->assertSame( 'The technician adjusted the door.', $texts[1], 'short text stays whole, no ellipsis' );

		$exact = str_repeat( 'é', 140 );
		$this->assertSame( $exact, Cards::shorten( $exact ), 'exactly 140 is not cut' );
		$this->assertSame( $exact . '…', Cards::shorten( $exact . 'é' ), 'no space in reach: cut at 140' );
		$this->assertSame( 'Smith & Sons', Cards::shorten( 'Smith &amp;amp; Sons' ), 'decoded' );
		$this->assertSame( 'abc…', Cards::shorten( 'abc def', 3 ), 'a space just past the limit still counts' );
	}

	public function test_hostile_text_attributes_render_as_text(): void {
		$this->make( array() );
		$values = array(
			'<script>alert(1)</script>'    => '<script>alert(1)</script>',
			'<img src=x onerror=alert(1)>' => '<img src=x onerror=alert(1)>',
			'Smith &amp;amp; Sons'         => 'Smith & Sons',
		);
		$where  = array(
			'kicker'  => '//p[@class="aiwm-cs-kicker"]',
			'heading' => '//h2',
			'intro'   => '//p[@class="aiwm-cs-intro"]',
			'banner'  => '//p[@class="aiwm-cs-banner"]',
		);
		foreach ( $values as $value => $text ) {
			foreach ( $where as $key => $path ) {
				$html = $this->render( array( $key => $value ) );
				$doc  = new DOMDocument();
				// As XML, so a tag left open or closed out of turn fails to parse.
				$this->assertTrue( $doc->loadXML( '<root>' . $html . '</root>' ), "$key: $value balanced" );
				$this->assertSame( 0, ( new DOMXPath( $doc ) )->query( '//script[not(@type="application/ld+json")]' )->length, "$key: $value" );
				$this->assertSame( 0, $doc->getElementsByTagName( 'img' )->length, "$key: $value" );
				$node = ( new DOMXPath( $doc ) )->query( $path )->item( 0 );
				$this->assertNotNull( $node, "$key: $value" );
				$this->assertSame( $text, $node->textContent, "$key: $value" );
			}
		}
		$html = $this->render( array( 'kicker' => 'Smith &amp;amp; Sons' ) );
		$this->assertStringContainsString( '<p class="aiwm-cs-kicker">Smith &amp; Sons</p>', $html, '& escaped once' );
	}

	public function test_more_than_one_card_is_a_labelled_focusable_region_and_enqueues_the_scroller(): void {
		$this->make( array() );
		$this->make( array() );
		$html = $this->render();

		// Attributes are read from the DOM, not matched in order: newer WordPress sorts them when it sanitizes.
		$region = self::element( $html, '//div[contains(concat(" ", @class, " "), " aiwm-cs-scroller ")]' );
		$this->assertSame( 'aiwm-cs-scroller aiwm-cs-scroller--row', $region['class'] ?? null );
		$this->assertSame( 'region', $region['role'] ?? null );
		$this->assertSame( '0', $region['tabindex'] ?? null );
		$heading = self::element( $html, '//h2[@id="' . ( $region['aria-labelledby'] ?? '' ) . '"]' );
		$this->assertSame( 'screen-reader-text', $heading['class'] ?? null, 'no heading typed: the region is still named, for screen readers only' );
		$this->assertSame( 'Case studies', $heading['#text'] ?? null );
		$typed   = $this->render( array( 'heading' => 'Our jobs' ) );
		$labeled = self::element( $typed, '//div[contains(concat(" ", @class, " "), " aiwm-cs-scroller ")]' );
		$shown   = self::element( $typed, '//h2[@id="' . ( $labeled['aria-labelledby'] ?? '' ) . '"]' );
		$this->assertSame( 'Our jobs', $shown['#text'] ?? null, 'a typed heading shows' );
		$this->assertArrayNotHasKey( 'class', $shown );
		$this->assertStringContainsString( '<p class="aiwm-cs-kicker">Real jobs</p>', $html );
		$this->assertTrue( wp_script_is( Cards::SCROLLER, 'enqueued' ) );
	}

	public function test_the_cards_layout_shows_at_most_three_in_a_stack_and_loads_its_script(): void {
		$made = array();
		for ( $month = 1; $month <= 5; $month++ ) {
			$made[] = $this->make( array(), array( 'post_date' => sprintf( '2026-%02d-01 09:00:00', $month ) ) );
		}
		$newest = self::permalinks( array( $made[4], $made[3], $made[2] ) );

		// Whatever the count asks for, the cards layout shows at most three, newest first.
		$rows = array(
			'the default count (6)' => array( array(), 3 ),
			'count 12'              => array( array( 'count' => 12 ), 3 ),
			'count 3'               => array( array( 'count' => 3 ), 3 ),
			'count 2'               => array( array( 'count' => 2 ), 2 ),
			'count 1'               => array( array( 'count' => 1 ), 1 ),
		);
		$bad = array();
		foreach ( $rows as $name => [ $attrs, $want ] ) {
			wp_dequeue_script( Cards::STACK );
			$html = $this->render( $attrs + array( 'layout' => 'cards' ) );
			$got  = self::links( $html );
			if ( array_slice( $newest, 0, $want ) !== $got ) {
				$bad[] = "$name: " . wp_json_encode( $got );
			}
			$doc = new DOMDocument();
			$doc->loadXML( '<root>' . self::without_schema( $html ) . '</root>' );
			if ( ( new DOMXPath( $doc ) )->query( '//ul[@class="aiwm-cs-items aiwm-cs-stack"]/li/article' )->length !== $want ) {
				$bad[] = "$name: not $want cards in one stack list";
			}
			if ( wp_script_is( Cards::STACK, 'enqueued' ) !== ( $want > 1 ) ) {
				$bad[] = "$name: the stack script is " . ( $want > 1 ? 'missing' : 'loaded for one card' );
			}
		}
		$this->assertSame( array(), $bad );

		$html = $this->render( array( 'layout' => 'cards' ) );
		$this->assertStringContainsString( 'class="wp-block-ai-with-me-case-studies-case-study-list aiwm-cs-list aiwm-cs-list--cards alignwide"', $html );
		$this->assertStringNotContainsString( '<details', $html, 'no "More jobs": three cards always show' );
		$this->assertStringNotContainsString( 'aiwm-cs-scroller', $html );
		$this->assertStringNotContainsString( 'role="region"', $html );
		$this->assertStringNotContainsString( 'is-open', $html, 'the script opens the first card, so with no script every card shows whole' );
		$this->assertFalse( wp_script_is( Cards::SCROLLER, 'enqueued' ), 'no scroller script for the stack' );

		// The script plays the open card's video in place, so it needs the click-to-load script even with no single video
		// block on the page.
		$deps = wp_scripts()->registered[ Cards::STACK ]->deps ?? array();
		$this->assertContains( 'ai-with-me-case-studies-video-case-study-view-script', $deps );
		$this->assertArrayHasKey( 'ai-with-me-case-studies-video-case-study-view-script', wp_scripts()->registered );
		$this->assertSame(
			( require dirname( __DIR__, 2 ) . '/assets/stack.asset.php' )['version'] . '.' . filemtime( dirname( __DIR__, 2 ) . '/assets/stack.js' ),
			wp_scripts()->registered[ Cards::STACK ]->ver,
			'each build of the script has its own address, past a CDN that keeps ?ver= URLs'
		);
		$this->assertSame(
			'0.5.0.' . filemtime( dirname( __DIR__, 2 ) . '/blocks/case-study-list/style.css' ),
			wp_styles()->query( generate_block_asset_handle( ListBlock::NAME, 'style' ), 'registered' )->ver,
			'and so has each build of the stylesheet'
		);

		// "row", no layout at all, or a value the block doesn't know: today's sideways row, byte for byte, up to its count.
		$row = static fn( string $html ) => preg_replace( '/aiwm-cs-list-\d+/', 'aiwm-cs-list-N', self::without_schema( $html ) );
		$was = $row( $this->render() );
		$this->assertStringContainsString( 'aiwm-cs-scroller aiwm-cs-scroller--row', $was );
		$this->assertCount( 5, self::links( $was ), 'the row is not capped at three' );
		foreach ( array( 'row', 'grid', '' ) as $layout ) {
			$this->assertSame( $was, $row( $this->render( array( 'layout' => $layout ) ) ), "layout \"$layout\" is the row" );
			$this->assertSame( $row( ListBlock::render( array() ) ), $row( ListBlock::render( array( 'layout' => $layout ) ) ), "direct: layout \"$layout\" is the row" );
		}
	}

	public function test_the_stack_stylesheet_opens_one_card_wide_and_the_rest_as_narrow_columns(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/case-study-list/style.css' );
		// With no script: every card shows whole, one column, two across from 900px of list.
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-list--cards \.aiwm-cs-stack \{\s*display: grid;\s*grid-template-columns: minmax\(0, 1fr\);/', $css );
		$this->assertMatchesRegularExpression( '/@container aiwm-cs-stack \(min-width: 900px\) \{\s*\.aiwm-cs-list--cards \.aiwm-cs-stack:not\(\.aiwm-cs-stack--live\) \{\s*grid-template-columns: repeat\(2, minmax\(0, 1fr\)\);/', $css );
		// With it, by the list's own width (a theme with a sidebar leaves it narrow on a wide screen).
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-list--cards \{\s*container: aiwm-cs-stack \/ inline-size;/', $css );
		$this->assertStringNotContainsString( 'order: -1', $css, 'in a stack the cards keep their order and open in place' );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-stack--live > li:not\(\.is-open\) \.aiwm-cs-parts \{\s*display: none;/', $css );
		// From 640px of list (stack.js sets the row class): one row of one height, the open card wide, the others narrow columns.
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-list--cards \.aiwm-cs-stack--row \{[^}]*display: flex;[^}]*min-height: var\(--aiwm-cs-row-height, auto\);/', $css );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-list--cards \.aiwm-cs-stack--row > li \{\s*flex: 0 0 var\(--aiwm-cs-narrow\);/', $css );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-list--cards \.aiwm-cs-stack--row > li\.is-open \{\s*flex-basis: calc\(100% - var\(--aiwm-cs-others, 2\)/', $css );
		$this->assertDoesNotMatchRegularExpression( '/grid-column: 2|grid-row: 1 \/ span 3/', $css, "0.3.0's stacked column on the right is gone" );
		$this->assertStringNotContainsString( 'aiwm-cs-more', $css, 'the "More jobs" rules are gone with it' );
		$this->assertDoesNotMatchRegularExpression( '/@media \(min-width: (640|1024)px\)/', $css, 'the cards layout follows the list, not the screen' );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-list--cards \.aiwm-cs-card-title \{\s*font-size: min\(var\(--wp--preset--font-size--large, 1\.5rem\), 1\.5rem\);/', $css, 'a card title never outgrows the heading' );
	}

	public function test_each_card_has_one_video_object_and_a_post_never_has_two(): void {
		$made = array();
		for ( $month = 1; $month <= 3; $month++ ) {
			$made[] = $this->make( array(), array( 'post_date' => sprintf( '2026-%02d-01 09:00:00', $month ) ) );
		}
		$made[] = $this->make( array( 'video' => array( 'url' => 'https://evil.example/clip.mp4' ) ), array( 'post_date' => '2026-04-01 09:00:00' ) );
		$names  = array_map( array( Block::class, 'display_title' ), array( $made[2], $made[1], $made[0] ) );

		foreach ( array( 'row', 'cards' ) as $layout ) {
			VideoSchema::reset();
			$html    = $this->render( array( 'layout' => $layout ) );
			$objects = self::video_objects( $html );
			$this->assertSame( $names, array_column( $objects, 'name' ), "$layout: one per card, in order; the video that fails the rules has no card and none" );
			$this->assertSame( array( 'VideoObject' ), array_values( array_unique( array_column( $objects, '@type' ) ) ) );
			$this->assertSame( array(), self::video_objects( $this->render( array( 'layout' => $layout ) ) ), "$layout: a second list in the same request prints none again" );
		}

		// The post's own block and a list on its page: one VideoObject each.
		VideoSchema::reset();
		$this->go_to( get_permalink( $made[2] ) );
		$GLOBALS['post'] = get_post( $made[2] );
		$list            = serialize_block(
			array(
				'blockName'    => ListBlock::NAME,
				'attrs'        => array( 'layout' => 'cards' ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
		$html            = apply_filters( 'the_content', get_post( $made[2] )->post_content . "\n\n" . $list );
		unset( $GLOBALS['post'] );
		wp_dequeue_script( Block::SWAP );
		$this->assertStringContainsString( 'aiwm-cs-single', $html );
		$this->assertSame( $names, array_column( self::video_objects( $html ), 'name' ), 'the single view prints its post, and the list skips it' );
	}

	public function test_review_notes_print_only_where_the_site_turns_them_on(): void {
		$this->make( array() );
		$page = '<!-- wp:paragraph {"className":"aiwm-cs-review-note"} --><p class="aiwm-cs-review-note">Review note: framed for the reviewer.</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph {"className":"is-style-x aiwm-cs-review-note"} --><p class="is-style-x aiwm-cs-review-note">Second note.</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph {"className":"aiwm-cs-review-notes"} --><p class="aiwm-cs-review-notes">A look-alike class.</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>Plain words.</p><!-- /wp:paragraph -->'
			. '<!-- wp:' . ListBlock::NAME . ' {"layout":"cards"} /-->';
		$on  = static fn() => true;
		$bad = array();
		$this->assertFalse( defined( 'AIWM_CS_REVIEW_NOTES' ), 'the test site has not turned notes on' );
		foreach ( array( 'default' => null, 'filter on' => $on ) as $name => $filter ) {
			if ( $filter ) {
				add_filter( 'ai_with_me_case_studies_review_notes', $filter );
			}
			$html = do_blocks( $page );
			remove_filter( 'ai_with_me_case_studies_review_notes', $on );
			$want = array(
				'Review note: framed for the reviewer.' => (bool) $filter,
				'Second note.'                          => (bool) $filter,
				'A look-alike class.'                   => true,
				'Plain words.'                          => true,
				'class="aiwm-cs-card"'                  => true,
			);
			foreach ( $want as $text => $shown ) {
				if ( str_contains( $html, $text ) !== $shown ) {
					$bad[] = "$name: \"$text\" " . ( $shown ? 'missing' : 'printed' );
				}
			}
		}
		$this->assertSame( array(), $bad );
	}

	public function test_one_card_has_no_region_and_no_script(): void {
		$this->make( array() );
		$html = $this->render();

		$this->assertSame( 1, substr_count( $html, 'class="aiwm-cs-card"' ) );
		$this->assertStringNotContainsString( 'role="region"', $html );
		$this->assertStringNotContainsString( 'tabindex', $html );
		$this->assertFalse( wp_script_is( Cards::SCROLLER, 'enqueued' ) );
	}

	public function test_the_render_file_keeps_tabindex_role_and_aria(): void {
		$this->make( array() );
		$this->make( array() );
		$html = $this->render();

		$region = self::element( $html, '//div[contains(concat(" ", @class, " "), " aiwm-cs-scroller ")]' );
		$this->assertSame( array( 'region', '0' ), array( $region['role'] ?? null, $region['tabindex'] ?? null ) );
		$this->assertMatchesRegularExpression( '#^aiwm-cs-list-\d+$#', $region['aria-labelledby'] ?? '' );
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->get_registered( ListBlock::NAME )->is_dynamic() );
	}

	public function test_the_list_renders_wide_and_each_card_measures_its_own_width(): void {
		$this->make( array() );
		$this->make( array() );
		$html = $this->render();

		$this->assertStringContainsString( 'class="wp-block-ai-with-me-case-studies-case-study-list aiwm-cs-list alignwide"', $html );
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/case-study-list/style.css' );
		$this->assertStringContainsString( 'container-type: inline-size', $css, 'each item is a container' );
		$this->assertMatchesRegularExpression( '/@container \(min-width: 520px\)\s*\{\s*\.aiwm-cs-card\s*\{\s*grid-template-columns: minmax\(0, 200px\) minmax\(0, 1fr\);/', $css, 'the cover sits beside the text only in a wide card' );
		$this->assertDoesNotMatchRegularExpression( '/@media \(max-width: 639px\)/', $css, 'no viewport rule decides the card' );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-card \{[^}]*align-content: start;/', $css, 'a tall card keeps its parts at the top, so town labels line up' );
		$row = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/scroller.css' );
		$this->assertMatchesRegularExpression( '/@media \(max-width: 767px\) \{\s*\.aiwm-cs-scroller--row\.aiwm-cs-scroller--more:not\(:focus-within\) \{\s*mask-image: linear-gradient\(to right,/', $row, "the list's row fades only below 768px, where a card is cut, and never with focus inside" );
		$this->assertSame( 1, preg_match_all( '/\.aiwm-cs-scroller--row[^{]*\{\s*mask-image/', $row ), 'from 768px the two-up row, whose second card ends on the edge, has no fade' );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-scroller--column\.aiwm-cs-scroller--more:not\(:focus-within\) \{\s*mask-image: linear-gradient\(to right,/', $row, "Related's row fades at the cut edge, never with focus inside" );
		$this->assertStringNotContainsString( ':not(:focus-visible)', $row, 'a focused card link inside the row is never masked' );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-scroller \{[^}]*padding: 6px;\s*margin: -6px;\s*scroll-padding: 6px;/', $row, "the row has room for a focused card's ring, and the cards and snap points stay put" );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-scroller > \.aiwm-cs-items::after \{\s*content: "";\s*flex: 0 0 6px;\s*margin-inline-start: calc\(-1 \* var\(--aiwm-cs-gap\)\);/', $row, "a sideways row ends with a 6px spacer, as its end padding doesn't scroll, so the last card's ring shows" );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-scroller--column > \.aiwm-cs-items::after \{\s*display: none;/', $row, 'a column has no spacer: its end padding scrolls' );
		$single = (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/video-case-study/style.css' );
		$this->assertMatchesRegularExpression( '/\.aiwm-cs-single \.aiwm-cs-scroller--column > \.aiwm-cs-items::after \{\s*display: block;/', $single, "Related as a row gets the spacer back" );
		$this->assertMatchesRegularExpression( '/@container \(min-width: 900px\) \{.*\.aiwm-cs-single \.aiwm-cs-scroller--column > \.aiwm-cs-items::after \{\s*display: none;/s', $single, 'Related as a column has none' );
	}

	public function test_no_match_renders_nothing(): void {
		$this->assertSame( '', trim( $this->render() ), 'no case studies at all' );
		$this->make( array(), array( 'post_status' => 'draft' ) );
		$this->assertSame( '', trim( $this->render() ), 'only a draft' );
		$this->assertFalse( wp_script_is( Cards::SCROLLER, 'enqueued' ) );
	}

	/**
	 * The first element an XPath finds in rendered HTML, as its attributes plus '#text', or an empty array.
	 *
	 * @return array<string, string>
	 */
	private static function element( string $html, string $path ): array {
		$doc = new DOMDocument();
		if ( ! $doc->loadXML( '<root>' . $html . '</root>' ) ) {
			return array();
		}
		$node = ( new DOMXPath( $doc ) )->query( $path )->item( 0 );
		if ( ! $node instanceof DOMElement ) {
			return array();
		}
		$out = array( '#text' => $node->textContent );
		foreach ( $node->attributes as $attr ) {
			$out[ $attr->name ] = $attr->value;
		}
		return $out;
	}

	/** The list block with these attributes, rendered through its render file. */
	private function render( array $attrs = array() ): string {
		return do_blocks(
			serialize_block(
				array(
					'blockName'    => ListBlock::NAME,
					'attrs'        => $attrs,
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				)
			)
		);
	}

	/**
	 * Each card's title link, in order.
	 *
	 * @return string[]
	 */
	private static function links( string $html ): array {
		preg_match_all( '#<h3 class="aiwm-cs-card-title"><a href="([^"]*)">#', $html, $m );
		return $m[1];
	}

	/**
	 * The escaped permalink of each post, in order.
	 *
	 * @param int[] $ids Post ids.
	 * @return string[]
	 */
	private static function permalinks( array $ids ): array {
		return array_map( static fn( int $id ) => esc_url( get_permalink( $id ) ), $ids );
	}
}
