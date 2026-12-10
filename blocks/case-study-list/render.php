<?php
/**
 * The list block's render file. ListBlock::render escapes every value; Cards::allowed_html() is the second net, and
 * keeps the scroll region's tabindex, which wp_kses_post would drop.
 *
 * @package AIWithMeCaseStudies
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

echo wp_kses( \AIWithMeCaseStudies\ListBlock::render( $attributes ), \AIWithMeCaseStudies\Cards::allowed_html() );
