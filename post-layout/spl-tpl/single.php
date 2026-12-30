<?php
/* Shared single post layout. Site header and footer stay the site's own. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
while ( have_posts() ) : the_post();
$cfg = spl_cfg(); $p = get_post(); $c = spl_cat( $p ); $en = 'en' === spl_lang();

$content = apply_filters( 'the_content', get_the_content() );
$lead = ''; $pickbox = '';
if ( 'shp' === $cfg['key'] ) { list( $content, $lead, $pickbox ) = spl_unwrap( $content ); }
$toc = array(); $content = spl_toc( $content, $toc );

/* the site's own takeaways box gets the pill + serif title look */
$content = preg_replace( '#(<div class="bbw-takeaways">\s*)<h3[^>]*>(.*?)</h3>#s', '$1<span class="spl-tag">$2</span><h3>' . esc_html( spl_t( 'The short version' ) ) . '</h3>', $content );
$content = preg_replace( array( '#<table\b#i', '#</table>#i' ), array( '<div class="spl-tw"><table', '</table></div>' ), $content );
$blocks = spl_blocks( $content );

$sub = $lead;
if ( ! $sub && has_excerpt() ) { $sub = wp_strip_all_tags( get_the_excerpt() ); }
if ( ! $sub ) { $sub = trim( (string) get_post_meta( $p->ID, '_yoast_wpseo_metadesc', true ) ); if ( strpos( $sub, '%%' ) !== false ) { $sub = ''; } }

$aname = get_the_author_meta( 'display_name', $p->post_author );
$prof  = 'bbw' === $cfg['key'] ? bbw_profile() : null;
$photo = $prof ? $prof['photo'] : '';
$aurl  = function_exists( 'bbw_author_url' ) ? bbw_author_url() : $cfg['author']['link'];
$av    = $photo ? '<img src="' . esc_url( $photo ) . '" alt="" loading="lazy">' : esc_html( spl_initials( $aname ) );
$home  = function_exists( 'bbw_url' ) ? bbw_url() : home_url( '/' );
$curl  = $c ? get_category_link( $c ) : $home;
$url   = rawurlencode( get_permalink() ); $tt = rawurlencode( html_entity_decode( get_the_title(), ENT_QUOTES, 'UTF-8' ) );
$tags  = get_the_tags(); $tags = is_array( $tags ) ? $tags : array();

$tid = get_post_thumbnail_id( $p );
$cap = $tid ? wp_get_attachment_caption( $tid ) : ''; if ( ! $cap && $tid ) { $cap = get_post_meta( $tid, '_wp_attachment_image_alt', true ); }
if ( $cap && 0 === strcasecmp( trim( $cap ), trim( wp_strip_all_tags( get_the_title() ) ) ) ) { $cap = ''; }

/* suggestions: three cards after the article, one more inside the dark box */
$rel = array();
if ( $c ) { $rel = function_exists( 'bbw_rel_posts' ) ? (array) bbw_rel_posts( $p, $c ) : spl_posts( array( 'category' => $c->term_id ), array( $p->ID ), 3 ); }
$rel  = array_slice( array_values( array_filter( $rel ) ), 0, 3 );
$seen = array_merge( array( $p->ID ), wp_list_pluck( $rel, 'ID' ) );
$rel  = array_merge( $rel, spl_posts( array(), $seen, 3 - count( $rel ) ) );
$seen = array_merge( array( $p->ID ), wp_list_pluck( $rel, 'ID' ) );
$pc   = $cfg['pick_cat'] ? $cfg['pick_cat'] : ( $c ? $c->term_id : 0 );
$pick = $pc ? spl_posts( array( 'category' => $pc ), $seen, 1 ) : array();
if ( ! $pick ) { $pick = spl_posts( array(), $seen, 1 ); }
$pick = $pick ? $pick[0] : null;
$prev = get_previous_post(); $next = get_next_post();

/* number the headings only when the post does not already number its own */
$own = false;
foreach ( $toc as $t ) { if ( preg_match( '/^(\d|[০-৯]|(step|day|paso|étape|schritt|ধাপ)\s*[\d০-৯])/iu', $t['t'] ) ) { $own = true; } }
if ( preg_match( '#<h2[^>]*>\s*(<[^>]+>)*\s*\d+[.)]#', $content ) ) { $own = true; }
$rr = array( 'related reading', mb_strtolower( spl_t( 'Related reading' ) ) );
?>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,500&family=Plus+Jakarta+Sans:wght@500;600;700<?php echo 'bn' === spl_lang() ? '&family=Noto+Serif+Bengali:wght@600;700' : ''; ?>&display=swap">
<style id="spl-css"><?php echo file_get_contents( __DIR__ . '/post.css' ); ?></style>
<div class="spl spl-<?php echo esc_attr( $cfg['key'] ); ?>" lang="<?php echo esc_attr( spl_lang() ); ?>">

<div class="spl-head spl-wrap">
  <nav class="spl-crumb" aria-label="Breadcrumb"><a href="<?php echo esc_url( $home ); ?>"><?php echo esc_html( spl_t( 'Home' ) ); ?></a><?php if ( $c ) : ?> <i>/</i> <a href="<?php echo esc_url( $curl ); ?>"><b><?php echo esc_html( $c->name ); ?></b></a><?php endif; ?></nav>
  <?php if ( $c ) : ?><a class="spl-cat" href="<?php echo esc_url( $curl ); ?>"><?php echo esc_html( $c->name ); ?></a><?php endif; ?>
  <h1><?php the_title(); ?></h1>
  <?php if ( $sub ) : ?><p class="spl-sub"><?php echo esc_html( $sub ); ?></p><?php endif; ?>
  <div class="spl-by">
    <span class="spl-av"><?php echo $av; ?></span>
    <div class="spl-who"><span><?php echo esc_html( spl_t( 'Written by' ) ); ?> <a href="<?php echo esc_url( $aurl ); ?>"><?php echo esc_html( $aname ); ?></a></span>
      <small><?php echo esc_html( get_the_date() ); ?> <i>•</i> <b><?php echo (int) spl_read( $p ) . ' ' . esc_html( spl_t( 'min read' ) ); ?></b></small></div>
    <div class="spl-acts"><?php if ( get_the_modified_date( 'Ymd' ) > get_the_date( 'Ymd' ) ) : ?><span class="spl-chip"><?php echo esc_html( spl_t( 'Updated' ) ); ?>: <?php echo esc_html( get_the_modified_date() ); ?></span><?php endif; ?><button type="button" class="spl-chip" data-spl-copy="<?php echo esc_attr( spl_t( 'Copied' ) ); ?>"><?php echo esc_html( spl_t( 'Copy link' ) ); ?></button><button type="button" class="spl-chip" data-spl-share hidden><?php echo esc_html( spl_t( 'Share' ) ); ?></button></div>
  </div>
</div>

<?php if ( $tid || function_exists( 'bbw_img' ) ) : ?>
<div class="spl-wrap"><figure class="spl-hero"><div class="spl-himg"><?php
  echo $tid ? wp_get_attachment_image( $tid, 'full', false, array( 'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async', 'data-no-lazy' => '1', 'sizes' => '(max-width:1240px) 94vw, 1136px' ) ) : '<img src="' . esc_url( spl_img( $p, 'full' ) ) . '" alt="">';
  if ( $c ) { echo '<span class="spl-pin">' . esc_html( $c->name ) . '</span>'; } ?></div>
  <?php if ( $cap ) : ?><figcaption><?php echo esc_html( $cap ); ?></figcaption><?php endif; ?></figure></div>
<?php endif; ?>

<div class="spl-wrap bbw-slayout spl-cols<?php echo $toc ? '' : ' spl-notoc'; ?>">
  <?php if ( $toc ) : ?><aside class="bbw-toc"><h4><?php echo esc_html( spl_t( 'On this page' ) ); ?></h4><ol><?php foreach ( $toc as $t ) : ?><li><a href="#<?php echo esc_attr( $t['id'] ); ?>"><?php echo esc_html( $t['t'] ); ?></a></li><?php endforeach; ?></ol></aside><?php endif; ?>
  <main class="bbw-main">
    <?php if ( $toc ) : ?><details class="bbw-mtoc"><summary><?php echo esc_html( spl_t( 'On this page' ) ); ?></summary><ol><?php foreach ( $toc as $t ) : ?><li><a href="#<?php echo esc_attr( $t['id'] ); ?>"><?php echo esc_html( $t['t'] ); ?></a></li><?php endforeach; ?></ol></details><?php endif; ?>
    <div class="bbw-content">
    <?php
    $n = 0; $drop = false;
    foreach ( $blocks as $b ) {
      $h = $b['html'];
      if ( 'ad' === $b['type'] || 'nl' === $b['type'] ) { echo '<div class="spl-own spl-own-' . $b['type'] . '">' . $h . '</div>'; continue; }
      $pill = ''; $cls = 'spl-card';
      if ( 'part' === $b['type'] && preg_match( '#^<h2[^>]*>(.*?)</h2>#is', $h, $m ) ) {
        if ( in_array( mb_strtolower( trim( wp_strip_all_tags( $m[1] ) ) ), $rr, true ) ) { $cls .= ' spl-rr'; $pill = spl_t( 'Read next' ); }
        else {
          $n++; $pill = spl_t( 'Part' ) . ' ' . sprintf( '%02d', $n );
          if ( ! $own ) { $h = '<h2 data-n="' . $n . '. "' . substr( $h, 3 ); }
        }
      }
      if ( 'intro' === $b['type'] && 'bn' !== spl_lang() ) {
        $h = preg_replace_callback( '#<p>(.*?)</p>#su', function ( $m ) use ( &$drop ) {
          if ( $drop || strlen( wp_strip_all_tags( $m[1] ) ) < 110 || ! preg_match( '/^\p{Latin}/u', trim( $m[1] ) ) ) { return $m[0]; }
          $drop = true; return '<p class="spl-drop">' . ltrim( $m[1] ) . '</p>';
        }, $h );
      }
      echo '<section class="' . $cls . '">' . ( $pill ? '<span class="spl-tag">' . esc_html( $pill ) . '</span>' : '' ) . $h . '</section>';
    }
    if ( $pickbox ) { echo '<section class="spl-card spl-pickbox">' . $pickbox . '</section>'; }
    if ( $tags ) {
      echo '<div class="spl-card spl-topics"><b>' . esc_html( spl_t( 'Topics' ) ) . ':</b>';
      foreach ( $tags as $tg ) { echo '<a href="' . esc_url( get_tag_link( $tg ) ) . '">' . esc_html( $tg->name ) . '</a>'; }
      echo '</div>';
    } ?>
    </div>

    <section class="spl-cta">
      <span class="spl-star">★ <?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
      <h3><?php echo esc_html( $cfg['cta_h'] ); ?></h3><p><?php echo esc_html( $cfg['cta_p'] ); ?></p>
      <?php if ( $pick ) : $kc = spl_cat( $pick ); ?>
      <div class="spl-pick"><a class="spl-pimg" href="<?php echo esc_url( get_permalink( $pick ) ); ?>" tabindex="-1" aria-hidden="true"><img loading="lazy" src="<?php echo esc_url( spl_img( $pick ) ); ?>" alt=""></a>
        <div><h4><a href="<?php echo esc_url( get_permalink( $pick ) ); ?>"><?php echo esc_html( get_the_title( $pick ) ); ?></a></h4><small><?php echo esc_html( spl_t( 'Read next' ) ) . ' • ' . ( $kc ? esc_html( $kc->name ) . ' • ' : '' ); echo (int) spl_read( $pick ) . ' ' . esc_html( spl_t( 'min read' ) ); ?></small>
        <a class="spl-btn" href="<?php echo esc_url( get_permalink( $pick ) ); ?>"><?php echo esc_html( spl_t( 'Read article' ) ); ?> →</a></div></div>
      <?php endif; ?>
      <div class="spl-ctarow"><a class="spl-btn spl-btn-w" href="<?php echo esc_url( $cfg['cta_url'] ); ?>"><?php echo esc_html( $cfg['cta_btn'] ); ?></a><?php if ( $c ) : ?><a class="spl-lnk" href="<?php echo esc_url( $curl ); ?>"><?php echo esc_html( spl_t( 'View all' ) . ': ' . $c->name ); ?></a><?php endif; ?></div>
    </section>

    <section class="spl-author"><span class="spl-av"><?php echo $av; ?></span><div>
      <?php if ( $prof ) : ?>
      <span class="spl-tag"><?php echo esc_html( spl_t( 'About the author' ) ); ?></span><small><?php echo esc_html( $prof['role'] . ' • ' . $prof['loc'] ); ?></small>
      <h4><?php echo esc_html( $prof['name'] ); ?></h4><p><?php echo esc_html( bbw_author_bio( $p->post_author ) ); ?></p>
      <div class="spl-facts"><?php foreach ( $prof['facts'] as $f ) { echo '<span>' . esc_html( $f ) . '</span>'; } ?></div>
      <a href="<?php echo esc_url( $aurl ); ?>"><?php echo esc_html( spl_t( 'View full profile' ) ); ?> →</a> &nbsp;·&nbsp; <a href="<?php echo esc_url( $prof['site'] ); ?>" target="_blank" rel="noopener">ahmedneel.com ↗</a>
      <?php else : $a = $cfg['author']; ?>
      <span class="spl-tag"><?php echo esc_html( spl_t( 'About the author' ) ); ?></span><small><?php echo esc_html( $a['role'] ); ?></small>
      <h4><?php echo esc_html( $aname ); ?></h4><p><?php echo esc_html( $a['bio'] ); ?></p><a href="<?php echo esc_url( $a['link'] ); ?>"><?php echo esc_html( $a['label'] ); ?> →</a>
      <?php endif; ?>
    </div></section>

    <?php if ( $prev || $next ) : ?><nav class="spl-pn"><?php foreach ( array( array( $prev, 'Previous guide', '← ', '' ), array( $next, 'Next guide', '', ' →' ) ) as $x ) : if ( ! $x[0] ) { continue; } $xc = spl_cat( $x[0] ); ?>
      <a class="spl-card<?php echo $x[3] ? ' spl-next' : ''; ?>" href="<?php echo esc_url( get_permalink( $x[0] ) ); ?>"><em><?php echo esc_html( $x[2] . spl_t( $x[1] ) . $x[3] ); ?></em><strong><?php echo esc_html( get_the_title( $x[0] ) ); ?></strong><?php if ( $xc ) : ?><small><?php echo esc_html( $xc->name ); ?></small><?php endif; ?></a>
    <?php endforeach; ?></nav><?php endif; ?>
  </main>
  <aside class="bbw-share"><a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo $url; ?>" target="_blank" rel="noopener" aria-label="Facebook">f</a><a href="https://twitter.com/intent/tweet?url=<?php echo $url; ?>&amp;text=<?php echo $tt; ?>" target="_blank" rel="noopener" aria-label="X">X</a><a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo $url; ?>" target="_blank" rel="noopener" aria-label="LinkedIn">in</a><a href="https://wa.me/?text=<?php echo $tt . '%20' . $url; ?>" target="_blank" rel="noopener" aria-label="WhatsApp">wa</a><a href="mailto:?subject=<?php echo $tt; ?>&amp;body=<?php echo $url; ?>" aria-label="Email">@</a></aside>
</div>

<?php if ( $rel ) : ?>
<section class="spl-more"><div class="spl-wrap">
  <div class="spl-mhead"><div><span class="spl-cat"><?php echo esc_html( spl_t( 'Continue reading' ) ); ?></span><h2><?php echo esc_html( $c && 'shp' !== $cfg['key'] ? sprintf( spl_t( 'More %s guides & tips' ), $c->name ) : spl_t( 'More articles you may like' ) ); ?></h2></div><a href="<?php echo esc_url( $curl ); ?>"><?php echo esc_html( spl_t( 'View all articles' ) ); ?> →</a></div>
  <div class="spl-grid"><?php foreach ( $rel as $r ) : $rc = spl_cat( $r ); ?>
    <article class="spl-mc"><a class="spl-mimg" href="<?php echo esc_url( get_permalink( $r ) ); ?>" tabindex="-1" aria-hidden="true"><img loading="lazy" src="<?php echo esc_url( spl_img( $r ) ); ?>" alt=""><?php if ( $rc ) : ?><span><?php echo esc_html( $rc->name ); ?></span><?php endif; ?></a>
      <div><small><?php echo esc_html( get_the_date( '', $r ) ); ?> • <?php echo (int) spl_read( $r ) . ' ' . esc_html( spl_t( 'min read' ) ); ?></small><h3><a href="<?php echo esc_url( get_permalink( $r ) ); ?>"><?php echo esc_html( get_the_title( $r ) ); ?></a></h3><p><?php echo esc_html( wp_trim_words( get_the_excerpt( $r ), 22 ) ); ?></p></div>
      <a class="spl-ra" href="<?php echo esc_url( get_permalink( $r ) ); ?>"><?php echo esc_html( spl_t( 'Read article' ) ); ?> →</a></article>
  <?php endforeach; ?></div></div></section>
<?php endif; ?>
</div>
<script>(function(){var b=document.querySelector('[data-spl-copy]'),s=document.querySelector('[data-spl-share]'),l=document.querySelector('link[rel=canonical]'),u=l?l.href:location.href.split('#')[0];
if(b)b.addEventListener('click',function(){if(!navigator.clipboard)return;var o=b.textContent;navigator.clipboard.writeText(u).then(function(){b.textContent=b.getAttribute('data-spl-copy');setTimeout(function(){b.textContent=o},1800)})});
if(s&&navigator.share){s.hidden=false;s.addEventListener('click',function(){navigator.share({title:document.title,url:u}).catch(function(){})})}
<?php if ( 'shp' === $cfg['key'] ) : ?>var k=[].slice.call(document.querySelectorAll('.bbw-toc a')),h=k.map(function(a){return document.getElementById(a.getAttribute('href').slice(1))});
function act(){var c=0;h.forEach(function(e,i){if(e&&e.getBoundingClientRect().top<=130)c=i});k.forEach(function(a,i){a.classList.toggle('on',i===c);if(i===c){var t=a.closest('.bbw-toc');t.scrollTop=a.offsetTop-t.clientHeight/2}})}
if(k.length){window.addEventListener('scroll',act,{passive:true});act()}<?php endif; ?>
})();</script>
<?php endwhile; get_footer();
