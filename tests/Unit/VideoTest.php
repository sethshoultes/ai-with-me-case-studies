<?php
/**
 * The video rules: every YouTube link shape gives the same id, and anything else gives nothing.
 * A WordPress test (wp_parse_url, the uploads URL and attachments need it), like the other Unit tests here.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Video;

class VideoTest extends WP_UnitTestCase {

	private const ID = 'AbCdEfGhIjK';

	public function test_each_youtube_link_shape_gives_the_id(): void {
		$links = array(
			'https://www.youtube.com/watch?v=AbCdEfGhIjK',
			'https://www.youtube.com/watch?v=AbCdEfGhIjK&t=42s',
			'https://www.youtube.com/watch?feature=share&v=AbCdEfGhIjK&si=abc',
			'https://youtube.com/watch?v=AbCdEfGhIjK',
			'https://m.youtube.com/watch?v=AbCdEfGhIjK&t=5',
			'https://youtu.be/AbCdEfGhIjK',
			'https://youtu.be/AbCdEfGhIjK?si=x&t=3',
			'https://www.youtube.com/shorts/AbCdEfGhIjK',
			'https://www.youtube.com/shorts/AbCdEfGhIjK?si=x',
			'https://m.youtube.com/shorts/AbCdEfGhIjK/',
			'https://www.youtube.com/embed/AbCdEfGhIjK',
			'https://www.youtube.com/embed/AbCdEfGhIjK?start=10',
			'https://www.youtube.com/watch?v=AbCdEfGhIjK&list=PLxyz',
		);
		$wrong = array();
		foreach ( $links as $link ) {
			$got = Video::parse( array( 'url' => $link ), Video::ANY_READER );
			if ( array(
				'kind' => 'youtube',
				'id'   => self::ID,
			) !== $got ) {
				$wrong[] = $link;
			}
		}
		$this->assertSame( array(), $wrong, 'These links did not give ' . self::ID );
	}

	public function test_other_links_give_nothing(): void {
		$uploads = wp_get_upload_dir()['baseurl'];
		$links   = array(
			'https://www.youtube.com/playlist?list=PLxyz',
			'https://www.youtube.com/watch?list=PLxyz',
			'https://www.youtube.com/@somechannel',
			'https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv',
			'https://www.youtube.com/watch?v=AbCdEfGhIj',
			'https://www.youtube.com/watch?v=AbCdEfGhIjKL',
			'https://www.youtube.com/watch?v[]=AbCdEfGhIjK',
			'https://www.youtube.com/shorts/AbCdEfGhIjK/extra',
			'https://youtu.be/',
			'https://www.youtube.com/watch?v=AbCdEfGhIjK%0A', // A line break after the id.
			'https://evil.example/watch?v=AbCdEfGhIjK',
			'https://www.youtube.com.evil.example/watch?v=AbCdEfGhIjK',
			'https://user:pass@www.youtube.com/watch?v=AbCdEfGhIjK',
			'https://www.youtube.com:8443/watch?v=AbCdEfGhIjK',
			'http://www.youtube.com/watch?v=AbCdEfGhIjK',
			'javascript:alert(1)',
			'javascript://www.youtube.com/watch?v=AbCdEfGhIjK',
			'data:video/mp4;base64,AAAA',
			'//www.youtube.com/watch?v=AbCdEfGhIjK',
			'https://cdn.example.com/video/clip.mp4',
			set_url_scheme( $uploads, 'https' ) . '/2026/12/clip.mov',
			set_url_scheme( $uploads, 'http' ) . '/2026/12/clip.mp4',
			set_url_scheme( $uploads, 'https' ) . '/../secret/clip.mp4',
			set_url_scheme( $uploads, 'https' ) . 'evil/clip.mp4',
			'',
			'not a url',
		);
		$wrong   = array();
		foreach ( $links as $link ) {
			if ( null !== Video::parse( array( 'url' => $link ), Video::ANY_READER ) ) {
				$wrong[] = $link;
			}
		}
		$this->assertSame( array(), $wrong, 'These links should give nothing' );
	}

	public function test_a_file_on_another_port_of_the_uploads_host_is_refused(): void {
		$parts = wp_parse_url( set_url_scheme( wp_get_upload_dir()['baseurl'], 'https' ) );
		$other = 'https://' . $parts['host'] . ':' . ( (int) ( $parts['port'] ?? 443 ) + 1 ) . ( $parts['path'] ?? '' ) . '/2026/12/clip.mp4';
		$this->assertNull( Video::parse( array( 'url' => $other ), Video::ANY_READER ) );
	}

	public function test_an_https_file_under_the_uploads_url_is_a_file(): void {
		$base = set_url_scheme( wp_get_upload_dir()['baseurl'], 'https' );
		$this->assertSame(
			array(
				'kind' => 'file',
				'url'  => $base . '/2026/12/clip.mp4',
				'mime' => 'video/mp4',
			),
			Video::parse( array( 'url' => $base . '/2026/12/clip.mp4' ), Video::ANY_READER )
		);
		$this->assertSame( 'video/webm', Video::parse( array( 'url' => $base . '/2026/12/clip.WEBM' ), Video::ANY_READER )['mime'] );
	}

	public function test_a_media_library_video_is_a_file_and_other_items_are_not(): void {
		$mp4  = self::video_attachment( 'clip.mp4', 'video/mp4' );
		$webm = self::video_attachment( 'clip.webm', 'video/webm' );
		$mov  = self::video_attachment( 'clip.mov', 'video/quicktime' );
		$png  = self::video_attachment( 'picture.png', 'image/png' );
		$page = self::factory()->post->create();

		$got = Video::parse( array( 'attachment_id' => $mp4 ), Video::ANY_READER );
		$this->assertSame( 'file', $got['kind'] );
		$this->assertSame( 'video/mp4', $got['mime'] );
		$this->assertSame( wp_get_attachment_url( $mp4 ), $got['url'] );
		$this->assertSame( 'video/webm', Video::parse( array( 'attachment_id' => $webm ), Video::ANY_READER )['mime'] );

		foreach ( array( $mov, $png, $page, 0, -1, 999999 ) as $id ) {
			$this->assertNull( Video::parse( array( 'attachment_id' => $id ), Video::ANY_READER ), "attachment $id" );
		}
		$this->assertNull( Video::parse( array( 'attachment_id' => (string) $mp4 ), Video::ANY_READER ), 'an id given as a string' );
		$this->assertNull( Video::parse( array(), Video::ANY_READER ) );
	}

	public function test_an_attachment_id_wins_over_a_url(): void {
		$png = self::video_attachment( 'picture.png', 'image/png' );
		$this->assertNull(
			Video::parse(
				array(
					'attachment_id' => $png,
					'url'           => 'https://youtu.be/AbCdEfGhIjK',
				),
				Video::ANY_READER
			)
		);
	}

	public function test_a_media_library_video_the_user_cannot_read_gives_nothing(): void {
		$owner   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$reader  = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$private = self::factory()->post->create(
			array(
				'post_status' => 'private',
				'post_author' => $owner,
			)
		);
		$clip    = self::video_attachment( 'private-clip.mp4', 'video/mp4', $private );

		$this->assertFalse( user_can( $reader, 'read_post', $clip ) );
		$this->assertNull( Video::parse( array( 'attachment_id' => $clip ), $reader ) );
		$this->assertSame( 'file', Video::parse( array( 'attachment_id' => $clip ), $owner )['kind'] );
		// The block's render-time rules never ask who is looking.
		$this->assertSame( 'file', Video::parse( array( 'attachment_id' => $clip ), Video::ANY_READER )['kind'] );
	}

	public function test_a_trashed_media_library_video_gives_nothing(): void {
		$clip = self::video_attachment( 'trashed.mp4', 'video/mp4' );
		wp_update_post(
			array(
				'ID'          => $clip,
				'post_status' => 'trash',
			)
		);
		$this->assertNull( Video::parse( array( 'attachment_id' => $clip ), Video::ANY_READER ) );
	}

	/** A Media Library item with this file name and type. */
	private static function video_attachment( string $file, string $mime, int $parent_id = 0 ): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/' . $file,
				'post_parent'    => $parent_id,
				'post_mime_type' => $mime,
				'post_type'      => 'attachment',
			)
		);
	}
}
