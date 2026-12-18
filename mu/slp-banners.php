<?php
/**
 * Plugin Name: SLP Brand Banners
 * Description: Shows a matching Impact brand banner inside posts and under the sidebar table of contents. Banners are hosted locally (lazy-loaded, sponsored links, Impact impression pixel).
 * Version: 1.0.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SLP_Banners {
	const OPT     = 'slp_banners';      // slug => [ [a,c,p,w,h,alt,ad], ... ]
	const OPT_CAT = 'slp_banner_cats';  // category slug => [ brand slugs ]

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'the_content', array( __CLASS__, 'in_post' ), 30 );
		add_action( 'wp_footer', array( __CLASS__, 'sidebar' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'css' ), 30 );
	}

	/* ---------- REST (admins only) ---------- */
	public static function routes() {
		$perm = function () { return current_user_can( 'manage_options' ); };
		register_rest_route( 'slp/v1', '/banners', array(
			array( 'methods' => 'GET', 'permission_callback' => $perm, 'callback' => function () {
				return array( 'banners' => get_option( self::OPT, array() ), 'cats' => get_option( self::OPT_CAT, array() ) );
			} ),
			array( 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => function ( $r ) {
				if ( is_array( $r['banners'] ) ) { update_option( self::OPT, $r['banners'], false ); }
				if ( is_array( $r['cats'] ) ) { update_option( self::OPT_CAT, $r['cats'], false ); }
				do_action( 'litespeed_purge_all' );
				return array( 'brands' => count( get_option( self::OPT, array() ) ), 'cats' => count( get_option( self::OPT_CAT, array() ) ) );
			} ),
		) );
		// Purge the LiteSpeed page cache so visitors see banner changes.
		register_rest_route( 'slp/v1', '/purge', array(
			'methods' => 'POST', 'permission_callback' => $perm, 'callback' => function () {
				do_action( 'litespeed_purge_all' );
				return array( 'purged' => true );
			},
		) );
		// Download one remote banner image into the media library. Returns attachment id.
		register_rest_route( 'slp/v1', '/banners/fetch', array(
			'methods' => 'POST', 'permission_callback' => $perm, 'callback' => array( __CLASS__, 'fetch' ),
		) );
	}

	public static function fetch( $r ) {
		$src = esc_url_raw( (string) $r['src'] );
		$ad  = preg_replace( '/[^0-9]/', '', (string) $r['ad'] );
		if ( ! $src || ! preg_match( '#^https://a\.impactradius-go\.com/display-ad/\d+-\d+$#', $src ) ) {
			return new WP_Error( 'bad_src', 'Only Impact display-ad URLs', array( 'status' => 400 ) );
		}
		$found = get_posts( array( 'post_type' => 'attachment', 'meta_key' => '_slp_banner_ad', 'meta_value' => $ad, 'fields' => 'ids', 'numberposts' => 1, 'post_status' => 'any' ) );
		if ( $found ) { return array( 'id' => $found[0], 'cached' => true ); }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $src, 30 );
		if ( is_wp_error( $tmp ) ) { return $tmp; }
		$mime = wp_get_image_mime( $tmp );
		$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp' );
		if ( ! isset( $ext[ $mime ] ) ) { @unlink( $tmp ); return new WP_Error( 'bad_type', 'Not an image', array( 'status' => 400 ) ); }
		$name = sanitize_file_name( (string) $r['name'] );
		$file = array( 'name' => ( $name ? $name : 'banner' ) . '-' . $ad . '.' . $ext[ $mime ], 'tmp_name' => $tmp );
		$id   = media_handle_sideload( $file, 0, sanitize_text_field( (string) $r['alt'] ) );
		if ( is_wp_error( $id ) ) { @unlink( $tmp ); return $id; }
		update_post_meta( $id, '_slp_banner_ad', $ad );
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $r['alt'] ) );
		return array( 'id' => $id );
	}

	/* ---------- picking ---------- */
	private static $picked = null;

	private static function brand_for_post( $post ) {
		$all = get_option( self::OPT, array() );
		if ( preg_match_all( '#/go/([a-z0-9-]+)#', (string) $post->post_content, $m ) ) {
			$counts = array_count_values( $m[1] );
			arsort( $counts );
			foreach ( array_keys( $counts ) as $slug ) {
				if ( ! empty( $all[ $slug ] ) ) { return $slug; }
			}
		}
		$cats = get_option( self::OPT_CAT, array() );
		foreach ( get_the_category( $post->ID ) as $c ) {
			if ( ! empty( $cats[ $c->slug ] ) ) {
				$list = array_values( array_filter( $cats[ $c->slug ], function ( $s ) use ( $all ) { return ! empty( $all[ $s ] ); } ) );
				if ( $list ) { return $list[ $post->ID % count( $list ) ]; }
			}
		}
		return '';
	}

	private static function pick() {
		if ( null !== self::$picked ) { return self::$picked; }
		self::$picked = array();
		if ( ! is_singular( 'post' ) ) { return self::$picked; }
		$post = get_queried_object();
		if ( ! $post || ! empty( $post->post_password ) ) { return self::$picked; }
		$slug = self::brand_for_post( $post );
		if ( ! $slug ) { return self::$picked; }
		$items = get_option( self::OPT, array() )[ $slug ];
		$wide  = array_values( array_filter( $items, function ( $b ) { return $b['h'] > 0 && $b['w'] / $b['h'] >= 1.5; } ) );
		$side  = array_values( array_filter( $items, function ( $b ) { return $b['h'] > 0 && $b['w'] / $b['h'] < 1.5; } ) );
		$seed  = (int) $post->ID;
		self::$picked = array(
			'wide' => $wide ? $wide[ $seed % count( $wide ) ] : ( $side ? $side[ $seed % count( $side ) ] : null ),
			'side' => $side ? $side[ ( $seed + 1 ) % count( $side ) ] : ( $wide ? $wide[ ( $seed + 1 ) % count( $wide ) ] : null ),
		);
		return self::$picked;
	}

	private static function html( $b, $class, $sizes ) {
		if ( ! $b || empty( $b['a'] ) ) { return ''; }
		$img = wp_get_attachment_image( (int) $b['a'], 'large', false, array(
			'class' => 'slp-ad-img', 'loading' => 'lazy', 'decoding' => 'async', 'sizes' => $sizes,
			'alt' => isset( $b['alt'] ) ? $b['alt'] : 'Sponsored offer',
		) );
		if ( ! $img ) { return ''; }
		$out  = '<div class="slp-ad ' . esc_attr( $class ) . '"><span class="slp-ad-lbl">Sponsored</span>';
		$out .= '<a href="' . esc_url( $b['c'] ) . '" target="_blank" rel="sponsored nofollow noopener">' . $img . '</a>';
		if ( ! empty( $b['p'] ) ) {
			$out .= '<img class="slp-ad-px" src="' . esc_url( $b['p'] ) . '" width="1" height="1" alt="" loading="lazy" aria-hidden="true">';
		}
		return $out . '</div>';
	}

	/* ---------- output ---------- */
	public static function in_post( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) { return $content; }
		$p = self::pick();
		if ( empty( $p['wide'] ) ) { return $content; }
		$ad = self::html( $p['wide'], 'slp-ad-wide', '(max-width: 820px) 100vw, 760px' );
		// Before the 3rd H2 (after two full sections); else at the end.
		$pos = -1; $off = 0;
		for ( $i = 0; $i < 3; $i++ ) {
			$pos = stripos( $content, '<h2', $off );
			if ( false === $pos ) { break; }
			$off = $pos + 3;
		}
		if ( false !== $pos && $pos > 0 && $i === 3 ) {
			return substr( $content, 0, $pos ) . $ad . substr( $content, $pos );
		}
		return $content . $ad;
	}

	public static function sidebar() {
		$p = self::pick();
		if ( empty( $p['side'] ) ) { return; }
		echo '<template id="slp-sb">' . self::html( $p['side'], 'slp-ad-side', '300px' ) . '</template>';
		echo '<script>(function(){if(window.innerWidth<1024)return;var t=document.getElementById("slp-sb"),a=document.querySelector("aside.bbw-toc");if(t&&a)a.appendChild(t.content.cloneNode(true));})();</script>';
	}

	public static function css() {
		if ( ! is_singular( 'post' ) ) { return; }
		echo '<style id="slp-ad-css">.slp-ad{position:relative;margin:28px auto;text-align:center;max-width:760px}.slp-ad a{display:block;line-height:0}.slp-ad-img{width:100%;height:auto;border-radius:10px;box-shadow:0 2px 10px rgba(0,0,0,.08)}.slp-ad-lbl{display:block;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#8a8f98;margin-bottom:6px;text-align:left}.slp-ad-px{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none}.slp-ad-side{margin:18px 0 0;max-width:100%}.slp-ad-side .slp-ad-img{max-height:420px;object-fit:contain}</style>';
	}
}
SLP_Banners::init();
