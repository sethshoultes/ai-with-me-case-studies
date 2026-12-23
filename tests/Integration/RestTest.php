<?php
/**
 * The read-only REST route that answers a case study's single view: one visibility check (Related::visible(), the
 * hard checks then the filter, as an anonymous visitor), one body (Block::single_html(), the page's own sanitiser),
 * the same 404 for everything that is not a case study, and a public cache header on both answers.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMeCaseStudies\Block;

class RestTest extends WP_UnitTestCase {

	use Aiwm_Case_Studies_Case_Studies;

	private const ROUTE = '/ai-with-me-case-studies/v1/case-studies/';

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new Spy_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
		Block::reset_single();
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		remove_all_filters( 'ai_with_me_case_studies_is_public' );
		parent::tear_down();
	}

	private function get( $id ): WP_REST_Response {
		return rest_get_server()->dispatch( new WP_REST_Request( 'GET', self::ROUTE . $id ) );
	}

	/** The page's own single view for a post, rendered logged out. */
	private function page_html( int $id ): string {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$html = Block::single_html( Block::attrs_of( get_post( $id ) ), $id );
		wp_set_current_user( $user );
		return $html;
	}

	public function test_a_published_case_study_answers_with_its_single_view(): void {
		$here  = $this->make( array( 'problem' => 'A homeowner heard a bang.' ), array( 'post_date' => '2026-03-01 09:00:00' ) );
		$older = $this->make( array(), array( 'post_date' => '2026-02-01 09:00:00' ) );

		$response = $this->get( $here );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $here, $data['id'] );
		$this->assertSame( get_permalink( $here ), $data['link'] );
		$this->assertSame( Block::display_title( $here ), $data['title'] );
		$this->assertSame( $this->page_html( $here ), $data['html'] );
		$this->assertStringContainsString( 'data-aiwm-cs-id="' . $older . '"', $data['html'], 'Related rides along' );
	}

	public function test_a_members_request_switches_the_user_exactly_twice(): void {
		$id     = $this->make( array() );
		$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $member );
		$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );

		$fires = 0;
		$count = static function () use ( &$fires ): void {
			++$fires;
		};
		add_action( 'set_current_user', $count );
		$request = new WP_REST_Request( 'GET', self::ROUTE . $id );
		$request->set_header( 'X-WP-Nonce', $_SERVER['HTTP_X_WP_NONCE'] );
		$response = rest_get_server()->dispatch( $request );
		remove_action( 'set_current_user', $count );
		unset( $_SERVER['HTTP_X_WP_NONCE'] );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 2, $fires, 'one switch to the visitor, one put back, however many walks the body makes' );
		$this->assertSame( $member, get_current_user_id() );
	}

	public function test_the_rest_html_keeps_tabindex_on_the_view_and_the_region(): void {
		$here = $this->make( array() );
		$this->make( array() );
		$this->make( array() );

		$html = $this->get( $here )->get_data()['html'];

		// Any attribute order: newer WordPress sorts attributes when it sanitizes.
		$this->assertMatchesRegularExpression( '/<div(?=[^>]*\sclass="aiwm-cs-single[^"]*")(?=[^>]*\stabindex="-1")[^>]*>/', $html );
		$this->assertMatchesRegularExpression( '/role="region"[^>]*tabindex="0"|tabindex="0"[^>]*role="region"/', $html );
	}

	public function test_data_and_aria_attributes_survive_single_html(): void {
		$here = $this->make( array() );
		$this->make( array() );
		$this->make( array() ); // Two related items make a scroll region, which is what aria-labelledby is on.

		$html = $this->in_theme( 'twentytwentyfive', fn() => $this->get( $here )->get_data()['html'] );

		$this->assertStringContainsString( 'data-aiwm-cs-id="' . $here . '"', $html );
		$this->assertStringContainsString( 'data-aiwm-cs-rest="' . esc_url( rest_url( 'ai-with-me-case-studies/v1/case-studies/' ) ) . '"', $html );
		$this->assertStringContainsString( 'aria-labelledby="aiwm-cs-related-' . $here . '"', $html );
	}

	public function test_a_member_with_a_nonce_still_gets_404_for_a_locked_post(): void {
		$locked = $this->make( array() );
		$open   = $this->make( array() );
		$seen   = array();
		add_filter(
			'ai_with_me_case_studies_is_public',
			static function ( bool $public, WP_Post $post ) use ( $locked, &$seen ): bool {
				$seen[] = get_current_user_id();
				return $post->ID === $locked ? false : $public;
			},
			10,
			2
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( 404, $this->get( $locked )->get_status() );
		$this->assertSame( 200, $this->get( $open )->get_status() );
		$this->assertSame( array( 0 ), array_values( array_unique( $seen ) ), 'the filter ran as a visitor' );
	}

	public function test_drafts_pending_future_private_and_password_posts_are_not_found(): void {
		$missing = $this->get( 999999 );
		$cases   = array(
			'draft'    => array( 'post_status' => 'draft' ),
			'pending'  => array( 'post_status' => 'pending' ),
			'future'   => array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			),
			'private'  => array( 'post_status' => 'private' ),
			'password' => array( 'post_password' => 'secret' ),
		);
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		foreach ( array( 0, $admin ) as $user ) {
			wp_set_current_user( $user );
			foreach ( $cases as $name => $fields ) {
				$id       = $this->make( array(), $fields );
				$response = $this->get( $id );
				$this->assertSame( 404, $response->get_status(), "$name as user $user" );
				$this->assertSame( $missing->get_data(), $response->get_data(), "$name answers as a missing id does" );
			}
		}
	}

	public function test_a_post_without_the_block_and_a_page_are_not_found(): void {
		$plain = self::factory()->post->create( array( 'post_content' => 'Just words.' ) );
		$page  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => Block::content( array( 'video' => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ) ) ),
			)
		);

		$this->assertSame( 404, $this->get( $plain )->get_status() );
		$this->assertSame( 404, $this->get( $page )->get_status() );
	}

	public function test_a_post_the_filter_hides_is_not_found(): void {
		$id = $this->make( array() );
		add_filter( 'ai_with_me_case_studies_is_public', '__return_false' );

		$this->assertSame( 404, $this->get( $id )->get_status() );
	}

	public function test_only_the_paths_id_is_answered(): void {
		$a = $this->make( array() );
		$b = $this->make( array() );

		$query = new WP_REST_Request( 'GET', self::ROUTE . $a );
		$query->set_query_params( array( 'id' => $b ) );
		$this->assertSame( $a, rest_get_server()->dispatch( $query )->get_data()['id'] ?? null, 'a query-string id is ignored' );

		$json = new WP_REST_Request( 'GET', self::ROUTE . $a );
		$json->set_header( 'Content-Type', 'application/json' );
		$json->set_body( wp_json_encode( array( 'id' => $b ) ) );
		$this->assertSame( $a, rest_get_server()->dispatch( $json )->get_data()['id'] ?? null, 'a JSON body id is ignored' );

		$array = new WP_REST_Request( 'GET', self::ROUTE . $a );
		$array->set_query_params( array( 'id' => array( 'x' ) ) );
		$this->assertSame( $a, rest_get_server()->dispatch( $array )->get_data()['id'] ?? null, 'an array id is ignored' );
	}

	public function test_a_missing_id_is_not_found(): void {
		$response = $this->get( 999999 );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'aiwm_cs_not_found', $response->get_data()['code'] );
		$this->assertSame( 'No case study here.', $response->get_data()['message'] );
	}

	public function test_the_title_is_the_displayed_plain_text(): void {
		$id = $this->make( array(), array( 'post_title' => "<b>Bob's</b> garage" ) );

		$title = $this->get( $id )->get_data()['title'];

		$this->assertSame( Block::display_title( $id ), $title );
		$this->assertStringNotContainsString( '<b>', $title );
		$this->assertStringNotContainsString( '&#', $title );
		$this->assertStringContainsString( 'garage', $title );
	}

	public function test_the_html_holds_no_script_and_no_youtube_request(): void {
		$here = $this->make( array() );
		$this->make( array() );

		$html = $this->get( $here )->get_data()['html'];

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringNotContainsString( 'ytimg', $html );
		$this->assertStringNotContainsString( 'youtube-nocookie', $html );
	}

	public function test_200_and_404_carry_the_cache_header(): void {
		$id = $this->make( array() );

		$this->assertSame( 'public, max-age=300', $this->get( $id )->get_headers()['Cache-Control'] ?? null );
		$this->assertSame( 'public, max-age=300', $this->get( 999999 )->get_headers()['Cache-Control'] ?? null );
	}

	public function test_post_is_not_a_route(): void {
		$id      = $this->make( array() );
		$request = new WP_REST_Request( 'POST', self::ROUTE . $id );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'rest_no_route', $response->get_data()['code'] );
	}

	private function preview( array $attrs, string $title = '' ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/ai-with-me-case-studies/v1/preview' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'attributes' => (object) $attrs,
					'title'      => $title,
				)
			)
		);
		return rest_get_server()->dispatch( $request );
	}

	public function test_the_preview_is_the_card_and_the_page_for_a_writer_only(): void {
		$attrs = array(
			'video'   => array( 'url' => 'https://youtu.be/AbCdEfGhIjK' ),
			'problem' => 'A <b>bang</b>.',
		);
		$this->assertSame( 401, $this->preview( $attrs )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->preview( $attrs )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$posts    = wp_count_posts()->draft;
		$response = $this->preview( $attrs, 'Why <script>alert(1)</script>did it bang?' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertStringContainsString( 'did it bang?</a></h3>', $data['card'] );
		$this->assertStringContainsString( 'aiwm-cs-single', $data['page'] );
		foreach ( $data as $html ) {
			$this->assertStringContainsString( 'A &lt;b&gt;bang&lt;/b&gt;.', $html );
			$this->assertStringNotContainsString( '<script', $html );
		}
		$this->assertSame( $posts, wp_count_posts()->draft, 'nothing is saved' );
	}

	public function test_the_preview_is_empty_with_nothing_to_show(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		foreach ( array( array( 'problem' => 'Words only.' ), array( 'video' => 'x' ), array( 'photos' => array( 'ids' => array( 999999 ) ) ) ) as $attrs ) {
			$this->assertSame(
				array(
					'card' => '',
					'page' => '',
				),
				$this->preview( $attrs )->get_data()
			);
		}
	}
}
