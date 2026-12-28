<?php

/**
 * Anhangseiten, `?replytocom` und Feeds (SPEC-seo-toolkit-meta.md, Abschnitt 2,
 * Zeilen „Anhangseiten“ und „Bereinigung“).
 *
 * init() laeuft nur, wenn Wp360_Seo_Toolkit_Plugin::may_output( 'meta' ) true ist.
 * reply_link_href() ist reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Archives {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'template_redirect' ), 1 );
		if ( Wp360_Seo_Toolkit_Settings::get( 'meta', 'remove_replytocom' ) ) {
			add_filter( 'comment_reply_link', array( __CLASS__, 'reply_link' ) );
		}
		if ( Wp360_Seo_Toolkit_Settings::get( 'meta', 'comment_feeds_off' ) ) {
			add_filter( 'feed_links_show_comments_feed', '__return_false' );
			add_filter( 'post_comments_feed_link_html', '__return_empty_string' );
		}
	}

	/** Weiterleitungen und Kopfzeilen vor der Ausgabe. */
	public static function template_redirect() {
		if ( is_feed() ) {
			self::feed();
			return;
		}
		if ( is_attachment() && self::attachment_pages_enabled() && Wp360_Seo_Toolkit_Settings::get( 'meta', 'attachment_redirect' ) ) {
			$file = wp_get_attachment_url( (int) get_queried_object_id() );
			if ( $file ) {
				// Die Datei kann auf einem anderen Host liegen (Offload); die Adresse stammt von WordPress.
				wp_redirect( $file, 301 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
				exit;
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur gelesen, Weiterleitung auf die eigene Adresse.
		if ( isset( $_GET['replytocom'] ) && is_singular() && Wp360_Seo_Toolkit_Settings::get( 'meta', 'remove_replytocom' ) && 'GET' === strtoupper( sanitize_key( wp_unslash( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) ) ) {
			$target = get_permalink( (int) get_queried_object_id() );
			if ( $target ) {
				$comment = absint( wp_unslash( $_GET['replytocom'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( $target . ( $comment ? '#comment-' . $comment : '' ), 301 );
				exit;
			}
		}
	}

	/** Feeds: Kommentar-Feeds abgeschaltet → Weiterleitung; sonst X-Robots-Tag. */
	private static function feed() {
		if ( is_comment_feed() && Wp360_Seo_Toolkit_Settings::get( 'meta', 'comment_feeds_off' ) ) {
			$target = is_singular() ? get_permalink( (int) get_queried_object_id() ) : home_url( '/' );
			wp_safe_redirect( $target ? $target : home_url( '/' ), 301 );
			exit;
		}
		if ( Wp360_Seo_Toolkit_Settings::get( 'meta', 'feeds_noindex' ) && ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, follow', true );
		}
	}

	/** @return bool WordPress zeigt eigene Anhangseiten (Option seit 6.4; aus = der Kern leitet selbst weiter). */
	public static function attachment_pages_enabled() {
		return '1' === (string) get_option( 'wp_attachment_pages_enabled', '1' );
	}

	/**
	 * Antwort-Link ohne `?replytocom` (doppelte Adressen); mit JavaScript oeffnet
	 * WordPress das Antwortformular ohnehin ueber die data-Attribute.
	 *
	 * @param string $link HTML des Links.
	 * @return string
	 */
	public static function reply_link( $link ) {
		return self::reply_link_href( (string) $link );
	}

	/**
	 * Ersetzt href="…?replytocom=5#respond" durch href="#comment-5". Reine Logik.
	 *
	 * @param string $link HTML.
	 * @return string
	 */
	public static function reply_link_href( $link ) {
		return (string) preg_replace( '/href=(["\'])[^"\']*?(?:\?|&|&#038;|&amp;)replytocom=(\d+)[^"\']*\1/i', 'href=$1#comment-$2$1', (string) $link );
	}
}
