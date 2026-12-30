<?php
/**
 * Plugin Name: Single Post Layout
 * Description: One shared single blog post layout for Smart Life Picks, Build Better Website and Smart Hosting Picks. Works on stored posts as they are. To go back to the old layout, delete or rename this file.
 * Version: 1.0.1
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* true = everyone sees it. false = only pages opened with ?spl=1 */
if ( ! defined( 'SPL_LIVE' ) ) { define( 'SPL_LIVE', false ); }

add_filter( 'template_include', function ( $t ) {
	if ( ! is_singular( 'post' ) ) { return $t; }
	if ( ! SPL_LIVE && empty( $_GET['spl'] ) ) { return $t; }
	$f = __DIR__ . '/spl-tpl/single.php';
	return is_readable( $f ) ? $f : $t;
}, 1000 );

/* Empty the page cache once after each change of version or live switch. */
add_action( 'init', function () {
	$v = '1.0.1' . ( SPL_LIVE ? '-live' : '-preview' );
	if ( get_option( 'spl_version' ) !== $v ) { update_option( 'spl_version', $v ); do_action( 'litespeed_purge_all' ); }
}, 99 );

/* ---------- per-site settings ---------- */
function spl_cfg() {
	static $c = null;
	if ( null !== $c ) { return $c; }
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( false !== strpos( $host, 'smarthostingpicks' ) ) {
		$offers = get_category_by_slug( 'offers' );
		$c = array(
			'key'      => 'shp',
			'cta_h'    => 'Looking for a better hosting deal?',
			'cta_p'    => 'See the coupons and plan prices we track, then pick the one that fits.',
			'cta_btn'  => 'Browse hot deals',
			'cta_url'  => $offers ? get_category_link( $offers ) : home_url( '/' ),
			'pick_cat' => $offers ? $offers->term_id : 0,
			'author'   => array(
				'role' => 'Smart Hosting Picks',
				'bio'  => 'Salahuddin Ahmed runs Smart Hosting Picks. Plan limits, sale prices and renewal prices come from each provider’s own website or affiliate program.',
				'link' => home_url( '/about/' ), 'label' => 'About Smart Hosting Picks',
			),
		);
	} else {
		$slp = false !== strpos( $host, 'smartlife-picks' );
		$c = array(
			'key'      => $slp ? 'slp' : 'bbw',
			'cta_h'    => bbw_t( 'Need a website that converts?' ),
			'cta_p'    => bbw_t( 'ctasub' ),
			'cta_btn'  => bbw_t( 'Get in touch' ),
			'cta_url'  => bbw_page_url( 'contact' ),
			'pick_cat' => 0,
			'author'   => $slp ? array(
				'role' => 'Pen name',
				'bio'  => 'Harrison Stewart is the pen name we use for the articles on Smart Life Picks. They’re based on research, specs, pricing and verified buyer feedback, not hands-on tests.',
				'link' => home_url( '/about/' ), 'label' => 'About Smart Life Picks',
			) : null,
		);
	}
	return $c;
}

/* ---------- words ---------- */
function spl_lang() { return function_exists( 'bbw_lang' ) ? bbw_lang() : 'en'; }
function spl_t( $s ) {
	static $T = array(
		'bn' => array( 'Part' => 'পর্ব', 'Copy link' => 'লিংক কপি', 'Copied' => 'কপি হয়েছে', 'Continue reading' => 'আরও পড়ুন', 'More articles you may like' => 'আরও যেসব লেখা ভালো লাগতে পারে', 'View all articles' => 'সব লেখা দেখুন', 'Read article' => 'লেখাটি পড়ুন', 'Previous guide' => 'আগের লেখা', 'Next guide' => 'পরের লেখা', 'Read next' => 'এরপর পড়ুন', 'The short version' => 'সংক্ষেপে' ),
		'es' => array( 'Part' => 'Parte', 'Copy link' => 'Copiar enlace', 'Copied' => 'Copiado', 'Continue reading' => 'Sigue leyendo', 'More articles you may like' => 'Más artículos que te pueden gustar', 'View all articles' => 'Ver todos los artículos', 'Read article' => 'Leer artículo', 'Previous guide' => 'Guía anterior', 'Next guide' => 'Guía siguiente', 'Read next' => 'Lee después', 'The short version' => 'En resumen' ),
		'fr' => array( 'Part' => 'Partie', 'Copy link' => 'Copier le lien', 'Copied' => 'Copié', 'Continue reading' => 'Continuer la lecture', 'More articles you may like' => 'D’autres articles à découvrir', 'View all articles' => 'Voir tous les articles', 'Read article' => 'Lire l’article', 'Previous guide' => 'Guide précédent', 'Next guide' => 'Guide suivant', 'Read next' => 'À lire ensuite', 'The short version' => 'En bref' ),
		'de' => array( 'Part' => 'Teil', 'Copy link' => 'Link kopieren', 'Copied' => 'Kopiert', 'Continue reading' => 'Weiterlesen', 'More articles you may like' => 'Weitere Artikel für Sie', 'View all articles' => 'Alle Artikel ansehen', 'Read article' => 'Artikel lesen', 'Previous guide' => 'Vorheriger Artikel', 'Next guide' => 'Nächster Artikel', 'Read next' => 'Als Nächstes lesen', 'The short version' => 'Kurz gefasst' ),
	);
	$l = spl_lang();
	if ( isset( $T[ $l ][ $s ] ) ) { return $T[ $l ][ $s ]; }
	return function_exists( 'bbw_t' ) ? bbw_t( $s ) : $s;
}

/* ---------- small helpers ---------- */
function spl_cat( $post ) {
	$cats = get_the_category( is_object( $post ) ? $post->ID : $post );
	if ( ! $cats ) { return null; }
	if ( 'shp' === spl_cfg()['key'] ) { foreach ( $cats as $c ) { if ( $c->parent ) { return $c; } } }
	return $cats[0];
}
function spl_read( $post ) {
	if ( function_exists( 'bbw_read_time' ) ) { return bbw_read_time( $post ); }
	$w = str_word_count( wp_strip_all_tags( get_post_field( 'post_content', $post ) ) );
	return max( 2, (int) ceil( $w / 200 ) );
}
function spl_img( $post, $size = 'medium_large' ) {
	$u = get_the_post_thumbnail_url( $post, $size );
	return $u ? $u : ( function_exists( 'bbw_img' ) ? bbw_img( $post, $size ) : '' );
}
function spl_initials( $name ) {
	return implode( '', array_map( function ( $w ) { return mb_substr( $w, 0, 1 ); }, array_slice( explode( ' ', $name ), 0, 2 ) ) );
}
function spl_posts( $args, $not, $n ) {
	return $n < 1 ? array() : get_posts( array_merge( array( 'numberposts' => $n, 'post_status' => 'publish', 'post__not_in' => $not, 'lang' => spl_lang() ), $args ) );
}

/* End position of the element whose opening tag starts at $pos (balanced for that tag name). */
function spl_end( $html, $pos, $tag ) {
	$depth = 0; $off = $pos;
	while ( preg_match( '#<(/?)' . $tag . '\b[^>]*>#i', $html, $m, PREG_OFFSET_CAPTURE, $off ) ) {
		$off = $m[0][1] + strlen( $m[0][0] );
		$depth += '/' === $m[1][0] ? -1 : 1;
		if ( $depth <= 0 ) { return $off; }
	}
	return false;
}
function spl_inner( $html, $pos, $tag ) {
	$end = spl_end( $html, $pos, $tag );
	if ( false === $end ) { return ''; }
	$open = strpos( $html, '>', $pos ) + 1;
	return substr( $html, $open, strrpos( substr( $html, 0, $end ), '<' ) - $open );
}
/* Cut every element that starts with $open out of $html. */
function spl_cut( $html, $open, $tag ) {
	while ( false !== ( $p = strpos( $html, $open ) ) ) {
		$e = spl_end( $html, $p, $tag );
		if ( false === $e ) { break; }
		$html = substr( $html, 0, $p ) . substr( $html, $e );
	}
	return $html;
}

/* Smart Hosting Picks: many posts are Elementor sections around one block of plain HTML.
   Returns [content, intro line, pick box]. Unknown shapes come back untouched. */
function spl_unwrap( $html ) {
	$html = spl_cut( $html, '<div class="shp-caps"', 'div' );
	$html = spl_cut( $html, '<figure class="shp-hero-img"', 'figure' );
	if ( ! preg_match( '#<div[^>]*class="elementor elementor-\d+#', $html, $m, PREG_OFFSET_CAPTURE ) ) { return array( $html, '', '' ); }
	$start = $m[0][1]; $end = spl_end( $html, $start, 'div' );
	if ( false === $end ) { return array( $html, '', '' ); }
	$el = substr( $html, $start, $end - $start );
	$lead = ''; $body = ''; $pick = '';
	preg_match_all( '#<div[^>]*\bdata-widget_type="([a-z-]+)\.[^"]*"[^>]*>#', $el, $w, PREG_OFFSET_CAPTURE );
	foreach ( $w[0] as $i => $hit ) {
		$in = trim( spl_inner( $el, $hit[1], 'div' ) );
		if ( 'shortcode' === $w[1][ $i ][0] && ( $p = strpos( $in, '<div class="elementor-shortcode"' ) ) !== false ) { $body .= spl_inner( $in, $p, 'div' ); }
		elseif ( '' === $body && 'text-editor' === $w[1][ $i ][0] ) { $lead .= ' ' . wp_strip_all_tags( $in ); }
		elseif ( '' !== $body ) { $pick .= $in; }
	}
	if ( '' === trim( $body ) ) { return array( $html, '', '' ); }
	return array( substr( $html, 0, $start ) . $body . substr( $html, $end ), trim( $lead ), $pick );
}

/* Split at the top-level H2s. Sponsored banners and the newsletter become their own blocks. */
function spl_blocks( $html ) {
	$blocks = array(); $depth = 0; $last = 0; $type = 'intro'; $off = 0;
	$push = function ( $to, $next ) use ( &$blocks, &$last, &$type, $html ) {
		$h = substr( $html, $last, $to - $last );
		if ( '' !== trim( wp_strip_all_tags( $h ) ) || preg_match( '#<(img|iframe|video|form|table|hr)\b#i', $h ) ) { $blocks[] = array( 'type' => $type, 'html' => $h ); }
		$last = $to; $type = $next;
	};
	$re = '#<!--.*?-->|<(script|style|template)\b.*?</\1>|<(/?)(h2|div|section|article|aside|figure|table|ul|ol|blockquote|details|form|pre)\b[^>]*>#is';
	while ( preg_match( $re, $html, $m, PREG_OFFSET_CAPTURE, $off ) ) {
		$at = $m[0][1]; $off = $at + strlen( $m[0][0] );
		if ( ! isset( $m[3] ) || '' === $m[3][0] ) { continue; }
		$tag = strtolower( $m[3][0] ); $close = '/' === $m[2][0];
		if ( 'h2' === $tag ) { if ( ! $close && 0 === $depth ) { $push( $at, 'part' ); } continue; }
		if ( ! $close && 0 === $depth ) {
			$own = strpos( $m[0][0], 'slp-ad' ) !== false ? 'ad' : ( strpos( $m[0][0], 'bbw-nl' ) !== false ? 'nl' : '' );
			if ( $own && ( $end = spl_end( $html, $at, $tag ) ) ) { $push( $at, $own ); $push( $end, 'more' ); $off = $end; continue; }
		}
		$depth = max( 0, $depth + ( $close ? -1 : 1 ) );
	}
	$push( strlen( $html ), '' );
	return $blocks;
}

/* H2 ids for the On This Page list (same ids as before: sec-1, sec-2 ...). */
function spl_toc( $html, &$toc ) {
	if ( function_exists( 'bbw_toc_content' ) ) { return bbw_toc_content( $html, $toc ); }
	$toc = array(); $i = 0;
	return preg_replace_callback( '#<h2([^>]*)>(.*?)</h2>#is', function ( $m ) use ( &$toc, &$i ) {
		$id = 'sec-' . ( ++$i );
		$toc[] = array( 'id' => $id, 't' => preg_replace( '/^\d+\.\s*/', '', wp_strip_all_tags( $m[2] ) ) );
		return '<h2 id="' . $id . '"' . preg_replace( '#\sid="[^"]*"#', '', $m[1] ) . '>' . $m[2] . '</h2>';
	}, $html );
}
