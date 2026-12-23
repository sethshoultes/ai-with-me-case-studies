<?php
/**
 * Plugin Name:       AI With Me Case Studies
 * Plugin URI:        https://ai-with-me.com
 * Description:       Lets AI apps draft video case-study blog posts in one template. An add-on for AI With Me.
 * Version:           0.6.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Requires Plugins:  ai-with-me
 * Author:            Seth Shoultes
 * Author URI:        https://sethshoultes.com
 * License:           GPL-2.0-or-later
 * Text Domain:       ai-with-me-case-studies
 * Update URI:        https://ai-with-me.com/
 *
 * The shape of the Tasks add-on's ai-with-me-tasks.php.
 *
 * @package AIWithMeCaseStudies
 */

defined( 'ABSPATH' ) || exit;

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'AI With Me Case Studies needs PHP 8.1 or newer and has not loaded.', 'ai-with-me-case-studies' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'AIWM_CASE_STUDIES_FILE', __FILE__ );

require_once __DIR__ . '/src/Photos.php';
require_once __DIR__ . '/src/Video.php';
require_once __DIR__ . '/src/Block.php';
require_once __DIR__ . '/src/Stills.php';
require_once __DIR__ . '/src/Editor.php';
require_once __DIR__ . '/src/Location.php';
require_once __DIR__ . '/src/Related.php';
require_once __DIR__ . '/src/Cards.php';
require_once __DIR__ . '/src/ListBlock.php';
require_once __DIR__ . '/src/VideoSchema.php';
require_once __DIR__ . '/src/Rest.php';
require_once __DIR__ . '/src/Fields.php';
require_once __DIR__ . '/src/Tools.php';
require_once __DIR__ . '/src/Plugin.php';

\AIWithMeCaseStudies\Plugin::boot();
