<?php
/**
 * The picture of a YouTube video (Stills): fetched once when a case study is saved, shown everywhere a case study shows,
 * and never missed badly: a fetch that fails leaves the save, and the featured image or the plain play tile, in place.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;
use AIWithMeCaseStudies\Cards;
use AIWithMeCaseStudies\Rest;
use AIWithMeCaseStudies\Stills;
use AIWithMeCaseStudies\VideoSchema;

class StillsTest extends WP_UnitTestCase {

	use Aiwm_Case_Studies_Case_Studies;

	private const VIDEO = 'AbCdEfGhIjK';

	/** @var string[] The addresses asked for on YouTube's picture host. */
	private array $asked = array();

	/** @var array<string,mixed> File name => the answer: a WP_Error, or [status, body]. Anything else is a 404. */
	private array $answers = array();

	public function set_up(): void {
		parent::set_up();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( ! str_starts_with( $url, 'https://i.ytimg.com/' ) ) {
					return $pre;
				}
				$this->asked[] = $url;
				$answer        = $this->answers[ basename( $url, '.jpg' ) ] ?? array( 404, self::jpeg( 120, 90 ) );
				return is_wp_error( $answer ) ? $answer : array(
					'headers'  => array(),
					'body'     => $answer[1],
					'response' => array(
						'code'    => $answer[0],
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			20,
			3
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	private static function jpeg( int $width, int $height ): string {
		ob_start();
		imagejpeg( imagecreatetruecolor( $width, $height ) );
		return (string) ob_get_clean();
	}

	private function picture(): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => 'own.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			)
		);
	}

	private static function page( int $post ): string {
		return self::without_schema( Block::output( Block::attrs_of( get_post( $post ) ), $post ) );
	}

	/** What a page and a card may never hold: anything a browser would load from YouTube before a click. */
	private function assert_loads_nothing_from_youtube( string $html ): void {
		$this->assertStringNotContainsString( 'ytimg', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_a_save_keeps_the_videos_picture_and_every_view_shows_it(): void {
		$this->answers = array( 'maxresdefault' => array( 200, self::jpeg( 1280, 720 ) ) );
		$post          = $this->make( array(), array( 'post_title' => 'Why does my door bang?' ) );
		$content       = get_post( $post )->post_content;

		$still = Stills::of( Block::attrs_of( get_post( $post ) ) );
		$this->assertGreaterThan( 0, $still );
		$this->assertSame( array( 'https://i.ytimg.com/vi/' . self::VIDEO . '/maxresdefault.jpg' ), $this->asked );
		$this->assertSame( $post, get_post( $still )->post_parent );
		$this->assertSame( 'YouTube video picture ' . self::VIDEO, get_post( $still )->post_title );
		$this->assertStringContainsString( self::VIDEO, get_post( $still )->post_content );
		$this->assertFileExists( get_attached_file( $still ) );
		$this->assertStringNotContainsString( 'poster', $content, 'the post itself is not changed' );

		$src  = wp_get_attachment_image_url( $still, 'large' );
		$card = Cards::card( get_post( $post ), Block::attrs_of( get_post( $post ) ) );
		foreach ( array( 'page' => self::page( $post ), 'card' => $card ) as $where => $html ) {
			$this->assertStringContainsString( esc_url( $src ), $html, $where );
			$this->assert_loads_nothing_from_youtube( $html );
		}
		$this->assertStringContainsString( 'srcset="' . esc_url( $src ) . ' 1x"', $card, 'a wide picture in the tall frame is never stretched from a small copy' );
		$request = new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . '/preview' );
		$request->set_param( 'attributes', Block::attrs_of( get_post( $post ) ) );
		$this->assertStringContainsString( esc_url( $src ), Rest::preview( $request )->get_data()['card'], 'the preview in the form' );
		$schema = VideoSchema::data( get_post( $post ), Block::attrs_of( get_post( $post ) ) );
		$this->assertSame( $src, $schema['thumbnailUrl'], 'search engines get the site\'s own copy' );

		// Saved again, and a second case study with the same video: nothing more is fetched.
		wp_update_post( array( 'ID' => $post, 'post_excerpt' => 'Changed.' ) );
		$second = $this->make( array( 'video' => array( 'url' => 'https://www.youtube.com/watch?v=' . self::VIDEO ) ) );
		$this->assertCount( 1, $this->asked );
		$this->assertStringContainsString( esc_url( $src ), self::page( $second ) );
	}

	public function test_the_picture_never_holds_the_case_studys_title(): void {
		$this->answers = array( 'maxresdefault' => array( 200, self::jpeg( 1280, 720 ) ) );
		$draft         = $this->make( array(), array( 'post_title' => 'Zebra secret', 'post_status' => 'draft' ) );
		$still         = Stills::of( Block::attrs_of( get_post( $draft ) ) );
		$this->assertGreaterThan( 0, $still );
		$this->assertStringNotContainsStringIgnoringCase( 'zebra', (string) wp_json_encode( array( get_post( $still ), get_post_meta( $still ) ) ), 'the Media Library shows it to people who may not see the draft' );
		$this->assertSame( '', get_post_meta( $still, '_wp_attachment_image_alt', true ) );
	}

	public function test_without_the_large_picture_the_smaller_one_is_taken(): void {
		$this->answers = array( 'hqdefault' => array( 200, self::jpeg( 480, 360 ) ) );
		$this->assertGreaterThan( 0, Stills::of( Block::attrs_of( get_post( $this->make( array() ) ) ) ) );
		$this->assertCount( 2, $this->asked );
	}

	/** @return array<string,array{0: array<string,mixed>, 1: int}> The answers, and how many requests they take. */
	public function failures(): array {
		return array(
			'YouTube can\'t be reached' => array( array( 'maxresdefault' => new WP_Error( 'http_request_failed', 'timed out' ) ), 1 ),
			'no such video'             => array( array(), 2 ),
			'the small stand-in'        => array( array( 'maxresdefault' => array( 200, self::jpeg( 120, 90 ) ), 'hqdefault' => array( 200, self::jpeg( 120, 90 ) ) ), 2 ),
			'not a picture'             => array( array( 'maxresdefault' => array( 200, '<html>hello</html>' ), 'hqdefault' => array( 200, '' ) ), 2 ),
		);
	}

	/** @dataProvider failures */
	public function test_a_failed_fetch_leaves_the_save_and_shows_the_featured_image_or_the_play_tile( array $answers, int $requests ): void {
		$this->answers = $answers;
		$post          = $this->make( array() );
		$this->assertSame( 'publish', get_post_status( $post ), 'the save went through' );
		$this->assertSame( 0, Stills::of( Block::attrs_of( get_post( $post ) ) ) );
		$this->assertCount( $requests, $this->asked );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any' ) ), 'nothing is left in the Media Library' );

		$tile = self::page( $post );
		$this->assertMatchesRegularExpression( '#<a class="aiwm-cs-play" href="https://www\.youtube\.com/watch\?v=' . self::VIDEO . '"><span [^>]*class="aiwm-cs-play-icon"#', $tile, 'the plain play tile' );
		$this->assert_loads_nothing_from_youtube( $tile );

		$own = $this->picture();
		set_post_thumbnail( $post, $own );
		$card = Cards::card( get_post( $post ), Block::attrs_of( get_post( $post ) ) );
		foreach ( array( self::page( $post ), $card ) as $html ) {
			$this->assertStringContainsString( 'own.jpg', $html, 'the featured image' );
		}

		// Saved again within ten minutes: YouTube is not asked again, so a save is not slow every time.
		wp_update_post( array( 'ID' => $post, 'post_excerpt' => 'Changed.' ) );
		$this->assertCount( $requests, $this->asked );
		delete_transient( Stills::FAILED . self::VIDEO );
		$this->answers = array( 'maxresdefault' => array( 200, self::jpeg( 1280, 720 ) ) );
		wp_update_post( array( 'ID' => $post, 'post_excerpt' => 'Changed again.' ) );
		$this->assertGreaterThan( 0, Stills::of( Block::attrs_of( get_post( $post ) ) ), 'a later save tries again' );
	}

	public function test_the_persons_own_picture_wins_and_nothing_is_fetched(): void {
		$own  = $this->picture();
		$post = $this->make( array( 'poster' => $own ) );
		$this->assertSame( array(), $this->asked );
		$this->assertStringContainsString( 'own.jpg', self::page( $post ) );
	}

	public function test_it_is_fetched_only_for_someone_who_may_add_files(): void {
		$this->answers = array( 'maxresdefault' => array( 200, self::jpeg( 1280, 720 ) ) );
		$admin         = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$post = $this->make( array(), array( 'post_status' => 'pending' ) );
		$this->assertSame( array(), $this->asked );
		wp_set_current_user( $admin );
		wp_publish_post( $post );
		$this->assertCount( 1, $this->asked, 'the editor who publishes it brings the picture' );
	}

	public function test_other_posts_and_other_videos_ask_youtube_nothing(): void {
		self::factory()->post->create( array( 'post_content' => 'https://youtu.be/' . self::VIDEO ) );
		$this->make( array( 'video' => array( 'url' => 'https://vimeo.com/123456789' ) ) );
		$this->make( array(), array( 'post_status' => 'auto-draft' ) );
		$this->assertSame( array(), $this->asked );
	}

	public function test_a_deleted_picture_is_fetched_again_on_the_next_save(): void {
		$this->answers = array( 'maxresdefault' => array( 200, self::jpeg( 1280, 720 ) ) );
		$post          = $this->make( array() );
		wp_delete_attachment( Stills::of( Block::attrs_of( get_post( $post ) ) ), true );
		$this->assertStringContainsString( 'href="https://www.youtube.com/watch?v=' . self::VIDEO . '"><span', self::page( $post ), 'the play tile until then' );
		wp_update_post( array( 'ID' => $post, 'post_excerpt' => 'Changed.' ) );
		$this->assertCount( 2, $this->asked );
		$this->assertGreaterThan( 0, Stills::of( Block::attrs_of( get_post( $post ) ) ) );
	}
}
