<?php
/**
 * The core check: a core new enough, with its record of AI writes, gets the feature, registered and off by default;
 * anything else is named in a notice and nothing is hooked.
 *
 * @package AIWithMeCaseStudies
 */

use AIWithMe\Features;
use AIWithMeCaseStudies\Block;
use AIWithMeCaseStudies\Cards;
use AIWithMeCaseStudies\ListBlock;
use AIWithMeCaseStudies\Location;
use AIWithMeCaseStudies\Plugin;
use AIWithMeCaseStudies\Related;
use AIWithMeCaseStudies\Tools;
use AIWithMeCaseStudies\VideoSchema;

class PluginTest extends WP_UnitTestCase {

	public function test_the_feature_asks_for_contract_4(): void {
		$this->assertSame( 4, Plugin::MIN_CORE_CONTRACT );
	}

	public function test_a_core_of_contract_4_with_writes_has_no_problem(): void {
		$this->assertNull( Plugin::problem( 4, true ) );
	}

	public function test_a_core_before_contract_4_is_named(): void {
		$this->assertStringContainsString( 'feature contract version 4', (string) Plugin::problem( 3, true ) );
	}

	public function test_no_core_names_ai_with_me(): void {
		$this->assertStringContainsString( 'needs AI With Me', (string) Plugin::problem( null, true ) );
	}

	public function test_a_core_without_writes_names_the_version_needed(): void {
		$this->assertStringContainsString( 'AI With Me 0.4.16 or later', (string) Plugin::problem( 4, false ) );
	}

	public function test_the_pinned_core_has_its_writes_record(): void {
		$this->assertTrue( Plugin::has_writes() );
		$this->assertNull( Plugin::problem( Plugin::core_contract(), Plugin::has_writes() ) );
	}

	public function test_case_studies_registered_its_update_checker(): void {
		$this->assertTrue( method_exists( '\AIWithMe\Updates\Checker', 'register_for' ), 'the pinned core has the registration method' );
		$this->assertSame( 'ai-with-me-case-studies/ai-with-me-case-studies.php', plugin_basename( AIWM_CASE_STUDIES_FILE ) );
		// Core registers a slug once, so a refusal here means Case Studies already holds it.
		$this->assertFalse(
			\AIWithMe\Updates\Checker::register_for( AIWM_CASE_STUDIES_FILE, 'ai-with-me-case-studies', 'https://ai-with-me.com/updates/ai-with-me-case-studies.json' ),
			'Case Studies registered itself on plugins_loaded'
		);
		// What it registered: core keeps the checker private, so it is read as core holds it.
		$checkers = new \ReflectionProperty( '\AIWithMe\Updates\Checker', 'checkers' );
		$checkers->setAccessible( true );
		$ours = $checkers->getValue()['ai-with-me-case-studies'] ?? null;
		$this->assertNotNull( $ours );
		$url = new \ReflectionProperty( $ours, 'manifest_url' );
		$url->setAccessible( true );
		$this->assertSame( 'https://ai-with-me.com/updates/ai-with-me-case-studies.json', $url->getValue( $ours ), 'the manifest it checks is its own' );
	}

	public function test_with_the_pinned_core_the_feature_is_registered_and_off(): void {
		$feature = array_values( array_filter( Features::all(), static fn( $f ) => Tools::FEATURE === $f['id'] ) )[0] ?? null;
		$this->assertNotNull( $feature, 'the case-studies feature registered' );
		$this->assertSame( 'Case studies', $feature['label'] );
		$this->assertSame( 'Let this app write and change video case-study drafts. It never publishes them.', $feature['consent'] );
		$this->assertSame( 'ai-with-me-case-studies/ai-with-me-case-studies.php|case-studies', Features::switch_key( Tools::FEATURE ) );
		delete_option( Features::OPTION );
		$this->assertFalse( Features::is_on( Tools::FEATURE ), 'an add-on starts switched off' );
		foreach ( array_keys( Tools::handlers() ) as $name ) {
			$this->assertNotNull( wp_get_ability( $name ), $name );
		}
		$this->assertSame( array( Tools::DRAFT, Tools::UPDATE ), array_keys( Tools::handlers() ) );
	}

	public function test_a_problem_shows_the_notice_and_hooks_nothing(): void {
		$hooks = array(
			array( 'aiwm_register_features', array( Plugin::class, 'register' ) ),
			array( 'init', array( Cards::class, 'register' ) ),
			array( 'init', array( Block::class, 'register' ) ),
			array( 'init', array( ListBlock::class, 'register' ) ),
			array( 'init', array( Location::class, 'register' ) ),
			array( 'admin_init', array( Location::class, 'upgrade_020' ) ),
			array( 'wp_loaded', array( Location::class, 'forget_archive_rules' ) ),
			array( 'rest_aiwm_location_query', array( Location::class, 'rest_query' ) ),
			array( 'rest_prepare_aiwm_location', array( Location::class, 'rest_prepare' ) ),
			array( 'rest_term_search_query', array( Location::class, 'rest_search' ) ),
			array( 'wp_after_insert_post', array( Location::class, 'sync' ) ),
			array( 'posts_where', array( Related::class, 'where' ) ),
			array( 'clean_post_cache', array( Related::class, 'forget' ) ),
			array( 'wp', array( VideoSchema::class, 'reset' ) ),
		);
		foreach ( $hooks as $hook ) {
			remove_action( $hook[0], $hook[1] );
		}
		$problem = (string) Plugin::problem( 3, true );
		Plugin::hook( $problem );
		foreach ( $hooks as $hook ) {
			$this->assertFalse( has_action( $hook[0], $hook[1] ), $hook[0] );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		do_action( 'admin_notices' );
		$this->assertStringContainsString( esc_html( $problem ), (string) ob_get_clean() );

		Plugin::hook( null );
		foreach ( $hooks as $hook ) {
			$this->assertNotFalse( has_action( $hook[0], $hook[1] ), $hook[0] );
		}
	}
}
