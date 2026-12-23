<?php
/**
 * The read-only route that answers a case study's single view, for the in-pane swap. One visibility check
 * (Related::visible(): the hard checks, then the filter, as an anonymous visitor) and one body (Block::single_html(),
 * the page's own render and sanitiser), both inside one visitor scope. Anything that is not a case study a visitor may
 * see answers the same 404, for everyone. Both answers are cacheable for five minutes.
 *
 * And the editor's preview: what a card and a page would look like for the attributes the form holds now, saved or
 * not. Only for someone who may write posts; it reads nothing but those attributes and saves nothing.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public const NAMESPACE = 'ai-with-me-case-studies/v1';

	/** On rest_api_init. */
	public static function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/case-studies/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'args'                => array(
					'attributes' => array(
						'type'     => 'object',
						'required' => true,
					),
					'title'      => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/** { card, page }, each '' when there is no video or photo to show. Both through the site's own render and sanitiser. */
	public static function preview( \WP_REST_Request $request ): \WP_REST_Response {
		$type  = \WP_Block_Type_Registry::get_instance()->get_registered( Block::NAME );
		$attrs = null === $type ? array() : $type->prepare_attributes_for_render( (array) $request['attributes'] );
		$title = html_entity_decode( wp_strip_all_tags( (string) $request['title'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$card  = Cards::markup( '' === trim( $title ) ? __( 'The customer\'s question', 'ai-with-me-case-studies' ) : $title, home_url( '/' ), $attrs );
		// The open card of the "cards" layout, as stack.js leaves it.
		$list = '' === $card ? '' : '<div class="aiwm-cs-list aiwm-cs-list--cards"><ul class="aiwm-cs-items aiwm-cs-stack aiwm-cs-stack--live"><li class="is-open">' . $card . '</li></ul></div>';
		return new \WP_REST_Response(
			array(
				'card' => wp_kses( $list, Cards::allowed_html() ),
				'page' => Block::preview( $attrs ),
			)
		);
	}

	/** One case study's { id, title, link, html }, or the 404 aiwm_cs_not_found. */
	public static function get( \WP_REST_Request $request ): \WP_REST_Response {
		// The path's id only: $request['id'] would also read a query string or a JSON body, so one URL could answer for
		// another post and a shared cache keyed on the URL would keep it.
		$id   = absint( $request->get_url_params()['id'] ?? 0 );
		$body = Related::as_visitor(
			static function () use ( $id ): ?array {
				if ( array( $id ) !== Related::visible( array( $id ), 1 ) ) {
					return null;
				}
				$post = get_post( $id );
				return array(
					'id'    => $id,
					'title' => Block::display_title( $id ),
					'link'  => get_permalink( $post ),
					'html'  => Block::single_html( Block::attrs_of( $post ) ?? array(), $id ),
				);
			}
		);

		$response = null === $body
			? rest_convert_error_to_response( new \WP_Error( 'aiwm_cs_not_found', __( 'No case study here.', 'ai-with-me-case-studies' ), array( 'status' => 404 ) ) )
			: new \WP_REST_Response( $body );
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}
}
