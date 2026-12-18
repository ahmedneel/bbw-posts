<?php
/**
 * Plugin Name: SLP SEO Extras
 * Description: Small SEO fixes for Smart Life Picks: Yoast organization logo (one-time), homepage H1 styling helper.
 * Version: 1.1.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// One-time: point Yoast's Organization schema at the Smart Life Picks logo.
add_action( 'admin_init', function () {
	if ( get_option( 'slp_seo_extras_v' ) === '1' || ! class_exists( 'WPSEO_Options' ) ) { return; }
	$logo_id = 2902;
	$url     = wp_get_attachment_url( $logo_id );
	if ( ! $url ) { return; }
	WPSEO_Options::set( 'company_or_person', 'company' );
	WPSEO_Options::set( 'company_name', 'Smart Life Picks' );
	WPSEO_Options::set( 'company_logo', $url );
	WPSEO_Options::set( 'company_logo_id', $logo_id );
	update_option( 'slp_seo_extras_v', '1', false );
} );

// Visually hidden heading helper (used by the homepage H1).
add_action( 'wp_head', function () {
	echo '<style>.slp-sr{position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}</style>' . "\n";
}, 99 );

// Lifestyle-first ordering for category lists in the header and homepage sections.
function slp_priority_cats( $cats ) {
	$first = array( 'fashion-style', 'travel', 'health-wellness', 'beauty-fragrance', 'home-office', 'kitchen-dining' );
	usort( $cats, function ( $a, $b ) use ( $first ) {
		$ia = array_search( $a->slug, $first, true );
		$ib = array_search( $b->slug, $first, true );
		$ia = false === $ia ? 99 : $ia;
		$ib = false === $ib ? 99 : $ib;
		return $ia === $ib ? ( $b->count - $a->count ) : ( $ia - $ib );
	} );
	return $cats;
}
