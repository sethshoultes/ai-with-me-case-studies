<?php
/**
 * The main file's header: what WordPress, the updater and the release read from it.
 *
 * @package AIWithMeCaseStudies
 */

class MainFileTest extends WP_UnitTestCase {

	private const ROOT = __DIR__ . '/../..';

	public function test_the_header_holds_the_release_values(): void {
		$head = get_file_data(
			self::ROOT . '/ai-with-me-case-studies.php',
			array(
				'name'        => 'Plugin Name',
				'description' => 'Description',
				'version'     => 'Version',
				'wp'          => 'Requires at least',
				'php'         => 'Requires PHP',
				'requires'    => 'Requires Plugins',
				'license'     => 'License',
				'domain'      => 'Text Domain',
				'update'      => 'Update URI',
			)
		);
		$this->assertSame(
			array(
				'name'        => 'AI With Me Case Studies',
				'description' => 'Lets AI apps draft video case-study blog posts in one template. An add-on for AI With Me.',
				'version'     => '0.1.0',
				'wp'          => '6.9',
				'php'         => '8.1',
				'requires'    => 'ai-with-me',
				'license'     => 'GPL-2.0-or-later',
				'domain'      => 'ai-with-me-case-studies',
				'update'      => 'https://ai-with-me.com/',
			),
			$head
		);
	}

	public function test_the_main_file_names_itself(): void {
		$this->assertSame( realpath( self::ROOT . '/ai-with-me-case-studies.php' ), realpath( AIWM_CASE_STUDIES_FILE ) );
	}
}
