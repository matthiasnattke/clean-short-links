<?php
/**
 * Visitors who prefer another language than the site's main language go to the
 * translated version of the target, when Clean Translations has a published one.
 *
 * Works across the network: a short domain without Clean Translations (such as a
 * separate short-link site) still sends English visitors to the English post on the
 * site the target belongs to.
 *
 * @package CleanShortLinks
 */

namespace CleanShortLinks;

defined( 'ABSPATH' ) || exit;

/**
 * A language prefix at the start of a path and the rest of the path.
 *
 * @param string   $path      Request path.
 * @param string[] $available Known languages.
 * @return array{0:string,1:string} Language ('' without prefix) and the path after it.
 */
function path_language( $path, array $available ) {
	if ( preg_match( '#^/([a-z]{2})(/.*|)$#', (string) $path, $m ) && in_array( $m[1], $available, true ) ) {
		return array( $m[1], '' === $m[2] ? '/' : $m[2] );
	}
	return array( '', (string) $path );
}

/**
 * The language a visitor asked for: an explicit prefix in the short address
 * (/en/abc) first, otherwise the browser's preferred language among the given ones.
 *
 * @param string   $path      Request path.
 * @param string   $accept    Accept-Language header.
 * @param string[] $available Languages the target site offers.
 * @param string   $default   Main language of the target site.
 * @return string
 */
function visitor_language( $path, $accept, array $available, $default ) {
	if ( preg_match( '#^/([a-z]{2})(/|$)#', (string) $path, $m ) && in_array( $m[1], $available, true ) ) {
		return $m[1];
	}
	return pick_language( $accept, $available, $default );
}

/**
 * Inserts a language prefix after the home path of a site.
 *
 * @param string $url    Address on the site.
 * @param string $home   Home address of the site (no language prefix).
 * @param string $prefix Language prefix.
 * @return string
 */
function add_language_prefix( $url, $home, $prefix ) {
	$home = untrailingslashit( (string) $home );
	if ( '' === $home || 0 !== strpos( (string) $url, $home ) ) {
		return (string) $url;
	}
	$rest = substr( (string) $url, strlen( $home ) );
	if ( preg_match( '#^/' . preg_quote( $prefix, '#' ) . '(/|$|\?)#', $rest ) ) {
		return (string) $url;
	}
	return $home . '/' . $prefix . ( '' === $rest ? '/' : $rest );
}

/**
 * The translated address of a target, or the address unchanged.
 *
 * @param string $url     Target address.
 * @param string $target  Stored target (post:123 for content of this site).
 * @param string $path    Request path of the short link.
 * @param string $accept  Accept-Language header.
 * @return string
 */
function localized_url( $url, $target, $path, $accept ) {
	if ( ! is_multisite() ) {
		$blog = get_current_blog_id();
	} else {
		$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		$site = '' !== $host ? get_site_by_path( $host, '' !== $path ? $path : '/' ) : false;
		// Sites in a sub-directory are found by their path; deleted, archived and spam sites never answer.
		$blog = $site && site_serves( (int) $site->blog_id ) ? (int) $site->blog_id : 0;
	}
	if ( $blog <= 0 ) {
		return (string) $url;
	}
	$switched = is_multisite() && get_current_blog_id() !== $blog;
	if ( $switched ) {
		switch_to_blog( $blog );
	}
	$out = translated_url_here( (string) $url, (string) $target, (string) $path, (string) $accept, ! $switched );
	if ( $switched ) {
		restore_current_blog();
	}
	return $out;
}

/**
 * The translated address on the current site (see localized_url()).
 *
 * @param string $url       Target address.
 * @param string $target    Stored target.
 * @param string $path      Request path.
 * @param string $accept    Accept-Language header.
 * @param bool   $same_site Whether the short link belongs to this site.
 * @return string
 */
function translated_url_here( $url, $target, $path, $accept, $same_site ) {
	$plugin  = 'clean-translations/clean-translations.php';
	$active  = in_array( $plugin, (array) get_option( 'active_plugins', array() ), true )
		|| ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $plugin ] ) );
	if ( ! $active ) {
		return $url;
	}
	$settings  = (array) get_option( 'clean_translations_settings', array() );
	$default   = isset( $settings['default'] ) ? (string) $settings['default'] : 'de';
	$languages = isset( $settings['languages'] ) && is_array( $settings['languages'] ) ? array_keys( $settings['languages'] ) : array( 'de', 'en' );
	$lang      = visitor_language( $path, $accept, $languages, $default );
	if ( $lang === $default ) {
		return $url;
	}
	$post_id = $same_site ? target_post_id( $target ) : 0;
	if ( ! $post_id ) {
		$post_id = post_id_for_url( $url );
	}
	if ( ! $post_id || ! has_published_translation( $post_id, $lang ) ) {
		return $url;
	}
	return add_language_prefix( $url, get_option( 'home' ), $lang );
}

/**
 * The published post behind an address on the current site, found by its slug and
 * confirmed by its permalink.
 *
 * @param string $url Address.
 * @return int
 */
function post_id_for_url( $url ) {
	$path = trim( (string) wp_parse_url( (string) $url, PHP_URL_PATH ), '/' );
	if ( '' === $path ) {
		return 0;
	}
	$slug = sanitize_title( basename( $path ) );
	$ids  = get_posts(
		array(
			'name'             => $slug,
			'post_type'        => array( 'post', 'page', 'podcast' ),
			'post_status'      => 'publish',
			'numberposts'      => 5,
			'fields'           => 'ids',
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Plain lookup, no language filters.
			'suppress_filters' => true,
		)
	);
	$want = untrailingslashit( strtok( (string) $url, '?#' ) );
	foreach ( $ids as $id ) {
		if ( untrailingslashit( (string) get_permalink( $id ) ) === $want ) {
			return (int) $id;
		}
	}
	return 1 === count( $ids ) ? (int) $ids[0] : 0;
}

/**
 * Does the post have a published translation in Clean Translations?
 *
 * @param int    $post_id Post ID.
 * @param string $lang    Language.
 * @return bool
 */
function has_published_translation( $post_id, $lang ) {
	$found = get_posts(
		array(
			'post_type'        => 'clean_translation',
			'post_parent'      => (int) $post_id,
			'post_status'      => 'publish',
			'numberposts'      => 1,
			'fields'           => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One small lookup per redirect.
			'meta_key'         => '_ct_lang',
			'meta_value'       => (string) $lang,
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Bypass Clean Translations' own filters.
			'suppress_filters' => true,
		)
	);
	return ! empty( $found );
}
