<?php
/**
 * The block's render file. Block::render escapes every value; wp_kses_post is a second net on its output.
 *
 * @package AIWithMeCaseStudies
 *
 * @var array $attributes The block's attributes.
 */

defined( 'ABSPATH' ) || exit;

echo wp_kses_post( \AIWithMeCaseStudies\Block::render( $attributes ) );
