<?php
/**
 * Database: the tables of a site and reading/writing links.
 *
 * Three tables per site:
 *  - links:  one row per short link,
 *  - slugs:  every short address in use (main, QR, old aliases, retired ones),
 *  - clicks: visits added up per day, link, source, device and referring host.
 *
 * @package CleanShortLinks
 */

namespace CleanShortLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables of this plugin; there is no WordPress API for them.

const DB_VERSION = 4;

// Version of the network-wide routes table (further domains).
const ROUTES_VERSION = 1;


/**
 * Table names of the current site.
 *
 * @return array{links:string,slugs:string,clicks:string}
 */
function tables() {
	global $wpdb;
	return array(
		'links'  => $wpdb->prefix . 'cleansl_links',
		'slugs'  => $wpdb->prefix . 'cleansl_slugs',
		'clicks' => $wpdb->prefix . 'cleansl_clicks',
	);
}

/**
 * Creates or updates the tables of the current site.
 */
function install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t       = tables();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$t['links']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(255) NOT NULL DEFAULT '',
  target text NOT NULL,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  slug varchar(64) NOT NULL DEFAULT '',
  qr_slug varchar(64) NOT NULL DEFAULT '',
  kind varchar(12) NOT NULL DEFAULT 'random',
  root tinyint(1) NOT NULL DEFAULT 0,
  start_mode varchar(10) NOT NULL DEFAULT '',
  starts_at bigint(20) unsigned NOT NULL DEFAULT 0,
  ends_at bigint(20) unsigned NOT NULL DEFAULT 0,
  fallback text NOT NULL,
  rules longtext NOT NULL,
  qr longtext NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'active',
  author bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  max_clicks int(10) unsigned NOT NULL DEFAULT 0,
  clicks bigint(20) unsigned NOT NULL DEFAULT 0,
  check_status varchar(12) NOT NULL DEFAULT '',
  check_info text NULL,
  checked_at bigint(20) unsigned NOT NULL DEFAULT 0,
  broken_since bigint(20) unsigned NOT NULL DEFAULT 0,
  meta longtext NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY slug (slug),
  KEY parent_id (parent_id)
) $charset;
CREATE TABLE {$t['slugs']} (
  slug varchar(64) NOT NULL,
  link_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(10) NOT NULL DEFAULT 'main',
  created_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (slug),
  KEY link_id (link_id)
) $charset;
CREATE TABLE {$t['clicks']} (
  link_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  source tinyint(3) unsigned NOT NULL DEFAULT 0,
  device tinyint(3) unsigned NOT NULL DEFAULT 0,
  referrer varchar(100) NOT NULL DEFAULT '',
  hits int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (link_id,day,source,device,referrer),
  KEY day (day)
) $charset;"
	);
	// A site that has never run the plugin starts without passing the parameters of a short
	// link on to the target (they are switched on in the settings); sites that already work
	// with it keep their behaviour.
	if ( false === get_option( 'clean_short_links_db' ) && false === get_option( 'clean_short_links_site' ) ) {
		add_option( 'clean_short_links_site', array( 'pass_query' => 0 ) );
	}
	update_option( 'clean_short_links_db', DB_VERSION );
	if ( ! wp_next_scheduled( 'clean_short_links_prune' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'clean_short_links_prune' );
	}
	if ( ! wp_next_scheduled( 'clean_short_links_check' ) ) {
		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'clean_short_links_check' );
	}
}

/*
 * Every site creates its tables the first time the plugin runs there – also sites that
 * are added to the network later. The check is a single autoloaded option.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( (int) get_option( 'clean_short_links_db' ) !== DB_VERSION ) {
			install();
		}
		if ( (int) ( is_multisite() ? get_site_option( 'clean_short_links_routes_db' ) : get_option( 'clean_short_links_routes_db' ) ) !== ROUTES_VERSION ) {
			install_routes();
		}
	},
	5
);

/**
 * The network-wide table of further domains: which link of which site answers on which
 * host under which short address.
 *
 * @return string
 */
function routes_table() {
	global $wpdb;
	return $wpdb->base_prefix . 'cleansl_routes';
}

/**
 * Creates or updates the routes table.
 */
function install_routes() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t       = routes_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$t} (
  host varchar(190) NOT NULL,
  slug varchar(64) NOT NULL,
  blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
  link_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(10) NOT NULL DEFAULT 'main',
  PRIMARY KEY  (host,slug),
  KEY link (blog_id,link_id)
) $charset;"
	);
	if ( is_multisite() ) {
		update_site_option( 'clean_short_links_routes_db', ROUTES_VERSION );
	} else {
		update_option( 'clean_short_links_routes_db', ROUTES_VERSION );
	}
}

/**
 * Host of a URL, lower case.
 *
 * @param string $url URL.
 * @return string
 */
function url_host( $url ) {
	return strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
}

/**
 * Hosts a link may additionally be offered on: the other sites of the network.
 *
 * @return array<string,array{name:string,blog_id:int,short:bool}> Host => site.
 */
function offer_hosts() {
	$out = array();
	if ( ! is_multisite() ) {
		return $out;
	}
	$own   = url_host( home_url( '/' ) );
	$short = array_map( 'intval', (array) network_settings()['short_sites'] );
	foreach ( get_sites(
		array(
			'number'   => 200,
			'deleted'  => 0,
			'archived' => 0,
			'spam'     => 0,
		)
	) as $site ) {
		$host = strtolower( $site->domain );
		if ( $host === $own || '/' !== $site->path ) {
			continue; // Sites in a subdirectory share the host of the main site.
		}
		// Short domains are open to every site. The domains of other sites only when the
		// network allows it – otherwise an editor of one site could take over addresses on
		// the domain of another (e.g. the main site).
		if ( ! in_array( (int) $site->blog_id, $short, true ) && empty( network_settings()['cross_sites'] ) ) {
			continue;
		}
		$details      = get_blog_details( (int) $site->blog_id );
		$out[ $host ] = array(
			'name'    => $details && '' !== $details->blogname ? $details->blogname : $host,
			'blog_id' => (int) $site->blog_id,
			'short'   => in_array( (int) $site->blog_id, $short, true ),
		);
	}
	uasort(
		$out,
		function ( $a, $b ) {
			return (int) $b['short'] <=> (int) $a['short'];
		}
	);
	// Subdomains without a site of their own (sunrise.php). They belong to the network's own
	// domain: a short domain is a link site of its own and does not offer them.
	foreach ( is_short_site() ? array() : alias_hosts() as $host ) {
		if ( ! isset( $out[ $host ] ) && $host !== $own ) {
			$out[ $host ] = array(
				'name'    => $host,
				'blog_id' => 0,
				'short'   => false,
				'alias'   => true,
			);
		}
	}
	return $out;
}

/**
 * The further domains a new short link is offered on without asking: the first short domain,
 * so the link reads as short as it can. Nothing on a short domain itself.
 *
 * @return string[]
 */
function default_hosts() {
	if ( is_short_site() ) {
		return array();
	}
	foreach ( offer_hosts() as $host => $h ) {
		if ( ! empty( $h['short'] ) ) {
			return array( $host );
		}
	}
	return array();
}

/**
 * A short address for a new link made without a form: the wished one when it is free on the
 * default hosts too, else the first free alternative.
 *
 * @param string   $slug  Wished short address (free on this site).
 * @param string[] $hosts Hosts the link is offered on.
 * @return string
 */
function slug_for_hosts( $slug, array $hosts ) {
	if ( ! $hosts || ! hosts_taken( $slug, $hosts ) ) {
		return $slug;
	}
	$alt = host_alternatives( $slug, $hosts );
	return $alt ? $alt[0] : unique_random_slug();
}

/**
 * Keeps only further domains the network offers. Domains a link already had stay as long as
 * they are offered, so saving never adds one behind the network's back.
 *
 * @param array      $meta Clean meta.
 * @param array|null $old  The link before saving.
 * @return array
 */
function offered_hosts_only( array $meta, $old = null ) {
	$meta['hosts'] = array_values( array_intersect( $meta['hosts'], array_keys( offer_hosts() ) ) );
	return $meta;
}

/**
 * Is a site still allowed to answer: not deleted, archived or marked as spam?
 *
 * @param int $blog_id Site ID.
 * @return bool
 */
function site_serves( $blog_id ) {
	$site = get_site( (int) $blog_id );
	return $site && ! (int) $site->deleted && ! (int) $site->archived && ! (int) $site->spam;
}

/**
 * Is a short address free on another host – on that site and among the routes?
 *
 * @param string $host    Host.
 * @param string $slug    Short address.
 * @param int    $link_id Link that wants it.
 * @return bool
 */
function route_free( $host, $slug, $link_id ) {
	global $wpdb;
	$blog = get_current_blog_id();
	$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT blog_id, link_id FROM %i WHERE host = %s AND slug = %s', routes_table(), $host, $slug ) );
	if ( $row && ( (int) $row->blog_id !== $blog || (int) $row->link_id !== (int) $link_id ) ) {
		return false;
	}
	$hosts = offer_hosts();
	if ( ! empty( $hosts[ $host ]['blog_id'] ) && is_multisite() ) {
		switch_to_blog( $hosts[ $host ]['blog_id'] );
		$taken = (int) get_option( 'clean_short_links_db' ) === DB_VERSION && null !== slug_owner( $slug );
		restore_current_blog();
		if ( $taken ) {
			return false;
		}
	}
	return true;
}

/**
 * Writes the routes of a link for its further domains.
 *
 * @param array $link Link.
 */
function sync_routes( array $link ) {
	global $wpdb;
	$blog = get_current_blog_id();
	$wpdb->delete(
		routes_table(),
		array(
			'blog_id' => $blog,
			'link_id' => (int) $link['id'],
		)
	);
	$offered = offer_hosts();
	foreach ( $link['meta']['hosts'] as $host ) {
		if ( ! isset( $offered[ $host ] ) ) {
			continue;
		}
		$slugs = array( $link['slug'] => 'main' );
		if ( '' !== $link['qr_slug'] ) {
			$slugs[ $link['qr_slug'] ] = 'qr';
		}
		foreach ( array( 'channel', 'place' ) as $extra ) {
			foreach ( array_keys( channel_slugs( $link['id'], $link['slug'], $extra ) ) as $s ) {
				$slugs[ $s ] = $extra;
			}
		}
		foreach ( $slugs as $slug => $kind ) {
			if ( route_free( $host, $slug, $link['id'] ) ) {
				$wpdb->replace(
					routes_table(),
					array(
						'host'    => $host,
						'slug'    => $slug,
						'blog_id' => $blog,
						'link_id' => (int) $link['id'],
						'kind'    => $kind,
					)
				);
			}
		}
	}
	forget_links();
}

/**
 * Removes all routes of a link.
 *
 * @param int $id Link ID.
 */
function drop_routes( $id ) {
	global $wpdb;
	$wpdb->delete(
		routes_table(),
		array(
			'blog_id' => get_current_blog_id(),
			'link_id' => (int) $id,
		)
	);
}

/**
 * A short address on this host that belongs to another site.
 *
 * @param string $host Host.
 * @param string $slug Short address.
 * @return array{blog_id:int,link_id:int,kind:string}|null
 */
function find_route( $host, $slug ) {
	global $wpdb;
	$key = 'route:' . routes_gen() . ':' . $host . '/' . $slug;
	$hit = wp_cache_get( $key, 'clean_short_links_routes' );
	if ( false !== $hit ) {
		return $hit ? $hit : null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT blog_id, link_id, kind FROM %i WHERE host = %s AND slug = %s', routes_table(), $host, $slug ) );
	$out = $row ? array(
		'blog_id' => (int) $row->blog_id,
		'link_id' => (int) $row->link_id,
		'kind'    => (string) $row->kind,
	) : null;
	wp_cache_set( $key, $out ? $out : 0, 'clean_short_links_routes', 300 );
	return $out;
}

/**
 * Whether a short address on another host is free for a link: no route there, or the route is this link's.
 *
 * @param string $host    Host.
 * @param string $slug    Short address.
 * @param int    $link_id Link that wants it (0 for a new one).
 * @return bool
 */
function host_slug_free( $host, $slug, $link_id = 0 ) {
	if ( (int) get_site_option( 'clean_short_links_routes_db' ) !== ROUTES_VERSION ) {
		return true;
	}
	$route = find_route( $host, $slug );
	return ! $route || ( (int) $route['blog_id'] === get_current_blog_id() && (int) $link_id > 0 && (int) $route['link_id'] === (int) $link_id );
}

/**
 * Hosts among $hosts on which a short address is already taken.
 *
 * @param string   $slug    Short address.
 * @param string[] $hosts   Hosts the link is offered on.
 * @param int      $link_id Link.
 * @return string[]
 */
function hosts_taken( $slug, array $hosts, $link_id = 0 ) {
	$offer = offer_hosts();
	$out   = array();
	foreach ( $hosts as $host ) {
		$host = strtolower( (string) $host );
		if ( isset( $offer[ $host ] ) && ! host_slug_free( $host, $slug, $link_id ) ) {
			$out[] = $host;
		}
	}
	return $out;
}

/**
 * Free alternatives for a short address that is taken on one of the hosts: free on this site and
 * on every host the link is offered on.
 *
 * @param string   $slug    Wished short address.
 * @param string[] $hosts   Hosts the link is offered on.
 * @param int      $link_id Link.
 * @return string[]
 */
function host_alternatives( $slug, array $hosts, $link_id = 0 ) {
	$locale = determine_locale();
	return alternatives_for(
		$slug,
		function ( $c ) use ( $hosts, $link_id ) {
			return is_valid_slug( $c ) && slug_available( $c, $link_id ) && ! in_array( $c, reserved_words(), true ) && ! hosts_taken( $c, $hosts, $link_id );
		},
		function () use ( $locale ) {
			return memorable_slug( $locale );
		}
	);
}

/**
 * Cache generation of the routes, raised on every change.
 *
 * @return int
 */
function routes_gen() {
	$gen = wp_cache_get( 'gen', 'clean_short_links_routes' );
	if ( false === $gen ) {
		$gen = time();
		wp_cache_set( 'gen', $gen, 'clean_short_links_routes' );
	}
	return (int) $gen;
}

/**
 * Cache generation of the links of this site, raised on every change – so cached
 * lookups never outlive an edit.
 *
 * @return int
 */
function links_gen() {
	$gen = wp_cache_get( 'gen', 'clean_short_links' );
	if ( false === $gen ) {
		$gen = time();
		wp_cache_set( 'gen', $gen, 'clean_short_links' );
	}
	return (int) $gen;
}

/**
 * Forgets cached lookups after a change.
 */
function forget_links() {
	wp_cache_set( 'gen', links_gen() + 1, 'clean_short_links' );
	wp_cache_set( 'gen', routes_gen() + 1, 'clean_short_links_routes' );
}

/**
 * Turns a database row into a link array.
 *
 * @param object|array|null $row Row.
 * @return array|null
 */
function row_to_link( $row ) {
	if ( ! $row ) {
		return null;
	}
	$row   = (array) $row;
	$rules = json_decode( (string) $row['rules'], true );
	$qr    = json_decode( (string) $row['qr'], true );
	$check = json_decode( (string) ( $row['check_info'] ?? '' ), true );
	$meta  = json_decode( (string) ( $row['meta'] ?? '' ), true );
	return array(
		'id'         => (int) $row['id'],
		'title'      => (string) $row['title'],
		'target'     => (string) $row['target'],
		'post_id'    => (int) $row['post_id'],
		'slug'       => (string) $row['slug'],
		'qr_slug'    => (string) $row['qr_slug'],
		'kind'       => (string) $row['kind'],
		'root'       => (int) $row['root'],
		'start_mode' => (string) $row['start_mode'],
		'starts_at'  => (int) $row['starts_at'] ? (int) $row['starts_at'] : null,
		'ends_at'    => (int) $row['ends_at'] ? (int) $row['ends_at'] : null,
		'fallback'   => (string) $row['fallback'],
		'rules'      => is_array( $rules ) ? $rules : array(),
		'qr'         => is_array( $qr ) ? $qr : array(),
		'status'     => (string) $row['status'],
		'author'     => (int) $row['author'],
		'created_at' => (int) $row['created_at'],
		'updated_at' => (int) $row['updated_at'],
		'parent_id'  => (int) ( $row['parent_id'] ?? 0 ),
		'meta'       => clean_meta( is_array( $meta ) ? $meta : array() ),
		'max_clicks' => (int) ( $row['max_clicks'] ?? 0 ),
		'clicks'     => (int) ( $row['clicks'] ?? 0 ),
		'check'      => array(
			'status' => (string) ( $row['check_status'] ?? '' ),
			'items'  => is_array( $check ) ? $check : array(),
			'at'     => (int) ( $row['checked_at'] ?? 0 ),
			'since'  => (int) ( $row['broken_since'] ?? 0 ),
		),
	);
}

/**
 * A link by ID.
 *
 * @param int $id ID.
 * @return array|null
 */
function link_by_id( $id ) {
	global $wpdb;
	return row_to_link( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', tables()['links'], $id ) ) );
}

/**
 * The newest link that leads to a post.
 *
 * @param int $post_id Post ID.
 * @return array|null
 */
function get_link_for_post( $post_id ) {
	global $wpdb;
	return row_to_link( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT 1', tables()['links'], $post_id ) ) );
}

/**
 * Looks up a short address.
 *
 * @param string $slug Normalized short address.
 * @return array{0:array|null,1:string}|null Link (null for retired addresses) and kind of the address.
 */
function find_slug( $slug ) {
	global $wpdb;
	// The answer is kept in the object cache (if the site has a persistent one) until the
	// next change – links with a click limit are always read fresh.
	$key = 'slug:' . links_gen() . ':' . $slug;
	$hit = wp_cache_get( $key, 'clean_short_links' );
	if ( false !== $hit ) {
		return $hit ? $hit : null;
	}
	$t   = tables();
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT link_id, kind FROM %i WHERE slug = %s', $t['slugs'], $slug ) );
	$out = null;
	if ( $row && 'retired' === $row->kind ) {
		$out = array( null, 'retired' );
	} elseif ( $row ) {
		$link = link_by_id( (int) $row->link_id );
		$out  = $link ? array( $link, $row->kind ) : null;
	}
	if ( ! $out || ( empty( $out[0]['max_clicks'] ) && empty( $out[0]['parent_id'] ) ) ) {
		wp_cache_set( $key, $out ? $out : 0, 'clean_short_links', $out ? 600 : 60 );
	}
	return $out;
}

/**
 * Who uses a short address?
 *
 * @param string $slug Normalized short address.
 * @return object|null Row with link_id and kind.
 */
function slug_owner( $slug ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT link_id, kind FROM %i WHERE slug = %s', tables()['slugs'], $slug ) );
}

/**
 * Is a short address free for a link (or already its own)?
 *
 * @param string $slug    Normalized short address.
 * @param int    $link_id The link that wants it, 0 for a new one.
 * @return bool
 */
function slug_available( $slug, $link_id = 0 ) {
	$owner = slug_owner( $slug );
	if ( $owner ) {
		return $link_id && (int) $owner->link_id === (int) $link_id && 'retired' !== $owner->kind;
	}
	// Another site of the network may already offer this short address on this host.
	$route = is_multisite() && (int) ( get_site_option( 'clean_short_links_routes_db' ) ) === ROUTES_VERSION ? find_route( url_host( home_url( '/' ) ), $slug ) : null;
	return ! $route || ( $route['blog_id'] === get_current_blog_id() && $route['link_id'] === (int) $link_id );
}

/**
 * A free random short address.
 *
 * @return string
 */
function unique_random_slug( $min = 5 ) {
	for ( $len = $min; $len < 14; $len++ ) {
		for ( $i = 0; $i < 8; $i++ ) {
			$s = random_slug( $len );
			if ( slug_available( $s ) && ! in_array( $s, reserved_words(), true ) ) {
				return $s;
			}
		}
	}
	return random_slug( 12 );
}

/**
 * A free memorable short address; adds a number if all tries are taken.
 *
 * @return string
 */
function unique_memorable_slug() {
	$locale = determine_locale();
	for ( $i = 0; $i < 12; $i++ ) {
		$s = memorable_slug( $locale );
		if ( slug_available( $s ) ) {
			return $s;
		}
	}
	return unique_numbered( memorable_slug( $locale ) );
}

/**
 * Adds -2, -3, … until the short address is free.
 *
 * @param string $slug    Base.
 * @param int    $link_id Link that wants it.
 * @return string
 */
function unique_numbered( $slug, $link_id = 0 ) {
	if ( '' === $slug ) {
		return unique_random_slug();
	}
	if ( slug_available( $slug, $link_id ) && ! in_array( $slug, reserved_words(), true ) ) {
		return $slug;
	}
	for ( $n = 2; $n < 1000; $n++ ) {
		$s = substr( $slug, 0, 58 ) . '-' . $n;
		if ( slug_available( $s, $link_id ) ) {
			return $s;
		}
	}
	return unique_random_slug();
}

/**
 * Suggests a short address of a kind.
 *
 * @param string $kind  random, memorable or title.
 * @param string $title Title for kind "title".
 * @return string
 */
function suggest_slug( $kind, $title = '' ) {
	if ( 'memorable' === $kind ) {
		return unique_memorable_slug();
	}
	if ( 'title' === $kind ) {
		return unique_numbered( title_slug( $title ) );
	}
	return unique_random_slug();
}

/**
 * The plain title of a post as written – without the "Private:" or "Protected:" that
 * WordPress puts in front of displayed titles, and without tags or entities.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function plain_post_title( $post_id ) {
	$post = get_post( (int) $post_id );
	return $post ? trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES, 'UTF-8' ) ) : '';
}

/**
 * Checks a wished short address.
 *
 * @param string $slug    Raw short address.
 * @param int    $link_id Link that wants it.
 * @return array{slug:string,ok:bool,message:string,reserved:bool}
 */
function check_slug( $slug, $link_id = 0 ) {
	$slug = normalize_slug( $slug );
	if ( ! is_valid_slug( $slug ) ) {
		return array(
			'slug'     => $slug,
			'ok'       => false,
			'reserved' => false,
			'message'  => __( 'Use letters, digits and dashes only.', 'clean-short-links' ),
		);
	}
	$site = site_settings();
	if ( ! empty( $site['bio_enabled'] ) && $slug === $site['bio_slug'] ) {
		return array(
			'slug'     => $slug,
			'ok'       => false,
			'reserved' => false,
			'message'  => __( 'This is the address of the link-in-bio page.', 'clean-short-links' ),
		);
	}
	if ( ! slug_available( $slug, $link_id ) ) {
		$owner = slug_owner( $slug );
		return array(
			'slug'     => $slug,
			'ok'       => false,
			'reserved' => false,
			'message'  => $owner && 'retired' === $owner->kind ? __( 'This short address was used before and is retired.', 'clean-short-links' ) : __( 'This short address is already taken.', 'clean-short-links' ),
		);
	}
	return array(
		'slug'     => $slug,
		'ok'       => true,
		'reserved' => in_array( $slug, reserved_words(), true ),
		'message'  => '',
	);
}

/**
 * Does the short form on the main address collide with content of the site?
 *
 * @param string $slug Short address.
 * @return string Empty if free, otherwise what is there.
 */
function root_collision( $slug ) {
	if ( in_array( $slug, reserved_words(), true ) ) {
		return __( 'a reserved word', 'clean-short-links' );
	}
	$page = get_page_by_path( $slug, OBJECT, get_post_types( array( 'public' => true ) ) );
	if ( $page && 'trash' !== $page->post_status ) {
		/* translators: %s: title of the page or post */
		return sprintf( __( '“%s”', 'clean-short-links' ), get_the_title( $page ) );
	}
	$post_id = url_to_postid( home_url( '/' . $slug . '/' ) );
	if ( $post_id ) {
		/* translators: %s: title of the page or post */
		return sprintf( __( '“%s”', 'clean-short-links' ), get_the_title( $post_id ) );
	}
	return '';
}

/**
 * Saves a link. Takes care of the short-address table.
 *
 * @param array $data Clean link fields; "id" updates an existing link.
 * @return int|\WP_Error Link ID.
 */
function save_link( array $data ) {
	global $wpdb;
	$t   = tables();
	$id  = (int) ( $data['id'] ?? 0 );
	$old = $id ? link_by_id( $id ) : null;
	if ( $id && ! $old ) {
		return new \WP_Error( 'missing', __( 'This short link no longer exists.', 'clean-short-links' ) );
	}
	$slug    = normalize_slug( $data['slug'] ?? '' );
	$qr_slug = normalize_slug( $data['qr_slug'] ?? '' );
	if ( ! is_valid_slug( $slug ) ) {
		return new \WP_Error( 'slug', __( 'The short address is not valid.', 'clean-short-links' ) );
	}
	// Asked for explicitly: the link that holds the address lets go of it – once everything else is valid.
	$take = ! slug_available( $slug, $id ) && ! empty( $data['take_slug'] ) && slug_owner( $slug );
	if ( ! $take && ! slug_available( $slug, $id ) ) {
		return new \WP_Error( 'slug', __( 'This short address is already taken.', 'clean-short-links' ) );
	}
	if ( '' !== $qr_slug && ( $qr_slug === $slug || ! is_valid_slug( $qr_slug ) ) ) {
		$qr_slug = '';
	}
	if ( '' !== $qr_slug && ! slug_available( $qr_slug, $id ) ) {
		return new \WP_Error( 'qr_slug', __( 'The QR short address is already taken.', 'clean-short-links' ) );
	}
	$target = clean_target( $data['target'] ?? '' );
	if ( '' === $target ) {
		return new \WP_Error( 'target', __( 'Please choose a target – a post, a page or a URL.', 'clean-short-links' ) );
	}
	if ( $id && target_link_id( $target ) === $id ) {
		return new \WP_Error( 'target', __( 'A short link cannot lead to itself.', 'clean-short-links' ) );
	}
	// Content that is not public (forms, templates, internal types) is no target – existing links keep theirs until changed.
	if ( target_post_id( $target ) && ( ! $old || $old['target'] !== $target ) && ! post_servable( get_post( target_post_id( $target ) ) ) ) {
		return new \WP_Error( 'target', __( 'This content is not public and cannot be the target of a short link.', 'clean-short-links' ) );
	}
	if ( $take ) {
		$plan = takeover_plan( slug_owner( $slug )->kind, slug_holder( $slug )['link'], $id, time() );
		if ( ! $plan['allowed'] ) {
			return new \WP_Error( 'slug', $plan['reason'] );
		}
		$released = release_slug( $slug, $id );
		if ( is_wp_error( $released ) ) {
			return $released;
		}
		if ( ! slug_available( $slug, $id ) ) {
			return new \WP_Error( 'slug', __( 'This short address is already taken.', 'clean-short-links' ) );
		}
	}

	$now = time();
	$row = array(
		'title'      => sanitize_text_field( $data['title'] ?? '' ),
		'target'     => $target,
		'post_id'    => target_post_id( $target ),
		'slug'       => $slug,
		'qr_slug'    => $qr_slug,
		'kind'       => in_array( $data['kind'] ?? '', array( 'random', 'memorable', 'title', 'custom', 'invite' ), true ) ? $data['kind'] : 'custom',
		'root'       => empty( $data['root'] ) ? 0 : 1,
		'start_mode' => in_array( $data['start_mode'] ?? '', array( 'date', 'publish' ), true ) ? $data['start_mode'] : '',
		'starts_at'  => (int) ( $data['starts_at'] ?? 0 ),
		'ends_at'    => (int) ( $data['ends_at'] ?? 0 ),
		'fallback'   => clean_target( $data['fallback'] ?? '' ),
		'rules'      => wp_json_encode( clean_rules( $data['rules'] ?? array() ) ),
		'qr'         => wp_json_encode( is_array( $data['qr'] ?? null ) ? $data['qr'] : ( $old['qr'] ?? new \stdClass() ) ),
		'status'     => 'paused' === ( $data['status'] ?? '' ) ? 'paused' : 'active',
		'max_clicks' => max( 0, (int) ( $data['max_clicks'] ?? 0 ) ),
		'meta'       => wp_json_encode( offered_hosts_only( clean_meta( $data['meta'] ?? ( $old['meta'] ?? array() ) ), $old ) ),
		'updated_at' => $now,
	);
	if ( 'date' !== $row['start_mode'] ) {
		$row['starts_at'] = 0;
	}

	if ( $old && ( $old['target'] !== $row['target'] || $old['fallback'] !== $row['fallback'] || wp_json_encode( $old['rules'] ) !== $row['rules'] ) ) {
		// Targets changed: old check results no longer apply.
		$row['check_status'] = '';
		$row['check_info']   = '[]';
		$row['checked_at']   = 0;
		$row['broken_since'] = 0;
	}
	if ( $old ) {
		$wpdb->update( $t['links'], $row, array( 'id' => $id ) );
	} else {
		$row['author']     = get_current_user_id();
		$row['created_at'] = $now;
		$row['parent_id']  = (int) ( $data['parent_id'] ?? 0 );
		$wpdb->insert( $t['links'], $row );
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new \WP_Error( 'db', __( 'The short link could not be saved.', 'clean-short-links' ) );
		}
	}
	$target_post = target_post_id( $target ) ? get_post( target_post_id( $target ) ) : null;
	if ( $target_post && 'publish' === $target_post->post_status ) {
		target_permalink( $target_post ); // Remember it while the post type is known.
	}

	// Short addresses: the old main address becomes an alias or is retired.
	if ( $old && $old['slug'] !== $slug ) {
		$keep = $data['old_slug'] ?? 'alias';
		$wpdb->update(
			$t['slugs'],
			array(
				'kind'    => 'retire' === $keep ? 'retired' : 'alias',
				'link_id' => $id,
			),
			array( 'slug' => $old['slug'] )
		);
	}
	if ( $old && '' !== $old['qr_slug'] && $old['qr_slug'] !== $qr_slug ) {
		$wpdb->delete( $t['slugs'], array( 'slug' => $old['qr_slug'] ) );
	}
	$wpdb->replace(
		$t['slugs'],
		array(
			'slug'       => $slug,
			'link_id'    => $id,
			'kind'       => 'main',
			'created_at' => $now,
		)
	);
	if ( '' !== $qr_slug ) {
		$wpdb->replace(
			$t['slugs'],
			array(
				'slug'       => $qr_slug,
				'link_id'    => $id,
				'kind'       => 'qr',
				'created_at' => $now,
			)
		);
	}
	$meta = clean_meta( json_decode( $row['meta'], true ) );
	sync_channel_slugs( $id, $slug, $meta['channels'], $old ? $old['slug'] : '' );
	sync_channel_slugs( $id, $slug, array_column( $meta['places'], 'key' ), $old ? $old['slug'] : '', 'place' );
	forget_links();
	$saved = link_by_id( $id );
	if ( $saved && ( $saved['meta']['hosts'] || ( $old && $old['meta']['hosts'] ) ) ) {
		sync_routes( $saved );
	}
	/**
	 * A link was saved.
	 *
	 * @param int        $id  Link ID.
	 * @param array|null $old The link before the change, null for a new one.
	 */
	do_action( 'clean_short_links_link_saved', $id, $old );
	return $id;
}

/**
 * Who holds a short address that is in use on this site, for the takeover question.
 *
 * @param string $slug Normalized short address.
 * @return array{slug:string,kind:string,link:array|null}|null Null if the address is free here.
 */
function slug_holder( $slug ) {
	$owner = slug_owner( $slug );
	if ( ! $owner ) {
		return null;
	}
	return array(
		'slug' => (string) $slug,
		'kind' => (string) $owner->kind,
		'link' => (int) $owner->link_id ? link_by_id( (int) $owner->link_id ) : null,
	);
}

/**
 * Takes a short address away from the link that holds it, so another link of this site can
 * use it. The holder keeps everything else: target, statistics, QR design, Wallet card.
 *
 * Its main address: it gets a new random one, its channel and location addresses follow, its
 * further domains are written anew. Its QR address: its codes use the main address again. An
 * alias, channel or location address, or a retired one (also of a deleted link): removed.
 *
 * @param string $slug  Normalized short address.
 * @param int    $taker ID of the link that wants it, 0 for a new one.
 * @return true|\WP_Error
 */
function release_slug( $slug, $taker = 0 ) {
	global $wpdb;
	$t      = tables();
	$holder = slug_holder( $slug );
	if ( ! $holder ) {
		return true;
	}
	$plan = takeover_plan( $holder['kind'], $holder['link'], (int) $taker, time() );
	if ( ! $plan['allowed'] ) {
		return new \WP_Error( 'slug', $plan['reason'] );
	}
	$link = $holder['link'];
	if ( 'new_slug' === $plan['effect'] ) {
		$new = unique_random_slug();
		$wpdb->update(
			$t['links'],
			array(
				'slug'       => $new,
				'kind'       => 'random',
				'updated_at' => time(),
			),
			array( 'id' => $link['id'] )
		);
		$wpdb->delete( $t['slugs'], array( 'slug' => $slug ) );
		$wpdb->replace(
			$t['slugs'],
			array(
				'slug'       => $new,
				'link_id'    => $link['id'],
				'kind'       => 'main',
				'created_at' => time(),
			)
		);
		// The channel and location addresses were "<address>-<key>": they go with the address.
		foreach ( array( 'channel', 'place' ) as $extra ) {
			foreach ( array_keys( channel_slugs( $link['id'], $slug, $extra ) ) as $s ) {
				$wpdb->delete( $t['slugs'], array( 'slug' => $s ) );
			}
		}
		sync_channel_slugs( $link['id'], $new, $link['meta']['channels'], '' );
		sync_channel_slugs( $link['id'], $new, array_column( $link['meta']['places'], 'key' ), '', 'place' );
	} elseif ( 'drop_qr' === $plan['effect'] ) {
		$wpdb->update( $t['links'], array( 'qr_slug' => '' ), array( 'id' => $link['id'] ) );
		$wpdb->delete( $t['slugs'], array( 'slug' => $slug ) );
	} else {
		$wpdb->delete( $t['slugs'], array( 'slug' => $slug ) );
	}
	forget_links();
	if ( $link ) {
		$now = link_by_id( $link['id'] );
		if ( $now && ( $now['meta']['hosts'] || $link['meta']['hosts'] ) ) {
			sync_routes( $now );
		}
		/** This action is documented in includes/store.php */
		do_action( 'clean_short_links_link_saved', (int) $link['id'], $link );
	}
	return true;
}

/**
 * Lets a short address lead to another link for a while: the holder gets a temporary rule
 * and is the same as before once it ends. Statistics, QR codes and Wallet card stay with it.
 *
 * @param string $slug  Normalized short address (main address of its holder).
 * @param int    $taker ID of the link it should lead to.
 * @param string $until Local date and time "Y-m-d H:i".
 * @return true|\WP_Error
 */
function lend_slug( $slug, $taker, $until ) {
	$holder = slug_holder( $slug );
	$plan   = $holder ? takeover_plan( $holder['kind'], $holder['link'], (int) $taker, time() ) : null;
	if ( ! $plan || ! $plan['temporary'] ) {
		return new \WP_Error( 'slug', __( 'This short address cannot be handed over for a while – only for good.', 'clean-short-links' ) );
	}
	$taker_link = link_by_id( (int) $taker );
	$label      = $taker_link && '' !== $taker_link['title'] ? $taker_link['title'] : __( 'Handed over for a while', 'clean-short-links' );
	return add_temp_rule( $holder['link'], 'link:' . (int) $taker, $until, $label );
}

/**
 * Gives a link a temporary target until a moment in the future.
 *
 * @param array  $link   Link.
 * @param string $target Target.
 * @param string $until  Local date and time "Y-m-d H:i".
 * @param string $label  Name of the rule.
 * @return true|\WP_Error
 */
function add_temp_rule( array $link, $target, $until, $label = '' ) {
	$rule = temp_rule( $target, $until, $label );
	if ( ! $rule ) {
		return new \WP_Error( 'until', __( 'Please choose until when the change should last.', 'clean-short-links' ) );
	}
	if ( local_to_timestamp( $rule['to'] ) <= time() ) {
		return new \WP_Error( 'until', __( 'The end of a temporary change must lie in the future.', 'clean-short-links' ) );
	}
	if ( target_link_id( $rule['target'] ) === (int) $link['id'] ) {
		return new \WP_Error( 'target', __( 'A short link cannot lead to itself.', 'clean-short-links' ) );
	}
	update_rules( $link['id'], with_temp_rule( $link['rules'], $rule ) );
	/** This action is documented in includes/store.php */
	do_action( 'clean_short_links_link_saved', (int) $link['id'], $link );
	return true;
}

/**
 * Ends the temporary change of a link right away.
 *
 * @param array $link Link.
 */
function end_temp_rules( array $link ) {
	update_rules( $link['id'], without_temp_rules( $link['rules'] ) );
	/** This action is documented in includes/store.php */
	do_action( 'clean_short_links_link_saved', (int) $link['id'], $link );
}

/**
 * The post an address of this site shows, 0 if none. For URL targets that could be linked
 * to their post, so they follow when its address changes.
 *
 * @param string $url Address.
 * @return int Post ID.
 */
function post_for_url( $url ) {
	if ( ! on_own_site( $url, home_url( '/' ) ) ) {
		return 0;
	}
	$id = url_to_postid( (string) $url );
	if ( ! $id && preg_match( '/[?&](?:p|page_id)=(\d+)/', (string) $url, $m ) ) {
		$id = (int) $m[1];
	}
	$post = $id ? get_post( $id ) : null;
	return $post && 'trash' !== $post->post_status && is_post_type_viewable( $post->post_type ) ? (int) $post->ID : 0;
}

/*
 * Temporary changes that are over are removed once a day; they no longer apply anyway.
 */
add_action(
	'clean_short_links_prune',
	function () {
		global $wpdb;
		$now = new \DateTimeImmutable( 'now', wp_timezone() );
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE rules LIKE %s', tables()['links'], '%' . $wpdb->esc_like( '"source":"temp"' ) . '%' ) ) as $row ) {
			$link = row_to_link( $row );
			$keep = without_temp_rules( $link['rules'], $now );
			if ( count( $keep ) !== count( $link['rules'] ) ) {
				update_rules( $link['id'], $keep );
			}
		}
	}
);

/**
 * Channel addresses of a link (short address => channel key).
 *
 * @param int    $id   Link ID.
 * @param string $slug Main short address.
 * @return array<string,string>
 */
function channel_slugs( $id, $slug, $kind = 'channel' ) {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT slug FROM %i WHERE link_id = %d AND kind = %s', tables()['slugs'], $id, $kind ) ) as $s ) {
		if ( 0 === strpos( $s, $slug . '-' ) ) {
			$out[ $s ] = substr( $s, strlen( $slug ) + 1 );
		}
	}
	return $out;
}

/**
 * Creates and removes the channel addresses of a link: always "<short address>-<channel>".
 * If the short address changed, the old channel addresses keep working as aliases.
 *
 * @param int    $id       Link ID.
 * @param string $slug     Main short address.
 * @param array  $wanted   Channel keys.
 * @param string $old_slug Previous short address, '' for a new link.
 * @param string $kind     channel, or place for the addresses of locations.
 */
function sync_channel_slugs( $id, $slug, array $wanted, $old_slug, $kind = 'channel' ) {
	global $wpdb;
	$t = tables();
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT slug FROM %i WHERE link_id = %d AND kind = %s', $t['slugs'], $id, $kind ) ) as $s ) {
		$key = 0 === strpos( $s, $slug . '-' ) ? substr( $s, strlen( $slug ) + 1 ) : '';
		if ( '' !== $old_slug && $old_slug !== $slug && 0 === strpos( $s, $old_slug . '-' ) ) {
			$wpdb->update( $t['slugs'], array( 'kind' => 'alias' ), array( 'slug' => $s ) );
		} elseif ( '' === $key || ! in_array( $key, $wanted, true ) ) {
			$wpdb->delete( $t['slugs'], array( 'slug' => $s ) );
		}
	}
	foreach ( $wanted as $key ) {
		$s = substr( $slug, 0, 64 - strlen( $key ) - 1 ) . '-' . $key;
		if ( slug_available( $s, $id ) ) {
			$wpdb->replace(
				$t['slugs'],
				array(
					'slug'       => $s,
					'link_id'    => $id,
					'kind'       => $kind,
					'created_at' => time(),
				)
			);
		}
	}
}

/**
 * Links shown on the link-in-bio page, in their order.
 *
 * @return array[]
 */
function bio_links() {
	global $wpdb;
	$links = array_map( __NAMESPACE__ . '\\row_to_link', $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE parent_id = 0 AND status = 'active' AND meta LIKE %s", tables()['links'], '%' . $wpdb->esc_like( '"bio":1' ) . '%' ) ) );
	usort( $links, fn( $a, $b ) => $a['meta']['bio_order'] <=> $b['meta']['bio_order'] ?: $b['created_at'] <=> $a['created_at'] );
	return $links;
}

/**
 * Saves only the QR design of a link.
 *
 * @param int   $id     Link ID.
 * @param array $design Design.
 */
function save_qr_design( $id, array $design ) {
	global $wpdb;
	$wpdb->update( tables()['links'], array( 'qr' => wp_json_encode( $design ) ), array( 'id' => (int) $id ) );
	forget_links();
}

/**
 * Deletes a link with its short addresses and statistics.
 *
 * @param int  $id     Link ID.
 * @param bool $retire Keep the short addresses as retired so they are never handed out again.
 */
function delete_link( $id, $retire = true ) {
	global $wpdb;
	$t = tables();
	foreach ( child_ids( $id ) as $child ) {
		delete_link( $child, $retire );
	}
	$gone = link_by_id( $id );
	if ( $gone ) {
		/**
		 * A link is about to be deleted.
		 *
		 * @param array $link The link.
		 */
		do_action( 'clean_short_links_link_deleted', $gone );
	}
	$wpdb->delete( $t['links'], array( 'id' => (int) $id ) );
	$wpdb->delete( $t['clicks'], array( 'link_id' => (int) $id ) );
	if ( $retire ) {
		$wpdb->update( $t['slugs'], array( 'kind' => 'retired' ), array( 'link_id' => (int) $id ) );
	} else {
		$wpdb->delete( $t['slugs'], array( 'link_id' => (int) $id ) );
	}
	drop_routes( $id );
	forget_links();
}

/**
 * Further short addresses of a link (aliases and the retired ones it left behind).
 *
 * @param int $id Link ID.
 * @return object[] Rows with slug and kind.
 */
function link_aliases( $id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT slug, kind FROM %i WHERE link_id = %d AND kind IN ('alias','retired') ORDER BY created_at DESC", tables()['slugs'], $id ) );
}

/**
 * Removes an alias or retired address of a link.
 *
 * @param int    $id   Link ID.
 * @param string $slug Short address.
 */
function delete_alias( $id, $slug ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE link_id = %d AND slug = %s AND kind IN ('alias','retired')", tables()['slugs'], $id, $slug ) );
}

/**
 * Lists links.
 *
 * @param array $args search, state (waiting|expired|exhausted|paused|scheduled|broken), paged, per_page.
 * @return array{items:array,total:int}
 */
function list_links( array $args = array() ) {
	global $wpdb;
	$t        = tables();
	$per_page = max( 1, (int) ( $args['per_page'] ?? 30 ) );
	$paged    = max( 1, (int) ( $args['paged'] ?? 1 ) );
	$search   = (string) ( $args['search'] ?? '' );
	$like     = '%' . $wpdb->esc_like( $search ) . '%';
	$state    = (string) ( $args['state'] ?? '' );
	$now      = time();
	// Fixed queries: every filter is switched on or off by its parameter.
	$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE parent_id = 0 AND (%s = '' OR title LIKE %s OR slug LIKE %s OR target LIKE %s) AND (%s <> 'paused' OR status = 'paused') AND (%s <> 'waiting' OR (status = 'active' AND starts_at > %d)) AND (%s <> 'expired' OR (status = 'active' AND ends_at > 0 AND ends_at <= %d)) AND (%s <> 'scheduled' OR rules <> '[]') AND (%s <> 'exhausted' OR (max_clicks > 0 AND clicks >= max_clicks)) AND (%s <> 'broken' OR check_status IN ('broken','warning'))", $t['links'], $search, $like, $like, $like, $state, $state, $now, $state, $now, $state, $state, $state ) );
	$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE parent_id = 0 AND (%s = '' OR title LIKE %s OR slug LIKE %s OR target LIKE %s) AND (%s <> 'paused' OR status = 'paused') AND (%s <> 'waiting' OR (status = 'active' AND starts_at > %d)) AND (%s <> 'expired' OR (status = 'active' AND ends_at > 0 AND ends_at <= %d)) AND (%s <> 'scheduled' OR rules <> '[]') AND (%s <> 'exhausted' OR (max_clicks > 0 AND clicks >= max_clicks)) AND (%s <> 'broken' OR check_status IN ('broken','warning')) ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", $t['links'], $search, $like, $like, $like, $state, $state, $now, $state, $now, $state, $state, $state, $per_page, ( $paged - 1 ) * $per_page ) );
	return array(
		'items' => array_map( __NAMESPACE__ . '\\row_to_link', $rows ),
		'total' => $total,
	);
}

/**
 * IDs of the links that lead to a post.
 *
 * @param int $post_id Post ID.
 * @return int[]
 */
function links_for_post( int $post_id ): array {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE post_id = %d AND parent_id = 0', tables()['links'], $post_id ) ) );
}

/**
 * Number of links of the current site.
 *
 * @return int
 */
function count_links() {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE parent_id = 0', tables()['links'] ) );
}

/**
 * IDs of the invitations of a link.
 *
 * @param int $id Link ID.
 * @return int[]
 */
function child_ids( $id ) {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE parent_id = %d', tables()['links'], $id ) ) );
}

/**
 * The invitations of a link, oldest first.
 *
 * @param int $id Link ID.
 * @return array[]
 */
function invites( $id ) {
	global $wpdb;
	return array_map( __NAMESPACE__ . '\\row_to_link', $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE parent_id = %d ORDER BY title, id', tables()['links'], $id ) ) );
}

/**
 * Number of invitations per link.
 *
 * @param int[] $ids Link IDs.
 * @return array<int,int>
 */
function invite_counts( array $ids ) {
	global $wpdb;
	$out  = array();
	$want = array_flip( array_map( 'intval', $ids ) );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT parent_id, COUNT(*) AS n FROM %i WHERE parent_id > 0 GROUP BY parent_id', tables()['links'] ) ) as $r ) {
		if ( isset( $want[ (int) $r->parent_id ] ) ) {
			$out[ (int) $r->parent_id ] = (int) $r->n;
		}
	}
	return $out;
}

/**
 * Creates invitations for a link: each gets a random, hard-to-guess short address.
 *
 * @param array  $parent     Main link.
 * @param string $group      Group name, e.g. "Family".
 * @param int    $count      How many.
 * @param int    $max_clicks Uses per invitation, 0 for unlimited.
 * @param int    $ends_at    Expiry (Unix time), 0 for that of the main link.
 * @return int Number created.
 */
function create_invites( array $parent, $group, $count, $max_clicks, $ends_at ) {
	$n = 0;
	for ( $i = 0; $i < min( 500, max( 1, (int) $count ) ); $i++ ) {
		$id = save_link(
			array(
				'title'      => sanitize_text_field( $group ),
				'target'     => $parent['target'],
				'slug'       => unique_random_slug( 8 ),
				'kind'       => 'invite',
				'max_clicks' => max( 0, (int) $max_clicks ),
				'ends_at'    => (int) $ends_at,
				'parent_id'  => (int) $parent['id'],
			)
		);
		if ( ! is_wp_error( $id ) ) {
			++$n;
		}
	}
	return $n;
}

/**
 * Counts a use towards the click limit.
 *
 * @param int $id Link ID.
 */
function add_click( $id ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicks = clicks + 1 WHERE id = %d', tables()['links'], $id ) );
}

/**
 * Takes one use of a link with a click limit – only if one is left.
 *
 * @param int $id    Link ID.
 * @param int $limit Click limit.
 * @return bool Whether a use was left.
 */
function claim_click( $id, $limit ) {
	global $wpdb;
	return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicks = clicks + 1 WHERE id = %d AND clicks < %d', tables()['links'], $id, $limit ) );
}

/**
 * Replaces the rules of a link (e.g. after a calendar sync). Check results are reset, as
 * the targets may have changed.
 *
 * @param int   $id    Link ID.
 * @param array $rules Clean rules.
 */
function update_rules( $id, array $rules ) {
	global $wpdb;
	$wpdb->update(
		tables()['links'],
		array(
			'rules'        => wp_json_encode( $rules ),
			'check_status' => '',
			'checked_at'   => 0,
			'updated_at'   => time(),
		),
		array( 'id' => (int) $id )
	);
	forget_links();
}

/**
 * Replaces the extra settings of a link.
 *
 * @param int   $id   Link ID.
 * @param array $meta Settings.
 */
function update_meta( $id, array $meta ) {
	global $wpdb;
	$wpdb->update( tables()['links'], array( 'meta' => wp_json_encode( clean_meta( $meta ) ) ), array( 'id' => (int) $id ) );
	forget_links();
}

/**
 * Main links with a calendar address.
 *
 * @return array[]
 */
function links_with_calendar() {
	global $wpdb;
	return array_map( __NAMESPACE__ . '\\row_to_link', $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE parent_id = 0 AND meta LIKE %s', tables()['links'], '%' . $wpdb->esc_like( '"ical_url":"http' ) . '%' ) ) );
}

/**
 * Sets the click counter of a link back to zero.
 *
 * @param int $id Link ID.
 */
function reset_clicks( $id ) {
	global $wpdb;
	$wpdb->update( tables()['links'], array( 'clicks' => 0 ), array( 'id' => (int) $id ) );
	forget_links();
}

/**
 * Stores the result of a link check.
 *
 * @param int    $id     Link ID.
 * @param string $status ok, warning or broken.
 * @param array  $items  Single results.
 * @param int    $broken_since Since when a target has been unreachable without a break, 0 if none is.
 */
function save_check( $id, $status, array $items, $broken_since = 0 ) {
	global $wpdb;
	$wpdb->update(
		tables()['links'],
		array(
			'check_status' => $status,
			'check_info'   => wp_json_encode( $items ),
			'checked_at'   => time(),
			'broken_since' => (int) $broken_since,
		),
		array( 'id' => (int) $id )
	);
	forget_links();
}

/**
 * Main links that were checked longest ago.
 *
 * @param int $limit How many.
 * @return array[]
 */
function links_to_check( $limit = 20 ) {
	global $wpdb;
	// Unreachable targets first, so links come back soon after their target does.
	return array_map( __NAMESPACE__ . '\\row_to_link', $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE parent_id = 0 ORDER BY broken_since = 0, checked_at ASC, id ASC LIMIT %d', tables()['links'], $limit ) ) );
}

/**
 * Number of main links whose last check found a problem.
 *
 * @return int
 */
function count_problems() {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE parent_id = 0 AND check_status = 'broken'", tables()['links'] ) );
}

/**
 * URL of a target right now, or null if it is not available (draft, deleted, private).
 *
 * @param string $target Target.
 * @return string|null
 */
function target_url( $target, $depth = 0 ) {
	if ( 'home' === $target ) {
		return home_url( '/' );
	}
	$link_id = target_link_id( $target );
	if ( $link_id ) {
		$link = $depth < 3 ? link_by_id( $link_id ) : null;
		if ( ! $link ) {
			return null;
		}
		$result = resolve(
			$link,
			new \DateTimeImmutable( 'now', wp_timezone() ),
			fn( $t ) => target_url( $t, $depth + 1 ),
			__NAMESPACE__ . '\\target_published'
		);
		if ( 302 !== $result['status'] ) {
			return null;
		}
		// A link that lends its address goes the same way as its own visitors: not to a target
		// the link check found unreachable.
		$use = checked_target( $link, $result['target'], ! empty( site_settings()['skip_broken'] ) );
		if ( $use === $result['target'] ) {
			return $result['url'];
		}
		return '' !== $use ? target_url( $use, $depth + 1 ) : null;
	}
	$post_id = target_post_id( $target );
	if ( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! post_servable( $post ) ) {
			return null;
		}
		$url = target_permalink( $post );
		return $url ? $url : null;
	}
	return '' !== $target ? $target : null;
}

/*
 * Keep the remembered permalink of posts with short links up to date when they are saved.
 */
add_action(
	'save_post',
	function ( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || 'publish' !== $post->post_status || ! links_for_post( (int) $post_id ) ) {
			return;
		}
		target_permalink( $post );
	},
	20,
	2
);

/**
 * Publication time of a target post, null if it is not published (yet).
 *
 * @param string $target Target.
 * @return int|null
 */
function target_published( $target ) {
	$post = get_post( target_post_id( $target ) );
	if ( ! $post || ! in_array( $post->post_status, array( 'publish', 'future' ), true ) || ! post_servable( $post ) ) {
		return null;
	}
	$ts = (int) get_post_time( 'U', true, $post );
	return 'publish' === $post->post_status || $ts > time() ? $ts : null;
}

/**
 * Short readable description of a target for lists.
 *
 * @param string $target Target.
 * @return string
 */
function target_label( $target ) {
	if ( 'home' === $target ) {
		return __( 'Home page', 'clean-short-links' );
	}
	$link_id = target_link_id( $target );
	if ( $link_id ) {
		$link = link_by_id( $link_id );
		if ( ! $link ) {
			return __( '(deleted short link)', 'clean-short-links' );
		}
		list( $p ) = prefixes();
		/* translators: %s: title of a short link */
		$title = '' !== $link['title'] ? sprintf( __( '“%s”', 'clean-short-links' ), $link['title'] ) : '';
		/* translators: 1: title of the short link, 2: its short address */
		return sprintf( __( 'Short link %1$s (/%2$s)', 'clean-short-links' ), $title, $p . '/' . $link['slug'] );
	}
	$post_id = target_post_id( $target );
	if ( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return __( '(deleted content)', 'clean-short-links' );
		}
		$title = get_the_title( $post );
		return '' !== $title ? $title : __( '(no title)', 'clean-short-links' );
	}
	return preg_replace( '#^https?://(www\.)?#', '', (string) $target );
}

/**
 * The full short URLs of a link.
 *
 * @param array $link Link.
 * @return array{link:string,qr:string,root:string,qr_upper:string,nfc:string,hosts:array,places:array}
 */
function short_urls( array $link ) {
	list( $p, $q, $w ) = prefixes();
	$qr_slug       = '' !== ( $link['qr_slug'] ?? '' ) ? $link['qr_slug'] : $link['slug'];
	$qr            = home_url( '/' . $q . '/' . $qr_slug );
	$hosts = array();
	$aliases = alias_hosts();
	foreach ( (array) ( $link['meta']['hosts'] ?? array() ) as $host ) {
		// Subdomains without a site and short domains have no content of their own: no prefix needed.
		$hosts[ $host ] = 'https://' . $host . '/' . ( in_array( $host, $aliases, true ) || in_array( $host, short_hosts(), true ) ? '' : $p . '/' ) . $link['slug'];
	}
	$places = array();
	foreach ( (array) ( $link['meta']['places'] ?? array() ) as $pl ) {
		$s                    = place_slug( $link['slug'], $pl['key'] );
		$places[ $pl['key'] ] = array(
			'name'     => $pl['name'],
			'slug'     => $s,
			'link'     => home_url( '/' . $p . '/' . $s ),
			'qr'       => home_url( '/' . $q . '/' . $s ),
			'qr_upper' => qr_uppercase( home_url( '/' . $q . '/' . $s ) ),
			'nfc'      => home_url( '/' . $p . '/' . $s ) . '?nfc',
			'wallet'   => '' !== $w ? home_url( '/' . $w . '/' . $s ) : '',
		);
	}
	$own  = home_url( '/' . ( is_short_site() ? '' : $p . '/' ) . $link['slug'] );
	$root = ! empty( $link['root'] ) && root_allowed() ? home_url( '/' . $link['slug'] ) : '';
	return array(
		'link'     => $own,
		'short'    => shortest_url( $own, $root, $hosts, short_hosts() ),
		'qr'       => $qr,
		'root'     => $root,
		'qr_upper' => qr_uppercase( $qr ),
		'nfc'      => home_url( '/' . $p . '/' . $link['slug'] ) . '?nfc',
		'wallet'   => '' !== $w ? home_url( '/' . $w . '/' . $link['slug'] ) : '',
		'hosts'    => $hosts,
		'places'   => $places,
	);
}

/*
 * A deleted site takes its routes along – its addresses must not keep working on other
 * domains of the network.
 */
add_action(
	'wp_uninitialize_site',
	function ( $site ) {
		global $wpdb;
		if ( (int) get_site_option( 'clean_short_links_routes_db' ) === ROUTES_VERSION ) {
			$wpdb->delete( routes_table(), array( 'blog_id' => (int) $site->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Routes table of this plugin.
			forget_links();
		}
	}
);
