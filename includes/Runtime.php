<?php
namespace PPLAY;
defined( 'ABSPATH' ) || exit;

final class Runtime {
    private static ?string $template = null;
    private static int $id = 0;
    private static bool $preview = false;
    private static bool $rendered = false;
    private static bool $block_mode = false;
    public static function boot(): void {
        add_action( 'init', static function () {
            register_block_type( PPLAY_DIR . 'blocks/product-layout', array( 'render_callback' => array( self::class, 'block' ) ) );
        } );
        add_action( 'wp', array( self::class, 'select' ), 20 );
    }
    public static function supported( $product ): bool {
        if ( ! $product instanceof \WC_Product || ! in_array( $product->get_type(), array( 'simple', 'variable', 'external', 'grouped' ), true ) ) {
            return false;
        }
        // Any WooCommerce-compatible theme is supported. Only products that a page builder owns stay native.
        foreach ( array( '_elementor_edit_mode' => 'builder', '_wpb_vc_js_status' => 'true', '_et_pb_use_builder' => 'on', '_fl_builder_enabled' => '1' ) as $key => $value ) {
            $found = get_post_meta( $product->get_id(), $key, true );
            if ( $found && ( 'builder' === $value || (string) $found === $value ) ) {
                return (bool) apply_filters( 'pplay_product_supported', false, $product );
            }
        }
        return (bool) apply_filters( 'pplay_product_supported', true, $product );
    }
    public static function is_preview(): bool {
        return self::$preview;
    }
    public static function select(): void {
        if ( is_admin() || ! is_product() || is_feed() || is_embed() || post_password_required() ) {
            return;
        }
        $id = get_queried_object_id();
        $product = wc_get_product( $id );
        if ( ! self::supported( $product ) ) {
            return;
        }
        $state = Store::read();
        // Nonce is for a read-only, authenticated preview, never a public assignment.
        $candidate = isset( $_GET['pplay_preview'] ) && is_string( $_GET['pplay_preview'] ) ? sanitize_key( wp_unslash( $_GET['pplay_preview'] ) ) : '';
        if ( in_array( $candidate, array_merge( State::templates(), array( 'original' ) ), true ) && current_user_can( 'manage_woocommerce' ) && current_user_can( 'edit_post', $id ) && isset( $_GET['_pplay_nonce'] ) && is_string( $_GET['_pplay_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_pplay_nonce'] ) ), 'pplay_preview_' . $id ) ) {
            self::$preview = true;
            nocache_headers();
            add_filter( 'wp_robots', 'wp_robots_no_robots' );
            if ( 'original' === $candidate ) {
                return;
            }
            self::$template = $candidate;
        } else {
            $result = Resolver::resolve( $state, $id, true, Strings::source_id( $id ) );
            self::$template = $result['template'];
        }
        if ( ! self::$template ) {
            return;
        }
        self::$id = $id;
        // Gallery features the layouts rely on, whichever theme is active.
        add_theme_support( 'wc-product-gallery-zoom' );
        add_theme_support( 'wc-product-gallery-lightbox' );
        $mode = Renderer::gallery_mode( self::$template );
        add_filter( 'woocommerce_single_product_flexslider_enabled', static fn() => 'slider' === $mode, 999 );
        if ( wp_is_block_theme() ) {
            add_filter( 'get_block_templates', array( self::class, 'block_templates' ), 999, 3 );
            add_filter( 'get_block_template', array( self::class, 'block_template' ), 999, 3 );
            // The chosen layout executes the native hooks itself, not the stock block-to-hook bridge.
            add_filter( 'woocommerce_disable_compatibility_layer', array( self::class, 'disable_block_bridge' ), 999 );
        } else {
            add_filter( 'template_include', array( self::class, 'canvas_template' ), 999 );
            self::$block_mode = false;
            add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ), 30 );
            add_filter( 'body_class', array( self::class, 'body_class' ) );
            return;
        }
        add_filter( 'body_class', array( self::class, 'body_class' ) );
        add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ), 30 );
    }
    public static function body_class( $classes ) {
        $classes[] = 'pplay-active';
        $classes[] = 'pplay-tpl-' . self::$template;
        return $classes;
    }
    public static function canvas_template( $template ) {
        return self::$template && is_product() && get_queried_object_id() === self::$id ? PPLAY_DIR . 'templates/canvas.php' : $template;
    }
    public static function assets(): void {
        wp_enqueue_style( 'pplay-product', plugins_url( 'assets/frontend.css', PPLAY_FILE ), array(), PPLAY_VERSION );
        wp_enqueue_script( 'pplay-product', plugins_url( 'assets/interactions.js', PPLAY_FILE ), array(), PPLAY_VERSION, true );
        // Core gallery and variation scripts, not a separate commerce implementation.
        wp_enqueue_script( 'wc-single-product' );
        wp_enqueue_script( 'wc-add-to-cart-variation' );
        do_action( 'pplay_layout_assets', self::$template );
    }
    public static function block_templates( $templates, $query, $type ) {
        if ( 'wp_template' !== $type || ! is_array( $templates ) ) {
            return $templates;
        }
        // Only act during resolution of the single-product hierarchy. A more specific
        // custom product template always wins and stays completely untouched.
        $slugs = $query['slug__in'] ?? array();
        if ( ! in_array( 'single-product', $slugs, true ) ) {
            return $templates;
        }
        foreach ( $templates as $candidate ) {
            if ( str_starts_with( $candidate->slug ?? '', 'single-product-' ) ) {
                return $templates;
            }
        }
        foreach ( $templates as $i => $template ) {
            $templates[$i] = self::adapt( $template );
        }
        return $templates;
    }
    public static function block_template( $template, $id, $type ) {
        return 'wp_template' === $type ? self::adapt( $template ) : $template;
    }
    public static function disable_block_bridge( $disabled ) {
        return $disabled || self::$block_mode;
    }
    private static function find_part( array $blocks, string $slug ): ?array {
        foreach ( $blocks as $block ) {
            if ( 'core/template-part' === ( $block['blockName'] ?? '' ) && $slug === ( $block['attrs']['slug'] ?? '' ) ) {
                return $block;
            }
            if ( ! empty( $block['innerBlocks'] ) ) {
                $found = self::find_part( $block['innerBlocks'], $slug );
                if ( $found ) {
                    return $found;
                }
            }
        }
        return null;
    }
    /**
     * Replace the whole single-product block template with: the theme's own header part,
     * one full-width layout container, and the theme's own footer part. No narrow
     * "constrained" content wrapper is kept, so block themes cannot squeeze the page.
     */
    private static function adapt( $template ) {
        if ( ! $template instanceof \WP_Block_Template || 'single-product' !== $template->slug ) {
            return $template;
        }
        $blocks = parse_blocks( (string) $template->content );
        $header = self::find_part( $blocks, 'header' ) ?? parse_blocks( '<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->' )[0];
        $footer = self::find_part( $blocks, 'footer' ) ?? parse_blocks( '<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->' )[0];
        $main = '<!-- wp:group {"tagName":"main","align":"full","className":"pplay-canvas-main","style":{"spacing":{"margin":{"top":"0","bottom":"0"},"padding":{"top":"0","bottom":"0","left":"0","right":"0"}}},"layout":{"type":"default"}} -->'
            . '<main class="wp-block-group alignfull pplay-canvas-main" style="margin-top:0;margin-bottom:0;padding-top:0;padding-right:0;padding-bottom:0;padding-left:0">'
            . '<!-- wp:product-page-layouts/product-layout /--></main><!-- /wp:group -->';
        $copy = clone $template;
        $copy->content = serialize_block( $header ) . "\n" . $main . "\n" . serialize_block( $footer );
        self::$block_mode = true;
        return $copy;
    }
    /** Shared wrapper for the classic canvas template and the block-theme layout block. */
    public static function wrapped(): string {
        global $product;
        $previous = $product;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce native hooks require its global product; restored on exit.
        $product = wc_get_product( self::$id );
        if ( ! self::supported( $product ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore WooCommerce's original global product.
            $product = $previous;
            return '';
        }
        ob_start();
        try {
            echo '<div id="product-' . esc_attr( (string) self::$id ) . '" ';
            wc_product_class( 'woocommerce pplay-host', $product );
            echo '>';
            do_action( 'woocommerce_before_single_product' );
            self::render();
            do_action( 'woocommerce_after_single_product' );
            echo '</div>';
            return (string) ob_get_clean();
        } finally {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore WooCommerce's original global product even on exception.
            $product = $previous;
        }
    }
    public static function canvas(): void {
        echo self::wrapped(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped at each output point inside the renderer and native WooCommerce hooks.
    }
    public static function block( $attributes = array(), $content = '', $block = null ): string {
        if ( ! self::$template || ! self::$id || self::$rendered || ! is_product() || ! self::$block_mode ) {
            return '';
        }
        return self::wrapped();
    }
    public static function render(): void {
        if ( self::$rendered || ! self::$template ) {
            return;
        }
        self::$rendered = true;
        $product = wc_get_product( self::$id );
        $state = Store::read();
        $all = self::$preview ? array_replace( $state['content'], $state['draft'] ) : $state['content'];
        $data = $all[ self::$id ] ?? $all[ Strings::source_id( self::$id ) ] ?? array();
        $data = apply_filters( 'pplay_render_data', $data, $product, self::$template, self::$preview );
        Renderer::output( $product, self::$template, $data, self::$preview );
    }
}
