<?php

/**
 * Modul `import` (SPEC-seo-toolkit-import.md): Umstieg von Yoast, Rank Math,
 * All in One SEO (4.x und 3.x), SEOPress, The SEO Framework, Slim SEO und
 * Weiterleitungen aus Redirection mit Probelauf, Paketen, Fortsetzen, Bericht und Rueckgaengig.
 *
 * - Kein Ausgabe-Modul: laeuft auch bei Konflikt und Notausschalter.
 * - Probelauf und Import laufen durch denselben Code; nur das Schreiben
 *   entfaellt. Deshalb nennt der Probelauf dieselben Mengen wie der Import.
 * - Pakete zu 100 Objekten, Merker mit Lauf-ID in `wp360_st_import_run`
 *   (ohne Autoload); Blaettern per Keyset (letzte ID).
 * - Vorhandene Toolkit-Werte bleiben ohne „ueberschreiben“ (belegt =
 *   metadata_exists(), nicht get_post_meta(), das den angemeldeten Standard liefert).
 * - Ein Feld wird nur uebernommen, wenn sein Modul laeuft (meta fuer die
 *   Felder und den noindex-Merker, analysis fuer Keywords, schema fuer
 *   Hauptkategorie und Schema-Typ, redirects fuer Weiterleitungen).
 * - Nach dem Import und nach Rueckgaengig laeuft die Analyse fuer jeden
 *   betroffenen Beitrag (sonst „Nicht analysiert“ bzw. alte Ampeln).
 * - Fremde Daten werden nie geschrieben oder geloescht.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import {

	/** Objekte je Paket. */
	const BATCH = 100;

	/** Protokollzeilen je Schritt beim Rueckgaengigmachen. */
	const UNDO_BATCH = 200;

	/** Laufender bzw. zuletzt gelaufener Durchgang (ohne Autoload). */
	const RUN_OPTION = 'wp360_st_import_run';

	/** Letzter echter Import (fuer Rueckgaengig, ohne Autoload). */
	const LAST_OPTION = 'wp360_st_import_last';

	const NONCE = 'wp360_st_import';

	/** Objektart je Bereich. */
	const OBJECT_TYPES = array(
		'posts' => 'post',
		'terms' => 'term',
		'users' => 'user',
	);

	/** @var array<string, Wp360_Seo_Toolkit_Import_Source>|null */
	private static $sources = null;

	/** @var array|null Zaehlung der Quellen in diesem Aufruf. */
	private static $detected = null;

	public static function init() {
		if ( is_admin() ) {
			Wp360_Seo_Toolkit_Import_Tab::init();
			add_action( 'admin_init', array( __CLASS__, 'ensure' ) );
			add_filter( 'wp360_st_module_status', array( __CLASS__, 'status' ), 10, 2 );
		}
	}

	public static function ensure() {
		Wp360_Seo_Toolkit_Import_Log::ensure();
	}

	/** @return array<string, Wp360_Seo_Toolkit_Import_Source> Kennung => Quelle. */
	public static function sources() {
		if ( null === self::$sources ) {
			self::$sources = array(
				'yoast'       => new Wp360_Seo_Toolkit_Import_Source_Yoast(),
				'rank-math'   => new Wp360_Seo_Toolkit_Import_Source_Rank_Math(),
				'aioseo'      => new Wp360_Seo_Toolkit_Import_Source_Aioseo(),
				'seopress'    => new Wp360_Seo_Toolkit_Import_Source_Seopress(),
				'tsf'         => new Wp360_Seo_Toolkit_Import_Source_Tsf(),
				'slim-seo'    => new Wp360_Seo_Toolkit_Import_Source_Slim_Seo(),
				'redirection' => new Wp360_Seo_Toolkit_Import_Source_Redirection(),
			);
		}

		return self::$sources;
	}

	/**
	 * Gefundene Quellen mit Zaehlung (auch deaktivierte oder geloeschte Plugins).
	 *
	 * @return array<string, array{name: string, active: bool, counts: array<string, int>}>
	 */
	public static function detected() {
		if ( null !== self::$detected ) {
			return self::$detected;
		}
		self::$detected = array();
		foreach ( self::sources() as $slug => $source ) {
			$counts = $source->detect();
			if ( array_sum( $counts ) > 0 ) {
				$recent                  = array_intersect_key( (array) get_option( 'recently_activated', array() ), array_flip( $source->basenames() ) );
				self::$detected[ $slug ] = array(
					'name'        => $source->name(),
					'active'      => $source->active(),
					'deactivated' => $recent ? (int) max( $recent ) : 0,
					'counts'      => $counts,
				);
			}
		}

		return self::$detected;
	}

	/**
	 * Zaehlung als Text („12 posts and pages, 3 redirects, settings“).
	 *
	 * @param array<string, int> $counts Zaehlung einer Quelle.
	 * @return string
	 */
	public static function summary( array $counts ) {
		$parts = array();
		$texts = array(
			/* translators: %s: number */
			'posts'     => _n_noop( '%s post or page', '%s posts and pages', '360-orbit-seo-toolkit' ),
			/* translators: %s: number */
			'terms'     => _n_noop( '%s category or tag', '%s categories and tags', '360-orbit-seo-toolkit' ),
			/* translators: %s: number */
			'users'     => _n_noop( '%s author', '%s authors', '360-orbit-seo-toolkit' ),
			/* translators: %s: number */
			'redirects' => _n_noop( '%s redirect', '%s redirects', '360-orbit-seo-toolkit' ),
		);
		foreach ( $texts as $area => $text ) {
			$n = (int) ( $counts[ $area ] ?? 0 );
			if ( $n > 0 ) {
				$parts[] = sprintf( translate_nooped_plural( $text, $n, '360-orbit-seo-toolkit' ), number_format_i18n( $n ) );
			}
		}
		if ( ! empty( $counts['settings'] ) ) {
			$parts[] = __( 'settings', '360-orbit-seo-toolkit' );
		}

		return implode( ', ', $parts );
	}

	/**
	 * Vorschlag: die aktive Quelle, sonst die zuletzt deaktivierte (WordPress merkt
	 * sich das eine Woche lang), sonst die mit den meisten Daten. Reine Logik.
	 *
	 * @param array $detected Ergebnis von detected().
	 * @return string Kennung oder leer.
	 */
	public static function suggest( array $detected ) {
		$best  = '';
		$score = -1;
		foreach ( $detected as $slug => $entry ) {
			$value = array( ! empty( $entry['active'] ) ? 1 : 0, (int) ( $entry['deactivated'] ?? 0 ), array_sum( (array) $entry['counts'] ) );
			if ( -1 === $score || $value > $score ) {
				$best  = (string) $slug;
				$score = $value;
			}
		}

		return $best;
	}

	/**
	 * Kurzstatus in der Uebersicht.
	 *
	 * @param string $status Bisher.
	 * @param string $id     Modul.
	 * @return string
	 */
	public static function status( $status, $id ) {
		if ( 'import' !== $id ) {
			return $status;
		}
		$last = self::last();
		if ( $last && empty( $last['undone'] ) ) {
			/* translators: 1: name of the SEO plugin, 2: date */
			return sprintf( __( 'Imported from %1$s on %2$s', '360-orbit-seo-toolkit' ), $last['name'], wp_date( get_option( 'date_format' ), (int) $last['finished'] ) );
		}

		return $status;
	}

	/* ---------------------------------------------------------------- */
	/* Lauf                                                              */
	/* ---------------------------------------------------------------- */

	/** @return array|null Zustand des laufenden oder zuletzt gelaufenen Durchgangs. */
	public static function state() {
		$state = get_option( self::RUN_OPTION );

		return is_array( $state ) && ! empty( $state['id'] ) ? $state : null;
	}

	/** @return array|null Letzter echter Import, solange er rueckgaengig gemacht werden kann. */
	public static function last() {
		$last = get_option( self::LAST_OPTION );
		if ( ! is_array( $last ) || empty( $last['id'] ) ) {
			return null;
		}
		if ( (int) $last['finished'] < time() - Wp360_Seo_Toolkit_Import_Log::KEEP_DAYS * DAY_IN_SECONDS ) {
			return null;
		}

		return $last;
	}

	/**
	 * Bereiche aus einer Eingabe. Reine Logik.
	 *
	 * @param mixed $areas Liste oder kommagetrennt; leer = alle.
	 * @return array<int, string>
	 */
	public static function clean_areas( $areas ) {
		$areas = is_array( $areas ) ? $areas : ( '' === trim( (string) $areas ) ? array() : explode( ',', (string) $areas ) );
		$areas = array_map( static fn ( $area ) => strtolower( trim( (string) $area ) ), $areas );

		return $areas ? array_values( array_intersect( Wp360_Seo_Toolkit_Import_Source::AREAS, $areas ) ) : Wp360_Seo_Toolkit_Import_Source::AREAS;
	}

	/**
	 * Neuen Durchgang beginnen.
	 *
	 * @param string $source    Kennung der Quelle.
	 * @param array  $options   dry (bool), overwrite (bool), areas (Liste).
	 * @return array|WP_Error Zustand.
	 */
	public static function start( $source, array $options ) {
		$sources = self::sources();
		if ( ! isset( $sources[ $source ] ) ) {
			return new WP_Error( 'source', __( 'Unknown source.', '360-orbit-seo-toolkit' ) );
		}
		$areas = self::clean_areas( $options['areas'] ?? array() );
		if ( ! $areas ) {
			return new WP_Error( 'areas', __( 'Please choose at least one area.', '360-orbit-seo-toolkit' ) );
		}
		if ( ! Wp360_Seo_Toolkit_Import_Log::ensure() ) {
			return new WP_Error( 'table', __( 'The import log table could not be created.', '360-orbit-seo-toolkit' ) );
		}
		$dry     = ! empty( $options['dry'] );
		$current = self::state();
		// Ein abgebrochener Import hat schon geschrieben: erst fortsetzen oder rueckgaengig machen,
		// sonst verlöre ein neuer Lauf sein Protokoll.
		if ( $current && empty( $current['done'] ) && empty( $current['dry'] ) ) {
			return new WP_Error( 'unfinished', __( 'An import was interrupted. Continue it or undo it first.', '360-orbit-seo-toolkit' ) );
		}
		Wp360_Seo_Toolkit_Import_Log::cleanup();
		// Ein Probelauf laesst den letzten Import (Rueckgaengig) stehen; ein neuer Import ersetzt ihn.
		$last = self::last();
		$keep = $dry && $last && empty( $last['undone'] ) ? array( $last['id'] ) : array();
		/**
		 * Weitere Laeufe im Protokoll, die ein neuer Import nicht loeschen darf
		 * (z. B. der letzte Lauf der Massenbearbeitung, damit sein Rueckgaengig bleibt).
		 *
		 * @param array<int, string> $keep Laeufe.
		 */
		Wp360_Seo_Toolkit_Import_Log::delete_except( array_merge( $keep, (array) apply_filters( 'wp360_st_import_log_keep', array() ) ) );
		if ( ! $dry ) {
			delete_option( self::LAST_OPTION );
		}

		$counts = $sources[ $source ]->detect();
		$state  = array(
			'id'        => strtolower( wp_generate_password( 12, false, false ) ),
			'source'    => $source,
			'name'      => $sources[ $source ]->name(),
			'dry'       => $dry,
			'overwrite' => ! empty( $options['overwrite'] ),
			'areas'     => $areas,
			'area'      => 0,
			'cursor'    => 0,
			'processed' => array(),
			'totals'    => array_intersect_key( $counts, array_flip( $areas ) ),
			'seen'      => array(),
			'done'      => false,
			'started'   => time(),
			'finished'  => 0,
		);
		update_option( self::RUN_OPTION, $state, false );
		if ( ! $dry ) {
			// Schon ab dem Start rueckgaengig zu machen, auch wenn der Lauf abbricht.
			update_option(
				self::LAST_OPTION,
				array(
					'id'          => $state['id'],
					'source'      => $source,
					'name'        => $state['name'],
					'finished'    => $state['started'],
					'running'     => 1,
					'undone'      => 0,
					'undo_cursor' => 0,
				),
				false
			);
		}

		return $state;
	}

	/**
	 * Ein Paket des laufenden Durchgangs.
	 *
	 * @return array|WP_Error Zustand danach.
	 */
	public static function step() {
		$state = self::state();
		if ( ! $state ) {
			return new WP_Error( 'state', __( 'No import is running.', '360-orbit-seo-toolkit' ) );
		}
		if ( $state['done'] ) {
			return $state;
		}
		$sources = self::sources();
		$source  = $sources[ $state['source'] ] ?? null;
		if ( ! $source ) {
			return new WP_Error( 'source', __( 'Unknown source.', '360-orbit-seo-toolkit' ) );
		}
		$area = $state['areas'][ $state['area'] ] ?? '';

		wp_suspend_cache_addition( true );
		$finished = true;
		if ( 'settings' === $area ) {
			self::import_settings( $state, $source );
		} elseif ( isset( self::OBJECT_TYPES[ $area ] ) ) {
			$finished = self::import_objects( $state, $source, $area );
		} elseif ( 'redirects' === $area ) {
			$finished = self::import_redirects( $state, $source );
		}
		wp_suspend_cache_addition( false );

		if ( $finished ) {
			++$state['area'];
			$state['cursor'] = 0;
		}
		if ( $state['area'] >= count( $state['areas'] ) ) {
			$state['done']     = true;
			$state['finished'] = time();
			$state['seen']     = array();
			$last = self::last();
			if ( ! $state['dry'] && $last && $last['id'] === $state['id'] ) {
				$last['finished'] = $state['finished'];
				$last['running']  = 0;
				update_option( self::LAST_OPTION, $last, false );
			}
		}
		update_option( self::RUN_OPTION, $state, false );

		return $state;
	}

	/**
	 * Fortschritt in Prozent (Objekte und Bereiche). Reine Logik.
	 *
	 * @param array $state Zustand.
	 * @return int
	 */
	public static function progress( array $state ) {
		if ( ! empty( $state['done'] ) ) {
			return 100;
		}
		$total = 0;
		$done  = 0;
		foreach ( (array) $state['areas'] as $index => $area ) {
			$weight = max( 1, (int) ( $state['totals'][ $area ] ?? 0 ) );
			$total += $weight;
			if ( $index < (int) $state['area'] ) {
				$done += $weight;
			} elseif ( $index === (int) $state['area'] ) {
				$done += min( $weight, (int) ( $state['processed'][ $area ] ?? 0 ) );
			}
		}

		return $total ? (int) floor( 100 * $done / $total ) : 0;
	}

	/**
	 * @param string $module Modul-ID.
	 * @return bool Das Modul laeuft in diesem Aufruf.
	 */
	private static function started( $module ) {
		return in_array( $module, Wp360_Seo_Toolkit_Plugin::started(), true );
	}

	/**
	 * Ein Paket Beitraege, Terms oder Benutzer.
	 *
	 * @param array                            $state  Zustand (wird fortgeschrieben).
	 * @param Wp360_Seo_Toolkit_Import_Source $source Quelle.
	 * @param string                           $area   posts, terms, users.
	 * @return bool Bereich fertig.
	 */
	private static function import_objects( array &$state, $source, $area ) {
		$type = self::OBJECT_TYPES[ $area ];
		if ( ! self::started( 'meta' ) ) {
			self::log( $state, $area, $type, 0, 'module', 'info', array( 'detail' => 'module_off:meta' ) );
			return true;
		}
		$method = $type . '_ids';
		$ids    = $source->$method( (int) $state['cursor'], self::BATCH );
		$read   = 'read_' . $type;
		foreach ( $ids as $id ) {
			// Direkt nach jedem Beitrag analysieren: Bricht das Paket ab, fehlt sonst die Analyse dauerhaft.
			if ( self::import_object( $state, $area, $type, (int) $id, $source->$read( (int) $id ) ) && 'post' === $type && ! $state['dry'] ) {
				self::analyse( array( (int) $id ) );
			}
			$state['cursor'] = (int) $id;
			wp_cache_delete( (int) $id, $type . '_meta' );
		}
		$state['processed'][ $area ] = (int) ( $state['processed'][ $area ] ?? 0 ) + count( $ids );

		return count( $ids ) < self::BATCH;
	}

	/**
	 * Ein Objekt.
	 *
	 * @param array  $state   Zustand.
	 * @param string $area    Bereich.
	 * @param string $type    post, term, user.
	 * @param int    $id      Objekt.
	 * @param array  $neutral Neutrales Objekt der Quelle.
	 * @return bool Mindestens ein Feld wurde (in diesem oder einem abgebrochenen Aufruf desselben Laufs) uebernommen.
	 */
	private static function import_object( array $state, $area, $type, $id, array $neutral ) {
		foreach ( array( 'og_image', 'x_image' ) as $image ) {
			if ( is_array( $neutral[ $image ] ?? null ) && empty( $neutral[ $image ]['id'] ) && '' !== (string) $neutral[ $image ]['url'] ) {
				$neutral[ $image ]['id'] = (int) attachment_url_to_postid( (string) $neutral[ $image ]['url'] );
			}
		}
		$mapped = Wp360_Seo_Toolkit_Import_Mapper::object( $type, $neutral, $state['source'] );
		$done   = Wp360_Seo_Toolkit_Import_Log::done_fields( $state['id'], $type, $id );
		// Fortsetzen nach Abbruch: Felder dieses Laufs sind schon uebernommen, die Analyse womoeglich nicht.
		$wrote  = in_array( 'imported', $done, true );
		$post   = 'post' === $type ? get_post( $id ) : null;

		foreach ( $mapped['fields'] as $key => $value ) {
			if ( isset( $done[ $key ] ) ) {
				continue;
			}
			$module = Wp360_Seo_Toolkit_Import_Mapper::module_of( $key );
			$reason = '';
			if ( ! self::started( $module ) ) {
				$reason = 'module_off:' . $module;
			} elseif ( $post && 'analysis' === $module && ! in_array( $post->post_type, Wp360_Seo_Toolkit_Analysis::post_types(), true ) ) {
				$reason = 'not_analysed:' . $post->post_type;
			} elseif ( $post && 0 === strpos( $key, Wp360_Seo_Toolkit_Primary_Term::META ) && ! is_object_in_taxonomy( $post->post_type, substr( $key, strlen( Wp360_Seo_Toolkit_Primary_Term::META ) ) ) ) {
				$reason = 'taxonomy:' . substr( $key, strlen( Wp360_Seo_Toolkit_Primary_Term::META ) );
			}
			if ( '' !== $reason ) {
				self::log( $state, $area, $type, $id, $key, 'info', array( 'detail' => $reason ) );
				continue;
			}
			$exists = metadata_exists( $type, $id, $key );
			if ( $exists && ! $state['overwrite'] ) {
				self::log( $state, $area, $type, $id, $key, 'skipped', array( 'detail' => 'taken' ) );
				continue;
			}
			$previous = $exists ? get_metadata_raw( $type, $id, $key, true ) : null;
			// Erst protokollieren, dann schreiben: Bricht der Aufruf dazwischen ab, kennt Rueckgaengig den alten Wert.
			self::log(
				$state,
				$area,
				$type,
				$id,
				$key,
				'imported',
				array(
					'had_value' => $exists,
					'previous'  => $exists ? Wp360_Seo_Toolkit_Import_Log::pack( $previous ) : '',
				)
			);
			if ( ! $state['dry'] && $previous !== $value && false === update_metadata( $type, $id, $key, $value ) ) {
				Wp360_Seo_Toolkit_Import_Log::mark( $state['id'], $type, $id, $key, 'error', 'write' );
				continue;
			}
			$wrote = true;
		}
		foreach ( $mapped['dropped'] as $key => $tokens ) {
			if ( isset( $mapped['fields'][ $key ] ) && ! isset( $done[ $key . '#vars' ] ) ) {
				self::log( $state, $area, $type, $id, $key . '#vars', 'untranslatable', array( 'detail' => implode( ' ', $tokens ) ) );
			}
		}
		foreach ( $mapped['notes'] as $key => $notes ) {
			if ( ! isset( $done[ $key . '#note' ] ) ) {
				self::log( $state, $area, $type, $id, $key . '#note', 'info', array( 'detail' => implode( ' ', $notes ) ) );
			}
		}

		return $wrote;
	}

	/**
	 * Standardwerte der Abschnitte, deren Einstellungen der Import setzt.
	 *
	 * @param string $section Abschnitt.
	 * @return array|null null, wenn der Abschnitt nicht angemeldet ist (Modul aus).
	 */
	private static function section_defaults( $section ) {
		$all = Wp360_Seo_Toolkit_Settings::all();
		if ( ! isset( $all[ $section ] ) ) {
			return null;
		}
		switch ( $section ) {
			case 'core':
				return Wp360_Seo_Toolkit_Settings::core_defaults();
			case 'meta':
				return Wp360_Seo_Toolkit_Meta::defaults();
			case 'schema':
				return Wp360_Seo_Toolkit_Schema::defaults();
		}

		return null;
	}

	/**
	 * Einstellungen (ein Schritt).
	 *
	 * @param array                            $state  Zustand.
	 * @param Wp360_Seo_Toolkit_Import_Source $source Quelle.
	 */
	private static function import_settings( array &$state, $source ) {
		$neutral = $source->read_settings();
		// Schreibt eine Quelle Indexierungsregeln ohne das Autorenarchiv, machte die Bereinigung daraus
		// ein ausdrueckliches „nein“ (noindex); deshalb den bisher geltenden Wert mitschreiben.
		if ( ! array_key_exists( 'core.indexing.author_archive', $neutral ) && preg_grep( '/^core\.indexing\./', array_keys( $neutral ) ) ) {
			$neutral['core.indexing.author_archive'] = ! Wp360_Seo_Toolkit_Robots::author_noindex();
		}
		$mapped  = Wp360_Seo_Toolkit_Import_Mapper::settings( $neutral, $state['source'] );
		$done    = Wp360_Seo_Toolkit_Import_Log::done_fields( $state['id'], 'settings', 0 );
		$changed = array();
		$values  = array();

		foreach ( $mapped as $path => $entry ) {
			if ( isset( $done[ $path ] ) ) {
				continue;
			}
			list( $section, $sub ) = array_pad( explode( '.', $path, 2 ), 2, '' );
			$defaults              = self::section_defaults( $section );
			if ( null === $defaults ) {
				self::log( $state, 'settings', 'settings', 0, $path, 'info', array( 'detail' => 'module_off:' . $section ) );
				continue;
			}
			if ( null === $entry['value'] ) {
				self::log( $state, 'settings', 'settings', 0, $path, 'info', array( 'detail' => implode( ' ', $entry['notes'] ) ) );
				continue;
			}
			if ( ! isset( $values[ $section ] ) ) {
				$values[ $section ] = (array) Wp360_Seo_Toolkit_Settings::get( $section );
			}
			$current = Wp360_Seo_Toolkit_Import_Mapper::get_path( $values[ $section ], $sub );
			$builtin = null;
			if ( 0 === strpos( $path, Wp360_Seo_Toolkit_Import_Mapper::TEMPLATE_PATH ) ) {
				$parts   = explode( '.', $sub );
				$builtin = Wp360_Seo_Toolkit_Meta::default_template( (string) ( $parts[1] ?? '' ) )[ (string) ( $parts[2] ?? '' ) ] ?? null;
			}
			if ( Wp360_Seo_Toolkit_Import_Mapper::setting_taken( $current, Wp360_Seo_Toolkit_Import_Mapper::get_path( $defaults, $sub ), $builtin ) && ! $state['overwrite'] ) {
				self::log( $state, 'settings', 'settings', 0, $path, 'skipped', array( 'detail' => 'taken' ) );
				continue;
			}
			$values[ $section ]  = Wp360_Seo_Toolkit_Import_Mapper::set_path( $values[ $section ], $sub, $entry['value'] );
			$changed[ $section ] = true;
			self::log(
				$state,
				'settings',
				'settings',
				0,
				$path,
				'imported',
				array(
					'had_value' => null !== $current,
					'previous'  => Wp360_Seo_Toolkit_Import_Log::pack( $current ),
				)
			);
			if ( $entry['dropped'] ) {
				self::log( $state, 'settings', 'settings', 0, $path . '#vars', 'untranslatable', array( 'detail' => implode( ' ', $entry['dropped'] ) ) );
			}
		}
		// Kopie jedes geaenderten Abschnitts vor dem ersten Schreiben (Rueckgaengig stellt sie als Ganzes her;
		// Schluessel einzeln zurueckzusetzen liesse nach der Bereinigung andere Werte stehen, z. B. core.indexing).
		$stored = get_option( Wp360_Seo_Toolkit_Settings::OPTION, array() );
		foreach ( array_keys( $changed ) as $section ) {
			self::log(
				$state,
				'settings',
				'settings',
				0,
				'#section:' . $section,
				'backup',
				array(
					'had_value' => is_array( $stored ) && isset( $stored[ $section ] ),
					'previous'  => Wp360_Seo_Toolkit_Import_Log::pack( is_array( $stored ) ? ( $stored[ $section ] ?? null ) : null ),
				)
			);
			if ( ! $state['dry'] ) {
				Wp360_Seo_Toolkit_Settings::save( $section, $values[ $section ] );
			}
		}
		$state['processed']['settings'] = 1;
	}

	/**
	 * Ein Paket Weiterleitungen.
	 *
	 * @param array                            $state  Zustand.
	 * @param Wp360_Seo_Toolkit_Import_Source $source Quelle.
	 * @return bool Bereich fertig.
	 */
	private static function import_redirects( array &$state, $source ) {
		if ( ! self::started( 'redirects' ) ) {
			self::log( $state, 'redirects', 'redirect', 0, 'module', 'info', array( 'detail' => 'module_off:redirects' ) );
			return true;
		}
		Wp360_Seo_Toolkit_Redirect_Store::ensure();
		$page = $source->read_redirects( (int) $state['cursor'], self::BATCH );
		foreach ( $page['rules'] as $rule ) {
			self::import_redirect( $state, $rule );
		}
		$state['processed']['redirects'] = (int) ( $state['processed']['redirects'] ?? 0 ) + count( $page['rules'] );
		$state['cursor']                 = (int) $page['last'];

		return ! empty( $page['done'] );
	}

	/**
	 * Eine Weiterleitung.
	 *
	 * @param array $state Zustand.
	 * @param array $rule  Neutrale Weiterleitung.
	 */
	private static function import_redirect( array &$state, array $rule ) {
		$id    = (int) $rule['id'];
		$field = 'rule:' . (int) ( $rule['part'] ?? 0 );
		$done  = Wp360_Seo_Toolkit_Import_Log::done_fields( $state['id'], 'redirect', $id );
		if ( isset( $done[ $field ] ) ) {
			return;
		}
		$mapped = Wp360_Seo_Toolkit_Import_Mapper::redirect( $rule );
		$label  = $mapped['source'] . ' → ' . ( '' !== $mapped['target'] ? $mapped['target'] : (string) $mapped['code'] );
		if ( '' !== $mapped['error'] ) {
			self::log( $state, 'redirects', 'redirect', $id, $field, 'error', array( 'detail' => $mapped['error'] . ': ' . $label ) );
			return;
		}
		/* translators: %s: name of the SEO plugin */
		$note = sprintf( __( 'Imported from %s', '360-orbit-seo-toolkit' ), $state['name'] );

		if ( 'regex' === $mapped['kind'] ) {
			$data = array(
				'source'         => mb_substr( $mapped['source'], 0, 2000 ),
				'source_hash'    => md5( $mapped['source'] ),
				'match_type'     => 'regex',
				'case_sensitive' => $mapped['case_sensitive'] ? 1 : 0,
				'target_type'    => in_array( $mapped['code'], Wp360_Seo_Toolkit_Redirect_Matcher::GONE, true ) ? 'none' : 'url',
				'target'         => mb_substr( sanitize_text_field( $mapped['target'] ), 0, 2000 ),
				'status_code'    => $mapped['code'],
				'keep_query'     => 0,
				'enabled'        => 0,
				'origin'         => 'import',
				'note'           => mb_substr( $note, 0, 500 ),
			);
			$source_path = '';
			$data        = Wp360_Seo_Toolkit_Redirect_Pattern_Rules::import_pattern( $data, ! array_key_exists( 'enabled', $rule ) || ! empty( $rule['enabled'] ) );
			$warnings    = $data['enabled'] ? array() : array( 'pattern_off' );
		} else {
			$target = $mapped['target'];
			if ( '' !== $target && ! preg_match( '#^(https?:)?//#i', $target ) && 0 !== strpos( $target, '/' ) ) {
				$target = '/' . $target;
			}
			$prepared = Wp360_Seo_Toolkit_Redirects_Tab::prepare(
				array(
					'source'         => $mapped['source'],
					'target'         => $target,
					'code'           => $mapped['code'],
					'case_sensitive' => $mapped['case_sensitive'],
					'enabled'        => $mapped['enabled'],
					'origin'         => 'import',
					'note'           => $note,
				)
			);
			if ( $prepared['errors'] ) {
				self::log( $state, 'redirects', 'redirect', $id, $field, 'error', array( 'detail' => implode( ',', $prepared['errors'] ) . ': ' . $label ) );
				return;
			}
			$data        = $prepared['data'];
			$source_path = $prepared['source_path'];
			$warnings    = array_values( array_intersect( $prepared['warnings'], array( 'chain_out', 'chain_in' ) ) );
		}

		$key = md5( $data['match_type'] . '|' . strtolower( $data['source'] ) );
		if ( isset( $state['seen'][ $key ] ) || self::redirect_exists( $data['match_type'], $data['source'] ) ) {
			self::log( $state, 'redirects', 'redirect', $id, $field, 'skipped', array( 'detail' => 'duplicate: ' . $label ) );
			return;
		}
		$state['seen'][ $key ] = true;

		$detail = trim( $label . ( $warnings ? ' (' . implode( ', ', $warnings ) . ')' : '' ) );
		self::log( $state, 'redirects', 'redirect', $id, $field, 'imported', array( 'detail' => $detail ) );
		if ( ! $state['dry'] ) {
			$data['hits']     = $mapped['hits'];
			$data['last_hit'] = $mapped['last_hit'];
			$new_id           = Wp360_Seo_Toolkit_Redirects_Tab::store(
				array(
					'data'        => $data,
					'source_path' => $source_path,
				)
			);
			if ( $new_id ) {
				Wp360_Seo_Toolkit_Import_Log::mark( $state['id'], 'redirect', $id, $field, 'imported', $detail, $new_id );
			} else {
				Wp360_Seo_Toolkit_Import_Log::mark( $state['id'], 'redirect', $id, $field, 'error', 'write: ' . $label );
			}
		}
	}

	/**
	 * Gibt es diese Regel schon (gleiche Art, gleiche Quelle, auch ausgeschaltet)?
	 *
	 * @param string $match  exact oder regex.
	 * @param string $source Gespeicherte Quelle.
	 * @return bool
	 */
	private static function redirect_exists( $match, $source ) {
		global $wpdb;
		$table = Wp360_Seo_Toolkit_Redirect_Store::table();
		$hash  = 'exact' === $match ? Wp360_Seo_Toolkit_Redirect_Matcher::key( explode( '?', $source, 2 )[0] ) : md5( $source );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT source FROM %i WHERE source_hash = %s AND match_type = %s", $table, $hash, $match ) );
		foreach ( (array) $rows as $existing ) {
			if ( 0 === strcasecmp( (string) $existing, $source ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Analyse fuer Beitraege neu rechnen (nur mit laufendem Modul und fuer analysierte Inhaltstypen).
	 *
	 * @param array<int, int> $post_ids Beitraege.
	 */
	private static function analyse( array $post_ids ) {
		if ( ! self::started( 'analysis' ) ) {
			return;
		}
		$types = Wp360_Seo_Toolkit_Analysis::post_types();
		foreach ( array_unique( $post_ids ) as $post_id ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post && in_array( $post->post_type, $types, true ) && ! wp_is_post_revision( $post ) ) {
				Wp360_Seo_Toolkit_Analysis::store( $post );
			}
		}
	}

	/**
	 * Protokollzeile.
	 *
	 * @param array  $state  Zustand.
	 * @param string $area   Bereich.
	 * @param string $type   Objektart.
	 * @param int    $id     Objekt.
	 * @param string $field  Feld.
	 * @param string $status Status.
	 * @param array  $extra  had_value, previous, detail, ref_id.
	 */
	private static function log( array $state, $area, $type, $id, $field, $status, array $extra = array() ) {
		Wp360_Seo_Toolkit_Import_Log::add(
			array_merge(
				array(
					'run_id'      => $state['id'],
					'area'        => $area,
					'object_type' => $type,
					'object_id'   => (int) $id,
					'field'       => $field,
					'status'      => $status,
				),
				$extra
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Rueckgaengig                                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * Ein Schritt „Letzten Import rueckgaengig machen“.
	 *
	 * @return array|WP_Error array{done: bool, restored: int, kept: int}
	 */
	public static function undo_step() {
		$last = self::last();
		if ( ! $last || ! empty( $last['undone'] ) ) {
			return new WP_Error( 'undo', __( 'There is no import to undo.', '360-orbit-seo-toolkit' ) );
		}
		$rows     = Wp360_Seo_Toolkit_Import_Log::rows( $last['id'], (int) $last['undo_cursor'], self::UNDO_BATCH, 'imported' );
		$posts    = array();
		$delete   = array();
		$kept     = (int) ( $last['kept'] ?? 0 );

		foreach ( $rows as $row ) {
			$type = (string) $row['object_type'];
			$id   = (int) $row['object_id'];
			if ( in_array( $type, self::OBJECT_TYPES, true ) ) {
				if ( $row['had_value'] ) {
					update_metadata( $type, $id, (string) $row['field'], Wp360_Seo_Toolkit_Import_Log::unpack( $row['previous'] ) );
				} else {
					delete_metadata( $type, $id, (string) $row['field'] );
				}
				if ( 'post' === $type ) {
					$posts[] = $id;
				}
			} elseif ( 'redirect' === $type && (int) $row['ref_id'] > 0 ) {
				$rule = Wp360_Seo_Toolkit_Redirect_Store::get( (int) $row['ref_id'] );
				// Nur unveraenderte Regeln aus diesem Import; eine seither bearbeitete bleibt.
				if ( $rule && 'import' === $rule['origin'] && (string) $rule['updated_at'] <= (string) $row['created_at'] ) {
					$delete[] = (int) $row['ref_id'];
				} elseif ( $rule ) {
					++$kept;
				}
			}
			$last['undo_cursor'] = (int) $row['id'];
		}

		if ( $delete ) {
			Wp360_Seo_Toolkit_Redirect_Store::delete( $delete );
		}
		if ( $posts ) {
			self::analyse( $posts );
		}

		$done                  = count( $rows ) < self::UNDO_BATCH;
		$last['kept']          = $kept;
		$last['restored']      = (int) ( $last['restored'] ?? 0 ) + count( $rows );
		if ( $done ) {
			foreach ( Wp360_Seo_Toolkit_Import_Log::rows( $last['id'], 0, 50, 'backup' ) as $row ) {
				$section = substr( (string) $row['field'], strlen( '#section:' ) );
				$copy    = Wp360_Seo_Toolkit_Import_Log::unpack( $row['previous'] );
				Wp360_Seo_Toolkit_Settings::save( $section, $row['had_value'] && is_array( $copy ) ? $copy : array() );
			}
			$last['undone'] = time();
			$state          = self::state();
			if ( $state && $state['id'] === $last['id'] && empty( $state['done'] ) ) {
				// Ein abgebrochener Import ist damit erledigt und wird nicht mehr fortgesetzt.
				delete_option( self::RUN_OPTION );
			}
		}
		update_option( self::LAST_OPTION, $last, false );

		return array(
			'done'     => $done,
			'restored' => (int) $last['restored'],
			'kept'     => $kept,
		);
	}
}
