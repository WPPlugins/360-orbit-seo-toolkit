<?php

/**
 * Modul `analysis` (SPEC-seo-toolkit-analysis.md): SEO-Pruefungen und
 * Lesbarkeit im Editor, Ergebnisse in Meta, Spalten in den Beitragslisten.
 *
 * - Kein Ausgabe-Modul: laeuft auch bei Konflikt und Notausschalter (Befund T3).
 * - Eine Umsetzung in PHP (Analyzer, Readability) fuer Editor (REST), Speichern,
 *   Listen und WP-CLI.
 * - Meta: `_wp360_st_focus_keywords` (Liste aus keyword, synonyms als
 *   kommagetrennter Text; ueber REST mit „SEO-Felder bearbeiten“),
 *   `_wp360_st_focus_kw_primary` (normalisiert, fuer doppelte Keywords),
 *   `_wp360_st_seo_score`, `_wp360_st_readability_score` (0-100),
 *   `_wp360_st_seo_light`, `_wp360_st_readability_light` (green, yellow, red;
 *   leer = keine Lesbarkeit fuer diese Sprache) und `_wp360_st_analysis_version`.
 *   Die Ampeln werden gespeichert, weil sie sich nicht aus den Punkten ergeben
 *   (kritische Pruefungen, „Formel allein nie rot“).
 * - Pixel-Laengen misst nur der Editor (Canvas). Nach dem Speichern schickt das
 *   Panel sie mit `store`; ohne Panel (klassischer Editor, WP-CLI, Speichern
 *   per Code) fehlen die beiden Pruefungen in den gespeicherten Werten.
 * - Inhalt: Bloecke und Shortcodes werden aufgeloest; Page-Builder-Seiten
 *   (Elementor, Filter `wp360_st_analysis_render_content`) beim Speichern
 *   ueber `the_content`.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Analysis {

	/** Stand der Pruefungen; aendert er sich, sind gespeicherte Werte veraltet. */
	const VERSION = 1;

	/** Mindestlaenge in Woertern, wenn nichts eingestellt ist. */
	const MIN_WORDS = array(
		'post' => 300,
		'page' => 150,
	);

	const MIN_WORDS_DEFAULT = 300;

	/** Meta-Schluessel ohne Praefix. */
	const KEYWORDS        = 'focus_keywords';
	const PRIMARY         = 'focus_kw_primary';
	const SEO_SCORE       = 'seo_score';
	const SEO_LIGHT       = 'seo_light';
	const READ_SCORE      = 'readability_score';
	const READ_LIGHT      = 'readability_light';
	const VERSION_KEY     = 'analysis_version';

	public static function init() {
		Wp360_Seo_Toolkit_Settings::register_section( 'analysis', self::defaults(), array( __CLASS__, 'sanitize' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ), 99 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'after_save' ), 20, 2 );
		Wp360_Seo_Toolkit_Analysis_Rest::init();
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ), 20 );
		if ( is_admin() ) {
			Wp360_Seo_Toolkit_Analysis_List_Columns::init();
			Wp360_Seo_Toolkit_Analysis_Tab::init();
			Wp360_Seo_Toolkit_Analysis_Classic::init();
		}
	}

	/** @return array Standardwerte. */
	public static function defaults() {
		return array(
			// Inhaltstyp => Mindestlaenge in Woertern (fehlt = MIN_WORDS bzw. 300; 0 = keine).
			'min_words'    => array(),
			// Zielwert der Wiener Sachtextformel (Schulstufe).
			'target_grade' => 10,
			// Inhaltstyp => Analyse an (fehlt = an).
			'post_types'   => array(),
			// Spalten SEO, Lesbarkeit, Indexierung in den Beitragslisten.
			'columns'      => true,
			// Site-Audit woechentlich im Hintergrund (P5).
			'audit_weekly' => true,
		);
	}

	/**
	 * @param array $values Gefuellte Werte.
	 * @return array
	 */
	public static function sanitize( array $values ) {
		$min   = array();
		$types = array();
		foreach ( (array) $values['min_words'] as $type => $words ) {
			if ( is_string( $type ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $type ) && is_numeric( $words ) ) {
				$min[ $type ] = max( 0, min( 5000, (int) $words ) );
			}
		}
		foreach ( (array) $values['post_types'] as $type => $on ) {
			if ( is_string( $type ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $type ) ) {
				$types[ $type ] = (bool) $on;
			}
		}

		return array(
			'min_words'    => $min,
			'target_grade' => max( 4, min( 15, (int) $values['target_grade'] ) ),
			'post_types'   => $types,
			'columns'      => (bool) $values['columns'],
			'audit_weekly' => (bool) ( $values['audit_weekly'] ?? true ),
		);
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * @param string $post_type Inhaltstyp.
	 * @param array  $setting   Einstellung `analysis.min_words`.
	 * @return int
	 */
	public static function min_words( $post_type, array $setting ) {
		if ( isset( $setting[ $post_type ] ) ) {
			return max( 0, (int) $setting[ $post_type ] );
		}

		return self::MIN_WORDS[ $post_type ] ?? self::MIN_WORDS_DEFAULT;
	}

	/**
	 * @param string $post_type Inhaltstyp.
	 * @param array  $setting   Einstellung `analysis.post_types`.
	 * @return bool
	 */
	public static function enabled_for( $post_type, array $setting ) {
		return 'attachment' !== $post_type && ( ! array_key_exists( $post_type, $setting ) || false !== $setting[ $post_type ] );
	}

	/**
	 * Sprache aus einem Locale: de_AT → de. Andere Sprachen bleiben (Lesbarkeit
	 * dann „nicht verfuegbar“).
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function language_code( $locale ) {
		$code = strtolower( substr( (string) $locale, 0, 2 ) );

		return 1 === preg_match( '/^[a-z]{2}$/', $code ) ? $code : 'en';
	}

	/**
	 * Keywords fuer Meta: Liste aus keyword und synonyms (kommagetrennt), leere entfernt, hoechstens 20.
	 *
	 * @param mixed $value Eingabe.
	 * @return array<int, array{keyword: string, synonyms: string}>
	 */
	public static function clean_keywords( $value ) {
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$keyword  = trim( preg_replace( '/\s+/u', ' ', self::strip( (string) ( $item['keyword'] ?? '' ) ) ) );
			$synonyms = (array) ( is_string( $item['synonyms'] ?? null ) ? explode( ',', $item['synonyms'] ) : ( $item['synonyms'] ?? array() ) );
			$synonyms = array_filter( array_map( static fn ( $s ) => trim( preg_replace( '/\s+/u', ' ', self::strip( (string) $s ) ) ), $synonyms ) );
			if ( '' === $keyword ) {
				continue;
			}
			$out[] = array(
				'keyword'  => function_exists( 'mb_substr' ) ? mb_substr( $keyword, 0, 100 ) : substr( $keyword, 0, 100 ),
				'synonyms' => implode( ', ', array_slice( array_values( $synonyms ), 0, 20 ) ),
			);
			if ( count( $out ) >= 20 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * HTML entfernen (wp_strip_all_tags, ohne WordPress strip_tags).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function strip( $text ) {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return wp_strip_all_tags( $text );
		}

		return strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress (Unit-Tests).
	}

	/**
	 * Ergebnis der Pixel-Messung aus dem Editor.
	 *
	 * @param mixed $value good, improve, problem; sonst leer.
	 * @return string
	 */
	public static function px_state( $value ) {
		return in_array( $value, array( 'good', 'improve', 'problem' ), true ) ? $value : '';
	}

	/**
	 * Handlungsbedarf: eine der Ampeln ist rot.
	 *
	 * @param string $seo         SEO-Ampel.
	 * @param string $readability Lesbarkeits-Ampel.
	 * @return bool
	 */
	public static function needs_action( $seo, $readability ) {
		return 'red' === $seo || 'red' === $readability;
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                         */
	/* ---------------------------------------------------------------- */

	/** @return array<int, string> Inhaltstypen mit Analyse (oeffentlich, mit Editor-Feldern). */
	public static function post_types() {
		$setting = (array) Wp360_Seo_Toolkit_Settings::get( 'analysis', 'post_types' );

		return array_values(
			array_filter(
				Wp360_Seo_Toolkit_Editor::post_types( false ),
				static fn ( $type ) => self::enabled_for( $type, $setting )
			)
		);
	}

	public static function register_meta() {
		foreach ( self::post_types() as $type ) {
			register_post_meta(
				$type,
				Wp360_Seo_Toolkit_Fields::PREFIX . self::KEYWORDS,
				array(
					'type'              => 'array',
					'single'            => true,
					'default'           => array(),
					'sanitize_callback' => array( __CLASS__, 'clean_keywords' ),
					'auth_callback'     => array( 'Wp360_Seo_Toolkit_Primary_Term', 'can_edit' ),
					'show_in_rest'      => array(
						'schema' => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'properties'           => array(
									'keyword'  => array( 'type' => 'string' ),
									'synonyms' => array( 'type' => 'string' ),
								),
								'additionalProperties' => false,
							),
						),
					),
				)
			);
		}
	}

	/**
	 * @param WP_Post $post Beitrag.
	 * @return string Sprache (de, en, …): Polylang, WPML, sonst Website.
	 */
	public static function language( WP_Post $post ) {
		$locale = '';
		if ( function_exists( 'pll_get_post_language' ) ) {
			$locale = (string) pll_get_post_language( $post->ID, 'locale' );
		}
		if ( '' === $locale && has_filter( 'wpml_post_language_details' ) ) {
			$details = apply_filters( 'wpml_post_language_details', null, $post->ID );
			$locale  = is_array( $details ) && ! empty( $details['locale'] ) ? (string) $details['locale'] : '';
		}

		return self::language_code( '' !== $locale ? $locale : get_locale() );
	}

	/**
	 * @param WP_Post $post Beitrag.
	 * @return bool Indexierbar nach Feld und Regel des Inhaltstyps (Status und Website-Schalter zaehlen nicht).
	 */
	public static function indexable( WP_Post $post ) {
		return self::index_state( $post )['index'];
	}

	/**
	 * @param WP_Post $post Beitrag.
	 * @return array{index: bool, reason: string}
	 */
	public static function index_state( WP_Post $post ) {
		$decision = Wp360_Seo_Toolkit_Robots::decide(
			array(
				'field'        => get_post_meta( $post->ID, Wp360_Seo_Toolkit_Fields::PREFIX . 'robots', true ),
				'rule_noindex' => Wp360_Seo_Toolkit_Robots::post_type_noindex( $post->post_type ),
			)
		);

		return array(
			'index'  => $decision['index'],
			'reason' => $decision['reason'],
		);
	}

	/**
	 * @param int $post_id Beitrag.
	 * @return array<int, array{keyword: string, synonyms: string}>
	 */
	public static function stored_keywords( $post_id ) {
		return self::clean_keywords( get_post_meta( (int) $post_id, Wp360_Seo_Toolkit_Fields::PREFIX . self::KEYWORDS, true ) );
	}

	/**
	 * Inhalt als HTML mit aufgeloesten Bloecken und Shortcodes.
	 *
	 * @param WP_Post     $target  Beitrag.
	 * @param string|null $content Ungespeicherter Inhalt aus dem Editor; null = gespeicherter.
	 * @return string
	 */
	public static function render_content( WP_Post $target, $content = null ) {
		global $post;
		$previous = $post;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bloecke und Shortcodes erwarten den Beitrag.
		$post = $target;
		setup_postdata( $target );
		// Page-Builder speichern ausserhalb von post_content; der Block-Editor schickt dann leeren Inhalt.
		$stored  = null === $content || '' === trim( (string) $content );
		$builder = 'builder' === get_post_meta( $target->ID, '_elementor_edit_mode', true ) && did_action( 'elementor/loaded' );
		/**
		 * Gespeicherten Inhalt ueber `the_content` rendern (Page-Builder).
		 *
		 * @param bool    $builder Elementor-Seite erkannt.
		 * @param WP_Post $post    Beitrag.
		 */
		$use_filter = $stored && (bool) apply_filters( 'wp360_st_analysis_render_content', $builder, $target );
		$raw        = $use_filter || null === $content ? (string) $target->post_content : (string) $content;
		if ( $use_filter ) {
			$html = (string) apply_filters( 'the_content', $raw );
		} else {
			// Klassischer und alter Inhalt ohne Bloecke: Absaetze wie the_content (wpautop).
			if ( ! has_blocks( $raw ) ) {
				$raw = shortcode_unautop( wpautop( $raw ) );
			}
			$html = do_shortcode( do_blocks( $raw ) );
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$post = $previous;
		if ( $previous instanceof WP_Post ) {
			setup_postdata( $previous );
		} else {
			wp_reset_postdata();
		}

		return $html;
	}

	/**
	 * Andere Beitraege mit demselben Haupt-Keyword.
	 *
	 * @param string $keyword Haupt-Keyword (wie eingegeben).
	 * @param int    $exclude Eigener Beitrag.
	 * @return array<int, array{id: int, title: string, url: string}>
	 */
	public static function duplicates( $keyword, $exclude ) {
		$normalized = Wp360_Seo_Toolkit_Keyword_Matcher::normalize( (string) $keyword );
		if ( '' === $normalized ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'        => self::post_types(),
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'post__not_in'     => array( (int) $exclude ),
				'posts_per_page'   => 5,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'orderby'          => 'date',
				'order'            => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- nur im Editor und beim Speichern.
				'meta_query'       => array(
					array(
						'key'   => Wp360_Seo_Toolkit_Fields::PREFIX . self::PRIMARY,
						'value' => $normalized,
					),
				),
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			// Nur Beitraege, die der Benutzer lesen darf (WP-CLI und Speichern ohne Benutzer: alle).
			if ( is_user_logged_in() && ! current_user_can( 'read_post', $id ) ) {
				continue;
			}
			$out[] = array(
				'id'    => (int) $id,
				'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
				'url'   => (string) get_edit_post_link( $id, 'raw' ),
			);
		}

		return $out;
	}

	/**
	 * Analyse eines Beitrags.
	 *
	 * @param WP_Post $post  Beitrag.
	 * @param array   $edits Ungespeicherte Werte aus dem Editor: title, content, slug, keywords,
	 *                       seo_title, seo_description (aufgeloest), title_px, desc_px.
	 * @return array{seo: array, readability: array, language: string, duplicate: array}
	 */
	public static function run( WP_Post $post, array $edits = array() ) {
		$draft = clone $post;
		if ( isset( $edits['title'] ) && is_string( $edits['title'] ) ) {
			$draft->post_title = $edits['title'];
		}
		$content  = isset( $edits['content'] ) && is_string( $edits['content'] ) ? $edits['content'] : null;
		$keywords = array_key_exists( 'keywords', $edits ) ? self::clean_keywords( $edits['keywords'] ) : self::stored_keywords( $post->ID );
		if ( isset( $edits['seo_title'], $edits['seo_description'] ) && is_string( $edits['seo_title'] ) ) {
			$title       = (string) $edits['seo_title'];
			$description = (string) $edits['seo_description'];
		} else {
			$fields = array();
			foreach ( Wp360_Seo_Toolkit_Editor::PREVIEW_FIELDS as $name ) {
				$fields[ $name ] = get_post_meta( $post->ID, Wp360_Seo_Toolkit_Fields::PREFIX . $name, true );
			}
			$resolved    = Wp360_Seo_Toolkit_Editor::preview_data( $draft, null === $content ? array() : array( 'content' => $content ), $fields );
			$title       = (string) $resolved['title'];
			$description = (string) $resolved['description'];
		}
		$slug = isset( $edits['slug'] ) && is_string( $edits['slug'] ) && '' !== $edits['slug'] ? $edits['slug'] : ( '' !== $post->post_name ? $post->post_name : sanitize_title( $draft->post_title ) );
		$html = self::render_content( $post, $content );
		$language  = self::language( $post );
		$duplicate = $keywords ? self::duplicates( $keywords[0]['keyword'], $post->ID ) : array();

		$seo = Wp360_Seo_Toolkit_Analyzer::analyze(
			array(
				'title'       => $title,
				'description' => $description,
				'slug'        => urldecode( (string) $slug ),
				'html'        => $html,
				'keywords'    => $keywords,
				'language'    => $language,
				'min_words'   => self::min_words( $post->post_type, (array) Wp360_Seo_Toolkit_Settings::get( 'analysis', 'min_words' ) ),
				'home'        => home_url( '/' ),
				'title_px'    => self::px_state( $edits['title_px'] ?? '' ),
				'desc_px'     => self::px_state( $edits['desc_px'] ?? '' ),
				'duplicate'   => $duplicate,
				'indexable'   => self::indexable( $post ),
			)
		);
		$readability = Wp360_Seo_Toolkit_Readability::analyze( $html, $language, array( 'target_grade' => (int) Wp360_Seo_Toolkit_Settings::get( 'analysis', 'target_grade' ) ) );

		return array(
			'seo'         => $seo,
			'readability' => $readability,
			'language'    => $language,
			'duplicate'   => $duplicate,
			'keywords'    => $keywords,
		);
	}

	/**
	 * Analysiert den gespeicherten Stand und schreibt die Ergebnisse in Meta.
	 *
	 * @param WP_Post $post Beitrag.
	 * @param array   $px   title_px, desc_px aus dem Editor (sonst ohne Pixel-Pruefungen).
	 * @return array Ergebnis von run().
	 */
	public static function store( WP_Post $post, array $px = array() ) {
		$result = self::run( $post, array_intersect_key( $px, array_flip( array( 'title_px', 'desc_px' ) ) ) );
		$prefix = Wp360_Seo_Toolkit_Fields::PREFIX;
		if ( $result['keywords'] ) {
			update_post_meta( $post->ID, $prefix . self::PRIMARY, Wp360_Seo_Toolkit_Keyword_Matcher::normalize( $result['keywords'][0]['keyword'] ) );
		} else {
			delete_post_meta( $post->ID, $prefix . self::PRIMARY );
		}
		update_post_meta( $post->ID, $prefix . self::SEO_SCORE, (int) $result['seo']['score'] );
		update_post_meta( $post->ID, $prefix . self::SEO_LIGHT, (string) $result['seo']['light'] );
		if ( $result['readability']['available'] && '' !== $result['readability']['light'] ) {
			update_post_meta( $post->ID, $prefix . self::READ_SCORE, (int) $result['readability']['score'] );
			update_post_meta( $post->ID, $prefix . self::READ_LIGHT, (string) $result['readability']['light'] );
		} else {
			delete_post_meta( $post->ID, $prefix . self::READ_SCORE );
			delete_post_meta( $post->ID, $prefix . self::READ_LIGHT );
		}
		update_post_meta( $post->ID, $prefix . self::VERSION_KEY, self::VERSION );

		return $result;
	}

	/**
	 * Nach dem Speichern (auch ueber REST, nach Meta und Begriffen).
	 *
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function after_save( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}
		self::store( $post );
	}

	/** Reiter „Analyse“ in der Seitenleiste (nur mit „SEO-Felder bearbeiten“). */
	public static function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) || ! in_array( (string) $screen->post_type, self::post_types(), true ) ) {
			return;
		}
		$deps = array( 'wp-plugins', 'wp-data', 'wp-components', 'wp-element', 'wp-hooks', 'wp-api-fetch', 'wp-editor' );
		if ( wp_script_is( 'wp360-st-editor-sidebar', 'enqueued' ) ) {
			$deps[] = 'wp360-st-editor-sidebar';
		}
		wp_enqueue_script( 'wp360-st-analysis-locate', WP360_ST_URL . 'assets/analysis-locate.js', array(), WP360_ST_VERSION, true );
		$deps[] = 'wp360-st-analysis-locate';
		wp_enqueue_script( 'wp360-st-editor-analysis', WP360_ST_URL . 'assets/editor-analysis.js', $deps, WP360_ST_VERSION, true );
		wp_localize_script(
			'wp360-st-editor-analysis',
			'wp360StAnalysis',
			array(
				'path'          => '/' . Wp360_Seo_Toolkit_Editor::REST_NAMESPACE . '/analysis',
				'keywordsField' => self::KEYWORDS,
				'strings'       => self::strings(),
			)
		);
	}

	/**
	 * Texte der Analyse fuer beide Editoren.
	 *
	 * @return array<string, string>
	 */
	public static function strings() {
		return array(
			'analysis'        => __( 'Analysis', '360-orbit-seo-toolkit' ),
			'seo'             => __( 'SEO', '360-orbit-seo-toolkit' ),
			'readability'     => __( 'Readability', '360-orbit-seo-toolkit' ),
			'good'            => __( 'Good', '360-orbit-seo-toolkit' ),
			'improve'         => __( 'Can be improved', '360-orbit-seo-toolkit' ),
			'action'          => __( 'Needs action', '360-orbit-seo-toolkit' ),
			'notAvailable'    => __( 'Not available', '360-orbit-seo-toolkit' ),
			/* translators: %s: score from 0 to 100 */
			'score'           => __( '%s of 100', '360-orbit-seo-toolkit' ),
			'status_good'     => __( 'Good', '360-orbit-seo-toolkit' ),
			'status_improve'  => __( 'Can be improved', '360-orbit-seo-toolkit' ),
			'status_problem'  => __( 'Problem', '360-orbit-seo-toolkit' ),
			'status_info'     => __( 'Note', '360-orbit-seo-toolkit' ),
			'mainKeyword'     => __( 'Main keyword', '360-orbit-seo-toolkit' ),
			'mainKeywordHelp' => __( 'The term people search for to find this page.', '360-orbit-seo-toolkit' ),
			/* translators: %d: number of the keyword */
			'keywordN'        => __( 'Keyword %d', '360-orbit-seo-toolkit' ),
			'synonyms'        => __( 'Synonyms', '360-orbit-seo-toolkit' ),
			'synonymsHelp'    => __( 'Separated by commas; they count like the keyword.', '360-orbit-seo-toolkit' ),
			'addKeyword'      => __( 'Add keyword', '360-orbit-seo-toolkit' ),
			'remove'          => __( 'Remove', '360-orbit-seo-toolkit' ),
			/* translators: %s: keyword */
			'forKeyword'      => __( 'Keyword “%s”', '360-orbit-seo-toolkit' ),
			'duplicate'       => __( 'Main keyword already used in:', '360-orbit-seo-toolkit' ),
			'truncated'       => __( 'Only the first 50,000 words were analysed.', '360-orbit-seo-toolkit' ),
			'languageMissing' => __( 'Readability is not available for the language of this post (German and English only).', '360-orbit-seo-toolkit' ),
			'noText'          => __( 'No text to analyse yet.', '360-orbit-seo-toolkit' ),
			'guideNote'       => __( 'All checks are guide values. The lights show whether something needs attention; 100 points are not the goal.', '360-orbit-seo-toolkit' ),
			'loading'         => __( 'Analysing …', '360-orbit-seo-toolkit' ),
			'updating'        => __( 'Updating …', '360-orbit-seo-toolkit' ),
			'failed'          => __( 'The analysis could not be loaded.', '360-orbit-seo-toolkit' ),
			'showInText'      => __( 'Show in text', '360-orbit-seo-toolkit' ),
			/* translators: 1: number of the passage, 2: number of passages */
			'showNext'        => __( 'Show in text (%1$d of %2$d)', '360-orbit-seo-toolkit' ),
			'notFound'        => __( 'This passage was not found in the editor. It may come from a block, shortcode or page builder that is only filled in when the page is shown.', '360-orbit-seo-toolkit' ),
		);
	}

	/**
	 * Antwort fuer den Editor: Pruefungen mit erklaerendem Satz.
	 *
	 * @param array $result Ergebnis von run().
	 * @return array
	 */
	public static function present( array $result ) {
		$seo_checks = static function ( array $checks ) {
			return array_map(
				static fn ( $check ) => array(
					'id'     => $check['id'],
					'status' => $check['status'],
					'text'   => Wp360_Seo_Toolkit_Analyzer::text( $check ),
					'spots'  => array_values( (array) ( $check['spots'] ?? array() ) ),
				),
				$checks
			);
		};
		$seo         = $result['seo'];
		$readability = $result['readability'];
		$keywords    = array();
		foreach ( $seo['keywords'] as $index => $keyword ) {
			if ( $index > 0 ) {
				$keywords[] = array(
					'keyword' => (string) $keyword['keyword'],
					'checks'  => $seo_checks( $keyword['checks'] ),
				);
			}
		}

		return array(
			'language'    => $result['language'],
			'words'       => (int) $seo['words'],
			'truncated'   => (bool) $seo['truncated'],
			'duplicate'   => $result['duplicate'],
			'seo'         => array(
				'score'  => (int) $seo['score'],
				'light'  => (string) $seo['light'],
				'checks' => $seo_checks( $seo['checks'] ),
			),
			'keywords'    => $keywords,
			'readability' => array(
				'available' => (bool) $readability['available'],
				'score'     => (int) $readability['score'],
				'light'     => (string) $readability['light'],
				'checks'    => array_map(
					static fn ( $check ) => array(
						'id'     => $check['id'],
						'status' => $check['status'],
						'text'   => Wp360_Seo_Toolkit_Readability::text( $check ),
						'spots'  => array_values( (array) ( $check['spots'] ?? array() ) ),
					),
					$readability['checks']
				),
			),
		);
	}
}
