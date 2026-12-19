<?php
/**
 * Admin screens of a site: list, edit screen with QR designer and statistics, settings.
 *
 * @package CleanShortLinks
 */

namespace CleanShortLinks;

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		$cap = capability();
		add_menu_page( __( 'Short links', 'clean-short-links' ), __( 'Short links', 'clean-short-links' ), $cap, 'clean-short-links', __NAMESPACE__ . '\\page_list', 'dashicons-admin-links', 26 );
		add_submenu_page( 'clean-short-links', __( 'All short links', 'clean-short-links' ), __( 'All short links', 'clean-short-links' ), $cap, 'clean-short-links', __NAMESPACE__ . '\\page_list' );
		add_submenu_page( 'clean-short-links', __( 'Add short link', 'clean-short-links' ), __( 'Add new', 'clean-short-links' ), $cap, 'clean-short-links-edit', __NAMESPACE__ . '\\page_edit' );
		add_submenu_page( 'clean-short-links', __( 'Short link settings', 'clean-short-links' ), __( 'Settings', 'clean-short-links' ), 'manage_options', 'clean-short-links-settings', __NAMESPACE__ . '\\page_settings' );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( false === strpos( (string) $hook, 'clean-short-links' ) ) {
			return;
		}
		$url = plugins_url( 'assets/', CLEAN_SHORT_LINKS_FILE );
		wp_enqueue_style( 'clean-short-links-admin', $url . 'admin.css', array(), asset_ver( 'admin.css' ) );
		wp_enqueue_script( 'clean-short-links-admin', $url . 'admin.js', array( 'wp-api-fetch' ), asset_ver( 'admin.js' ), true );
		wp_localize_script( 'clean-short-links-admin', 'CleanShortLinksAdmin', admin_js_data() );
		if ( false !== strpos( (string) $hook, 'clean-short-links-edit' ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'clean-short-links-qr', $url . 'qr.js', array(), asset_ver( 'qr.js' ), true );
			if ( wallet_enabled() && function_exists( 'CleanMobileConnect\\enqueue_editor_assets' ) ) {
				\CleanMobileConnect\enqueue_editor_assets();
			}
			wp_enqueue_script( 'clean-short-links-designer', $url . 'qr-designer.js', array( 'clean-short-links-qr', 'wp-api-fetch' ), asset_ver( 'qr-designer.js' ), true );
		}
	}
);

/*
 * The browser tab says "Edit short link" when an existing link is open.
 */
add_filter(
	'admin_title',
	function ( $title ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which screen is shown.
		if ( isset( $_GET['page'], $_GET['id'] ) && 'clean-short-links-edit' === $_GET['page'] && absint( $_GET['id'] ) ) {
			return str_replace( __( 'Add short link', 'clean-short-links' ), __( 'Edit short link', 'clean-short-links' ), $title );
		}
		return $title;
	}
);

/**
 * Texts and settings for admin.js and qr-designer.js.
 *
 * @return array
 */
function admin_js_data() {
	list( $p, $q ) = prefixes();
	return array(
		'home'     => home_url( '/' ),
		'prefix'   => $p,
		'qrPrefix' => $q,
		'root'     => root_allowed(),
		'postKind' => default_kind( 'post:1', site_settings() ),
		'otherKind' => default_kind( '', site_settings() ),
		'i18n'     => array(
			'copied'      => __( 'Copied', 'clean-short-links' ),
			'checking'    => __( 'Checking …', 'clean-short-links' ),
			'free'        => __( 'Available.', 'clean-short-links' ),
			'reserved'    => __( 'Available with prefix – as a reserved word it cannot be used as a short form.', 'clean-short-links' ),
			/* translators: %s: title of the content at that address */
			'collision'   => __( 'The short form is taken by %s – only the link with prefix works.', 'clean-short-links' ),
			'onlyHere'    => __( 'Only this site', 'clean-short-links' ),
			/* translators: %s: domains, e.g. "cou.li" */
			'hostTaken'   => __( 'This short address is already taken on %s.', 'clean-short-links' ),
			'searching'   => __( 'Searching …', 'clean-short-links' ),
			'noResults'   => __( 'Nothing found. You can also paste a URL.', 'clean-short-links' ),
			'urlTarget'   => __( 'URL', 'clean-short-links' ),
			'confirmDel'  => __( 'Delete this short link? Its short addresses stay blocked so they are never handed out again.', 'clean-short-links' ),
			'contrast'    => __( 'Low contrast – scanners may fail. Use a dark colour on a light background.', 'clean-short-links' ),
			'inverted'    => __( 'Light codes on a dark background are not read by every scanner.', 'clean-short-links' ),
			'chooseLogo'  => __( 'Choose logo or symbol', 'clean-short-links' ),
			'useLogo'     => __( 'Use', 'clean-short-links' ),
			'saved'       => __( 'Saved to the media library.', 'clean-short-links' ),
			'saveFailed'  => __( 'Could not save to the media library.', 'clean-short-links' ),
			'nfcHold'     => __( 'Hold the tag to the back of the phone …', 'clean-short-links' ),
			'nfcDone'     => __( 'Written. Touch the tag with a phone to try it.', 'clean-short-links' ),
			'nfcLocked'   => __( 'Written and locked.', 'clean-short-links' ),
			'nfcFailed'   => __( 'Could not write the tag:', 'clean-short-links' ),
			/* translators: 1: QR version, 2: error correction level, 3: number of modules per side */
			'qrInfo'      => __( 'Version %1$s · error correction %2$s · %3$s × %3$s modules', 'clean-short-links' ),
			'compact'     => __( 'compact mode (capitals)', 'clean-short-links' ),
			'tooLong'     => __( 'The address is too long for a QR code.', 'clean-short-links' ),
			'removeRule'  => __( 'Remove this rule?', 'clean-short-links' ),
			'shortLink'   => __( 'Short link', 'clean-short-links' ),
			'homePage'    => __( 'Home page', 'clean-short-links' ),
			'chooseImage' => __( 'Choose preview image', 'clean-short-links' ),
			/* translators: 1: short address, 2: title of the short link that uses it */
			'takeMain'    => __( '“%1$s” is the short address of “%2$s”.', 'clean-short-links' ),
			/* translators: 1: short address, 2: title of the short link that uses it */
			'takeOther'   => __( '“%1$s” is a further address of “%2$s”.', 'clean-short-links' ),
			/* translators: 1: short address, 2: title of the short link that used it */
			'takeRetired' => __( '“%1$s” is an earlier, retired address of “%2$s” and answers “gone” (410).', 'clean-short-links' ),
			/* translators: %s: short address */
			'takeDeleted' => __( '“%s” was used by a short link that has been deleted. It is retired and answers “gone” (410).', 'clean-short-links' ),
			/* translators: %s: target of the short link */
			'takeTarget'  => __( 'Leads to: %s', 'clean-short-links' ),
			/* translators: 1: visits in total, 2: visits in the last 30 days */
			'takeClicks'  => __( 'Visits: %1$s in total, %2$s in the last 30 days', 'clean-short-links' ),
			/* translators: %s: state, e.g. "Expired" */
			'takeState'   => __( 'State: %s', 'clean-short-links' ),
			'takeEffect_new_slug' => __( 'The other link gets a new random short address and keeps everything else: target, visits, QR design.', 'clean-short-links' ),
			'takeEffect_drop_qr'  => __( 'The other link’s QR codes use its main address again; it keeps everything else.', 'clean-short-links' ),
			'takeEffect_drop'     => __( 'The other link loses only this address and keeps everything else.', 'clean-short-links' ),
			'takeEffect_release'  => __( 'The address is released and used by this link.', 'clean-short-links' ),
			'takePrinted' => __( 'Printed QR codes, NFC tags, mails and posts with this address will lead to this link from now on.', 'clean-short-links' ),
			'takeWallet'  => __( 'Printed QR codes, NFC tags, mails and Wallet cards already handed out with this address will lead to this link from now on – issue the other link’s Wallet card anew if needed.', 'clean-short-links' ),
			'takeTempNote' => __( 'This link keeps its own short address. The wished one leads here until the end, then back to the other link by itself. Its visits keep counting for the other link.', 'clean-short-links' ),
			/* translators: 1: short address, 2: title of the other link, 3: its target, 4: its visits */
			'takeConfirm' => __( 'Take “%1$s” away from “%2$s” (leads to %3$s, %4$s visits) for good and use it for this link?', 'clean-short-links' ),
			/* translators: 1: short address, 2: title of the other link, 3: its target, 4: its visits */
			'takeConfirmTemp' => __( 'Let “%1$s” of “%2$s” (leads to %3$s, %4$s visits) lead to this link until the chosen end?', 'clean-short-links' ),
			/* translators: %s: short address */
			'takeConfirmDeleted' => __( 'Release the retired address “%s” and use it for this link?', 'clean-short-links' ),
		),
	);
}

/**
 * The URL of an admin screen of this plugin.
 *
 * @param string $page Page slug suffix ('' for the list).
 * @param array  $args Query arguments.
 * @return string
 */
function admin_page_url( $page = '', array $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=clean-short-links' . ( '' !== $page ? '-' . $page : '' ) ) );
}

/**
 * A short URL with a copy button.
 *
 * @param string $url   URL.
 * @param string $label Optional small label in front.
 */
function copy_field( $url, $label = '' ) {
	if ( '' === $url ) {
		return;
	}
	echo '<span class="csl-copy">';
	if ( '' !== $label ) {
		echo '<small>' . esc_html( $label ) . '</small>';
	}
	echo '<code>' . esc_html( preg_replace( '#^https?://#', '', $url ) ) . '</code>';
	echo '<button type="button" class="csl-copy-btn" data-copy="' . esc_attr( $url ) . '" title="' . esc_attr__( 'Copy', 'clean-short-links' ) . '">' . icon( 'copy' ) . '<span class="screen-reader-text">' . esc_html__( 'Copy', 'clean-short-links' ) . '</span></button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from icon().
	echo '</span>';
}

/**
 * Where a target can be looked at: the page or post (its preview for drafts), the URL,
 * the home page, or the edit screen of another short link.
 *
 * @param string $target Target.
 * @return array{url:string,external:bool,edit:string} url '' if there is nothing to open.
 */
function target_view( $target ) {
	if ( 'home' === $target ) {
		return array(
			'url'      => home_url( '/' ),
			'external' => false,
			'edit'     => '',
		);
	}
	$link_id = target_link_id( $target );
	if ( $link_id ) {
		return array(
			'url'      => admin_page_url( 'edit', array( 'id' => $link_id ) ),
			'external' => false,
			'edit'     => '',
		);
	}
	$post_id = target_post_id( $target );
	if ( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'trash' === $post->post_status ) {
			return array(
				'url'      => '',
				'external' => false,
				'edit'     => '',
			);
		}
		return array(
			'url'      => 'publish' === $post->post_status ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post ),
			'external' => false,
			'edit'     => current_user_can( 'edit_post', $post_id ) ? (string) get_edit_post_link( $post_id ) : '',
		);
	}
	return array(
		'url'      => preg_match( '#^https?://#', $target ) ? $target : '',
		'external' => true,
		'edit'     => '',
	);
}

/**
 * The target as a link to open it, with an edit link for posts and pages.
 *
 * @param string $target Target.
 */
function target_link( $target ) {
	$v     = target_view( $target );
	$label = target_label( $target );
	if ( '' === $v['url'] ) {
		echo '<span>' . esc_html( $label ) . '</span>';
		return;
	}
	$new_tab = $v['external'] || ! target_link_id( $target );
	printf(
		'<a class="csl-target-link" href="%1$s"%2$s>%3$s%4$s</a>',
		esc_url( $v['url'] ),
		$new_tab ? ' target="_blank" rel="noopener"' : '',
		esc_html( $label ),
		$new_tab ? icon( 'external' ) : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from icon().
	);
	if ( '' !== $v['edit'] ) {
		printf( ' <a class="csl-icon-link csl-target-edit" href="%1$s" title="%2$s">%3$s<span class="screen-reader-text">%2$s</span></a>', esc_url( $v['edit'] ), esc_attr__( 'Edit content', 'clean-short-links' ), icon( 'pencil' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from icon().
	}
}

/**
 * Notice after an action, read from the redirect URL.
 */
function action_notice() {
	$msg = isset( $_GET['csl-msg'] ) ? sanitize_key( wp_unslash( $_GET['csl-msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a message text.
	$err = isset( $_GET['csl-error'] ) ? sanitize_text_field( wp_unslash( $_GET['csl-error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.
	$messages = array(
		'saved'    => __( 'Short link saved.', 'clean-short-links' ),
		'deleted'  => __( 'Short link deleted.', 'clean-short-links' ),
		'settings' => __( 'Settings saved.', 'clean-short-links' ),
		'alias'    => __( 'Short address removed.', 'clean-short-links' ),
		'checked'  => __( 'Link check done.', 'clean-short-links' ),
		'wallet-anew' => __( 'A new Wallet card was issued.', 'clean-short-links' ),
		'wallet-none' => __( 'There was no Wallet card to issue anew.', 'clean-short-links' ),
		'taken'       => __( 'Short link saved. The short address was taken over from where it was used before.', 'clean-short-links' ),
		'lent'        => __( 'Short link saved. The wished short address leads here until the chosen end, then back to its own link.', 'clean-short-links' ),
		'linked'      => __( 'The short link now leads to the chosen content.', 'clean-short-links' ),
		'temp'        => __( 'Temporary change saved. Afterwards the short link leads to its own target again.', 'clean-short-links' ),
		'temp-ended'  => __( 'Temporary change ended.', 'clean-short-links' ),
	);
	if ( isset( $messages[ $msg ] ) ) {
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $messages[ $msg ] ) );
	}
	if ( 'calendar' === $msg ) {
		$n = isset( $_GET['csl-n'] ) ? absint( $_GET['csl-n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a number.
		/* translators: %d: number of rules */
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( _n( 'Short link saved – %d rule from the calendar.', 'Short link saved – %d rules from the calendar.', $n, 'clean-short-links' ), $n ) ) );
	}
	if ( 'invites' === $msg ) {
		$n = isset( $_GET['csl-n'] ) ? absint( $_GET['csl-n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a number.
		/* translators: %d: number of invitation links */
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( _n( '%d invitation link created.', '%d invitation links created.', $n, 'clean-short-links' ), $n ) ) );
	}
	if ( 'bulk' === $msg || 'import' === $msg ) {
		$n = isset( $_GET['csl-n'] ) ? absint( $_GET['csl-n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a number.
		/* translators: %d: number of short links */
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( _n( '%d short link created.', '%d short links created.', $n, 'clean-short-links' ), $n ) ) );
	}
	if ( '' !== $err ) {
		printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $err ) );
	}
}

/**
 * The running temporary change of a link, with a button to end it now.
 *
 * @param array $link Link.
 */
function temp_line( array $link ) {
	$rule = running_temp_rule( $link, new \DateTimeImmutable( 'now', wp_timezone() ) );
	if ( ! $rule ) {
		return;
	}
	$end = wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_end_temp&id=' . $link['id'] ), 'clean_short_links_end_temp_' . $link['id'] );
	?>
	<p class="csl-link-temp">
		<?php the_icon( 'clock' ); ?>
		<span>
			<?php
			/* translators: %s: date and time the temporary change ends */
			echo esc_html( sprintf( __( 'Until %s:', 'clean-short-links' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), local_to_timestamp( $rule['to'] ) ) ) );
			?>
			<?php target_link( $rule['target'] ); ?>
		</span>
		<a class="csl-temp-end" href="<?php echo esc_url( $end ); ?>"><?php esc_html_e( 'End now', 'clean-short-links' ); ?></a>
	</p>
	<?php
}

/**
 * The form under a link in the list that links it with a post or page – for good or for a
 * while. When the target is an address of this site that shows a post, that post is offered.
 *
 * @param array $link Link.
 */
function retarget_form( array $link ) {
	$guess = target_post_id( $link['target'] ) || target_link_id( $link['target'] ) ? 0 : post_for_url( $link['target'] );
	$box   = 'csl-retarget-' . $link['id'];
	if ( $guess ) {
		$one = wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_retarget&id=' . $link['id'] . '&target=post:' . $guess ), 'clean_short_links_retarget_' . $link['id'] );
		?>
		<p class="csl-link-guess">
			<?php
			/* translators: %s: title of a post or page */
			echo esc_html( sprintf( __( 'The target is the address of “%s” – link it with the content, so it follows when its address changes?', 'clean-short-links' ), plain_post_title( $guess ) ) );
			?>
			<a class="button csl-btn" href="<?php echo esc_url( $one ); ?>"><?php the_icon( 'link' ); ?><?php esc_html_e( 'Link it', 'clean-short-links' ); ?></a>
		</p>
		<?php
	}
	?>
	<form class="csl-retarget" id="<?php echo esc_attr( $box ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
		<input type="hidden" name="action" value="clean_short_links_retarget">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $link['id'] ); ?>">
		<?php wp_nonce_field( 'clean_short_links_retarget_' . $link['id'] ); ?>
		<label class="csl-field" for="<?php echo esc_attr( $box . '-q' ); ?>"><span><?php esc_html_e( 'Post or page', 'clean-short-links' ); ?></span></label>
		<?php target_picker( 'target', '', $box . '-q', true, true ); ?>
		<div class="csl-retarget-how">
			<label><input type="radio" name="mode" value="permanent" checked> <?php esc_html_e( 'For good', 'clean-short-links' ); ?></label>
			<label><input type="radio" name="mode" value="temp"> <?php esc_html_e( 'For a while, until', 'clean-short-links' ); ?></label>
			<input type="datetime-local" name="until" aria-label="<?php esc_attr_e( 'Until', 'clean-short-links' ); ?>">
		</div>
		<p class="csl-help"><?php esc_html_e( 'For a while: the short link keeps its own target and leads back to it by itself afterwards.', 'clean-short-links' ); ?></p>
		<button type="submit" class="button button-primary csl-btn"><?php esc_html_e( 'Link it', 'clean-short-links' ); ?></button>
	</form>
	<?php
}

/* ---------------------------------------------------------------------------
 * List
 * ------------------------------------------------------------------------ */

/**
 * The list of all short links.
 */
function page_list() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filters and paging only.
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$state  = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
	$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$per    = 24;
	$list   = list_links(
		array(
			'search'   => $search,
			'state'    => $state,
			'paged'    => $paged,
			'per_page' => $per,
		)
	);
	$ids    = wp_list_pluck( $list['items'], 'id' );
	$inv    = invite_counts( $ids );
	$v30    = totals( $ids, 30 );
	$vall   = totals( $ids, 0 );
	$now    = time();
	$top    = top_links( 30, 5 );
	$states = array(
		''          => __( 'All', 'clean-short-links' ),
		'waiting'   => __( 'Starts later', 'clean-short-links' ),
		'expired'   => __( 'Expired', 'clean-short-links' ),
		'paused'    => __( 'Paused', 'clean-short-links' ),
		'exhausted' => __( 'Limit reached', 'clean-short-links' ),
		'scheduled' => __( 'With rules', 'clean-short-links' ),
		'broken'    => __( 'Problems', 'clean-short-links' ),
	);
	$counts = array();
	foreach ( array_keys( $states ) as $key ) {
		$counts[ $key ] = list_links(
			array(
				'state'    => $key,
				'per_page' => 1,
			)
		)['total'];
	}
	?>
	<div class="wrap csl-wrap">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Short links', 'clean-short-links' ); ?></h1>
		<?php
		hero(
			__( 'Short links', 'clean-short-links' ),
			'',
			'',
			function () {
				?>
				<a class="button button-primary csl-btn" href="<?php echo esc_url( admin_page_url( 'edit' ) ); ?>"><?php the_icon( 'plus' ); ?><?php esc_html_e( 'New short link', 'clean-short-links' ); ?></a>
				<a class="button csl-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_check&id=0' ), 'clean_short_links_check_0' ) ); ?>"><?php the_icon( 'shield' ); ?><?php esc_html_e( 'Check links', 'clean-short-links' ); ?></a>
				<a class="button csl-btn" href="<?php echo esc_url( admin_page_url( 'settings' ) ); ?>"><?php the_icon( 'gear' ); ?><?php esc_html_e( 'Settings', 'clean-short-links' ); ?></a>
				<?php
			},
			function () use ( $counts ) {
				echo '<div class="csl-stats">';
				stat( $counts[''], __( 'Short links', 'clean-short-links' ) );
				stat( site_total( 30 ), __( 'Visits in 30 days', 'clean-short-links' ), 'is-blue' );
				stat( $counts['scheduled'], __( 'With rules', 'clean-short-links' ) );
				if ( $counts['broken'] ) {
					stat( $counts['broken'], __( 'Problems', 'clean-short-links' ), 'is-warn' );
				}
				echo '</div>';
			}
		);
		action_notice();
		?>

		<div class="csl-overview">
			<section class="csl-card csl-card-chart">
				<h2><?php the_icon( 'chart' ); ?><?php esc_html_e( 'Visits in the last 30 days', 'clean-short-links' ); ?></h2>
				<?php echo chart_svg( daily( 0, 30 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in chart_svg(). ?>
			</section>
			<section class="csl-card csl-card-top">
				<h2><?php the_icon( 'sparkle' ); ?><?php esc_html_e( 'Most visited', 'clean-short-links' ); ?></h2>
				<?php if ( ! $top ) : ?>
					<p class="csl-help"><?php esc_html_e( 'No visits yet.', 'clean-short-links' ); ?></p>
				<?php else : ?>
					<ol class="csl-toplist">
						<?php
						$max = max( $top );
						foreach ( $top as $id => $hits ) :
							$l = link_by_id( $id );
							if ( ! $l ) {
								continue;
							}
							?>
							<li>
								<a href="<?php echo esc_url( admin_page_url( 'edit', array( 'id' => $id ) ) ); ?>"><?php echo esc_html( '' !== $l['title'] ? $l['title'] : $l['slug'] ); ?></a>
								<span class="csl-num"><?php echo esc_html( number_format_i18n( $hits ) ); ?></span>
								<span class="csl-bar-bg"><span style="width:<?php echo esc_attr( (string) round( 100 * $hits / $max ) ); ?>%"></span></span>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</section>
		</div>

		<div class="csl-toolbar">
			<nav class="csl-segment" aria-label="<?php esc_attr_e( 'Filter', 'clean-short-links' ); ?>">
				<?php foreach ( $states as $key => $label ) : ?>
					<a href="<?php echo esc_url( admin_page_url( '', '' !== $key ? array( 'state' => $key ) : array() ) ); ?>" class="<?php echo $key === $state ? 'is-current' : ''; ?>" <?php echo $key === $state ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?><em><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></em></a>
				<?php endforeach; ?>
			</nav>
			<form method="get" class="csl-search" role="search">
				<input type="hidden" name="page" value="clean-short-links">
				<?php if ( '' !== $state ) : ?>
					<input type="hidden" name="state" value="<?php echo esc_attr( $state ); ?>">
				<?php endif; ?>
				<label class="screen-reader-text" for="csl-search"><?php esc_html_e( 'Search short links', 'clean-short-links' ); ?></label>
				<?php the_icon( 'search' ); ?>
				<input type="search" id="csl-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search short links', 'clean-short-links' ); ?>">
			</form>
		</div>

		<div class="csl-links">
			<?php if ( ! $list['items'] ) : ?>
				<div class="csl-empty">
					<?php the_icon( 'link' ); ?>
					<p><?php echo esc_html( '' !== $search || '' !== $state ? __( 'Nothing found.', 'clean-short-links' ) : __( 'No short links yet.', 'clean-short-links' ) ); ?></p>
					<a class="button button-primary csl-btn" href="<?php echo esc_url( admin_page_url( 'edit' ) ); ?>"><?php the_icon( 'plus' ); ?><?php esc_html_e( 'New short link', 'clean-short-links' ); ?></a>
				</div>
			<?php endif; ?>
			<?php
			foreach ( $list['items'] as $l ) :
				$urls  = short_urls( $l );
				$st    = link_state( $l, $now, site_settings()['gone_days'] );
				$edit  = admin_page_url( 'edit', array( 'id' => $l['id'] ) );
				$del   = wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_delete&id=' . $l['id'] ), 'clean_short_links_delete_' . $l['id'] );
				$label = '' !== $l['title'] ? $l['title'] : target_label( $l['target'] );
				?>
				<article class="csl-link csl-link-<?php echo esc_attr( $st ); ?>">
					<div class="csl-link-top">
						<span class="csl-badge csl-badge-<?php echo esc_attr( $st ); ?>"><span class="csl-dot" aria-hidden="true"></span><?php echo esc_html( state_label( $st ) ); ?></span>
						<?php if ( in_array( $l['check']['status'], array( 'broken', 'warning' ), true ) ) : ?>
							<span class="csl-badge csl-badge-<?php echo esc_attr( 'broken' === $l['check']['status'] ? 'paused' : 'waiting' ); ?>" title="<?php esc_attr_e( 'Link check', 'clean-short-links' ); ?>"><?php the_icon( 'shield' ); ?><?php echo esc_html( 'broken' === $l['check']['status'] ? __( 'Target unreachable', 'clean-short-links' ) : __( 'Check', 'clean-short-links' ) ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $inv[ $l['id'] ] ) ) : ?>
							<?php /* translators: %d: number of invitation links */ ?>
							<span class="csl-badge csl-badge-soft"><?php the_icon( 'tag' ); ?><?php echo esc_html( sprintf( _n( '%d invitation', '%d invitations', $inv[ $l['id'] ], 'clean-short-links' ), $inv[ $l['id'] ] ) ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== ( $l['meta']['nextcloud'] ?? '' ) ) : ?>
							<span class="csl-badge csl-badge-soft" title="<?php esc_attr_e( 'Made for a Nextcloud share – deleted with it', 'clean-short-links' ); ?>"><?php the_icon( 'cloud' ); ?>Nextcloud</span>
						<?php endif; ?>
						<?php if ( $l['rules'] && ! is_nextcloud_link( $l ) ) : ?>
							<span class="csl-badge csl-badge-soft"><?php the_icon( 'split' ); ?><?php /* translators: %d: number of rules */ echo esc_html( sprintf( _n( '%d rule', '%d rules', count( $l['rules'] ), 'clean-short-links' ), count( $l['rules'] ) ) ); ?></span>
						<?php endif; ?>
						<a class="csl-icon-link" href="<?php echo esc_url( $edit . '#csl-sec-qr' ); ?>" title="<?php esc_attr_e( 'QR code', 'clean-short-links' ); ?>"><?php the_icon( 'qr' ); ?><span class="screen-reader-text"><?php esc_html_e( 'QR code', 'clean-short-links' ); ?></span></a>
						<?php if ( wallet_link_offered( $l ) && ! is_nextcloud_link( $l ) ) : ?>
							<a class="csl-icon-link" href="<?php echo esc_url( $edit . '#csl-sec-wallet' ); ?>" title="<?php esc_attr_e( 'Wallet card', 'clean-short-links' ); ?>"><?php the_icon( 'wallet' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Wallet card', 'clean-short-links' ); ?></span></a>
						<?php endif; ?>
					</div>
					<h3 class="csl-link-name"><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $label ); ?></a></h3>
					<p class="csl-link-target"><?php the_icon( 'target' ); ?><?php target_link( $l['target'] ); ?></p>
					<?php temp_line( $l ); ?>
					<div class="csl-link-urls">
						<?php copy_field( $urls['short'] ); ?>
						<?php
						if ( $urls['link'] !== $urls['short'] ) {
							copy_field( $urls['link'] );
						}
						?>
					</div>
					<?php if ( $l['ends_at'] && 'expired' !== $st ) : ?>
						<p class="csl-link-when"><?php the_icon( 'clock' ); ?><?php /* translators: %s: date */ echo esc_html( sprintf( __( 'until %s', 'clean-short-links' ), wp_date( get_option( 'date_format' ), $l['ends_at'] ) ) ); ?></p>
					<?php endif; ?>
					<div class="csl-link-foot">
						<span class="csl-link-visits" title="<?php esc_attr_e( 'Visits in 30 days / total', 'clean-short-links' ); ?>"><?php the_icon( 'chart' ); ?><strong><?php echo esc_html( number_format_i18n( $v30[ $l['id'] ] ?? 0 ) ); ?></strong> / <?php echo esc_html( number_format_i18n( $vall[ $l['id'] ] ?? 0 ) ); ?></span>
						<a class="button csl-btn" href="<?php echo esc_url( $edit ); ?>"><?php the_icon( 'pencil' ); ?><?php esc_html_e( 'Edit', 'clean-short-links' ); ?></a>
						<?php if ( ! is_nextcloud_link( $l ) ) : ?>
							<button type="button" class="csl-icon-link csl-retarget-open" aria-expanded="false" aria-controls="csl-retarget-<?php echo esc_attr( (string) $l['id'] ); ?>" title="<?php esc_attr_e( 'Link with a post or page', 'clean-short-links' ); ?>"><?php the_icon( 'link' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Link with a post or page', 'clean-short-links' ); ?></span></button>
						<?php endif; ?>
						<a class="csl-icon-link csl-delete" href="<?php echo esc_url( $del ); ?>" title="<?php esc_attr_e( 'Delete', 'clean-short-links' ); ?>"><?php the_icon( 'trash' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Delete', 'clean-short-links' ); ?></span></a>
					</div>
					<?php
					if ( ! is_nextcloud_link( $l ) ) {
						retarget_form( $l );
					}
					?>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
		$pages = (int) ceil( $list['total'] / $per );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
		?>
	</div>
	<?php
}

/* ---------------------------------------------------------------------------
 * Edit screen
 * ------------------------------------------------------------------------ */

/**
 * A target picker: search for content or paste a URL.
 *
 * @param string $name   Field name.
 * @param string $target Current target.
 * @param string $id     HTML ID of the search field.
 * @param bool   $required Required field.
 * @param bool   $posts_only Only posts and pages, no URLs or short links.
 */
function target_picker( $name, $target, $id, $required = false, $posts_only = false ) {
	$label = '' !== $target ? target_label( $target ) : '';
	$kind  = target_post_id( $target ) ? get_post_type( target_post_id( $target ) ) : ( '' !== $target ? 'url' : '' );
	$kind  = target_link_id( $target ) ? 'link' : ( 'home' === $target ? 'home' : $kind );
	$pto   = $kind && ! in_array( $kind, array( 'url', 'link', 'home' ), true ) ? get_post_type_object( $kind ) : null;
	$names = array(
		'url'  => __( 'URL', 'clean-short-links' ),
		'link' => __( 'Short link', 'clean-short-links' ),
		'home' => __( 'Home page', 'clean-short-links' ),
	);
	?>
	<div class="csl-picker"<?php echo $posts_only ? ' data-only="post"' : ''; ?>>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $target ); ?>" class="csl-picker-value">
		<input type="search" id="<?php echo esc_attr( $id ); ?>" class="regular-text csl-picker-input" autocomplete="off" value="<?php echo esc_attr( preg_match( '/^https?:/', $target ) ? $target : $label ); ?>" placeholder="<?php echo esc_attr( $posts_only ? __( 'Search posts and pages', 'clean-short-links' ) : __( 'Search posts and pages or paste a URL', 'clean-short-links' ) ); ?>"<?php echo $required ? ' required' : ''; ?>>
		<span class="csl-picker-kind"><?php echo esc_html( $pto ? $pto->labels->singular_name : ( $names[ $kind ] ?? '' ) ); ?></span>
		<ul class="csl-picker-results" hidden></ul>
	</div>
	<?php
}

/**
 * One rule row (also used as template with empty values).
 *
 * @param int|string $i    Index or placeholder.
 * @param array      $rule Rule.
 */
function rule_row( $i, array $rule ) {
	global $wp_locale;
	$n = 'rules[' . $i . ']';
	?>
	<fieldset class="csl-rule<?php echo 'ical' === ( $rule['source'] ?? '' ) ? ' csl-rule-ical' : ''; ?>">
		<legend class="screen-reader-text"><?php esc_html_e( 'Rule', 'clean-short-links' ); ?></legend>
		<?php if ( in_array( $rule['source'] ?? '', array( 'ical', 'temp' ), true ) ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $n ); ?>[source]" value="<?php echo esc_attr( $rule['source'] ); ?>">
		<?php endif; ?>
		<div class="csl-rule-head">
			<span class="csl-rule-no"></span>
			<?php if ( 'ical' === ( $rule['source'] ?? '' ) ) : ?>
				<span class="csl-badge csl-badge-soft" title="<?php esc_attr_e( 'Replaced on the next calendar sync', 'clean-short-links' ); ?>"><?php the_icon( 'calendar' ); ?><?php esc_html_e( 'from calendar', 'clean-short-links' ); ?></span>
			<?php endif; ?>
			<?php if ( 'temp' === ( $rule['source'] ?? '' ) ) : ?>
				<span class="csl-badge csl-badge-soft" title="<?php esc_attr_e( 'Removed by itself once it is over', 'clean-short-links' ); ?>"><?php the_icon( 'clock' ); ?><?php esc_html_e( 'temporary', 'clean-short-links' ); ?></span>
			<?php endif; ?>
			<input type="text" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $rule['label'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Name, e.g. “Festival weekend”', 'clean-short-links' ); ?>" class="csl-rule-label">
			<button type="button" class="csl-icon-link csl-rule-up" title="<?php esc_attr_e( 'Move up', 'clean-short-links' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Move up', 'clean-short-links' ); ?></span></button>
			<button type="button" class="csl-icon-link csl-rule-remove" title="<?php esc_attr_e( 'Remove rule', 'clean-short-links' ); ?>"><?php the_icon( 'trash' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Remove rule', 'clean-short-links' ); ?></span></button>
		</div>
		<div class="csl-rule-grid">
			<label class="csl-field"><span><?php esc_html_e( 'From', 'clean-short-links' ); ?></span><input type="datetime-local" name="<?php echo esc_attr( $n ); ?>[from]" value="<?php echo esc_attr( str_replace( ' ', 'T', $rule['from'] ?? '' ) ); ?>"></label>
			<label class="csl-field"><span><?php esc_html_e( 'Until', 'clean-short-links' ); ?></span><input type="datetime-local" name="<?php echo esc_attr( $n ); ?>[to]" value="<?php echo esc_attr( str_replace( ' ', 'T', $rule['to'] ?? '' ) ); ?>"></label>
			<label class="csl-field"><span><?php esc_html_e( 'Daily from', 'clean-short-links' ); ?></span><input type="time" name="<?php echo esc_attr( $n ); ?>[time_from]" value="<?php echo esc_attr( $rule['time_from'] ?? '' ); ?>"></label>
			<label class="csl-field"><span><?php esc_html_e( 'Daily until', 'clean-short-links' ); ?></span><input type="time" name="<?php echo esc_attr( $n ); ?>[time_to]" value="<?php echo esc_attr( $rule['time_to'] ?? '' ); ?>"></label>
		</div>
		<div class="csl-chips" role="group" aria-label="<?php esc_attr_e( 'Weekdays', 'clean-short-links' ); ?>">
			<?php
			for ( $d = 1; $d <= 7; $d++ ) :
				$wd = $wp_locale ? $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $d % 7 ) ) : (string) $d;
				?>
				<label class="csl-chip"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[days][]" value="<?php echo esc_attr( (string) $d ); ?>" <?php checked( in_array( $d, array_map( 'intval', (array) ( $rule['days'] ?? array() ) ), true ) ); ?>><span><?php echo esc_html( $wd ); ?></span></label>
			<?php endfor; ?>
			<span class="csl-help"><?php esc_html_e( 'None ticked = every day', 'clean-short-links' ); ?></span>
		</div>
		<div class="csl-rule-target">
			<span class="csl-field-label"><?php esc_html_e( 'Leads to', 'clean-short-links' ); ?></span>
			<?php target_picker( $n . '[target]', $rule['target'] ?? '', 'csl-rule-target-' . $i ); ?>
		</div>
	</fieldset>
	<?php
}

/**
 * One variant: device, operating system, screen width and target.
 *
 * @param int|string $i Index.
 * @param array      $v Variant.
 */
function variant_row( $i, array $v ) {
	$n       = 'meta[variants][' . $i . ']';
	$devices = array(
		''        => __( 'Any device', 'clean-short-links' ),
		'mobile'  => __( 'Phone', 'clean-short-links' ),
		'tablet'  => __( 'Tablet', 'clean-short-links' ),
		'desktop' => __( 'Computer', 'clean-short-links' ),
	);
	$systems = array(
		''        => __( 'Any system', 'clean-short-links' ),
		'ios'     => 'iOS / iPadOS',
		'android' => 'Android',
		'windows' => 'Windows',
		'macos'   => 'macOS',
		'linux'   => __( 'Linux / ChromeOS', 'clean-short-links' ),
	);
	?>
	<fieldset class="csl-rule csl-variant">
		<legend class="screen-reader-text"><?php esc_html_e( 'Variant', 'clean-short-links' ); ?></legend>
		<div class="csl-rule-head">
			<span class="csl-rule-no"></span>
			<strong class="csl-variant-title"><?php esc_html_e( 'When', 'clean-short-links' ); ?></strong>
			<button type="button" class="csl-icon-link csl-variant-up" title="<?php esc_attr_e( 'Move up', 'clean-short-links' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Move up', 'clean-short-links' ); ?></span></button>
			<button type="button" class="csl-icon-link csl-variant-remove" title="<?php esc_attr_e( 'Remove variant', 'clean-short-links' ); ?>"><?php the_icon( 'trash' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Remove variant', 'clean-short-links' ); ?></span></button>
		</div>
		<div class="csl-rule-grid">
			<label class="csl-field"><span><?php esc_html_e( 'Device', 'clean-short-links' ); ?></span>
				<select name="<?php echo esc_attr( $n ); ?>[device]">
					<?php foreach ( $devices as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $v['device'] ?? '', $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></label>
			<label class="csl-field"><span><?php esc_html_e( 'Operating system', 'clean-short-links' ); ?></span>
				<select name="<?php echo esc_attr( $n ); ?>[os]">
					<?php foreach ( $systems as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $v['os'] ?? '', $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></label>
			<label class="csl-field"><span><?php esc_html_e( 'Screen from (px)', 'clean-short-links' ); ?></span><input type="number" min="0" max="10000" step="1" name="<?php echo esc_attr( $n ); ?>[min_w]" value="<?php echo esc_attr( ! empty( $v['min_w'] ) ? (string) $v['min_w'] : '' ); ?>" placeholder="–"></label>
			<label class="csl-field"><span><?php esc_html_e( 'Screen up to (px)', 'clean-short-links' ); ?></span><input type="number" min="0" max="10000" step="1" name="<?php echo esc_attr( $n ); ?>[max_w]" value="<?php echo esc_attr( ! empty( $v['max_w'] ) ? (string) $v['max_w'] : '' ); ?>" placeholder="–"></label>
		</div>
		<div class="csl-rule-target">
			<span class="csl-field-label"><?php esc_html_e( 'Leads to', 'clean-short-links' ); ?></span>
			<?php target_picker( $n . '[target]', $v['target'] ?? '', 'csl-variant-target-' . $i ); ?>
		</div>
	</fieldset>
	<?php
}

/**
 * Card: other targets by device, operating system and screen width.
 *
 * @param array $link Link.
 */
function variants_card( array $link ) {
	card_open( 'csl-sec-variants', 'split', __( 'Different targets by device and screen', 'clean-short-links' ), __( 'The first variant that fits the visitor decides – for the main target; rules by date and time come first. Device and system are recognised on the server and never stored. Screen widths are only known to the browser: such links show a tiny page that forwards at once.', 'clean-short-links' ), '', fold( (bool) $link['meta']['variants'], $link['meta']['variants'] ? '' : __( 'None', 'clean-short-links' ) ) );
	?>
	<div class="csl-variants">
		<?php
		foreach ( $link['meta']['variants'] as $i => $v ) {
			variant_row( $i, $v );
		}
		?>
	</div>
	<template id="csl-variant-template"><?php variant_row( '__i__', array() ); ?></template>
	<button type="button" class="button csl-btn csl-variant-add"><?php the_icon( 'plus' ); ?><?php esc_html_e( 'Add variant', 'clean-short-links' ); ?></button>
	<p class="csl-help"><?php esc_html_e( 'Examples: phones with iOS to the App Store, Android to Google Play; screens up to 600 px to the mobile page.', 'clean-short-links' ); ?></p>
	<?php
	card_close();
}

/**
 * Card: further domains of the network the link is also offered on.
 *
 * @param array $link Link.
 */
function hosts_card( array $link ) {
	$hosts = offer_hosts();
	if ( ! $hosts || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	$routed = array();
	if ( $link['id'] ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Routes table of this plugin.
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT host FROM %i WHERE blog_id = %d AND link_id = %d AND kind = 'main'", routes_table(), get_current_blog_id(), $link['id'] ) ) as $h ) {
			$routed[ $h ] = true;
		}
	}
	list( $p ) = prefixes();
	$chosen    = array_values( array_intersect( $link['meta']['hosts'], array_keys( $hosts ) ) );
	$any_taken = false;
	foreach ( $chosen as $h ) {
		$any_taken = $any_taken || ( $link['id'] && empty( $routed[ $h ] ) );
	}
	card_open( 'csl-sec-hosts', 'network', __( 'Further domains', 'clean-short-links' ), __( 'Offer the same short link on other domains of the network – for example on a short domain. Visits are counted here, on this site.', 'clean-short-links' ), '', fold( $any_taken, $chosen ? implode( ', ', $chosen ) : __( 'Only this site', 'clean-short-links' ) ) );
	?>
	<div class="csl-hosts">
		<?php foreach ( $hosts as $host => $h ) : ?>
			<?php
			$on    = in_array( $host, $link['meta']['hosts'], true );
			$taken = $on && $link['id'] && empty( $routed[ $host ] );
			?>
			<label class="csl-host<?php echo $taken ? ' is-taken' : ''; ?>">
				<input type="checkbox" name="meta[hosts][]" value="<?php echo esc_attr( $host ); ?>" <?php checked( $on ); ?>>
				<span class="csl-host-text">
					<strong><span class="csl-host-pre"><?php echo esc_html( $host . '/' . ( empty( $h['alias'] ) && empty( $h['short'] ) ? $p . '/' : '' ) ); ?></span><span class="csl-host-slug"><?php echo esc_html( '' !== $link['slug'] ? $link['slug'] : '…' ); ?></span></strong>
						<small>
							<?php echo esc_html( empty( $h['alias'] ) ? $h['name'] : __( 'Subdomain without a site', 'clean-short-links' ) ); ?>
						<?php if ( $h['short'] ) : ?>
							<span class="csl-badge csl-badge-soft"><?php esc_html_e( 'Short domain', 'clean-short-links' ); ?></span>
						<?php endif; ?>
						<?php if ( $taken ) : ?>
							<span class="csl-host-warn"><?php esc_html_e( 'This short address is already taken there – please choose another one.', 'clean-short-links' ); ?></span>
						<?php endif; ?>
					</small>
				</span>
			</label>
		<?php endforeach; ?>
	</div>
	<div class="csl-hosts-msg" aria-live="polite" hidden>
		<p class="csl-host-warn"></p>
		<p class="csl-hosts-alts"><span><?php esc_html_e( 'Free on all chosen domains:', 'clean-short-links' ); ?></span></p>
	</div>
	<?php if ( current_user_can( 'manage_network_options' ) ) : ?>
		<p class="csl-help"><?php esc_html_e( 'A short domain is a site of the network with its own short domain. Mark it in the network settings of the short links.', 'clean-short-links' ); ?></p>
	<?php endif; ?>
	<?php
	card_close();
}

/**
 * Choice of the address a code is made for: the short link or one of its locations.
 *
 * The Wallet addresses of the entries whose card is offered are listed too.
 *
 * @param array  $urls    Short URLs of the link.
 * @param string $for     qr or nfc.
 * @param int    $link_id Link ID (finds the cards for the Wallet entries), 0 for none.
 */
function code_for_select( array $urls, $for, $link_id = 0 ) {
	$wallet = wallet_code_entries( $urls, (int) $link_id, $for );
	if ( ! $urls['places'] && ! $wallet ) {
		return;
	}
	$opt = function ( $label, array $u, $slug, $selected = false, $value = null ) use ( $for ) {
		printf(
			'<option value="%1$s" data-url="%2$s" data-upper="%3$s" data-print="%4$s" data-slug="%5$s"%6$s>%7$s</option>',
			esc_attr( $value ?? $slug ),
			esc_attr( 'nfc' === $for ? $u['nfc'] : $u['qr'] ),
			esc_attr( $u['qr_upper'] ),
			esc_attr( preg_replace( '#^https?://#', '', $u['link'] ) ),
			esc_attr( $slug ),
			$selected ? ' selected' : '',
			esc_html( $label )
		);
	};
	?>
	<label class="csl-field csl-code-for"><span><?php esc_html_e( 'Code for', 'clean-short-links' ); ?></span>
		<select data-code-for="<?php echo esc_attr( $for ); ?>">
			<?php
			$opt( __( 'The short link itself', 'clean-short-links' ), $urls, '', true );
			foreach ( $urls['places'] as $pl ) {
				/* translators: %s: name of a location */
				$opt( sprintf( __( 'Location: %s', 'clean-short-links' ), $pl['name'] ), $pl, $pl['slug'] );
			}
			foreach ( $wallet as $w ) {
				// The Wallet address is both the code and what is printed under it.
				$opt( $w[0], array( 'nfc' => $w[1], 'qr' => $w[1], 'qr_upper' => $w[2], 'link' => $w[1] ), 'wallet-' . basename( (string) wp_parse_url( $w[1], PHP_URL_PATH ) ), false, 'wallet:' . $w[3] );
			}
			?>
		</select>
	</label>
	<?php
}

/**
 * One location row.
 *
 * @param int|string $i   Index.
 * @param array      $pl  Location (key, name).
 * @param array|null $u   Its addresses, null for a new row.
 */
function place_row( $i, array $pl, $u = null ) {
	$n = 'meta[places][' . $i . ']';
	?>
	<div class="csl-place">
		<input type="hidden" name="<?php echo esc_attr( $n ); ?>[key]" value="<?php echo esc_attr( $pl['key'] ?? '' ); ?>">
		<label class="csl-field csl-grow"><span class="screen-reader-text"><?php esc_html_e( 'Name of the location', 'clean-short-links' ); ?></span>
			<input type="text" name="<?php echo esc_attr( $n ); ?>[name]" value="<?php echo esc_attr( $pl['name'] ?? '' ); ?>" maxlength="60" placeholder="<?php esc_attr_e( 'e.g. Poster at the station', 'clean-short-links' ); ?>"></label>
		<button type="button" class="csl-icon-link csl-place-remove" title="<?php esc_attr_e( 'Remove location', 'clean-short-links' ); ?>"><?php the_icon( 'trash' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Remove location', 'clean-short-links' ); ?></span></button>
		<?php if ( $u ) : ?>
			<div class="csl-place-urls"><?php copy_field( $u['link'] ); ?></div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Card: locations – one target, but every poster, flyer or tag gets an address of its own.
 *
 * @param array $link Link.
 * @param array $urls Short URLs.
 */
function places_card( array $link, array $urls ) {
	card_open( 'csl-sec-places', 'pin', __( 'Locations', 'clean-short-links' ), __( 'Several posters, flyers or tags for the same target: each location gets an address of its own, the statistics show which one is used how often. Target, rules and variants stay shared.', 'clean-short-links' ), '', fold( (bool) $link['meta']['places'], $link['meta']['places'] ? '' : __( 'None', 'clean-short-links' ) ) );
	?>
	<div class="csl-places">
		<?php
		foreach ( $link['meta']['places'] as $i => $pl ) {
			place_row( $i, $pl, $urls['places'][ $pl['key'] ] ?? null );
		}
		?>
	</div>
	<template id="csl-place-template"><?php place_row( '__i__', array() ); ?></template>
	<button type="button" class="button csl-btn csl-place-add"><?php the_icon( 'plus' ); ?><?php esc_html_e( 'Add location', 'clean-short-links' ); ?></button>
	<?php /* translators: %s: example address */ ?>
	<p class="csl-help"><?php echo esc_html( sprintf( __( 'Addresses look like %s and keep working when you rename the location. QR code and NFC tag can be made for each location below.', 'clean-short-links' ), '…/' . $link['slug'] . '-bahnhof' ) ); ?></p>
	<?php
	card_close();
}

/**
 * Card: NFC tag – write the short link onto a sticker or card.
 *
 * @param array $urls    Short URLs.
 * @param int   $link_id Link ID.
 */
function nfc_card( array $urls, $link_id = 0 ) {
	card_open( 'csl-sec-nfc', 'nfc', __( 'NFC tag', 'clean-short-links' ), __( 'Stickers, cards or key rings with NFC: phones open the short link when they touch the tag – iPhone and Android, without an app. Visits count as NFC tag. Tags with a Wallet address open the guest page, where visitors add the card to Apple Wallet.', 'clean-short-links' ), '', fold( false ) );
	code_for_select( $urls, 'nfc', (int) $link_id );
	?>
	<?php /* translators: %d: number of characters */ ?>
	<div class="csl-nfc" data-chars="<?php esc_attr_e( '%d characters – fits on every common tag (NTAG213 holds about 130).', 'clean-short-links' ); ?>" data-long="<?php esc_attr_e( '%d characters – please use a tag with more memory (NTAG215 or NTAG216).', 'clean-short-links' ); ?>">
		<span class="csl-copy csl-nfc-address"><code><?php echo esc_html( preg_replace( '#^https?://#', '', $urls['nfc'] ) ); ?></code><button type="button" class="csl-copy-btn" data-copy="<?php echo esc_attr( $urls['nfc'] ); ?>" title="<?php esc_attr_e( 'Copy', 'clean-short-links' ); ?>"><?php the_icon( 'copy' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Copy', 'clean-short-links' ); ?></span></button></span>
		<p class="csl-help csl-nfc-size"></p>
		<div class="csl-nfc-write" hidden>
			<button type="button" class="button button-primary csl-btn csl-nfc-go"><?php the_icon( 'nfc' ); ?><?php esc_html_e( 'Write to NFC tag', 'clean-short-links' ); ?></button>
			<label class="csl-check"><input type="checkbox" class="csl-nfc-lock"> <?php esc_html_e( 'Lock the tag afterwards (cannot be changed again)', 'clean-short-links' ); ?></label>
			<p class="csl-nfc-status" aria-live="polite"></p>
		</div>
		<p class="csl-help csl-nfc-other"><?php esc_html_e( 'Writing directly works in Chrome on Android. On an iPhone or in other browsers, copy the address and write it with an NFC app as a URL (link) record.', 'clean-short-links' ); ?></p>
	</div>
	<?php
	card_close();
}

/**
 * Radio buttons as a segmented control for the QR designer.
 *
 * @param string $key     Design key.
 * @param array  $options Value => label.
 */
function qr_segment( $key, array $options ) {
	echo '<span class="csl-segment csl-segment-sm">';
	foreach ( $options as $value => $label ) {
		printf(
			'<label><input type="radio" name="csl-qr-%1$s" data-qr="%1$s" value="%2$s"><span>%3$s</span></label>',
			esc_attr( $key ),
			esc_attr( $value ),
			esc_html( $label )
		);
	}
	echo '</span>';
}

/**
 * Rules from a calendar: upload an .ics file or enter a calendar address.
 *
 * @param array $link Link.
 */
function calendar_box( array $link ) {
	$m = $link['meta'];
	?>
	<details class="csl-calendar" <?php echo '' !== $m['ical_url'] ? 'open' : ''; ?>>
		<summary><?php the_icon( 'calendar' ); ?><?php esc_html_e( 'Rules from a calendar', 'clean-short-links' ); ?></summary>
		<p class="csl-help"><?php esc_html_e( 'Every event becomes a rule: its time decides when, the link of the event (URL field or first link in the description) where to. Weekly and daily events keep their weekdays and times. Rules you entered by hand stay untouched; calendar rules are replaced on every import.', 'clean-short-links' ); ?></p>
		<div class="csl-row">
			<label class="csl-field"><span><?php esc_html_e( 'iCal file (.ics)', 'clean-short-links' ); ?></span><input type="file" name="ical_file" accept=".ics,text/calendar"></label>
			<label class="csl-field csl-grow"><span><?php esc_html_e( 'or calendar address – fetched again twice a day', 'clean-short-links' ); ?></span><input type="url" name="meta[ical_url]" class="csl-wide" value="<?php echo esc_attr( $m['ical_url'] ); ?>" placeholder="https://… or webcal://…"></label>
		</div>
		<label class="csl-field" for="csl-ical-default"><span><?php esc_html_e( 'Target of events without a link', 'clean-short-links' ); ?></span></label>
		<?php target_picker( 'meta[ical_default]', $m['ical_default'], 'csl-ical-default' ); ?>
		<span class="csl-help"><?php esc_html_e( 'Empty = the target of this short link.', 'clean-short-links' ); ?></span>
		<p class="csl-inline">
			<button type="submit" name="ical_import" value="1" class="button csl-btn"><?php the_icon( 'import' ); ?><?php esc_html_e( 'Import now', 'clean-short-links' ); ?></button>
			<?php if ( $m['ical_at'] ) : ?>
				<span class="csl-help">
					<?php
					/* translators: 1: time span, e.g. "2 hours", 2: number of rules */
					echo esc_html( sprintf( _n( 'Last import %1$s ago: %2$d rule.', 'Last import %1$s ago: %2$d rules.', (int) $m['ical_count'], 'clean-short-links' ), human_time_diff( $m['ical_at'] ), (int) $m['ical_count'] ) );
					if ( '' !== $m['ical_error'] ) {
						/* translators: %s: error message */
						echo ' ' . esc_html( sprintf( __( 'Last attempt failed: %s', 'clean-short-links' ), $m['ical_error'] ) );
					}
					?>
				</span>
			<?php endif; ?>
		</p>
	</details>
	<?php
}

/**
 * Result of the last link check, for the header of the edit screen.
 *
 * @param array $link Link.
 */
function check_line( array $link ) {
	$c     = $link['check'];
	$check = wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_check&id=' . $link['id'] ), 'clean_short_links_check_' . $link['id'] );
	$names = array(
		'ok'      => __( 'Link check: everything reachable', 'clean-short-links' ),
		'warning' => __( 'Link check: please have a look', 'clean-short-links' ),
		'broken'  => __( 'Link check: a target is not reachable', 'clean-short-links' ),
		''        => __( 'Not checked yet', 'clean-short-links' ),
	);
	echo '<div class="csl-check-line csl-check-' . esc_attr( '' !== $c['status'] ? $c['status'] : 'none' ) . '">';
	echo '<span class="csl-badge csl-badge-check">' . icon( 'shield' ) . esc_html( $names[ $c['status'] ] ?? $names[''] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from icon().
	if ( $c['at'] ) {
		/* translators: %s: time span, e.g. "3 hours" */
		echo ' <small>' . esc_html( sprintf( __( '%s ago', 'clean-short-links' ), human_time_diff( $c['at'] ) ) ) . '</small>';
	}
	if ( ! empty( $c['since'] ) ) {
		$days = (int) site_settings()['gone_days'];
		$gone = 'gone' === unreachable( $link, time(), $days );
		/* translators: 1: time span, e.g. "3 days", 2: number of days */
		$text = $gone ? sprintf( __( 'Unreachable for %1$s – that is %2$d days or more, so the link counts as permanently unreachable and answers “gone”.', 'clean-short-links' ), human_time_diff( $c['since'] ), $days ) : sprintf( __( 'Unreachable for %1$s – visitors get “temporarily unavailable” or the fallback; after %2$d days without a break it counts as permanently unreachable.', 'clean-short-links' ), human_time_diff( $c['since'] ), $days );
		echo '<span class="csl-check-since">' . esc_html( $text ) . '</span>';
	}
	echo ' <a class="csl-link-ext" href="' . esc_url( $check ) . '">' . esc_html__( 'Check now', 'clean-short-links' ) . '</a>';
	$problems = array_filter( $c['items'], fn( $i ) => 'ok' !== ( $i['status'] ?? 'ok' ) );
	if ( $problems ) {
		echo '<ul class="csl-check-list">';
		foreach ( $problems as $item ) {
			$what = 'self' === $item['role'] ? __( 'Short link', 'clean-short-links' ) : ( 'main' === $item['role'] ? __( 'Target', 'clean-short-links' ) : ( 'fallback' === $item['role'] ? __( 'Fallback', 'clean-short-links' ) : $item['role'] ) );
			$why  = '' !== $item['message'] ? $item['message'] : ( $item['code'] ? 'HTTP ' . $item['code'] : '' );
			echo '<li><strong>' . esc_html( $what ) . ':</strong> ' . esc_html( 'self' === $item['role'] ? preg_replace( '#^https?://#', '', $item['target'] ) : target_label( $item['target'] ) ) . ' – ' . esc_html( $why ) . '</li>';
		}
		echo '</ul>';
	}
	echo '</div>';
}

/**
 * Label of a referrer entry in the statistics: a host, a channel ("@ig") or none.
 *
 * @param string     $key  Stored value.
 * @param array|null $link Link, for the names of its locations.
 * @return string
 */
function referrer_label( $key, $link = null ) {
	if ( '' === $key ) {
		return __( 'direct or app', 'clean-short-links' );
	}
	if ( '~' === $key ) {
		return __( 'other websites', 'clean-short-links' );
	}
	if ( 0 === strpos( $key, '@p:' ) ) {
		$name = substr( $key, 3 );
		foreach ( (array) ( $link['meta']['places'] ?? array() ) as $pl ) {
			$name = $pl['key'] === $name ? $pl['name'] : $name;
		}
		/* translators: %s: name of a location, e.g. "Poster at the station" */
		return sprintf( __( 'Location: %s', 'clean-short-links' ), $name );
	}
	if ( 0 === strpos( $key, '@' ) ) {
		$name = channels()[ substr( $key, 1 ) ] ?? substr( $key, 1 );
		/* translators: %s: channel name, e.g. Instagram */
		return sprintf( __( 'Channel: %s', 'clean-short-links' ), $name );
	}
	return $key;
}

/**
 * Sharing and social media: preview, share links, channel addresses and options.
 *
 * @param array $link Link (id 0 for a new one).
 */
function social_card( array $link ) {
	$s       = site_settings();
	$meta    = $link['meta'];
	$data    = $link['id'] ? preview_data( $link, $link['target'] ) : null;
	$own     = (bool) preg_match( '#^https?://#', $link['target'] );
	$img_id  = (int) $meta['social']['image'];
	$img_url = $img_id ? wp_get_attachment_image_url( $img_id, 'medium' ) : '';
	$shared = '' !== $meta['social']['title'] || '' !== $meta['social']['description'] || $img_id || $meta['channels'] || $meta['bio'] || $meta['permanent'];
	card_open( 'csl-sec-social', 'share', __( 'Sharing and social media', 'clean-short-links' ), __( 'How the link looks when shared, where you share it and how visits are labelled.', 'clean-short-links' ), '', fold( $shared, $shared ? '' : __( 'As the target shows itself', 'clean-short-links' ) ) );
	?>
		<div class="csl-social-grid">
			<div>
				<span class="csl-field-label"><?php esc_html_e( 'Link preview', 'clean-short-links' ); ?></span>
				<?php if ( $data ) : ?>
					<div class="csl-og">
						<?php if ( '' !== $data['image'] ) : ?>
							<img src="<?php echo esc_url( $data['image'] ); ?>" alt="">
						<?php endif; ?>
						<div class="csl-og-text">
							<small><?php echo esc_html( preg_replace( '#^https?://(www\.)?([^/]+).*$#', '$2', $data['url'] ) ); ?></small>
							<strong><?php echo esc_html( $data['title'] ); ?></strong>
							<?php if ( '' !== $data['description'] ) : ?>
								<span><?php echo esc_html( wp_trim_words( $data['description'], 24, '…' ) ); ?></span>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
				<p class="csl-help csl-social-from-post">
					<?php
					if ( $data && 'post' === $data['source'] ) {
						$pid = target_post_id( $link['target'] );
						esc_html_e( 'Title, excerpt and featured image come straight from the content – change them there, nothing to maintain twice.', 'clean-short-links' );
						if ( $pid && current_user_can( 'edit_post', $pid ) ) {
							echo ' <a href="' . esc_url( (string) get_edit_post_link( $pid ) ) . '">' . esc_html__( 'Edit content', 'clean-short-links' ) . '</a>';
						}
					} elseif ( $data && 'site' === $data['source'] ) {
						esc_html_e( 'Name, tagline and icon of the site.', 'clean-short-links' );
					} else {
						esc_html_e( 'For posts and pages the preview comes straight from the content: title, excerpt and featured image.', 'clean-short-links' );
					}
					?>
				</p>
				<div class="csl-social-own" <?php echo $own ? '' : 'hidden'; ?>>
					<p class="csl-help"><?php esc_html_e( 'For an address outside the site you can set the preview yourself. Leave it empty and networks read the target page as usual.', 'clean-short-links' ); ?></p>
					<label class="csl-field"><span><?php esc_html_e( 'Title', 'clean-short-links' ); ?></span><input type="text" name="meta[social][title]" class="csl-wide" maxlength="120" value="<?php echo esc_attr( $meta['social']['title'] ); ?>"></label>
					<label class="csl-field"><span><?php esc_html_e( 'Description', 'clean-short-links' ); ?></span><textarea name="meta[social][description]" class="csl-wide" rows="2" maxlength="300"><?php echo esc_textarea( $meta['social']['description'] ); ?></textarea></label>
					<div class="csl-social-image">
						<input type="hidden" name="meta[social][image]" value="<?php echo esc_attr( (string) $img_id ); ?>">
						<img src="<?php echo esc_url( (string) $img_url ); ?>" alt="" <?php echo $img_url ? '' : 'hidden'; ?>>
						<button type="button" class="button csl-btn csl-social-pick"><?php esc_html_e( 'Image from the media library …', 'clean-short-links' ); ?></button>
						<button type="button" class="button-link csl-social-clear" <?php echo $img_id ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove image', 'clean-short-links' ); ?></button>
					</div>
				</div>
			</div>
			<?php if ( $link['id'] ) : ?>
				<div>
					<span class="csl-field-label"><?php esc_html_e( 'Share', 'clean-short-links' ); ?></span>
					<div class="csl-share">
						<?php foreach ( share_links( short_urls( $link )['short'], $data ? $data['title'] : $link['title'] ) as $name => $href ) : ?>
							<a class="button csl-btn" href="<?php echo esc_url( $href ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $name ); ?></a>
						<?php endforeach; ?>
					</div>
					<span class="csl-help"><?php esc_html_e( 'Opens the network’s own share page – no scripts, no tracking.', 'clean-short-links' ); ?></span>
				</div>
			<?php endif; ?>
		</div>

		<div class="csl-sub">
			<span class="csl-field-label"><?php esc_html_e( 'Channel addresses', 'clean-short-links' ); ?></span>
			<div class="csl-chips">
				<?php foreach ( channels() as $key => $name ) : ?>
					<label class="csl-chip"><input type="checkbox" name="meta[channels][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $meta['channels'], true ) ); ?>><span><?php echo esc_html( $name ); ?></span></label>
				<?php endforeach; ?>
			</div>
			<?php
			$chs = $link['id'] ? channel_slugs( $link['id'], $link['slug'] ) : array();
			if ( $chs ) :
				list( $p ) = prefixes();
				?>
				<div class="csl-channel-urls">
					<?php foreach ( $chs as $cs => $key ) : ?>
						<?php copy_field( home_url( '/' . $p . '/' . $cs ), channels()[ $key ] ?? $key ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php /* translators: %s: example address */ ?>
			<span class="csl-help"><?php echo esc_html( sprintf( __( 'Each channel gets its own address, e.g. %s – the statistics then show which channel brings how many visitors, without cookies.', 'clean-short-links' ), '…/' . ( '' !== $link['slug'] ? $link['slug'] : 'blue-couch' ) . '-ig' ) ); ?></span>
		</div>

		<div class="csl-sub">
			<?php
			/* translators: %s: example of the added parameters */
			toggle( 'meta[utm]', ! empty( $meta['utm'] ) || ( ! $link['id'] && ! empty( $s['utm_default'] ) ), __( 'Add UTM parameters', 'clean-short-links' ), sprintf( __( 'For the statistics of the target page, e.g. %s. Taken from the short link, the channel and QR codes – parameters the target already has stay untouched.', 'clean-short-links' ), 'utm_source=ig&utm_medium=social&utm_campaign=' . ( '' !== $link['slug'] ? $link['slug'] : 'blue-couch' ) ) );
			?>
		</div>
		<div class="csl-sub">
			<?php toggle( 'meta[permanent]', ! empty( $meta['permanent'] ), __( 'Permanent redirect (301)', 'clean-short-links' ), __( 'For links that point to one page for good, e.g. an old address that moved. Search engines then pass its weight on to the target. Only used without time window, rules and limit – otherwise the link redirects temporarily. Browsers remember a 301, so repeat visits are not counted.', 'clean-short-links' ) ); ?>
		</div>
		<div class="csl-sub">
			<?php if ( ! empty( $s['bio_enabled'] ) ) : ?>
				<?php
				list( $p ) = prefixes();
				/* translators: %s: address of the link-in-bio page */
				toggle( 'meta[bio]', ! empty( $meta['bio'] ), __( 'Show on the link-in-bio page', 'clean-short-links' ), sprintf( __( 'A button on %s – labelled with the title of this short link, otherwise of the content it leads to.', 'clean-short-links' ), preg_replace( '#^https?://#', '', home_url( '/' . $p . '/' . $s['bio_slug'] ) ) ) );
				?>
				<label class="csl-field csl-bio-order"><span><?php esc_html_e( 'Position', 'clean-short-links' ); ?></span><input type="number" name="meta[bio_order]" class="csl-num-input" value="<?php echo esc_attr( (string) $meta['bio_order'] ); ?>"></label>
			<?php else : ?>
				<input type="hidden" name="meta[bio]" value="<?php echo esc_attr( (string) $meta['bio'] ); ?>">
				<input type="hidden" name="meta[bio_order]" value="<?php echo esc_attr( (string) $meta['bio_order'] ); ?>">
				<span class="csl-help"><?php esc_html_e( 'A link-in-bio page for Instagram and other profiles can be switched on in the settings.', 'clean-short-links' ); ?> <a href="<?php echo esc_url( admin_page_url( 'settings' ) . '#csl-sec-social' ); ?>"><?php esc_html_e( 'Settings', 'clean-short-links' ); ?></a></span>
			<?php endif; ?>
		</div>
	<?php
	card_close();
}

/**
 * The invitation links of a main link: generator and list.
 *
 * @param array $link Main link.
 */
function invites_card( array $link ) {
	$all    = invites( $link['id'] );
	$groups = array();
	foreach ( $all as $inv ) {
		$groups[ $inv['title'] ][] = $inv;
	}
	$now = time();
	card_open( 'csl-sec-invites', 'tag', __( 'Invitation links', 'clean-short-links' ), __( 'Personal links that lead where this short link leads – each with its own hard-to-guess address, an optional limit and expiry. Create them group by group, e.g. 10 links for the family with one visit each.', 'clean-short-links' ), '', fold( (bool) child_ids( $link['id'] ), __( 'None', 'clean-short-links' ) ) );
	?>
		<div class="csl-invite-gen">
			<label class="csl-field"><span><?php esc_html_e( 'Group', 'clean-short-links' ); ?></span><input type="text" name="invite_group" placeholder="<?php esc_attr_e( 'e.g. Family', 'clean-short-links' ); ?>"></label>
			<label class="csl-field"><span><?php esc_html_e( 'How many', 'clean-short-links' ); ?></span><input type="number" name="invite_count" min="1" max="500" value="10" class="csl-num-input"></label>
			<label class="csl-field"><span><?php esc_html_e( 'Visits each', 'clean-short-links' ); ?></span><input type="number" name="invite_clicks" min="0" value="1" class="csl-num-input"></label>
			<label class="csl-field"><span><?php esc_html_e( 'Expires', 'clean-short-links' ); ?></span><input type="datetime-local" name="invite_ends"></label>
			<button type="submit" name="invite_generate" value="1" class="button csl-btn"><?php the_icon( 'plus' ); ?><?php esc_html_e( 'Create invitation links', 'clean-short-links' ); ?></button>
		</div>
		<span class="csl-help"><?php esc_html_e( '0 visits = unlimited. Without an expiry the invitations end with this short link. Creating them also saves the short link.', 'clean-short-links' ); ?></span>
		<?php if ( $all ) : ?>
			<?php foreach ( $groups as $group => $list ) : ?>
				<?php
				$used = count( array_filter( $list, fn( $i ) => $i['clicks'] > 0 ) );
				$urls = array_map( fn( $i ) => short_urls( $i )['link'], $list );
				?>
				<div class="csl-invite-group">
					<div class="csl-invite-head">
						<h3><?php echo esc_html( $group ); ?></h3>
						<?php /* translators: 1: number used, 2: number of invitations */ ?>
						<span class="csl-badge csl-badge-soft"><?php echo esc_html( sprintf( __( '%1$d of %2$d used', 'clean-short-links' ), $used, count( $list ) ) ); ?></span>
						<button type="button" class="button csl-btn csl-copy-btn" data-copy="<?php echo esc_attr( implode( "\n", $urls ) ); ?>"><?php the_icon( 'copy' ); ?><?php esc_html_e( 'Copy all', 'clean-short-links' ); ?></button>
					</div>
					<table class="csl-invites">
						<tbody>
						<?php foreach ( $list as $inv ) : ?>
							<?php $ist = link_state( $inv, $now ); ?>
							<tr>
								<td><?php copy_field( short_urls( $inv )['link'] ); ?></td>
								<td class="csl-num"><?php echo esc_html( $inv['max_clicks'] ? $inv['clicks'] . ' / ' . $inv['max_clicks'] : (string) $inv['clicks'] ); ?></td>
								<td><span class="csl-badge csl-badge-<?php echo esc_attr( $ist ); ?>"><?php echo esc_html( state_label( $ist ) ); ?></span></td>
								<td><?php echo esc_html( $inv['ends_at'] ? wp_date( get_option( 'date_format' ), $inv['ends_at'] ) : '' ); ?></td>
								<td><a class="csl-icon-link csl-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_delete&id=' . $inv['id'] ), 'clean_short_links_delete_' . $inv['id'] ) ); ?>" title="<?php esc_attr_e( 'Delete', 'clean-short-links' ); ?>"><?php the_icon( 'trash' ); ?><span class="screen-reader-text"><?php esc_html_e( 'Delete', 'clean-short-links' ); ?></span></a></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endforeach; ?>
			<p><a class="csl-link-ext" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_invites_csv&id=' . $link['id'] ), 'clean_short_links_invites_' . $link['id'] ) ); ?>"><?php the_icon( 'download' ); ?><?php esc_html_e( 'Export all invitations as CSV', 'clean-short-links' ); ?></a></p>
		<?php endif; ?>
	<?php
	card_close();
}

/**
 * Add or edit a short link.
 */
function page_edit() {
	$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selects the link to edit.
	$link = $id ? link_by_id( $id ) : null;
	if ( $id && ! $link ) {
		echo '<div class="wrap csl-wrap"><h1>' . esc_html__( 'Short links', 'clean-short-links' ) . '</h1><p>' . esc_html__( 'This short link no longer exists.', 'clean-short-links' ) . '</p></div>';
		return;
	}
	if ( $link && $link['parent_id'] ) {
		echo '<div class="wrap csl-wrap"><h1>' . esc_html__( 'Invitation link', 'clean-short-links' ) . '</h1><p>' . esc_html__( 'Invitation links are managed with their main link.', 'clean-short-links' ) . ' <a href="' . esc_url( admin_page_url( 'edit', array( 'id' => $link['parent_id'] ) ) . '#csl-sec-invites' ) . '">' . esc_html__( 'Go to the main link', 'clean-short-links' ) . '</a></p></div>';
		return;
	}
	$for_post = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Prefills the target.
	$s        = site_settings();
	$link     = $link ? $link : array(
		'id'         => 0,
		'title'      => $for_post ? plain_post_title( $for_post ) : '',
		'target'     => $for_post ? 'post:' . $for_post : '',
		'slug'       => '',
		'qr_slug'    => '',
		'kind'       => default_kind( $for_post ? 'post:' . $for_post : '', $s ),
		'root'       => 0,
		'start_mode' => $for_post ? 'publish' : '',
		'starts_at'  => null,
		'ends_at'    => null,
		'fallback'   => '',
		'rules'      => array(),
		'qr'         => array(),
		'status'     => 'active',
		'max_clicks' => 0,
		'clicks'     => 0,
		'parent_id'  => 0,
		'meta'       => array_merge( clean_meta( array() ), array( 'hosts' => default_hosts() ) ),
		'check'      => array(
			'status' => '',
			'items'  => array(),
			'at'     => 0,
		),
	);
	if ( ! $link['id'] && '' === $link['slug'] ) {
		$link['slug'] = slug_for_hosts( 'random' === $link['kind'] ? unique_random_slug() : suggest_slug( $link['kind'], $link['title'] ), $link['meta']['hosts'] );
	}
	$urls          = $link['id'] ? short_urls( $link ) : null;
	list( $p, $q ) = prefixes();
	$home          = preg_replace( '#^https?://#', '', home_url( '/' ) );
	$st            = $link['id'] ? link_state( $link, time(), $s['gone_days'] ) : '';
	$now_result    = $link['id'] ? resolve( $link, new \DateTimeImmutable( 'now', wp_timezone() ), __NAMESPACE__ . '\\target_url', __NAMESPACE__ . '\\target_published' ) : null;
	$title         = $link['id'] ? ( '' !== $link['title'] ? $link['title'] : $link['slug'] ) : __( 'New short link', 'clean-short-links' );

	$sections = array(
		'csl-sec-target' => __( 'Target', 'clean-short-links' ),
		'csl-sec-slug'   => __( 'Short address', 'clean-short-links' ),
		'csl-sec-time'   => __( 'Time window', 'clean-short-links' ),
		'csl-sec-rules'  => __( 'Rules', 'clean-short-links' ),
		'csl-sec-social' => __( 'Sharing', 'clean-short-links' ),
	);
	$nc = is_nextcloud_link( $link );
	if ( $nc ) {
		// A Nextcloud link only has what the share does not settle: name, address, code, visits.
		$sections = array(
			'csl-sec-target' => __( 'Target', 'clean-short-links' ),
			'csl-sec-slug'   => __( 'Short address', 'clean-short-links' ),
			'csl-sec-qr'     => __( 'QR code', 'clean-short-links' ),
			'csl-sec-stats'  => __( 'Visits', 'clean-short-links' ),
		);
	} elseif ( $link['id'] ) {
		$sections['csl-sec-invites'] = __( 'Invitations', 'clean-short-links' );
		$sections['csl-sec-places']  = __( 'Locations', 'clean-short-links' );
		$sections['csl-sec-qr']      = __( 'QR code', 'clean-short-links' );
		$sections['csl-sec-nfc']     = __( 'NFC tag', 'clean-short-links' );
		if ( wallet_enabled() && function_exists( 'clean_mobile_connect_wallet_card' ) ) {
			$sections['csl-sec-wallet'] = __( 'Wallet card', 'clean-short-links' );
		}
		$sections['csl-sec-stats'] = __( 'Visits', 'clean-short-links' );
	}
	?>
	<div class="wrap csl-wrap">
		<h1 class="screen-reader-text"><?php echo esc_html( $link['id'] ? __( 'Edit short link', 'clean-short-links' ) : __( 'Add short link', 'clean-short-links' ) ); ?></h1>
		<?php
		hero(
			$title,
			$link['id'] ? state_label( $st ) : '',
			$st,
			function () use ( $urls ) {
				if ( $urls ) {
					?>
					<button type="button" class="button csl-btn csl-copy-btn" data-copy="<?php echo esc_attr( $urls['short'] ); ?>"><?php the_icon( 'copy' ); ?><?php esc_html_e( 'Copy short link', 'clean-short-links' ); ?></button>
					<a class="button csl-btn" href="<?php echo esc_url( $urls['short'] ); ?>" target="_blank" rel="noopener"><?php the_icon( 'external' ); ?><?php esc_html_e( 'Open', 'clean-short-links' ); ?></a>
					<?php
				}
				?>
				<a class="button csl-btn" href="<?php echo esc_url( admin_page_url( '' ) ); ?>"><?php esc_html_e( 'All short links', 'clean-short-links' ); ?></a>
				<?php
			},
			function () use ( $urls, $now_result, $link ) {
				if ( ! $urls ) {
					return;
				}
				echo '<div class="csl-hero-urls">';
				// The shortest address first, the others after it.
				copy_field( $urls['short'] );
				foreach ( array_merge( array( $urls['link'], $urls['root'] ), array_values( $urls['hosts'] ) ) as $other ) {
					if ( '' !== $other && $other !== $urls['short'] ) {
						copy_field( $other );
					}
				}
				echo '</div>';
				if ( $now_result && 302 === $now_result['status'] ) {
					echo '<p class="csl-now">' . icon( 'target' ) . esc_html__( 'Right now it leads to', 'clean-short-links' ) . ' <a href="' . esc_url( $now_result['url'] ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '#^https?://#', '', $now_result['url'] ) ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from icon().
					if ( 0 === strpos( $now_result['state'], 'rule-' ) ) {
						/* translators: %s: number of the rule */
						echo ' <span class="csl-badge csl-badge-soft">' . esc_html( sprintf( __( 'rule %s', 'clean-short-links' ), substr( $now_result['state'], 5 ) ) ) . '</span>';
					}
					echo '</p>';
				} elseif ( $now_result ) {
					/* translators: %d: HTTP status */
					echo '<p class="csl-now">' . icon( 'target' ) . esc_html( sprintf( __( 'Right now it answers with status %d.', 'clean-short-links' ), $now_result['status'] ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from icon().
				}
				if ( ! is_nextcloud_link( $link ) ) {
					check_line( $link );
				}
			}
		);
		action_notice();
		?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="csl-layout" id="csl-form" enctype="multipart/form-data">
			<?php wp_nonce_field( 'clean_short_links_save' ); ?>
			<?php // Pressing Enter in a field saves – it must not create invitations. ?>
			<button type="submit" class="csl-default-submit" tabindex="-1" aria-hidden="true"></button>
			<input type="hidden" name="action" value="clean_short_links_save">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $link['id'] ); ?>">
			<input type="hidden" name="qr_design" id="csl-qr-design" value="<?php echo esc_attr( wp_json_encode( $link['qr'] ? $link['qr'] : new \stdClass() ) ); ?>">

			<?php side_nav( $sections ); ?>

			<div class="csl-main">
				<?php if ( '' !== ( $link['meta']['nextcloud'] ?? '' ) ) : ?>
					<div class="notice notice-info inline"><p><?php the_icon( 'cloud' ); ?> <?php esc_html_e( 'This short link was made for a Nextcloud share. It ends with the share and is then deleted; for 60 days its address leads to Nextcloud, then it is free again.', 'clean-short-links' ); ?></p></div>
				<?php endif; ?>
				<?php card_open( 'csl-sec-target', 'target', __( 'Target', 'clean-short-links' ), $nc ? __( 'Target and end come from the share – change them in Nextcloud.', 'clean-short-links' ) : __( 'Where should the short link lead?', 'clean-short-links' ) ); ?>
					<?php if ( $nc ) : ?>
						<dl class="csl-facts">
							<dt><?php esc_html_e( 'Leads to', 'clean-short-links' ); ?></dt>
							<dd><a href="<?php echo esc_url( $link['target'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( preg_replace( '#^https?://#', '', $link['target'] ) ); ?></a></dd>
							<dt><?php esc_html_e( 'Expires', 'clean-short-links' ); ?></dt>
							<dd><?php echo esc_html( $link['ends_at'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $link['ends_at'] ) : __( 'Never – as long as the share exists', 'clean-short-links' ) ); ?></dd>
						</dl>
					<?php else : ?>
					<label class="csl-field" for="csl-target"><span><?php esc_html_e( 'Leads to', 'clean-short-links' ); ?></span></label>
					<?php target_picker( 'target', $link['target'], 'csl-target', true ); ?>
					<span class="csl-help"><?php esc_html_e( 'Posts and pages are followed by ID – the short link keeps working when their address changes.', 'clean-short-links' ); ?></span>
					<?php
					if ( $link['id'] ) {
						temp_line( $link );
					}
					?>
					<?php endif; ?>
					<div class="csl-sub">
						<label class="csl-field" for="csl-title"><span><?php esc_html_e( 'Title', 'clean-short-links' ); ?></span></label>
						<input type="text" id="csl-title" name="title" class="csl-wide" value="<?php echo esc_attr( $link['title'] ); ?>" placeholder="<?php esc_attr_e( 'Only for you, e.g. “Poster 725 years”', 'clean-short-links' ); ?>">
					</div>
				<?php card_close(); ?>

				<?php card_open( 'csl-sec-slug', 'tag', __( 'Short address', 'clean-short-links' ), __( 'How should the short link read?', 'clean-short-links' ) ); ?>
					<div class="csl-tiles csl-tiles-4" role="radiogroup" aria-label="<?php esc_attr_e( 'Kind of short address', 'clean-short-links' ); ?>" <?php echo $nc ? 'hidden' : ''; ?>>
						<?php
						tile( 'kind', 'random', 'random' === $link['kind'], 'shuffle', __( 'Random', 'clean-short-links' ), __( 'Short and unique, e.g. k7mq4', 'clean-short-links' ) );
						tile( 'kind', 'memorable', 'memorable' === $link['kind'], 'sparkle', __( 'Memorable', 'clean-short-links' ), __( 'Two words, e.g. blue-couch', 'clean-short-links' ) );
						tile( 'kind', 'title', 'title' === $link['kind'], 'type', __( 'From the title', 'clean-short-links' ), __( 'The first words of the title', 'clean-short-links' ) );
						tile( 'kind', 'custom', 'custom' === $link['kind'], 'pencil', __( 'My own', 'clean-short-links' ), __( 'Type whatever you like', 'clean-short-links' ) );
						?>
					</div>
					<div class="csl-sub">
						<label for="csl-slug" class="csl-field"><span><?php esc_html_e( 'Short address', 'clean-short-links' ); ?></span></label>
						<div class="csl-slug-row">
							<span class="csl-slug-input"><span class="csl-slug-pre"><?php echo esc_html( $home . ( is_short_site() ? '' : $p . '/' ) ); ?></span><input type="text" id="csl-slug" name="slug" value="<?php echo esc_attr( $link['slug'] ); ?>" data-original="<?php echo esc_attr( $link['slug'] ); ?>" data-id="<?php echo esc_attr( (string) $link['id'] ); ?>" maxlength="64" required autocomplete="off" spellcheck="false"></span>
							<button type="button" class="button csl-btn csl-reroll" <?php echo $nc ? 'hidden' : ''; ?>><?php the_icon( 'shuffle' ); ?><?php esc_html_e( 'New suggestion', 'clean-short-links' ); ?></button>
						</div>
						<p class="csl-slug-msg" aria-live="polite"></p>
						<?php if ( ! $nc ) : ?>
							<div class="csl-take" hidden>
								<p class="csl-take-who"></p>
								<ul class="csl-take-facts"></ul>
								<p class="csl-take-why" hidden></p>
								<label class="csl-take-ask"><input type="checkbox" name="take_slug" value="1" id="csl-take"> <strong><?php esc_html_e( 'Use this short address for this link anyway', 'clean-short-links' ); ?></strong></label>
								<div class="csl-take-how" hidden>
									<label><input type="radio" name="take_mode" value="permanent" checked> <?php esc_html_e( 'For good', 'clean-short-links' ); ?></label>
									<span class="csl-take-temp">
										<label><input type="radio" name="take_mode" value="temp"> <?php esc_html_e( 'For a while, until', 'clean-short-links' ); ?></label>
										<input type="datetime-local" name="take_until" aria-label="<?php esc_attr_e( 'Until', 'clean-short-links' ); ?>">
									</span>
									<p class="csl-help csl-take-note"></p>
								</div>
							</div>
						<?php endif; ?>
						<?php if ( $link['id'] ) : ?>
							<div class="csl-old-slug" hidden>
								<p><strong><?php /* translators: %s: old short address */ echo esc_html( sprintf( __( 'What happens to the old short address “%s”?', 'clean-short-links' ), $link['slug'] ) ); ?></strong></p>
								<label><input type="radio" name="old_slug" value="alias" checked> <?php esc_html_e( 'Keep it working as an additional address', 'clean-short-links' ); ?></label><br>
								<label><input type="radio" name="old_slug" value="retire"> <?php esc_html_e( 'Retire it – it then answers “gone” (410) and is never handed out again', 'clean-short-links' ); ?></label>
							</div>
						<?php endif; ?>
					</div>
					<?php $root_on = ! empty( $link['root'] ) || ( ! $link['id'] && ! empty( $s['root_default'] ) && 'random' !== $link['kind'] ); ?>
					<details class="csl-more" <?php echo ( $root_on && root_allowed() ) || '' !== $link['qr_slug'] ? 'open' : ''; ?> <?php echo $nc ? 'hidden' : ''; ?>>
					<summary><?php esc_html_e( 'More options', 'clean-short-links' ); ?></summary>
					<?php if ( root_allowed() ) : ?>
						<div class="csl-sub">
							<?php
							/* translators: %s: example of the short form */
							toggle( 'root', $root_on, sprintf( __( 'Also as short form %s', 'clean-short-links' ), $home . '…' ), __( 'Only works as long as the site has no content at that address – existing pages always win, the link with prefix keeps working.', 'clean-short-links' ), 'csl-root' );
							?>
							<p class="csl-root-msg" aria-live="polite"></p>
						</div>
					<?php endif; ?>
					<div class="csl-sub">
						<?php
						/* translators: %s: QR prefix */
						toggle( '', '' === $link['qr_slug'], sprintf( __( 'QR code uses the same short address (/%s/…)', 'clean-short-links' ), $q ), __( 'Switch off to give printed codes an address of their own.', 'clean-short-links' ), 'csl-qr-same' );
						?>
						<div class="csl-qr-slug-row" <?php echo '' === $link['qr_slug'] ? 'hidden' : ''; ?>>
							<span class="csl-slug-input"><span class="csl-slug-pre"><?php echo esc_html( $home . $q . '/' ); ?></span><input type="text" name="qr_slug" id="csl-qr-slug" value="<?php echo esc_attr( $link['qr_slug'] ); ?>" maxlength="64" autocomplete="off" spellcheck="false"></span>
						</div>
					</div>
					</details>
					<?php
					$aliases = $link['id'] ? link_aliases( $link['id'] ) : array();
					if ( $aliases ) :
						?>
						<div class="csl-sub">
							<span class="csl-field-label"><?php esc_html_e( 'Earlier short addresses', 'clean-short-links' ); ?></span>
							<ul class="csl-aliases">
								<?php foreach ( $aliases as $a ) : ?>
									<li><code><?php echo esc_html( $a->slug ); ?></code> <span class="csl-badge <?php echo 'alias' === $a->kind ? '' : 'csl-badge-expired'; ?>"><?php echo esc_html( 'alias' === $a->kind ? __( 'still works', 'clean-short-links' ) : __( 'retired', 'clean-short-links' ) ); ?></span>
										<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_alias&id=' . $link['id'] . '&slug=' . rawurlencode( $a->slug ) ), 'clean_short_links_alias_' . $link['id'] ) ); ?>"><?php esc_html_e( 'Release', 'clean-short-links' ); ?></a></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
				<?php card_close(); ?>

				<?php if ( ! $nc ) : ?>
				<?php $timed = '' !== $link['start_mode'] || $link['ends_at'] || '' !== $link['fallback'] || $link['max_clicks']; ?>
				<?php card_open( 'csl-sec-time', 'clock', __( 'Time window', 'clean-short-links' ), __( 'When should the short link work?', 'clean-short-links' ), '', fold( $timed, $timed ? '' : __( 'Right away, without an end', 'clean-short-links' ) ) ); ?>
					<div class="csl-tiles csl-tiles-3" role="radiogroup" aria-label="<?php esc_attr_e( 'Start', 'clean-short-links' ); ?>">
						<?php
						tile( 'start_mode', '', '' === $link['start_mode'], 'bolt', __( 'Right away', 'clean-short-links' ), __( 'Works as soon as it is saved.', 'clean-short-links' ), 'csl-tile-now' );
						tile( 'start_mode', 'date', 'date' === $link['start_mode'], 'calendar', __( 'From a date', 'clean-short-links' ), __( 'Starts at a time you choose.', 'clean-short-links' ), 'csl-tile-date' );
						tile( 'start_mode', 'publish', 'publish' === $link['start_mode'], 'page', __( 'With publication', 'clean-short-links' ), __( 'Waits until the content is published.', 'clean-short-links' ), 'csl-publish-start' );
						?>
					</div>
					<div class="csl-sub csl-row">
						<label class="csl-field csl-when-start"><span><?php esc_html_e( 'Start', 'clean-short-links' ); ?></span><input type="datetime-local" name="starts_at" value="<?php echo esc_attr( timestamp_to_local( $link['starts_at'] ) ); ?>"></label>
						<label class="csl-field"><span><?php esc_html_e( 'Expires', 'clean-short-links' ); ?></span><input type="datetime-local" id="csl-ends" name="ends_at" value="<?php echo esc_attr( timestamp_to_local( $link['ends_at'] ) ); ?>">
							<span class="csl-help"><?php esc_html_e( 'Empty = never', 'clean-short-links' ); ?></span></label>
					</div>
					<div class="csl-sub">
						<label class="csl-field" for="csl-fallback"><span><?php esc_html_e( 'Before the start and after expiry lead to', 'clean-short-links' ); ?></span></label>
						<?php target_picker( 'fallback', $link['fallback'], 'csl-fallback' ); ?>
						<span class="csl-help"><?php /* translators: %s: time zone */ echo esc_html( sprintf( __( 'Empty = “not found” before the start and “gone” after expiry. Times in the site’s time zone (%s).', 'clean-short-links' ), wp_timezone_string() ) ); ?></span>
					</div>
					<div class="csl-sub">
						<label class="csl-field" for="csl-max"><span><?php esc_html_e( 'Maximum number of visits', 'clean-short-links' ); ?></span></label>
						<div class="csl-inline">
							<input type="number" id="csl-max" name="max_clicks" min="0" step="1" class="csl-num-input" value="<?php echo esc_attr( $link['max_clicks'] ? (string) $link['max_clicks'] : '' ); ?>" placeholder="∞">
							<?php if ( $link['id'] ) : ?>
								<span class="csl-badge <?php echo limit_reached( $link ) ? 'csl-badge-exhausted' : 'csl-badge-soft'; ?>"><?php /* translators: %s: number of visits so far */ echo esc_html( sprintf( __( '%s so far', 'clean-short-links' ), number_format_i18n( $link['clicks'] ) ) ); ?></span>
								<?php if ( $link['clicks'] ) : ?>
									<label class="csl-check"><input type="checkbox" name="reset_clicks" value="1"> <?php esc_html_e( 'Reset counter', 'clean-short-links' ); ?></label>
								<?php endif; ?>
							<?php endif; ?>
						</div>
						<span class="csl-help"><?php esc_html_e( 'Empty = no limit. Once reached, the link behaves as if it had expired. Bots, link previews and logged-in editors do not count.', 'clean-short-links' ); ?></span>
					</div>
				<?php card_close(); ?>

				<?php card_open( 'csl-sec-rules', 'split', __( 'Different targets by date and time', 'clean-short-links' ), __( 'The first rule that fits right now decides where the link leads. If none fits, the target above applies. Example: during the festival to the programme, in the evening to the stage plan.', 'clean-short-links' ), '', fold( $link['rules'] || '' !== $link['meta']['ical_url'], __( 'None', 'clean-short-links' ) ) ); ?>
					<div class="csl-rules">
						<?php
						foreach ( $link['rules'] as $i => $rule ) {
							rule_row( $i, $rule );
						}
						?>
					</div>
					<template id="csl-rule-template"><?php rule_row( '__i__', array() ); ?></template>
					<button type="button" class="button csl-btn csl-rule-add"><?php the_icon( 'plus' ); ?><?php esc_html_e( 'Add rule', 'clean-short-links' ); ?></button>
					<?php calendar_box( $link ); ?>
				<?php card_close(); ?>

				<?php
				variants_card( $link );
				hosts_card( $link );
				?>

				<?php
				social_card( $link );
				if ( $link['id'] ) {
					invites_card( $link );
				}
				?>

				<?php endif; ?>

				<?php if ( $urls ) : ?>
					<?php
					if ( ! $nc ) {
						places_card( $link, $urls );
					}
					?>
					<?php card_open( 'csl-sec-qr', 'qr', __( 'QR code', 'clean-short-links' ), __( 'The QR code contains the short link – time window and rules also apply to printed codes.', 'clean-short-links' ), '', fold( false, $link['qr'] ? __( 'Designed', 'clean-short-links' ) : '' ) ); ?>
						<div class="csl-qr-start">
							<?php copy_field( $urls['qr'] ); ?>
							<button type="button" class="button button-primary csl-btn csl-qr-open"><?php the_icon( 'qr' ); ?><?php esc_html_e( 'Create QR code', 'clean-short-links' ); ?></button>
						</div>
						<?php
						if ( ! $nc ) {
							wallet_first_option( $link, $urls );
						}
						?>
						<div class="csl-designer" hidden data-url="<?php echo esc_attr( $urls['qr'] ); ?>" data-upper="<?php echo esc_attr( $urls['qr_upper'] ); ?>" data-slug="<?php echo esc_attr( '' !== $link['qr_slug'] ? $link['qr_slug'] : $link['slug'] ); ?>" data-print="<?php echo esc_attr( preg_replace( '#^https?://#', '', $urls['short'] ) ); ?>" data-cta="<?php esc_attr_e( 'Scan me', 'clean-short-links' ); ?>">
							<div class="csl-qr-stage">
								<div class="csl-qr-preview"></div>
								<p class="csl-qr-info csl-help"></p>
								<p class="csl-qr-warn" aria-live="polite"></p>
							</div>
							<div class="csl-qr-controls">
								<?php code_for_select( $urls, 'qr', (int) $link['id'] ); ?>
								<div class="csl-qr-group">
									<span class="csl-field-label"><?php esc_html_e( 'Dots', 'clean-short-links' ); ?></span>
									<?php
									qr_segment(
										'style',
										array(
											'square'    => __( 'Squares', 'clean-short-links' ),
											'rounded'   => __( 'Rounded', 'clean-short-links' ),
											'dots'      => __( 'Dots', 'clean-short-links' ),
											'connected' => __( 'Connected', 'clean-short-links' ),
										)
									);
									?>
								</div>
								<div class="csl-qr-group">
									<span class="csl-field-label"><?php esc_html_e( 'Corners', 'clean-short-links' ); ?></span>
									<?php
									qr_segment(
										'eyes',
										array(
											'square'  => __( 'Square', 'clean-short-links' ),
											'rounded' => __( 'Rounded', 'clean-short-links' ),
											'circle'  => __( 'Round', 'clean-short-links' ),
										)
									);
									?>
								</div>
								<div class="csl-qr-group csl-qr-colors">
									<label><input type="color" data-qr="fg" value="#0e2440"> <?php esc_html_e( 'Colour', 'clean-short-links' ); ?></label>
									<label class="csl-qr-bg"><input type="color" data-qr="bg" value="#ffffff"> <?php esc_html_e( 'Background', 'clean-short-links' ); ?></label>
									<label class="csl-check"><input type="checkbox" data-qr="transparent"> <?php esc_html_e( 'Transparent', 'clean-short-links' ); ?></label>
								</div>
								<div class="csl-qr-group">
									<span class="csl-field-label"><?php esc_html_e( 'Call to action', 'clean-short-links' ); ?></span>
									<?php
									qr_segment(
										'cta',
										array(
											''      => __( 'None', 'clean-short-links' ),
											'pill'  => __( 'Pill below', 'clean-short-links' ),
											'frame' => __( 'Frame with pill', 'clean-short-links' ),
										)
									);
									?>
									<input type="text" data-qr="cta_text" class="csl-qr-cta-text" maxlength="24" placeholder="<?php esc_attr_e( 'Scan me', 'clean-short-links' ); ?>">
								</div>
								<div class="csl-qr-group csl-qr-logo">
									<span class="csl-field-label"><?php esc_html_e( 'Logo or symbol', 'clean-short-links' ); ?></span>
									<button type="button" class="button csl-btn csl-qr-logo-pick"><?php esc_html_e( 'From the media library …', 'clean-short-links' ); ?></button>
									<button type="button" class="button-link csl-qr-logo-remove" hidden><?php esc_html_e( 'Remove logo', 'clean-short-links' ); ?></button>
									<label class="csl-qr-logo-size" hidden><?php esc_html_e( 'Size', 'clean-short-links' ); ?> <input type="range" min="12" max="28" step="1" data-qr="logo_size" value="22"></label>
								</div>
								<div class="csl-qr-group">
									<label class="csl-check"><input type="checkbox" data-qr="upper" checked> <?php esc_html_e( 'Compact code (address in capitals)', 'clean-short-links' ); ?></label>
									<label class="csl-check"><input type="checkbox" data-qr="url"> <?php esc_html_e( 'Show the short link below the code', 'clean-short-links' ); ?></label>
									<span class="csl-help"><?php esc_html_e( 'For people who cannot scan – they type the short link, visits count as link, not as QR code.', 'clean-short-links' ); ?></span>
								</div>
							</div>
							<div class="csl-qr-actions">
								<button type="button" class="button button-primary csl-btn csl-qr-svg"><?php the_icon( 'download' ); ?>SVG</button>
								<span class="csl-qr-png-wrap">
									<button type="button" class="button csl-btn csl-qr-png"><?php the_icon( 'download' ); ?>PNG</button>
									<label class="screen-reader-text" for="csl-qr-px"><?php esc_html_e( 'PNG size', 'clean-short-links' ); ?></label>
									<select id="csl-qr-px"><option value="512">512 px</option><option value="1024" selected>1024 px</option><option value="2048">2048 px</option></select>
								</span>
								<button type="button" class="button csl-btn csl-qr-pdf"><?php the_icon( 'download' ); ?>PDF</button>
								<button type="button" class="button csl-btn csl-qr-media"><?php the_icon( 'import' ); ?><?php esc_html_e( 'Save to media library', 'clean-short-links' ); ?></button>
								<span class="csl-help"><?php esc_html_e( 'SVG and PDF are vector files for print. The design is stored with the short link when you save it.', 'clean-short-links' ); ?></span>
							</div>
						</div>
					<?php card_close(); ?>
					<?php
					if ( ! $nc ) {
						nfc_card( $urls, (int) $link['id'] );
						wallet_card( $link, $urls );
					}
					?>

					<?php
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chooses the period of the chart.
					$days   = isset( $_GET['days'] ) && in_array( absint( $_GET['days'] ), array( 7, 30, 90, 365 ), true ) ? absint( $_GET['days'] ) : 30;
					$series = daily( $link['id'], $days );
					$src    = breakdown( $link['id'], 'source', $days );
					$dev    = breakdown( $link['id'], 'device', $days );
					$ref    = breakdown( $link['id'], 'referrer', $days );
					$total  = array_sum( $series );
					$snames = array( __( 'Link', 'clean-short-links' ), __( 'QR code', 'clean-short-links' ), __( 'Short form', 'clean-short-links' ), __( 'Link-in-bio page', 'clean-short-links' ), __( 'NFC tag', 'clean-short-links' ), __( 'Wallet', 'clean-short-links' ), __( 'Wallet: added', 'clean-short-links' ) );
					$dnames = array( __( 'Desktop', 'clean-short-links' ), __( 'Mobile', 'clean-short-links' ), __( 'Tablet', 'clean-short-links' ) );
					card_open( 'csl-sec-stats', 'chart', __( 'Visits', 'clean-short-links' ), __( 'Counted without IP addresses or cookies. Bots and link previews are left out.', 'clean-short-links' ) );
					?>
						<div class="csl-stats-head">
							<p class="csl-stat is-blue"><strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong><span><?php /* translators: %d: number of days */ echo esc_html( sprintf( __( '%d days', 'clean-short-links' ), $days ) ); ?></span></p>
							<nav class="csl-segment csl-segment-sm" aria-label="<?php esc_attr_e( 'Period', 'clean-short-links' ); ?>">
								<?php foreach ( array( 7, 30, 90, 365 ) as $d ) : ?>
									<a href="<?php echo esc_url( admin_page_url( 'edit', array( 'id' => $link['id'], 'days' => $d ) ) . '#csl-sec-stats' ); ?>" class="<?php echo $d === $days ? 'is-current' : ''; ?>"><?php /* translators: %d: number of days */ echo esc_html( sprintf( __( '%d days', 'clean-short-links' ), $d ) ); ?></a>
								<?php endforeach; ?>
							</nav>
						</div>
						<?php echo chart_svg( $series ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in chart_svg(). ?>
						<div class="csl-breakdowns">
							<?php
							foreach (
								array(
									array( __( 'Source', 'clean-short-links' ), $src, $snames ),
									array( __( 'Device', 'clean-short-links' ), $dev, $dnames ),
									array( __( 'Referring sites', 'clean-short-links' ), $ref, array() ),
								) as $block
							) :
								$sum = max( 1, array_sum( $block[1] ) );
								?>
								<div>
									<h3><?php echo esc_html( $block[0] ); ?></h3>
									<?php if ( ! $block[1] ) : ?>
										<p class="csl-help">–</p>
									<?php else : ?>
										<ul class="csl-toplist">
										<?php foreach ( $block[1] as $k => $v ) : ?>
											<li><span><?php echo esc_html( $block[2] ? ( $block[2][ (int) $k ] ?? $k ) : referrer_label( (string) $k, $link ) ); ?></span> <span class="csl-num"><?php echo esc_html( number_format_i18n( $v ) ); ?></span>
												<span class="csl-bar-bg"><span style="width:<?php echo esc_attr( (string) round( 100 * $v / $sum ) ); ?>%"></span></span></li>
										<?php endforeach; ?>
										</ul>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
						<p><a class="csl-link-ext" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_csv&id=' . $link['id'] ), 'clean_short_links_csv_' . $link['id'] ) ); ?>"><?php the_icon( 'download' ); ?><?php esc_html_e( 'Export as CSV', 'clean-short-links' ); ?></a></p>
					<?php card_close(); ?>
				<?php endif; ?>

				<div class="csl-savebar">
					<?php submit_button( $link['id'] ? __( 'Save short link', 'clean-short-links' ) : __( 'Create short link', 'clean-short-links' ), 'primary', 'submit', false ); ?>
					<?php toggle( 'paused', 'paused' === $link['status'], __( 'Paused', 'clean-short-links' ) ); ?>
					<?php if ( $link['id'] ) : ?>
						<a class="csl-delete csl-savebar-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=clean_short_links_delete&id=' . $link['id'] ), 'clean_short_links_delete_' . $link['id'] ) ); ?>"><?php the_icon( 'trash' ); ?><?php esc_html_e( 'Delete short link', 'clean-short-links' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</form>
		<?php
		if ( $urls && ! $nc ) {
			wallet_anew_forms( $link, $urls );
		}
		?>
	</div>
	<?php
}

/**
 * Cleans the QR design sent by the designer.
 *
 * @param string $json JSON.
 * @return array
 */
function clean_qr_design( $json ) {
	$d = json_decode( (string) $json, true );
	if ( ! is_array( $d ) ) {
		return array();
	}
	return array(
		'fg'          => sanitize_hex_color( $d['fg'] ?? '' ) ? sanitize_hex_color( $d['fg'] ) : '#0e2440',
		'bg'          => sanitize_hex_color( $d['bg'] ?? '' ) ? sanitize_hex_color( $d['bg'] ) : '#ffffff',
		'transparent' => empty( $d['transparent'] ) ? 0 : 1,
		'style'       => in_array( $d['style'] ?? '', array( 'square', 'rounded', 'dots', 'connected' ), true ) ? $d['style'] : 'square',
		'eyes'        => in_array( $d['eyes'] ?? '', array( 'square', 'rounded', 'circle' ), true ) ? $d['eyes'] : 'square',
		'cta'         => in_array( $d['cta'] ?? '', array( '', 'pill', 'frame' ), true ) ? $d['cta'] : '',
		'cta_text'    => substr( sanitize_text_field( $d['cta_text'] ?? '' ), 0, 24 ),
		'logo'        => absint( $d['logo'] ?? 0 ),
		'logo_size'   => min( 28, max( 12, absint( $d['logo_size'] ?? 22 ) ) ),
		'upper'       => empty( $d['upper'] ) ? 0 : 1,
		'url'         => empty( $d['url'] ) ? 0 : 1,
	);
}


add_action(
	'admin_post_clean_short_links_save',
	function () {
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_save' );
		$p    = wp_unslash( $_POST );
		$id   = absint( $p['id'] ?? 0 );
		$kind = sanitize_key( $p['kind'] ?? 'custom' );
		$old  = $id ? link_by_id( $id ) : null;
		if ( $old && normalize_slug( $p['slug'] ?? '' ) !== $old['slug'] && 'custom' !== $kind && $old['kind'] === $kind ) {
			$kind = 'custom';
		}
		$starts = local_to_timestamp( sanitize_text_field( $p['starts_at'] ?? '' ) );
		$ends   = local_to_timestamp( sanitize_text_field( $p['ends_at'] ?? '' ) );
		$data   = array(
			'id'         => $id,
			'title'      => sanitize_text_field( $p['title'] ?? '' ),
			'target'     => sanitize_text_field( $p['target'] ?? '' ),
			'slug'       => sanitize_text_field( $p['slug'] ?? '' ),
			'qr_slug'    => sanitize_text_field( $p['qr_slug'] ?? '' ),
			'kind'       => $kind,
			'root'       => ! empty( $p['root'] ),
			'start_mode' => sanitize_key( $p['start_mode'] ?? '' ),
			'starts_at'  => $starts ? $starts : 0,
			'ends_at'    => $ends ? $ends : 0,
			'fallback'   => sanitize_text_field( $p['fallback'] ?? '' ),
			'rules'      => map_deep( (array) ( $p['rules'] ?? array() ), 'sanitize_text_field' ),
			'qr'         => clean_qr_design( $p['qr_design'] ?? '' ),
			'status'     => empty( $p['paused'] ) ? 'active' : 'paused',
			'old_slug'   => 'retire' === ( $p['old_slug'] ?? '' ) ? 'retire' : 'alias',
			'max_clicks' => absint( $p['max_clicks'] ?? 0 ),
			'meta'       => clean_meta( (array) ( $p['meta'] ?? array() ) ),
		);
		// Further domains are a decision for the site's administrators.
		if ( ! current_user_can( 'manage_options' ) ) {
			$data['meta']['hosts'] = $old ? $old['meta']['hosts'] : array();
		}
		// ... and so is sending a link on such a domain to an address outside the site.
		if ( ! current_user_can( 'manage_options' ) && ! empty( $data['meta']['hosts'] ) && added_external_targets( $data, $old ) ) {
			wp_safe_redirect( admin_page_url( 'edit', array_filter( array( 'id' => $id, 'csl-error' => __( 'A link on a further domain can only lead to content of this site or to another short link. Addresses elsewhere are set by the administrators.', 'clean-short-links' ) ) ) ) );
			exit;
		}
		if ( $old ) {
			// The state of the last calendar import is not part of the form.
			foreach ( array( 'ical_at', 'ical_error', 'ical_count' ) as $key ) {
				$data['meta'][ $key ] = $old['meta'][ $key ];
			}
		}
		if ( 'date' === $data['start_mode'] && ! $starts ) {
			$data['start_mode'] = '';
		}
		if ( 'publish' === $data['start_mode'] && ! target_post_id( clean_target( $data['target'] ) ) ) {
			$data['start_mode'] = '';
		}
		$nc = is_nextcloud_link( $old );
		if ( $nc ) {
			// Only title, short address, QR design and pause are the editor's; the rest follows the share.
			$data = nextcloud_form_data( $old, $data );
			$p    = array_intersect_key( $p, array_flip( array( 'id', 'title', 'slug', 'old_slug', 'qr_design', 'paused' ) ) );
		}
		// A short address in use: handed over for good, or lent until a date (asked for on the screen).
		$lend  = '';
		$take  = ! $nc && ! empty( $p['take_slug'] ) ? ( 'temp' === ( $p['take_mode'] ?? '' ) ? 'temp' : 'permanent' ) : '';
		$until = clean_local_datetime( sanitize_text_field( $p['take_until'] ?? '' ) );
		if ( 'permanent' === $take ) {
			$data['take_slug'] = true;
		} elseif ( 'temp' === $take && normalize_slug( $data['slug'] ) !== ( $old ? $old['slug'] : '' ) ) {
			if ( '' === $until || local_to_timestamp( $until ) <= time() ) {
				wp_safe_redirect( admin_page_url( 'edit', array_filter( array( 'id' => $id, 'csl-error' => __( 'The end of a temporary change must lie in the future.', 'clean-short-links' ) ) ) ) );
				exit;
			}
			$holder = slug_holder( normalize_slug( $data['slug'] ) );
			if ( ! $holder || ! takeover_plan( $holder['kind'], $holder['link'], $id, time() )['temporary'] ) {
				wp_safe_redirect( admin_page_url( 'edit', array_filter( array( 'id' => $id, 'csl-error' => __( 'This short address cannot be handed over for a while – only for good.', 'clean-short-links' ) ) ) ) );
				exit;
			}
			// The link keeps (or gets) an address of its own; the wished one leads here for a while.
			$lend         = normalize_slug( $data['slug'] );
			$data['slug'] = $old ? $old['slug'] : unique_random_slug();
			$data['kind'] = $old ? $data['kind'] : 'random';
		}
		$result = save_link( $data );
		if ( is_wp_error( $result ) ) {
			// Keep what was typed is not possible across a redirect – go back with the message.
			wp_safe_redirect( admin_page_url( 'edit', array_filter( array( 'id' => $id, 'csl-error' => $result->get_error_message() ) ) ) );
			exit;
		}
		if ( ! empty( $p['reset_clicks'] ) ) {
			reset_clicks( $result );
		}
		if ( ! $nc ) {
			wallet_save_posted( (int) $result, $p );
		}
		// Calendar: an uploaded file, or the calendar address when asked or when it changed.
		$cal_msg = null;
		$saved   = link_by_id( $result );
		$file    = $_FILES['ical_file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Checked below, only read as text.
		if ( $saved && $file && ! empty( $file['tmp_name'] ) && is_uploaded_file( $file['tmp_name'] ) && (int) $file['size'] < 2 * MB_IN_BYTES ) {
			$cal_msg = import_calendar( $saved, (string) file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the uploaded file.
			if ( ! is_wp_error( $cal_msg ) ) {
				$m             = $saved['meta'];
				$m['ical_at']    = time();
				$m['ical_error'] = '';
				$m['ical_count'] = (int) $cal_msg;
				update_meta( $result, $m );
			}
		} elseif ( $saved && '' !== $saved['meta']['ical_url'] && ( ! empty( $p['ical_import'] ) || ! $old || $old['meta']['ical_url'] !== $saved['meta']['ical_url'] ) ) {
			$cal_msg = sync_calendar( $saved );
		}
		// New or changed targets are checked right away, so a broken target shows up at once.
		$saved = link_by_id( $result );
		if ( $saved && '' === $saved['check']['status'] ) {
			check_link( $saved );
		}
		$msg = array(
			'id'      => $result,
			'csl-msg' => 'permanent' === $take ? 'taken' : 'saved',
		);
		if ( '' !== $lend ) {
			$lent = lend_slug( $lend, (int) $result, $until );
			$msg  = is_wp_error( $lent ) ? $msg + array( 'csl-error' => $lent->get_error_message() ) : array(
				'id'      => $result,
				'csl-msg' => 'lent',
			);
		}
		if ( null !== $cal_msg ) {
			$msg = is_wp_error( $cal_msg ) ? $msg + array( 'csl-error' => $cal_msg->get_error_message() ) : array(
				'id'      => $result,
				'csl-msg' => 'calendar',
				'csl-n'   => (int) $cal_msg,
			);
		}
		if ( ! empty( $p['invite_generate'] ) ) {
			$ends     = local_to_timestamp( sanitize_text_field( $p['invite_ends'] ?? '' ) );
			$group    = sanitize_text_field( $p['invite_group'] ?? '' );
			$msg['csl-msg'] = 'invites';
			$msg['csl-n']   = create_invites( link_by_id( $result ), '' !== $group ? $group : __( 'Invitations', 'clean-short-links' ), absint( $p['invite_count'] ?? 1 ), absint( $p['invite_clicks'] ?? 1 ), $ends ? $ends : 0 );
			wp_safe_redirect( admin_page_url( 'edit', $msg ) . '#csl-sec-invites' );
			exit;
		}
		wp_safe_redirect( admin_page_url( 'edit', $msg ) );
		exit;
	}
);

add_action(
	'admin_post_clean_short_links_check',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The ID is part of the nonce action checked right below.
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_check_' . $id );
		if ( $id ) {
			$link = link_by_id( $id );
			if ( $link ) {
				check_link( $link );
			}
			wp_safe_redirect( admin_page_url( 'edit', array( 'id' => $id, 'csl-msg' => 'checked' ) ) );
			exit;
		}
		foreach ( links_to_check( 25 ) as $link ) {
			check_link( $link );
		}
		wp_safe_redirect( admin_page_url( '', array( 'csl-msg' => 'checked' ) ) );
		exit;
	}
);

add_action(
	'admin_post_clean_short_links_invites_csv',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The ID is part of the nonce action checked right below.
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_invites_' . $id );
		$link = link_by_id( $id );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="invitations-' . sanitize_file_name( $link ? $link['slug'] : (string) $id ) . '.csv"' );
		$out = "group,link,qr,uses,limit,expires,state\n";
		foreach ( invites( $id ) as $inv ) {
			$urls = short_urls( $inv );
			$out .= sprintf( "%s,%s,%s,%d,%d,%s,%s\n", csv_cell( $inv['title'] ), $urls['link'], $urls['qr'], $inv['clicks'], $inv['max_clicks'], $inv['ends_at'] ? wp_date( 'Y-m-d H:i', $inv['ends_at'] ) : '', link_state( $inv, time() ) );
		}
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download of addresses and numbers.
		exit;
	}
);

add_action(
	'admin_post_clean_short_links_delete',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The ID is part of the nonce action checked right below.
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_delete_' . $id );
		$link = link_by_id( $id );
		delete_link( $id, true );
		if ( $link && $link['parent_id'] ) {
			wp_safe_redirect( admin_page_url( 'edit', array( 'id' => $link['parent_id'], 'csl-msg' => 'deleted' ) ) . '#csl-sec-invites' );
			exit;
		}
		wp_safe_redirect( admin_page_url( '', array( 'csl-msg' => 'deleted' ) ) );
		exit;
	}
);

/*
 * Links a short link with a post or page, for good or until a date (list).
 */
add_action(
	'admin_post_clean_short_links_retarget',
	function () {
		$id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The ID is part of the nonce action checked right below.
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_retarget_' . $id );
		$link   = link_by_id( $id );
		$target = clean_target( sanitize_text_field( wp_unslash( $_REQUEST['target'] ?? '' ) ) );
		$post   = target_post_id( $target ) ? get_post( target_post_id( $target ) ) : null;
		if ( ! $link || $link['parent_id'] || is_nextcloud_link( $link ) ) {
			wp_safe_redirect( admin_page_url( '', array( 'csl-error' => __( 'This short link no longer exists.', 'clean-short-links' ) ) ) );
			exit;
		}
		if ( ! $post || 'trash' === $post->post_status || ! current_user_can( 'read_post', $post->ID ) ) {
			wp_safe_redirect( admin_page_url( '', array( 'csl-error' => __( 'Please choose a post or a page.', 'clean-short-links' ) ) ) );
			exit;
		}
		if ( 'temp' === sanitize_key( wp_unslash( $_REQUEST['mode'] ?? '' ) ) ) {
			$done = add_temp_rule( $link, $target, sanitize_text_field( wp_unslash( $_REQUEST['until'] ?? '' ) ), plain_post_title( $post->ID ) );
			$msg  = 'temp';
		} else {
			$done = save_link( retarget_data( $link, $target ) );
			$msg  = 'linked';
			if ( ! is_wp_error( $done ) ) {
				$saved = link_by_id( $id );
				if ( $saved ) {
					check_link( $saved );
				}
			}
		}
		wp_safe_redirect( admin_page_url( '', is_wp_error( $done ) ? array( 'csl-error' => $done->get_error_message() ) : array( 'csl-msg' => $msg ) ) );
		exit;
	}
);

/*
 * Ends the temporary change of a link right away.
 */
add_action(
	'admin_post_clean_short_links_end_temp',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The ID is part of the nonce action checked right below.
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_end_temp_' . $id );
		$link = link_by_id( $id );
		if ( $link ) {
			end_temp_rules( $link );
		}
		$ref = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'csl-msg', 'temp-ended', $ref ? $ref : admin_page_url() ) );
		exit;
	}
);

add_action(
	'admin_post_clean_short_links_alias',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The ID is part of the nonce action checked right below.
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_alias_' . $id );
		delete_alias( $id, normalize_slug( sanitize_text_field( wp_unslash( $_GET['slug'] ?? '' ) ) ) );
		wp_safe_redirect( admin_page_url( 'edit', array( 'id' => $id, 'csl-msg' => 'alias' ) ) );
		exit;
	}
);

add_action(
	'admin_post_clean_short_links_csv',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The ID is part of the nonce action checked right below.
		if ( ! current_user_can( capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_csv_' . $id );
		$link = link_by_id( $id );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="short-link-' . sanitize_file_name( $link ? $link['slug'] : (string) $id ) . '.csv"' );
		echo export_csv( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download of numbers, dates and host names.
		exit;
	}
);

/* ---------------------------------------------------------------------------
 * Settings, bulk creation and import
 * ------------------------------------------------------------------------ */

/**
 * Settings screen of the site.
 */
function page_settings() {
	$s     = site_settings();
	$n     = network_settings();
	$types = get_post_types( array( 'public' => true ), 'objects' );
	unset( $types['attachment'] );
	list( $p, $q, $w ) = prefixes();
	$own_prefix    = ! is_multisite() || ! empty( $n['site_prefix'] );
	$home          = preg_replace( '#^https?://#', '', home_url( '/' ) );
	$retention     = array(
		90  => __( '3 months', 'clean-short-links' ),
		365 => __( '1 year', 'clean-short-links' ),
		730 => __( '2 years', 'clean-short-links' ),
		0   => __( 'Forever', 'clean-short-links' ),
	);
	$sections      = array(
		'csl-sec-addr'   => __( 'Addresses', 'clean-short-links' ),
		'csl-sec-default' => __( 'Default target', 'clean-short-links' ),
		'csl-sec-auto'   => __( 'Create automatically', 'clean-short-links' ),
		'csl-sec-social' => __( 'Social media', 'clean-short-links' ),
		'csl-sec-maintenance' => __( 'Maintenance mode', 'clean-short-links' ),
		'csl-sec-check'  => __( 'Link check', 'clean-short-links' ),
		'csl-sec-stat'   => __( 'Statistics', 'clean-short-links' ),
		'csl-sec-bulk'   => __( 'Existing content', 'clean-short-links' ),
		'csl-sec-import' => __( 'Import', 'clean-short-links' ),
	);
	if ( is_short_site() ) {
		$sections['csl-sec-home'] = __( 'Home page', 'clean-short-links' );
	}
	if ( ! maintenance_available() ) {
		unset( $sections['csl-sec-maintenance'] );
	}
	?>
	<div class="wrap csl-wrap">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Short link settings', 'clean-short-links' ); ?></h1>
		<?php
		hero(
			__( 'Settings', 'clean-short-links' ),
			'',
			'',
			function () {
				?>
				<a class="button csl-btn" href="<?php echo esc_url( admin_page_url( '' ) ); ?>"><?php esc_html_e( 'All short links', 'clean-short-links' ); ?></a>
				<?php
			},
			function () use ( $home, $p, $q, $w ) {
				echo '<div class="csl-hero-urls"><span class="csl-copy"><code>' . esc_html( $home . $p . '/…' ) . '</code></span><span class="csl-copy"><code>' . esc_html( $home . $q . '/…' ) . '</code></span>';
				if ( '' !== $w ) {
					echo '<span class="csl-copy"><code>' . esc_html( $home . $w . '/…' ) . '</code></span>';
				}
				echo '</div>';
			}
		);
		action_notice();
		?>
		<div class="csl-layout">
			<?php side_nav( $sections ); ?>
			<div class="csl-main">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'clean_short_links_settings' ); ?>
					<input type="hidden" name="action" value="clean_short_links_settings">

					<?php card_open( 'csl-sec-addr', 'link', __( 'Addresses', 'clean-short-links' ), __( 'Under which paths short links and QR codes live.', 'clean-short-links' ), '', fold( false, $home . $p . '/… · ' . $home . $q . '/…' ) ); ?>
						<?php if ( $own_prefix ) : ?>
							<div class="csl-row">
								<label class="csl-field"><span><?php esc_html_e( 'Links', 'clean-short-links' ); ?></span>
									<span class="csl-slug-input"><span class="csl-slug-pre"><?php echo esc_html( $home ); ?></span><input type="text" name="prefix" value="<?php echo esc_attr( $s['prefix'] ); ?>" placeholder="<?php echo esc_attr( $n['prefix'] ); ?>" class="csl-short"><span class="csl-slug-pre">/…</span></span></label>
								<label class="csl-field"><span><?php esc_html_e( 'QR codes', 'clean-short-links' ); ?></span>
									<span class="csl-slug-input"><span class="csl-slug-pre"><?php echo esc_html( $home ); ?></span><input type="text" name="qr_prefix" value="<?php echo esc_attr( $s['qr_prefix'] ); ?>" placeholder="<?php echo esc_attr( $n['qr_prefix'] ); ?>" class="csl-short"><span class="csl-slug-pre">/…</span></span></label>
								<?php if ( '' !== $w ) : ?>
								<label class="csl-field"><span><?php esc_html_e( 'Wallet cards', 'clean-short-links' ); ?></span>
									<span class="csl-slug-input"><span class="csl-slug-pre"><?php echo esc_html( $home ); ?></span><input type="text" name="wallet_prefix" value="<?php echo esc_attr( $s['wallet_prefix'] ); ?>" placeholder="<?php echo esc_attr( $n['wallet_prefix'] ); ?>" class="csl-short"><span class="csl-slug-pre">/…</span></span></label>
								<?php endif; ?>
							</div>
							<span class="csl-help"><?php esc_html_e( 'Changing a prefix changes all short links – printed QR codes then stop working. Best decide once.', 'clean-short-links' ); ?></span>
						<?php else : ?>
							<p><code><?php echo esc_html( $home . $p . '/…' ); ?></code> · <code><?php echo esc_html( $home . $q . '/…' ); ?></code><?php if ( '' !== $w ) : ?> · <code><?php echo esc_html( $home . $w . '/…' ); ?></code><?php endif; ?></p>
							<span class="csl-help"><?php esc_html_e( 'Set for the whole network.', 'clean-short-links' ); ?></span>
						<?php endif; ?>
						<?php if ( ! is_multisite() ) : ?>
							<div class="csl-sub"><?php toggle( 'allow_root', ! empty( $n['allow_root'] ), __( 'Allow the short form without prefix (example.com/slug) – only used where the site has no content', 'clean-short-links' ) ); ?></div>
						<?php endif; ?>
						<?php if ( root_allowed() ) : ?>
							<div class="csl-sub"><?php toggle( 'root_default', ! empty( $s['root_default'] ), __( 'New memorable and own short addresses also get the short form without prefix', 'clean-short-links' ) ); ?></div>
						<?php endif; ?>
						<div class="csl-sub"><?php toggle( 'pass_query', ! empty( $s['pass_query'] ), __( 'Pass parameters such as ?utm_source=… on to the target', 'clean-short-links' ) ); ?></div>
					<?php card_close(); ?>

					<?php card_open( 'csl-sec-default', 'target', __( 'Default target', 'clean-short-links' ), __( 'Where visitors go when a short link does not lead anywhere – instead of a “not found” page.', 'clean-short-links' ), '', fold( '' !== $s['default_mode'], __( 'None', 'clean-short-links' ) ) ); ?>
						<div class="csl-tiles csl-tiles-3">
							<?php
							tile( 'default_mode', '', '' === $s['default_mode'], 'page', __( 'None', 'clean-short-links' ), __( '“Not found” or “gone” as usual.', 'clean-short-links' ) );
							tile( 'default_mode', 'home', 'home' === $s['default_mode'], 'logo', __( 'Home page', 'clean-short-links' ), __( 'Visitors land on the home page.', 'clean-short-links' ) );
							tile( 'default_mode', 'custom', 'custom' === $s['default_mode'], 'target', __( 'My choice', 'clean-short-links' ), __( 'A page, a post, a short link or a URL.', 'clean-short-links' ), 'csl-tile-default-custom' );
							?>
						</div>
						<div class="csl-sub csl-default-custom">
							<label class="csl-field" for="csl-default-url"><span><?php esc_html_e( 'Default target', 'clean-short-links' ); ?></span></label>
							<?php target_picker( 'default_url', $s['default_url'], 'csl-default-url' ); ?>
						</div>
						<div class="csl-sub"><?php toggle( 'default_unknown', ! empty( $s['default_unknown'] ), __( 'For unknown short addresses', 'clean-short-links' ), __( 'e.g. a mistyped example.com/s/…', 'clean-short-links' ) ); ?></div>
						<div class="csl-sub"><?php toggle( 'default_inactive', ! empty( $s['default_inactive'] ), __( 'For short links that do not lead anywhere right now', 'clean-short-links' ), __( 'Not started yet, expired, limit reached, paused or retired – unless the link has a fallback of its own.', 'clean-short-links' ) ); ?></div>
						<div class="csl-sub"><?php toggle( 'hide_dead_buttons', ! empty( $s['hide_dead_buttons'] ), __( 'Hide buttons to such short links', 'clean-short-links' ), __( 'A button on this site that points to a short link only shows while the link leads to its target: it appears when the link starts and disappears when it ends, is paused, has reached its limit or leads back to the page the button is on.', 'clean-short-links' ) ); ?></div>
					<?php card_close(); ?>

					<?php card_open( 'csl-sec-auto', 'bolt', __( 'Create automatically', 'clean-short-links' ), __( 'When something of these types is published for the first time it gets a short link that starts with the publication.', 'clean-short-links' ), '', fold( false, $s['auto_types'] ? implode( ', ', array_map( fn( $t ) => isset( $types[ $t ] ) ? $types[ $t ]->labels->name : $t, (array) $s['auto_types'] ) ) : __( 'Off', 'clean-short-links' ) ) ); ?>
						<div class="csl-chips">
							<?php foreach ( $types as $type ) : ?>
								<label class="csl-chip"><input type="checkbox" name="auto_types[]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['auto_types'], true ) ); ?>><span><?php echo esc_html( $type->labels->name ); ?></span></label>
							<?php endforeach; ?>
						</div>
						<div class="csl-sub">
							<span class="csl-field-label"><?php esc_html_e( 'Short address for posts and pages', 'clean-short-links' ); ?></span>
							<div class="csl-tiles csl-tiles-3">
								<?php
								tile( 'post_kind', 'title', 'title' === $s['post_kind'], 'type', __( 'From the title', 'clean-short-links' ), __( 'The first words of the title', 'clean-short-links' ) );
								tile( 'post_kind', 'memorable', 'memorable' === $s['post_kind'], 'sparkle', __( 'Memorable', 'clean-short-links' ), __( 'Two words, e.g. blue-couch', 'clean-short-links' ) );
								tile( 'post_kind', 'random', 'random' === $s['post_kind'], 'shuffle', __( 'Random', 'clean-short-links' ), __( 'Short and unique, e.g. k7mq4', 'clean-short-links' ) );
								?>
							</div>
						</div>
						<div class="csl-sub">
							<span class="csl-field-label"><?php esc_html_e( 'Short address for all other targets', 'clean-short-links' ); ?></span>
							<div class="csl-tiles csl-tiles-2">
								<?php
								tile( 'other_kind', 'random', 'random' === $s['other_kind'], 'shuffle', __( 'Random', 'clean-short-links' ), __( 'Short and unique, e.g. k7mq4', 'clean-short-links' ) );
								tile( 'other_kind', 'memorable', 'memorable' === $s['other_kind'], 'sparkle', __( 'Memorable', 'clean-short-links' ), __( 'Two words, e.g. blue-couch', 'clean-short-links' ) );
								?>
							</div>
							<p class="csl-help"><?php esc_html_e( 'The default for new short links – each link can still get a different kind.', 'clean-short-links' ); ?></p>
						</div>
					<?php card_close(); ?>

					<?php card_open( 'csl-sec-social', 'share', __( 'Social media', 'clean-short-links' ), __( 'Link previews for posts and pages always come straight from the content – there is nothing to set up for them.', 'clean-short-links' ), '', fold( false, ! empty( $s['bio_enabled'] ) ? __( 'Link-in-bio page', 'clean-short-links' ) : __( 'Off', 'clean-short-links' ) ) ); ?>
						<?php toggle( 'bio_enabled', ! empty( $s['bio_enabled'] ), __( 'Link-in-bio page', 'clean-short-links' ), __( 'A simple page with buttons for chosen short links – for the link in your Instagram, TikTok or Mastodon profile. Name, tagline and icon come from the site settings.', 'clean-short-links' ) ); ?>
						<div class="csl-sub">
							<label class="csl-field" for="csl-bio-slug"><span><?php esc_html_e( 'Address of the page', 'clean-short-links' ); ?></span></label>
							<span class="csl-slug-input"><span class="csl-slug-pre"><?php echo esc_html( $home . $p . '/' ); ?></span><input type="text" id="csl-bio-slug" name="bio_slug" value="<?php echo esc_attr( $s['bio_slug'] ); ?>" maxlength="40"></span>
							<?php if ( ! empty( $s['bio_enabled'] ) ) : ?>
								<p><?php copy_field( home_url( '/' . $p . '/' . $s['bio_slug'] ) ); ?></p>
							<?php endif; ?>
							<span class="csl-help"><?php esc_html_e( 'Which short links appear is chosen at each short link under “Sharing”.', 'clean-short-links' ); ?></span>
						</div>
						<div class="csl-sub"><?php toggle( 'utm_default', ! empty( $s['utm_default'] ), __( 'New short links add UTM parameters', 'clean-short-links' ), __( 'Can be changed per short link.', 'clean-short-links' ) ); ?></div>
					<?php card_close(); ?>

					<?php if ( is_short_site() ) : ?>
						<?php card_open( 'csl-sec-home', 'page', __( 'Home page and error page', 'clean-short-links' ), __( 'The short domain says in a few words what it is, and catches short links that have ended or do not exist. The lead comes from the site’s tagline.', 'clean-short-links' ), '', fold( '' === $s['imprint_url'], $s['imprint_url'] ? preg_replace( '#^https?://#', '', $s['imprint_url'] ) : '' ) ); ?>
							<div class="csl-row">
								<label class="csl-field csl-grow"><span><?php esc_html_e( 'Imprint', 'clean-short-links' ); ?></span><input type="url" name="imprint_url" class="csl-wide" value="<?php echo esc_attr( $s['imprint_url'] ); ?>" placeholder="https://…"></label>
								<label class="csl-field csl-grow"><span><?php esc_html_e( 'Privacy', 'clean-short-links' ); ?></span><input type="url" name="privacy_url" class="csl-wide" value="<?php echo esc_attr( $s['privacy_url'] ); ?>" placeholder="https://…"></label>
							</div>
							<span class="csl-help"><?php esc_html_e( 'Shown at the foot of both pages. Empty = a page of this site named “impressum” or “imprint”, and its privacy policy page.', 'clean-short-links' ); ?></span>
							<p><a class="csl-link-ext" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php the_icon( 'external' ); ?><?php esc_html_e( 'Open the home page', 'clean-short-links' ); ?></a></p>
						<?php card_close(); ?>
					<?php endif; ?>

					<?php if ( maintenance_available() ) : ?>
						<?php $mr = maintenance_rules(); ?>
						<?php card_open( 'csl-sec-maintenance', 'pause', __( 'Maintenance mode', 'clean-short-links' ), __( 'How short links and the maintenance mode of Clean Maintenance work together on this site. The same setting appears in the maintenance mode settings.', 'clean-short-links' ), '', fold( false ) ); ?>
							<input type="hidden" name="cm_rules[present]" value="1">
							<span class="csl-field-label"><?php esc_html_e( 'While maintenance mode is on', 'clean-short-links' ); ?></span>
							<div class="csl-tiles csl-tiles-3">
								<?php
								tile( 'cm_rules[during]', 'redirect', 'redirect' === $mr['during'], 'external', __( 'Redirect as usual', 'clean-short-links' ), __( 'Short links work; pages of this site show the maintenance page.', 'clean-short-links' ) );
								tile( 'cm_rules[during]', 'open', 'open' === $mr['during'], 'target', __( 'Let targets through', 'clean-short-links' ), __( 'Pages that active short links lead to stay reachable.', 'clean-short-links' ) );
								tile( 'cm_rules[during]', 'pause', 'pause' === $mr['during'], 'pause', __( 'Pause short links', 'clean-short-links' ), __( 'Short links show the maintenance page too.', 'clean-short-links' ) );
								?>
							</div>
							<div class="csl-sub">
								<span class="csl-field-label"><?php esc_html_e( 'Short links that do not work', 'clean-short-links' ); ?></span>
								<div class="csl-tiles csl-tiles-3">
									<?php
									tile( 'cm_rules[dead]', 'never', 'never' === $mr['dead'], 'page', __( 'Error page', 'clean-short-links' ), __( '“Not found” or “gone” as usual.', 'clean-short-links' ) );
									tile( 'cm_rules[dead]', 'temporary', 'temporary' === $mr['dead'], 'clock', __( 'Maintenance page when temporary', 'clean-short-links' ), __( 'For targets that are only temporarily unreachable.', 'clean-short-links' ) );
									tile( 'cm_rules[dead]', 'always', 'always' === $mr['dead'], 'logo', __( 'Always the maintenance page', 'clean-short-links' ), __( 'Instead of every error page – also without maintenance mode.', 'clean-short-links' ) );
									?>
								</div>
								<span class="csl-help"><?php esc_html_e( 'A fallback of the short link and the default target always come first.', 'clean-short-links' ); ?></span>
							</div>
						<?php card_close(); ?>
					<?php endif; ?>

					<?php card_open( 'csl-sec-check', 'shield', __( 'Link check', 'clean-short-links' ), __( 'Checks whether short links answer and whether their targets can still be reached. Only the target addresses are requested – nothing else is sent.', 'clean-short-links' ), '', fold( false, ! empty( $s['auto_check'] ) ? __( 'Daily', 'clean-short-links' ) : __( 'Off', 'clean-short-links' ) ) ); ?>
						<?php toggle( 'auto_check', ! empty( $s['auto_check'] ), __( 'Check automatically once a day', 'clean-short-links' ), __( 'Up to 25 short links per day, the ones checked longest ago first. New and changed links are checked when you save them.', 'clean-short-links' ) ); ?>
						<div class="csl-sub">
							<label class="csl-field" for="csl-gone-days"><span><?php esc_html_e( 'Permanently unreachable after', 'clean-short-links' ); ?></span></label>
							<div class="csl-inline"><input type="number" id="csl-gone-days" name="gone_days" min="1" max="365" class="csl-num-input" value="<?php echo esc_attr( (string) $s['gone_days'] ); ?>"> <?php esc_html_e( 'days', 'clean-short-links' ); ?></div>
							<span class="csl-help"><?php esc_html_e( 'Until then an unreachable target counts as temporarily unreachable: “try again later” (503). Afterwards: “gone” (410). If the target answers again, the link works again.', 'clean-short-links' ); ?></span>
						</div>
						<div class="csl-sub"><?php toggle( 'skip_broken', ! empty( $s['skip_broken'] ), __( 'Do not send visitors to unreachable targets', 'clean-short-links' ), __( 'If the check found a target unreachable, the link leads to its fallback instead – or to the default target, or the “not found” page.', 'clean-short-links' ) ); ?></div>
					<?php card_close(); ?>

					<?php card_open( 'csl-sec-stat', 'chart', __( 'Statistics', 'clean-short-links' ), __( 'Only daily totals are stored – no IP addresses, no cookies.', 'clean-short-links' ), '', fold( false, $retention[ (int) $n['retention_days'] ] ?? '' ) ); ?>
						<?php toggle( 'count_editors', ! empty( $s['count_editors'] ), __( 'Also count visits of logged-in authors and editors', 'clean-short-links' ) ); ?>
						<div class="csl-sub">
							<span class="csl-field-label"><?php esc_html_e( 'Keep statistics', 'clean-short-links' ); ?></span>
							<?php if ( ! is_multisite() ) : ?>
								<span class="csl-segment">
									<?php foreach ( $retention as $d => $label ) : ?>
										<label><input type="radio" name="retention_days" value="<?php echo esc_attr( (string) $d ); ?>" <?php checked( (int) $n['retention_days'], $d ); ?>><span><?php echo esc_html( $label ); ?></span></label>
									<?php endforeach; ?>
								</span>
							<?php else : ?>
								<p><?php echo esc_html( $retention[ (int) $n['retention_days'] ] ?? '' ); ?> <span class="csl-help"><?php esc_html_e( 'Set for the whole network.', 'clean-short-links' ); ?></span></p>
							<?php endif; ?>
						</div>
					<?php card_close(); ?>

					<div class="csl-savebar">
						<?php submit_button( __( 'Save settings', 'clean-short-links' ), 'primary', 'submit', false ); ?>
					</div>
				</form>

				<?php card_open( 'csl-sec-bulk', 'plus', __( 'Short links for existing content', 'clean-short-links' ), __( 'One click gives every published item without a short link one – with the kind chosen above.', 'clean-short-links' ), '', fold( false ) ); ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="csl-inline">
						<?php wp_nonce_field( 'clean_short_links_bulk' ); ?>
						<input type="hidden" name="action" value="clean_short_links_bulk">
						<label class="screen-reader-text" for="csl-bulk-type"><?php esc_html_e( 'Content type', 'clean-short-links' ); ?></label>
						<select name="type" id="csl-bulk-type">
							<?php foreach ( $types as $type ) : ?>
								<option value="<?php echo esc_attr( $type->name ); ?>"><?php echo esc_html( $type->labels->name ); ?></option>
							<?php endforeach; ?>
						</select>
						<button class="button csl-btn"><?php the_icon( 'plus' ); ?><?php esc_html_e( 'Create short links', 'clean-short-links' ); ?></button>
					</form>
				<?php card_close(); ?>

				<?php card_open( 'csl-sec-import', 'import', __( 'Import', 'clean-short-links' ), __( 'One short link per line: short address ; target ; title – separated by semicolons or tabs. Targets on this site are recognised as posts and pages. Imported links also get the short form without prefix, so existing short links like example.com/abc keep working.', 'clean-short-links' ), '', fold( false ) ); ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'clean_short_links_import' ); ?>
						<input type="hidden" name="action" value="clean_short_links_import">
						<label class="screen-reader-text" for="csl-import"><?php esc_html_e( 'Import', 'clean-short-links' ); ?></label>
						<textarea id="csl-import" name="lines" rows="5" class="csl-wide code" placeholder="725 ; https://example.com/725-years/ ; 725 years"></textarea>
						<p><button class="button csl-btn"><?php the_icon( 'import' ); ?><?php esc_html_e( 'Import', 'clean-short-links' ); ?></button></p>
					</form>
				<?php card_close(); ?>
			</div>
		</div>
	</div>
	<?php
}

add_action(
	'admin_post_clean_short_links_settings',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_settings' );
		$p     = wp_unslash( $_POST );
		$s     = site_settings();
		$types = array_keys( get_post_types( array( 'public' => true ) ) );
		$new   = array(
			'prefix'        => clean_prefix( $p['prefix'] ?? '' ),
			'qr_prefix'     => clean_prefix( $p['qr_prefix'] ?? '' ),
			'wallet_prefix' => clean_prefix( $p['wallet_prefix'] ?? '' ),
			'auto_types'    => array_values( array_intersect( array_map( 'sanitize_key', (array) ( $p['auto_types'] ?? array() ) ), $types ) ),
			'post_kind'     => in_array( $p['post_kind'] ?? '', array( 'random', 'memorable', 'title' ), true ) ? $p['post_kind'] : 'title',
			'other_kind'    => 'memorable' === ( $p['other_kind'] ?? '' ) ? 'memorable' : 'random',
			'root_default'  => empty( $p['root_default'] ) ? 0 : 1,
			'count_editors' => empty( $p['count_editors'] ) ? 0 : 1,
			'pass_query'    => empty( $p['pass_query'] ) ? 0 : 1,
			'default_mode'  => in_array( $p['default_mode'] ?? '', array( 'home', 'custom' ), true ) ? $p['default_mode'] : '',
			'default_url'   => clean_target( sanitize_text_field( $p['default_url'] ?? '' ) ),
			'default_unknown'  => empty( $p['default_unknown'] ) ? 0 : 1,
			'default_inactive' => empty( $p['default_inactive'] ) ? 0 : 1,
			'auto_check'    => empty( $p['auto_check'] ) ? 0 : 1,
			'skip_broken'   => empty( $p['skip_broken'] ) ? 0 : 1,
			'hide_dead_buttons' => empty( $p['hide_dead_buttons'] ) ? 0 : 1,
			'gone_days'     => min( 365, max( 1, absint( $p['gone_days'] ?? 30 ) ) ),
			'utm_default'   => empty( $p['utm_default'] ) ? 0 : 1,
			'bio_enabled'   => empty( $p['bio_enabled'] ) ? 0 : 1,
			'bio_slug'      => is_valid_slug( normalize_slug( $p['bio_slug'] ?? '' ) ) ? normalize_slug( $p['bio_slug'] ) : 'links',
			'imprint_url'   => isset( $p['imprint_url'] ) ? esc_url_raw( trim( (string) $p['imprint_url'] ), array( 'http', 'https' ) ) : $s['imprint_url'],
			'privacy_url'   => isset( $p['privacy_url'] ) ? esc_url_raw( trim( (string) $p['privacy_url'] ), array( 'http', 'https' ) ) : $s['privacy_url'],
		);
		if ( 'custom' === $new['default_mode'] && '' === $new['default_url'] ) {
			$new['default_mode'] = '';
		}
		if ( is_multisite() && empty( network_settings()['site_prefix'] ) ) {
			$new['prefix']        = $s['prefix'];
			$new['qr_prefix']     = $s['qr_prefix'];
			$new['wallet_prefix'] = $s['wallet_prefix'];
		}
		if ( '' !== $new['prefix'] && $new['prefix'] === $new['qr_prefix'] ) {
			$new['qr_prefix'] = '';
		}
		if ( ! wallet_enabled() ) {
			$new['wallet_prefix'] = $s['wallet_prefix'];
		} elseif ( '' !== $new['wallet_prefix'] ) {
			// Stored value must not clash with the prefixes in effect after this save.
			$n   = network_settings();
			$eff = resolve_prefixes( '' !== $new['prefix'] ? $new['prefix'] : $n['prefix'], '' !== $new['qr_prefix'] ? $new['qr_prefix'] : $n['qr_prefix'], $new['wallet_prefix'] );
			$new['wallet_prefix'] = $eff[2] === $new['wallet_prefix'] ? $new['wallet_prefix'] : '';
		}
		update_option( 'clean_short_links_site', $new );
		if ( $new['prefix'] !== $s['prefix'] || $new['qr_prefix'] !== $s['qr_prefix'] || $new['wallet_prefix'] !== $s['wallet_prefix'] ) {
			schedule_wallet_touch( false );
		}
		if ( maintenance_available() && ! empty( $p['cm_rules']['present'] ) ) {
			update_option( 'clean_maintenance_short_links', clean_maintenance_rules( $p['cm_rules'] ) );
		}
		if ( ! is_multisite() ) {
			$n                   = network_settings();
			$n['allow_root']     = empty( $p['allow_root'] ) ? 0 : 1;
			$n['retention_days'] = in_array( (int) ( $p['retention_days'] ?? 730 ), array( 0, 90, 365, 730 ), true ) ? (int) $p['retention_days'] : 730;
			update_option( 'clean_short_links_network', $n );
		}
		wp_safe_redirect( admin_page_url( 'settings', array( 'csl-msg' => 'settings' ) ) );
		exit;
	}
);

add_action(
	'admin_post_clean_short_links_bulk',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_bulk' );
		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		$n    = 0;
		if ( post_type_exists( $type ) ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 500,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $post_id ) {
				if ( ! get_link_for_post( $post_id ) && ! is_wp_error( create_for_post( $post_id ) ) ) {
					++$n;
				}
			}
		}
		wp_safe_redirect( admin_page_url( 'settings', array( 'csl-msg' => 'bulk', 'csl-n' => $n ) ) );
		exit;
	}
);

/**
 * Parses import lines.
 *
 * @param string $text Lines "slug ; target ; title".
 * @return array[] Each with slug, target, title.
 */
function parse_import( $text ) {
	$out = array();
	foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		$parts = array_map( 'trim', preg_split( '/\s*[;\t]\s*/', $line, 3 ) );
		if ( count( $parts ) < 2 ) {
			continue;
		}
		$slug = $parts[0];
		if ( preg_match( '#^https?://#i', $slug ) ) {
			$slug = (string) wp_parse_url( $slug, PHP_URL_PATH );
		}
		$out[] = array(
			'slug'   => normalize_slug( basename( trim( $slug, '/' ) ) ),
			'target' => $parts[1],
			'title'  => $parts[2] ?? '',
		);
	}
	return $out;
}

add_action(
	'admin_post_clean_short_links_import',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'clean-short-links' ) );
		}
		check_admin_referer( 'clean_short_links_import' );
		$n      = 0;
		$errors = array();
		foreach ( parse_import( sanitize_textarea_field( wp_unslash( $_POST['lines'] ?? '' ) ) ) as $row ) {
			$target  = $row['target'];
			$post_id = url_to_postid( $target );
			if ( $post_id ) {
				$target = 'post:' . $post_id;
			}
			$result = save_link(
				array(
					'title'  => $row['title'],
					'target' => $target,
					'slug'   => $row['slug'],
					'kind'   => 'custom',
					'root'   => true,
				)
			);
			if ( is_wp_error( $result ) ) {
				$errors[] = $row['slug'] . ': ' . $result->get_error_message();
			} else {
				++$n;
			}
		}
		$args = array(
			'csl-msg' => 'import',
			'csl-n'   => $n,
		);
		if ( $errors ) {
			$args['csl-error'] = implode( ' · ', $errors );
		}
		wp_safe_redirect( admin_page_url( 'settings', $args ) );
		exit;
	}
);

/* ---------------------------------------------------------------------------
 * Posts list: a column with the short link
 * ------------------------------------------------------------------------ */

add_filter(
	'post_row_actions',
	__NAMESPACE__ . '\\row_action',
	10,
	2
);
add_filter(
	'page_row_actions',
	__NAMESPACE__ . '\\row_action',
	10,
	2
);

/**
 * "Short link" in the row actions of posts and pages.
 *
 * @param array    $actions Actions.
 * @param \WP_Post $post    Post.
 * @return array
 */
function row_action( $actions, $post ) {
	if ( ! current_user_can( capability() ) || ! is_post_type_viewable( $post->post_type ) ) {
		return $actions;
	}
	$link = get_link_for_post( $post->ID );
	if ( $link ) {
		$actions['clean_short_links'] = sprintf( '<a href="%s">%s</a>', esc_url( admin_page_url( 'edit', array( 'id' => $link['id'] ) ) ), esc_html__( 'Short link', 'clean-short-links' ) );
	} else {
		$actions['clean_short_links'] = sprintf( '<a href="%s">%s</a>', esc_url( admin_page_url( 'edit', array( 'post' => $post->ID ) ) ), esc_html__( 'Create short link', 'clean-short-links' ) );
	}
	return $actions;
}
