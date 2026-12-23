<?php
/**
 * The tools' input rules: each limit on both sides, one-line fields, the video's two shapes, and unknown keys.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Fields;

class FieldsTest extends WP_UnitTestCase {

	private const VIDEO = array( 'url' => 'https://youtu.be/AbCdEfGhIjK' );

	private static function draft( array $more ): array {
		return $more + array(
			'title' => 'A spring repair',
			'video' => self::VIDEO,
		);
	}

	public function test_a_draft_with_every_field_at_its_limit_passes(): void {
		$this->assertNull(
			Fields::problem(
				self::draft(
					array(
						'title'    => str_repeat( 'é', 191 ),
						'poster'   => 5,
						'problem'  => str_repeat( 'é', 600 ),
						'work'     => str_repeat( 'é', 600 ),
						'take'     => str_repeat( 'é', 600 ),
						'writeup'  => str_repeat( "é\n", 2000 ),
						'location' => str_repeat( 'é', 60 ),
						'excerpt'  => str_repeat( 'é', 1000 ),
					)
				),
				true
			)
		);
	}

	public function test_each_limit_one_over_is_refused_by_name(): void {
		$over = array(
			'title'    => str_repeat( 'é', 192 ),
			'problem'  => str_repeat( 'é', 601 ),
			'work'     => str_repeat( 'é', 601 ),
			'take'     => str_repeat( 'é', 601 ),
			'writeup'  => str_repeat( 'é', 4001 ),
			'location' => str_repeat( 'é', 61 ),
			'excerpt'  => str_repeat( 'é', 1001 ),
		);
		foreach ( $over as $key => $value ) {
			$this->assertStringStartsWith( $key . ' is ', (string) Fields::problem( self::draft( array( $key => $value ) ), true ), $key );
		}
	}

	public function test_title_location_and_job_type_are_one_line_with_no_bidi_control(): void {
		$bad = array( "a\nb", "a\rb", "a\u{2028}b", "a\u{0085}b", "a\u{202E}b", "a\u{2066}b", "a\u{200F}b", "a\u{061C}b", '', '   ' );
		foreach ( array( 'title', 'location', 'job_type' ) as $key ) {
			foreach ( $bad as $value ) {
				$this->assertStringStartsWith( $key . ' is 1 to ', (string) Fields::problem( self::draft( array( $key => $value ) ), true ), $key . ': ' . wp_json_encode( $value ) );
			}
		}
		$this->assertNull( Fields::problem( self::draft( array( 'problem' => "Two\n\nparagraphs" ) ), true ), 'the parts may span lines' );
	}

	public function test_a_draft_needs_a_title_and_a_video_or_a_photo(): void {
		$this->assertSame( 'A case study needs a title.', Fields::problem( array( 'video' => self::VIDEO ), true ) );
		$none = 'A case study needs a video or at least one photo.';
		$this->assertSame( $none, Fields::problem( array( 'title' => 'x' ), true ) );
		$this->assertSame(
			$none,
			Fields::problem(
				array(
					'title'  => 'x',
					'photos' => array(),
				),
				true
			)
		);
		$this->assertNull(
			Fields::problem(
				array(
					'title'  => 'x',
					'photos' => array( 3 ),
				),
				true
			)
		);
	}

	public function test_photos_are_at_most_six_different_ids(): void {
		$this->assertNull( Fields::problem( self::draft( array( 'photos' => range( 1, 6 ) ) ), true ) );
		foreach ( array( range( 1, 7 ), array( 3, 3 ), array( 0 ), array( '3' ), array( 'a' => 3 ), 3, 'x' ) as $bad ) {
			$this->assertStringStartsWith( 'photos is a list of at most 6 ', (string) Fields::problem( self::draft( array( 'photos' => $bad ) ), true ), (string) wp_json_encode( $bad ) );
		}
	}

	public function test_the_video_is_exactly_one_of_url_or_attachment_id(): void {
		$this->assertNull( Fields::problem( self::draft( array( 'video' => array( 'attachment_id' => 3 ) ) ), true ) );
		$bad = array(
			array(),
			array(
				'url'           => 'https://youtu.be/AbCdEfGhIjK',
				'attachment_id' => 3,
			),
			array( 'url' => '' ),
			array( 'url' => str_repeat( 'a', 2049 ) ),
			array( 'attachment_id' => 0 ),
			array( 'attachment_id' => '3' ),
			array( 'link' => 'https://youtu.be/AbCdEfGhIjK' ),
			'https://youtu.be/AbCdEfGhIjK',
		);
		foreach ( $bad as $video ) {
			$this->assertStringStartsWith( 'video is either', (string) Fields::problem( self::draft( array( 'video' => $video ) ), true ), wp_json_encode( $video ) );
		}
	}

	public function test_poster_is_a_positive_id(): void {
		foreach ( array( 0, -1, '5', 1.5 ) as $poster ) {
			$this->assertSame( 'poster is the id of a Media Library image.', Fields::problem( self::draft( array( 'poster' => $poster ) ), true ) );
		}
	}

	public function test_an_unknown_key_is_refused(): void {
		$this->assertSame( 'This tool does not take "status".', Fields::problem( self::draft( array( 'status' => 'publish' ) ), true ) );
		$this->assertSame( 'This tool does not take "post_id".', Fields::problem( self::draft( array( 'post_id' => 4 ) ), true ), 'a draft takes no post_id' );
		$this->assertSame(
			'This tool does not take "status".',
			Fields::problem(
				array(
					'post_id' => 4,
					'status'  => 'publish',
				),
				false
			)
		);
	}

	public function test_an_update_needs_a_post_id_and_nothing_else(): void {
		$this->assertNull( Fields::problem( array( 'post_id' => 4 ), false ) );
		$this->assertNull(
			Fields::problem(
				array(
					'post_id' => 4,
					'take'    => '',
				),
				false
			),
			'a part may be emptied'
		);
		foreach ( array( array(), array( 'post_id' => 0 ), array( 'post_id' => '4' ) ) as $input ) {
			$this->assertSame( 'post_id is the id of the case-study draft to change.', Fields::problem( $input, false ) );
		}
	}

	public function test_the_tools_file_says_the_same_limits(): void {
		$file = json_decode( (string) file_get_contents( __DIR__ . '/../../tools/case-studies.tools.json' ), true );
		foreach ( $file['tools'] as $tool ) {
			$p = $tool['input_schema']['properties'];
			$this->assertFalse( $tool['input_schema']['additionalProperties'], $tool['name'] );
			$this->assertSame(
				array( 191, 600, 600, 600, 4000, 60, 1000 ),
				array( $p['title']['maxLength'], $p['problem']['maxLength'], $p['work']['maxLength'], $p['take']['maxLength'], $p['writeup']['maxLength'], $p['location']['maxLength'], $p['excerpt']['maxLength'] ),
				$tool['name']
			);
			$this->assertSame( array( 1, 1 ), array( $p['video']['minProperties'], $p['video']['maxProperties'] ), $tool['name'] );
		}
	}
}
