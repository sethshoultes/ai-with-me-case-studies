<?php
/**
 * The block: the content a tool writes stays one block whatever its fields hold, the render escapes and re-checks
 * everything, loads nothing from YouTube before a click, shows Media Library items to logged-out readers, and the
 * saved fallback is editor.js's save() byte for byte and still reads when the block is gone.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;
use AIWithMeCaseStudies\Location;
use AIWithMeCaseStudies\VideoSchema;

class BlockTest extends WP_UnitTestCase {

	use Aiwm_Case_Studies_Case_Studies;

	private const YOUTUBE = 'https://www.youtube.com/shorts/AbCdEfGhIjK?si=x';

	private const ROOT = __DIR__ . '/../..';

	/** Field values that try to end the block comment, open another block, or add markup. */
	private const HOSTILE = array(
		'-->',
		'a -- b',
		'<!-- wp:html --><p>x</p><!-- /wp:html -->',
		'<script>alert(1)</script>',
		'<img src=x onerror=alert(1)>',
		'</div></div></figure>',
		'"quoted" & \'single\' "',
	);

	public function set_up(): void {
		parent::set_up();
		VideoSchema::reset();
	}

	public function tear_down(): void {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( Block::NAME ) ) {
			Block::register();
		}
		parent::tear_down();
	}

	public function test_the_block_and_the_taxonomy_are_registered(): void {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( Block::NAME ) );
		$this->assertTrue( taxonomy_exists( Location::TAXONOMY ) );
	}

	public function test_hostile_fields_stay_one_block_with_their_values_unchanged(): void {
		foreach ( self::HOSTILE as $value ) {
			foreach ( array( 'problem', 'work', 'take', 'writeup', 'location' ) as $key ) {
				$attrs  = array(
					'video' => array( 'url' => self::YOUTUBE ),
					$key    => $value,
				);
				$blocks = array_values(
					array_filter(
						parse_blocks( Block::content( $attrs ) ),
						static fn( $b ) => null !== $b['blockName']
					)
				);
				$this->assertCount( 1, $blocks, "$key: $value" );
				$this->assertSame( Block::NAME, $blocks[0]['blockName'] );
				$this->assertSame( $value, $blocks[0]['attrs'][ $key ], "$key: $value" );
				$this->assertSame( array( 'url' => self::YOUTUBE ), $blocks[0]['attrs']['video'] );
			}
		}
	}

	public function test_a_javascript_video_url_stays_one_block_and_renders_nothing(): void {
		$content = Block::content(
			array(
				'video'   => array( 'url' => 'javascript:alert(1)//-->' ),
				'problem' => 'A homeowner called.',
			)
		);
		$this->assertCount( 1, parse_blocks( $content ) );
		$this->assertSame( '', trim( do_blocks( $content ) ) );
	}

	public function test_the_render_has_the_parts_in_order_escaped_and_balanced(): void {
		$attrs = array(
			'video'    => array( 'url' => self::YOUTUBE ),
			'location' => 'Northside',
			'problem'  => 'A homeowner heard a bang. ' . self::HOSTILE[4],
			'work'     => 'The technician replaced both springs. ' . self::HOSTILE[3],
			'take'     => 'A spring repair is a technician\'s job. ' . self::HOSTILE[5],
			'writeup'  => "First paragraph.\n\nSecond paragraph. " . self::HOSTILE[2],
		);
		$html  = do_blocks( Block::content( $attrs ) );

		$what  = strpos( $html, '>Problem</h2>' );
		$did   = strpos( $html, '>Solution</h2>' );
		$take  = strpos( $html, '>Result</h2>' );
		$write = strpos( $html, 'First paragraph.' );
		$this->assertIsInt( $what );
		$this->assertTrue( $what < $did && $did < $take && $take < $write, 'the parts, then the write-up' );
		$this->assertStringContainsString( '<p class="aiwm-cs-eyebrow">Northside</p>', $html );
		$this->assertLessThan( $what, strpos( $html, 'aiwm-cs-eyebrow' ), 'the eyebrow comes first' );

		$this->assertStringNotContainsStringIgnoringCase( '<script', $html );
		$this->assertStringNotContainsStringIgnoringCase( '<img', $html, 'no poster, so no image at all' );
		$this->assertStringNotContainsString( '<!--', $html );
		$this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $html );
		$this->assertSame( array(), self::unbalanced( $html ) );
	}

	public function test_empty_fields_drop_their_headings(): void {
		$html = do_blocks(
			Block::content(
				array(
					'video' => array( 'url' => self::YOUTUBE ),
					'work'  => 'The technician adjusted the door.',
					'take'  => "   \n  ",
				)
			)
		);
		$this->assertStringContainsString( '>Solution</h2>', $html );
		$this->assertStringNotContainsString( '>Problem</h2>', $html );
		$this->assertStringNotContainsString( '>Result</h2>', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-eyebrow', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-writeup', $html );
	}

	public function test_a_field_over_its_limit_is_left_out(): void {
		$html = Block::render(
			array(
				'video'    => array( 'url' => self::YOUTUBE ),
				'problem'  => str_repeat( 'é', 600 ),
				'work'     => str_repeat( 'é', 601 ),
				'location' => str_repeat( 'x', 61 ),
			)
		);
		$this->assertStringContainsString( '>Problem</h2>', $html );
		$this->assertStringNotContainsString( '>Solution</h2>', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-eyebrow', $html );
	}

	public function test_the_youtube_cover_is_a_link_and_nothing_loads_before_a_click(): void {
		$html = do_blocks( Block::content( array( 'video' => array( 'url' => self::YOUTUBE ) ) ) );
		$this->assertStringContainsString( '<a class="aiwm-cs-play" href="https://www.youtube.com/watch?v=AbCdEfGhIjK">', $html );
		$this->assertStringNotContainsStringIgnoringCase( 'iframe', $html );
		$this->assertStringNotContainsString( 'ytimg', $html );
		$this->assertStringNotContainsString( 'youtube-nocookie', $html );
		$this->assertSame( 1, substr_count( $html, 'youtube' ), 'only the link itself names YouTube' );
	}

	public function test_view_js_loads_the_player_only_on_click(): void {
		$js = (string) file_get_contents( self::ROOT . '/blocks/video-case-study/view.js' );
		$this->assertStringContainsString( "addEventListener( 'click'", $js );
		$this->assertStringContainsString( 'https://www.youtube-nocookie.com/embed/', $js );
		$this->assertStringContainsString( '?autoplay=1', $js );
		$this->assertStringNotContainsString( 'ytimg', $js );
		$this->assertStringNotContainsString( 'DOMContentLoaded', $js );
	}

	public function test_a_poster_is_the_cover_image(): void {
		$poster = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/cover.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_type'      => 'attachment',
			)
		);
		$html   = do_blocks(
			Block::content(
				array(
					'video'  => array( 'url' => self::YOUTUBE ),
					'poster' => $poster,
				)
			)
		);
		$this->assertMatchesRegularExpression( '#<a class="aiwm-cs-play" href="[^"]+"><img [^>]*class="aiwm-cs-poster[^"]*"#', $html );
		$this->assertStringContainsString( 'cover.jpg', $html );
	}

	public function test_a_poster_that_is_not_an_image_is_left_out(): void {
		$clip = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/not-a-cover.mp4',
				'post_mime_type' => 'video/mp4',
				'post_type'      => 'attachment',
			)
		);
		$html = Block::render(
			array(
				'video'  => array( 'url' => self::YOUTUBE ),
				'poster' => $clip,
			)
		);
		$this->assertStringNotContainsString( '<img', $html );
	}

	public function test_a_logged_out_reader_sees_the_media_library_video_and_poster(): void {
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
		$post   = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => Block::content(
					array(
						'video'   => array( 'attachment_id' => $clip ),
						'poster'  => $poster,
						'problem' => 'A homeowner called about a noisy door.',
					)
				),
			)
		);
		wp_set_current_user( 0 );
		$this->assertFalse( current_user_can( 'read_post', $clip ), 'user 0 has no read on the item' );

		$html = apply_filters( 'the_content', get_post( $post )->post_content );
		$this->assertStringContainsString( '<a class="aiwm-cs-play" href="' . esc_url( wp_get_attachment_url( $clip ) ) . '">', $html );
		$this->assertStringContainsString( 'job-cover.jpg', $html );
		$this->assertStringContainsString( 'A homeowner called about a noisy door.', $html );
	}

	public function test_the_fallback_is_editor_js_save_byte_for_byte(): void {
		// tests/js/fallback.test.js holds editor.js's fallback() to the same fixture.
		$fixture = json_decode( (string) file_get_contents( self::ROOT . '/tests/fixtures/fallback.json' ), true );
		$this->assertGreaterThanOrEqual( 5, count( $fixture['cases'] ) );
		foreach ( $fixture['cases'] as $case ) {
			$this->assertSame( $case['html'], Block::fallback( $case['attrs'] ), $case['name'] );
		}
	}

	/**
	 * Saved by someone without unfiltered_html, core's kses rewrites every string attribute (wp_pre_kses_block_attributes)
	 * after the fallback was built from the value before. The fallback built from what was stored must still be the
	 * stored fallback, or the editor calls the block invalid on reload.
	 */
	public function test_the_fallback_still_matches_after_an_authors_save_rewrites_the_attributes(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );

		$attrs = array(
			'video'    => array( 'url' => 'https://www.youtube.com/watch?v=AbCdEfGhIjK&t=5s' ),
			'location' => 'Smith & Sons',
			'problem'  => 'Smith &amp; Sons replaced the spring.',
			'work'     => 'The gap was &lt; 1 inch & even.',
			'take'     => 'Smith &amp;amp; Sons',
		);
		$post  = wp_insert_post(
			wp_slash(
				array(
					'post_author'  => $author,
					'post_status'  => 'draft',
					'post_title'   => 'A spring repair',
					'post_content' => Block::content( $attrs ),
				)
			),
			true
		);
		$this->assertIsInt( $post );

		$stored = parse_blocks( get_post( $post )->post_content )[0];
		$this->assertSame( Block::NAME, $stored['blockName'] );
		$this->assertSame( 'Smith &amp; Sons', $stored['attrs']['location'], 'kses rewrote the attributes, so this test is not vacuous' );
		$this->assertSame( trim( $stored['innerHTML'] ), Block::fallback( $stored['attrs'] ) );
		$this->assertSame( Block::fallback( $attrs ), Block::fallback( $stored['attrs'] ), 'the same fallback before and after kses' );
	}

	public function test_the_saved_content_carries_the_fallback_as_the_editor_serializes_it(): void {
		$attrs   = array(
			'video'   => array( 'url' => self::YOUTUBE ),
			'problem' => 'A homeowner called.',
		);
		$content = Block::content( $attrs );
		$this->assertSame(
			'<!-- wp:' . Block::NAME . ' ' . serialize_block_attributes( $attrs ) . " -->\n" . Block::fallback( $attrs ) . "\n<!-- /wp:" . Block::NAME . ' -->',
			$content
		);
	}

	public function test_a_media_library_video_saves_its_url_for_the_fallback(): void {
		$clip  = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/fallback.mp4',
				'post_mime_type' => 'video/mp4',
				'post_type'      => 'attachment',
			)
		);
		$block = parse_blocks( Block::content( array( 'video' => array( 'attachment_id' => $clip ) ) ) )[0];
		$this->assertSame(
			array(
				'attachment_id' => $clip,
				'url'           => wp_get_attachment_url( $clip ),
			),
			$block['attrs']['video']
		);
	}

	public function test_with_the_block_gone_the_fallback_still_reads(): void {
		$content = Block::content(
			array(
				'video'    => array( 'url' => self::YOUTUBE ),
				'location' => 'Northside',
				'problem'  => 'A homeowner heard a bang.',
				'work'     => 'The technician replaced the spring.',
				'take'     => 'Call a technician for springs.',
			)
		);
		unregister_block_type( Block::NAME );
		$html = apply_filters( 'the_content', $content );

		$this->assertStringContainsString( '<h2>What happened</h2>', $html, 'the saved fallback keeps its own words: changing saved markup would make old blocks invalid' );
		$this->assertStringContainsString( 'A homeowner heard a bang.', $html );
		$this->assertStringContainsString( 'The technician replaced the spring.', $html );
		$this->assertStringContainsString( 'Northside', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( self::YOUTUBE ) . '">Watch the video</a>', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-play', $html );
	}

	public function test_the_block_prints_one_video_object_for_its_post(): void {
		$poster = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/cover.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_type'      => 'attachment',
			)
		);
		$clip   = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/job.mp4',
				'post_mime_type' => 'video/mp4',
				'post_type'      => 'attachment',
			)
		);
		$long   = trim( str_repeat( 'The opener clicked but the door sat still. ', 12 ) );
		$break  = 'Why won\'t it open? </script><script>alert(1)</script> <!--';
		$date   = array( 'post_date' => '2026-12-07 09:30:00' );
		$iso    = '2026-12-07T09:30:00+00:00';
		// An administrator, so kses leaves the hostile title and problem as typed.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Block attributes, post fields, then the VideoObject expected (null: none), or a callable that checks it.
		$rows = array(
			'youtube, no poster: its YouTube still'        => array(
				array(),
				array( 'post_title' => 'Why isn\'t my garage opening when I click my remote?' ) + $date,
				array(
					'@context'     => 'https://schema.org',
					'@type'        => 'VideoObject',
					'name'         => 'Why isn’t my garage opening when I click my remote?',
					'description'  => 'A homeowner heard a bang.',
					'thumbnailUrl' => 'https://i.ytimg.com/vi/AbCdEfGhIjK/hqdefault.jpg',
					'uploadDate'   => $iso,
					'embedUrl'     => 'https://www.youtube.com/embed/AbCdEfGhIjK',
				),
			),
			'a poster is the thumbnail'                    => array(
				array( 'poster' => $poster ),
				array( 'post_title' => 'A job' ) + $date,
				static fn( array $o ) => wp_get_attachment_image_url( $poster, 'large' ) === $o['thumbnailUrl'],
			),
			'a Media Library file: contentUrl'             => array(
				array(
					'video'  => array( 'attachment_id' => $clip ),
					'poster' => $poster,
				),
				array( 'post_title' => 'A job' ) + $date,
				static fn( array $o ) => wp_get_attachment_url( $clip ) === $o['contentUrl'] && 'video/mp4' === $o['encodingFormat'] && ! isset( $o['embedUrl'] ),
			),
			'a file with no poster has no thumbnail: none' => array(
				array( 'video' => array( 'attachment_id' => $clip ) ),
				array( 'post_title' => 'A job' ) + $date,
				null,
			),
			'a long problem is shortened'                  => array(
				array( 'problem' => $long ),
				array( 'post_title' => 'A job' ) + $date,
				static fn( array $o ) => str_ends_with( $o['description'], '…' ) && mb_strlen( $o['description'] ) <= VideoSchema::DESCRIPTION + 1,
			),
			'no problem: no description'                   => array(
				array( 'problem' => '' ),
				array( 'post_title' => 'A job' ) + $date,
				static fn( array $o ) => ! isset( $o['description'] ),
			),
			'a title that tries to close the script'       => array(
				array( 'problem' => $break ),
				array(
					// Tags in a title are stripped from the name; encoded ones come back as text, so the name holds </script>.
					'post_title'   => 'Why won\'t it open? &lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt;',
					// Slashed, as wp_insert_post() unslashes, or the block comment's < escapes would lose their backslash.
					'post_content' => wp_slash(
						Block::content(
							array(
								'video'   => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
								'problem' => $break,
							)
						)
					),
				) + $date,
				static fn( array $o ) => str_contains( $o['name'], '</script><script>alert(1)</script>' ) && str_contains( $o['description'], '</script>' ),
			),
			'no title: none'                               => array(
				array(),
				array( 'post_title' => '' ) + $date,
				null,
			),
			'a draft: none'                                => array(
				array(),
				array(
					'post_title'  => 'A job',
					'post_status' => 'draft',
				),
				null,
			),
			'a video that fails the rules: none'           => array(
				array( 'video' => array( 'url' => 'https://evil.example/clip.mp4' ) ),
				array( 'post_title' => 'A job' ) + $date,
				null,
			),
		);
		$bad = array();
		foreach ( $rows as $name => [ $attrs, $fields, $want ] ) {
			VideoSchema::reset();
			$id              = $this->make( $attrs, $fields );
			$GLOBALS['post'] = get_post( $id );
			$html            = apply_filters( 'the_content', get_post( $id )->post_content );
			$objects         = self::video_objects( $html );
			$doc             = new DOMDocument();
			libxml_use_internal_errors( true );
			$doc->loadHTML( '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>' );
			libxml_clear_errors();
			$scripts = $doc->getElementsByTagName( 'script' );
			if ( null === $want ) {
				if ( array() !== $objects || 0 !== $scripts->length ) {
					$bad[] = "$name: printed one";
				}
				continue;
			}
			if ( 1 !== count( $objects ) || 1 !== $scripts->length || 1 !== substr_count( $html, '</script>' ) ) {
				$bad[] = "$name: not exactly one script, closed once";
				continue;
			}
			if ( 'application/ld+json' !== $scripts->item( 0 )->getAttribute( 'type' ) || $objects[0] !== json_decode( $scripts->item( 0 )->textContent, true ) ) {
				$bad[] = "$name: the browser's reading of the script differs";
			}
			$o  = $objects[0];
			$ok = is_array( $o ) && ( is_callable( $want ) ? $want( $o ) : $want === $o );
			if ( ! $ok || $o['name'] !== Block::display_title( $id ) || $iso !== $o['uploadDate'] ) {
				$bad[] = "$name: " . wp_json_encode( $o );
			}
		}
		unset( $GLOBALS['post'] );
		$this->assertSame( array(), $bad );

		$id = $this->make( array(), $date );
		$this->assertSame( array(), self::video_objects( do_blocks( get_post( $id )->post_content ) ), 'no post to describe: none' );
	}

	public function test_every_theme_preset_in_the_stylesheet_has_a_fallback(): void {
		foreach ( array( 'blocks/video-case-study/style.css', 'blocks/case-study-list/style.css', 'assets/scroller.css' ) as $file ) {
			$css = (string) file_get_contents( self::ROOT . '/' . $file );
			$this->assertGreaterThan( 0, preg_match_all( '/var\(--wp--preset--/', $css ), $file );
			preg_match_all( '/var\(\s*--wp--preset--[a-z0-9-]+\s*\)/', $css, $bare );
			$this->assertSame( array(), $bare[0], "$file: a classic theme has no presets, so each needs a fallback" );
			$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,8}\b/i', $css, "$file: colours come from the theme" );
		}
		$this->assertStringNotContainsString( 'var(--wp--preset', Block::render( array( 'video' => array( 'url' => self::YOUTUBE ) ) ) );
	}

	/**
	 * The non-void tags left open or closed out of turn, in order: an empty list means balanced.
	 *
	 * @return string[]
	 */
	private static function unbalanced( string $html ): array {
		$void  = array( 'img', 'br', 'hr', 'source', 'input', 'meta', 'link', 'wbr' );
		$stack = array();
		$bad   = array();
		preg_match_all( '#<(/?)([a-z][a-z0-9]*)\b[^>]*>#i', $html, $tags, PREG_SET_ORDER );
		foreach ( $tags as $tag ) {
			$name = strtolower( $tag[2] );
			if ( in_array( $name, $void, true ) ) {
				continue;
			}
			if ( '' === $tag[1] ) {
				$stack[] = $name;
			} elseif ( end( $stack ) === $name ) {
				array_pop( $stack );
			} else {
				$bad[] = '</' . $name . '>';
			}
		}
		return array_merge( $bad, $stack );
	}
}
