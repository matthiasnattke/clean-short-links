<?php
/**
 * Wallet cards for short links (with Clean Mobile Connect): card references, the
 * decision what the wallet address of a link shows (pure), and the answer to /w/ requests.
 *
 * @package CleanShortLinks
 */

namespace CleanShortLinks;

defined( 'ABSPATH' ) || exit;

/** The owner name under which this plugin registers cards with Clean Mobile Connect. */
const WALLET_OWNER = 'csl';

/**
 * The card reference of a link or one of its locations.
 *
 * @param int    $link_id Link ID.
 * @param string $place   Location key, '' for the link itself.
 * @return string E.g. "12" or "12:home".
 */
function wallet_ref( $link_id, $place = '' ) {
	return (string) (int) $link_id . ( '' !== $place ? ':' . $place : '' );
}

/**
 * Reads a card reference.
 *
 * @param string $ref Reference.
 * @return array{link_id:int,place:string}|null
 */
function parse_wallet_ref( $ref ) {
	if ( ! preg_match( '/^([1-9][0-9]*)(?::([a-z0-9]+(?:-[a-z0-9]+)*))?\z/', (string) $ref, $m ) ) {
		return null;
	}
	return array(
		'link_id' => (int) $m[1],
		'place'   => $m[2] ?? '',
	);
}

/**
 * All card references of a link: its own plus one per location.
 *
 * @param array $link Link.
 * @return string[]
 */
function wallet_refs_of( array $link ) {
	$id   = (int) ( $link['id'] ?? 0 );
	$refs = array( wallet_ref( $id ) );
	foreach ( (array) ( $link['meta']['places'] ?? array() ) as $pl ) {
		if ( ! empty( $pl['key'] ) ) {
			$refs[] = wallet_ref( $id, $pl['key'] );
		}
	}
	return $refs;
}

/**
 * What a wallet address points at.
 *
 * @param array|null $found Result of find_slug(): array( link|null, kind ).
 * @param string     $slug  The requested short address.
 * @return array{link:array|null,place:string,status:int}|null Null: no cards (invitations). Status 404 means the address is unknown: the caller follows the unknown short address path; 410 means retired.
 */
function wallet_target( $found, $slug ) {
	if ( ! $found ) {
		return array(
			'link'   => null,
			'place'  => '',
			'status' => 404,
		);
	}
	list( $link, $kind ) = $found;
	if ( ! $link || 'retired' === $kind ) {
		return array(
			'link'   => null,
			'place'  => '',
			'status' => 410,
		);
	}
	if ( ! empty( $link['parent_id'] ) ) {
		return null;
	}
	$place = '';
	if ( 'place' === $kind ) {
		// The location whose address this is – also when a long slug was truncated.
		foreach ( (array) ( $link['meta']['places'] ?? array() ) as $pl ) {
			if ( place_slug( (string) ( $link['slug'] ?? '' ), (string) $pl['key'] ) === $slug ) {
				$place = (string) $pl['key'];
				break;
			}
		}
		$prefix = (string) ( $link['slug'] ?? '' ) . '-';
		if ( '' === $place && 0 === strpos( $slug, $prefix ) ) {
			$place = substr( $slug, strlen( $prefix ) );
		}
	}
	return array(
		'link'   => $link,
		'place'  => $place,
		'status' => 200,
	);
}

/**
 * What the wallet address shows: the card page, or a dead end like the short link itself.
 *
 * @param bool $has_card                Is there a card for this reference?
 * @param int  $resolve_status          Status the link would answer (302 when it works).
 * @param bool $broken_without_fallback Is the target broken and without a fallback?
 * @return string no_card, dead or page.
 */
function wallet_decision( $has_card, $resolve_status, $broken_without_fallback ) {
	if ( ! $has_card ) {
		return 'no_card';
	}
	if ( $resolve_status >= 400 || $broken_without_fallback ) {
		return 'dead';
	}
	return 'page';
}

/**
 * Does the link lead only to its fallback right now (not started, expired, used up, no
 * rule fits)? Then the wallet address takes that way too and shows no card.
 *
 * @param array $result Result of resolve().
 * @return bool
 */
function wallet_fallback_only( array $result ) {
	$state = (string) ( $result['state'] ?? '' );
	return 302 === (int) ( $result['status'] ?? 0 ) && 'default' !== $state && 0 !== strpos( $state, 'rule-' );
}

/**
 * What /s/ would do with a link that resolves to a target, once the link check is applied:
 * a broken target goes to the link's own fallback if that works, otherwise nowhere.
 *
 * @param array       $result          Result of resolve() with status 302.
 * @param bool        $skip_broken     Does the site skip broken targets?
 * @param bool        $target_broken   Is result['target'] broken?
 * @param string      $fallback        The link's fallback.
 * @param bool        $fallback_broken Is the fallback broken?
 * @param string|null $fallback_url    The fallback as an address (null: none).
 * @return array|null The result to follow (state 'unreachable' when replaced); null: dead end (503/410).
 */
function wallet_apply_broken( array $result, $skip_broken, $target_broken, $fallback, $fallback_broken, $fallback_url ) {
	if ( ! $skip_broken || ! $target_broken ) {
		return $result;
	}
	if ( '' === $fallback || $fallback === ( $result['target'] ?? '' ) || $fallback_broken || ! $fallback_url ) {
		return null;
	}
	return array(
		'status' => 302,
		'url'    => $fallback_url,
		'state'  => 'unreachable',
		'target' => $fallback,
	);
}

/**
 * Scheme and host of the request, for addresses on the host the visitor asked for.
 *
 * @param string $host     The Host header.
 * @param bool   $ssl      Is the request over HTTPS?
 * @param string $fallback Origin used when the header is not a plain host (with optional port) or not an allowed one.
 * @param string[] $allowed Hosts that are the site's own: home host, alias hosts, hosts of the link.
 * @return string E.g. "https://example.com".
 */
function wallet_origin( $host, $ssl, $fallback, array $allowed = array() ) {
	$host = strtolower( (string) $host );
	if ( ! preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:[0-9]{1,5})?\z/', $host ) ) {
		return $fallback;
	}
	$bare = preg_replace( '/:[0-9]{1,5}\z/', '', $host );
	$ok   = array_map(
		static function ( $h ) {
			return preg_replace( '/:[0-9]{1,5}\z/', '', strtolower( (string) $h ) );
		},
		$allowed
	);
	if ( ! in_array( $bare, $ok, true ) ) {
		return $fallback;
	}
	return ( $ssl ? 'https' : 'http' ) . '://' . $host;
}

/**
 * The addresses the guest page needs, on the requested host.
 *
 * @param string $origin      Scheme and host (wallet_origin()).
 * @param string $path        Request path: …/<wallet prefix>/<slug>.
 * @param string $slug        The normalized short address.
 * @param string $link_prefix Link prefix of the short address, '' where short links have none.
 * @return array{page:string,pass:string,back:string} The /w/ address, its ?pkpass download and the short address.
 */
function wallet_urls( $origin, $path, $slug, $link_prefix ) {
	$parts  = array_values( array_filter( explode( '/', strtolower( rawurldecode( (string) $path ) ) ), 'strlen' ) );
	$wallet = $parts[ count( $parts ) - 2 ] ?? 'w';
	$base   = $origin . '/' . implode( '/', array_slice( $parts, 0, max( 0, count( $parts ) - 2 ) ) );
	$base   = rtrim( $base, '/' ) . '/';
	$page   = $base . $wallet . '/' . $slug;
	return array(
		'page' => $page,
		'pass' => $page . '?pkpass',
		'back' => $base . ( '' !== $link_prefix ? $link_prefix . '/' : '' ) . $slug,
	);
}

/**
 * Does a view of the wallet address count as a Wallet visit? Only the guest page for a
 * person: not the .pkpass download, not robots or link previews.
 *
 * @param bool $pkpass The request asks for the .pkpass download.
 * @param bool $bot    The visitor is not counted (robot, preview, prefetch, editor).
 * @return bool
 */
function wallet_view_counts( bool $pkpass, bool $bot ): bool {
	return ! $pkpass && ! $bot;
}

/**
 * Is a card offered to guests right now: active, guest switch on, not expired?
 *
 * @param array|null $card Card from Clean Mobile Connect.
 * @param int        $now  Unix time.
 * @return bool
 */
function wallet_card_available( ?array $card, int $now ): bool {
	if ( ! $card || 'active' !== ( $card['status'] ?? '' ) || empty( $card['guest'] ) ) {
		return false;
	}
	$expires = (string) ( $card['data']['expires'] ?? '' );
	if ( '' !== $expires ) {
		$ts = strtotime( $expires );
		if ( false !== $ts && $ts <= $now ) {
			return false;
		}
	}
	return true;
}

/**
 * Answers a wallet address (/w/<slug>): the guest page of the card, its .pkpass download
 * (?pkpass), or the link's own dead end. A view of the guest page by a person counts as
 * Wallet (statistics only); it never claims a click.
 *
 * @param array  $found Result of find_slug() (or of a route): array( link|null, kind ).
 * @param string $slug  The requested short address.
 * @param bool   $fast  On the fast way: a dead end without a default target is left to the normal way.
 * @param string|null $request_prefix Link prefix of the site that parsed the request (a route answers on another site's host); null: this site's.
 * @return int 0 when answered (never returns then), otherwise the dead-end status, -1 on the fast way.
 */
function handle_wallet( array $found, string $slug, bool $fast, ?string $request_prefix = null ): int {
	$target = wallet_target( $found, $slug );
	if ( null === $target || 200 !== $target['status'] ) {
		// Invitations have no cards; retired addresses are gone.
		$status = null === $target ? 404 : $target['status'];
		return (int) dead_end( $status, null, SOURCE_WALLET_ADD, $fast );
	}
	$link = $target['link'];
	$card = wallet_enabled() && function_exists( 'clean_mobile_connect_wallet_card' )
		? \clean_mobile_connect_wallet_card( WALLET_OWNER, wallet_ref( $link['id'], $target['place'] ) )
		: null;
	if ( ! $card ) {
		return (int) dead_end( 404, null, SOURCE_WALLET_ADD, $fast );
	}

	$result = resolve(
		$link,
		new \DateTimeImmutable( 'now', wp_timezone() ),
		__NAMESPACE__ . '\\target_url',
		__NAMESPACE__ . '\\target_published'
	);
	$status = (int) $result['status'];
	$broken = false;
	if ( 302 === $status ) {
		// As in handle(): a broken target goes to the link's own fallback, otherwise 503 or 410.
		$skip     = ! empty( site_settings()['skip_broken'] );
		$fallback = (string) ( $link['fallback'] ?? '' );
		$tbroken  = $skip && target_broken( $link, $result['target'] );
		$fbroken  = $tbroken && '' !== $fallback && $fallback !== $result['target'] && target_broken( $link, $fallback );
		$applied  = wallet_apply_broken( $result, $skip, $tbroken, $fallback, $fbroken, $tbroken && '' !== $fallback ? target_url( $fallback ) : null );
		if ( null === $applied ) {
			$broken = true;
			$status = 'gone' === unreachable( $link, time(), site_settings()['gone_days'] ) ? 410 : 503;
		} else {
			$result = $applied;
		}
	}
	if ( ! $broken && 302 === $status && wallet_fallback_only( $result ) ) {
		// The link's own way to its fallback page, as from /s/ (not counted, no card).
		go_to( final_url( $result['url'], $link, SOURCE_WALLET_ADD ), $link, SOURCE_WALLET_ADD, false, '', 302, true );
	}

	$decision = wallet_decision( true, $status, $broken );
	if ( 'page' !== $decision ) {
		return (int) dead_end( $status, $link, SOURCE_WALLET_ADD, $fast );
	}

	$alias = defined( 'CLEAN_SHORT_LINKS_ALIAS' ) && current_host() === CLEAN_SHORT_LINKS_ALIAS;
	$home  = wp_parse_url( home_url( '/' ) );
	$host  = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
	$own   = array_merge( array( (string) ( $home['host'] ?? '' ) ), alias_hosts(), array_keys( short_urls( $link )['hosts'] ) );
	if ( defined( 'CLEAN_SHORT_LINKS_ALIAS' ) ) {
		$own[] = CLEAN_SHORT_LINKS_ALIAS;
	}
	$urls = wallet_urls(
		wallet_origin( $host, is_ssl(), ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ), $own ),
		request_path(),
		$slug,
		$alias ? '' : ( null !== $request_prefix ? $request_prefix : prefixes()[0] )
	);
	$pkpass = isset( $_GET['pkpass'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only asks for the card download.
	if ( $pkpass ) {
		\clean_mobile_connect_wallet_send_pass( $card );
	} else {
		// A scan of the guest code counts as Wallet – statistics only, no click limit is used up.
		$visit = visit_data( SOURCE_WALLET );
		if ( wallet_card_available( $card, time() ) && wallet_view_counts( $pkpass, null === $visit ) ) {
			record_click( $link['id'], SOURCE_WALLET, $visit['device'], '' !== $target['place'] ? '@p:' . $target['place'] : '' );
		}
		\clean_mobile_connect_wallet_guest_page(
			$card,
			array(
				'pass_url' => $urls['pass'],
				'page_url' => $urls['page'],
				'back_url' => $urls['back'],
			)
		);
	}
	exit;
}

/**
 * API level of Clean Mobile Connect, null when it is not active.
 *
 * @return int|null
 */
function wallet_connect_api(): ?int {
	return defined( 'CLEAN_MOBILE_CONNECT_API' ) ? (int) CLEAN_MOBILE_CONNECT_API : null;
}

/**
 * Does Clean Mobile Connect offer the continue link on the guest page? It does from API 4
 * on (a feature check: the version number alone cannot tell, 0.2.4 lacks it).
 *
 * @param int|null $api Connect's API level, null when Connect is not active.
 * @return bool
 */
function wallet_continue_supported( ?int $api ): bool {
	return null !== $api && $api >= 4;
}

/**
 * May the Apple Wallet-first path run at all? Pure part of maybe_wallet_first().
 *
 * @param array    $link   Link.
 * @param int      $source Source of the visit.
 * @param int|null $api    Connect's API level.
 * @param bool     $ready  Wallet enabled and Connect's functions present.
 * @return bool
 */
function wallet_first_possible( array $link, int $source, ?int $api, bool $ready ): bool {
	if ( empty( $link['meta']['wallet_first'] ) || SOURCE_QR !== $source || ! empty( $link['parent_id'] ) ) {
		return false;
	}
	return $ready && wallet_continue_supported( $api );
}

/**
 * Do the stored card fields hold nothing? Connect stores empty slots (label and value empty).
 *
 * @param mixed $fields Stored fields.
 * @return bool
 */
function wallet_fields_empty( $fields ): bool {
	if ( ! is_array( $fields ) ) {
		return true;
	}
	foreach ( $fields as $row ) {
		if ( is_array( $row ) && ( '' !== trim( (string) ( $row['label'] ?? '' ) ) || '' !== trim( (string) ( $row['value'] ?? '' ) ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The platform as the guest page sees it: Connect's own check when available.
 *
 * @param string $ua User agent.
 * @return string apple, inapp (Apple device in another app's browser) or other.
 */
function wallet_platform( string $ua ): string {
	if ( function_exists( 'CleanMobileConnect\\guest_platform' ) ) {
		return (string) \CleanMobileConnect\guest_platform( $ua );
	}
	return 1 === preg_match( '/iPhone|iPad|iPod|Macintosh/', $ua ) ? 'apple' : 'other';
}

/**
 * Does a QR scan get the Wallet card page first ("Wallet card first on Apple devices")?
 * Only when the option is on, the scan comes from an iPhone, iPad or Mac, the card is
 * offered and active, and the link leads to its target right now – never on the way to a
 * fallback, to an unreachable target's replacement or to a dead end.
 *
 * @param array      $link     Link.
 * @param string     $place    Location key, '' for the link itself.
 * @param int        $source   Source of the visit.
 * @param string     $platform wallet_platform().
 * @param array|null $card     The card of the link or location.
 * @param array      $resolved Result of resolve() after the link check.
 * @return bool
 */
function wallet_first_decision( array $link, string $place, int $source, string $platform, ?array $card, array $resolved ): bool {
	unset( $place ); // The card passed in is already the one of the location.
	if ( empty( $link['meta']['wallet_first'] ) || ! empty( $link['parent_id'] ) || SOURCE_QR !== $source || 'apple' !== $platform ) {
		return false;
	}
	if ( ! wallet_card_available( $card, time() ) ) {
		return false;
	}
	$state = (string) ( $resolved['state'] ?? '' );
	return in_array( (int) ( $resolved['status'] ?? 0 ), array( 301, 302, 307 ), true )
		&& ( 'default' === $state || 0 === strpos( $state, 'rule-' ) );
}

/**
 * Answers a QR scan with the Wallet card page instead of the redirect when the link wants
 * that (see wallet_first_decision()). The visit is counted as a normal QR visit before the
 * page is sent (a click limit was claimed already); "Continue" goes straight to the target.
 * Returns when the redirect should happen as usual; never returns otherwise.
 *
 * @param array  $link    Link.
 * @param string $kind    Kind of the requested address (find_slug()).
 * @param string $slug    The requested short address.
 * @param int    $source  Source of the visit.
 * @param string $channel Channel key of the visit.
 * @param array  $result  Result of resolve() after the link check.
 * @param string $url     The final target address (final_url()).
 * @param bool   $count   Count the visit (as go_to() would).
 */
function maybe_wallet_first( array $link, string $kind, string $slug, int $source, string $channel, array $result, string $url, bool $count ): void {
	$ready = wallet_enabled() && function_exists( 'clean_mobile_connect_wallet_card' ) && function_exists( 'clean_mobile_connect_wallet_guest_page' );
	if ( ! wallet_first_possible( $link, $source, wallet_connect_api(), $ready ) ) {
		return;
	}
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( is_bot( $ua ) || is_preview_bot( $ua ) ) {
		return; // Robots and link previews follow the redirect.
	}
	$place = '';
	if ( 'place' === $kind ) {
		$target = wallet_target( array( $link, $kind ), $slug );
		$place  = $target ? (string) $target['place'] : '';
	}
	$card = \clean_mobile_connect_wallet_card( WALLET_OWNER, wallet_ref( $link['id'], $place ) );
	if ( ! wallet_first_decision( $link, $place, $source, wallet_platform( $ua ), $card, $result ) ) {
		return;
	}
	$urls   = short_urls( $link );
	$wallet = '' !== $place ? (string) ( $urls['places'][ $place ]['wallet'] ?? '' ) : (string) ( $urls['wallet'] ?? '' );
	$back   = '' !== $place ? (string) ( $urls['places'][ $place ]['link'] ?? '' ) : (string) ( $urls['link'] ?? '' );
	if ( '' === $wallet ) {
		return;
	}
	// Counted exactly like the redirect would count it, but before the page is sent.
	finish_and_count( $count, $link, $source, $channel, false );
	\clean_mobile_connect_wallet_guest_page(
		$card,
		array(
			'pass_url'       => $wallet . '?pkpass',
			'page_url'       => $wallet,
			'back_url'       => $back,
			'continue_url'   => $url,
			'continue_label' => '' !== (string) ( $link['title'] ?? '' ) ? (string) $link['title'] : (string) ( $link['slug'] ?? '' ),
			// The card's English title, if one was typed (Clean Mobile Connect API 5).
			'continue_label_en' => wallet_card_title_en( $card ),
		)
	);
	exit;
}

/**
 * English title typed into a card, '' when there is none.
 *
 * @param array|null $card Card of Clean Mobile Connect.
 * @return string
 */
function wallet_card_title_en( ?array $card ): string {
	$title = $card['data']['en']['title'] ?? '';
	return is_string( $title ) ? trim( $title ) : '';
}

/**
 * Answers a found short address: wallet addresses go to handle_wallet(), all others to handle().
 *
 * @param array  $found  Result of find_slug() (or of a route).
 * @param int    $source Source.
 * @param string $slug   The requested short address.
 * @param bool   $fast   On the fast way.
 * @param string|null $request_prefix Link prefix of the site that parsed the request (routes), null: this site's.
 * @return int See handle().
 */
function handle_found( array $found, $source, $slug, $fast = false, ?string $request_prefix = null ) {
	if ( SOURCE_WALLET_ADD === $source ) {
		return handle_wallet( $found, $slug, $fast, $request_prefix );
	}
	return handle( $found, $source, $slug, $fast );
}

/**
 * What a link already knows that fits on a card, in the data keys of Clean Mobile Connect.
 * Pure: what is not in the link (featured image, next event, location names) comes in $ctx.
 *
 * @param array  $link  Link.
 * @param string $place Location key, '' for the link itself.
 * @param array  $ctx   image (featured image of the target), tz (DateTimeZone), places (key => name),
 *                      next (title, when, when_en: the next calendar event, formatted in the site's and in English).
 * @return array Only keys that have a value.
 */
function wallet_auto_data( array $link, string $place, array $ctx ): array {
	$meta   = (array) ( $link['meta'] ?? array() );
	$social = (array) ( $meta['social'] ?? array() );
	$out    = array();
	$title  = '' !== (string) ( $link['title'] ?? '' ) ? (string) $link['title'] : (string) ( $link['slug'] ?? '' );
	if ( '' !== $place ) {
		$title .= ' – ' . (string) ( $ctx['places'][ $place ] ?? $place );
	}
	$out['title'] = $title;
	$image        = (int) ( $social['image'] ?? 0 ) ? (int) $social['image'] : (int) ( $ctx['image'] ?? 0 );
	if ( $image > 0 ) {
		$out['image'] = $image;
	}
	$desc = trim( (string) ( $social['description'] ?? '' ) );
	if ( '' !== $desc ) {
		$out['subtitle'] = $desc;
		$out['back']     = $desc;
	}
	$tz = ( $ctx['tz'] ?? null ) instanceof \DateTimeZone ? $ctx['tz'] : new \DateTimeZone( 'UTC' );
	foreach ( array(
		'date'    => 'starts_at',
		'expires' => 'ends_at',
	) as $key => $field ) {
		if ( (int) ( $link[ $field ] ?? 0 ) > 0 ) {
			$out[ $key ] = ( new \DateTimeImmutable( '@' . (int) $link[ $field ] ) )->setTimezone( $tz )->format( \DATE_ATOM );
		}
	}
	$next = $ctx['next'] ?? null;
	if ( is_array( $next ) && '' !== (string) ( $next['title'] ?? '' ) ) {
		$out['fields'] = array(
			array(
				'label' => __( 'Next', 'clean-short-links' ),
				'value' => (string) $next['title'] . ' – ' . (string) ( $next['when'] ?? '' ),
			),
		);
		// English version for iPhones set to English (Clean Mobile Connect API 5; older versions ignore it).
		$out['en'] = array(
			'fields' => array(
				1 => array(
					'label' => 'Next event',
					'value' => (string) $next['title'] . ' – ' . (string) ( $next['when_en'] ?? ( $next['when'] ?? '' ) ),
				),
			),
		);
	}
	$qr = (array) ( $link['qr'] ?? array() );
	if ( ! empty( $qr['fg'] ) ) {
		$out['colors'] = array(
			'bg'    => ! empty( $qr['transparent'] ) || empty( $qr['bg'] ) ? '#ffffff' : (string) $qr['bg'],
			'fg'    => (string) $qr['fg'],
			'label' => (string) $qr['fg'],
		);
	}
	if ( (int) ( $qr['logo'] ?? 0 ) > 0 ) {
		$out['logo'] = (int) $qr['logo'];
	}
	return $out;
}

/**
 * The card style a new card starts with: a ticket for links with a time window or calendar.
 *
 * @param array $link Link.
 * @return string eventTicket or generic.
 */
function wallet_auto_style( array $link ): string {
	return ! empty( $link['starts_at'] ) || ! empty( $link['ends_at'] ) || ! empty( $link['rules'] ) ? 'eventTicket' : 'generic';
}

/**
 * The next upcoming (or running) event among the calendar rules of a link.
 *
 * @param array              $rules Rules of the link; only those from the calendar (source "ical") count.
 * @param \DateTimeImmutable $now   Now, in the site time zone.
 * @return array{title:string,ts:int}|null
 */
function wallet_next_event( array $rules, \DateTimeImmutable $now ): ?array {
	$tz   = $now->getTimezone();
	$best = null;
	$take = static function ( string $title, int $ts ) use ( &$best ) {
		if ( null === $best || $ts < $best['ts'] ) {
			$best = array(
				'title' => $title,
				'ts'    => $ts,
			);
		}
	};
	foreach ( $rules as $r ) {
		if ( 'ical' !== ( $r['source'] ?? '' ) || '' === (string) ( $r['from'] ?? '' ) ) {
			continue;
		}
		$label = (string) ( $r['label'] ?? '' );
		$days  = array_map( 'intval', (array) ( $r['days'] ?? array() ) );
		$tf    = (string) ( $r['time_from'] ?? '' );
		$to    = (string) ( $r['to'] ?? '' );
		try {
			$from = new \DateTimeImmutable( (string) $r['from'], $tz );
			$end  = '' !== $to ? new \DateTimeImmutable( $to, $tz ) : null;
		} catch ( \Exception $e ) {
			continue;
		}
		if ( array() === $days && '' === $tf && null !== $end ) {
			if ( $end > $now ) {
				$take( $label, $from->getTimestamp() );
			}
			continue;
		}
		$day = $now->setTime( 0, 0 );
		if ( $from > $day ) {
			$day = $from->setTime( 0, 0 );
		}
		for ( $i = 0; $i < 400; $i++, $day = $day->modify( '+1 day' ) ) {
			if ( null !== $end && $day >= $end ) {
				break;
			}
			if ( array() !== $days && ! in_array( (int) $day->format( 'N' ), $days, true ) ) {
				continue;
			}
			$start = '' !== $tf ? $day->modify( $tf ) : $day;
			if ( '' !== $tf && $start <= $now ) {
				continue;
			}
			$take( $label, $start->getTimestamp() );
			break;
		}
	}
	return $best;
}

/**
 * A short fingerprint of the next event, '' for none. Changes when title or time changes.
 *
 * @param array|null $next Result of wallet_next_event().
 * @return string
 */
function wallet_next_hash( ?array $next ): string {
	return null === $next ? '' : md5( $next['ts'] . '|' . $next['title'] );
}

/**
 * Context for wallet_auto_data() from the site: featured image, time zone, location names, next event.
 *
 * @param array $link     Link.
 * @param array $urls     short_urls() of the link.
 * @param int   $image_id Featured image of the target post, 0 if none.
 * @return array
 */
function wallet_auto_context( array $link, array $urls, int $image_id ): array {
	$tz    = wp_timezone();
	$ctx   = array(
		'image'  => $image_id,
		'tz'     => $tz,
		'places' => array(),
	);
	foreach ( (array) ( $urls['places'] ?? array() ) as $key => $pl ) {
		$ctx['places'][ $key ] = (string) ( $pl['name'] ?? $key );
	}
	$next = wallet_next_event( (array) ( $link['rules'] ?? array() ), new \DateTimeImmutable( 'now', $tz ) );
	if ( $next ) {
		$ctx['next'] = array(
			'title'   => $next['title'],
			'when'    => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next['ts'], $tz ),
			// PHP's own month names are English, whatever the site language.
			'when_en' => ( new \DateTimeImmutable( '@' . (int) $next['ts'] ) )->setTimezone( $tz )->format( 'M j, Y, g:i A' ),
		);
	}
	return $ctx;
}

/**
 * Fills the values a card leaves empty from the short link. Deterministic: no translation, no user.
 * Values typed into the card win; empty ones stay automatic.
 *
 * @param array  $data     Stored card data.
 * @param array  $link     Link.
 * @param string $place    Location key, '' for the link itself.
 * @param array  $urls     short_urls() of the link.
 * @param int    $image_id Featured image of the target post, 0 if none.
 * @return array
 */
function wallet_live_data( array $data, array $link, string $place, array $urls, int $image_id ): array {
	$link_url = (string) ( $urls['link'] ?? '' );
	if ( '' !== $place ) {
		$link_url = (string) ( $urls['places'][ $place ]['link'] ?? $link_url );
	}
	$live = wallet_auto_data( $link, $place, wallet_auto_context( $link, $urls, $image_id ) );
	$live['qr']   = $link_url . '?w';
	$live['link'] = $link_url;
	$live_en      = (array) ( $live['en'] ?? array() );
	unset( $live['en'] );
	$auto_fields = wallet_fields_empty( $data['fields'] ?? null );
	foreach ( $live as $key => $value ) {
		if ( 'colors' === $key && ! empty( $data['colors'] ) && is_array( $data['colors'] ) ) {
			foreach ( $value as $sub => $color ) {
				if ( empty( $data['colors'][ $sub ] ) ) {
					$data['colors'][ $sub ] = $color;
				}
			}
		} elseif ( 'fields' === $key ? wallet_fields_empty( $data['fields'] ?? null ) : empty( $data[ $key ] ) ) {
			$data[ $key ] = $value;
		}
	}
	// English versions of the automatic fields, only where the German fields are automatic too and no English text was typed.
	if ( $auto_fields && ! empty( $live_en['fields'] ) ) {
		$en = is_array( $data['en'] ?? null ) ? $data['en'] : array();
		foreach ( $live_en['fields'] as $slot => $pair ) {
			$own = is_array( $en['fields'][ $slot ] ?? null ) ? $en['fields'][ $slot ] : array();
			if ( '' === trim( (string) ( $own['label'] ?? '' ) ) && '' === trim( (string) ( $own['value'] ?? '' ) ) ) {
				$en['fields'][ $slot ] = $pair;
			}
		}
		$data['en'] = $en;
	}
	return $data;
}

/**
 * Live data of a card of this plugin (filter clean_mobile_connect_wallet_card_data).
 *
 * @param mixed $data Stored card data.
 * @param mixed $card Card.
 * @return mixed
 */
function wallet_card_data_filter( $data, $card ) {
	if ( ! is_array( $data ) || ! is_array( $card ) || WALLET_OWNER !== ( $card['owner'] ?? '' ) ) {
		return $data;
	}
	$ref  = parse_wallet_ref( $card['owner_ref'] ?? '' );
	$link = $ref ? link_by_id( $ref['link_id'] ) : null;
	if ( ! $link ) {
		return $data;
	}
	$post  = target_post_id( $link['target'] );
	$image = $post ? (int) get_post_thumbnail_id( $post ) : 0;
	return wallet_live_data( $data, $link, $ref['place'], short_urls( $link ), $image );
}

/**
 * Owner entry for Clean Mobile Connect.
 *
 * @param mixed $owners Owners.
 * @return array
 */
function wallet_owners_filter( $owners ) {
	$owners = is_array( $owners ) ? $owners : array();
	$owners[ WALLET_OWNER ] = array(
		'label' => 'Clean Short Links',
		'file'  => plugin_basename( CLEAN_SHORT_LINKS_FILE ),
	);
	return $owners;
}

/**
 * Picker rows for Connect: the link and each of its locations that has no card yet.
 *
 * @param array    $link     Link.
 * @param array    $urls     short_urls() of the link.
 * @param callable $has_card Receives a reference, returns whether it has a card.
 * @return array[] Rows owner, ref, id, place, label, url.
 */
function wallet_choice_rows( array $link, array $urls, callable $has_card ): array {
	$id    = (int) ( $link['id'] ?? 0 );
	$title = '' !== (string) ( $link['title'] ?? '' ) ? (string) $link['title'] : (string) ( $link['slug'] ?? '' );
	$rows  = array();
	if ( ! $has_card( wallet_ref( $id ) ) ) {
		$rows[] = array(
			'owner' => WALLET_OWNER,
			'ref'   => wallet_ref( $id ),
			'id'    => $id,
			'place' => '',
			'label' => $title,
			'url'   => (string) ( $urls['link'] ?? '' ),
		);
	}
	foreach ( (array) ( $link['meta']['places'] ?? array() ) as $pl ) {
		$key = (string) ( $pl['key'] ?? '' );
		if ( '' === $key || $has_card( wallet_ref( $id, $key ) ) ) {
			continue;
		}
		$name   = (string) ( $urls['places'][ $key ]['name'] ?? ( $pl['name'] ?? $key ) );
		$rows[] = array(
			'owner' => WALLET_OWNER,
			'ref'   => wallet_ref( $id, $key ),
			'id'    => $id,
			'place' => $key,
			'label' => $title . ' – ' . $name,
			'url'   => (string) ( $urls['places'][ $key ]['link'] ?? ( $urls['link'] ?? '' ) ),
		);
	}
	return $rows;
}

/**
 * Short links offered in Connect's "Attach to a short link" box (filter clean_mobile_connect_link_choices).
 *
 * @param mixed $choices Rows so far.
 * @param mixed $search  Search text.
 * @return mixed
 */
function wallet_link_choices_filter( $choices, $search = '' ) {
	$choices = is_array( $choices ) ? $choices : array();
	if ( ! current_user_can( capability() ) || ! function_exists( 'clean_mobile_connect_wallet_card' ) ) {
		return $choices;
	}
	$has_card = static function ( $ref ) {
		return null !== \clean_mobile_connect_wallet_card( WALLET_OWNER, $ref );
	};
	$list = list_links(
		array(
			'search'   => (string) $search,
			'per_page' => 50,
		)
	);
	foreach ( $list['items'] as $link ) {
		foreach ( wallet_choice_rows( $link, short_urls( $link ), $has_card ) as $row ) {
			if ( count( $choices ) >= 100 ) {
				return $choices;
			}
			$choices[] = $row;
		}
	}
	return $choices;
}

/**
 * Whether a card may be attached to an owner object of this plugin (pure part).
 *
 * @param string     $owner Owner key.
 * @param string     $ref   Reference.
 * @param array|null $link  The link behind the reference, null if it does not exist on this site.
 * @param bool       $can   Whether the user may edit short links.
 * @return bool
 */
function wallet_attach_allowed( string $owner, string $ref, ?array $link, bool $can ): bool {
	if ( WALLET_OWNER !== $owner || ! $can || ! $link ) {
		return false;
	}
	$p = parse_wallet_ref( $ref );
	if ( ! $p || (int) $link['id'] !== $p['link_id'] || ! empty( $link['parent_id'] ) ) {
		return false;
	}
	if ( '' === $p['place'] ) {
		return true;
	}
	foreach ( (array) ( $link['meta']['places'] ?? array() ) as $pl ) {
		if ( ( $pl['key'] ?? '' ) === $p['place'] ) {
			return true;
		}
	}
	return false;
}

/**
 * Connect asks whether a stand-alone card may be attached (filter clean_mobile_connect_wallet_can_attach).
 *
 * @param mixed $allowed Answer so far.
 * @param mixed $owner   Owner key.
 * @param mixed $ref     Reference.
 * @return mixed
 */
function wallet_can_attach_filter( $allowed, $owner = '', $ref = '' ) {
	if ( WALLET_OWNER !== $owner ) {
		return $allowed;
	}
	$p    = parse_wallet_ref( (string) $ref );
	$link = $p ? link_by_id( $p['link_id'] ) : null;
	return wallet_attach_allowed( (string) $owner, (string) $ref, $link, current_user_can( capability() ) ) ? true : $allowed;
}

/**
 * The link of a card of this plugin, null for other owners.
 *
 * @param mixed $card Card.
 * @return array|null
 */
function wallet_card_link( $card ) {
	if ( ! is_array( $card ) || WALLET_OWNER !== ( $card['owner'] ?? '' ) ) {
		return null;
	}
	$ref = parse_wallet_ref( $card['owner_ref'] ?? '' );
	return $ref ? link_by_id( $ref['link_id'] ) : null;
}

/**
 * Edit screen of the link behind a card.
 *
 * @param mixed $url  URL.
 * @param mixed $card Card.
 * @return mixed
 */
function wallet_edit_url_filter( $url, $card ) {
	$link = wallet_card_link( $card );
	return $link ? admin_page_url( 'edit', array( 'id' => $link['id'] ) ) . '#csl-sec-wallet' : $url;
}

/**
 * Readable name of the owner of a card.
 *
 * @param mixed $label Label.
 * @param mixed $card  Card.
 * @return mixed
 */
function wallet_label_filter( $label, $card ) {
	$link = wallet_card_link( $card );
	if ( ! $link ) {
		return $label;
	}
	/* translators: %s: title of the short link */
	return sprintf( __( 'Short link: %s', 'clean-short-links' ), '' !== $link['title'] ? $link['title'] : $link['slug'] );
}

/**
 * Who may download cards of this plugin.
 *
 * @param mixed $allowed Allowed.
 * @param mixed $card    Card.
 * @param int   $user_id The user who wants to download.
 * @return mixed
 */
function wallet_can_download_filter( $allowed, $card, $user_id = 0 ) {
	return WALLET_OWNER === ( is_array( $card ) ? ( $card['owner'] ?? '' ) : '' ) ? user_can( (int) $user_id, capability() ) : $allowed;
}

/**
 * What a registered card counts as in the statistics.
 *
 * @param array $card Card as passed by Connect.
 * @return array{link_id:int,source:int,ref:string}|null Null: not a card of this plugin.
 */
function wallet_click_args( array $card ) {
	if ( WALLET_OWNER !== ( $card['owner'] ?? '' ) ) {
		return null;
	}
	$p = parse_wallet_ref( (string) ( $card['owner_ref'] ?? '' ) );
	if ( ! $p ) {
		return null;
	}
	return array(
		'link_id' => $p['link_id'],
		'source'  => SOURCE_WALLET_ADD,
		'ref'     => '' !== $p['place'] ? '@p:' . $p['place'] : '',
	);
}

/**
 * A device registered a card: counted as a statistic only, click limits stay untouched.
 *
 * @param mixed $card Card.
 */
function wallet_registered_action( $card ) {
	$args = is_array( $card ) ? wallet_click_args( $card ) : null;
	if ( $args ) {
		record_click( $args['link_id'], $args['source'], DEVICE_MOBILE, $args['ref'] );
	}
}

/**
 * The parts of a link that show on its cards besides title, target and addresses.
 *
 * @param array $link Link.
 * @return array
 */
function wallet_card_view( array $link ): array {
	$social = (array) ( $link['meta']['social'] ?? array() );
	$qr     = (array) ( $link['qr'] ?? array() );
	return array(
		'social' => array( (string) ( $social['description'] ?? '' ), (int) ( $social['image'] ?? 0 ) ),
		'window' => array( (int) ( $link['starts_at'] ?? 0 ), (int) ( $link['ends_at'] ?? 0 ) ),
		'qr'     => array( (string) ( $qr['fg'] ?? '' ), (string) ( $qr['bg'] ?? '' ), (int) ! empty( $qr['transparent'] ), (int) ( $qr['logo'] ?? 0 ) ),
	);
}

/**
 * What a change of a link means for its cards.
 *
 * @param array|null $old Link before the change, null for a new link.
 * @param array      $new Link after the change.
 * @return array{touch:string[],end:string[]}
 */
function wallet_sync_plan( ?array $old, array $new ): array {
	$plan = array(
		'touch' => array(),
		'end'   => array(),
	);
	if ( null === $old ) {
		return $plan;
	}
	$id        = (int) ( $new['id'] ?? $old['id'] ?? 0 );
	$names_old = array();
	foreach ( (array) ( $old['meta']['places'] ?? array() ) as $pl ) {
		if ( ! empty( $pl['key'] ) ) {
			$names_old[ $pl['key'] ] = (string) ( $pl['name'] ?? '' );
		}
	}
	$names_new = array();
	foreach ( (array) ( $new['meta']['places'] ?? array() ) as $pl ) {
		if ( ! empty( $pl['key'] ) ) {
			$names_new[ $pl['key'] ] = (string) ( $pl['name'] ?? '' );
		}
	}
	$wide = ( $old['title'] ?? '' ) !== ( $new['title'] ?? '' )
		|| ( $old['target'] ?? '' ) !== ( $new['target'] ?? '' )
		|| ( $old['slug'] ?? '' ) !== ( $new['slug'] ?? '' )
		|| wallet_card_view( $old ) !== wallet_card_view( $new )
		|| (array) ( $old['meta']['hosts'] ?? array() ) !== (array) ( $new['meta']['hosts'] ?? array() );
	if ( $wide ) {
		$plan['touch'][] = wallet_ref( $id );
	}
	foreach ( $names_new as $key => $name ) {
		if ( $wide || ( isset( $names_old[ $key ] ) && $names_old[ $key ] !== $name ) ) {
			$plan['touch'][] = wallet_ref( $id, $key );
		}
	}
	foreach ( array_keys( $names_old ) as $key ) {
		if ( ! isset( $names_new[ $key ] ) ) {
			$plan['end'][] = wallet_ref( $id, $key );
		}
	}
	return $plan;
}

/**
 * Tells Clean Mobile Connect that the live values of cards changed.
 *
 * @param string[] $refs Card references.
 */
function wallet_touch_refs( array $refs ): void {
	if ( ! wallet_enabled() || ! function_exists( 'clean_mobile_connect_wallet_touch' ) ) {
		return;
	}
	foreach ( $refs as $ref ) {
		\clean_mobile_connect_wallet_touch( WALLET_OWNER, $ref );
	}
}

/**
 * Ends cards.
 *
 * @param string[] $refs Card references.
 */
function wallet_end_refs( array $refs ): void {
	if ( ! wallet_enabled() || ! function_exists( 'clean_mobile_connect_wallet_end_card' ) ) {
		return;
	}
	foreach ( $refs as $ref ) {
		\clean_mobile_connect_wallet_end_card( WALLET_OWNER, $ref );
	}
}

/**
 * A link was saved: update or end its cards.
 *
 * @param int        $id  Link ID.
 * @param array|null $old Link before the change.
 */
function wallet_link_saved( $id, $old ) {
	if ( ! wallet_enabled() || ! is_array( $old ) ) {
		return;
	}
	$link = link_by_id( (int) $id );
	if ( ! $link || ! empty( $link['parent_id'] ) ) {
		return;
	}
	$plan = wallet_sync_plan( $old, $link );
	wallet_touch_refs( $plan['touch'] );
	wallet_end_refs( $plan['end'] );
}

/**
 * A link is deleted: end all its cards (invitations have none).
 *
 * @param array $link Link.
 */
function wallet_link_deleted( $link ) {
	if ( ! wallet_enabled() || ! is_array( $link ) || ! empty( $link['parent_id'] ) ) {
		return;
	}
	wallet_end_refs( wallet_refs_of( $link ) );
}

/**
 * The featured image of a post changed: touch the cards of its links.
 *
 * @param mixed $unused  Meta ID(s).
 * @param mixed $post_id Post ID.
 * @param mixed $key     Meta key.
 */
function wallet_thumbnail_changed( $unused, $post_id = 0, $key = '' ) {
	if ( '_thumbnail_id' !== $key || ! wallet_enabled() ) {
		return;
	}
	foreach ( links_for_post( (int) $post_id ) as $id ) {
		$link = link_by_id( $id );
		if ( $link ) {
			wallet_touch_refs( wallet_refs_of( $link ) );
		}
	}
}

/**
 * Touches every card of this site, 200 links at a time.
 *
 * @param int $page Page of the link list.
 */
function wallet_touch_all( $page = 1 ) {
	if ( ! wallet_enabled() ) {
		return;
	}
	$page = max( 1, (int) $page );
	$list = list_links(
		array(
			'per_page' => 200,
			'paged'    => $page,
		)
	);
	foreach ( $list['items'] as $link ) {
		wallet_touch_refs( wallet_refs_of( $link ) );
	}
	if ( $page * 200 < (int) $list['total'] ) {
		wp_schedule_single_event( time() + 5, 'clean_short_links_wallet_touch_all', array( $page + 1 ) );
	}
}

/**
 * Schedules a touch of all cards (addresses on the cards changed).
 *
 * @param bool $network On every site that serves short links instead of only this one.
 */
function schedule_wallet_touch( bool $network ): void {
	$one = static function () {
		if ( wallet_enabled() && ! wp_next_scheduled( 'clean_short_links_wallet_touch_all' ) ) {
			wp_schedule_single_event( time() + 5, 'clean_short_links_wallet_touch_all' );
		}
	};
	if ( ! $network || ! is_multisite() ) {
		$one();
		return;
	}
	foreach ( get_sites(
		array(
			'number'   => 1000,
			'deleted'  => 0,
			'archived' => 0,
			'fields'   => 'ids',
		)
	) as $blog_id ) {
		switch_to_blog( (int) $blog_id );
		if ( (int) get_option( 'clean_short_links_db' ) === DB_VERSION ) {
			$one();
		}
		restore_current_blog();
	}
}

add_action( 'clean_short_links_link_saved', __NAMESPACE__ . '\\wallet_link_saved', 10, 2 );
add_action( 'clean_short_links_link_deleted', __NAMESPACE__ . '\\wallet_link_deleted' );
add_action( 'added_post_meta', __NAMESPACE__ . '\\wallet_thumbnail_changed', 10, 4 );
add_action( 'updated_post_meta', __NAMESPACE__ . '\\wallet_thumbnail_changed', 10, 4 );
add_action( 'deleted_post_meta', __NAMESPACE__ . '\\wallet_thumbnail_changed', 10, 4 );
add_action( 'clean_short_links_wallet_touch_all', __NAMESPACE__ . '\\wallet_touch_all' );

add_filter( 'clean_mobile_connect_wallet_card_data', __NAMESPACE__ . '\\wallet_card_data_filter', 10, 2 );
add_filter( 'clean_mobile_connect_link_choices', __NAMESPACE__ . '\\wallet_link_choices_filter', 10, 2 );
add_filter( 'clean_mobile_connect_wallet_can_attach', __NAMESPACE__ . '\\wallet_can_attach_filter', 10, 3 );
add_filter( 'clean_mobile_connect_wallet_owners', __NAMESPACE__ . '\\wallet_owners_filter' );
add_filter( 'clean_mobile_connect_wallet_owner_edit_url', __NAMESPACE__ . '\\wallet_edit_url_filter', 10, 2 );
add_filter( 'clean_mobile_connect_wallet_owner_label', __NAMESPACE__ . '\\wallet_label_filter', 10, 2 );
add_filter( 'clean_mobile_connect_wallet_owner_can_download', __NAMESPACE__ . '\\wallet_can_download_filter', 10, 3 );
add_action( 'clean_mobile_connect_wallet_registered', __NAMESPACE__ . '\\wallet_registered_action' );
