<?php
/**
 * The single view (direction B with a Related jobs column), rendered by the block itself from the_content(): only for
 * the queried post's own block, once per request; everywhere else the block is 0.1.0's layout, byte for byte
 * (tests/fixtures/render-010.json was captured from 0.1.0's Block::render()). Related items are real links, nothing
 * loads from YouTube, and the swap script loads only where Related is shown.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;
use AIWithMeCaseStudies\Cards;

class SingleViewTest extends WP_UnitTestCase {

	use Aiwm_Case_Studies_Case_Studies;

	private const SWAP = 'aiwm-cs-swap';

	/** 0.1.0's rendered headings and the ones the layout shows now. The saved fallback keeps the old words. */
	private const HEADINGS_NOW = array(
		'<h2>What happened</h2>'           => '<h2>Problem</h2>',
		'<h2>What the technician did</h2>' => '<h2>Solution</h2>',
		'<h2>Expert’s take</h2>'           => '<h2>Result</h2>',
	);

	public function set_up(): void {
		parent::set_up();
		Block::reset_single();
		wp_dequeue_script( self::SWAP );
		wp_dequeue_script( Cards::SCROLLER );
		wp_set_current_user( 0 );
	}

	public function test_a_single_post_renders_pane_and_related_from_the_content(): void {
		$here  = $this->make( array( 'problem' => 'A homeowner heard a bang.' ), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$older = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$other = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );

		$html = $this->in_theme( 'twentytwentyfive', fn() => $this->view( $here ) );

		$this->assertStringContainsString( 'class="aiwm-cs-single alignwide"', $html );
		$this->assertStringContainsString( 'data-aiwm-cs-id="' . $here . '"', $html );
		$this->assertStringContainsString( 'data-aiwm-cs-rest="' . esc_url( rest_url( 'ai-with-me-case-studies/v1/case-studies/' ) ) . '"', $html );
		$this->assertStringContainsString( 'tabindex="-1"', $html, 'kses keeps the single view focusable' );
		$this->assertStringContainsString( 'A homeowner heard a bang.', $html, 'the pane is 0.1.0 layout' );
		$this->assertLessThan( strpos( $html, '<aside' ), strpos( $html, 'aiwm-cs-row' ), 'the pane comes before Related' );
		$this->assertStringContainsString( '<aside class="aiwm-cs-related"><h2 id="aiwm-cs-related-' . $here . '">Related jobs</h2>', $html );
		$this->assertStringContainsString( 'data-aiwm-cs-id="' . $older . '"', $html );
		$this->assertStringContainsString( 'data-aiwm-cs-id="' . $other . '"', $html );
		$this->assertSame( 1, substr_count( $html, 'data-aiwm-cs-id="' . $here . '"' ), 'never itself in Related' );
		$this->assertLessThan( strpos( $html, 'data-aiwm-cs-id="' . $other . '"' ), strpos( $html, 'data-aiwm-cs-id="' . $older . '"' ), 'a shared location first is covered by RelatedTest; here newest first' );
		$this->assertTrue( wp_script_is( self::SWAP, 'enqueued' ), 'a block theme gets the in-place swap' );
		$this->assertTrue( wp_script_is( Cards::SCROLLER, 'enqueued' ), 'two related items make a scroll region' );
	}

	public function test_on_a_classic_theme_related_jobs_are_plain_links_and_no_swap_loads(): void {
		$here = $this->make( array( 'problem' => 'A homeowner heard a bang.' ) );
		$this->make( array() );
		$this->make( array() );

		$html = $this->in_theme( 'twentytwentyone', fn() => $this->view( $here ) );

		$this->assertStringContainsString( '<aside class="aiwm-cs-related">', $html, 'Related still shows' );
		$this->assertMatchesRegularExpression( '/<a (?=[^>]*class="aiwm-cs-related-item")(?=[^>]*href="http[^"]+")[^>]*>/', $html, 'as real links, in any attribute order (newer WordPress sorts them)' );
		$this->assertStringNotContainsString( 'data-aiwm-cs-rest', $html, 'a classic theme draws its own title, date and post links outside the block, so no swap: a click is a normal page load' );
		$this->assertTrue( wp_script_is( self::SWAP, 'enqueued' ), 'swap.js still gives the Related row its buttons' );
		$this->assertTrue( wp_script_is( Cards::SCROLLER, 'enqueued' ), 'the row still scrolls' );
	}

	public function test_off_the_single_post_it_matches_the_010_fixture(): void {
		$fixture = json_decode( (string) file_get_contents( __DIR__ . '/../fixtures/render-010.json' ), true );
		$this->assertGreaterThanOrEqual( 14, count( $fixture['cases'] ) );
		$clip   = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/job.mp4',
				'post_mime_type' => 'video/mp4',
				'post_type'      => 'attachment',
			)
		);
		$poster = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/job-cover.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_type'      => 'attachment',
			)
		);
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$upload = set_url_scheme( wp_get_upload_dir()['baseurl'], 'https' );
		$another = self::factory()->post->create( array( 'post_title' => 'A plain post' ) );
		$category = self::factory()->category->create();
		wp_set_post_categories( $another, array( $category ) );

		$contexts = array(
			'the home query'   => home_url( '/' ),
			'an archive'       => get_category_link( $category ),
			'another post'     => get_permalink( $another ),
		);
		foreach ( $fixture['cases'] as $case ) {
			$attrs = $case['attrs'];
			array_walk_recursive(
				$attrs,
				static function ( &$value ) use ( $clip, $poster, $upload ) {
					if ( '@clip' === $value ) {
						$value = $clip;
					} elseif ( '@poster' === $value ) {
						$value = $poster;
					} elseif ( is_string( $value ) ) {
						$value = str_replace( '@uploads', $upload, $value );
					}
				}
			);
			// The post whose own block this is, so only the queried-post check keeps it from single mode.
			$own = self::factory()->post->create(
				array(
					'post_status'  => 'publish',
					'post_content' => Block::content( $attrs ),
				)
			);
			foreach ( $contexts as $label => $url ) {
				Block::reset_single();
				$this->go_to( $url );
				wp_set_current_user( $case['logged_in'] ? $admin : 0 );
				$html = Block::render( $attrs, $own );
				$html = str_replace( array( $upload, set_url_scheme( $upload, 'http' ) ), '{UPLOADS}', $html );
				$html = preg_replace( '/wp-image-\d+/', 'wp-image-{ID}', (string) $html );
				// The fixture is 0.1.0's markup as captured; since then the rendered headings and the play link's label have changed.
				$now = self::HEADINGS_NOW + array( '>Play the video<' => '>Play the video: ' . get_post( $own )->post_title . '<' );
				$this->assertSame( strtr( $case['html'], $now ), $html, $case['name'] . ' on ' . $label );
			}
		}
	}

	public function test_two_blocks_give_one_single_view(): void {
		$here = $this->make( array() );
		$this->make( array(), array( 'post_title' => 'A second job' ) );
		$one  = get_post( $here )->post_content;

		$this->go_to( get_permalink( $here ) );
		$GLOBALS['post'] = get_post( $here );
		$html            = apply_filters( 'the_content', $one . "\n\n" . $one );

		$this->assertSame( 1, substr_count( $html, 'class="aiwm-cs-single alignwide"' ) );
		$this->assertSame( 1, substr_count( $html, '<aside class="aiwm-cs-related">' ) );
		$this->assertSame( 2, substr_count( $html, 'aiwm-cs-row' ), 'the second block is 0.1.0 layout' );
	}

	public function test_a_page_holding_the_block_is_not_single_mode(): void {
		$this->make( array() );
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:' . Block::NAME . ' {"video":{"url":"https://youtu.be/AbCdEfGhIjK"},"problem":"A homeowner called."} /-->',
			)
		);

		$html = $this->view( $page );

		$this->assertStringNotContainsString( 'aiwm-cs-single', $html, 'only a post gets the single view' );
		$this->assertStringContainsString( 'aiwm-cs-row', $html, 'the 0.1.0 layout' );
	}

	public function test_a_block_unlike_the_posts_own_is_not_single_mode(): void {
		$here = $this->make( array( 'problem' => 'A homeowner heard a bang.' ) );
		$this->make( array() );

		$this->go_to( get_permalink( $here ) );
		$GLOBALS['post'] = get_post( $here );
		$html            = apply_filters( 'the_content', '<!-- wp:' . Block::NAME . ' {"video":{"url":"https://youtu.be/AbCdEfGhIjK"},"problem":"Some other job."} /-->' );

		$this->assertStringNotContainsString( 'aiwm-cs-single', $html, 'a block that is not the post\'s own first block' );
		$this->assertStringContainsString( 'Some other job.', $html );
	}

	public function test_a_wrongly_typed_or_metadata_attribute_still_renders_single(): void {
		$here = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:' . Block::NAME . ' {"video":{"url":"https://youtu.be/AbCdEfGhIjK"},"problem":"A homeowner called.","poster":"not-a-number","location":7,"metadata":{"name":"Job"}} /-->',
			)
		);
		$this->make( array() );

		$html = $this->view( $here );

		$this->assertStringContainsString( 'class="aiwm-cs-single alignwide"', $html );
		$this->assertStringContainsString( 'A homeowner called.', $html );
	}

	public function test_a_query_loop_of_the_same_post_gives_one_single_view(): void {
		$here = $this->make( array( 'problem' => 'A homeowner heard a bang.' ), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$this->make( array(), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$loop = '<!-- wp:query {"query":{"perPage":1,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-content /--><!-- /wp:post-template --></div><!-- /wp:query -->';

		$this->go_to( get_permalink( $here ) );
		$GLOBALS['post'] = get_post( $here );
		$main            = apply_filters( 'the_content', get_post( $here )->post_content );
		$looped          = do_blocks( $loop );
		$GLOBALS['post'] = get_post( $here );

		$this->assertSame( 2, substr_count( self::without_schema( $main . $looped ), 'A homeowner heard a bang.' ), 'the loop shows the same post' );
		$this->assertCount( 1, self::video_objects( $main . $looped ), 'one VideoObject for the post, however often it shows' );
		$this->assertSame( 1, substr_count( $main . $looped, 'class="aiwm-cs-single alignwide"' ) );
	}

	public function test_a_synced_pattern_block_is_not_single_mode(): void {
		$pattern = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => Block::content(
					array(
						'video'   => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
						'problem' => 'A homeowner heard a bang.',
					)
				),
			)
		);
		$here    = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:block {"ref":' . $pattern . '} /-->',
			)
		);

		$html = $this->view( $here );

		$this->assertStringContainsString( 'A homeowner heard a bang.', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-single', $html );
		$this->assertStringContainsString( 'aiwm-cs-row', $html );
	}

	public function test_related_items_are_real_links_with_js_off(): void {
		$here  = $this->make( array(), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$older = $this->make( array( 'location' => 'Northside' ), array( 'post_date' => '2026-02-01 09:00:00' ) );
		$other = $this->make( array(), array( 'post_date' => '2026-01-01 09:00:00' ) );

		$html = $this->view( $here );
		$aside = substr( $html, (int) strpos( $html, '<aside' ) );

		preg_match_all( '#<a [^>]*href="([^"]*)"#', $aside, $links );
		$this->assertSame( array( get_permalink( $older ), get_permalink( $other ) ), $links[1] );
		$this->assertStringNotContainsString( 'href="#"', $html );
		$this->assertStringNotContainsString( '<button', $html );
		$this->assertStringContainsString( 'Northside', $aside );
	}

	public function test_no_related_and_no_script_when_it_is_the_only_case_study(): void {
		$here = $this->make( array( 'problem' => 'A homeowner heard a bang.' ) );

		$html = $this->view( $here );

		$this->assertStringContainsString( 'class="aiwm-cs-single alignwide"', $html );
		$this->assertStringContainsString( 'A homeowner heard a bang.', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-related', $html );
		$this->assertStringNotContainsString( '<aside', $html );
		$this->assertFalse( wp_script_is( self::SWAP, 'enqueued' ) );
		$this->assertFalse( wp_script_is( Cards::SCROLLER, 'enqueued' ) );
	}

	public function test_an_archive_enqueues_no_new_script(): void {
		$one = $this->make( array() );
		$this->make( array() );
		$this->go_to( home_url( '/' ) );
		$GLOBALS['post'] = get_post( $one );

		$html = apply_filters( 'the_content', get_post( $one )->post_content );

		$this->assertStringContainsString( 'aiwm-cs-row', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-single', $html );
		$this->assertFalse( wp_script_is( self::SWAP, 'enqueued' ) );
		$this->assertFalse( wp_script_is( Cards::SCROLLER, 'enqueued' ) );
		$this->assertTrue( wp_script_is( self::SWAP, 'registered' ), 'registered, so a single view can enqueue it' );
		$this->assertSame( array( Cards::SCROLLER ), wp_scripts()->registered[ self::SWAP ]->deps );
	}

	public function test_each_play_link_names_its_case_study(): void {
		$here  = $this->make( array(), array( 'post_title' => "Why won't my door <em>close</em> & lock?" ) );
		$there = $this->make( array(), array( 'post_title' => 'A loud bang' ) );
		$attrs = array( 'video' => array( 'url' => 'https://www.youtube.com/watch?v=AbCdEfGhIjK' ) );

		$this->assertStringContainsString( '<span class="screen-reader-text">Play the video: Why won’t my door close &amp; lock?</span></a>', Block::lead( $attrs, $here ) );
		$this->assertStringContainsString( '>Play the video: A loud bang</span></a>', Block::lead( $attrs, $there ) );

		// The form's preview knows no post, so it must not borrow the title of whichever post is current.
		$this->go_to( get_permalink( $there ) );
		the_post();
		$this->assertStringContainsString( '>Play the video</span></a>', Block::lead( $attrs ) );
		$this->assertStringNotContainsString( 'loud bang', Block::content( $attrs ), 'the saved content has no label' );
	}

	public function test_the_title_is_the_displayed_one(): void {
		$here = $this->make( array(), array( 'post_title' => "Spring's broken -- again..." ) );

		$html = $this->view( $here );

		$this->assertSame( 'Spring’s broken — again…', Block::display_title( $here ) );
		$this->assertStringContainsString( 'data-aiwm-cs-title="Spring’s broken — again…"', $html );
		$this->assertStringContainsString( 'aria-label="Spring’s broken — again…"', $html );
	}

	public function test_the_single_view_has_no_youtube_request(): void {
		$poster = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/cover.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_type'      => 'attachment',
			)
		);
		$here   = $this->make( array( 'poster' => $poster ), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$this->make( array( 'poster' => $poster ), array( 'post_date' => '2026-02-01 09:00:00' ) );

		$with  = $this->view( $here );
		$html  = self::without_schema( $with );
		$aside = substr( $html, (int) strpos( $html, '<aside' ) );
		$this->assertCount( 1, self::video_objects( $with ), 'its VideoObject names YouTube too, and loads nothing' );

		$this->assertStringContainsString( 'cover.jpg', $aside, 'Related shows the poster' );
		$this->assertStringNotContainsStringIgnoringCase( 'iframe', $html );
		$this->assertStringNotContainsString( 'ytimg', $html );
		$this->assertStringNotContainsString( 'youtube-nocookie', $html );
		$this->assertStringNotContainsString( 'youtube', $aside, 'Related never names YouTube' );
		$this->assertSame( 1, substr_count( $html, 'youtube' ), 'only the pane cover link names YouTube' );
	}

	public function test_single_html_is_the_one_sanitised_string(): void {
		$here = $this->make( array() );
		$this->make( array() );
		$this->go_to( get_permalink( $here ) );

		$raw  = Block::single( Block::attrs_of( get_post( $here ) ), $here );
		$this->assertSame( wp_kses( $raw, Cards::allowed_html() ), Block::single_html( Block::attrs_of( get_post( $here ) ), $here ) );
		$this->assertStringContainsString( 'tabindex="-1"', Block::single_html( Block::attrs_of( get_post( $here ) ), $here ) );
	}

	/** The queried post's content as a visitor to its own page sees it: go_to, then the_content, no template. */
	private function view( int $id ): string {
		$this->go_to( get_permalink( $id ) );
		$GLOBALS['post'] = get_post( $id );
		return apply_filters( 'the_content', get_post( $id )->post_content );
	}
}
