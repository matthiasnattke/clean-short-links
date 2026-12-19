<?php
/**
 * Clean Short Links – tests without dependencies.
 *
 *   php tests/run.php
 *
 * Exit code 0 when all tests pass, 1 otherwise.
 *
 * @package CleanShortLinks
 */

// phpcs:disable

namespace CleanShortLinks;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

require __DIR__ . '/bootstrap.php';

$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = array();

function test( $name, callable $fn ) {
	$GLOBALS['csl_test_options'] = array();
	try {
		$fn();
		++$GLOBALS['pass'];
		echo "  ✓ {$name}\n";
	} catch ( \Throwable $e ) {
		$GLOBALS['fail'][] = $name;
		echo "  ✗ {$name}\n    " . $e->getMessage() . "\n";
	}
}

function same( $expected, $actual, $label = '' ) {
	if ( $expected !== $actual ) {
		throw new \Exception( ( $label ? $label . ': ' : '' ) . 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}

function local( $s ) {
	return new \DateTimeImmutable( $s, wp_timezone() );
}

/* Resolving with fake content: post:1 is published, post:2 a draft, post:3 scheduled for later. */
function url_of( $t ) {
	return array(
		'post:1' => 'https://example.com/hello/',
		'post:4' => 'https://example.com/ended/',
	)[ $t ] ?? ( 0 === strpos( $t, 'http' ) ? $t : null );
}
function published( $t ) {
	return array(
		'post:1' => local( '2026-01-01 10:00' )->getTimestamp(),
		'post:3' => local( '2026-12-24 18:00' )->getTimestamp(),
	)[ $t ] ?? null;
}
function link( array $over = array() ) {
	return array_merge(
		array(
			'id'         => 1,
			'target'     => 'post:1',
			'status'     => 'active',
			'start_mode' => '',
			'starts_at'  => null,
			'ends_at'    => null,
			'fallback'   => '',
			'rules'      => array(),
		),
		$over
	);
}
function go( array $link, $now ) {
	return resolve( $link, local( $now ), __NAMESPACE__ . '\\url_of', __NAMESPACE__ . '\\published' );
}

echo "Short addresses\n";

test( 'Normalizing: lowercase, umlauts, spaces, junk', function () {
	same( 'blaue-couch', normalize_slug( '  Blaue Couch ' ) );
	same( 'groesse-strasse', normalize_slug( 'Größe_Straße' ) );
	same( '725-years-of-town', normalize_slug( '725 Years of Town!' ) );
	same( 'a-b', normalize_slug( '--a///b--' ) );
} );

test( 'Valid short addresses', function () {
	same( true, is_valid_slug( 'a' ) );
	same( true, is_valid_slug( '725peitz' ) );
	same( true, is_valid_slug( 'blaue-couch' ) );
	same( false, is_valid_slug( '' ) );
	same( false, is_valid_slug( '-abc' ) );
	same( false, is_valid_slug( 'abc-' ) );
	same( false, is_valid_slug( 'Ab' ) );
	same( false, is_valid_slug( str_repeat( 'a', 65 ) ) );
} );

test( 'Random short addresses avoid confusable characters', function () {
	for ( $i = 0; $i < 200; $i++ ) {
		$s = random_slug( 6 );
		same( 6, strlen( $s ) );
		same( 0, preg_match( '/[01ilo]/', $s ), $s );
	}
} );

test( 'Memorable short addresses are two plain words', function () {
	same( 1, preg_match( '/^[a-z]+-[a-z]+$/', memorable_slug( 'de_DE' ) ) );
	same( 1, preg_match( '/^[a-z]+-[a-z]+$/', memorable_slug( 'en_US' ) ) );
	list( $a, $n ) = word_lists( 'de_DE' );
	foreach ( array_merge( $a, $n ) as $w ) {
		same( 1, preg_match( '/^[a-z]+$/', $w ), $w );
	}
} );

test( 'Short address from a title: first words, at most 30 characters', function () {
	same( '725-years-of-town', title_slug( '725 Years of Town' ) );
	same( 'the-big-summer-party', title_slug( 'The big summer party in the park by the water' ) );
	same( true, strlen( title_slug( 'Pneumonoultramicroscopicsilicovolcanoconiosis' ) ) <= 30 );
} );

test( 'Request paths', function () {
	same( array( SOURCE_LINK, 'blaue-couch' ), parse_path( '/s/blaue-couch', '/', 's', 'q' ) );
	same( array( SOURCE_LINK, 'blaue-couch' ), parse_path( '/S/Blaue-Couch/', '/', 's', 'q' ) );
	same( array( SOURCE_QR, '725' ), parse_path( '/Q/725', '/', 's', 'q' ) );
	same( array( SOURCE_ROOT, '725peitz' ), parse_path( '/725peitz/', '/', 's', 'q' ) );
	same( array( SOURCE_LINK, 'abc' ), parse_path( '/blog/s/abc', '/blog/', 's', 'q' ) );
	same( null, parse_path( '/other/s/abc', '/blog/', 's', 'q' ) );
	same( null, parse_path( '/2026/05/hello', '/', 's', 'q' ) );
	same( null, parse_path( '/', '/', 's', 'q' ) );
	same( null, parse_path( '/x/abc', '/', 's', 'q' ) );
} );

test( 'Prefixes are cleaned', function () {
	same( 's', clean_prefix( '/s/' ) );
	same( 'go', clean_prefix( 'GO' ) );
	same( '', clean_prefix( 'a/b' ) );
	same( '', clean_prefix( '' ) );
} );

test( 'wallet prefix never equals the other prefixes', function () {
	same( array( 's', 'q', 'w' ), resolve_prefixes( 's', 'q', 'w' ) );
	same( 'w', resolve_prefixes( 's', 'q', 's' )[2] );
	same( 'wallet', resolve_prefixes( 'w', 'q', 'w' )[2] );
	same( 'card', resolve_prefixes( 'w', 'wallet', 'w' )[2] );
	same( 'w', resolve_prefixes( 's', 'q', '' )[2] );
	$all = array( 's', 'q', 'w', 'wallet', 'card' );
	foreach ( $all as $p ) {
		foreach ( $all as $q ) {
			if ( $p === $q ) {
				continue;
			}
			foreach ( array_merge( $all, array( '' ) ) as $w ) {
				$r = resolve_prefixes( $p, $q, $w );
				same( true, $r[2] !== $r[0] && $r[2] !== $r[1], "$p $q $w" );
				same( array( $p, $q ), array( $r[0], $r[1] ), "unchanged $p $q $w" );
			}
		}
	}
} );

test( 'wallet is only enabled with Connect API 2', function () {
	same( false, wallet_enabled( 1, true ) );
	same( false, wallet_enabled( 2, false ) );
	same( true, wallet_enabled( 2, true ) );
	same( false, wallet_enabled() );
} );

test( 'prefixes without Connect', function () {
	same( '', prefixes()[2] );
	same( 3, count( prefixes() ) );
	same( 'w', network_defaults()['wallet_prefix'] );
	same( '', site_defaults()['wallet_prefix'] );
} );

echo "\nTargets and rules\n";

test( 'Targets', function () {
	same( 'post:12', clean_target( 'post:12' ) );
	same( '', clean_target( 'post:0' ) );
	same( 'https://1drv.ms/f/c/abc?e=x', clean_target( 'https://1drv.ms/f/c/abc?e=x' ) );
	same( '', clean_target( 'javascript:alert(1)' ) );
	same( '', clean_target( 'ftp://example.com' ) );
	same( 12, target_post_id( 'post:12' ) );
	same( 0, target_post_id( 'https://example.com' ) );
} );

test( 'Rules are cleaned: no target, no rule; all seven days means every day', function () {
	$r = clean_rules(
		array(
			array( 'target' => '' ),
			array(
				'target'    => 'post:2',
				'from'      => '2026-07-01T10:00',
				'days'      => array( '1', '2', '3', '4', '5', '6', '7' ),
				'time_from' => '25:00',
				'time_to'   => '18:30',
			),
		)
	);
	same( 1, count( $r ) );
	same( '2026-07-01 10:00', $r[0]['from'] );
	same( array(), $r[0]['days'] );
	same( '', $r[0]['time_from'] );
	same( '18:30', $r[0]['time_to'] );
} );

test( 'Rule: date range, "until" is exclusive', function () {
	$rule = array( 'from' => '2026-07-10 00:00', 'to' => '2026-07-13 00:00' );
	same( false, rule_matches( $rule, local( '2026-07-09 23:59' ) ) );
	same( true, rule_matches( $rule, local( '2026-07-10 00:00' ) ) );
	same( true, rule_matches( $rule, local( '2026-07-12 23:59' ) ) );
	same( false, rule_matches( $rule, local( '2026-07-13 00:00' ) ) );
} );

test( 'Rule: weekdays and daily times', function () {
	$rule = array( 'days' => array( 6, 7 ), 'time_from' => '18:00', 'time_to' => '23:00' );
	same( true, rule_matches( $rule, local( '2026-11-14 19:00' ) ), 'Saturday evening' );
	same( false, rule_matches( $rule, local( '2026-11-14 12:00' ) ), 'Saturday noon' );
	same( false, rule_matches( $rule, local( '2026-11-13 19:00' ) ), 'Friday evening' );
} );

test( 'Rule: times over midnight', function () {
	$rule = array( 'time_from' => '22:00', 'time_to' => '02:00' );
	same( true, rule_matches( $rule, local( '2026-11-14 23:30' ) ) );
	same( true, rule_matches( $rule, local( '2026-11-15 01:59' ) ) );
	same( false, rule_matches( $rule, local( '2026-11-15 02:00' ) ) );
	same( false, rule_matches( $rule, local( '2026-11-15 12:00' ) ) );
} );

echo "\nResolving\n";

test( 'Plain link leads to its target', function () {
	same( array( 'status' => 302, 'url' => 'https://example.com/hello/', 'state' => 'default', 'target' => 'post:1' ), go( link(), '2026-06-01 12:00' ) );
} );

test( 'Paused link: 404', function () {
	same( 404, go( link( array( 'status' => 'paused' ) ), '2026-06-01 12:00' )['status'] );
} );

test( 'Before the start: 404 or fallback', function () {
	$l = link( array( 'start_mode' => 'date', 'starts_at' => local( '2026-07-01 00:00' )->getTimestamp() ) );
	same( 404, go( $l, '2026-06-30 23:59' )['status'] );
	same( 302, go( $l, '2026-07-01 00:00' )['status'] );
	$l['fallback'] = 'https://example.com/soon/';
	same( 'https://example.com/soon/', go( $l, '2026-06-30 23:59' )['url'] );
} );

test( 'After expiry: 410 or fallback', function () {
	$l = link( array( 'ends_at' => local( '2026-08-01 00:00' )->getTimestamp() ) );
	same( 302, go( $l, '2026-07-31 23:59' )['status'] );
	same( 410, go( $l, '2026-08-01 00:00' )['status'] );
	same( 'expired', go( $l, '2026-08-01 00:00' )['state'] );
	$l['fallback'] = 'post:4';
	same( 'https://example.com/ended/', go( $l, '2026-09-01 00:00' )['url'] );
} );

test( 'Start with publication: waits for scheduled content', function () {
	$l = link( array( 'target' => 'post:3', 'start_mode' => 'publish' ) );
	same( 404, go( $l, '2026-12-24 17:59' )['status'] );
	$l = link( array( 'target' => 'post:2', 'start_mode' => 'publish' ) );
	same( 'waiting', go( $l, '2026-12-24 17:59' )['state'], 'draft' );
} );

test( 'Draft or deleted target: 404', function () {
	same( 404, go( link( array( 'target' => 'post:2' ) ), '2026-06-01 12:00' )['status'] );
} );

test( 'Rules: the first matching rule wins, otherwise the default', function () {
	$l = link(
		array(
			'rules' => array(
				array( 'from' => '2026-07-10 00:00', 'to' => '2026-07-13 00:00', 'time_from' => '18:00', 'target' => 'https://example.com/stage/' ),
				array( 'from' => '2026-07-10 00:00', 'to' => '2026-07-13 00:00', 'target' => 'https://example.com/programme/' ),
				array( 'from' => '2026-07-13 00:00', 'target' => 'https://example.com/review/' ),
			),
		)
	);
	same( 'https://example.com/hello/', go( $l, '2026-07-01 12:00' )['url'] );
	same( 'https://example.com/programme/', go( $l, '2026-07-11 12:00' )['url'] );
	same( 'https://example.com/stage/', go( $l, '2026-07-11 20:00' )['url'] );
	same( 'rule-1', go( $l, '2026-07-11 20:00' )['state'] );
	same( 'https://example.com/review/', go( $l, '2026-08-01 12:00' )['url'] );
} );

test( 'List state', function () {
	$now = local( '2026-06-01 12:00' )->getTimestamp();
	same( 'active', link_state( link(), $now ) );
	same( 'paused', link_state( link( array( 'status' => 'paused' ) ), $now ) );
	same( 'waiting', link_state( link( array( 'starts_at' => $now + 60 ) ), $now ) );
	same( 'expired', link_state( link( array( 'ends_at' => $now ) ), $now ) );
} );

test( 'Click limit: used up links behave like expired ones', function () {
	$l = link( array( 'max_clicks' => 3, 'clicks' => 2 ) );
	same( 302, go( $l, '2026-06-01 12:00' )['status'] );
	$l['clicks'] = 3;
	same( 410, go( $l, '2026-06-01 12:00' )['status'] );
	same( 'exhausted', go( $l, '2026-06-01 12:00' )['state'] );
	same( 'exhausted', link_state( $l, time() ) );
	$l['fallback'] = 'https://example.com/sold-out/';
	same( 'https://example.com/sold-out/', go( $l, '2026-06-01 12:00' )['url'] );
	same( false, limit_reached( link( array( 'max_clicks' => 0, 'clicks' => 99 ) ) ) );
} );

test( 'Targets: other short links and the home page', function () {
	same( 'link:7', clean_target( 'link:7' ) );
	same( 'home', clean_target( 'home' ) );
	same( '', clean_target( 'link:0' ) );
	same( 7, target_link_id( 'link:7' ) );
	same( 0, target_link_id( 'post:7' ) );
} );

test( 'Invitations follow their main link but keep limit, counter and expiry', function () {
	$parent = link( array( 'id' => 1, 'target' => 'https://example.com/party/', 'rules' => array( array( 'target' => 'https://example.com/x/' ) ), 'ends_at' => 2000 ) );
	$invite = array( 'id' => 9, 'slug' => 'k7mq4abc', 'title' => 'Family', 'parent_id' => 1, 'max_clicks' => 1, 'clicks' => 0, 'status' => 'active', 'ends_at' => 1500, 'target' => 'https://old.example/' );
	$m = merge_parent( $invite, $parent );
	same( 9, $m['id'] );
	same( 'https://example.com/party/', $m['target'] );
	same( 1, count( $m['rules'] ) );
	same( 1500, $m['ends_at'], 'earlier expiry of the invitation wins' );
	same( 1, $m['max_clicks'] );
	$invite['ends_at'] = 3000;
	same( 2000, merge_parent( $invite, $parent )['ends_at'], 'the main link ends them all' );
	$parent['status'] = 'paused';
	same( 'paused', merge_parent( $invite, $parent )['status'] );
} );

echo "\nSocial media\n";

test( 'UTM parameters are added without overwriting existing ones', function () {
	same( 'https://example.com/a?utm_source=ig&utm_medium=social', add_utm( 'https://example.com/a', array( 'utm_source' => 'ig', 'utm_medium' => 'social' ) ) );
	same( 'https://example.com/a?x=1&utm_medium=qr#top', add_utm( 'https://example.com/a?x=1#top', array( 'utm_medium' => 'qr' ) ) );
	same( 'https://example.com/a?utm_source=own', add_utm( 'https://example.com/a?utm_source=own', array( 'utm_source' => 'ig' ) ) );
} );

test( 'UTM values come from the link, channel and source', function () {
	$l = array( 'slug' => 'fest' );
	same( array( 'utm_source' => 'ig', 'utm_medium' => 'social', 'utm_campaign' => 'fest' ), utm_params( $l, SOURCE_LINK, 'ig' ) );
	same( 'email', utm_params( $l, SOURCE_LINK, 'nl' )['utm_medium'] );
	same( array( 'utm_source' => 'qr', 'utm_medium' => 'qr', 'utm_campaign' => 'fest' ), utm_params( $l, SOURCE_QR ) );
	same( 'linkinbio', utm_params( $l, SOURCE_BIO )['utm_source'] );
	same( array( 'utm_source' => 'nfc', 'utm_medium' => 'nfc', 'utm_campaign' => 'fest' ), utm_params( $l, SOURCE_NFC ) );
	same( array( 'utm_source' => 'qr', 'utm_medium' => 'qr', 'utm_campaign' => 'fest', 'utm_content' => 'bahnhof' ), utm_params( $l, SOURCE_QR, 'p:bahnhof' ) );
} );

test( 'request paths with three prefixes', function () {
	same( array( SOURCE_WALLET_ADD, 'blaue-couch' ), parse_path( '/w/blaue-couch', '/', 's', 'q', 'w' ) );
	same( array( SOURCE_WALLET_ADD, 'blaue-couch' ), parse_path( '/W/Blaue-Couch/', '/', 's', 'q', 'w' ) );
	same( array( SOURCE_WALLET_ADD, 'abc' ), parse_path( '/blog/w/abc', '/blog/', 's', 'q', 'w' ) );
	same( array( SOURCE_WALLET_ADD, 'abc-home' ), parse_path( '/w/abc-home', '/', 's', 'q', 'w' ) );
	same( array( SOURCE_LINK, 'abc' ), parse_path( '/s/abc', '/', 's', 'q', 'w' ) );
	same( array( SOURCE_QR, 'abc' ), parse_path( '/q/abc', '/', 's', 'q', 'w' ) );
} );

test( 'without Connect the wallet prefix is not recognised', function () {
	same( null, parse_path( '/w/abc', '/', 's', 'q', '' ) );
	same( array( SOURCE_LINK, 'abc' ), parse_alias_path( '/w/abc', 'q', '' ) );
	same( array( SOURCE_WALLET_ADD, 'abc' ), parse_alias_path( '/w/abc', 'q', 'w' ) );
} );

test( 'w is never passed on', function () {
	same( array( 'a' => '1' ), forwarded_query( array( 'w' => '', 'nfc' => '', 'cslsrc' => 'bio', 'pkpass' => '', 'a' => '1' ) ) );
} );

test( 'UTM for Wallet', function () {
	$u = utm_params( array( 'slug' => 'x' ), SOURCE_WALLET );
	same( 'wallet', $u['utm_source'] );
	same( 'wallet', $u['utm_medium'] );
	same( 'x', $u['utm_campaign'] );
	same( 'home', utm_params( array( 'slug' => 'x' ), SOURCE_WALLET, 'p:home' )['utm_content'] );
} );

test( 'Subdomains without a site: clean host list and short addresses', function () {
	$a = clean_alias_hosts( "https://About.example.org/ /about\n go.example.org\nabout.example.org /x\nbad host\nexample.org\nmedia.example.org = example.net/podcast\nx.example.org javascript:alert(1)", array( 'example.org' ) );
	same( array( 'about.example.org', 'go.example.org', 'media.example.org', 'x.example.org' ), $a['hosts'] );
	same( array( 'about.example.org' => '/about', 'media.example.org' => 'https://example.net/podcast' ), $a['homes'] );
	same( array( SOURCE_LINK, 'sommer' ), parse_alias_path( '/sommer/', 'q' ) );
	same( array( SOURCE_QR, 'sommer' ), parse_alias_path( '/q/sommer', 'q' ) );
	same( array( SOURCE_LINK, 'sommer' ), parse_alias_path( '/s/sommer', 'q' ) );
	same( null, parse_alias_path( '/', 'q' ) );
	same( null, parse_alias_path( '/wp-admin/x/y', 'q' ) );
} );

test( 'Passed-on parameters never replace those of the target', function () {
	same( 'https://app.example/login?redirect_to=/dash&ref=x', pass_query( 'https://app.example/login?redirect_to=/dash', array( 'redirect_to' => 'https://evil.example', 'ref' => 'x' ) ) );
	same( 'https://example.org/', pass_query( 'https://example.org/', array( 'a b' => '1', 'x"y' => '2' ) ), 'odd names are dropped' );
} );

test( 'CSV cells cannot start a formula', function () {
	same( "'=HYPERLINK(1)", csv_cell( '=HYPERLINK(1)' ) );
	same( "'-2+3", csv_cell( '-2+3' ) );
	same( 'Gruppe A  B', csv_cell( "Gruppe A,\nB" ) );
} );

test( 'A calendar series from long ago is handled quickly and correctly', function () {
	$now   = new \DateTimeImmutable( '2027-03-01 12:00', wp_timezone() );
	$t     = microtime( true );
	$rules = events_to_rules( parse_ics( "BEGIN:VCALENDAR\nBEGIN:VEVENT\nSUMMARY:Ancient\nDTSTART:00010101T100000Z\nDTEND:00010101T110000Z\nRRULE:FREQ=DAILY;INTERVAL=3\nURL:https://example.com/\nEND:VEVENT\nEND:VCALENDAR", wp_timezone() ), $now );
	same( true, microtime( true ) - $t < 1, 'fast' );
	same( true, count( $rules ) >= 1, 'occurrences ahead are still found' );
} );

test( 'Locations get stable, unique keys that never clash with channels', function () {
	$p = clean_places(
		array(
			array( 'name' => 'Plakat Bahnhof' ),
			array( 'name' => 'Plakat Bahnhof' ),
			array( 'name' => 'Neuer Name', 'key' => 'markt' ),
			array( 'name' => 'IG' ),
			array( 'name' => '' ),
			'junk',
		)
	);
	same( array( 'plakat-bahnhof', 'plakat-bahnhof-2', 'markt', 'ig-2' ), array_column( $p, 'key' ) );
	same( 'Neuer Name', $p[2]['name'] );
	same( 30, count( clean_places( array_fill( 0, 40, array( 'name' => 'x' ) ) ) ) );
} );

test( 'Permanent redirects only for links that cannot change by themselves', function () {
	$l = link( array( 'meta' => array( 'permanent' => 1 ) ) );
	same( true, permanent_allowed( $l ) );
	same( false, permanent_allowed( array_merge( $l, array( 'rules' => array( array( 'target' => 'post:1' ) ) ) ) ) );
	same( false, permanent_allowed( array_merge( $l, array( 'ends_at' => 5 ) ) ) );
	same( false, permanent_allowed( array_merge( $l, array( 'max_clicks' => 5 ) ) ) );
	same( true, permanent_allowed( array_merge( $l, array( 'start_mode' => 'publish' ) ) ), 'publish start' );
	same( false, permanent_allowed( array_merge( $l, array( 'start_mode' => 'date', 'starts_at' => 5 ) ) ), 'date start' );
	same( false, permanent_allowed( link() ) );
	same( false, permanent_allowed( link( array( 'meta' => array( 'permanent' => 1, 'wallet_first' => 1 ) ) ) ), 'wallet first' );
} );

test( 'Extra settings are cleaned', function () {
	$m = clean_meta( array( 'channels' => array( 'ig', 'nope', 'wa' ), 'utm' => '1', 'social' => array( 'title' => ' <b>Hi</b> ', 'image' => '12' ) ) );
	same( array( 'ig', 'wa' ), $m['channels'] );
	same( 1, $m['utm'] );
	same( 'Hi', $m['social']['title'] );
	same( 12, $m['social']['image'] );
	same( 0, $m['permanent'] );
} );

test( 'Preview robots are recognised', function () {
	same( true, is_preview_bot( 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)' ) );
	same( true, is_preview_bot( 'WhatsApp/2.23.20.0' ) );
	same( true, is_preview_bot( 'TelegramBot (like TwitterBot)' ) );
	same( false, is_preview_bot( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Safari/604.1' ) );
} );

echo "\nMaintenance mode\n";

test( 'Shared maintenance rules: same defaults and values as Clean Maintenance', function () {
	same( array( 'during' => 'redirect', 'dead' => 'never' ), clean_maintenance_rules( null ) );
	same( array( 'during' => 'open', 'dead' => 'always' ), clean_maintenance_rules( array( 'during' => 'open', 'dead' => 'always', 'present' => '1' ) ) );
	same( array( 'during' => 'redirect', 'dead' => 'never' ), clean_maintenance_rules( array( 'during' => 'later', 'dead' => 'sometimes' ) ) );
	update_option( 'clean_maintenance_short_links', array( 'during' => 'pause', 'dead' => 'temporary' ) );
	same( array( 'during' => 'pause', 'dead' => 'temporary' ), maintenance_rules() );
	same( false, maintenance_available(), 'without Clean Maintenance nothing applies' );
} );

echo "\nCalendar\n";

function ics_sample() {
	return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n"
		. "BEGIN:VEVENT\r\nSUMMARY:Festival\\, day one\r\nDTSTART;TZID=Europe/Berlin:20270710T180000\r\nDTEND;TZID=Europe/Berlin:20270710T230000\r\nURL:https://example.com/stage/\r\nEND:VEVENT\r\n"
		. "BEGIN:VEVENT\r\nSUMMARY:Rehearsal\r\nDTSTART:20270101T170000Z\r\nDTEND:20270101T190000Z\r\nRRULE:FREQ=WEEKLY;BYDAY=FR,SA;UNTIL=20271231T000000Z\r\nDESCRIPTION:Plan: https://example.com/plan/ – see you\r\nEND:VEVENT\r\n"
		. "BEGIN:VEVENT\r\nSUMMARY:Market\r\nDTSTART;VALUE=DATE:20270601\r\nDTEND;VALUE=DATE:20270603\r\nEND:VEVENT\r\n"
		. "BEGIN:VEVENT\r\nSUMMARY:Old\r\nDTSTART:20200101T100000Z\r\nDTEND:20200101T110000Z\r\nURL:https://example.com/old/\r\nEND:VEVENT\r\n"
		. "BEGIN:VEVENT\r\nSUMMARY:Cancelled\r\nSTATUS:CANCELLED\r\nDTSTART:20270801T100000Z\r\nURL:https://example.com/x/\r\nEND:VEVENT\r\n"
		. "BEGIN:VEVENT\r\nSUMMARY:Monthly\r\nDTSTART:20270115T080000Z\r\nDTEND:20270115T090000Z\r\nRRULE:FREQ=MONTHLY;COUNT=3\r\nURL:https://example.com/month/\r\nEND:VEVENT\r\n"
		. "BEGIN:VEVENT\r\nSUMMARY:Long description\r\nDTSTART:20270901T100000Z\r\nDESCRIPTION:folded https://example.com/fo\r\n lded/ text\r\nEND:VEVENT\r\n"
		. "END:VCALENDAR\r\n";
}

test( 'iCal: events, time zones, all-day, folding, cancellations', function () {
	$e = parse_ics( ics_sample(), wp_timezone() );
	same( 6, count( $e ), 'cancelled event left out' );
	same( 'Festival, day one', $e[0]['summary'] );
	same( '2027-07-10 18:00', $e[0]['start']->format( 'Y-m-d H:i' ) );
	same( '2027-01-01 18:00', $e[1]['start']->format( 'Y-m-d H:i' ), 'UTC converted to Berlin' );
	same( true, $e[2]['all_day'] );
	same( 'https://example.com/folded/', event_target( $e[5] ), 'folded line joined' );
	same( 'https://example.com/plan/', event_target( $e[1] ) );
} );

test( 'iCal: events become rules', function () {
	$now   = new \DateTimeImmutable( '2027-03-01 12:00', wp_timezone() );
	$rules = events_to_rules( parse_ics( ics_sample(), wp_timezone() ), $now, 'post:5' );
	$by    = array();
	foreach ( $rules as $r ) {
		$by[ $r['label'] ][] = $r;
	}
	same( false, isset( $by['Old'] ), 'past event skipped' );
	same( array( 5, 6 ), $by['Rehearsal'][0]['days'] );
	same( '18:00', $by['Rehearsal'][0]['time_from'] );
	same( '20:00', $by['Rehearsal'][0]['time_to'] );
	same( 'https://example.com/plan/', $by['Rehearsal'][0]['target'] );
	same( '2027-07-10 18:00', $by['Festival, day one'][0]['from'] );
	same( '2027-07-10 23:00', $by['Festival, day one'][0]['to'] );
	same( 'post:5', $by['Market'][0]['target'], 'default target for events without a link' );
	same( '2027-06-03 00:00', $by['Market'][0]['to'] );
	same( 1, count( $by['Monthly'] ), 'of 15 Jan, 15 Feb and 15 Mar only March is still ahead' );
	same( '2027-03-15 09:00', $by['Monthly'][0]['from'] );
	same( 'ical', $rules[0]['source'] );
	$far = events_to_rules( parse_ics( "BEGIN:VCALENDAR\nBEGIN:VEVENT\nSUMMARY:Far\nDTSTART:20300101T100000Z\nURL:https://example.com/\nEND:VEVENT\nEND:VCALENDAR", wp_timezone() ), $now );
	same( array(), $far, 'single events more than two years ahead are left out' );
} );

test( 'iCal: rules entered by hand stay, calendar rules are replaced', function () {
	$link = array( 'rules' => array( array( 'target' => 'post:1', 'label' => 'mine' ), array( 'target' => 'post:2', 'source' => 'ical' ) ) );
	$all  = merge_calendar_rules( $link, array( array( 'target' => 'post:3', 'source' => 'ical' ) ) );
	same( array( 'mine', null ), array( $all[0]['label'], $all[1]['label'] ?? null ) );
	same( 'post:3', $all[1]['target'] );
	same( 2, count( $all ) );
	same( 'https://example.com/cal.ics', clean_calendar_url( 'webcal://example.com/cal.ics' ) );
	same( '', clean_calendar_url( 'ftp://x' ) );
} );

echo "\nLink check\n";

test( 'Unreachable targets are recognised from the last check', function () {
	$l = link(
		array(
			'check' => array(
				'items' => array(
					array( 'role' => 'main', 'target' => 'post:1', 'status' => 'broken' ),
					array( 'role' => 'fallback', 'target' => 'https://example.com/soon/', 'status' => 'ok' ),
					array( 'role' => 'self', 'target' => 'post:9', 'status' => 'broken' ),
				),
			),
		)
	);
	same( true, target_broken( $l, 'post:1' ) );
	same( false, target_broken( $l, 'https://example.com/soon/' ) );
	same( false, target_broken( $l, 'post:9' ), 'the self-check is not a target' );
	same( false, target_broken( link(), 'post:1' ), 'not checked yet' );
} );

test( 'Unreachable targets: temporarily first, permanently after N days', function () {
	$now = 1800000000;
	$l   = link( array( 'check' => array( 'since' => $now - 5 * DAY_IN_SECONDS ) ) );
	same( 'temporary', unreachable( $l, $now, 30 ) );
	same( 'unreachable', link_state( $l, $now, 30 ) );
	$l['check']['since'] = $now - 30 * DAY_IN_SECONDS;
	same( 'gone', unreachable( $l, $now, 30 ) );
	same( 'gone', link_state( $l, $now, 30 ) );
	same( '', unreachable( link(), $now, 30 ), 'reachable or not checked' );
	same( 'paused', link_state( array_merge( $l, array( 'status' => 'paused' ) ), $now, 30 ) );
} );

test( 'Answers are classified', function () {
	same( 'ok', classify_response( 200 ) );
	same( 'ok', classify_response( 301 ) );
	same( 'warning', classify_response( 403 ) );
	same( 'warning', classify_response( 429 ) );
	same( 'broken', classify_response( 404 ) );
	same( 'broken', classify_response( 500 ) );
	same( 'broken', classify_response( 0, true ) );
} );

test( 'The worse result wins', function () {
	same( 'warning', worse( 'ok', 'warning' ) );
	same( 'broken', worse( 'broken', 'ok' ) );
	same( 'ok', worse( '', 'ok' ) );
} );

echo "\nVisits\n";

test( 'Bots, previews and tools are not counted', function () {
	same( true, is_bot( '' ) );
	same( true, is_bot( 'Mozilla/5.0 (compatible; Googlebot/2.1)' ) );
	same( true, is_bot( 'WhatsApp/2.23.20.0' ) );
	same( true, is_bot( 'curl/8.4.0' ) );
	same( false, is_bot( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1' ) );
} );

test( 'Device classes', function () {
	same( DEVICE_MOBILE, device_class( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148' ) );
	same( DEVICE_MOBILE, device_class( 'Mozilla/5.0 (Linux; Android 14; Pixel 8) Mobile Safari/537.36' ) );
	same( DEVICE_TABLET, device_class( 'Mozilla/5.0 (Linux; Android 14; SM-X710) Safari/537.36' ) );
	same( DEVICE_TABLET, device_class( 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)' ) );
	same( DEVICE_DESKTOP, device_class( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Safari/605.1.15' ) );
} );

test( 'Only the referring host is kept', function () {
	same( 'instagram.com', referrer_host( 'https://www.instagram.com/p/xyz/?igshid=123' ) );
	same( '', referrer_host( '' ) );
} );

test( 'Local times of the site', function () {
	$ts = local_to_timestamp( '2026-12-24T18:00' );
	same( '2026-12-24T18:00', timestamp_to_local( $ts ) );
	same( null, local_to_timestamp( 'nonsense' ) );
	same( '', timestamp_to_local( null ) );
} );

test( 'Default kind: posts and pages from the title, other targets random or memorable', function () {
	same( 'title', default_kind( 'post:5', site_defaults() ) );
	same( 'random', default_kind( 'https://example.org/', site_defaults() ) );
	same( 'random', default_kind( 'home', site_defaults() ) );
	same( 'memorable', default_kind( 'https://example.org/', array( 'other_kind' => 'memorable' ) ) );
	same( 'random', default_kind( 'https://example.org/', array( 'other_kind' => 'title' ) ), 'title only for content' );
	same( 'memorable', default_kind( 'post:5', array( 'post_kind' => 'memorable' ) ) );
	same( 'title', default_kind( 'post:5', array( 'post_kind' => 'nonsense' ) ) );
} );

test( 'Changes from the editor sidebar touch only what it shows', function () {
	$old = array(
		'id' => 7, 'title' => 'T', 'target' => 'post:5', 'slug' => 'abc', 'qr_slug' => '', 'kind' => 'random', 'root' => 0,
		'start_mode' => '', 'starts_at' => null, 'ends_at' => null, 'fallback' => 'https://example.org/',
		'rules' => array( array( 'target' => 'home' ) ), 'qr' => array( 'dots' => 'round' ), 'status' => 'active', 'max_clicks' => 0,
		'meta' => clean_meta( array( 'utm' => 1, 'channels' => array( 'ig' ) ) ),
	);
	$d = editor_changes( $old, array() );
	same( 'abc', $d['slug'] );
	same( 'random', $d['kind'], 'kind kept' );
	same( 'https://example.org/', $d['fallback'], 'fallback kept' );
	same( 1, count( $d['rules'] ), 'rules kept' );
	same( array( 'ig' ), $d['meta']['channels'], 'channels kept' );
	same( 1, $d['meta']['utm'], 'utm kept' );

	$d = editor_changes( $old, array( 'slug' => 'Sommer Fest', 'kind' => 'random', 'keep_old' => false, 'paused' => true, 'root' => true, 'max_clicks' => '50', 'permanent' => true ) );
	same( 'sommer-fest', $d['slug'] );
	same( 'random', $d['kind'] );
	same( 'retire', $d['old_slug'] );
	same( 'paused', $d['status'] );
	same( true, $d['root'] );
	same( 50, $d['max_clicks'] );
	same( 1, $d['meta']['permanent'] );

	$d = editor_changes( $old, array( 'slug' => 'eigen', 'kind' => 'custom' ) );
	same( 'custom', $d['kind'] );
	same( 'alias', $d['old_slug'] );

	$d = editor_changes( $old, array( 'start_mode' => 'date', 'starts_at' => '2026-12-24T18:00', 'ends_at' => '2026-12-31T23:59' ) );
	same( 'date', $d['start_mode'] );
	same( '2026-12-24T18:00', timestamp_to_local( $d['starts_at'] ) );
	same( '2026-12-31T23:59', timestamp_to_local( $d['ends_at'] ) );

	$d = editor_changes( $old, array( 'start_mode' => 'date', 'starts_at' => '', 'ends_at' => '' ) );
	same( '', $d['start_mode'], 'date without a date starts right away' );
	same( 0, $d['ends_at'] );

	$url = $old;
	$url['target'] = 'https://example.org/x';
	same( '', editor_changes( $url, array( 'start_mode' => 'publish' ) )['start_mode'], 'publish needs a post' );
	same( 'publish', editor_changes( $old, array( 'start_mode' => 'publish' ) )['start_mode'] );
} );

echo "\nVariants and domains\n";

test( 'Operating system from client hint or user agent', function () {
	same( 'android', os_class( 'whatever', '"Android"' ) );
	same( 'windows', os_class( '', '"Windows"' ) );
	same( 'linux', os_class( '', '"Chrome OS"' ) );
	same( 'ios', os_class( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)' ) );
	same( 'ios', os_class( 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)' ) );
	same( 'android', os_class( 'Mozilla/5.0 (Linux; Android 14; Pixel 8)' ) );
	same( 'macos', os_class( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0)' ) );
	same( 'windows', os_class( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' ) );
	same( 'linux', os_class( 'Mozilla/5.0 (X11; Linux x86_64)' ) );
	same( 'other', os_class( '' ) );
	same( 'mobile', device_key( DEVICE_MOBILE ) );
	same( 'desktop', device_key( DEVICE_DESKTOP ) );
} );

test( 'Variants are cleaned', function () {
	$v = clean_variants(
		array(
			array( 'device' => 'mobile', 'os' => 'ios', 'target' => 'https://apps.apple.com/x' ),
			array( 'device' => '', 'os' => '', 'target' => 'https://example.org/' ),
			array( 'device' => 'phone', 'os' => 'beos', 'min_w' => 900, 'max_w' => 300, 'target' => 'https://example.org/s' ),
			array( 'os' => 'android' ),
		)
	);
	same( 2, count( $v ), 'without condition or target dropped' );
	same( 'ios', $v[0]['os'] );
	same( '', $v[1]['device'], 'unknown device ignored' );
	same( array( 300, 900 ), array( $v[1]['min_w'], $v[1]['max_w'] ), 'range swapped' );
} );

test( 'Which variant applies', function () {
	$v = clean_variants(
		array(
			array( 'os' => 'ios', 'target' => 'https://apple.example/' ),
			array( 'os' => 'android', 'target' => 'https://play.example/' ),
			array( 'max_w' => 600, 'target' => 'https://m.example/' ),
			array( 'device' => 'mobile', 'target' => 'https://phone.example/' ),
		)
	);
	same( array( 'target' => 'https://apple.example/' ), variant_plan( $v, 'mobile', 'ios' ) );
	same( array( 'target' => 'https://play.example/' ), variant_plan( $v, 'tablet', 'android' ) );
	same(
		array(
			'screen'   => array( array( 0, 600, 'https://m.example/' ) ),
			'fallback' => 'https://phone.example/',
		),
		variant_plan( $v, 'mobile', 'windows' ),
		'screen first, then the next fitting variant'
	);
	same(
		array(
			'screen'   => array( array( 0, 600, 'https://m.example/' ) ),
			'fallback' => null,
		),
		variant_plan( $v, 'desktop', 'linux' ),
		'no further variant: the normal target'
	);
	same( null, variant_plan( array(), 'desktop', 'linux' ) );
} );

test( 'Host names are cleaned', function () {
	same( array( 'cbl.de', 'kuro.couch-blog.de' ), clean_hosts( "https://CBL.de/s/x\nkuro.couch-blog.de, cbl.de" ) );
	same( array(), clean_hosts( array( 'not a host', 'localhost', '-bad.de' ) ) );
	same( array(), clean_meta( array( 'hosts' => 'nonsense' ) )['hosts'] );
} );

test( 'No permanent redirect with variants', function () {
	$l = array(
		'meta'       => clean_meta( array( 'permanent' => 1, 'variants' => array( array( 'os' => 'ios', 'target' => 'https://a.example/' ) ) ) ),
		'parent_id'  => 0,
		'rules'      => array(),
		'starts_at'  => null,
		'start_mode' => '',
		'ends_at'    => null,
		'max_clicks' => 0,
	);
	same( false, permanent_allowed( $l ) );
} );

echo "\nWallet\n";

test( 'wallet refs', function () {
	same( '12', wallet_ref( 12 ) );
	same( '12:home', wallet_ref( 12, 'home' ) );
	same( array( 'link_id' => 12, 'place' => 'home' ), parse_wallet_ref( '12:home' ) );
	same( array( 'link_id' => 12, 'place' => '' ), parse_wallet_ref( '12' ) );
	foreach ( array( '0', 'x', '12:', '12:Bad Key', '', "12\n", "12:home\n" ) as $bad ) {
		same( null, parse_wallet_ref( $bad ), $bad );
	}
	same( array( '12', '12:home', '12:shop' ), wallet_refs_of( array( 'id' => 12, 'meta' => array( 'places' => array( array( 'key' => 'home', 'name' => 'Home' ), array( 'key' => 'shop', 'name' => 'Shop' ) ) ) ) ) );
	same( array( '12' ), wallet_refs_of( array( 'id' => 12, 'meta' => array() ) ) );
} );

test( 'registered card counts as Wallet: added', function () {
	same( array( 'link_id' => 12, 'source' => 6, 'ref' => '@p:home' ), wallet_click_args( array( 'owner' => 'csl', 'owner_ref' => '12:home' ) ) );
	same( array( 'link_id' => 12, 'source' => 6, 'ref' => '' ), wallet_click_args( array( 'owner' => 'csl', 'owner_ref' => '12' ) ) );
	same( null, wallet_click_args( array( 'owner' => '', 'owner_ref' => '12' ) ) );
	same( null, wallet_click_args( array( 'owner' => 'csl', 'owner_ref' => 'x' ) ) );
	same( null, wallet_click_args( array() ) );
} );

test( 'wallet target', function () {
	$link = array( 'id' => 12, 'slug' => 'fest', 'parent_id' => 0 );
	foreach ( array( 'main', 'alias', 'qr', 'channel' ) as $kind ) {
		same( array( 'link' => $link, 'place' => '', 'status' => 200 ), wallet_target( array( $link, $kind ), 'fest' ), $kind );
	}
	$link['meta'] = array( 'places' => array( array( 'key' => 'home', 'name' => 'Rathaus' ) ) );
	same( 'home', wallet_target( array( $link, 'place' ), 'fest-home' )['place'] );
	// A long slug is cut for the location: still the location's card, not the link's.
	$long = array( 'id' => 14, 'slug' => str_repeat( 'a', 64 ), 'meta' => array( 'places' => array( array( 'key' => 'rathaus', 'name' => 'R' ) ) ) );
	$cut  = place_slug( $long['slug'], 'rathaus' );
	same( 64, strlen( $cut ) );
	same( 'rathaus', wallet_target( array( $long, 'place' ), $cut )['place'] );
	same( '', wallet_target( array( $long, 'main' ), $long['slug'] )['place'] );
	same( 410, wallet_target( array( null, 'retired' ), 'fest' )['status'] );
	same( 404, wallet_target( null, 'fest' )['status'] );
	same( null, wallet_target( null, 'fest' )['link'] );
	same( null, wallet_target( array( array( 'id' => 13, 'slug' => 'inv', 'parent_id' => 12 ), 'main' ), 'inv' ) );
} );

test( 'wallet decision follows the link', function () {
	same( 'no_card', wallet_decision( false, 302, false ) );
	same( 'no_card', wallet_decision( false, 404, false ) );
	same( 'dead', wallet_decision( true, 404, false ) );
	same( 'dead', wallet_decision( true, 410, false ) );
	same( 'dead', wallet_decision( true, 302, true ) );
	same( 'page', wallet_decision( true, 302, false ) );
} );

test( 'wallet shows no card on the way to a fallback', function () {
	foreach ( array( 'waiting', 'expired', 'exhausted', 'unavailable' ) as $state ) {
		same( true, wallet_fallback_only( array( 'status' => 302, 'state' => $state ) ), $state );
	}
	same( false, wallet_fallback_only( array( 'status' => 302, 'state' => 'default' ) ) );
	same( false, wallet_fallback_only( array( 'status' => 302, 'state' => 'rule-2' ) ) );
	same( false, wallet_fallback_only( array( 'status' => 410, 'state' => 'expired' ) ) );
} );

test( 'wallet follows the link check like the short link', function () {
	$ok = array( 'status' => 302, 'url' => 'https://t.test/a', 'state' => 'default', 'target' => 'post:12' );
	// Target works, or the site does not skip broken ones: unchanged.
	same( $ok, wallet_apply_broken( $ok, true, false, 'https://f.test', false, 'https://f.test' ) );
	same( $ok, wallet_apply_broken( $ok, false, true, 'https://f.test', false, 'https://f.test' ) );
	// Broken target, working fallback: the fallback way (no card), as /s/.
	$r = wallet_apply_broken( $ok, true, true, 'https://f.test', false, 'https://f.test' );
	same( 'unreachable', $r['state'] );
	same( 'https://f.test', $r['url'] );
	same( true, wallet_fallback_only( $r ) );
	// Broken target without fallback, with a broken fallback, or fallback is the target: dead end.
	same( null, wallet_apply_broken( $ok, true, true, '', false, null ) );
	same( null, wallet_apply_broken( $ok, true, true, 'https://f.test', true, 'https://f.test' ) );
	$exp = array( 'status' => 302, 'url' => 'https://f.test', 'state' => 'expired', 'target' => 'https://f.test' );
	same( null, wallet_apply_broken( $exp, true, true, 'https://f.test', true, 'https://f.test' ) );
	same( $exp, wallet_apply_broken( $exp, true, false, 'https://f.test', false, 'https://f.test' ) );
} );

test( 'wallet addresses on the requested host', function () {
	same(
		array(
			'page' => 'https://example.com/w/fest',
			'pass' => 'https://example.com/w/fest?pkpass',
			'back' => 'https://example.com/s/fest',
		),
		wallet_urls( 'https://example.com', '/w/Fest/', 'fest', 's' )
	);
	// Site in a subdirectory, a location, a different wallet prefix.
	$u = wallet_urls( 'http://localhost:8888', '/blog/wallet/fest-home', 'fest-home', 'go' );
	same( 'http://localhost:8888/blog/wallet/fest-home', $u['page'] );
	same( 'http://localhost:8888/blog/go/fest-home', $u['back'] );
	// Subdomain without a site: short links have no prefix there.
	$u = wallet_urls( 'https://go.example.com', '/w/fest', 'fest', '' );
	same( 'https://go.example.com/w/fest?pkpass', $u['pass'] );
	same( 'https://go.example.com/fest', $u['back'] );
} );

test( 'wallet origin only from a plain host', function () {
	$own = array( 'example.com', 'localhost:8888', 'go.example.org' );
	same( 'https://example.com', wallet_origin( 'Example.com', true, 'https://fallback.test', $own ) );
	same( 'http://localhost:8888', wallet_origin( 'localhost:8888', false, 'https://fallback.test', $own ) );
	same( 'https://go.example.org', wallet_origin( 'go.example.org', true, 'https://fallback.test', $own ) );
	foreach ( array( '', 'evil.com/x', 'a b', 'evil.com:80:1', 'evil.com@x' ) as $bad ) {
		same( 'https://fallback.test', wallet_origin( $bad, true, 'https://fallback.test', $own ), $bad );
	}
	// A plain host that is not the site's own is not used.
	same( 'https://fallback.test', wallet_origin( 'evil.example', true, 'https://fallback.test', $own ) );
	same( 'https://fallback.test', wallet_origin( 'example.com', true, 'https://fallback.test' ) );
} );

test( 'live data fills only what the card leaves empty', function () {
	$link = array( 'title' => 'Fest', 'slug' => 'fest', 'meta' => array( 'places' => array( array( 'key' => 'home', 'name' => 'Rathaus' ) ) ) );
	$urls = array(
		'link'   => 'https://example.test/s/fest',
		'places' => array( 'home' => array( 'name' => 'Rathaus', 'slug' => 'fest-home', 'link' => 'https://example.test/s/fest-home' ) ),
	);
	$d = wallet_live_data( array(), $link, '', $urls, 33 );
	same( 'Fest', $d['title'] );
	same( 'https://example.test/s/fest?w', $d['qr'] );
	same( 'https://example.test/s/fest', $d['link'] );
	same( 33, $d['image'] );
	same( 'Own', wallet_live_data( array( 'title' => 'Own' ), $link, '', $urls, 33 )['title'] );
	$d = wallet_live_data( array(), $link, 'home', $urls, 0 );
	same( 'Fest – Rathaus', $d['title'] );
	same( 'https://example.test/s/fest-home?w', $d['qr'] );
	same( 'https://example.test/s/fest-home', $d['link'] );
	same( true, empty( $d['image'] ) );
	$d = wallet_live_data( array(), array( 'title' => '', 'slug' => 'x', 'meta' => array() ), '', array( 'link' => 'https://e.test/s/x' ), 0 );
	same( 'x', $d['title'] );
} );

test( 'automatic card data comes from the link', function () {
	$link = array(
		'title'     => 'Fest', 'slug' => 'fest',
		'starts_at' => 1790000000, 'ends_at' => 1790090000,
		'qr'        => array( 'fg' => '#112233', 'bg' => '#ffffff', 'transparent' => 0, 'logo' => 9 ),
		'meta'      => array( 'social' => array( 'title' => 'T', 'description' => 'Das Fest', 'image' => 5 ) ),
	);
	$tz  = new \DateTimeZone( 'Europe/Berlin' );
	$ctx = array( 'image' => 33, 'tz' => $tz, 'next' => array( 'title' => 'Konzert', 'when' => '24.12.2026 19:00' ) );
	$d   = wallet_auto_data( $link, '', $ctx );
	same( 'Fest', $d['title'] );
	same( 5, $d['image'] );
	same( 'Das Fest', $d['subtitle'] );
	same( 'Das Fest', $d['back'] );
	same( ( new \DateTimeImmutable( '@1790000000' ) )->setTimezone( $tz )->format( \DATE_ATOM ), $d['date'] );
	same( ( new \DateTimeImmutable( '@1790090000' ) )->setTimezone( $tz )->format( \DATE_ATOM ), $d['expires'] );
	same( array( array( 'label' => 'Next', 'value' => 'Konzert – 24.12.2026 19:00' ) ), $d['fields'] );
	same( array( 'fields' => array( 1 => array( 'label' => 'Next event', 'value' => 'Konzert – 24.12.2026 19:00' ) ) ), $d['en'], 'English falls back to the site date' );
	$ctx['next']['when_en'] = 'Dec 24, 2026, 7:00 PM';
	same( 'Konzert – Dec 24, 2026, 7:00 PM', wallet_auto_data( $link, '', $ctx )['en']['fields'][1]['value'] );
	same( array( 'bg' => '#ffffff', 'fg' => '#112233', 'label' => '#112233' ), $d['colors'] );
	same( 9, $d['logo'] );
	// Without social image the featured image of the target is used; transparent code: white background.
	$link['meta']['social'] = array( 'title' => '', 'description' => '', 'image' => 0 );
	$link['qr']['transparent'] = 1;
	$link['qr']['bg'] = '#ff0000';
	$link['starts_at'] = 0;
	$d = wallet_auto_data( $link, 'home', array( 'image' => 33, 'places' => array( 'home' => 'Rathaus' ) ) );
	same( 33, $d['image'] );
	same( 'Fest – Rathaus', $d['title'] );
	same( false, isset( $d['subtitle'] ) || isset( $d['back'] ) || isset( $d['date'] ) || isset( $d['fields'] ) );
	same( '#ffffff', $d['colors']['bg'] );
	$d = wallet_auto_data( array( 'title' => '', 'slug' => 'x', 'meta' => array() ), '', array() );
	same( array( 'title' => 'x' ), $d );
} );

test( 'English versions of the automatic fields and the continue label', function () {
	$rules = array( array( 'source' => 'ical', 'label' => 'Konzert', 'from' => '2099-12-24 19:00', 'to' => '2099-12-24 21:00', 'days' => array(), 'time_from' => '', 'time_to' => '' ) );
	$link  = array( 'id' => 3, 'title' => 'Fest', 'slug' => 'fest', 'meta' => array(), 'rules' => $rules );
	$urls  = array( 'link' => 'https://e.test/s/fest' );
	$auto  = wallet_live_data( array(), $link, '', $urls, 0 );
	same( true, isset( $auto['fields'] ), 'next event found' );
	same( 1, preg_match( '/^Konzert – Dec 24, 2099, 7:00 PM$/', $auto['en']['fields'][1]['value'] ), 'English date' );
	$live = wallet_auto_data( $link, '', array( 'next' => array( 'title' => 'K', 'when' => 'w', 'when_en' => 'e' ) ) );
	same( 'Next event', $live['en']['fields'][1]['label'] );
	same( '', wallet_card_title_en( null ) );
	same( '', wallet_card_title_en( array( 'data' => array( 'en' => array( 'title' => array( 'x' ) ) ) ) ) );
	same( 'Party', wallet_card_title_en( array( 'data' => array( 'en' => array( 'title' => ' Party ' ) ) ) ) );
	same( 'Next event', $auto['en']['fields'][1]['label'], 'automatic English field' );
	$mine = wallet_live_data( array( 'en' => array( 'title' => 'Party', 'fields' => array( 1 => array( 'label' => 'Up next' ) ) ) ), $link, '', $urls, 0 );
	same( array( 'label' => 'Up next' ), $mine['en']['fields'][1], 'a typed English field wins' );
	same( 'Party', $mine['en']['title'] );
	$own = wallet_live_data( array( 'fields' => array( array( 'label' => 'Eigen', 'value' => 'x' ) ) ), $link, '', $urls, 0 );
	same( false, isset( $own['en']['fields'] ), 'own German fields: no automatic English field' );
} );

test( 'automatic card style', function () {
	same( 'generic', wallet_auto_style( array( 'rules' => array() ) ) );
	same( 'eventTicket', wallet_auto_style( array( 'starts_at' => 5 ) ) );
	same( 'eventTicket', wallet_auto_style( array( 'ends_at' => 5 ) ) );
	same( 'eventTicket', wallet_auto_style( array( 'rules' => array( array( 'source' => 'ical' ) ) ) ) );
} );

test( 'next calendar event', function () {
	$tz    = new \DateTimeZone( 'Europe/Berlin' );
	$now   = new \DateTimeImmutable( '2026-11-23 12:00', $tz );
	$rules = array(
		array( 'source' => 'ical', 'label' => 'Past', 'from' => '2026-11-01 10:00', 'to' => '2026-11-01 11:00', 'days' => array(), 'time_from' => '', 'time_to' => '' ),
		array( 'source' => 'ical', 'label' => 'Later', 'from' => '2026-12-24 19:00', 'to' => '2026-12-24 21:00', 'days' => array(), 'time_from' => '', 'time_to' => '' ),
		array( 'source' => 'ical', 'label' => 'Weekly', 'from' => '2026-11-01 00:00', 'to' => '', 'days' => array( 3 ), 'time_from' => '18:30', 'time_to' => '20:00' ),
		array( 'label' => 'By hand', 'from' => '2026-11-23 13:00', 'to' => '', 'days' => array(), 'time_from' => '', 'time_to' => '' ),
	);
	$next = wallet_next_event( $rules, $now );
	same( 'Weekly', $next['title'] );
	same( '2026-11-25 18:30', ( new \DateTimeImmutable( '@' . $next['ts'] ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ) );
	same( null, wallet_next_event( array(), $now ) );
	same( '', wallet_next_hash( null ) );
	same( false, wallet_next_hash( $next ) === wallet_next_hash( array( 'title' => 'x', 'ts' => 1 ) ) );
} );

test( 'sync plan touches cards for social, time window and QR design', function () {
	$old = array( 'id' => 12, 'title' => 'Fest', 'slug' => 'fest', 'target' => 'post:1', 'starts_at' => 0, 'ends_at' => 0, 'qr' => array( 'fg' => '#000000', 'bg' => '#ffffff', 'logo' => 0, 'style' => 'square' ), 'meta' => array( 'social' => array( 'title' => '', 'description' => '', 'image' => 0 ), 'places' => array() ) );
	$changed = function ( $n ) use ( $old ) {
		return array( '12' ) === wallet_sync_plan( $old, $n )['touch'];
	};
	$n = $old; $n['meta']['social']['description'] = 'Neu';
	same( true, $changed( $n ) );
	$n = $old; $n['meta']['social']['image'] = 4;
	same( true, $changed( $n ) );
	$n = $old; $n['starts_at'] = 5;
	same( true, $changed( $n ) );
	$n = $old; $n['ends_at'] = 5;
	same( true, $changed( $n ) );
	$n = $old; $n['qr']['fg'] = '#111111';
	same( true, $changed( $n ) );
	$n = $old; $n['qr']['logo'] = 3;
	same( true, $changed( $n ) );
	$n = $old; $n['qr']['style'] = 'dots';
	same( false, $changed( $n ) );
} );

test( 'card data filter parts: stored values win, colors merge', function () {
	$link = array( 'title' => 'Fest', 'slug' => 'fest', 'qr' => array( 'fg' => '#112233', 'bg' => '#ffffff' ), 'meta' => array( 'social' => array( 'description' => 'D' ) ) );
	$urls = array( 'link' => 'https://e.test/s/fest' );
	$d = wallet_live_data( array( 'subtitle' => 'Mine', 'colors' => array( 'bg' => '#000000', 'fg' => '', 'label' => '' ) ), $link, '', $urls, 0 );
	same( 'Mine', $d['subtitle'] );
	same( 'D', $d['back'] );
	same( '#000000', $d['colors']['bg'] );
	same( '#112233', $d['colors']['fg'] );
} );

test( 'choice rows leave out refs that have a card', function () {
	$link = array( 'id' => 12, 'title' => 'Fest', 'slug' => 'fest', 'meta' => array( 'places' => array( array( 'key' => 'home', 'name' => 'Rathaus' ), array( 'key' => 'shop', 'name' => 'Shop' ) ) ) );
	$urls = array(
		'link'   => 'https://example.test/s/fest',
		'places' => array(
			'home' => array( 'name' => 'Rathaus', 'link' => 'https://example.test/s/fest-home' ),
			'shop' => array( 'name' => 'Shop', 'link' => 'https://example.test/s/fest-shop' ),
		),
	);
	$rows = wallet_choice_rows( $link, $urls, function ( $ref ) {
		return '12:home' === $ref;
	} );
	same( 2, count( $rows ) );
	same( array( 'csl', '12', 12, '', 'Fest', 'https://example.test/s/fest' ), array( $rows[0]['owner'], $rows[0]['ref'], $rows[0]['id'], $rows[0]['place'], $rows[0]['label'], $rows[0]['url'] ) );
	same( array( '12:shop', 'shop', 'Fest – Shop', 'https://example.test/s/fest-shop' ), array( $rows[1]['ref'], $rows[1]['place'], $rows[1]['label'], $rows[1]['url'] ) );
	$rows = wallet_choice_rows( array( 'id' => 3, 'title' => '', 'slug' => 'x', 'meta' => array() ), array( 'link' => 'https://e.test/s/x', 'places' => array() ), function () {
		return true;
	} );
	same( array(), $rows );
} );

test( 'wallet code entries list offered cards with guest addresses and capitals', function () {
	$urls = array(
		'link'   => 'https://example.test/s/fest',
		'wallet' => 'https://example.test/w/fest',
		'places' => array(
			'home' => array( 'name' => 'Rathaus', 'slug' => 'fest-home', 'wallet' => 'https://example.test/w/fest-home' ),
			'shop' => array( 'name' => 'Shop', 'slug' => 'fest-shop', 'wallet' => 'https://example.test/w/fest-shop' ),
		),
	);
	$offered = function ( $ref ) {
		return in_array( $ref, array( '12', '12:home' ), true );
	};
	foreach ( array( 'qr', 'nfc' ) as $for ) {
		$e = wallet_code_entries( $urls, 12, $for, $offered );
		same( 2, count( $e ), $for );
		same( 'https://example.test/w/fest', $e[0][1] );
		same( 'HTTPS://EXAMPLE.TEST/W/FEST', $e[0][2] );
		same( 'https://example.test/w/fest-home', $e[1][1] );
		same( 'HTTPS://EXAMPLE.TEST/W/FEST-HOME', $e[1][2] );
		same( 'Wallet card: Rathaus', $e[1][0] );
		same( 'home', $e[1][3] );
	}
	same( array(), wallet_code_entries( $urls, 0, 'qr', $offered ) );
	same( array(), wallet_code_entries( $urls, 12, 'qr' ), 'Connect inactive' );
	same( array(), wallet_code_entries( array_merge( $urls, array( 'wallet' => '', 'places' => array() ) ), 12, 'qr', $offered ) );
} );

test( 'editor options are only passed to a Connect with API 4', function () {
	same( false, wallet_editor_takes_options( null ) );
	same( false, wallet_editor_takes_options( 3 ) );
	same( true, wallet_editor_takes_options( 4 ) );
	same( true, wallet_editor_takes_options( 5 ) );
} );

test( 'attach check accepts only an existing own place of a normal link', function () {
	$link = array( 'id' => 12, 'parent_id' => 0, 'meta' => array( 'places' => array( array( 'key' => 'home', 'name' => 'Rathaus' ) ) ) );
	same( true, wallet_attach_allowed( 'csl', '12', $link, true ) );
	same( true, wallet_attach_allowed( 'csl', '12:home', $link, true ) );
	same( false, wallet_attach_allowed( 'csl', '12:gone', $link, true ) );
	same( false, wallet_attach_allowed( 'csl', '12:home', $link, false ) );
	same( false, wallet_attach_allowed( 'other', '12', $link, true ) );
	same( false, wallet_attach_allowed( 'csl', 'x', $link, true ) );
	same( false, wallet_attach_allowed( 'csl', '13', $link, true ) );
	same( false, wallet_attach_allowed( 'csl', '12', null, true ) );
	same( false, wallet_attach_allowed( 'csl', '12', array( 'id' => 12, 'parent_id' => 5, 'meta' => array() ), true ) );
} );

test( 'sync plan', function () {
	$old = array(
		'id'    => 12,
		'title' => 'Fest',
		'slug'  => 'fest',
		'target' => 'post:1',
		'rules' => array(),
		'meta'  => array(
			'hosts'  => array(),
			'places' => array(
				array( 'key' => 'home', 'name' => 'Home' ),
				array( 'key' => 'shop', 'name' => 'Shop' ),
			),
		),
	);
	$all = array( '12', '12:home', '12:shop' );
	$plan = function ( $old, $changes ) {
		return wallet_sync_plan( $old, array_replace_recursive( $old, $changes ) );
	};
	same( array( 'touch' => $all, 'end' => array() ), $plan( $old, array( 'title' => 'Fest 2' ) ) );
	same( array( 'touch' => $all, 'end' => array() ), $plan( $old, array( 'slug' => 'fest2' ) ) );
	$n = $old;
	$n['meta']['places'][0]['name'] = 'Zuhause';
	same( array( 'touch' => array( '12:home' ), 'end' => array() ), wallet_sync_plan( $old, $n ) );
	$n = $old;
	array_pop( $n['meta']['places'] );
	same( array( 'touch' => array(), 'end' => array( '12:shop' ) ), wallet_sync_plan( $old, $n ) );
	$n = $old;
	$n['rules'] = array( array( 'x' => 1 ) );
	same( array( 'touch' => array(), 'end' => array() ), wallet_sync_plan( $old, $n ) );
	$n = $old;
	$n['target'] = 'post:2';
	same( array( 'touch' => $all, 'end' => array() ), wallet_sync_plan( $old, $n ) );
	$n = $old;
	$n['meta']['hosts'] = array( 'go.example.com' );
	same( array( 'touch' => $all, 'end' => array() ), wallet_sync_plan( $old, $n ) );
	same( array( 'touch' => array(), 'end' => array() ), wallet_sync_plan( null, $old ) );
	// Title change plus removed location: remaining refs touched, removed one ended only.
	$n = $old;
	$n['title'] = 'Neu';
	array_pop( $n['meta']['places'] );
	same( array( 'touch' => array( '12', '12:home' ), 'end' => array( '12:shop' ) ), wallet_sync_plan( $old, $n ) );
} );

test( 'alternatives for a short address taken on another domain', function () {
	$taken = array( 'sommer', 'sommer-2', 'blaue-couch' );
	$free  = function ( $c ) use ( $taken ) {
		return ! in_array( $c, $taken, true );
	};
	$words = array( 'blaue-couch', 'rote-tasse', 'gruene-wiese' );
	$next  = function () use ( &$words ) {
		return (string) array_shift( $words );
	};
	same( array( 'sommer-3', 'sommer-4', 'rote-tasse' ), alternatives_for( 'sommer', $free, $next ), 'numbered first, then a free memorable one' );
	same( array(), alternatives_for( 'x', fn( $c ) => false, fn() => 'y' ), 'nothing free: no suggestion' );
	same( 1, count( alternatives_for( 'x', $free, fn() => '', 1 ) ), 'at most $max' );
} );

test( 'short domains leave sign-in, admin and files to WordPress', function () {
	foreach ( array( '/wp-login.php', '/wp-admin/', '/wp-admin/post.php', '/wp-json/x', '/wp-content/uploads/a.jpg', '/wp-includes/x.js', '/wp-cron.php', '/xmlrpc.php', '/favicon.ico', '/robots.txt' ) as $p ) {
		same( true, is_system_path( $p ), $p );
	}
	foreach ( array( '/', '/sommer', '/q/sommer', '/w/sommer', '/wpx', '/wp', '/s/wp-login' ) as $p ) {
		same( false, is_system_path( $p ), $p );
	}
} );

test( 'Nextcloud: public link shares are read from the OCS answer', function () {
	$body = json_encode( array( 'ocs' => array( 'data' => array(
		array( 'id' => '12', 'share_type' => 3, 'url' => 'https://cloud.example.com/s/AbC', 'file_target' => '/Vertrag 2027.pdf', 'label' => '', 'expiration' => '2027-01-31 00:00:00' ),
		array( 'id' => '13', 'share_type' => 0, 'url' => '', 'file_target' => '/intern' ),
		array( 'id' => '14', 'share_type' => 3, 'url' => 'https://cloud.example.com/s/XyZ', 'path' => '/Fotos', 'label' => 'Sommerfest', 'expiration' => null ),
		array( 'id' => '../x', 'share_type' => 3, 'url' => 'https://cloud.example.com/s/bad' ),
		array( 'id' => '15', 'share_type' => 3, 'url' => 'javascript:alert(1)' ),
	) ) ) );
	$s = nextcloud_parse_shares( $body, 3600 );
	same( array( '12', '14' ), array_map( 'strval', array_keys( $s ) ), 'only public links with a valid ID and https address' );
	same( 'Vertrag 2027.pdf', $s['12']['name'] );
	same( strtotime( '2027-01-31 23:59:59 UTC' ) - 3600, $s['12']['ends'], 'ends at the end of the expiry day, site time' );
	same( 0, $s['14']['ends'] );
	same( 'Sommerfest', $s['14']['label'] );
	same( null, nextcloud_parse_shares( 'nonsense' ) );
} );

test( 'Nextcloud: sync plan creates, keeps and deletes', function () {
	$now    = 2000000000;
	$shares = array(
		'1' => array( 'url' => 'u1', 'name' => 'a', 'label' => '', 'ends' => 0 ),
		'2' => array( 'url' => 'u2', 'name' => 'b', 'label' => '', 'ends' => $now - 10 ),
		'3' => array( 'url' => 'u3', 'name' => 'c', 'label' => '', 'ends' => $now + 10 ),
		'4' => array( 'url' => 'u4', 'name' => 'd', 'label' => '', 'ends' => $now - 10 ),
	);
	$links = array(
		10 => array( 'ends_at' => null ),
		20 => array( 'ends_at' => null ),
		50 => array( 'ends_at' => null ),
		60 => array( 'ends_at' => $now - 5 ),
		70 => array( 'ends_at' => null ),
	);
	$map  = array( '1' => 10, '2' => 20, '5' => 50, '6' => 60, '7' => 99, '3' => 70 );
	$plan = nextcloud_plan( $shares, $map, fn( $id ) => $links[ $id ] ?? null, $now );
	same( array( '1' => 10, '3' => 70 ), $plan['update'] );
	same( array( '2' => 20, '5' => 50, '6' => 60 ), $plan['delete'], 'share expired, share gone, link ended' );
	same( array(), $plan['create'], 'expired new share 4 is not created, deleted-by-hand 7 not again' );
	same( array( '1', '3' ), nextcloud_plan( $shares, array(), fn() => null, $now )['create'], 'new shares; expired ones are skipped' );
} );

test( 'Nextcloud: deleted addresses are free again after 60 days', function () {
	$now  = 2000000000;
	$main = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	$gone = array(
		$main . '/alt'    => $now - 61 * DAY_IN_SECONDS,
		'cou.li/alt'      => $now - 61 * DAY_IN_SECONDS,
		$main . '/frisch' => $now - 5 * DAY_IN_SECONDS,
	);
	$r = nextcloud_expire_gone( $gone, $now );
	same( array( $main . '/frisch' ), array_keys( $r['keep'] ) );
	same( array( 'alt' ), $r['free'], 'only the main site has a short-address row to free' );
} );

echo "\nPlugin\n";

test( 'Nextcloud: a label that is our own short address is not a name', function () {
	$hosts = array( 'couch-blog.de', 'cou.li' );
	same( true, nextcloud_own_label( 'cou.li/nextcloud-intro', $hosts ) );
	same( true, nextcloud_own_label( 'https://Cou.li/s/abc', $hosts ) );
	same( false, nextcloud_own_label( 'Fotos Sommer', $hosts ) );
	same( false, nextcloud_own_label( 'cou.live/x', $hosts ) );
	same( 'Nextcloud intro', nextcloud_title( 'cou.li/nextcloud-intro', 'Nextcloud intro.mp4', $hosts ) );
	same( 'Fotos Sommer', nextcloud_title( 'Fotos Sommer', 'IMG_1.jpg', $hosts ) );
	same( 'Bericht', nextcloud_title( '', 'Bericht.pdf', $hosts ) );
} );

test( 'The shortest address of a link: short domain, else short form, else with prefix', function () {
	$short = array( 'cou.li' );
	same( 'https://cou.li/x', shortest_url( 'https://a.de/s/x', 'https://a.de/x', array( 'b.de' => 'https://b.de/s/x', 'cou.li' => 'https://cou.li/x' ), $short ) );
	same( 'https://a.de/x', shortest_url( 'https://a.de/s/x', 'https://a.de/x', array( 'b.de' => 'https://b.de/s/x' ), $short ) );
	same( 'https://a.de/s/x', shortest_url( 'https://a.de/s/x', '', array(), $short ) );
} );

test( 'Error page of a short domain: a text per status', function () {
	$t = array( 'gone_title' => 'G', 'gone_text' => 'g', 'later_title' => 'L', 'later_text' => 'l', 'unknown_title' => 'U', 'unknown_text' => 'u' );
	same( array( 'kind' => 'gone', 'title' => 'G', 'text' => 'g' ), short_error_text( 410, $t ) );
	same( 'later', short_error_text( 503, $t )['kind'] );
	same( 'U', short_error_text( 404, $t )['title'] );
	same( 'unknown', short_error_text( 0, $t )['kind'] );
} );

test( 'Language of a visitor: the first one the browser asks for that is available', function () {
	$have = array( 'de', 'en', 'fr', 'pt' );
	same( 'fr', pick_language( 'fr-CH, fr;q=0.9, en;q=0.8, de;q=0.7', $have, 'de' ) );
	same( 'en', pick_language( 'ja, en;q=0.5, fr;q=0.4', $have, 'de' ) );
	same( 'fr', pick_language( 'en;q=0.3, fr;q=0.8', $have, 'de' ) );
	same( 'pt', pick_language( 'pt-BR', $have, 'de' ) );
	same( 'de', pick_language( '', $have, 'de' ) );
	same( 'de', pick_language( 'zh-CN, *;q=0.1', $have, 'de' ) );
	same( 'de', pick_language( 'fr;q=0', $have, 'de' ) );
} );

test( 'Pages of a short domain: every language has every text', function () {
	$all  = require dirname( __DIR__ ) . '/languages/short-pages.php';
	$keys = array_keys( $all['en'] );
	same( 24, count( $all ) );
	foreach ( $all as $lang => $t ) {
		same( $keys, array_values( array_diff( array_keys( $t ), array( 'review' ) ) ), $lang ); // 'review' is optional.
		same( 1, substr_count( $t['about'], '%s' ), $lang );
		same( array(), array_keys( array_filter( $t, fn( $v ) => '' === trim( $v ) ) ), $lang );
	}
} );

test( 'Nextcloud link: the editor changes only title, short address, QR design and pause', function () {
	$old = array( 'id' => 7, 'title' => 'A', 'slug' => 'a', 'kind' => 'title', 'target' => 'https://cloud.example/s/x', 'ends_at' => 99, 'rules' => array(), 'status' => 'active', 'qr' => array(), 'meta' => array( 'nextcloud' => '3', 'hosts' => array() ) );
	$new = nextcloud_form_data( $old, array( 'title' => 'B', 'slug' => 'b', 'kind' => 'random', 'target' => 'https://evil.example/', 'ends_at' => 0, 'status' => 'paused', 'meta' => array(), 'rules' => array( array( 'x' ) ) ) );
	same( 'B', $new['title'] );
	same( 'b', $new['slug'] );
	same( 'custom', $new['kind'] );
	same( 'paused', $new['status'] );
	same( 'https://cloud.example/s/x', $new['target'] );
	same( 99, $new['ends_at'] );
	same( '3', $new['meta']['nextcloud'] );
	same( array(), $new['rules'] );
	same( 'title', nextcloud_form_data( $old, array( 'title' => 'B', 'slug' => 'a' ) )['kind'] );
	same( true, is_nextcloud_link( $old ) );
	same( false, is_nextcloud_link( array( 'meta' => array( 'nextcloud' => '' ) ) ) );
	same( false, is_nextcloud_link( null ) );
} );

test( 'Version numbers agree', function () {
	$main   = file_get_contents( dirname( __DIR__ ) . '/clean-short-links.php' );
	$readme = file_get_contents( dirname( __DIR__ ) . '/readme.txt' );
	preg_match( '/^ \* Version:\s*(\S+)/m', $main, $h );
	preg_match( "/define\( 'CLEAN_SHORT_LINKS_VERSION', '([^']+)'/", $main, $c );
	preg_match( '/^Stable tag:\s*(\S+)/m', $readme, $s );
	same( $h[1], $c[1], 'constant' );
	same( $h[1], $s[1], 'readme' );
} );

test( 'wallet field keys', function () {
	same( 'link', wallet_field_key( '' ) );
	same( 'place-home', wallet_field_key( 'home' ) );
} );

test( 'anew only for cards of the link', function () {
	$l = link( array( 'meta' => array( 'places' => array( array( 'key' => 'home', 'name' => 'Home' ) ) ) ) );
	same( true, wallet_anew_valid( $l, '' ) );
	same( true, wallet_anew_valid( $l, 'home' ) );
	same( false, wallet_anew_valid( $l, 'gone' ) );
	same( false, wallet_anew_valid( null, '' ) );
	$l['parent_id'] = 5;
	same( false, wallet_anew_valid( $l, '' ) );
} );

test( 'a wallet guest page view counts only for people, not the download', function () {
	same( true, wallet_view_counts( false, false ) );
	same( false, wallet_view_counts( true, false ) );
	same( false, wallet_view_counts( false, true ) );
	same( false, wallet_view_counts( true, true ) );
} );

test( 'a card is available to guests only while active, offered and not expired', function () {
	$now  = strtotime( '2026-11-23 12:00:00 UTC' );
	$card = array( 'status' => 'active', 'guest' => 1, 'data' => array() );
	same( true, wallet_card_available( $card, $now ) );
	same( true, wallet_card_available( array_merge( $card, array( 'guest' => true ) ), $now ) );
	same( false, wallet_card_available( array_merge( $card, array( 'guest' => 0 ) ), $now ) );
	same( false, wallet_card_available( array_merge( $card, array( 'status' => 'off' ) ), $now ) );
	same( false, wallet_card_available( array_merge( $card, array( 'status' => 'voided' ) ), $now ) );
	same( false, wallet_card_available( array_merge( $card, array( 'data' => array( 'expires' => '2026-11-22T12:00:00+00:00' ) ) ), $now ) );
	same( true, wallet_card_available( array_merge( $card, array( 'data' => array( 'expires' => '2026-11-24T12:00:00+00:00' ) ) ), $now ) );
	same( false, wallet_card_available( null, $now ) );
} );

test( 'wallet card first only for Apple QR scans that reach the target', function () {
	$link = array( 'id' => 12, 'slug' => 'fest', 'meta' => array( 'wallet_first' => 1 ) );
	$card = array( 'status' => 'active', 'guest' => 1, 'data' => array() );
	$ok   = array( 'status' => 302, 'url' => 'https://t.test/', 'state' => 'default', 'target' => 'https://t.test/' );
	same( true, wallet_first_decision( $link, '', SOURCE_QR, 'apple', $card, $ok ) );
	same( true, wallet_first_decision( $link, 'home', SOURCE_QR, 'apple', $card, $ok ), 'location' );
	same( true, wallet_first_decision( $link, '', SOURCE_QR, 'apple', $card, array_merge( $ok, array( 'state' => 'rule-1' ) ) ), 'rule' );
	same( true, wallet_first_decision( $link, '', SOURCE_QR, 'apple', $card, array_merge( $ok, array( 'status' => 301 ) ) ), '301' );
	same( false, wallet_first_decision( $link, '', SOURCE_QR, 'other', $card, $ok ), 'android' );
	same( false, wallet_first_decision( $link, '', SOURCE_QR, 'inapp', $card, $ok ), 'in-app' );
	foreach ( array( 'expired', 'not-started', 'used-up', 'no-rule', 'unreachable' ) as $state ) {
		same( false, wallet_first_decision( $link, '', SOURCE_QR, 'apple', $card, array_merge( $ok, array( 'state' => $state ) ) ), $state );
	}
	same( false, wallet_first_decision( $link, '', SOURCE_QR, 'apple', $card, array( 'status' => 410, 'state' => 'expired' ) ), 'dead end' );
	same( false, wallet_first_decision( array_merge( $link, array( 'meta' => array( 'wallet_first' => 0 ) ) ), '', SOURCE_QR, 'apple', $card, $ok ), 'option off' );
	same( false, wallet_first_decision( array_merge( $link, array( 'meta' => array() ) ), '', SOURCE_QR, 'apple', $card, $ok ), 'option missing' );
	same( false, wallet_first_decision( $link, '', SOURCE_QR, 'apple', array_merge( $card, array( 'status' => 'off' ) ), $ok ), 'card off' );
	same( false, wallet_first_decision( $link, '', SOURCE_QR, 'apple', array_merge( $card, array( 'guest' => 0 ) ), $ok ), 'not offered' );
	same( false, wallet_first_decision( $link, '', SOURCE_QR, 'apple', null, $ok ), 'no card' );
	same( false, wallet_first_decision( $link, '', SOURCE_LINK, 'apple', $card, $ok ), 'source link' );
	same( false, wallet_first_decision( $link, '', SOURCE_NFC, 'apple', $card, $ok ), 'nfc' );
	same( false, wallet_first_decision( array_merge( $link, array( 'parent_id' => 3 ) ), '', SOURCE_QR, 'apple', $card, $ok ), 'invitation' );
} );

test( 'wallet card first needs the continue link (Connect API 4), not a version', function () {
	same( false, wallet_continue_supported( null ) );
	same( false, wallet_continue_supported( 3 ) );
	same( true, wallet_continue_supported( 4 ) );
	same( true, wallet_continue_supported( 5 ) );
	same( null, wallet_connect_api(), 'constant not defined in tests' );
} );

test( 'wallet card first gate: option, QR source, no invitation, Connect ready with API 4', function () {
	$link = array( 'meta' => array( 'wallet_first' => 1 ) );
	same( true, wallet_first_possible( $link, SOURCE_QR, 4, true ) );
	same( false, wallet_first_possible( $link, SOURCE_QR, 3, true ), 'Connect 0.2.4 without continue link' );
	same( false, wallet_first_possible( $link, SOURCE_QR, null, true ), 'Connect inactive' );
	same( false, wallet_first_possible( $link, SOURCE_QR, 4, false ), 'wallet not ready' );
	same( false, wallet_first_possible( $link, SOURCE_NFC, 4, true ), 'not a QR scan' );
	same( false, wallet_first_possible( array( 'meta' => array() ), SOURCE_QR, 4, true ), 'option off' );
	same( false, wallet_first_possible( array_merge( $link, array( 'parent_id' => 2 ) ), SOURCE_QR, 4, true ), 'invitation' );
} );

test( 'empty field slots of Connect count as empty, automatic Next field appears', function () {
	$link = array( 'title' => 'Fest', 'slug' => 'fest', 'meta' => array(), 'rules' => array( array( 'source' => 'ical', 'label' => 'Konzert', 'from' => '2099-12-24 19:00', 'to' => '2099-12-24 21:00', 'days' => array(), 'time_from' => '', 'time_to' => '' ) ) );
	$urls = array( 'link' => 'https://e.test/s/fest' );
	$slots = array( 1 => array( 'label' => '', 'value' => '' ), 2 => array( 'label' => '', 'value' => '' ), 3 => array( 'label' => '', 'value' => '' ) );
	$auto  = wallet_live_data( array(), $link, '', $urls, 0 );
	same( 'Next', $auto['fields'][0]['label'] ?? null, 'automatic Next field exists' );
	$d     = wallet_live_data( array( 'fields' => $slots ), $link, '', $urls, 0 );
	same( $auto['fields'], $d['fields'], 'empty slots use the automatic fields' );
	$own = array( 1 => array( 'label' => 'Ort', 'value' => 'Halle' ), 2 => array( 'label' => '', 'value' => '' ) );
	same( $own, wallet_live_data( array( 'fields' => $own ), $link, '', $urls, 0 )['fields'], 'a filled slot is kept' );
	same( true, wallet_fields_empty( $slots ) );
	same( true, wallet_fields_empty( array() ) );
	same( false, wallet_fields_empty( $own ) );
} );

test( 'clean_meta keeps the stored next-event hash', function () {
	$h = str_repeat( 'a1', 16 );
	same( $h, clean_meta( array( 'wallet_next' => $h ) )['wallet_next'] );
	same( '', clean_meta( array( 'wallet_next' => 'nonsense' ) )['wallet_next'] );
	same( '', clean_meta( array() )['wallet_next'] );
} );

test( 'wallet platform', function () {
	same( 'apple', wallet_platform( 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1' ) );
	same( 'apple', wallet_platform( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/18.0 Safari/605.1.15' ) );
	same( 'other', wallet_platform( 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36' ) );
	same( 'other', wallet_platform( '' ) );
} );

test( 'wallet first is stored in the link meta', function () {
	same( 1, clean_meta( array( 'wallet_first' => '1' ) )['wallet_first'] );
	same( 0, clean_meta( array() )['wallet_first'] );
} );

test( 'offer switch maps to card status', function () {
	same( 'active', wallet_save_input( true, false ) );
	same( 'active', wallet_save_input( true, true ) );
	same( 'off', wallet_save_input( false, true ) );
	same( null, wallet_save_input( false, false ) );
} );

test( 'uninstall ends the cards of links and locations when Connect is active', function () {
	$GLOBALS['csl_ended']   = array();
	$GLOBALS['csl_cleared'] = array();
	$GLOBALS['wpdb'] = new class() {
		public $prefix = 'wp_';
		public function prepare( $q, ...$a ) { return $q; }
		public function get_results( $q ) {
			return array(
				(object) array( 'id' => 7, 'meta' => '{"places":[{"key":"home"},{"key":"market-1"}]}' ),
				(object) array( 'id' => 9, 'meta' => '' ),
			);
		}
		public function query( $q ) { return 1; }
	};
	define( 'WP_UNINSTALL_PLUGIN', 'clean-short-links/uninstall.php' );
	require dirname( __DIR__ ) . '/uninstall.php';
	same( array( 'csl|7', 'csl|7:home', 'csl|7:market-1', 'csl|9' ), $GLOBALS['csl_ended'] );
	same( true, in_array( 'clean_short_links_wallet_touch_all', $GLOBALS['csl_cleared'], true ) );
} );

test( 'buttons show only while the link leads to its own target', function () {
	same( true, leads_now( array( 'status' => 302, 'state' => 'default' ) ), 'active' );
	same( true, leads_now( array( 'status' => 302, 'state' => 'rule-2' ) ), 'rule' );
	same( false, leads_now( array( 'status' => 302, 'state' => 'expired' ) ), 'expired with fallback' );
	same( false, leads_now( array( 'status' => 302, 'state' => 'waiting' ) ), 'not started, fallback' );
	same( false, leads_now( array( 'status' => 404, 'state' => 'waiting' ) ), 'not started' );
	same( false, leads_now( array( 'status' => 410, 'state' => 'expired' ) ), 'expired' );
	same( false, leads_now( array( 'status' => 404, 'state' => 'paused' ) ), 'paused' );
} );

test( 'same page ignores scheme, www, query and trailing slash', function () {
	same( true, same_page( 'https://nattke.eu/2026/11/24/talk/', 'http://www.nattke.eu/2026/11/24/talk?x=1#a' ) );
	same( false, same_page( 'https://www.b-tu.de/owncloud/s/5JFY', 'https://nattke.eu/2026/11/24/talk/' ) );
	same( false, same_page( '', '' ) );
} );

test( 'first link of a rendered button', function () {
	same( 'https://nattke.eu/s/slides', first_href( '<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="https://nattke.eu/s/slides">Slides</a></div>' ) );
	same( '/s/a?x=1&y=2', first_href( "<div><a target='_blank' href='/s/a?x=1&amp;y=2'>A</a></div>" ) );
	same( '', first_href( '<div class="wp-block-button"><a class="wp-block-button__link">Kein Link</a></div>' ) );
	same( '', first_href( '<div data-href="x"><abbr>no</abbr></div>' ) );
} );

/* Permalinks of post types that are unknown where the short link is resolved (short domain). */
if ( ! class_exists( '\WP_Post' ) ) { eval( 'class WP_Post { public $ID = 0; public $post_type = "post"; public $post_status = "publish"; }' ); }
function post_type_exists( $type ) { return in_array( $type, $GLOBALS['csl_types'], true ); }
function get_permalink( $post ) { return post_type_exists( $post->post_type ) ? 'https://example.org/2013/09/20/folge-' . $post->ID . '/' : 'https://example.org/?p=' . $post->ID; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['csl_meta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['csl_meta'][ $id ][ $key ] = $value; ++$GLOBALS['csl_meta_writes']; return true; }

test( 'permalink is remembered and used where the post type is unknown', function () {
	$GLOBALS['csl_meta']        = array();
	$GLOBALS['csl_meta_writes'] = 0;
	$post            = new \WP_Post();
	$post->ID        = 5749;
	$post->post_type = 'podcast';

	$GLOBALS['csl_types'] = array( 'post', 'page' ); // Short domain: no podcast plugin.
	same( 'https://example.org/?p=5749', target_permalink( $post ), 'nothing remembered yet' );

	$GLOBALS['csl_types'] = array( 'post', 'page', 'podcast' ); // The link's own site.
	same( 'https://example.org/2013/09/20/folge-5749/', target_permalink( $post ), 'own site' );
	same( 1, $GLOBALS['csl_meta_writes'], 'remembered once' );
	target_permalink( $post );
	same( 1, $GLOBALS['csl_meta_writes'], 'not written again while unchanged' );

	$GLOBALS['csl_types'] = array( 'post', 'page' );
	same( 'https://example.org/2013/09/20/folge-5749/', target_permalink( $post ), 'short domain uses the remembered permalink' );
} );

echo "\nHanding over a short address, temporary changes\n";

test( 'takeover plan per kind of address', function () {
	$now = local( '2026-12-17 12:00' )->getTimestamp();
	$a   = link( array( 'id' => 7, 'parent_id' => 0, 'max_clicks' => 0, 'clicks' => 0 ) );
	$p   = takeover_plan( 'main', $a, 9, $now );
	same( array( true, 'new_slug', true ), array( $p['allowed'], $p['effect'], $p['temporary'] ), 'main address of a working link' );
	$p = takeover_plan( 'qr', $a, 9, $now );
	same( array( true, 'drop_qr', false ), array( $p['allowed'], $p['effect'], $p['temporary'] ), 'QR address' );
	foreach ( array( 'alias', 'channel', 'place' ) as $k ) {
		$p = takeover_plan( $k, $a, 0, $now );
		same( array( true, 'drop', false ), array( $p['allowed'], $p['effect'], $p['temporary'] ), $k );
	}
	$p = takeover_plan( 'retired', $a, 9, $now );
	same( array( true, 'release', false ), array( $p['allowed'], $p['effect'], $p['temporary'] ), 'retired address of a link' );
	$p = takeover_plan( 'retired', null, 9, $now );
	same( array( true, 'release', false ), array( $p['allowed'], $p['effect'], $p['temporary'] ), 'retired address of a deleted link' );
	$p = takeover_plan( 'retired', $a, 7, $now );
	same( true, $p['allowed'], 'a link takes back its own retired address' );
} );

test( 'a lent address skips an unreachable target like the link itself', function () {
	$check = array( 'items' => array(
		array( 'target' => 'https://example.org/b', 'status' => 'broken', 'role' => 'target' ),
		array( 'target' => 'post:4', 'status' => 'ok', 'role' => 'fallback' ),
		array( 'target' => 'post:5', 'status' => 'broken', 'role' => 'fallback' ),
	) );
	$b = array( 'target' => 'https://example.org/b', 'fallback' => '', 'check' => $check );
	same( '', checked_target( $b, 'https://example.org/b', true ), 'unreachable, no fallback: nowhere' );
	same( 'https://example.org/b', checked_target( $b, 'https://example.org/b', false ), 'the site does not skip unreachable targets' );
	same( 'post:4', checked_target( array( 'fallback' => 'post:4' ) + $b, 'https://example.org/b', true ), 'its fallback' );
	same( '', checked_target( array( 'fallback' => 'post:5' ) + $b, 'https://example.org/b', true ), 'a fallback that is unreachable too' );
	same( 'post:7', checked_target( $b, 'post:7', true ), 'a reachable target' );
} );

test( 'takeover refused for invitations and the link itself', function () {
	$now = time();
	same( false, takeover_plan( 'main', link( array( 'id' => 3, 'parent_id' => 2 ) ), 9, $now )['allowed'], 'invitation' );
	same( false, takeover_plan( 'main', link( array( 'id' => 3, 'parent_id' => 0 ) ), 3, $now )['allowed'], 'own address' );
	same( true, '' !== takeover_plan( 'main', link( array( 'id' => 3, 'parent_id' => 2 ) ), 9, $now )['reason'], 'with a reason' );
	same( false, takeover_plan( 'alias', link( array( 'id' => 3, 'parent_id' => 0, 'meta' => array( 'nextcloud' => 'abc' ) ) ), 9, $now )['allowed'], 'Nextcloud share' );
} );

test( 'for a while only when a rule of the holder takes effect', function () {
	$now = local( '2026-12-17 12:00' )->getTimestamp();
	$t   = fn( $over ) => takeover_plan( 'main', link( array_merge( array( 'id' => 7, 'parent_id' => 0 ), $over ) ), 9, $now )['temporary'];
	same( false, $t( array( 'status' => 'paused' ) ), 'paused' );
	same( false, $t( array( 'ends_at' => $now - 60 ) ), 'expired' );
	same( false, $t( array( 'starts_at' => $now + 60 ) ), 'starts later' );
	same( false, $t( array( 'max_clicks' => 5, 'clicks' => 5 ) ), 'limit reached' );
	same( true, $t( array( 'ends_at' => $now + 60 ) ), 'ends later' );
	same( 'expired', takeover_holder_state( link( array( 'ends_at' => $now ) ), $now ) );
} );

test( 'temporary rule: built, cleaned, first and only one', function () {
	same( null, temp_rule( '', '2026-12-24 18:00' ), 'no target' );
	same( null, temp_rule( 'post:5', 'soon' ), 'no time' );
	$r = temp_rule( 'post:5', '2026-12-24T18:00', 'Christmas' );
	same( array( 'temp', '2026-12-24 18:00', '', 'post:5' ), array( $r['source'], $r['to'], $r['from'], $r['target'] ) );
	same( 'temp', clean_rules( array( $r ) )[0]['source'] ?? '', 'kept by clean_rules' );
	same( false, isset( clean_rules( array( array( 'target' => 'post:5', 'source' => 'evil' ) ) )[0]['source'] ), 'unknown sources dropped' );
	$own   = array( 'label' => 'Weekend', 'from' => '', 'to' => '', 'days' => array( 6, 7 ), 'time_from' => '', 'time_to' => '', 'target' => 'post:4' );
	$rules = with_temp_rule( array( $own ), $r );
	same( array( 'post:5', 'post:4' ), array_column( $rules, 'target' ), 'temporary first' );
	$rules = with_temp_rule( $rules, temp_rule( 'link:3', '2026-12-31 00:00' ) );
	same( array( 'link:3', 'post:4' ), array_column( $rules, 'target' ), 'replaces the earlier one' );
	same( array( 'post:4' ), array_column( without_temp_rules( $rules ), 'target' ), 'ended by hand' );
} );

test( 'temporary rule leads there until its end, then back', function () {
	$l = link( array( 'rules' => array( temp_rule( 'https://example.com/advent', '2026-12-24 18:00' ) ) ) );
	same( 'https://example.com/advent', go( $l, '2026-12-24 17:59' )['url'], 'before the end' );
	same( 'https://example.com/hello/', go( $l, '2026-12-24 18:00' )['url'], 'from the end on' );
	$now = local( '2026-12-24 18:00' );
	same( null, running_temp_rule( $l, $now ), 'not running any more' );
	same( 'https://example.com/advent', running_temp_rule( $l, local( '2026-12-20 09:00' ) )['target'], 'running' );
	same( array(), without_temp_rules( $l['rules'], $now ), 'removed once over' );
	same( 1, count( without_temp_rules( $l['rules'], local( '2026-12-20 09:00' ) ) ), 'kept while running' );
} );

test( 'calendar sync keeps a temporary change', function () {
	$l = link( array( 'rules' => array( temp_rule( 'post:5', '2026-12-24 18:00' ), array( 'target' => 'post:4', 'source' => 'ical' ) ) ) );
	$m = merge_calendar_rules( $l, array( array( 'target' => 'post:1', 'source' => 'ical' ) ) );
	same( array( 'post:5', 'post:1' ), array_column( $m, 'target' ) );
} );

test( 'linking with a post later keeps everything but the target', function () {
	$old = array(
		'id' => 4, 'title' => 'Poster', 'target' => 'https://example.org/?p=12', 'slug' => 'poster', 'qr_slug' => 'pq',
		'kind' => 'custom', 'root' => 1, 'start_mode' => '', 'starts_at' => null, 'ends_at' => 1900000000,
		'fallback' => '', 'rules' => array(), 'qr' => array( 'fg' => '#123456' ), 'status' => 'active',
		'max_clicks' => 0, 'meta' => clean_meta( array( 'utm' => 1 ) ),
	);
	$d = retarget_data( $old, 'post:12' );
	same( array( 'post:12', 'poster', 'pq', 1900000000, '#123456', 1 ), array( $d['target'], $d['slug'], $d['qr_slug'], $d['ends_at'], $d['qr']['fg'], $d['meta']['utm'] ) );
	$old['start_mode'] = 'publish';
	$old['target']     = 'post:3';
	same( 'publish', retarget_data( $old, 'post:12' )['start_mode'], 'start with publication stays for content' );
	same( '', retarget_data( $old, 'https://example.com/' )['start_mode'], 'but not for a URL' );
} );

test( 'addresses on the own site', function () {
	same( true, on_own_site( 'https://www.example.org/2020/hello/', 'https://example.org/' ) );
	same( true, on_own_site( 'http://example.org/?p=12', 'https://example.org/' ) );
	same( false, on_own_site( 'https://example.com/hello/', 'https://example.org/' ) );
	same( false, on_own_site( 'post:12', 'https://example.org/' ) );
	same( 'Expired', state_label( 'expired' ) );
} );

test( 'visitors who prefer English go to the English version', function () {
	same( 'en', visitor_language( '/abc', 'en-US,en;q=0.9,de;q=0.5', array( 'de', 'en' ), 'de' ), 'browser English' );
	same( 'de', visitor_language( '/abc', 'de-DE,de;q=0.9,en;q=0.5', array( 'de', 'en' ), 'de' ), 'browser German' );
	same( 'de', visitor_language( '/abc', '', array( 'de', 'en' ), 'de' ), 'no header (search engines)' );
	same( 'de', visitor_language( '/abc', 'fr-FR', array( 'de', 'en' ), 'de' ), 'other language: main language' );
	same( 'en', visitor_language( '/en/abc', 'de-DE', array( 'de', 'en' ), 'de' ), 'prefix in the short address wins' );
	same( 'de', visitor_language( '/es/abc', 'de-DE', array( 'de', 'en' ), 'de' ), 'unknown prefix is ignored' );
	same( array( 'en', '/' ), path_language( '/en/', array( 'de', 'en' ) ), 'English home' );
	same( array( 'en', '/' ), path_language( '/en', array( 'de', 'en' ) ), 'English home without slash' );
	same( array( 'en', '/xyz' ), path_language( '/en/xyz', array( 'de', 'en' ) ), 'unknown link in English' );
	same( array( '', '/end' ), path_language( '/end', array( 'de', 'en' ) ), 'a link starting with en is no prefix' );
	same( 'https://ex.org/en/2020/01/01/hello/', add_language_prefix( 'https://ex.org/2020/01/01/hello/', 'https://ex.org', 'en' ) );
	same( 'https://ex.org/en/', add_language_prefix( 'https://ex.org', 'https://ex.org/', 'en' ), 'home' );
	same( 'https://ex.org/en/hello/?a=1', add_language_prefix( 'https://ex.org/hello/?a=1', 'https://ex.org', 'en' ), 'query kept' );
	same( 'https://ex.org/en/hello/', add_language_prefix( 'https://ex.org/en/hello/', 'https://ex.org', 'en' ), 'no double prefix' );
	same( 'https://other.org/hello/', add_language_prefix( 'https://other.org/hello/', 'https://ex.org', 'en' ), 'other site unchanged' );
} );

test( 'a click limit withholds the target from uncounted requests', function () {
	$limited = array( 'max_clicks' => 1 );
	$open    = array( 'max_clicks' => 0 );
	$browser = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';
	same( true, withhold_target( $limited, 'HEAD', $browser ), 'HEAD' );
	same( true, withhold_target( $limited, 'GET', 'curl/8.4.0' ), 'curl' );
	same( true, withhold_target( $limited, 'GET', '' ), 'no user agent' );
	same( true, withhold_target( $limited, 'GET', 'WhatsApp/2.23', '' ), 'preview robot' );
	same( true, withhold_target( $limited, 'GET', $browser, 'prefetch' ), 'prefetch' );
	same( false, withhold_target( $limited, 'GET', $browser ), 'a browser gets it (and uses it up)' );
	same( false, withhold_target( $open, 'HEAD', 'curl/8.4.0' ), 'no limit: unchanged' );
	same( true, uncounted_request( 'POST', $browser ) );
	same( false, uncounted_request( '', $browser ), 'empty method counts as GET' );
} );

test( 'editors cannot add outside addresses to links on further domains', function () {
	$old = array( 'target' => 'post:1', 'fallback' => '', 'rules' => array(), 'meta' => array( 'variants' => array() ) );
	same( array(), added_external_targets( $old, $old ), 'unchanged' );
	same( array(), added_external_targets( array( 'target' => 'link:5', 'rules' => array( array( 'target' => 'home' ) ) ) + $old, $old ), 'internal targets' );
	same( array( 'https://evil.example/' ), added_external_targets( array( 'target' => 'https://evil.example/' ) + $old, $old ), 'new main target' );
	same( array( 'https://evil.example/' ), added_external_targets( array( 'rules' => array( array( 'target' => 'https://evil.example/' ) ) ) + $old, $old ), 'new rule target' );
	$ext = array( 'target' => 'https://a.example/', 'fallback' => '', 'rules' => array(), 'meta' => array() );
	same( array(), added_external_targets( array( 'title' => 'x' ) + $ext, $ext ), 'an existing outside target may stay' );
	same( array( 'https://b.example/' ), added_external_targets( array( 'target' => 'https://b.example/' ) + $ext, $ext ), 'but not be replaced' );
	same( array( 'https://b.example/' ), added_external_targets( array( 'target' => 'https://b.example/', 'rules' => array(), 'fallback' => '' ), null ), 'new link' );
} );

test( 'a short link request from the app is checked', function () {
	same( array( 'url' => 'https://ex.org/a?b=1', 'slug' => 'mein-link', 'title' => 'Titel' ), app_link_request( array( 'url' => ' https://ex.org/a?b=1 ', 'slug' => 'Mein-Link', 'title' => "<b>Titel</b>\n" ) ) );
	same( '', app_link_request( array( 'url' => 'https://ex.org/' ) )['slug'], 'no wish' );
	foreach ( array( '', 'post:12', 'link:3', 'home', 'javascript:alert(1)', 'ftp://ex.org/', 'https://', 'https://ex.org/' . str_repeat( 'a', 2000 ), array( 'x' ) ) as $bad ) {
		same( 'url', app_link_request( array( 'url' => $bad ) ) );
	}
	same( 'slug', app_link_request( array( 'url' => 'https://ex.org/', 'slug' => '///' ) ) );
	same( 'slug', app_link_request( array( 'url' => 'https://ex.org/', 'slug' => str_repeat( 'a', 201 ) ) ) );
} );

$fail = $GLOBALS['fail'];
echo "\n" . $GLOBALS['pass'] . ' passed, ' . count( $fail ) . " failed\n";
exit( $fail ? 1 : 0 );
