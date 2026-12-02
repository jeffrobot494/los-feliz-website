<?php
/**
 * Title: Events page
 * Slug: lfar/page-events
 * Categories: lfar-pages
 * Inserter: yes
 * Post Types: page
 *
 * Automatic upcoming events and a permanent searchable archive.
 * Presentation remains editable; imported posts are managed on Instagram.
 */
?>
<!-- wp:group {"templateLock":"contentOnly","tagName":"section","className":"hero"} -->
<section class="wp-block-group hero"><!-- wp:image {"className":"hero-bg"} -->
<figure class="wp-block-image hero-bg"><img src="<?php echo esc_url( get_theme_file_uri( 'assets/images/a-volunteer-holding-a-small-tan-dog.jpg' ) ); ?>" alt="A volunteer holding a small tan dog"/></figure>
<!-- /wp:image -->

<!-- wp:group {"className":"container"} -->
<div class="wp-block-group container"><!-- wp:group {"className":"hero-card"} -->
<div class="wp-block-group hero-card"><!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">Events</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"header-p"} -->
<p class="header-p">What is coming up, and what has already happened.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"templateLock":"contentOnly","tagName":"section","className":"fw bg-light section2"} -->
<section class="wp-block-group fw bg-light section2" id="upcoming"><!-- wp:group {"className":"container"} -->
<div class="wp-block-group container"><!-- wp:group {"className":"section-heading"} -->
<div class="wp-block-group section-heading"><!-- wp:heading -->
<h2 class="wp-block-heading">Upcoming events</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"subhead"} -->
<p class="subhead">The next one also stays on the homepage until the event is over.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:lfar/events-upcoming /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->

<!-- wp:group {"templateLock":"contentOnly","tagName":"section","className":"fw section2"} -->
<section class="wp-block-group fw section2" id="past"><!-- wp:group {"className":"container"} -->
<div class="wp-block-group container"><!-- wp:group {"className":"section-heading"} -->
<div class="wp-block-group section-heading"><!-- wp:heading -->
<h2 class="wp-block-heading">Past events</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:lfar/events-archive /--></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
