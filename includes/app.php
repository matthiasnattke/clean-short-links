<?php
/**
 * Short links from an app: Clean Mobile Connect (API 15) checks the signature of the paired
 * phone and the user behind it, this file makes the link with the rights of that user.
 *
 * @package CleanShortLinks
 */

namespace CleanShortLinks;

defined( 'ABSPATH' ) || exit;

/**
 * What the app asked for, checked as far as that needs no database.
 *
 * @param array $args url, slug, title.
 * @return array{url:string,slug:string,title:string}|string Clean request, or the reason: url or slug.
 */
function app_link_request( array $args ) {
	$text = static function ( $key, $max ) use ( $args ) {
		$v = isset( $args[ $key ] ) && is_string( $args[ $key ] ) ? trim( $args[ $key ] ) : '';
		return strlen( $v ) > $max ? null : $v;
	};
	$url = $text( 'url', 2000 );
	// Only web addresses: the inner forms (post:12, link:3, home) are not for the app.
	if ( null === $url || ! preg_match( '#^https?://#i', $url ) || '' === clean_target( $url ) ) {
		return 'url';
	}
	$wish = $text( 'slug', 200 );
	$slug = null === $wish ? '' : normalize_slug( $wish );
	if ( '' !== (string) $wish || null === $wish ) {
		if ( ! is_valid_slug( $slug ) ) {
			return 'slug';
		}
	}
	return array(
		'url'   => clean_target( $url ),
		'slug'  => $slug,
		'title' => mb_substr( sanitize_text_field( (string) $text( 'title', 1000 ) ), 0, 200 ),
	);
}

/**
 * Makes a short link for the current user.
 *
 * @param array $args url, slug (optional), title (optional).
 * @return array|\WP_Error
 */
function app_create_link( array $args ) {
	if ( ! current_user_can( capability() ) ) {
		return new \WP_Error( 'forbidden', __( 'You are not allowed to create short links on this site.', 'clean-short-links' ) );
	}
	$in = app_link_request( $args );
	if ( 'url' === $in ) {
		return new \WP_Error( 'url', __( 'This is not a web address.', 'clean-short-links' ) );
	}
	if ( 'slug' === $in ) {
		return new \WP_Error( 'slug', __( 'Use letters, digits and dashes only.', 'clean-short-links' ) );
	}
	if ( link_for_url( $in['url'] ) ) {
		return new \WP_Error( 'url', __( 'This address already is a short link.', 'clean-short-links' ) );
	}
	$post_id = post_for_url( $in['url'] );
	$target  = $post_id ? 'post:' . $post_id : $in['url'];
	if ( $post_id && '' === $in['slug'] ) {
		$link = get_link_for_post( $post_id );
		if ( $link ) {
			return app_link_data( $link, true );
		}
	}
	// As on the edit screen: only administrators lead a further domain to an address outside the site.
	$hosts = $post_id || current_user_can( 'manage_options' ) ? default_hosts() : array();
	$title = $post_id ? plain_post_title( $post_id ) : ( '' !== $in['title'] ? $in['title'] : url_host( $in['url'] ) );
	$root  = ! empty( site_settings()['root_default'] );
	if ( '' !== $in['slug'] ) {
		$kind  = 'custom';
		$slug  = $in['slug'];
		$check = check_slug( $slug );
		if ( ! $check['ok'] || hosts_taken( $slug, $hosts ) ) {
			return new \WP_Error( 'taken', '' !== $check['message'] ? $check['message'] : __( 'This short address is already taken.', 'clean-short-links' ), array( 'suggestions' => host_alternatives( $slug, $hosts ) ) );
		}
		$root = $root && '' === root_collision( $slug );
	} else {
		$kind = default_kind( $target, site_settings() );
		$slug = slug_for_hosts( suggest_slug( $kind, $title ), $hosts );
		$root = $root && 'random' !== $kind;
	}
	$id = save_link(
		array(
			'title'      => $title,
			'target'     => $target,
			'slug'       => $slug,
			'kind'       => $kind,
			'root'       => $root,
			'start_mode' => $post_id ? 'publish' : '',
			'meta'       => array( 'hosts' => $hosts ),
		)
	);
	return is_wp_error( $id ) ? $id : app_link_data( link_by_id( $id ), false );
}

/**
 * What the app shows of a link.
 *
 * @param array $link    Link.
 * @param bool  $existed The link was there before.
 * @return array
 */
function app_link_data( array $link, $existed ) {
	$urls = short_urls( $link );
	return array(
		'short'   => $urls['short'],
		'qr'      => $urls['qr'],
		'slug'    => $link['slug'],
		'title'   => $link['title'],
		'existed' => (bool) $existed,
	);
}

add_filter(
	'clean_mobile_connect_app_action',
	function ( $result, $name, $args ) {
		return 'short-link' === $name ? app_create_link( (array) $args ) : $result;
	},
	10,
	3
);
