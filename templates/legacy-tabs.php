<?php
/**
 * Compatibility backport of WooCommerce's GPL single-product/tabs/tabs.php
 * (9.6.0 template, presentation-role correction from 9.8.0).
 * Native filters, callbacks, classes, tab IDs and JavaScript are retained.
 * Used only for the stock legacy template inside an assigned PPLAY layout.
 */
defined( 'ABSPATH' ) || exit;

$pplay_product_tabs = apply_filters( 'woocommerce_product_tabs', array() );
if ( ! empty( $pplay_product_tabs ) ) :
    ?>
    <div class="woocommerce-tabs wc-tabs-wrapper">
        <ul class="tabs wc-tabs" role="tablist">
            <?php foreach ( $pplay_product_tabs as $pplay_key => $pplay_tab ) : ?>
                <li role="presentation" class="<?php echo esc_attr( $pplay_key ); ?>_tab" id="tab-title-<?php echo esc_attr( $pplay_key ); ?>">
                    <a href="#tab-<?php echo esc_attr( $pplay_key ); ?>" role="tab" aria-controls="tab-<?php echo esc_attr( $pplay_key ); ?>">
                        <?php
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Native WooCommerce tab-title filter.
                        echo wp_kses_post( apply_filters( 'woocommerce_product_' . $pplay_key . '_tab_title', $pplay_tab['title'], $pplay_key ) );
                        ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php foreach ( $pplay_product_tabs as $pplay_key => $pplay_tab ) : ?>
            <div class="woocommerce-Tabs-panel woocommerce-Tabs-panel--<?php echo esc_attr( $pplay_key ); ?> panel entry-content wc-tab" id="tab-<?php echo esc_attr( $pplay_key ); ?>" role="tabpanel" aria-labelledby="tab-title-<?php echo esc_attr( $pplay_key ); ?>">
                <?php
                if ( isset( $pplay_tab['callback'] ) && is_callable( $pplay_tab['callback'] ) ) {
                    call_user_func( $pplay_tab['callback'], $pplay_key, $pplay_tab );
                }
                ?>
            </div>
        <?php endforeach; ?>
        <?php do_action( 'woocommerce_product_after_tabs' ); ?>
    </div>
    <?php
endif;
