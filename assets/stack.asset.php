<?php
/**
 * stack.js's script dependencies (no build step, so this file is written by hand): the video block's click-to-load
 * script, as register_block_type() names the block's viewScript, so the open card's video plays in place on a page
 * that has no single video block.
 *
 * @package AIWithMeCaseStudies
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'ai-with-me-case-studies-video-case-study-view-script' ),
	'version'      => '0.5.1',
);
