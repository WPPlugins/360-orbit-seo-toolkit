<?php

/**
 * FAQ-Block `wp360-seo-toolkit/faq` (SPEC-seo-toolkit-schema.md, Abschnitt 2).
 *
 * - Sichtbar als `<details><summary>` (aufklappbar ohne Skript); das Markup
 *   steht fest im Inhalt (statisches save()), bleibt also bei Konflikt und
 *   nach dem Deaktivieren sichtbar. Die Fragen stehen zusaetzlich als
 *   Attribute im Block-Kommentar, daraus liest das Schema.
 * - Schema: Die WebPage wird zusaetzlich `FAQPage` mit `mainEntity` auf die
 *   Fragen (`{url}#faq-{n}`); nur mit mindestens einer Frage.
 * - Hinweis im Block: Google zeigt FAQ-Rich-Results nur noch fuer wenige Websites.
 *
 * questions() und nodes() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Faq {

	const BLOCK = 'wp360-seo-toolkit/faq';

	/** Erlaubtes HTML in Antworten (auch im JSON-LD). */
	const ALLOWED = array(
		'a'      => array( 'href' => true ),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'br'     => array(),
		'p'      => array(),
		'ul'     => array(),
		'ol'     => array(),
		'li'     => array(),
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Fragen aus geparsten Bloecken, auch verschachtelt (Gruppen, Spalten). Reine Logik.
	 *
	 * @param array<int, array> $blocks Ergebnis von parse_blocks().
	 * @return array<int, array{question: string, answer: string}> Roh (noch nicht bereinigt).
	 */
	public static function questions( array $blocks ) {
		$out = array();
		foreach ( $blocks as $block ) {
			if ( self::BLOCK === ( $block['blockName'] ?? '' ) ) {
				foreach ( (array) ( $block['attrs']['items'] ?? array() ) as $item ) {
					$question = trim( (string) ( $item['question'] ?? '' ) );
					$answer   = trim( (string) ( $item['answer'] ?? '' ) );
					if ( '' !== $question && '' !== $answer ) {
						$out[] = array(
							'question' => $question,
							'answer'   => $answer,
						);
					}
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$out = array_merge( $out, self::questions( (array) $block['innerBlocks'] ) );
			}
		}

		return $out;
	}

	/**
	 * Question-Knoten. Reine Logik.
	 *
	 * @param array<int, array{question: string, answer: string}> $questions Bereinigte Fragen.
	 * @param string                                              $url       Adresse der Seite.
	 * @return array<int, array>
	 */
	public static function nodes( array $questions, $url ) {
		$nodes = array();
		foreach ( array_values( $questions ) as $index => $item ) {
			$nodes[] = array(
				'@type'          => 'Question',
				'@id'            => $url . '#faq-' . ( $index + 1 ),
				'position'       => $index + 1,
				'name'           => (string) $item['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => (string) $item['answer'],
				),
			);
		}

		return $nodes;
	}

	/**
	 * Bereinigte Fragen eines Beitrags.
	 *
	 * @param WP_Post $post Beitrag.
	 * @return array<int, array{question: string, answer: string}>
	 */
	public static function for_post( WP_Post $post ) {
		if ( ! has_block( self::BLOCK, $post ) ) {
			return array();
		}
		$out = array();
		foreach ( self::questions( parse_blocks( $post->post_content ) ) as $item ) {
			$question = trim( wp_strip_all_tags( $item['question'] ) );
			$answer   = trim( wp_kses( $item['answer'], self::ALLOWED ) );
			if ( '' !== $question && '' !== $answer ) {
				$out[] = array(
					'question' => $question,
					'answer'   => $answer,
				);
			}
		}

		return $out;
	}

	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'wp360-st-faq-block', WP360_ST_URL . 'assets/faq-block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components' ), WP360_ST_VERSION, true );
		wp_localize_script(
			'wp360-st-faq-block',
			'wp360StFaq',
			array(
				'name'    => self::BLOCK,
				'strings' => array(
					'title'       => __( 'FAQ (SEO Toolkit)', '360-orbit-seo-toolkit' ),
					'description' => __( 'Questions and answers that open on click, with FAQPage schema.', '360-orbit-seo-toolkit' ),
					'question'    => __( 'Question', '360-orbit-seo-toolkit' ),
					'answer'      => __( 'Answer', '360-orbit-seo-toolkit' ),
					'add'         => __( 'Add question', '360-orbit-seo-toolkit' ),
					'remove'      => __( 'Remove question', '360-orbit-seo-toolkit' ),
					'note'        => __( 'Google no longer shows FAQ rich results in search (since May 2026). The marked-up questions still help visitors, other search engines and AI services that summarise answers.', '360-orbit-seo-toolkit' ),
				),
			)
		);
		register_block_type(
			self::BLOCK,
			array(
				'api_version'   => 3,
				'editor_script' => 'wp360-st-faq-block',
				'attributes'    => array(
					'items' => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
				'supports'      => array(
					'html'    => false,
					'anchor'  => true,
					'spacing' => array( 'margin' => true ),
				),
			)
		);
	}
}
