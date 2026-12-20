<?php
/**
 * Full-width product canvas for classic (non-block) themes.
 * The active theme's own header and footer are kept; only the product content area is replaced.
 */
defined( 'ABSPATH' ) || exit;
get_header( 'shop' );
?>
<main id="pplay-main" class="pplay-canvas-main" role="main">
    <?php
    while ( have_posts() ) :
        the_post();
        \PPLAY\Runtime::canvas();
    endwhile;
    ?>
</main>
<?php
get_footer( 'shop' );
