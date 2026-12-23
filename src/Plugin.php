<?php
/**
 * Checks that the loaded AI With Me can take the case-studies feature, or says why it cannot. The shape of the
 * Tasks add-on's src/Plugin.php (boot, start, the contract check), plus a check for core's record of AI writes
 * (\AIWithMe\Abilities\Writes::wrap, AI With Me 0.4.16 or later), which the drafts are written through.
 * With a core that can take it, the block, its location taxonomy and the feature register; the consent line is the
 * one said after core's "Case studies:" label on the Allow screen.
 *
 * @package AIWithMeCaseStudies
 */

namespace AIWithMeCaseStudies;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** The feature contract version the Tasks add-on asks for; this add-on asks for the same. */
	public const MIN_CORE_CONTRACT = 4;

	/**
	 * The class (the block's "Additional CSS class") that marks a block as a review note: words for whoever reviews a
	 * test copy of a page, never for a live site's visitors. Such a block prints only on a site that turns notes on.
	 */
	public const REVIEW_NOTE = 'aiwm-cs-review-note';

	/** The filter that answers whether review notes print; its default is the AIWM_CS_REVIEW_NOTES constant, else off. */
	public const REVIEW_NOTES_FILTER = 'ai_with_me_case_studies_review_notes';

	public static function boot(): void {
		add_action( 'plugins_loaded', array( self::class, 'start' ) );
	}

	/** On plugins_loaded. */
	public static function start(): void {
		self::register_updates();
		self::hook( self::problem( self::core_contract(), self::has_writes() ) );
	}

	/**
	 * Joins core's signed update check, as Memory and Agent sign-in do. It does not depend on the feature contract, so a
	 * site whose core is too old for the feature still gets the update that may fix it. Core 0.1.x has a Checker without
	 * register_for and the wordpress.org build has none, so both are guarded; a refusal needs no message.
	 */
	private static function register_updates(): void {
		if ( class_exists( '\AIWithMe\Updates\Checker' ) && method_exists( '\AIWithMe\Updates\Checker', 'register_for' ) ) {
			\AIWithMe\Updates\Checker::register_for( AIWM_CASE_STUDIES_FILE, 'ai-with-me-case-studies', 'https://ai-with-me.com/updates/ai-with-me-case-studies.json' );
		}
	}

	/** With no problem, hooks the scroller's assets, the two blocks, the location taxonomy and its upgrade, the case-study query and the feature; with one, shows it and hooks nothing. */
	public static function hook( ?string $problem ): void {
		// Whatever core can take: a review note never reaches a live site's visitors.
		add_filter( 'render_block', array( self::class, 'review_note' ), 10, 2 );
		if ( null === $problem ) {
			add_action( 'init', array( Cards::class, 'register' ) ); // Before the blocks, whose styles list the scroller's.
			add_action( 'init', array( Block::class, 'register' ) );
			add_action( 'wp', array( Block::class, 'reset_single' ) );
			Editor::register();
			add_action( 'wp', array( VideoSchema::class, 'reset' ) );
			add_action( 'init', array( ListBlock::class, 'register' ) );
			add_action( 'rest_api_init', array( Rest::class, 'register' ) );
			add_action( 'init', array( Location::class, 'register' ) );
			add_action( 'admin_init', array( Location::class, 'upgrade_020' ) );
			add_filter( 'rest_' . Location::TAXONOMY . '_query', array( Location::class, 'rest_query' ), 10, 2 );
			add_filter( 'rest_prepare_' . Location::TAXONOMY, array( Location::class, 'rest_prepare' ), 10, 2 );
			add_filter( 'rest_term_search_query', array( Location::class, 'rest_search' ), 10, 2 );
			add_action( 'wp_loaded', array( Location::class, 'forget_archive_rules' ) );
			add_action( 'wp_after_insert_post', array( Location::class, 'sync' ) );
			add_action( 'wp_after_insert_post', array( Stills::class, 'save' ), 10, 2 );
			add_filter( 'posts_where', array( Related::class, 'where' ), 10, 2 );
			add_action( 'clean_post_cache', array( Related::class, 'forget' ), 10, 2 );
			add_action( 'aiwm_register_features', array( self::class, 'register' ) );
			return;
		}
		add_action(
			'admin_notices',
			static function () use ( $problem ) {
				if ( current_user_can( 'activate_plugins' ) ) {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $problem ) );
				}
			}
		);
	}

	/** @return int|null The feature contract version of the AI With Me that is loaded, or null when it is not. */
	public static function core_contract(): ?int {
		return defined( 'AIWithMe\Features::CONTRACT' ) ? \AIWithMe\Features::CONTRACT : null;
	}

	/** Whether the loaded core has its record of AI writes, through which drafts show under More and can be undone. */
	public static function has_writes(): bool {
		return method_exists( '\AIWithMe\Abilities\Writes', 'wrap' );
	}

	/** What is wrong with a core of this contract version (null: not loaded) and writes record, or null when there is nothing. */
	public static function problem( ?int $contract, bool $has_writes ): ?string {
		if ( null === $contract ) {
			return __( 'AI With Me Case Studies needs AI With Me, which is not active, and has not added its feature. Install and activate AI With Me.', 'ai-with-me-case-studies' );
		}
		if ( $contract < self::MIN_CORE_CONTRACT ) {
			/* translators: %d: a feature contract version. */
			return sprintf( __( 'AI With Me Case Studies needs an AI With Me with feature contract version %d or later, and has not added its feature. Update AI With Me.', 'ai-with-me-case-studies' ), self::MIN_CORE_CONTRACT );
		}
		if ( ! $has_writes ) {
			return __( 'AI With Me Case Studies needs AI With Me 0.4.16 or later, and has not added its feature. Update AI With Me.', 'ai-with-me-case-studies' );
		}
		return null;
	}

	/** Whether review notes print: only where the site turns them on (AIWM_CS_REVIEW_NOTES, or the filter). Off by default. */
	public static function review_notes_on(): bool {
		return (bool) apply_filters( self::REVIEW_NOTES_FILTER, defined( 'AIWM_CS_REVIEW_NOTES' ) && true === constant( 'AIWM_CS_REVIEW_NOTES' ) );
	}

	/**
	 * On render_block: a block marked as a review note (REVIEW_NOTE among its classes) prints nothing unless review notes
	 * are on. Every other block passes as it is.
	 *
	 * @param string $content The block's markup.
	 * @param array  $block   The parsed block.
	 */
	public static function review_note( $content, $block ) {
		$class = is_array( $block ) && isset( $block['attrs']['className'] ) && is_string( $block['attrs']['className'] ) ? $block['attrs']['className'] : '';
		if ( '' === $class || ! in_array( self::REVIEW_NOTE, preg_split( '/\s+/', trim( $class ) ), true ) ) {
			return $content;
		}
		return self::review_notes_on() ? $content : '';
	}

	/** On aiwm_register_features. */
	public static function register(): void {
		\AIWithMe\Features::register(
			array(
				'id'         => Tools::FEATURE,
				'contract'   => self::MIN_CORE_CONTRACT,
				'label'      => __( 'Case studies', 'ai-with-me-case-studies' ),
				'consent'    => __( 'Let this app write and change video case-study drafts. It never publishes them.', 'ai-with-me-case-studies' ),
				'tools_file' => dirname( AIWM_CASE_STUDIES_FILE ) . '/tools/case-studies.tools.json',
				'tools'      => Tools::handlers(),
			)
		);
	}
}
