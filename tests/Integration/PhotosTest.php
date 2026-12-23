<?php
/**
 * Photos and the job type: what the tools save, what a page and a card show, and that a case study with photos only
 * counts as one everywhere.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;
use AIWithMeCaseStudies\Cards;
use AIWithMeCaseStudies\Photos;
use AIWithMeCaseStudies\Related;
use AIWithMeCaseStudies\Tools;

class PhotosTest extends WP_UnitTestCase {

	use Aiwm_Case_Studies_Case_Studies;

	private function photo( string $alt = 'A garage door', string $file = 'job.jpg', int $wanted = 0 ): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
				'import_id'      => $wanted,
			)
		);
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		return $id;
	}

	/** A published case study with photos and no video. */
	private function photo_job( array $photos, array $attrs = array() ): WP_Post {
		return get_post(
			$this->make(
				array(
					'video'  => null,
					'photos' => Photos::attribute( $photos ),
				) + $attrs
			)
		);
	}

	public function test_with_no_video_the_first_photo_leads_and_the_rest_follow(): void {
		$ids  = array( $this->photo( 'First', 'a.jpg' ), $this->photo( 'Second', 'b.jpg' ), $this->photo( 'Third', 'c.jpg' ) );
		$html = Block::output( Block::attrs_of( $this->photo_job( $ids ) ) );
		$this->assertStringContainsString( 'aiwm-cs-frame--photo', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-play', $html );
		$this->assertSame( 3, substr_count( $html, '<img' ), 'each photo once' );
		$this->assertLessThan( strpos( $html, 'alt="Second"' ), strpos( $html, 'alt="First"' ) );
		$this->assertLessThan( strpos( $html, '<ul class="aiwm-cs-photos">' ), strpos( $html, 'alt="First"' ) );
	}

	public function test_with_a_video_every_photo_is_in_the_grid(): void {
		$html = Block::output(
			array(
				'video'  => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
				'photos' => Photos::attribute( array( $this->photo( 'First' ), $this->photo( 'Second' ) ) ),
			)
		);
		$this->assertStringContainsString( 'aiwm-cs-play', $html );
		$this->assertStringNotContainsString( 'aiwm-cs-frame--photo', $html );
		$this->assertSame( 2, substr_count( strstr( $html, 'aiwm-cs-photos' ), '<img' ) );
	}

	public function test_a_photo_only_job_is_a_case_study_with_a_card_and_no_video_markup(): void {
		$post = $this->photo_job( array( $this->photo( 'Spring' ) ) );
		$this->assertTrue( Related::is_case_study( $post ) );
		$card = Cards::card( $post, Block::attrs_of( $post ) );
		$this->assertStringContainsString( 'alt="Spring"', $card );
		$this->assertStringNotContainsString( 'aiwm-cs-play', $card );
		$this->assertSame( array(), self::video_objects( Block::output( Block::attrs_of( $post ), $post->ID ) ) );
	}

	public function test_a_photo_that_is_gone_is_left_out(): void {
		$gone = $this->photo( 'Gone' );
		$post = $this->photo_job( array( $gone, $this->photo( 'Here' ) ) );
		wp_delete_attachment( $gone, true );
		$html = Block::output( Block::attrs_of( $post ) );
		$this->assertStringContainsString( 'alt="Here"', $html );
		$this->assertSame( 1, substr_count( $html, '<img' ) );

		$only = $this->photo( 'Only' );
		$post = $this->photo_job( array( $only ) );
		wp_delete_attachment( $only, true );
		$this->assertSame( '', Block::output( Block::attrs_of( $post ) ) );
		$this->assertFalse( Related::is_case_study( $post ) );
	}

	public function test_the_job_type_shows_after_the_place_and_stays_in_a_list_for_one_place(): void {
		$photos = array( $this->photo() );
		$attrs  = array(
			'photos'   => Photos::attribute( $photos ),
			'location' => 'Sandy',
			'job_type' => 'Springs & cables',
		);
		$this->assertStringContainsString( '<p class="aiwm-cs-eyebrow">Sandy · Springs &amp; cables</p>', Block::output( $attrs ) );
		$this->assertStringContainsString( '<p class="aiwm-cs-eyebrow">Springs &amp; cables</p>', Cards::card( $this->photo_job( $photos ), $attrs, false ) );
	}

	public function test_stored_photos_are_six_different_ids_at_most(): void {
		$this->assertSame( array( 1, 2, 3, 4, 5, 6 ), Photos::clean( array( 1, 1, 'x', 0, 2, 3, 4, 5, 6, 7 ) ) );
		$this->assertSame( array(), Photos::stored( array( 'photos' => 'x' ) ) );
	}

	public function test_the_tools_save_photos_and_refuse_what_cannot_be_used(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$photo = $this->photo();
		$r     = Tools::draft(
			array(
				'title'    => 'Why did my door bang?',
				'photos'   => array( $photo ),
				'job_type' => 'Spring repair',
			)
		);
		$this->assertIsArray( $r );
		$attrs = Block::attrs_of( get_post( $r['id'] ) );
		$this->assertSame( array( $photo ), Photos::stored( $attrs ) );
		$this->assertSame( 'Spring repair', $attrs['job_type'] );
		$this->assertSame( 'draft', get_post_status( $r['id'] ) );

		$text = self::factory()->attachment->create_object(
			array(
				'file'           => 'x.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);
		foreach ( array( $text, 999999, $r['id'] ) as $bad ) {
			$refused = Tools::draft(
				array(
					'title'  => 'x',
					'photos' => array( $photo, $bad ),
				)
			);
			$this->assertWPError( $refused );
			$this->assertStringStartsWith( "Photo $bad can't be used.", $refused->get_error_message() );
		}

		$empty = Tools::update(
			array(
				'post_id' => $r['id'],
				'photos'  => array(),
			)
		);
		$this->assertWPError( $empty, 'the last photo cannot go when there is no video' );
		$this->assertSame( array( $photo ), Photos::stored( Block::attrs_of( get_post( $r['id'] ) ) ) );
	}

	/** A photo with the smaller copies WordPress makes. */
	private function sized_photo( string $name, int $wanted = 0 ): int {
		$id   = $this->photo( $name, "2026/12/$name.jpg", $wanted );
		$size = static fn( int $w ) => array(
			'file'      => "$name-{$w}x" . ( $w * 3 / 4 ) . '.jpg',
			'width'     => $w,
			'height'    => $w * 3 / 4,
			'mime-type' => 'image/jpeg',
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'file'   => "2026/12/$name.jpg",
				'width'  => 1600,
				'height' => 1200,
				'sizes'  => array(
					'medium' => $size( 300 ),
					'large'  => $size( 1024 ),
				),
			)
		);
		return $id;
	}

	/** AI With Me's Undo deletes an image an app added unless its own check finds it in use. */
	public function test_ai_with_mes_undo_sees_every_photo_as_in_use(): void {
		// Large ids: the check also looks for the bare number in theme and widget settings, where a small one can turn up.
		$first  = $this->sized_photo( 'spring', 7654321 );
		$second = $this->sized_photo( 'track', 7654322 );
		$other  = $this->sized_photo( 'unused', 7654323 );
		$used   = new ReflectionMethod( \AIWithMe\Abilities\Writes::class, 'used' );
		$used->setAccessible( true );
		$this->assertFalse( $used->invoke( null, $first ) );
		$this->photo_job( array( $first, $second ) );
		$this->assertTrue( $used->invoke( null, $first ) );
		$this->assertTrue( $used->invoke( null, $second ) );
		$this->assertFalse( $used->invoke( null, $other ) );
	}

	public function test_a_phone_is_offered_the_small_copies(): void {
		$post = $this->photo_job( array( $this->sized_photo( 'a' ), $this->sized_photo( 'b' ) ) );
		$html = Block::output( Block::attrs_of( $post ), $post->ID );
		$this->assertSame( 2, preg_match_all( '/<img [^>]*srcset="[^"]*-300x225\.jpg 300w/', $html ) );
	}

	public function test_a_related_job_falls_back_to_a_photo_when_its_cover_is_gone(): void {
		$gone = $this->photo( 'Cover' );
		$this->photo_job( array( $this->photo( 'Spring', 'spring.jpg' ) ), array( 'poster' => $gone ) );
		wp_delete_attachment( $gone, true );
		$here = $this->make( array() );
		$this->assertStringContainsString( 'spring.jpg', Block::single( Block::attrs_of( get_post( $here ) ), $here ) );
	}
}
