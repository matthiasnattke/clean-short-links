<?php
/**
 * Settings and the pure logic: short addresses, time windows, rules, resolving a link.
 *
 * Nothing in here touches the database directly, so it can be tested without WordPress.
 *
 * @package CleanShortLinks
 */

namespace CleanShortLinks;

defined( 'ABSPATH' ) || exit;

/** Characters for random short addresses – without 0/o, 1/l/i, which are easily confused. */
const RANDOM_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

/** Where a visit came from. */
const SOURCE_LINK       = 0;
const SOURCE_QR         = 1;
const SOURCE_ROOT       = 2;
const SOURCE_BIO        = 3;
const SOURCE_NFC        = 4;
const SOURCE_WALLET     = 5;
const SOURCE_WALLET_ADD = 6;

/** Device class of a visit. */
const DEVICE_DESKTOP = 0;
const DEVICE_MOBILE  = 1;
const DEVICE_TABLET  = 2;

// Operating systems a variant can ask for.
const OS_KEYS = array( 'ios', 'android', 'windows', 'macos', 'linux' );

add_action(
	'init',
	function () {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- The translations ship with the plugin (languages/); WordPress only loads them on its own for plugins from WordPress.org.
		load_plugin_textdomain( 'clean-short-links', false, dirname( plugin_basename( CLEAN_SHORT_LINKS_FILE ) ) . '/languages' );
	}
);

/* ---------------------------------------------------------------------------
 * Settings
 * ------------------------------------------------------------------------ */

/**
 * Network-wide settings (on a single site they live in the site's options).
 *
 * @return array
 */
function network_defaults() {
	return array(
		'prefix'         => 's',
		'qr_prefix'      => 'q',
		'wallet_prefix'  => 'w',
		'site_prefix'    => 0,
		'allow_root'     => 1,
		'retention_days' => 730,
		'reserved'       => '',
		'short_sites'    => array(),
		'alias_hosts'    => array(),
		'alias_homes'    => array(),
		'signup_home'    => 0,
		'referrers'      => 1,
		'cross_sites'    => 0, // Sites may also offer links on the domains of other sites.
	);
}

/**
 * @return array
 */
function network_settings() {
	$saved = is_multisite() ? get_site_option( 'clean_short_links_network', array() ) : get_option( 'clean_short_links_network', array() );
	return array_merge( network_defaults(), is_array( $saved ) ? $saved : array() );
}

/**
 * Whether the current site is a short domain of the network (marked under Short domains).
 * Never the main site: it keeps its content.
 *
 * @return bool
 */
function is_short_site() {
	return is_multisite() && ! is_main_site() && in_array( get_current_blog_id(), array_map( 'intval', (array) network_settings()['short_sites'] ), true );
}

/**
 * Domains of the short domain sites (lower case). On them a short link reads without prefix.
 *
 * @return string[]
 */
function short_hosts() {
	static $cache = null;
	if ( null !== $cache || ! is_multisite() ) {
		return null !== $cache ? $cache : array();
	}
	$cache = array();
	foreach ( array_map( 'intval', (array) network_settings()['short_sites'] ) as $id ) {
		$site = get_site( $id );
		if ( $site && '/' === $site->path && ! is_main_site( $id ) ) {
			$cache[] = strtolower( $site->domain );
		}
	}
	return $cache;
}

/**
 * The shortest address of a link among its own: on a short domain, else the short form without
 * prefix, else the link with prefix.
 *
 * @param string   $link  Address with prefix.
 * @param string   $root  Short form without prefix ('' for none).
 * @param array    $hosts Host => address on further domains.
 * @param string[] $short Short domains.
 * @return string
 */
function shortest_url( $link, $root, array $hosts, array $short ) {
	foreach ( $hosts as $host => $url ) {
		if ( in_array( $host, $short, true ) ) {
			return $url;
		}
	}
	return '' !== (string) $root ? $root : $link;
}

/**
 * Was a link made for a Nextcloud share (see nextcloud.php)? Target and end follow the share.
 *
 * @param array|null $link Link.
 * @return bool
 */
function is_nextcloud_link( $link ) {
	return is_array( $link ) && '' !== (string) ( $link['meta']['nextcloud'] ?? '' );
}

/**
 * What the editor may change on a Nextcloud link: title, short address, QR design and pause.
 * Everything else – target, end, rules, options – stays as the sync keeps it.
 *
 * @param array $old  Link as stored.
 * @param array $data Data from the form.
 * @return array Data for save_link().
 */
function nextcloud_form_data( array $old, array $data ) {
	$out = $old;
	foreach ( array( 'title', 'slug', 'old_slug', 'qr', 'status' ) as $key ) {
		if ( array_key_exists( $key, $data ) ) {
			$out[ $key ] = $data[ $key ];
		}
	}
	$out['id']   = (int) $old['id'];
	$out['kind'] = (string) ( $data['slug'] ?? $old['slug'] ) !== (string) $old['slug'] ? 'custom' : $old['kind'];
	return $out;
}

/**
 * Picks the language of a visitor: the first one the browser asks for (Accept-Language, by
 * weight) that is available, else the fallback. Only the main language counts (pt-BR → pt).
 *
 * @param string   $accept    Accept-Language header.
 * @param string[] $available Language codes, two letters.
 * @param string   $fallback  Used when nothing fits.
 * @return string
 */
function pick_language( $accept, array $available, $fallback ) {
	$wanted = array();
	foreach ( explode( ',', strtolower( substr( (string) $accept, 0, 400 ) ) ) as $n => $part ) {
		if ( ! preg_match( '/^\s*([a-z]{2,3})(?:-[a-z0-9-]+)?\s*(?:;\s*q\s*=\s*([0-9.]+))?\s*$/', $part, $m ) ) {
			continue;
		}
		$q = isset( $m[2] ) && '' !== $m[2] ? (float) $m[2] : 1.0;
		if ( $q > 0 && ! isset( $wanted[ $m[1] ] ) ) {
			$wanted[ $m[1] ] = array( $q, -$n );
		}
	}
	arsort( $wanted );
	foreach ( array_keys( $wanted ) as $lang ) {
		if ( in_array( $lang, $available, true ) ) {
			return $lang;
		}
	}
	return (string) $fallback;
}

/**
 * The texts of the pages a short domain shows to visitors, in every language they come in.
 *
 * @return array<string,array<string,string>> Language => key => text.
 */
function short_page_texts() {
	static $all = null;
	if ( null === $all ) {
		$all = (array) require dirname( CLEAN_SHORT_LINKS_FILE ) . '/languages/short-pages.php';
	}
	return $all;
}

/**
 * What a short domain says about a short link that does not lead anywhere: headline and a
 * sentence of explanation, by HTTP status.
 *
 * @param int   $status HTTP status.
 * @param array $t      Texts of the page in the visitor's language.
 * @return array{kind:string,title:string,text:string}
 */
function short_error_text( $status, array $t ) {
	$kind = 410 === (int) $status ? 'gone' : ( 503 === (int) $status ? 'later' : 'unknown' );
	return array(
		'kind'  => $kind,
		'title' => (string) ( $t[ $kind . '_title' ] ?? '' ),
		'text'  => (string) ( $t[ $kind . '_text' ] ?? '' ),
	);
}

/**
 * Paths a short domain or a subdomain without a site leaves to WordPress: sign-in, admin,
 * REST, files – so the site stays manageable.
 *
 * @param string $path Request path.
 * @return bool
 */
function is_system_path( $path ) {
	return 1 === preg_match( '#^/(wp-[a-z-]+(\.php)?(/|$)|xmlrpc\.php$|favicon\.ico$|robots\.txt$)#i', (string) $path );
}

/**
 * Up to $max free alternatives for a short address: numbered first (blue-couch-2 …), then
 * $extra ones (e.g. memorable). $free decides whether a candidate is free everywhere it is needed.
 *
 * @param string   $slug  Wished short address.
 * @param callable $free  Receives a candidate, returns whether it is free.
 * @param callable $extra Returns one more candidate (called a few times).
 * @param int      $max   Most suggestions.
 * @return string[]
 */
function alternatives_for( $slug, callable $free, callable $extra, $max = 3 ) {
	$out  = array();
	$base = substr( (string) $slug, 0, 58 );
	for ( $n = 2; $n < 40 && count( $out ) < max( 1, $max - 1 ); $n++ ) {
		$c = $base . '-' . $n;
		if ( $free( $c ) ) {
			$out[] = $c;
		}
	}
	for ( $i = 0; $i < 10 && count( $out ) < $max; $i++ ) {
		$c = (string) $extra();
		if ( '' !== $c && ! in_array( $c, $out, true ) && $free( $c ) ) {
			$out[] = $c;
		}
	}
	return $out;
}

/**
 * Subdomains without a site of their own that serve short links – only when the sunrise
 * file of the plugin is active (see sunrise.php).
 *
 * @return string[]
 */
function alias_hosts() {
	return defined( 'CLEAN_SHORT_LINKS_SUNRISE' ) && is_multisite() ? (array) network_settings()['alias_hosts'] : array();
}

/**
 * Cleans the list of subdomains without a site: one per line, optionally followed by where
 * its home page leads – a path of the main site (/about) or an address. Host names are lower
 * case, valid and unique, at most 20.
 *
 * @param string|array $in       Raw value (text or list of lines).
 * @param string[]     $excluded Hosts that may not be used (domains of real sites).
 * @return array{hosts:string[],homes:array<string,string>}
 */
function clean_alias_hosts( $in, array $excluded = array() ) {
	$out = array(
		'hosts' => array(),
		'homes' => array(),
	);
	foreach ( is_array( $in ) ? $in : preg_split( '/\r\n|\r|\n/', (string) $in ) as $line ) {
		$parts = preg_split( '/\s*(?:\s|=>|→|=)\s*/u', trim( (string) $line ), 2 );
		$h     = strtolower( trim( preg_replace( '#^https?://#i', '', $parts[0] ), '/ ' ) );
		if ( count( $out['hosts'] ) >= 20 || ! preg_match( '/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $h ) || in_array( $h, $excluded, true ) || in_array( $h, $out['hosts'], true ) ) {
			continue;
		}
		$out['hosts'][] = $h;
		$home           = clean_alias_home( $parts[1] ?? '' );
		if ( '' !== $home ) {
			$out['homes'][ $h ] = $home;
		}
	}
	return $out;
}

/**
 * Where the home page of a subdomain without a site leads: a path of the main site
 * ("/about") or an http(s) address. Without a scheme, https is assumed.
 *
 * @param string $v Raw value.
 * @return string '' if empty or invalid.
 */
function clean_alias_home( $v ) {
	$v = trim( (string) $v );
	if ( '' === $v ) {
		return '';
	}
	if ( '/' === $v[0] ) {
		return preg_match( '#^/[^\s<>"\'\\\\]*$#', $v ) ? $v : '';
	}
	$v = preg_match( '#^https?://#i', $v ) ? $v : 'https://' . $v;
	return preg_match( '#^https?://[a-z0-9.-]+\.[a-z]{2,63}(?::\d+)?(?:[/?\#][^\s<>"]*)?$#i', $v ) ? $v : '';
}

/**
 * The short address of a request on a subdomain without a site: /slug, /<prefix>/slug or
 * /<qr prefix>/slug.
 *
 * @param string $path          Request path.
 * @param string $qr_prefix     QR prefix.
 * @param string $wallet_prefix Wallet prefix, '' without Clean Mobile Connect.
 * @return array{0:int,1:string}|null Source and short address.
 */
function parse_alias_path( $path, $qr_prefix, $wallet_prefix = '' ) {
	$parts = array_values( array_filter( explode( '/', strtolower( rawurldecode( (string) $path ) ) ), 'strlen' ) );
	if ( 1 === count( $parts ) && is_valid_slug( $parts[0] ) ) {
		return array( SOURCE_LINK, $parts[0] );
	}
	if ( 2 === count( $parts ) && is_valid_slug( $parts[1] ) && preg_match( '/^[a-z0-9-]{1,20}$/', $parts[0] ) ) {
		if ( '' !== $wallet_prefix && $parts[0] === $wallet_prefix ) {
			return array( SOURCE_WALLET_ADD, $parts[1] );
		}
		return array( $parts[0] === $qr_prefix ? SOURCE_QR : SOURCE_LINK, $parts[1] );
	}
	return null;
}

/**
 * Settings of the current site.
 *
 * @return array
 */
function site_defaults() {
	return array(
		'prefix'        => '',
		'qr_prefix'     => '',
		'wallet_prefix' => '',
		'auto_types'    => array(),
		'post_kind'     => 'title',
		'other_kind'    => 'random',
		'root_default'  => 1,
		'count_editors' => 0,
		'pass_query'    => 1,
		'default_mode'  => '',
		'default_url'   => '',
		'default_unknown'  => 1,
		'default_inactive' => 1,
		'auto_check'    => 1,
		'skip_broken'   => 1,
		'hide_dead_buttons' => 1,
		'gone_days'     => 30,
		'utm_default'   => 0,
		'bio_enabled'   => 0,
		'bio_slug'      => 'links',
		// Legal links on the pages of a short domain (home page, error pages).
		'imprint_url'   => '',
		'privacy_url'   => '',
	);
}

/**
 * @return array
 */
function site_settings() {
	$saved = get_option( 'clean_short_links_site', array() );
	return array_merge( site_defaults(), is_array( $saved ) ? $saved : array() );
}

/**
 * Is the Apple Wallet integration available (Clean Mobile Connect with API 2)?
 *
 * @param int|null  $api     Connect API level; null reads the constant (tests pass a value).
 * @param bool|null $page_fn Whether the guest page function exists; null checks for it.
 * @return bool
 */
function wallet_enabled( ?int $api = null, ?bool $page_fn = null ) {
	if ( null === $api ) {
		$api = defined( 'CLEAN_MOBILE_CONNECT_API' ) ? (int) CLEAN_MOBILE_CONNECT_API : 0;
	}
	if ( null === $page_fn ) {
		$page_fn = function_exists( 'clean_mobile_connect_wallet_guest_page' );
	}
	return $api >= 2 && $page_fn;
}

/**
 * Makes the wallet prefix differ from the link and QR prefix. An empty or clashing
 * value becomes the first of w, wallet, card that is free.
 *
 * @param string $p Link prefix.
 * @param string $q QR prefix.
 * @param string $w Wallet prefix.
 * @return array{0:string,1:string,2:string}
 */
function resolve_prefixes( $p, $q, $w ) {
	if ( '' === $w || $w === $p || $w === $q ) {
		$w = '';
		foreach ( array( 'w', 'wallet', 'card' ) as $candidate ) {
			if ( $candidate !== $p && $candidate !== $q ) {
				$w = $candidate;
				break;
			}
		}
	}
	return array( $p, $q, $w );
}

/**
 * The path prefixes in effect on this site.
 *
 * @return array{0:string,1:string,2:string} Link, QR and wallet prefix; the wallet prefix is '' without Connect.
 */
function prefixes() {
	$n = network_settings();
	$s = site_settings();
	$p = $n['prefix'];
	$q = $n['qr_prefix'];
	$w = $n['wallet_prefix'];
	if ( ! empty( $n['site_prefix'] ) || ! is_multisite() ) {
		$p = '' !== $s['prefix'] ? $s['prefix'] : $p;
		$q = '' !== $s['qr_prefix'] ? $s['qr_prefix'] : $q;
		$w = '' !== $s['wallet_prefix'] ? $s['wallet_prefix'] : $w;
	}
	if ( ! wallet_enabled() ) {
		return array( $p, $q, '' );
	}
	return resolve_prefixes( $p, $q, $w );
}

/**
 * The short address of a location of a link (cut so that it fits 64 characters).
 *
 * @param string $slug Slug of the link.
 * @param string $key  Key of the location.
 * @return string
 */
function place_slug( $slug, $key ) {
	return substr( $slug, 0, 64 - strlen( $key ) - 1 ) . '-' . $key;
}

/**
 * Is the short form on the main address (example.com/slug) allowed on this site?
 *
 * @return bool
 */
function root_allowed() {
	return ! empty( network_settings()['allow_root'] );
}

/**
 * Cleans a path prefix: lowercase letters, digits and dashes, no slashes.
 *
 * @param string $value Raw value.
 * @return string
 */
function clean_prefix( $value ) {
	$value = strtolower( trim( (string) $value, " /\t\n\r" ) );
	return preg_match( '/^[a-z0-9][a-z0-9-]{0,19}$/', $value ) ? $value : '';
}

/* ---------------------------------------------------------------------------
 * Short addresses
 * ------------------------------------------------------------------------ */

/**
 * Words that can never be a short address on the main address.
 *
 * @return string[]
 */
function reserved_words() {
	$words = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login', 'wp-signup', 'wp-activate', 'wp-cron', 'admin', 'login', 'logout', 'dashboard', 'feed', 'rss', 'comments', 'page', 'author', 'category', 'tag', 'search', 'xmlrpc', 'robots', 'sitemap', 'favicon', 'embed', 'trackback', 'files' );
	foreach ( preg_split( '/[\s,]+/', (string) network_settings()['reserved'] ) as $w ) {
		$w = normalize_slug( $w );
		if ( '' !== $w ) {
			$words[] = $w;
		}
	}
	list( $p, $q, $w ) = prefixes();
	$words[]           = $p;
	$words[]           = $q;
	if ( '' !== $w ) {
		$words[] = $w;
	}
	return array_values( array_unique( $words ) );
}

/**
 * Normalizes a short address the way it is stored and looked up: lowercase, umlauts
 * transliterated, spaces and underscores to dashes, everything else removed.
 *
 * @param string $value Raw value.
 * @return string
 */
function normalize_slug( $value ) {
	$value = strtolower( trim( (string) $value ) );
	$value = strtr(
		$value,
		array(
			'ä' => 'ae',
			'ö' => 'oe',
			'ü' => 'ue',
			'Ä' => 'ae',
			'Ö' => 'oe',
			'Ü' => 'ue',
			'ß' => 'ss',
			'é' => 'e',
			'è' => 'e',
			'á' => 'a',
			'à' => 'a',
			'ç' => 'c',
			'ñ' => 'n',
		)
	);
	$value = preg_replace( '/[\s_.\/]+/', '-', $value );
	$value = preg_replace( '/[^a-z0-9-]/', '', $value );
	$value = preg_replace( '/-{2,}/', '-', $value );
	return substr( trim( $value, '-' ), 0, 64 );
}

/**
 * Is this a well-formed short address?
 *
 * @param string $slug Normalized short address.
 * @return bool
 */
function is_valid_slug( $slug ) {
	return 1 === preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/', (string) $slug );
}

/**
 * A random short address.
 *
 * @param int $length Number of characters.
 * @return string
 */
function random_slug( $length = 5 ) {
	$out = '';
	$max = strlen( RANDOM_ALPHABET ) - 1;
	for ( $i = 0; $i < $length; $i++ ) {
		$out .= RANDOM_ALPHABET[ random_int( 0, $max ) ];
	}
	return $out;
}

/**
 * Word lists for memorable short addresses – plain ASCII so they fit the compact QR mode.
 *
 * @param string $locale Locale, e.g. de_DE.
 * @return array{0:string[],1:string[]} Adjectives and nouns.
 */
function word_lists( $locale ) {
	if ( 0 === strpos( (string) $locale, 'de' ) ) {
		return array(
			array( 'blaue', 'rote', 'gelbe', 'gruene', 'bunte', 'stille', 'helle', 'warme', 'frische', 'kleine', 'grosse', 'flinke', 'kluge', 'leise', 'lustige', 'sanfte', 'wilde', 'weite', 'runde', 'neue', 'alte', 'freie', 'goldene', 'klare' ),
			array( 'couch', 'wolke', 'sonne', 'welle', 'tasse', 'kerze', 'lampe', 'feder', 'insel', 'bruecke', 'muehle', 'linde', 'quelle', 'wiese', 'kiste', 'fahne', 'glocke', 'trommel', 'laterne', 'eule', 'katze', 'ente', 'biene', 'rakete' ),
		);
	}
	return array(
		array( 'blue', 'red', 'green', 'golden', 'quiet', 'bright', 'warm', 'fresh', 'little', 'big', 'swift', 'clever', 'gentle', 'happy', 'wild', 'wide', 'round', 'new', 'old', 'free', 'clear', 'sunny', 'brave', 'calm' ),
		array( 'couch', 'cloud', 'sun', 'wave', 'cup', 'candle', 'lamp', 'feather', 'island', 'bridge', 'mill', 'river', 'meadow', 'box', 'flag', 'bell', 'drum', 'lantern', 'owl', 'cat', 'duck', 'bee', 'rocket', 'kite' ),
	);
}

/**
 * A memorable short address like "blaue-couch".
 *
 * @param string $locale Locale.
 * @return string
 */
function memorable_slug( $locale ) {
	list( $adj, $noun ) = word_lists( $locale );
	return $adj[ random_int( 0, count( $adj ) - 1 ) ] . '-' . $noun[ random_int( 0, count( $noun ) - 1 ) ];
}

/**
 * A short address derived from a title: the first words, at most 30 characters.
 *
 * @param string $title Title.
 * @return string
 */
function title_slug( $title ) {
	$slug  = normalize_slug( $title );
	$words = array_values( array_filter( explode( '-', $slug ), 'strlen' ) );
	$out   = '';
	foreach ( $words as $w ) {
		$next = '' === $out ? $w : $out . '-' . $w;
		if ( strlen( $next ) > 30 && '' !== $out ) {
			break;
		}
		$out = $next;
		if ( substr_count( $out, '-' ) >= 3 ) {
			break;
		}
	}
	return substr( $out, 0, 30 );
}

/**
 * Splits a request path into the kind of short link it addresses.
 *
 * @param string $path          Request path without query string, e.g. "/s/blaue-couch/".
 * @param string $home_path     Path of the site's home URL, e.g. "/" or "/blog/".
 * @param string $prefix        Link prefix.
 * @param string $qr_prefix     QR prefix.
 * @param string $wallet_prefix Wallet prefix, '' without Clean Mobile Connect.
 * @return array{0:int,1:string}|null Source and short address, or null.
 */
function parse_path( $path, $home_path, $prefix, $qr_prefix, $wallet_prefix = '' ) {
	$path      = strtolower( rawurldecode( (string) $path ) );
	$home_path = '/' . trim( strtolower( (string) $home_path ), '/' ) . '/';
	$home_path = '//' === $home_path ? '/' : $home_path;
	if ( 0 !== strpos( $path . '/', $home_path ) ) {
		return null;
	}
	$rest  = trim( substr( $path, strlen( $home_path ) ), '/' );
	$parts = '' === $rest ? array() : explode( '/', $rest );
	if ( 2 === count( $parts ) ) {
		$slug = normalize_slug( $parts[1] );
		if ( ! is_valid_slug( $slug ) ) {
			return null;
		}
		if ( $parts[0] === $prefix ) {
			return array( SOURCE_LINK, $slug );
		}
		if ( $parts[0] === $qr_prefix ) {
			return array( SOURCE_QR, $slug );
		}
		if ( '' !== $wallet_prefix && $parts[0] === $wallet_prefix ) {
			return array( SOURCE_WALLET_ADD, $slug );
		}
	}
	if ( 1 === count( $parts ) && is_valid_slug( $parts[0] ) ) {
		return array( SOURCE_ROOT, $parts[0] );
	}
	return null;
}

/* ---------------------------------------------------------------------------
 * Targets, time windows and rules
 * ------------------------------------------------------------------------ */

/** Post meta with the remembered permalink of a link target, see target_permalink(). */
const PERMALINK_META = '_clean_short_links_permalink';

/**
 * Permalink of a post – also where its post type is not registered. A short domain is a site of
 * its own and does not load the plugins of the site the link belongs to (a podcast plugin, for
 * example); WordPress could only build "?p=123" there, an extra redirect for every visitor.
 * So the real permalink is remembered on the post whenever it is known, and used where it is not.
 *
 * @param \WP_Post $post Post.
 * @return string
 */
function target_permalink( \WP_Post $post ) {
	if ( post_type_exists( $post->post_type ) ) {
		$url = (string) get_permalink( $post );
		if ( '' !== $url && get_post_meta( $post->ID, PERMALINK_META, true ) !== $url ) {
			update_post_meta( $post->ID, PERMALINK_META, $url );
		}
		return $url;
	}
	$known = (string) get_post_meta( $post->ID, PERMALINK_META, true );
	return '' !== $known ? $known : (string) get_permalink( $post );
}

/**
 * Whether the content of a post may be shown through a short link: its type is public
 * (viewable). A type that is not registered here – a podcast type on the short domain – is
 * accepted when its address was remembered while the type was known.
 *
 * @param \WP_Post|null $post Post.
 * @return bool
 */
function post_servable( $post ) {
	if ( ! $post ) {
		return false;
	}
	if ( post_type_exists( $post->post_type ) ) {
		return is_post_type_viewable( $post->post_type );
	}
	return '' !== (string) get_post_meta( $post->ID, PERMALINK_META, true );
}

/**
 * Every target a link can lead to: the main target, the fallback, rules and variants.
 *
 * @param array $data Link data (form data or a stored link).
 * @return string[]
 */
function all_targets( array $data ) {
	$out = array( clean_target( $data['target'] ?? '' ), clean_target( $data['fallback'] ?? '' ) );
	foreach ( (array) ( $data['rules'] ?? array() ) as $r ) {
		$out[] = clean_target( is_array( $r ) ? ( $r['target'] ?? '' ) : '' );
	}
	foreach ( (array) ( $data['meta']['variants'] ?? array() ) as $v ) {
		$out[] = clean_target( is_array( $v ) ? ( $v['target'] ?? '' ) : '' );
	}
	return array_values( array_unique( array_filter( $out ) ) );
}

/**
 * Targets outside the site (an address, not content or another short link) that a change
 * adds to a link. Editors may not point a link on a further short domain to such an address:
 * further domains are a decision for the administrators.
 *
 * @param array      $data New link data.
 * @param array|null $old  The stored link, null for a new one.
 * @return string[]
 */
function added_external_targets( array $data, $old ) {
	$known = $old ? all_targets( $old ) : array();
	return array_values(
		array_filter(
			all_targets( $data ),
			fn( $t ) => ! in_array( $t, $known, true ) && 'home' !== $t && 1 !== preg_match( '/^(post|link):\d+$/', $t )
		)
	);
}

/**
 * Cleans a target: "post:123" for content of this site, "link:45" for another short link,
 * "home" for the home page, otherwise an http(s) URL.
 *
 * @param string $value Raw value.
 * @return string Empty if invalid.
 */
function clean_target( $value ) {
	$value = trim( (string) $value );
	if ( 'home' === $value ) {
		return 'home';
	}
	if ( preg_match( '/^(post|link):(\d+)$/', $value, $m ) ) {
		return (int) $m[2] > 0 ? $m[1] . ':' . (int) $m[2] : '';
	}
	if ( preg_match( '#^https?://[^\s/$.?\#].[^\s]*$#i', $value ) ) {
		return esc_url_raw( $value );
	}
	return '';
}

/**
 * Post ID of a target, 0 for URLs.
 *
 * @param string $target Target.
 * @return int
 */
function target_post_id( $target ) {
	return preg_match( '/^post:(\d+)$/', (string) $target, $m ) ? (int) $m[1] : 0;
}

/**
 * Short link ID of a target that points to another short link, otherwise 0.
 *
 * @param string $target Target.
 * @return int
 */
function target_link_id( $target ) {
	return preg_match( '/^link:(\d+)$/', (string) $target, $m ) ? (int) $m[1] : 0;
}

/**
 * The link an invitation follows: target, rules, time window and fallback come from the
 * main link; the invitation keeps its own status, click limit, counter and – if set –
 * its own expiry.
 *
 * @param array $invite Invitation link.
 * @param array $parent Main link.
 * @return array Effective link.
 */
function merge_parent( array $invite, array $parent ) {
	$link = $parent;
	foreach ( array( 'id', 'slug', 'qr_slug', 'title', 'parent_id', 'max_clicks', 'clicks', 'root' ) as $key ) {
		$link[ $key ] = $invite[ $key ] ?? null;
	}
	$link['status'] = 'active' === ( $invite['status'] ?? 'active' ) && 'active' === ( $parent['status'] ?? 'active' ) ? 'active' : 'paused';
	if ( ! empty( $invite['ends_at'] ) && ( empty( $parent['ends_at'] ) || (int) $invite['ends_at'] < (int) $parent['ends_at'] ) ) {
		$link['ends_at'] = $invite['ends_at'];
	}
	return $link;
}

/**
 * Did the last link check find this target unreachable?
 *
 * @param array  $link   Link with its check results.
 * @param string $target Target.
 * @return bool
 */
function target_broken( array $link, $target ) {
	foreach ( (array) ( $link['check']['items'] ?? array() ) as $item ) {
		if ( ( $item['target'] ?? '' ) === $target && 'self' !== ( $item['role'] ?? '' ) ) {
			return 'broken' === ( $item['status'] ?? '' );
		}
	}
	return false;
}

/**
 * Which target a link leads to once the link check is taken into account: the resolved one,
 * its fallback when the resolved one was found unreachable, or none.
 *
 * @param array  $link        Link with its check results.
 * @param string $target      Target resolve() chose.
 * @param bool   $skip_broken Whether the site skips unreachable targets.
 * @return string Target to use; empty when there is none.
 */
function checked_target( array $link, $target, $skip_broken ) {
	if ( ! $skip_broken || ! target_broken( $link, $target ) ) {
		return $target;
	}
	$fallback = (string) ( $link['fallback'] ?? '' );
	return '' !== $fallback && $fallback !== $target && ! target_broken( $link, $fallback ) ? $fallback : '';
}

/**
 * How unreachable is a link's target? Temporarily at first, permanently once it has been
 * unreachable without a break for the given number of days.
 *
 * @param array $link Link with its check results.
 * @param int   $now  Unix time.
 * @param int   $days Days after which "temporarily" becomes "permanently".
 * @return string '' (reachable or unknown), temporary or gone.
 */
function unreachable( array $link, $now, $days = 30 ) {
	$since = (int) ( $link['check']['since'] ?? 0 );
	if ( ! $since ) {
		return '';
	}
	return $now - $since >= max( 1, (int) $days ) * DAY_IN_SECONDS ? 'gone' : 'temporary';
}

/**
 * Channels a short link can get an address of its own for. The key becomes part of the
 * address (blue-couch-ig) and the utm_source.
 *
 * @return array<string,string> Key => name.
 */
function channels() {
	$list = array(
		'ig'    => 'Instagram',
		'fb'    => 'Facebook',
		'wa'    => 'WhatsApp',
		'tg'    => 'Telegram',
		'masto' => 'Mastodon',
		'li'    => 'LinkedIn',
		'yt'    => 'YouTube',
		'tt'    => 'TikTok',
		'nl'    => __( 'Newsletter', 'clean-short-links' ),
		'mail'  => __( 'E-mail', 'clean-short-links' ),
		'print' => __( 'Print', 'clean-short-links' ),
	);
	/**
	 * Filters the channels short links can get addresses of their own for.
	 *
	 * @param array $list Key (letters and digits) => name.
	 */
	return apply_filters( 'clean_short_links_channels', $list );
}

/**
 * Cleans the extra settings of a link.
 *
 * @param array $meta Raw values.
 * @return array
 */
function clean_meta( $meta ) {
	$meta     = is_array( $meta ) ? $meta : array();
	$social   = is_array( $meta['social'] ?? null ) ? $meta['social'] : array();
	$channels = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $meta['channels'] ?? array() ) ), array_keys( channels() ) ) );
	return array(
		'social'    => array(
			'title'       => substr( sanitize_text_field( $social['title'] ?? '' ), 0, 120 ),
			'description' => substr( sanitize_text_field( $social['description'] ?? '' ), 0, 300 ),
			'image'       => absint( $social['image'] ?? 0 ),
		),
		'channels'  => $channels,
		'utm'       => empty( $meta['utm'] ) ? 0 : 1,
		'permanent' => empty( $meta['permanent'] ) ? 0 : 1,
		'bio'       => empty( $meta['bio'] ) ? 0 : 1,
		'bio_order' => (int) ( $meta['bio_order'] ?? 0 ),
		// Wallet card first on Apple devices (QR scans).
		'wallet_first' => empty( $meta['wallet_first'] ) ? 0 : 1,
		// Calendar: address, target for events without a link, last sync.
		'ical_url'     => preg_match( '#^(https?|webcals?)://\S+$#i', trim( (string) ( $meta['ical_url'] ?? '' ) ) ) ? esc_url_raw( preg_replace( '#^webcals?://#i', 'https://', trim( (string) $meta['ical_url'] ) ) ) : '',
		'ical_default' => clean_target( $meta['ical_default'] ?? '' ),
		'ical_at'      => (int) ( $meta['ical_at'] ?? 0 ),
		'ical_error'   => substr( sanitize_text_field( $meta['ical_error'] ?? '' ), 0, 200 ),
		'ical_count'   => (int) ( $meta['ical_count'] ?? 0 ),
		// Fingerprint of the next event (calendar sync pushes cards only when it changes).
		'wallet_next'  => preg_match( '/^[0-9a-f]{32}$/', (string) ( $meta['wallet_next'] ?? '' ) ) ? (string) $meta['wallet_next'] : '',
		// Other targets by device, operating system or screen width, and further domains.
		'variants'     => clean_variants( $meta['variants'] ?? array() ),
		'hosts'        => clean_hosts( $meta['hosts'] ?? array() ),
		// Locations with addresses of their own ("<short address>-<key>").
		'places'       => clean_places( $meta['places'] ?? array() ),
		// ID of the Nextcloud share this link was made for (see nextcloud.php).
		'nextcloud'    => preg_match( '/^[A-Za-z0-9_-]{1,64}$/', (string) ( $meta['nextcloud'] ?? '' ) ) ? (string) $meta['nextcloud'] : '',
	);
}

/**
 * Cleans the locations of a link: a name and a key that becomes part of the address. The
 * key is kept when the name changes, so printed codes keep working.
 *
 * @param mixed $in Raw list.
 * @return array<int,array{key:string,name:string}>
 */
function clean_places( $in ) {
	$out  = array();
	$used = array_keys( channels() );
	foreach ( is_array( $in ) ? $in : array() as $row ) {
		if ( ! is_array( $row ) || count( $out ) >= 30 ) {
			continue;
		}
		$name = substr( sanitize_text_field( $row['name'] ?? '' ), 0, 60 );
		$key  = normalize_slug( (string) ( $row['key'] ?? '' ) );
		if ( '' === $key || ! is_valid_slug( $key ) ) {
			$key = trim( substr( normalize_slug( $name ), 0, 24 ), '-' );
		}
		if ( '' === $name && '' === trim( (string) ( $row['key'] ?? '' ) ) ) {
			continue;
		}
		if ( '' === $key || ! is_valid_slug( $key ) ) {
			continue;
		}
		$base = $key;
		for ( $i = 2; in_array( $key, $used, true ); $i++ ) {
			$key = substr( $base, 0, 21 ) . '-' . $i;
		}
		$used[] = $key;
		$out[]  = array(
			'key'  => $key,
			'name' => '' !== $name ? $name : $key,
		);
	}
	return $out;
}

/**
 * The kind of short address a new link gets by default: posts and pages from their title,
 * everything else random or memorable, as set for the site.
 *
 * @param string $target Target.
 * @param array  $s      Site settings.
 * @return string random, memorable or title.
 */
function default_kind( $target, array $s ) {
	if ( target_post_id( $target ) ) {
		return in_array( $s['post_kind'] ?? '', array( 'random', 'memorable', 'title' ), true ) ? $s['post_kind'] : 'title';
	}
	return 'memorable' === ( $s['other_kind'] ?? '' ) ? 'memorable' : 'random';
}

/**
 * Applies the changes from the block editor's sidebar to a link. Only the fields the
 * sidebar shows are taken over, everything else stays as it is.
 *
 * @param array $old Link as stored.
 * @param array $in  Changes: slug, kind, keep_old, root, paused, start_mode, starts_at,
 *                   ends_at (local "Y-m-d\TH:i"), max_clicks, permanent, utm, bio, channels.
 * @return array Data for save_link().
 */
function editor_changes( array $old, array $in ) {
	$data = array(
		'id'         => $old['id'],
		'title'      => $old['title'],
		'target'     => $old['target'],
		'slug'       => $old['slug'],
		'qr_slug'    => $old['qr_slug'],
		'kind'       => $old['kind'],
		'root'       => ! empty( $old['root'] ),
		'start_mode' => $old['start_mode'],
		'starts_at'  => (int) $old['starts_at'],
		'ends_at'    => (int) $old['ends_at'],
		'fallback'   => $old['fallback'],
		'rules'      => $old['rules'],
		'qr'         => $old['qr'],
		'status'     => $old['status'],
		'max_clicks' => (int) $old['max_clicks'],
		'meta'       => $old['meta'],
		'old_slug'   => 'alias',
	);
	if ( isset( $in['slug'] ) ) {
		$slug         = normalize_slug( (string) $in['slug'] );
		$kind         = sanitize_key( (string) ( $in['kind'] ?? '' ) );
		$data['slug'] = $slug;
		if ( $slug !== $old['slug'] ) {
			$data['kind'] = in_array( $kind, array( 'random', 'memorable', 'title' ), true ) ? $kind : 'custom';
		}
		$data['old_slug'] = isset( $in['keep_old'] ) && ! $in['keep_old'] ? 'retire' : 'alias';
	}
	if ( isset( $in['root'] ) ) {
		$data['root'] = (bool) $in['root'];
	}
	if ( isset( $in['paused'] ) ) {
		$data['status'] = $in['paused'] ? 'paused' : 'active';
	}
	if ( isset( $in['start_mode'] ) ) {
		$mode               = in_array( $in['start_mode'], array( 'publish', 'date' ), true ) ? $in['start_mode'] : '';
		$starts             = 'date' === $mode ? local_to_timestamp( (string) ( $in['starts_at'] ?? '' ) ) : null;
		$data['start_mode'] = 'date' === $mode && ! $starts ? '' : $mode;
		$data['starts_at']  = $starts ? $starts : 0;
		if ( 'publish' === $mode && ! target_post_id( $old['target'] ) ) {
			$data['start_mode'] = '';
		}
	}
	if ( isset( $in['ends_at'] ) ) {
		$ends            = local_to_timestamp( (string) $in['ends_at'] );
		$data['ends_at'] = $ends ? $ends : 0;
	}
	if ( isset( $in['max_clicks'] ) ) {
		$data['max_clicks'] = absint( $in['max_clicks'] );
	}
	foreach ( array( 'permanent', 'utm', 'bio' ) as $key ) {
		if ( isset( $in[ $key ] ) ) {
			$data['meta'][ $key ] = $in[ $key ] ? 1 : 0;
		}
	}
	if ( isset( $in['channels'] ) ) {
		$data['meta']['channels'] = (array) $in['channels'];
	}
	$data['meta'] = clean_meta( $data['meta'] );
	return $data;
}

/**
 * May this link answer with a permanent redirect (301)? Only if nothing about it can
 * change by itself: no start date, end, rules, limit or invitations – browsers and search
 * engines remember a 301. Starting with the publication is allowed: before it the link does
 * not redirect at all, after it the target stays the same.
 *
 * @param array $link Link.
 * @return bool
 */
function permanent_allowed( array $link ) {
	return ! empty( $link['meta']['permanent'] )
		&& empty( $link['parent_id'] )
		&& empty( $link['rules'] )
		// Starting with the publication is fine: once published, the target stays the same.
		&& empty( $link['starts_at'] ) && in_array( $link['start_mode'] ?? '', array( '', 'publish' ), true )
		&& empty( $link['ends_at'] )
		&& empty( $link['max_clicks'] )
		&& empty( $link['meta']['variants'] )
		// Apple devices may get the Wallet card page instead: a remembered 301 would skip it.
		&& empty( $link['meta']['wallet_first'] );
}

/**
 * Appends UTM parameters, without overwriting ones the URL already has.
 *
 * @param string $url    URL.
 * @param array  $params utm_source, utm_medium, utm_campaign.
 * @return string
 */
function add_utm( $url, array $params ) {
	$query = array();
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	$add = array();
	foreach ( $params as $key => $value ) {
		if ( '' !== (string) $value && ! isset( $query[ $key ] ) ) {
			$add[ $key ] = rawurlencode( (string) $value );
		}
	}
	if ( ! $add ) {
		return $url;
	}
	$hash = '';
	$pos  = strpos( $url, '#' );
	if ( false !== $pos ) {
		$hash = substr( $url, $pos );
		$url  = substr( $url, 0, $pos );
	}
	$pairs = array();
	foreach ( $add as $k => $v ) {
		$pairs[] = $k . '=' . $v;
	}
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $pairs ) . $hash;
}

/**
 * Adds the parameters of the short link to the target – only those the target does not set
 * itself, so a visitor can never change e.g. its redirect_to, and only with plain names.
 *
 * @param string $url   Target URL.
 * @param array  $query Parameters of the request.
 * @return string
 */
function pass_query( $url, array $query ) {
	$have = array();
	wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $have );
	$add = array();
	foreach ( $query as $k => $v ) {
		if ( is_string( $k ) && ! isset( $have[ $k ] ) && preg_match( '/^[A-Za-z0-9_.-]{1,64}$/', $k ) ) {
			$add[ $k ] = $v;
		}
	}
	return $add ? add_query_arg( map_deep( $add, 'rawurlencode' ), $url ) : $url;
}

/**
 * A text cell for CSV files: no commas or line breaks, and never the start of a formula.
 *
 * @param string $v Value.
 * @return string
 */
function csv_cell( $v ) {
	$v = str_replace( array( ',', "\r", "\n" ), ' ', (string) $v );
	return preg_match( '/^[=+\-@\t]/', $v ) ? "'" . $v : $v;
}

/**
 * The UTM parameters of a visit – derived from the short link itself, nothing to maintain.
 *
 * @param array  $link    Link.
 * @param int    $source  Source.
 * @param string $channel Channel key or ''.
 * @return array
 */
function utm_params( array $link, $source, $channel = '' ) {
	$place = 0 === strpos( $channel, 'p:' ) ? substr( $channel, 2 ) : '';
	if ( '' !== $channel && '' === $place ) {
		$medium = in_array( $channel, array( 'nl', 'mail' ), true ) ? 'email' : ( 'print' === $channel ? 'print' : 'social' );
		$src    = $channel;
	} else {
		$names  = array(
			SOURCE_QR     => array( 'qr', 'qr' ),
			SOURCE_BIO    => array( 'linkinbio', 'social' ),
			SOURCE_NFC    => array( 'nfc', 'nfc' ),
			SOURCE_WALLET => array( 'wallet', 'wallet' ),
		);
		$src    = $names[ $source ][0] ?? 'shortlink';
		$medium = $names[ $source ][1] ?? 'shortlink';
	}
	return array(
		'utm_source'   => $src,
		'utm_medium'   => $medium,
		'utm_campaign' => $link['slug'] ?? '',
	) + ( '' !== $place ? array( 'utm_content' => $place ) : array() );
}

/**
 * Query parameters that are only markers of the short link itself and never passed on.
 *
 * @param array $query Query parameters.
 * @return array
 */
function forwarded_query( array $query ) {
	unset( $query['cslsrc'], $query['nfc'], $query['w'], $query['pkpass'] );
	return $query;
}

/**
 * Has a link used up its click limit?
 *
 * @param array $link Link.
 * @return bool
 */
function limit_reached( array $link ) {
	return ! empty( $link['max_clicks'] ) && (int) ( $link['clicks'] ?? 0 ) >= (int) $link['max_clicks'];
}

/**
 * Cleans a local date-time from a form ("2026-12-24T18:00" or "2026-12-24 18:00").
 *
 * @param string $value Raw value.
 * @return string "Y-m-d H:i" or "".
 */
function clean_local_datetime( $value ) {
	$value = str_replace( 'T', ' ', trim( (string) $value ) );
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})(?: (\d{2}:\d{2}))?/', $value, $m ) ) {
		return $m[1] . ' ' . ( $m[2] ?? '00:00' );
	}
	return '';
}

/**
 * Cleans a time of day.
 *
 * @param string $value Raw value.
 * @return string "H:i" or "".
 */
function clean_time( $value ) {
	return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', trim( (string) $value ) ) ? trim( (string) $value ) : '';
}

/**
 * Cleans the list of rules from the form.
 *
 * @param array $rules Raw rules.
 * @return array
 */
function clean_rules( $rules ) {
	$out = array();
	foreach ( (array) $rules as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$target = clean_target( $r['target'] ?? '' );
		if ( '' === $target ) {
			continue;
		}
		$days = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $r['days'] ?? array() ) ), fn( $d ) => $d >= 1 && $d <= 7 ) ) );
		sort( $days );
		$out[] = array(
			'label'     => sanitize_text_field( $r['label'] ?? '' ),
			'from'      => clean_local_datetime( $r['from'] ?? '' ),
			'to'        => clean_local_datetime( $r['to'] ?? '' ),
			'days'      => count( $days ) === 7 ? array() : $days,
			'time_from' => clean_time( $r['time_from'] ?? '' ),
			'time_to'   => clean_time( $r['time_to'] ?? '' ),
			'target'    => $target,
		) + ( in_array( $r['source'] ?? '', array( 'ical', 'temp' ), true ) ? array( 'source' => $r['source'] ) : array() );
	}
	return $out;
}

/**
 * Does a rule apply at this moment?
 *
 * Dates and times are local times of the site. "to" is exclusive. A time window whose
 * end lies before its start runs over midnight (e.g. 22:00–02:00).
 *
 * @param array              $rule Rule.
 * @param \DateTimeImmutable $now  Now, in the site's time zone.
 * @return bool
 */
function rule_matches( array $rule, \DateTimeImmutable $now ) {
	$stamp = $now->format( 'Y-m-d H:i' );
	if ( ! empty( $rule['from'] ) && $stamp < $rule['from'] ) {
		return false;
	}
	if ( ! empty( $rule['to'] ) && $stamp >= $rule['to'] ) {
		return false;
	}
	if ( ! empty( $rule['days'] ) && ! in_array( (int) $now->format( 'N' ), array_map( 'intval', $rule['days'] ), true ) ) {
		return false;
	}
	$t    = $now->format( 'H:i' );
	$from = $rule['time_from'] ?? '';
	$to   = $rule['time_to'] ?? '';
	if ( '' !== $from && '' !== $to ) {
		return $from <= $to ? ( $t >= $from && $t < $to ) : ( $t >= $from || $t < $to );
	}
	if ( '' !== $from ) {
		return $t >= $from;
	}
	if ( '' !== $to ) {
		return $t < $to;
	}
	return true;
}

/**
 * Where does a link lead right now?
 *
 * @param array              $link     Link (see Store\row_to_link()).
 * @param \DateTimeImmutable $now      Now, in the site's time zone.
 * @param callable           $url_of   Turns a target into a URL, null if it is not available (e.g. a draft).
 * @param callable           $published Returns the publication time of a target (Unix time) or null.
 * @return array{status:int,url:string,state:string,target:string} status 302, 404 or 410.
 */
function resolve( array $link, \DateTimeImmutable $now, callable $url_of, callable $published ) {
	$fallback = function ( $status, $state ) use ( $link, $url_of ) {
		$url = '' !== ( $link['fallback'] ?? '' ) ? $url_of( $link['fallback'] ) : null;
		return $url ? array(
			'status' => 302,
			'url'    => $url,
			'state'  => $state,
			'target' => $link['fallback'],
		) : array(
			'status' => $status,
			'url'    => '',
			'state'  => $state,
			'target' => '',
		);
	};

	if ( 'active' !== ( $link['status'] ?? 'active' ) ) {
		return array(
			'status' => 404,
			'url'    => '',
			'state'  => 'paused',
			'target' => '',
		);
	}
	$ts    = $now->getTimestamp();
	$start = null;
	if ( 'publish' === ( $link['start_mode'] ?? '' ) ) {
		$start = $published( $link['target'] );
		if ( null === $start ) {
			return $fallback( 404, 'waiting' );
		}
	} elseif ( ! empty( $link['starts_at'] ) ) {
		$start = (int) $link['starts_at'];
	}
	if ( null !== $start && $ts < $start ) {
		return $fallback( 404, 'waiting' );
	}
	if ( ! empty( $link['ends_at'] ) && $ts >= (int) $link['ends_at'] ) {
		return $fallback( 410, 'expired' );
	}
	if ( limit_reached( $link ) ) {
		return $fallback( 410, 'exhausted' );
	}

	$target = $link['target'];
	$state  = 'default';
	foreach ( (array) ( $link['rules'] ?? array() ) as $i => $rule ) {
		if ( rule_matches( $rule, $now ) ) {
			$target = $rule['target'];
			$state  = 'rule-' . ( $i + 1 );
			break;
		}
	}
	$url = $url_of( $target );
	if ( ! $url ) {
		return $fallback( 404, 'unavailable' );
	}
	return array(
		'status' => 302,
		'url'    => $url,
		'state'  => $state,
		'target' => $target,
	);
}

/**
 * Does a link lead to its own target right now – not to a fallback, not to nowhere?
 * Buttons that point to a short link are only shown then.
 *
 * @param array $result Result of resolve().
 * @return bool
 */
function leads_now( array $result ) {
	$state = (string) ( $result['state'] ?? '' );
	return 302 === (int) ( $result['status'] ?? 0 ) && ( 'default' === $state || 0 === strpos( $state, 'rule-' ) );
}

/**
 * Do two addresses name the same page? Scheme, "www.", query, fragment and a trailing
 * slash do not count.
 *
 * @param string $a Address.
 * @param string $b Address.
 * @return bool
 */
function same_page( $a, $b ) {
	$norm = function ( $url ) {
		$url  = strtolower( trim( (string) $url ) );
		$url  = preg_replace( '/[?#].*$/', '', $url );
		$url  = preg_replace( '#^https?://(www\.)?#', '', $url );
		return rtrim( $url, '/' );
	};
	return '' !== $norm( $a ) && $norm( $a ) === $norm( $b );
}

/**
 * The address of the first link in a piece of HTML, e.g. a rendered button.
 *
 * @param string $html HTML.
 * @return string Address, '' without a link.
 */
function first_href( $html ) {
	return preg_match( '/<a\s[^>]*?\bhref\s*=\s*(["\'])(.*?)\1/is', (string) $html, $m ) ? html_entity_decode( trim( $m[2] ), ENT_QUOTES ) : '';
}

/**
 * State of a link for lists: active, waiting, expired, exhausted, unreachable, gone, paused.
 *
 * @param array $link      Link.
 * @param int   $now       Unix time.
 * @param int   $gone_days Days after which an unreachable target counts as gone.
 * @return string
 */
function link_state( array $link, $now, $gone_days = 30 ) {
	if ( 'active' !== ( $link['status'] ?? 'active' ) ) {
		return 'paused';
	}
	$u = unreachable( $link, $now, $gone_days );
	if ( '' !== $u ) {
		return 'gone' === $u ? 'gone' : 'unreachable';
	}
	if ( ! empty( $link['starts_at'] ) && $now < (int) $link['starts_at'] ) {
		return 'waiting';
	}
	// Starting with the publication: waiting while the content is a draft or scheduled.
	if ( 'publish' === ( $link['start_mode'] ?? '' ) && function_exists( __NAMESPACE__ . '\\target_published' ) ) {
		$published = target_published( $link['target'] );
		if ( null === $published || $now < $published ) {
			return 'waiting';
		}
	}
	if ( ! empty( $link['ends_at'] ) && $now >= (int) $link['ends_at'] ) {
		return 'expired';
	}
	if ( limit_reached( $link ) ) {
		return 'exhausted';
	}
	return 'active';
}

/* ---------------------------------------------------------------------------
 * Visits
 * ------------------------------------------------------------------------ */

/**
 * Is the visitor a bot, link checker or link preview?
 *
 * @param string $ua User agent.
 * @return bool
 */
function is_bot( $ua ) {
	$ua = (string) $ua;
	return '' === trim( $ua ) || 1 === preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|discord|skype|curl|wget|python|httpclient|okhttp|go-http|java\/|headless|lighthouse|monitor|pingdom|uptime|validator|scan/i', $ua );
}

/**
 * Whether a request is one that is never counted as a visit: not a plain GET, a robot,
 * a browser prefetching the page.
 *
 * @param string $method  Request method.
 * @param string $ua      User agent.
 * @param string $purpose The Sec-Purpose, Purpose, X-Moz and X-Purpose headers, joined.
 * @return bool
 */
function uncounted_request( $method, $ua, $purpose = '' ) {
	$method = '' !== (string) $method ? strtoupper( (string) $method ) : 'GET';
	return 'GET' !== $method || is_bot( $ua ) || false !== stripos( (string) $purpose, 'prefetch' );
}

/**
 * Whether the target of a link must be withheld from this request. A link with a click
 * limit only hands its target to a visit that is counted – otherwise a HEAD request, a
 * robot or a prefetch could read the address of a one-time invitation without using it up.
 *
 * @param array  $link    Link.
 * @param string $method  Request method.
 * @param string $ua      User agent.
 * @param string $purpose Purpose headers, joined.
 * @return bool
 */
function withhold_target( array $link, $method, $ua, $purpose = '' ) {
	return ! empty( $link['max_clicks'] ) && uncounted_request( $method, $ua, $purpose );
}

/**
 * Device class from the user agent.
 *
 * @param string $ua User agent.
 * @return int
 */
function device_class( $ua ) {
	$ua = (string) $ua;
	if ( preg_match( '/ipad|tablet|kindle|silk|playbook|(android(?!.*mobile))/i', $ua ) ) {
		return DEVICE_TABLET;
	}
	if ( preg_match( '/mobi|iphone|ipod|android|blackberry|opera mini|iemobile/i', $ua ) ) {
		return DEVICE_MOBILE;
	}
	return DEVICE_DESKTOP;
}

/**
 * Host of the referring page, without "www.". Only the host is kept, never the path.
 *
 * @param string $referrer Referrer.
 * @return string
 */
function referrer_host( $referrer ) {
	$host = strtolower( (string) wp_parse_url( (string) $referrer, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	return substr( preg_replace( '/[^a-z0-9.-]/', '', $host ), 0, 100 );
}

/**
 * Converts a local "Y-m-d H:i" of the site to Unix time.
 *
 * @param string $local Local date-time.
 * @return int|null
 */
function local_to_timestamp( $local ) {
	$local = clean_local_datetime( $local );
	if ( '' === $local ) {
		return null;
	}
	$d = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $local, wp_timezone() );
	return $d ? $d->getTimestamp() : null;
}

/**
 * Converts Unix time to the site's local "Y-m-d\TH:i" for datetime-local fields.
 *
 * @param int|null $ts Unix time.
 * @return string
 */
function timestamp_to_local( $ts ) {
	return $ts ? wp_date( 'Y-m-d\TH:i', (int) $ts ) : '';
}

/**
 * Version of an asset file: plugin version plus modification time, so browsers load a
 * changed file right away.
 *
 * @param string $file File name in assets/.
 * @return string
 */
function asset_ver( $file ) {
	$path = dirname( CLEAN_SHORT_LINKS_FILE ) . '/assets/' . $file;
	return CLEAN_SHORT_LINKS_VERSION . '.' . ( file_exists( $path ) ? filemtime( $path ) : 0 );
}

/**
 * Who may manage short links.
 *
 * @return string Capability.
 */
function capability() {
	return apply_filters( 'clean_short_links_capability', 'edit_others_posts' );
}

/* ---------------------------------------------------------------------------
 * Variants by device, operating system and screen width
 * ------------------------------------------------------------------------ */

/**
 * Device class as a word.
 *
 * @param int $device DEVICE_* constant.
 * @return string desktop, mobile or tablet.
 */
function device_key( $device ) {
	return DEVICE_MOBILE === (int) $device ? 'mobile' : ( DEVICE_TABLET === (int) $device ? 'tablet' : 'desktop' );
}

/**
 * Operating system of the visitor – from the client hint browsers send anyway
 * (Sec-CH-UA-Platform), otherwise from the user agent. Nothing of it is stored.
 *
 * @param string $ua       User agent.
 * @param string $platform Value of Sec-CH-UA-Platform, e.g. "Android" with quotes.
 * @return string One of OS_KEYS or "other".
 */
function os_class( $ua, $platform = '' ) {
	$platform = strtolower( trim( (string) $platform, " \t\"" ) );
	$map      = array(
		'android'  => 'android',
		'ios'      => 'ios',
		'windows'  => 'windows',
		'macos'    => 'macos',
		'linux'    => 'linux',
		'chrome os' => 'linux',
		'chromeos' => 'linux',
	);
	if ( isset( $map[ $platform ] ) ) {
		return $map[ $platform ];
	}
	$ua = (string) $ua;
	if ( preg_match( '/iphone|ipad|ipod/i', $ua ) ) {
		return 'ios';
	}
	if ( preg_match( '/android/i', $ua ) ) {
		return 'android';
	}
	if ( preg_match( '/windows/i', $ua ) ) {
		return 'windows';
	}
	if ( preg_match( '/mac os x|macintosh/i', $ua ) ) {
		return 'macos';
	}
	if ( preg_match( '/linux|cros|x11/i', $ua ) ) {
		return 'linux';
	}
	return 'other';
}

/**
 * Cleans the variants of a link: each with an optional device, operating system and
 * screen width range, and a target. At most 20.
 *
 * @param mixed $in Raw value.
 * @return array[] Each {device, os, min_w, max_w, target}.
 */
function clean_variants( $in ) {
	$out = array();
	foreach ( is_array( $in ) ? $in : array() as $v ) {
		if ( ! is_array( $v ) ) {
			continue;
		}
		$target = clean_target( $v['target'] ?? '' );
		if ( '' === $target ) {
			continue;
		}
		$device = in_array( $v['device'] ?? '', array( 'mobile', 'tablet', 'desktop' ), true ) ? $v['device'] : '';
		$os     = in_array( $v['os'] ?? '', OS_KEYS, true ) ? $v['os'] : '';
		$min    = min( 10000, absint( $v['min_w'] ?? 0 ) );
		$max    = min( 10000, absint( $v['max_w'] ?? 0 ) );
		if ( $max && $min > $max ) {
			list( $min, $max ) = array( $max, $min );
		}
		if ( '' === $device && '' === $os && ! $min && ! $max ) {
			continue; // A variant without a condition would hide the main target.
		}
		$out[] = array(
			'device' => $device,
			'os'     => $os,
			'min_w'  => $min,
			'max_w'  => $max,
			'target' => $target,
		);
		if ( count( $out ) >= 20 ) {
			break;
		}
	}
	return $out;
}

/**
 * Which variant applies? Device and operating system are known on the server; screen
 * widths only in the browser.
 *
 * @param array[] $variants Clean variants.
 * @param string  $device   desktop, mobile or tablet.
 * @param string  $os       One of OS_KEYS or "other".
 * @return array|null Null: the normal target. {target}: this variant. {screen: [[min, max,
 *                    target], …], fallback: target|null}: the browser decides by its width,
 *                    in this order; fallback when none fits (null = the normal target).
 */
function variant_plan( array $variants, $device, $os ) {
	$screen = array();
	foreach ( $variants as $v ) {
		if ( ( '' !== $v['device'] && $v['device'] !== $device ) || ( '' !== $v['os'] && $v['os'] !== $os ) ) {
			continue;
		}
		if ( ! $v['min_w'] && ! $v['max_w'] ) {
			if ( ! $screen ) {
				return array( 'target' => $v['target'] );
			}
			return array(
				'screen'   => $screen,
				'fallback' => $v['target'],
			);
		}
		$screen[] = array( $v['min_w'], $v['max_w'], $v['target'] );
	}
	return $screen ? array(
		'screen'   => $screen,
		'fallback' => null,
	) : null;
}

/* ---------------------------------------------------------------------------
 * Further domains
 * ------------------------------------------------------------------------ */

/**
 * Cleans a list of host names (domains and subdomains, lower case, without scheme or path).
 *
 * @param mixed $in List or text.
 * @return string[]
 */
function clean_hosts( $in ) {
	$list = is_array( $in ) ? $in : preg_split( '/[\s,]+/', (string) $in );
	$out  = array();
	foreach ( $list as $h ) {
		$h = strtolower( trim( (string) $h ) );
		$h = preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $h );
		$h = preg_replace( '#[/?\#:].*$#', '', $h );
		$h = rtrim( $h, '.' );
		if ( '' !== $h && strlen( $h ) <= 190 && preg_match( '/^(?=.{1,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $h ) ) {
			$out[ $h ] = $h;
		}
	}
	return array_values( $out );
}

/**
 * The QR address in capitals if that fits the compact alphanumeric QR mode – scheme, host
 * and short links are case-insensitive, so the uppercase form works the same.
 *
 * @param string $url URL.
 * @return string Uppercase URL, or the URL unchanged if it does not fit.
 */
function qr_uppercase( $url ) {
	$upper = strtoupper( $url );
	return preg_match( '#^[0-9A-Z $%*+\-./:]+$#', $upper ) && ! is_multisite_path_case_sensitive( $url ) ? $upper : $url;
}

/**
 * In a subdirectory network the site path is part of the URL and compared as typed by
 * WordPress – keep those URLs as they are.
 *
 * @param string $url URL.
 * @return bool
 */
function is_multisite_path_case_sensitive( $url ) {
	if ( ! is_multisite() || is_subdomain_install() ) {
		return false;
	}
	$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	return '/' !== $path && '' !== $path && false !== strpos( $url, $path );
}

/* ---------------------------------------------------------------------------
 * Handing a short address over to another link, temporary changes
 * ------------------------------------------------------------------------ */

/**
 * Readable name of the state of a link.
 *
 * @param string $state State from link_state().
 * @return string
 */
function state_label( $state ) {
	$labels = array(
		'active'      => __( 'Active', 'clean-short-links' ),
		'waiting'     => __( 'Starts later', 'clean-short-links' ),
		'expired'     => __( 'Expired', 'clean-short-links' ),
		'paused'      => __( 'Paused', 'clean-short-links' ),
		'exhausted'   => __( 'Limit reached', 'clean-short-links' ),
		'unreachable' => __( 'Temporarily unreachable', 'clean-short-links' ),
		'gone'        => __( 'Permanently unreachable', 'clean-short-links' ),
	);
	return $labels[ $state ] ?? $state;
}

/**
 * What taking over a short address that is in use means – for the link that holds it.
 *
 * Effects: "new_slug" (the holder's main address: the holder gets a new random one),
 * "drop_qr" (its QR address: its codes fall back to the main address), "drop" (an alias,
 * channel or location address: it is simply gone) and "release" (a retired address, also
 * one of a deleted link). Temporary: instead of moving, the address leads to the new link
 * until a date and then back – only possible for the main address of a link that works
 * right now, as only then does a rule of the holder take effect.
 *
 * @param string     $kind   Kind of the address: main, qr, alias, channel, place or retired.
 * @param array|null $holder The link that holds it, null if it was deleted.
 * @param int        $taker  ID of the link that wants it, 0 for a new one.
 * @param int        $now    Unix time.
 * @return array{allowed:bool,reason:string,effect:string,temporary:bool}
 */
function takeover_plan( $kind, $holder, $taker, $now ) {
	$out = array(
		'allowed'   => false,
		'reason'    => '',
		'effect'    => '',
		'temporary' => false,
	);
	if ( 'retired' === $kind ) {
		$out['allowed'] = true;
		$out['effect']  = 'release';
		return $out;
	}
	if ( ! $holder ) {
		// An address of a link that no longer exists, without being retired: a leftover.
		$out['allowed'] = true;
		$out['effect']  = 'release';
		return $out;
	}
	if ( ! empty( $holder['parent_id'] ) ) {
		$out['reason'] = __( 'This address belongs to an invitation link and cannot be handed over.', 'clean-short-links' );
		return $out;
	}
	if ( '' !== (string) ( $holder['meta']['nextcloud'] ?? '' ) ) {
		$out['reason'] = __( 'This address belongs to a Nextcloud share and follows it – change it in Nextcloud.', 'clean-short-links' );
		return $out;
	}
	if ( (int) $taker > 0 && (int) $holder['id'] === (int) $taker ) {
		$out['reason'] = __( 'This is already an address of this short link.', 'clean-short-links' );
		return $out;
	}
	$out['allowed']   = true;
	$out['effect']    = 'main' === $kind ? 'new_slug' : ( 'qr' === $kind ? 'drop_qr' : 'drop' );
	$out['temporary'] = 'main' === $kind && 'active' === takeover_holder_state( $holder, $now );
	return $out;
}

/**
 * State of a link for the takeover question – without the link check, which says nothing
 * about whether a rule of the link takes effect.
 *
 * @param array $link Link.
 * @param int   $now  Unix time.
 * @return string active, paused, waiting, expired or exhausted.
 */
function takeover_holder_state( array $link, $now ) {
	if ( 'active' !== ( $link['status'] ?? 'active' ) ) {
		return 'paused';
	}
	if ( ! empty( $link['starts_at'] ) && $now < (int) $link['starts_at'] ) {
		return 'waiting';
	}
	if ( ! empty( $link['ends_at'] ) && $now >= (int) $link['ends_at'] ) {
		return 'expired';
	}
	return limit_reached( $link ) ? 'exhausted' : 'active';
}

/**
 * A temporary rule: leads to a target until a moment, then the link is as before.
 *
 * @param string $target Target (post:ID, link:ID or URL).
 * @param string $until  Local date and time "Y-m-d H:i".
 * @param string $label  Name of the rule.
 * @return array|null Null if the target or the time is not valid.
 */
function temp_rule( $target, $until, $label = '' ) {
	$target = clean_target( $target );
	$until  = clean_local_datetime( $until );
	if ( '' === $target || '' === $until ) {
		return null;
	}
	return array(
		'label'     => sanitize_text_field( $label ),
		'from'      => '',
		'to'        => $until,
		'days'      => array(),
		'time_from' => '',
		'time_to'   => '',
		'target'    => $target,
		'source'    => 'temp',
	);
}

/**
 * Is a rule a temporary change?
 *
 * @param array $rule Rule.
 * @return bool
 */
function is_temp_rule( array $rule ) {
	return 'temp' === ( $rule['source'] ?? '' );
}

/**
 * Adds a temporary rule in front of all others, so it wins; a link has at most one.
 *
 * @param array $rules Rules of the link.
 * @param array $rule  The temporary rule.
 * @return array
 */
function with_temp_rule( array $rules, array $rule ) {
	return array_merge( array( $rule ), without_temp_rules( $rules ) );
}

/**
 * The rules without temporary changes (all of them, or only those that are over).
 *
 * @param array                   $rules Rules.
 * @param \DateTimeImmutable|null $now   Only those that ended before this moment; null for all.
 * @return array
 */
function without_temp_rules( array $rules, $now = null ) {
	$stamp = $now ? $now->format( 'Y-m-d H:i' ) : null;
	return array_values(
		array_filter(
			$rules,
			fn( $r ) => ! is_temp_rule( (array) $r ) || ( null !== $stamp && ( '' === ( $r['to'] ?? '' ) || $stamp < $r['to'] ) )
		)
	);
}

/**
 * The temporary change of a link that is still running, or null.
 *
 * @param array              $link Link.
 * @param \DateTimeImmutable $now  Now, in the site's time zone.
 * @return array|null
 */
function running_temp_rule( array $link, \DateTimeImmutable $now ) {
	foreach ( (array) ( $link['rules'] ?? array() ) as $r ) {
		if ( is_temp_rule( (array) $r ) && ( '' === ( $r['to'] ?? '' ) || $now->format( 'Y-m-d H:i' ) < $r['to'] ) ) {
			return $r;
		}
	}
	return null;
}

/**
 * Does an address lie on this site (same host, "www." does not count)? Used to offer
 * linking a URL target to the post it shows.
 *
 * @param string $url  Address.
 * @param string $home Home URL of the site.
 * @return bool
 */
function on_own_site( $url, $home ) {
	$host = fn( $u ) => preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( (string) $u, PHP_URL_HOST ) ) );
	return preg_match( '#^https?://#i', (string) $url ) && '' !== $host( $url ) && $host( $url ) === $host( $home );
}

/**
 * The fields of a link with only its target changed – for linking it to a post later.
 * Starting with the publication only stays when the new target is content.
 *
 * @param array  $old    Link.
 * @param string $target New target.
 * @return array Fields for save_link().
 */
function retarget_data( array $old, $target ) {
	$data           = editor_changes( $old, array() );
	$data['target'] = clean_target( $target );
	if ( 'publish' === $data['start_mode'] && ! target_post_id( $data['target'] ) ) {
		$data['start_mode'] = '';
	}
	return $data;
}
