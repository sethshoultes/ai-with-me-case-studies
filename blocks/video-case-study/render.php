<?php
/**
 * The block's render file. Block::render escapes every value; Cards::allowed_html() is the second net, and keeps the
 * single view's tabindex, which wp_kses_post would drop.
 *
 * @package AIWithMeCaseStudies
 *
 * @var array    $attributes The block's attributes.
 * @var WP_Block $block      The block instance, whose context holds the post it renders for.
 */

defined( 'ABSPATH' ) || exit;

echo wp_kses( \AIWithMeCaseStudies\Block::render( $attributes, (int) ( $block->context['postId'] ?? 0 ) ), \AIWithMeCaseStudies\Cards::allowed_html() );
