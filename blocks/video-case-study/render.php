<?php
/**
 * The block's render file. Block::output() runs Block::render(), which escapes every value, through
 * Cards::allowed_html() as a second net (it keeps the single view's tabindex, which wp_kses_post would drop), then adds
 * the post's VideoObject as JSON-LD that can't close its script tag.
 *
 * @package AIWithMeCaseStudies
 *
 * @var array    $attributes The block's attributes.
 * @var WP_Block $block      The block instance, whose context holds the post it renders for.
 */

defined( 'ABSPATH' ) || exit;

echo \AIWithMeCaseStudies\Block::output( $attributes, (int) ( $block->context['postId'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() inside output(), plus JSON-LD from wp_json_encode() with JSON_HEX_TAG.
