<?php
/**
 * Plugin Name: SLP Facebook Auto-Post
 * Description: Shares each newly published post (title + link + featured image via Open Graph) to the Smart Life Picks Facebook Page. Backdated/imported posts are skipped.
 * Version: 1.3.0
 *
 * Setup: Settings > Facebook Auto-Post. Enter App ID + App Secret, save, click "Connect Facebook".
 * The never-expiring Page token is obtained server-side and stored in wp_options (autoload off).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class SLP_FB_Autopost {
	const OPT        = 'slp_fb_autopost';
	const GRAPH      = 'https://graph.facebook.com/v23.0';
	const DIALOG     = 'https://www.facebook.com/v23.0/dialog/oauth';
	const META_DONE  = '_slp_fb_post_id';
	const META_SKIP  = '_slp_fb_skip';
	const META_PRIO  = '_slp_fb_priority'; // newly published: goes to the front of the daily queue
	const MAX_AGE    = 21600; // only share posts dated within the last 6 hours (skips backdated imports)

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 20, 3 );
		add_action( 'slp_fb_share', array( __CLASS__, 'enqueue' ), 10, 1 ); // legacy single events now only queue
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_slp_fb_save', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_slp_fb_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_slp_fb_callback', array( __CLASS__, 'callback' ) );
		add_action( 'admin_post_slp_fb_test', array( __CLASS__, 'test_share' ) );
		// Backfill: share already-published posts one at a time, spaced out.
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( 'slp_fb_backfill', array( __CLASS__, 'backfill_tick' ) );
		add_action( 'init', array( __CLASS__, 'ensure_cron' ) );
	}

	public static function schedules( $s ) {
		$s['slp_fb_15min'] = array( 'interval' => 900, 'display' => 'Every 15 minutes' );
		return $s;
	}
	public static function ensure_cron() {
		$o = self::opts();
		$on = ! empty( $o['backfill'] ) && ! empty( $o['page_token'] );
		$next = wp_next_scheduled( 'slp_fb_backfill' );
		if ( $on && ! $next ) { wp_schedule_event( time() + 60, 'slp_fb_15min', 'slp_fb_backfill' ); }
		if ( ! $on && $next ) { wp_clear_scheduled_hook( 'slp_fb_backfill' ); }
	}
	private static function backlog_query( $n, $count = false, $prio = false ) {
		$extra = $prio ? array( 'key' => self::META_PRIO, 'compare' => 'EXISTS' ) : array( 'key' => self::META_DONE, 'compare' => 'NOT EXISTS' );
		$args = array(
			'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $n,
			'orderby' => 'date', 'order' => 'ASC', 'fields' => 'ids', 'has_password' => false,
			'no_found_rows' => ! $count, 'ignore_sticky_posts' => true,
			'meta_query' => array(
				'relation' => 'AND',
				array( 'key' => self::META_DONE, 'compare' => 'NOT EXISTS' ),
				array( 'key' => self::META_SKIP, 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_slp_fb_bf_fail', 'compare' => 'NOT EXISTS' ),
				$extra,
			),
		);
		if ( $prio ) { $args['meta_key'] = self::META_PRIO; $args['orderby'] = 'meta_value_num'; $args['order'] = 'ASC'; }
		return new WP_Query( $args );
	}
	public static function priority_count() {
		$q = self::backlog_query( 1, true, true );
		return (int) $q->found_posts;
	}
	public static function enqueue( $post_id ) {
		if ( get_post_meta( $post_id, self::META_DONE, true ) ) { return; }
		if ( ! get_post_meta( $post_id, self::META_PRIO, true ) ) { update_post_meta( $post_id, self::META_PRIO, time() ); }
	}
	public static function backlog_count() {
		$q = self::backlog_query( 1, true );
		return (int) $q->found_posts;
	}
	public static function backfill_tick() {
		$o = self::opts();
		if ( empty( $o['backfill'] ) || empty( $o['page_token'] ) ) { return; }
		$gap = max( 30, (int) $o['backfill_gap'] ) * 60;
		if ( time() - (int) $o['backfill_last'] < $gap ) { return; }
		if ( get_transient( 'slp_fb_bf_lock' ) ) { return; }
		set_transient( 'slp_fb_bf_lock', 1, 300 );
		// One slot per gap for everything: newly published articles first, then the older archive.
		$q = self::backlog_query( 1, false, true );
		if ( empty( $q->posts ) ) { $q = self::backlog_query( 1 ); }
		if ( empty( $q->posts ) ) {
			$o['backfill'] = 0;
			self::save( $o );
			self::log( 'Backfill finished: every published post has been shared.' );
			delete_transient( 'slp_fb_bf_lock' );
			return;
		}
		$id = (int) $q->posts[0];
		$o['backfill_last'] = time();
		self::save( $o );
		update_post_meta( $id, '_slp_fb_tries', 3 ); // no fast retries for backfill items
		if ( ! self::share( $id ) ) { update_post_meta( $id, '_slp_fb_bf_fail', 1 ); }
		delete_transient( 'slp_fb_bf_lock' );
	}

	/* ---------- options ---------- */
	public static function opts() {
		$o = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), array(
			'app_id' => '1411750960875381', 'config_id' => '1796780804717732', 'app_secret' => '', 'page_id' => '', 'page_name' => '',
			'page_token' => '', 'enabled' => 1, 'log' => array(),
			'backfill' => 0, 'backfill_gap' => 120, 'backfill_last' => 0,
		) );
	}
	private static function save( $o ) { update_option( self::OPT, $o, false ); }
	private static function log( $msg ) {
		$o = self::opts();
		array_unshift( $o['log'], gmdate( 'Y-m-d H:i:s' ) . ' UTC  ' . $msg );
		$o['log'] = array_slice( $o['log'], 0, 30 );
		self::save( $o );
	}

	/* ---------- trigger ---------- */
	public static function on_transition( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || 'post' !== $post->post_type ) { return; }
		$o = self::opts();
		if ( empty( $o['enabled'] ) || empty( $o['page_token'] ) ) { return; }
		if ( get_post_meta( $post->ID, self::META_DONE, true ) || get_post_meta( $post->ID, self::META_SKIP, true ) ) { return; }
		if ( ! empty( $post->post_password ) ) { return; }
		// No instant share: the post waits in the daily queue, ahead of the older archive.
		self::enqueue( $post->ID );
	}

	/* ---------- share ---------- */
	public static function share( $post_id, $force = false ) {
		$post = get_post( $post_id );
		$o    = self::opts();
		if ( ! $post || 'publish' !== $post->post_status || empty( $o['page_token'] ) ) { return false; }
		if ( ! $force && get_post_meta( $post_id, self::META_DONE, true ) ) { return false; }
		$link  = get_permalink( $post );
		$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );

		// Ask Facebook to (re)scrape Open Graph tags so the featured image is current.
		wp_remote_post( self::GRAPH . '/', array( 'timeout' => 20, 'body' => array(
			'id' => $link, 'scrape' => 'true', 'access_token' => $o['page_token'],
		) ) );

		$r = wp_remote_post( self::GRAPH . '/' . rawurlencode( $o['page_id'] ) . '/feed', array(
			'timeout' => 30,
			'body'    => array( 'message' => $title, 'link' => $link, 'access_token' => $o['page_token'] ),
		) );
		$body = is_wp_error( $r ) ? array() : json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! empty( $body['id'] ) ) {
			update_post_meta( $post_id, self::META_DONE, sanitize_text_field( $body['id'] ) );
			delete_post_meta( $post_id, self::META_PRIO );
			$o = self::opts();
			$o['backfill_last'] = time(); // every share, manual ones too, uses up the slot
			self::save( $o );
			self::log( 'Shared #' . $post_id . ' "' . $title . '" -> ' . $body['id'] );
			return true;
		}
		$err = is_wp_error( $r ) ? $r->get_error_message() : ( isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . wp_remote_retrieve_response_code( $r ) );
		self::log( 'FAILED #' . $post_id . ': ' . $err );
		$tries = (int) get_post_meta( $post_id, '_slp_fb_tries', true ) + 1;
		update_post_meta( $post_id, '_slp_fb_tries', $tries );
		// Failed items stay in the queue; the next slot retries them (after 3 failures they are skipped).
		return false;
	}

	/* ---------- admin ---------- */
	public static function menu() {
		add_options_page( 'Facebook Auto-Post', 'Facebook Auto-Post', 'manage_options', 'slp-fb', array( __CLASS__, 'page' ) );
	}
	private static function cb_url() { return admin_url( 'admin-post.php?action=slp_fb_callback' ); }

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$o = self::opts();
		echo '<div class="wrap"><h1>Facebook Auto-Post</h1>';
		if ( isset( $_GET['msg'] ) ) { echo '<div class="notice notice-info"><p>' . esc_html( wp_unslash( $_GET['msg'] ) ) . '</p></div>'; }
		echo '<p>Status: <strong>' . ( $o['page_token'] ? 'Connected to ' . esc_html( $o['page_name'] ) . ' (' . esc_html( $o['page_id'] ) . ')' : 'Not connected' ) . '</strong></p>';
		echo '<p>OAuth redirect URI to whitelist in the Meta app: <code>' . esc_html( self::cb_url() ) . '</code></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'slp_fb_save' );
		echo '<input type="hidden" name="action" value="slp_fb_save"><table class="form-table">';
		echo '<tr><th>App ID</th><td><input name="app_id" class="regular-text" value="' . esc_attr( $o['app_id'] ) . '"></td></tr>';
		echo '<tr><th>Login config ID</th><td><input name="config_id" class="regular-text" value="' . esc_attr( $o['config_id'] ) . '"></td></tr>';
		echo '<tr><th>App Secret</th><td><input type="password" name="app_secret" class="regular-text" autocomplete="off" placeholder="' . ( $o['app_secret'] ? '(saved, leave blank to keep)' : '' ) . '"></td></tr>';
		echo '<tr><th>Page ID</th><td><input name="page_id" class="regular-text" value="' . esc_attr( $o['page_id'] ) . '"><p class="description">Required if you manage more than one Page. Only this Page will ever be posted to.</p></td></tr>';
		echo '<tr><th>Enabled</th><td><label><input type="checkbox" name="enabled" value="1" ' . checked( $o['enabled'], 1, false ) . '> Put newly published posts at the front of the queue</label></td></tr>';
		echo '<tr><th>Share older posts</th><td><label><input type="checkbox" name="backfill" value="1" ' . checked( $o['backfill'], 1, false ) . '> Share queued posts (one per slot)</label>';
		echo '<p>One post every <input name="backfill_gap" type="number" min="60" step="5" style="width:80px" value="' . esc_attr( (int) $o['backfill_gap'] ) . '"> minutes. Not yet shared: <strong>' . (int) self::backlog_count() . '</strong> (new articles first: <strong>' . (int) self::priority_count() . '</strong>). Last share: ' . ( $o['backfill_last'] ? esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', (int) $o['backfill_last'] ), 'M j, g:i a' ) ) : 'never' ) . '</p></td></tr>';
		echo '</table>';
		submit_button( 'Save settings' );
		echo '</form>';
		if ( $o['app_id'] && $o['app_secret'] ) {
			echo '<p><a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slp_fb_connect' ), 'slp_fb_connect' ) ) . '">' . ( $o['page_token'] ? 'Reconnect Facebook' : 'Connect Facebook' ) . '</a></p>';
		}
		if ( $o['page_token'] ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'slp_fb_test' );
			echo '<input type="hidden" name="action" value="slp_fb_test"><p>Share a published post now (post ID): <input name="post_id" size="8"> ';
			submit_button( 'Share now', 'secondary', 'submit', false );
			echo '</p></form>';
		}
		echo '<h2>Log</h2><pre style="background:#fff;padding:10px;max-height:300px;overflow:auto">' . esc_html( implode( "\n", $o['log'] ) ) . '</pre></div>';
	}

	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'msg', rawurlencode( $msg ), admin_url( 'options-general.php?page=slp-fb' ) ) );
		exit;
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'No.' ); }
		check_admin_referer( 'slp_fb_save' );
		$o = self::opts();
		$o['app_id']  = preg_replace( '/\D/', '', wp_unslash( $_POST['app_id'] ?? '' ) );
		$o['config_id'] = preg_replace( '/\D/', '', wp_unslash( $_POST['config_id'] ?? '' ) );
		$sec = trim( wp_unslash( $_POST['app_secret'] ?? '' ) );
		if ( '' !== $sec ) { $o['app_secret'] = preg_replace( '/[^a-f0-9]/i', '', $sec ); }
		$pid = preg_replace( '/\D/', '', wp_unslash( $_POST['page_id'] ?? '' ) );
		if ( $pid !== $o['page_id'] ) { $o['page_token'] = ''; $o['page_name'] = ''; } // never keep another Page's token
		$o['page_id'] = $pid;
		$o['enabled'] = empty( $_POST['enabled'] ) ? 0 : 1;
		$o['backfill'] = empty( $_POST['backfill'] ) ? 0 : 1;
		$o['backfill_gap'] = max( 30, absint( $_POST['backfill_gap'] ?? 120 ) );
		self::save( $o );
		self::back( 'Settings saved.' );
	}

	public static function connect() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'No.' ); }
		check_admin_referer( 'slp_fb_connect' );
		$o     = self::opts();
		$state = wp_generate_password( 24, false );
		set_transient( 'slp_fb_state_' . get_current_user_id(), $state, 900 );
		$url = add_query_arg( array(
			'client_id'     => $o['app_id'],
			'redirect_uri'  => rawurlencode( self::cb_url() ),
			'state'         => $state,
			'response_type' => 'code',
		), self::DIALOG );
		$url = $o['config_id']
			? add_query_arg( 'config_id', $o['config_id'], $url ) // Facebook Login for Business configuration
			: add_query_arg( 'scope', 'pages_show_list,pages_read_engagement,pages_manage_posts', $url );
		wp_redirect( $url ); // external
		exit;
	}

	private static function get( $path, $args ) {
		$r = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $args ), self::GRAPH . $path ), array( 'timeout' => 30 ) );
		return is_wp_error( $r ) ? array( 'error' => array( 'message' => $r->get_error_message() ) ) : json_decode( wp_remote_retrieve_body( $r ), true );
	}

	public static function callback() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'No.' ); }
		$o     = self::opts();
		$state = get_transient( 'slp_fb_state_' . get_current_user_id() );
		delete_transient( 'slp_fb_state_' . get_current_user_id() );
		if ( ! $state || ! hash_equals( $state, (string) ( $_GET['state'] ?? '' ) ) ) { self::back( 'Connect failed: bad state, try again.' ); }
		if ( empty( $_GET['code'] ) ) { self::back( 'Connect cancelled: ' . sanitize_text_field( wp_unslash( $_GET['error_description'] ?? 'no code' ) ) ); }
		$t = self::get( '/oauth/access_token', array(
			'client_id' => $o['app_id'], 'client_secret' => $o['app_secret'],
			'redirect_uri' => self::cb_url(), 'code' => sanitize_text_field( wp_unslash( $_GET['code'] ) ),
		) );
		if ( empty( $t['access_token'] ) ) { self::back( 'Token exchange failed: ' . ( $t['error']['message'] ?? 'unknown' ) ); }
		$ll = self::get( '/oauth/access_token', array(
			'grant_type' => 'fb_exchange_token', 'client_id' => $o['app_id'],
			'client_secret' => $o['app_secret'], 'fb_exchange_token' => $t['access_token'],
		) );
		if ( empty( $ll['access_token'] ) ) { self::back( 'Long-lived exchange failed: ' . ( $ll['error']['message'] ?? 'unknown' ) ); }
		$acc = self::get( '/me/accounts', array( 'fields' => 'id,name,access_token', 'limit' => '100', 'access_token' => $ll['access_token'] ) );
		$pick = null; $seen = array();
		foreach ( (array) ( $acc['data'] ?? array() ) as $p ) {
			$seen[] = $p['name'] . ' (' . $p['id'] . ')';
			if ( $o['page_id'] && $p['id'] === $o['page_id'] ) { $pick = $p; }
		}
		self::log( 'Pages granted: ' . ( $seen ? implode( ', ', $seen ) : 'none' ) . ( isset( $acc['error']['message'] ) ? ' [' . $acc['error']['message'] . ']' : '' ) );
		if ( ! $pick && $o['page_id'] ) {
			// /me/accounts can omit Pages granted via Facebook Login for Business: ask for the Page directly.
			$pg = self::get( '/' . $o['page_id'], array( 'fields' => 'id,name,access_token', 'access_token' => $ll['access_token'] ) );
			if ( ! empty( $pg['access_token'] ) && (string) $pg['id'] === $o['page_id'] ) { $pick = $pg; }
			elseif ( isset( $pg['error']['message'] ) ) { self::log( 'Direct Page lookup failed: ' . $pg['error']['message'] ); }
		}
		if ( ! $pick && ! $o['page_id'] && 1 === count( $seen ) ) { $pick = $acc['data'][0]; }
		if ( ! $pick ) { self::back( 'Not connected. Set Page ID to one of these and click Reconnect: ' . ( $seen ? implode( ', ', $seen ) : 'no Pages were granted' ) ); }
		$o['page_id']    = $pick['id'];
		$o['page_name']  = $pick['name'];
		$o['page_token'] = $pick['access_token']; // derived from a long-lived user token: does not expire
		self::save( $o );
		self::log( 'Connected to Page ' . $pick['name'] . ' (' . $pick['id'] . ')' );
		self::back( 'Connected to ' . $pick['name'] . '.' );
	}

	public static function test_share() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'No.' ); }
		check_admin_referer( 'slp_fb_test' );
		$id = absint( $_POST['post_id'] ?? 0 );
		$ok = $id ? self::share( $id, true ) : false;
		self::back( $ok ? 'Shared post #' . $id . '.' : 'Share failed, see log.' );
	}
}
SLP_FB_Autopost::init();
