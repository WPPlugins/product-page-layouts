<?php
namespace PPLAY;
defined( 'ABSPATH' ) || exit;

/**
 * Everything a layout needs, captured from WooCommerce's own hooks so that third-party
 * and theme additions keep working in every layout. Pro layouts use this same class.
 */
final class Parts {
    public \WC_Product $product;
    public string $template;
    public array $data;
    public bool $preview;
    public int $source_id;
    private ?array $summary = null;
    public function __construct( \WC_Product $product, string $template, array $data, bool $preview ) {
        $this->product = $product;
        $this->template = $template;
        $this->data = $data;
        $this->preview = $preview;
        $state = Store::read();
        $all = $preview ? array_replace( $state['content'], $state['draft'] ) : $state['content'];
        $this->source_id = isset( $all[ $product->get_id() ] ) ? $product->get_id() : Strings::source_id( $product->get_id() );
    }
    public function t( string $value, string $key ): string {
        return Strings::translate( $value, $this->source_id, $key );
    }
    private function lines( string $field ): array {
        $out = array();
        foreach ( explode( "\n", (string) ( $this->data[ $field ] ?? '' ) ) as $index => $line ) {
            $line = trim( $line );
            if ( '' !== $line ) {
                $out[ $index ] = $line;
            }
        }
        return $out;
    }
    /** @return string HTML of WooCommerce's gallery area (sale flash and images). */
    public function gallery(): string {
        ob_start();
        do_action( 'woocommerce_before_single_product_summary' );
        return (string) ob_get_clean();
    }
    /**
     * The native summary hook, split at stable priorities so a layout can place each part.
     * Keys: title, price (rating and price), excerpt, buy (add to cart), meta, share.
     */
    public function summary(): array {
        if ( null !== $this->summary ) {
            return $this->summary;
        }
        $marker = static function () {
            echo '<!--pplay-split-->';
        };
        foreach ( array( 6, 19, 29, 39, 49 ) as $priority ) {
            add_action( 'woocommerce_single_product_summary', $marker, $priority );
        }
        ob_start();
        do_action( 'woocommerce_single_product_summary' );
        $html = (string) ob_get_clean();
        foreach ( array( 6, 19, 29, 39, 49 ) as $priority ) {
            remove_action( 'woocommerce_single_product_summary', $marker, $priority );
        }
        $chunks = array_pad( explode( '<!--pplay-split-->', $html ), 6, '' );
        $this->summary = array_combine( array( 'title', 'price', 'excerpt', 'buy', 'meta', 'share' ), array_slice( $chunks, 0, 6 ) );
        return $this->summary;
    }
    /** The purchase form. In the private preview the form is inert. */
    public function buy(): string {
        $html = $this->summary()['buy'];
        return $this->preview ? '<fieldset disabled>' . $html . '</fieldset>' : $html;
    }
    /** Native tabs (or the WC 9.6 backport) plus everything after the summary. */
    public function details( bool $tabs = true ): string {
        $remove_reviews = static function ( $items ) {
            unset( $items['reviews'] );
            return $items;
        };
        $related = has_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products' );
        $tabs_cb = has_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs' );
        if ( ! empty( $this->data['hide_related'] ) && false !== $related ) {
            remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', $related );
        }
        if ( ! $tabs && false !== $tabs_cb ) {
            remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', $tabs_cb );
        }
        if ( ! empty( $this->data['hide_reviews'] ) ) {
            add_filter( 'woocommerce_product_tabs', $remove_reviews, 99 );
        }
        add_filter( 'wc_get_template', array( Renderer::class, 'legacy_tabs' ), 30, 5 );
        ob_start();
        try {
            do_action( 'woocommerce_after_single_product_summary' );
        } finally {
            remove_filter( 'wc_get_template', array( Renderer::class, 'legacy_tabs' ), 30 );
            remove_filter( 'woocommerce_product_tabs', $remove_reviews, 99 );
            if ( ! empty( $this->data['hide_related'] ) && false !== $related ) {
                add_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', $related );
            }
            if ( ! $tabs && false !== $tabs_cb ) {
                add_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', $tabs_cb );
            }
        }
        return (string) ob_get_clean();
    }
    /** Native product tabs rendered as collapsible sections (description, attributes, reviews). */
    public function accordion( bool $first_open = true ): string {
        $items = apply_filters( 'woocommerce_product_tabs', array() );
        if ( ! empty( $this->data['hide_reviews'] ) ) {
            unset( $items['reviews'] );
        }
        $html = '';
        $index = 0;
        foreach ( $items as $key => $item ) {
            if ( empty( $item['callback'] ) || ! is_callable( $item['callback'] ) ) {
                continue;
            }
            ob_start();
            call_user_func( $item['callback'], $key, $item );
            $body = (string) ob_get_clean();
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Native WooCommerce tab-title filter.
            $title = apply_filters( 'woocommerce_product_' . $key . '_tab_title', $item['title'] ?? $key, $key );
            $html .= '<details class="pplay-acc" id="tab-' . esc_attr( (string) $key ) . '"' . ( $first_open && 0 === $index ? ' open' : '' ) . '><summary>' . wp_kses_post( $title ) . '</summary><div class="pplay-acc-body entry-content">' . $body . '</div></details>';
            ++$index;
        }
        return $html;
    }
    public function sections( string $slot ): string {
        ob_start();
        do_action( 'pplay_render_sections', apply_filters( 'pplay_sections', array(), $this->product, $this->template, $this->data ), $slot, $this->product, $this->template, $this->data );
        return (string) ob_get_clean();
    }
    public function color(): string {
        return sanitize_hex_color( $this->data['color'] ?? '' ) ?: '#155e63';
    }
    /** Readable text color for a solid accent background. */
    public static function ink( string $hex ): string {
        $hex = ltrim( $hex, '#' );
        if ( 3 === strlen( $hex ) ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $lum = 0.0;
        foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
            $c = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
            $lum += $weight * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
        }
        return $lum > 0.38 ? '#101820' : '#ffffff';
    }
    public function badge(): string {
        if ( ! empty( $this->data['badge'] ) ) {
            return $this->t( (string) $this->data['badge'], 'badge' );
        }
        $pct = $this->savings();
        if ( $pct ) {
            /* translators: %d: discount percentage. */
            return sprintf( __( 'Save %d%% today', 'product-page-layouts' ), $pct );
        }
        return $this->product->is_downloadable() ? __( 'Instant digital download', 'product-page-layouts' ) : '';
    }
    public function savings(): int {
        $p = $this->product;
        if ( ! $p->is_on_sale() ) {
            return 0;
        }
        if ( $p instanceof \WC_Product_Variable ) {
            $regular = (float) $p->get_variation_regular_price( 'min' );
            $sale = (float) $p->get_variation_sale_price( 'min' );
        } else {
            $regular = (float) $p->get_regular_price();
            $sale = (float) $p->get_sale_price();
        }
        return $regular > 0 && $sale > 0 && $sale < $regular ? (int) round( ( 1 - $sale / $regular ) * 100 ) : 0;
    }
    public function rating(): array {
        return array( (float) $this->product->get_average_rating(), (int) $this->product->get_review_count() );
    }
    /** Merchant-written trust lines, or only facts WooCommerce itself knows about this product. */
    public function trust( int $max = 4 ): array {
        $out = array();
        foreach ( $this->lines( 'trust' ) as $index => $line ) {
            $out[] = $this->t( $line, 'trust-' . $index );
        }
        if ( ! $out ) {
            $p = $this->product;
            list( $avg, $count ) = $this->rating();
            if ( $count > 0 ) {
                /* translators: 1: average rating, 2: review count. */
                $out[] = sprintf( _n( 'Rated %1$s from %2$d review', 'Rated %1$s from %2$d reviews', $count, 'product-page-layouts' ), number_format_i18n( $avg, 1 ), $count );
            }
            if ( $p->is_downloadable() ) {
                $out[] = __( 'Instant digital download', 'product-page-layouts' );
            } elseif ( $p->is_virtual() ) {
                $out[] = __( 'Nothing to ship', 'product-page-layouts' );
            }
            if ( $p->is_in_stock() ) {
                $out[] = __( 'In stock', 'product-page-layouts' );
            }
            if ( $p instanceof \WC_Product_Variable ) {
                $out[] = __( 'Choose your options below', 'product-page-layouts' );
            }
            if ( $p->get_sku() ) {
                /* translators: %s: product SKU. */
                $out[] = sprintf( __( 'SKU %s', 'product-page-layouts' ), $p->get_sku() );
            }
        }
        return array_slice( $out, 0, $max );
    }
    public function guarantee(): string {
        return ! empty( $this->data['guarantee'] ) ? $this->t( (string) $this->data['guarantee'], 'guarantee' ) : '';
    }
    public function shipping(): string {
        return ! empty( $this->data['shipping'] ) ? $this->t( (string) $this->data['shipping'], 'shipping' ) : '';
    }
    public function benefit(): string {
        return ! empty( $this->data['benefit'] ) ? $this->t( (string) $this->data['benefit'], 'benefit' ) : '';
    }
    /** Feature items: label plus an optional attachment image. */
    public function features(): array {
        $out = array();
        foreach ( $this->lines( 'features' ) as $index => $line ) {
            $parts = explode( '|', $line, 2 );
            $label = trim( $parts[0] );
            if ( '' === $label ) {
                continue;
            }
            $image = absint( $parts[1] ?? 0 );
            $out[] = array( 'label' => $this->t( $label, 'features-' . $index ), 'image' => $image && wp_attachment_is_image( $image ) ? $image : 0 );
        }
        return $out;
    }
    public function faq(): array {
        $out = array();
        foreach ( $this->lines( 'faq' ) as $index => $line ) {
            $parts = explode( '|', $line, 2 );
            if ( 2 === count( $parts ) && trim( $parts[0] ) && trim( $parts[1] ) ) {
                $out[] = array( $this->t( trim( $parts[0] ), 'faq-question-' . $index ), $this->t( trim( $parts[1] ), 'faq-answer-' . $index ) );
            }
        }
        return $out;
    }
    public function faq_html(): string {
        $items = $this->faq();
        if ( ! $items ) {
            return '';
        }
        $html = '<section class="pplay-faq pplay-wrap"><h2>' . esc_html__( 'Frequently asked questions', 'product-page-layouts' ) . '</h2><div class="pplay-faq-list">';
        foreach ( $items as $item ) {
            $html .= '<details class="pplay-acc"><summary>' . esc_html( $item[0] ) . '</summary><div class="pplay-acc-body"><p>' . esc_html( $item[1] ) . '</p></div></details>';
        }
        return $html . '</div></section>';
    }
    public function features_html( string $heading = '', string $class = '' ): string {
        $items = $this->features();
        if ( ! $items ) {
            return '';
        }
        $html = '<section class="pplay-features pplay-wrap ' . esc_attr( $class ) . '"><h2>' . esc_html( $heading ?: __( 'What is included', 'product-page-layouts' ) ) . '</h2><ul>';
        foreach ( $items as $n => $item ) {
            $html .= '<li><span class="pplay-num" aria-hidden="true">' . esc_html( str_pad( (string) ( $n + 1 ), 2, '0', STR_PAD_LEFT ) ) . '</span>';
            if ( $item['image'] ) {
                $html .= wp_get_attachment_image( $item['image'], 'medium', false, array( 'loading' => 'lazy' ) );
            }
            $html .= '<p>' . esc_html( $item['label'] ) . '</p></li>';
        }
        return $html . '</ul></section>';
    }
    public function trust_html( string $class = 'pplay-trust' ): string {
        $items = $this->trust();
        if ( ! $items ) {
            return '';
        }
        $html = '<ul class="' . esc_attr( $class ) . '">';
        foreach ( $items as $item ) {
            $html .= '<li>' . esc_html( $item ) . '</li>';
        }
        return $html . '</ul>';
    }
    public function video_html(): string {
        $video = absint( $this->data['video'] ?? 0 );
        $poster = absint( $this->data['poster'] ?? 0 );
        $url = $video && str_starts_with( (string) get_post_mime_type( $video ), 'video/' ) ? wp_get_attachment_url( $video ) : '';
        if ( ! $url ) {
            return '';
        }
        $poster_url = $poster ? wp_get_attachment_image_url( $poster, 'large' ) : '';
        $html = '<div class="pplay-video"><video controls preload="none" playsinline src="' . esc_url( $url ) . '"' . ( $poster_url ? ' poster="' . esc_url( $poster_url ) . '"' : '' ) . '></video><button type="button" class="pplay-play" aria-label="' . esc_attr__( 'Play product video', 'product-page-layouts' ) . '">&#9654;</button></div>';
        if ( ! empty( $this->data['transcript'] ) ) {
            $html .= '<details class="pplay-acc"><summary>' . esc_html__( 'Video transcript', 'product-page-layouts' ) . '</summary><div class="pplay-acc-body"><p>' . nl2br( esc_html( $this->t( (string) $this->data['transcript'], 'transcript' ) ) ) . '</p></div></details>';
        }
        return $html;
    }
    /** Preview strip made of the product's own gallery images. */
    public function preview_strip(): string {
        $ids = array_filter( array_merge( array( $this->product->get_image_id() ), $this->product->get_gallery_image_ids() ) );
        $html = '';
        foreach ( array_slice( $ids, 0, 6 ) as $id ) {
            $html .= '<li>' . wp_get_attachment_image( $id, 'large', false, array( 'loading' => 'lazy' ) ) . '</li>';
        }
        return $html ? '<ul class="pplay-strip">' . $html . '</ul>' : '';
    }
    /** Short fact grid derived from WooCommerce data plus merchant compatibility lines. */
    public function facts(): array {
        $p = $this->product;
        $facts = array();
        $facts[ __( 'Format', 'product-page-layouts' ) ] = $p->is_downloadable() ? __( 'Digital download', 'product-page-layouts' ) : ( $p->is_virtual() ? __( 'Digital or service', 'product-page-layouts' ) : __( 'Physical product', 'product-page-layouts' ) );
        $facts[ __( 'Availability', 'product-page-layouts' ) ] = $p->is_in_stock() ? __( 'In stock', 'product-page-layouts' ) : __( 'Out of stock', 'product-page-layouts' );
        if ( $p instanceof \WC_Product_Variable ) {
            $facts[ __( 'Options', 'product-page-layouts' ) ] = (string) count( $p->get_children() );
        }
        if ( $p->get_sku() ) {
            $facts[ __( 'SKU', 'product-page-layouts' ) ] = $p->get_sku();
        }
        foreach ( $this->lines( 'compatibility' ) as $index => $line ) {
            $pair = explode( '|', $line, 2 );
            $facts[ 2 === count( $pair ) ? trim( $pair[0] ) : __( 'Works with', 'product-page-layouts' ) . ' ' . ( $index + 1 ) ] = $this->t( trim( $pair[1] ?? $pair[0] ), 'compatibility' );
        }
        return $facts;
    }
    public function facts_html( string $class = 'pplay-facts' ): string {
        $html = '<dl class="' . esc_attr( $class ) . '">';
        foreach ( $this->facts() as $label => $value ) {
            $html .= '<div><dt>' . esc_html( (string) $label ) . '</dt><dd>' . esc_html( (string) $value ) . '</dd></div>';
        }
        return $html . '</dl>';
    }
    public function stars_html(): string {
        list( $avg, $count ) = $this->rating();
        if ( $count < 1 ) {
            return '';
        }
        return '<a class="pplay-stars" href="#reviews" aria-label="' . esc_attr( sprintf( /* translators: 1: rating, 2: count. */ __( 'Rated %1$s out of 5 from %2$d reviews', 'product-page-layouts' ), number_format_i18n( $avg, 1 ), $count ) ) . '"><span class="pplay-stars-bar" style="--pplay-rate:' . esc_attr( (string) round( $avg / 5 * 100 ) ) . '%" aria-hidden="true"></span><b>' . esc_html( number_format_i18n( $avg, 1 ) ) . '</b> <span>(' . esc_html( (string) $count ) . ')</span></a>';
    }
    public function stock_note(): string {
        $p = $this->product;
        if ( $p->managing_stock() && $p->is_in_stock() && $p->get_stock_quantity() > 0 && $p->get_stock_quantity() <= 10 ) {
            /* translators: %d: units left. */
            return sprintf( __( 'Only %d left in stock', 'product-page-layouts' ), (int) $p->get_stock_quantity() );
        }
        return '';
    }
    public function breadcrumb(): string {
        if ( ! function_exists( 'woocommerce_breadcrumb' ) ) {
            return '';
        }
        ob_start();
        woocommerce_breadcrumb();
        return (string) ob_get_clean();
    }
}

final class Renderer {
    /** Layout family per template. Each family has its own DOM, not a recolored copy. */
    public const FAMILIES = array(
        'conversion-hero' => 'hero',
        'essential-split' => 'sticky',
        'digital-launch' => 'launch',
    );
    public static function family( string $template ): string {
        return (string) apply_filters( 'pplay_template_family', self::FAMILIES[ $template ] ?? 'hero', $template );
    }
    /** "slider" keeps WooCommerce's thumbnail slider; "stack" lists every image in the page flow. */
    public static function gallery_mode( string $template ): string {
        $mode = in_array( self::family( $template ), array( 'sticky' ), true ) ? 'stack' : 'slider';
        return (string) apply_filters( 'pplay_gallery_mode', $mode, $template );
    }
    /**
     * Backport only the native tab markup accessibility fix from WC 9.8.
     * Never replace theme-provided tab templates or change newer WooCommerce.
     */
    public static function legacy_tabs( $path, $name, $args, $template_path, $default_path ) {
        if ( 'single-product/tabs/tabs.php' !== $name || ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '9.8', '>=' ) ) {
            return $path;
        }
        $native = trailingslashit( WC()->plugin_path() ) . 'templates/single-product/tabs/tabs.php';
        return wp_normalize_path( $path ) === wp_normalize_path( $native ) ? PPLAY_DIR . 'templates/legacy-tabs.php' : $path;
    }
    public static function output( \WC_Product $product, string $template, array $data, bool $preview ): void {
        $parts = new Parts( $product, $template, $data, $preview );
        $family = self::family( $template );
        $color = $parts->color();
        $density = ( 'compact' === ( $data['density'] ?? '' ) ) ? 'compact' : 'comfortable';
        $cta = ( 'square' === ( $data['cta'] ?? '' ) ) ? 'square' : 'rounded';
        ?>
        <div class="pplay-layout pplay-canvas pplay-<?php echo esc_attr( $template ); ?> pplay-f-<?php echo esc_attr( $family ); ?> pplay-g-<?php echo esc_attr( self::gallery_mode( $template ) ); ?> pplay-<?php echo esc_attr( $density ); ?> pplay-cta-<?php echo esc_attr( $cta ); ?>" style="--pplay-accent:<?php echo esc_attr( $color ); ?>;--pplay-ink:<?php echo esc_attr( Parts::ink( $color ) ); ?>">
            <?php if ( $preview ) : ?><p class="pplay-preview-notice"><?php esc_html_e( 'Private preview. Purchases are disabled in the preview frame.', 'product-page-layouts' ); ?></p><?php endif; ?>
            <?php
            if ( method_exists( Layouts::class, $family ) ) {
                Layouts::$family( $parts );
            } else {
                // Extension point for add-on layout families.
                do_action( 'pplay_render_family', $family, $parts );
            }
            ?>
        </div>
        <?php
    }
}

/** The free layout families. Each prints a different page structure. */
final class Layouts {
    private static function out( string $html ): void {
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped by the Parts helpers or produced by native WooCommerce hooks.
    }
    /** 1. Full-width conversion hero: banner split, trust strip, benefit cards, full-width lower sections. */
    public static function hero( Parts $p ): void {
        $s = $p->summary();
        $badge = $p->badge();
        ?>
        <section class="pplay-hero-band" id="pplay-top">
            <div class="pplay-wrap pplay-hero-grid">
                <div class="pplay-hero-copy pplay-buy summary entry-summary">
                    <?php if ( $badge ) : ?><p class="pplay-badge"><?php echo esc_html( $badge ); ?></p><?php endif; ?>
                    <?php self::out( $s['title'] . $s['price'] . $s['excerpt'] ); ?>
                    <div class="pplay-buy-form" id="pplay-buy"><?php self::out( $p->buy() ); ?></div>
                    <?php if ( $p->benefit() ) : ?><p class="pplay-benefit"><?php echo esc_html( $p->benefit() ); ?></p><?php endif; ?>
                    <?php self::out( $s['meta'] . $s['share'] ); ?>
                </div>
                <div class="pplay-hero-media pplay-gallery"><?php self::out( $p->gallery() ); ?></div>
            </div>
        </section>
        <?php
        $trust = $p->trust_html( 'pplay-trust-strip-list' );
        if ( $trust ) :
            ?>
            <section class="pplay-trust-strip" aria-label="<?php esc_attr_e( 'Why shop with confidence', 'product-page-layouts' ); ?>"><div class="pplay-wrap"><?php self::out( $trust ); ?></div></section>
        <?php endif; ?>
        <?php self::out( $p->sections( 'before_purchase' ) . $p->sections( 'after_purchase' ) . $p->features_html( __( 'Why you will love it', 'product-page-layouts' ), 'pplay-benefit-cards' ) . $p->faq_html() . $p->sections( 'before_details' ) ); ?>
        <section class="pplay-wrap pplay-details"><?php self::out( $p->details() ); ?></section>
        <section class="pplay-cta-band" aria-label="<?php esc_attr_e( 'Ready to buy', 'product-page-layouts' ); ?>"><div class="pplay-wrap"><p><strong><?php echo esc_html( $p->product->get_name() ); ?></strong> <span><?php self::out( $p->product->get_price_html() ); ?></span></p><a class="pplay-btn" href="#pplay-buy"><?php esc_html_e( 'Back to purchase options', 'product-page-layouts' ); ?></a></div></section>
        <?php
    }
    /** 2. Sticky buy-box split: tall stacked gallery on the left, sticky purchase card on the right. */
    public static function sticky( Parts $p ): void {
        $s = $p->summary();
        ?>
        <div class="pplay-wrap pplay-split">
            <div class="pplay-split-media pplay-gallery"><?php self::out( $p->gallery() ); ?></div>
            <aside class="pplay-buycard pplay-buy summary entry-summary" aria-label="<?php esc_attr_e( 'Purchase options', 'product-page-layouts' ); ?>">
                <?php self::out( $s['title'] . $s['price'] ); ?>
                <?php self::out( $s['excerpt'] ); ?>
                <div class="pplay-buy-form" id="pplay-buy"><?php self::out( $p->buy() ); ?></div>
                <?php self::out( $p->trust_html( 'pplay-check-list' ) ); ?>
                <?php if ( $p->benefit() ) : ?><p class="pplay-benefit"><?php echo esc_html( $p->benefit() ); ?></p><?php endif; ?>
                <?php self::out( $s['meta'] . $s['share'] ); ?>
            </aside>
        </div>
        <?php self::out( $p->sections( 'before_purchase' ) . $p->sections( 'after_purchase' ) . $p->features_html( __( 'What is included', 'product-page-layouts' ), 'pplay-chips' ) . $p->faq_html() . $p->sections( 'before_details' ) ); ?>
        <section class="pplay-wrap pplay-details"><?php self::out( $p->details() ); ?></section>
        <?php
    }
    /** 3. Digital / SaaS launch page: showcase header, spec grid, demo band, FAQ accordion. */
    public static function launch( Parts $p ): void {
        $s = $p->summary();
        $video = $p->video_html();
        ?>
        <header class="pplay-showcase" id="pplay-top">
            <div class="pplay-wrap pplay-showcase-grid">
                <div class="pplay-showcase-copy pplay-buy summary entry-summary">
                    <?php if ( $p->badge() ) : ?><p class="pplay-badge"><?php echo esc_html( $p->badge() ); ?></p><?php endif; ?>
                    <?php self::out( $s['title'] . $s['price'] . $s['excerpt'] ); ?>
                    <div class="pplay-buy-form" id="pplay-buy"><?php self::out( $p->buy() ); ?></div>
                    <?php if ( $p->benefit() ) : ?><p class="pplay-benefit"><?php echo esc_html( $p->benefit() ); ?></p><?php endif; ?>
                    <?php self::out( $s['meta'] ); ?>
                </div>
                <div class="pplay-device pplay-gallery"><span class="pplay-device-bar" aria-hidden="true"><i></i><i></i><i></i></span><?php self::out( $p->gallery() ); ?></div>
            </div>
        </header>
        <section class="pplay-wrap pplay-spec-section"><h2><?php esc_html_e( 'At a glance', 'product-page-layouts' ); ?></h2><?php self::out( $p->facts_html( 'pplay-facts pplay-facts-grid' ) ); ?></section>
        <?php self::out( $p->features_html( __( 'Key features', 'product-page-layouts' ), 'pplay-feature-grid' ) . $p->sections( 'before_purchase' ) . $p->sections( 'after_purchase' ) ); ?>
        <section class="pplay-demo-band"><div class="pplay-wrap"><h2><?php esc_html_e( 'See it in action', 'product-page-layouts' ); ?></h2><?php self::out( $video ?: $p->preview_strip() ); ?></div></section>
        <?php self::out( $p->faq_html() . $p->sections( 'before_details' ) ); ?>
        <section class="pplay-wrap pplay-details"><?php self::out( $p->details() ); ?></section>
        <?php
    }
}
