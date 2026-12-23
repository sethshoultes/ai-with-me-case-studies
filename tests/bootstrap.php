<?php
/**
 * PHPUnit bootstrap for the wp-env tests container.
 *
 * @package AIWithMeCaseStudies
 */

$aiwm_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: '/wordpress-phpunit';

require_once dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $aiwm_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		// Core requires the MCP Adapter, and this plugin requires core, so they load in that order as active dependencies.
		require WP_PLUGIN_DIR . '/mcp-adapter/mcp-adapter.php';
		require WP_PLUGIN_DIR . '/ai-with-me/ai-with-me.php';
		require dirname( __DIR__ ) . '/ai-with-me-case-studies.php';
	}
);

// Core attributes a feature to the active plugin that registered it, so this one has to read as active.
tests_add_filter(
	'option_active_plugins',
	static fn( $active ) => array_values( array_unique( array_merge( (array) $active, array( 'ai-with-me-case-studies/ai-with-me-case-studies.php' ) ) ) )
);

// No test reaches YouTube: a saved case study asks it for the video's picture (Stills). StillsTest answers for it.
tests_add_filter(
	'pre_http_request',
	static fn( $pre, $args, $url ) => str_starts_with( $url, 'https://i.ytimg.com/' ) ? new WP_Error( 'no_network', 'not in a test' ) : $pre,
	10,
	3
);

require $aiwm_tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/Support/McpRequests.php';
require __DIR__ . '/Support/CaseStudies.php';
