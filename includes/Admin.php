<?php
namespace PPLAY;
defined( 'ABSPATH' ) || exit;

final class Admin {
    private const CAP = 'manage_woocommerce';
    public static function boot(): void {
        add_action( 'admin_menu', array( self::class, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
        add_action( 'admin_post_pplay_save', array( self::class, 'save' ) );
        add_action( 'admin_post_pplay_export', array( self::class, 'export' ) );
        add_action( 'admin_post_pplay_review', array( self::class, 'review' ) );
        add_action( 'admin_post_pplay_quickstart', array( self::class, 'quickstart_save' ) );
        add_action( 'admin_init', array( self::class, 'maybe_redirect' ) );
        add_action( 'add_meta_boxes_product', array( self::class, 'metabox' ) );
    }
    public static function menu(): void {
        add_submenu_page( 'woocommerce', __( 'Product Pages', 'product-page-layouts' ), __( 'Product Pages', 'product-page-layouts' ), self::CAP, 'product-page-layouts', array( self::class, 'screen' ) );
    }
    public static function assets( $hook ): void {
        if ( 'woocommerce_page_product-page-layouts' === $hook ) {
            wp_enqueue_style( 'pplay-admin', plugins_url( 'assets/admin.css', PPLAY_FILE ), array(), PPLAY_VERSION );
            wp_enqueue_script( 'pplay-admin', plugins_url( 'assets/admin.js', PPLAY_FILE ), array(), PPLAY_VERSION, true );
        }
    }
    private static function url( array $args = array() ): string {
        return add_query_arg( array_merge( array( 'page' => 'product-page-layouts' ), $args ), admin_url( 'admin.php' ) );
    }
    private static function input( string $key ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Private input helper is called only by save(), after capability and check_admin_referer checks.
        return isset( $_POST[$key] ) && is_string( $_POST[$key] ) ? sanitize_text_field( wp_unslash( $_POST[$key] ) ) : '';
    }
    private static function text( string $key ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Private textarea helper is called only by the nonce-verified save handler.
        return isset( $_POST[$key] ) && is_string( $_POST[$key] ) ? sanitize_textarea_field( wp_unslash( $_POST[$key] ) ) : '';
    }
    private static function ids( string $value ): array {
        return State::ids( preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY ) );
    }
    private static function validate_ids( array $ids ): bool {
        if ( count( $ids ) > 2000 ) {
            return false;
        }
        foreach ( $ids as $id ) {
            if ( 'product' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
                return false;
            }
        }
        return true;
    }
    private static function fail( string $message ): void {
        wp_die( esc_html( $message ), '', array( 'response' => 400, 'back_link' => true ) );
    }
    public static function save(): void {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Permission denied.', 'product-page-layouts' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'pplay_save' );
        if ( ! Store::writable() ) {
            self::fail( __( 'A newer data version exists; settings are read-only.', 'product-page-layouts' ) );
        }
        $state = Store::read();
        $product_id = absint( self::input( 'product_id' ) );
        $action = self::input( 'operation' );
        if ( (int) self::input( 'revision' ) !== (int) $state['revision'] ) {
            self::fail( __( 'Settings changed in another session. Reload and try again.', 'product-page-layouts' ) );
        }
        if ( in_array( $action, array( 'revert', 'inherit', 'content', 'publish' ), true ) && ( ! $product_id || ! self::validate_ids( array( $product_id ) ) ) ) {
            self::fail( __( 'Choose a product you can edit.', 'product-page-layouts' ) );
        }
        if ( 'delete-data' === $action ) {
            if ( ! current_user_can( 'manage_options' ) || 'DELETE' !== self::input( 'confirmation' ) ) {
                self::fail( __( 'Type DELETE to confirm removal of plugin settings.', 'product-page-layouts' ) );
            }
            delete_option( Store::KEY );
            do_action( 'pplay_assignments_changed', 0 );
            wp_safe_redirect( self::url( array( 'pplay_saved' => 1 ) ) );
            exit;
        }
        switch ( $action ) {
            case 'revert':
                $next = State::revert( $state, $product_id );
                break;
            case 'undo':
                $next = State::undo( $state );
                break;
            case 'inherit':
                $next = State::change( $state, static function ( $s ) use ( $product_id ) {
                    $s['original'] = array_values( array_diff( $s['original'], array( $product_id ) ) );
                    return $s;
                } );
                break;
            case 'pause':
            case 'resume':
                $next = State::change( $state, static function ( $s ) use ( $action ) {
                    $s['safe'] = 'pause' === $action;
                    return $s;
                } );
                break;
            case 'remove-rule':
                $rule_id = self::input( 'rule_id' );
                $next = State::change( $state, static function ( $s ) use ( $rule_id ) {
                    $s['rules'] = array_values( array_filter( $s['rules'], static fn( $r ) => $rule_id !== $r['id'] ) );
                    return $s;
                } );
                break;
            case 'publish':
                $scope = self::input( 'scope' );
                $template = self::input( 'template' );
                if ( ! in_array( $scope, array( 'single', 'selected', 'global' ), true ) || ! in_array( $template, State::templates(), true ) ) {
                    self::fail( __( 'Invalid scope or layout.', 'product-page-layouts' ) );
                }
                $ids = 'single' === $scope ? array( $product_id ) : ( 'selected' === $scope ? self::ids( self::input( 'selected_ids' ) ) : array() );
                $exclude = self::ids( self::input( 'exclude_ids' ) );
                if ( ( 'global' !== $scope && ! $ids ) || ! self::validate_ids( array_merge( $ids, $exclude ) ) ) {
                    self::fail( __( 'Check the selected or excluded product IDs.', 'product-page-layouts' ) );
                }
                if ( 'single' === $scope && in_array( $product_id, $exclude, true ) ) {
                    self::fail( __( 'A single product cannot exclude itself.', 'product-page-layouts' ) );
                }
                if ( 'global' === $scope && 'yes' !== self::input( 'confirm_global' ) ) {
                    self::fail( __( 'Confirm that the global rule affects current and future products.', 'product-page-layouts' ) );
                }
                if ( ! Runtime::supported( wc_get_product( $product_id ) ) ) {
                    self::fail( __( 'This product type, or a product owned by a page builder, cannot use a layout. No rule was published.', 'product-page-layouts' ) );
                }
                $priority = max( -10000, min( 10000, (int) self::input( 'priority' ) ) );
                foreach ( $state['rules'] as $rule ) {
                    if ( 'selected' === $scope && 'selected' === $rule['scope'] && $rule['enabled'] && (int) $rule['priority'] === $priority && array_intersect( array_diff( $ids, $exclude ), array_diff( $rule['ids'], $rule['exclude'] ) ) ) {
                        self::fail( __( 'Selected rules overlap at the same priority. Choose a distinct priority or remove the older rule.', 'product-page-layouts' ) );
                    }
                }
                if ( isset( $state['draft'][$product_id] ) ) {
                    Strings::register( $product_id, $state['draft'][$product_id] );
                }
                // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Exclusions are stored rule IDs, not SQL or WP_Query arguments; capped by validate_ids().
                $rule = array( 'id' => wp_generate_uuid4(), 'template' => $template, 'template_version' => 1, 'scope' => $scope, 'ids' => $ids, 'exclude' => $exclude, 'priority' => $priority, 'enabled' => true, 'editor' => get_current_user_id() );
                $rule = apply_filters( 'pplay_admin_publish_rule', $rule, $product_id );
                $next = State::change( $state, static function ( $s ) use ( $rule, $product_id ) {
                    // Only one global and one direct assignment per product.
                    $s['rules'] = array_values( array_filter( $s['rules'], static function ( $old ) use ( $rule ) {
                        return ! ( $old['scope'] === $rule['scope'] && ( 'global' === $rule['scope'] || ( 'single' === $rule['scope'] && $old['ids'] === $rule['ids'] ) ) );
                    } ) );
                    $s['rules'][] = $rule;
                    if ( isset( $s['draft'][$product_id] ) ) {
                        $s['content'][$product_id] = $s['draft'][$product_id];
                        unset( $s['draft'][$product_id] );
                    }
                    if ( 'single' === $rule['scope'] ) {
                        $s['original'] = array_values( array_diff( $s['original'], array( $product_id ) ) );
                    }
                    $s['safe'] = false;
                    return $s;
                } );
                break;
            case 'content':
                $color = sanitize_hex_color( self::input( 'color' ) ) ?: '#155e63';
                $entry = array(
                    'color' => $color,
                    'density' => 'compact' === self::input( 'density' ) ? 'compact' : 'comfortable',
                    'cta' => 'square' === self::input( 'cta' ) ? 'square' : 'rounded',
                    'benefit' => self::text( 'benefit' ),
                    'badge' => self::input( 'badge' ),
                    'trust' => self::text( 'trust' ),
                    'guarantee' => self::input( 'guarantee' ),
                    'shipping' => self::input( 'shipping' ),
                    'features' => self::text( 'features' ),
                    'compatibility' => self::text( 'compatibility' ),
                    'faq' => self::text( 'faq' ),
                    'transcript' => self::text( 'transcript' ),
                    'video' => absint( self::input( 'video' ) ),
                    'poster' => absint( self::input( 'poster' ) ),
                    'hide_related' => 'yes' === self::input( 'hide_related' ),
                    'hide_reviews' => 'yes' === self::input( 'hide_reviews' ),
                );
                foreach ( array( 'video', 'poster' ) as $field ) {
                    if ( $entry[$field] && ( 'attachment' !== get_post_type( $entry[$field] ) || ! current_user_can( 'edit_post', $entry[$field] ) ) ) {
                        self::fail( __( 'Choose a valid media attachment you can edit.', 'product-page-layouts' ) );
                    }
                }
                if ( ( $entry['video'] && 'video/mp4' !== get_post_mime_type( $entry['video'] ) ) || ( $entry['poster'] && ! wp_attachment_is_image( $entry['poster'] ) ) ) {
                    self::fail( __( 'Use an MP4 video and an image poster.', 'product-page-layouts' ) );
                }
                foreach ( explode( "\n", $entry['features'] ) as $line ) {
                    $parts = explode( '|', $line, 2 );
                    $image = absint( $parts[1] ?? 0 );
                    if ( $image && ( ! wp_attachment_is_image( $image ) || ! current_user_can( 'edit_post', $image ) ) ) {
                        self::fail( __( 'Each feature image must be an existing image attachment you can edit.', 'product-page-layouts' ) );
                    }
                }
                $next = State::change( $state, static function ( $s ) use ( $product_id, $entry ) {
                    $s['draft'][$product_id] = $entry;
                    return $s;
                } );
                break;
            default:
                self::fail( __( 'Unknown action.', 'product-page-layouts' ) );
                return;
        }
        if ( ! Store::write( $next ) && $next !== Store::read() ) {
            self::fail( __( 'Settings could not be saved.', 'product-page-layouts' ) );
        }
        if ( $product_id ) {
            clean_post_cache( $product_id );
        }
        // No speculative integration with unknown caching APIs.
        do_action( 'pplay_assignments_changed', $next['revision'] );
        wp_safe_redirect( self::url( array( 'product_id' => $product_id, 'pplay_saved' => 1 ) ) );
        exit;
    }
    private static function form( string $operation, int $id, array $state ): void {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'pplay_save' );
        foreach ( array( 'action' => 'pplay_save', 'operation' => $operation, 'product_id' => $id, 'revision' => $state['revision'] ) as $key => $value ) {
            echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
        }
    }
    private static function button( string $op, string $label, int $id, array $state ): void {
        self::form( $op, $id, $state );
        submit_button( $label, 'secondary', 'submit', false );
        echo '</form>';
    }
    private static function reason( string $reason ): string {
        $labels = array( 'safe' => __( 'Safe mode', 'product-page-layouts' ), 'unsupported' => __( 'Unsupported product type or builder-owned page', 'product-page-layouts' ), 'original' => __( 'Explicit original override', 'product-page-layouts' ), 'unassigned' => __( 'No matching rule', 'product-page-layouts' ), 'single' => __( 'Single product', 'product-page-layouts' ), 'selected' => __( 'Selected products', 'product-page-layouts' ), 'global' => __( 'Global default', 'product-page-layouts' ) );
        return $labels[$reason] ?? $reason;
    }
    /** Every layout with its picker copy. "pro" layouts need the Pro add-on. */
    public static function catalog(): array {
        $all = array(
            'conversion-hero' => array( __( 'Full-Width Conversion Hero', 'product-page-layouts' ), __( 'Banner hero, trust strip, benefit cards, full-width sections.', 'product-page-layouts' ), false ),
            'essential-split' => array( __( 'Sticky Buy-Box Split', 'product-page-layouts' ), __( 'Tall stacked gallery with a sticky price and buy card.', 'product-page-layouts' ), false ),
            'digital-launch' => array( __( 'Digital / SaaS Launch Page', 'product-page-layouts' ), __( 'Showcase header, spec grid, demo band and FAQ.', 'product-page-layouts' ), false ),
            'editorial-lookbook' => array( __( 'Editorial Lookbook', 'product-page-layouts' ), __( 'Edge-to-edge imagery, elevated type, collapsible details.', 'product-page-layouts' ), true ),
            'express-deal' => array( __( 'Express Deal Checkout', 'product-page-layouts' ), __( 'Compact above-the-fold layout with proof and guarantee bar.', 'product-page-layouts' ), true ),
            'tech-specs' => array( __( 'Tech Spec Sheet', 'product-page-layouts' ), __( 'Spec-sheet layout with in-page navigation.', 'product-page-layouts' ), true ),
            'beauty-routine' => array( __( 'Beauty Routine', 'product-page-layouts' ), __( 'Centered stack with a step-by-step routine.', 'product-page-layouts' ), true ),
            'home-living' => array( __( 'Home & Living Mosaic', 'product-page-layouts' ), __( 'Photo mosaic with materials and dimensions.', 'product-page-layouts' ), true ),
            'subscription-box' => array( __( 'Subscription & Box', 'product-page-layouts' ), __( 'Delivery cadence, what is inside and a skip or cancel bar.', 'product-page-layouts' ), true ),
            'b2b-wholesale' => array( __( 'B2B Wholesale / Bulk', 'product-page-layouts' ), __( 'Volume pricing table, MOQ strip and a bulk inquiry band.', 'product-page-layouts' ), true ),
            'food-beverage' => array( __( 'Food & Beverage DTC', 'product-page-layouts' ), __( 'Flavour bars, ingredients and nutrition, serving tips.', 'product-page-layouts' ), true ),
            'fitness-supplement' => array( __( 'Fitness & Supplement', 'product-page-layouts' ), __( 'Dark hero, serving highlights, benefit cards and a bundle strip.', 'product-page-layouts' ), true ),
        );
        return $all;
    }
    private static function names(): array {
        $names = array();
        $catalog = self::catalog();
        foreach ( State::templates() as $slug ) {
            $names[ $slug ] = $catalog[ $slug ][0] ?? $slug;
        }
        return apply_filters( 'pplay_template_names', $names );
    }
    private static function thumb( string $slug ): string {
        $file = 'assets/thumbs/' . $slug . '.jpg';
        return is_readable( PPLAY_DIR . $file ) ? plugins_url( $file, PPLAY_FILE ) : '';
    }
    /** Bundled static preview image of a Pro layout (a real render of a demo product). */
    private static function static_preview( string $slug ): string {
        $file = 'assets/previews/' . $slug . '.jpg';
        return is_readable( PPLAY_DIR . $file ) ? plugins_url( $file, PPLAY_FILE ) : '';
    }
    /** Environment facts for the one-time activation redirect. */
    private static function activation_context( bool $network_wide = false ): array {
        return array(
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only checks of the flags WordPress itself sets for bulk activation; nothing is changed.
            'multi' => isset( $_GET['activate-multi'] ) || ( isset( $_REQUEST['action'] ) && 'activate-selected' === $_REQUEST['action'] ),
            'network' => $network_wide || is_network_admin(),
            'cli' => defined( 'WP_CLI' ) && WP_CLI,
            'ajax' => wp_doing_ajax(),
            'rest' => defined( 'REST_REQUEST' ) && REST_REQUEST,
            'can' => current_user_can( self::CAP ),
            'dependencies' => class_exists( 'WooCommerce' ),
        );
    }
    /** Activation hook: arm a one-time redirect and show Quick Start again on the next visit. */
    public static function arm_redirect( bool $network_wide = false ): void {
        delete_option( 'pplay_quickstart' );
        delete_option( 'pplay_tutorial_seen' );
        delete_transient( 'pplay_tutorial_armed' );
        $context = self::activation_context( $network_wide );
        // Activation may happen before WooCommerce is loaded; the capability and dependency are re-checked when following the flag.
        $context['dependencies'] = true;
        $context['can'] = current_user_can( 'activate_plugins' );
        if ( \PPLAY\Welcome::redirect_allowed( $context ) ) {
            set_transient( 'pplay_activation_redirect', 1, MINUTE_IN_SECONDS );
            // First-load tutorial: armed only by the same single-activation test; a stale flag expires after a day.
            set_transient( 'pplay_tutorial_armed', 1, DAY_IN_SECONDS );
        }
    }
    /** First admin page load after a single activation goes to the settings page, once. */
    public static function maybe_redirect(): void {
        // Background admin-ajax and cron requests (for example a WooCommerce Action Scheduler loopback) must not consume the one-time redirect.
        if ( wp_doing_ajax() || wp_doing_cron() || ! get_transient( 'pplay_activation_redirect' ) ) {
            return;
        }
        delete_transient( 'pplay_activation_redirect' );
        if ( \PPLAY\Welcome::redirect_allowed( self::activation_context() ) ) {
            wp_safe_redirect( self::url() );
            exit;
        }
    }
    /** Free tutorial YouTube ID: constant, then filter. Invalid or empty means no video. */
    public static function tutorial_id(): string {
        $id = apply_filters( 'pplay_free_tutorial_yt_id', defined( 'PPLAY_FREE_TUTORIAL_YT_ID' ) ? PPLAY_FREE_TUTORIAL_YT_ID : '' );
        return \PPLAY\Welcome::youtube_id( $id );
    }
    /** True while this request is the Free tutorial's first-load display (used so Pro does not stack a second poster). */
    private static bool $first_load = false;
    public static function free_first_load(): bool {
        return self::$first_load;
    }
    /**
     * Click-to-play tutorial. Only a bundled poster and a button are printed: no iframe, no YouTube request until the
     * button is pressed (admin.js then builds the youtube-nocookie iframe). The plain link works without JavaScript.
     */
    public static function tutorial_block( string $id, string $poster_url, string $label, string $alt, bool $with_poster ): void {
        $embed = \PPLAY\Welcome::embed_url( $id );
        $watch = \PPLAY\Welcome::watch_url( $id );
        if ( '' === $embed ) {
            return;
        }
        ?>
        <div class="pplay-tutorial" data-pplay-tutorial data-embed="<?php echo esc_url( $embed, array( 'https' ) ); ?>" data-title="<?php echo esc_attr( $label ); ?>">
            <div class="pplay-tutorial-stage<?php echo $with_poster ? '' : ' is-compact'; ?>">
                <?php if ( $with_poster && '' !== $poster_url ) : ?><img class="pplay-tutorial-poster" src="<?php echo esc_url( $poster_url ); ?>" width="1280" height="720" alt="<?php echo esc_attr( $alt ); ?>"><?php endif; ?>
                <button type="button" class="button button-primary pplay-tutorial-play" aria-label="<?php echo esc_attr( $label ); ?>">&#9654; <?php echo esc_html( $label ); ?></button>
            </div>
            <p class="pplay-tutorial-fallback"><a href="<?php echo esc_url( $watch, array( 'https' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch on YouTube', 'product-page-layouts' ); ?></a></p>
        </div>
        <?php
    }
    /** Shared panel frame so Free and Pro Quick Start look the same. */
    public static function quickstart_panel( string $title, array $steps, string $flag_option, string $action, array $tutorial, string $reopen_arg ): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag that only reopens the panel.
        $reopen = isset( $_GET[ $reopen_arg ] );
        $dismissed = \PPLAY\Welcome::DISMISSED === get_option( $flag_option, '' );
        $visible = \PPLAY\Welcome::quickstart_visible( get_option( $flag_option, '' ), $reopen );
        if ( ! $visible ) {
            echo '<p class="pplay-quickstart-link"><a href="' . esc_url( self::url( array( $reopen_arg => 1 ) ) ) . '">' . esc_html( $title ) . '</a></p>';
            return;
        }
        $dismiss = wp_nonce_url( add_query_arg( array( 'action' => $action, 'op' => 'dismiss' ), admin_url( 'admin-post.php' ) ), $action );
        ?>
        <section class="pplay-quickstart" aria-labelledby="<?php echo esc_attr( $action ); ?>-title">
            <h2 id="<?php echo esc_attr( $action ); ?>-title"><?php echo esc_html( $title ); ?></h2>
            <ol>
                <?php foreach ( $steps as $step ) : ?><li><strong><?php echo esc_html( $step[0] ); ?></strong> <span><?php echo esc_html( $step[1] ); ?></span></li><?php endforeach; ?>
            </ol>
            <?php
            $armed = (bool) get_transient( $tutorial['armed'] ?? '' );
            $seen = '1' === get_option( $tutorial['seen'] ?? '', '' );
            if ( ! empty( $tutorial['id'] ) && \PPLAY\Welcome::tutorial_visible( $armed, $seen, $dismissed, $reopen ) ) {
                if ( $armed && ! $reopen ) {
                    delete_transient( $tutorial['armed'] );
                    update_option( $tutorial['seen'], '1', false );
                    if ( ! empty( $tutorial['free'] ) ) {
                        self::$first_load = true;
                    }
                }
                self::tutorial_block( $tutorial['id'], $tutorial['poster'] ?? '', $tutorial['label'], $tutorial['alt'], empty( $tutorial['compact'] ) );
            }
            ?>
            <p><a class="button button-primary" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Got it, hide this', 'product-page-layouts' ); ?></a> <span class="description"><?php esc_html_e( 'You can reopen it anytime from the link under the title.', 'product-page-layouts' ); ?></span></p>
        </section>
        <?php
    }
    private static function quickstart_free(): void {
        self::quickstart_panel(
            __( 'Quick Start', 'product-page-layouts' ),
            array(
                array( __( '1. Pick a layout.', 'product-page-layouts' ), __( 'Choose one of the layouts below.', 'product-page-layouts' ) ),
                array( __( '2. Preview on a real product.', 'product-page-layouts' ), __( 'The preview uses your own product, with purchases switched off.', 'product-page-layouts' ) ),
                array( __( '3. Publish.', 'product-page-layouts' ), __( 'Apply it to one product first. Use original page undoes it in one click.', 'product-page-layouts' ) ),
            ),
            'pplay_quickstart',
            'pplay_quickstart',
            array(
                'id' => self::tutorial_id(),
                'armed' => 'pplay_tutorial_armed',
                'seen' => 'pplay_tutorial_seen',
                'free' => true,
                'poster' => plugins_url( 'assets/tutorials/poster-free.svg', PPLAY_FILE ),
                'label' => __( 'Play the tutorial', 'product-page-layouts' ),
                'alt' => __( 'Poster for the Product Page Layouts tutorial video', 'product-page-layouts' ),
            ),
            'pplay_quickstart'
        );
    }
    /** Dismiss handler shared by the Free and Pro Quick Start panels (each owns its flag option). */
    public static function quickstart_save(): void {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Permission denied.', 'product-page-layouts' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'pplay_quickstart' );
        update_option( 'pplay_quickstart', \PPLAY\Welcome::DISMISSED, false );
        wp_safe_redirect( self::url() );
        exit;
    }
    /** Pro product page. Defaults to the plugin constant; filterable. */
    public static function pro_url(): string {
        return (string) apply_filters( 'pplay_pro_url', defined( 'PPLAY_PRO_URL' ) ? PPLAY_PRO_URL : '' );
    }
    /** 7 day free trial page. Defaults to the plugin constant; filterable. */
    public static function trial_url(): string {
        return (string) apply_filters( 'pplay_trial_url', defined( 'PPLAY_TRIAL_URL' ) ? PPLAY_TRIAL_URL : '' );
    }
    private static function pro_active(): bool {
        return (bool) apply_filters( 'pplay_pro_active', false );
    }
    /** Review card state: "open" (full card), or "quiet" (compact link) after the owner dismissed it. */
    private static function review_state(): string {
        $meta = get_user_meta( get_current_user_id(), 'pplay_review', true );
        if ( is_array( $meta ) && ( ! empty( $meta['done'] ) || time() < (int) ( $meta['until'] ?? 0 ) ) ) {
            return 'quiet';
        }
        return 'open';
    }
    /** Sticky right sidebar: Upgrade to Pro (Free only) and an optional, dismissible review card. */
    private static function sidebar(): void {
        $trial = self::trial_url();
        $pro = self::pro_url();
        $review_url = defined( 'PPLAY_REVIEW_URL' ) ? PPLAY_REVIEW_URL : '';
        $link = static fn( string $op ) => wp_nonce_url( add_query_arg( array( 'action' => 'pplay_review', 'op' => $op ), admin_url( 'admin-post.php' ) ), 'pplay_review' );
        ?>
        <aside class="pplay-sidebar" aria-label="<?php esc_attr_e( 'Upgrade and feedback', 'product-page-layouts' ); ?>">
            <?php if ( ! self::pro_active() ) : ?>
            <section class="pplay-card pplay-card-pro" aria-labelledby="pplay-pro-title">
                <h2 id="pplay-pro-title"><?php esc_html_e( 'Upgrade to Pro', 'product-page-layouts' ); ?></h2>
                <ul>
                    <li><?php esc_html_e( '9 Pro full-page layouts: Lookbook, Express Deal, Spec Sheet, Beauty, Home, Subscription, Wholesale, Food and Fitness.', 'product-page-layouts' ); ?></li>
                    <li><?php esc_html_e( 'Pro conversion sections: tier pricing, flavour bars, serving facts, size, care and more.', 'product-page-layouts' ); ?></li>
                    <li><?php esc_html_e( 'Advanced rules by category, tag, stock and sale.', 'product-page-layouts' ); ?></li>
                    <li><?php esc_html_e( 'Reusable brand presets.', 'product-page-layouts' ); ?></li>
                </ul>
                <p class="pplay-card-actions">
                    <?php if ( $trial ) : ?><a class="button button-primary button-hero" href="<?php echo esc_url( $trial ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Try 7 days free', 'product-page-layouts' ); ?></a><?php endif; ?>
                    <?php if ( $pro ) : ?><a class="button" href="<?php echo esc_url( $pro ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'product-page-layouts' ); ?></a><?php endif; ?>
                </p>
                <p class="description"><?php esc_html_e( 'Every Pro layout is shown below as a static preview.', 'product-page-layouts' ); ?></p>
            </section>
            <?php endif; ?>
            <?php if ( $review_url ) : ?>
                <?php if ( 'open' === self::review_state() ) : ?>
                <section class="pplay-card pplay-card-review" aria-labelledby="pplay-review-title">
                    <h2 id="pplay-review-title"><?php esc_html_e( 'Write a review', 'product-page-layouts' ); ?></h2>
                    <p><?php esc_html_e( 'Enjoying the plugin? An honest review on WordPress.org helps other store owners find it. It is entirely optional.', 'product-page-layouts' ); ?></p>
                    <p class="pplay-card-actions"><a class="button" href="<?php echo esc_url( $review_url ); ?>" target="_blank" rel="noopener noreferrer" data-pplay-review-done="<?php echo esc_url( $link( 'done' ) ); ?>"><?php esc_html_e( 'Write a review', 'product-page-layouts' ); ?></a> <a class="pplay-review-dismiss" href="<?php echo esc_url( $link( 'later' ) ); ?>"><?php esc_html_e( 'Not now', 'product-page-layouts' ); ?></a></p>
                </section>
                <?php else : ?>
                <p class="pplay-review-quiet"><a href="<?php echo esc_url( $review_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Write a review on WordPress.org', 'product-page-layouts' ); ?></a></p>
                <?php endif; ?>
            <?php endif; ?>
        </aside>
        <?php
    }
    public static function review(): void {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Permission denied.', 'product-page-layouts' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'pplay_review' );
        $op = isset( $_GET['op'] ) && is_string( $_GET['op'] ) ? sanitize_key( wp_unslash( $_GET['op'] ) ) : 'done';
        update_user_meta( get_current_user_id(), 'pplay_review', 'later' === $op ? array( 'until' => time() + 30 * DAY_IN_SECONDS ) : array( 'done' => 1 ) );
        wp_safe_redirect( self::url() );
        exit;
    }
    private static function preview( int $id, string $template ): string {
        return add_query_arg( array( 'pplay_preview' => $template, '_pplay_nonce' => wp_create_nonce( 'pplay_preview_' . $id ) ), get_permalink( $id ) );
    }
    public static function screen(): void {
        if ( ! current_user_can( self::CAP ) ) {
            return;
        }
        $state = Store::read();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search, capability checked and sanitized; no mutation.
        $search = isset( $_GET['pplay_search'] ) && is_string( $_GET['pplay_search'] ) ? sanitize_text_field( wp_unslash( $_GET['pplay_search'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only product selection, normalized to a positive ID and separately permission checked.
        $id = isset( $_GET['product_id'] ) && is_scalar( $_GET['product_id'] ) ? absint( wp_unslash( $_GET['product_id'] ) ) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination, normalized to a positive integer.
        $page_number = isset( $_GET['pplay_page'] ) && is_scalar( $_GET['pplay_page'] ) ? max( 1, absint( wp_unslash( $_GET['pplay_page'] ) ) ) : 1;
        $query = new \WP_Query( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 50, 'paged' => $page_number, 's' => $search, 'orderby' => 'title', 'order' => 'ASC' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice flag; no state change.
        $saved_notice = isset( $_GET['pplay_saved'] ) && is_string( $_GET['pplay_saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['pplay_saved'] ) );
        $products = $query->posts;
        if ( ! $id && $products ) {
            $id = $products[0]->ID;
        }
        $product = $id && current_user_can( 'edit_post', $id ) ? wc_get_product( $id ) : false;
        $supported = $product && Runtime::supported( $product );
        $result = Resolver::resolve( $state, $id, (bool) $supported, Strings::source_id( $id ) );
        $data = $state['draft'][$id] ?? $state['content'][$id] ?? array();
        $names = self::names();
        $selected = $result['template'] ?? 'conversion-hero';
        ?>
        <div class="wrap pplay-admin">
            <h1><?php esc_html_e( 'Product Page Layouts', 'product-page-layouts' ); ?></h1>
            <p class="pplay-lead"><?php esc_html_e( 'Pick a product, pick a layout, preview it, apply it. Works with any WooCommerce theme.', 'product-page-layouts' ); ?></p>
            <?php if ( $saved_notice ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Settings saved. Purge any page cache and verify the live product before sending traffic.', 'product-page-layouts' ); ?></p></div><?php endif; ?>
            <div class="pplay-shell"><div class="pplay-main">
            <?php self::quickstart_free(); ?>
            <?php do_action( 'pplay_admin_top' ); ?>
            <nav class="pplay-nav" aria-label="<?php esc_attr_e( 'Product Pages sections', 'product-page-layouts' ); ?>"><a href="#pplay-wizard"><?php esc_html_e( 'Layouts', 'product-page-layouts' ); ?></a><a href="#pplay-rules"><?php esc_html_e( 'Rules', 'product-page-layouts' ); ?></a><a href="#pplay-health"><?php esc_html_e( 'Health', 'product-page-layouts' ); ?></a><a href="#pplay-help"><?php esc_html_e( 'Help', 'product-page-layouts' ); ?></a></nav>
            <section id="pplay-wizard" class="pplay-panel">
                <h2><?php esc_html_e( '1. Product', 'product-page-layouts' ); ?></h2>
                <form method="get" class="pplay-inline"><input type="hidden" name="page" value="product-page-layouts"><label for="pplay-search" class="screen-reader-text"><?php esc_html_e( 'Search published products', 'product-page-layouts' ); ?></label><input id="pplay-search" name="pplay_search" placeholder="<?php esc_attr_e( 'Search products', 'product-page-layouts' ); ?>" value="<?php echo esc_attr( $search ); ?>"><button class="button"><?php esc_html_e( 'Search', 'product-page-layouts' ); ?></button></form>
                <form method="get" class="pplay-inline"><input type="hidden" name="page" value="product-page-layouts"><label for="pplay-product" class="screen-reader-text"><?php esc_html_e( 'Product', 'product-page-layouts' ); ?></label><select id="pplay-product" name="product_id">
                    <?php if ( $product && ! in_array( $id, wp_list_pluck( $products, 'ID' ), true ) ) : ?><option value="<?php echo esc_attr( (string) $id ); ?>" selected><?php echo esc_html( $product->get_name() ); ?></option><?php endif; ?>
                    <?php foreach ( $products as $post ) : ?><option value="<?php echo esc_attr( (string) $post->ID ); ?>" <?php selected( $id, $post->ID ); ?>><?php echo esc_html( $post->post_title . ' (#' . $post->ID . ')' ); ?></option><?php endforeach; ?>
                </select> <button class="button"><?php esc_html_e( 'Choose', 'product-page-layouts' ); ?></button>
                <?php if ( $page_number > 1 ) : ?><a href="<?php echo esc_url( self::url( array( 'pplay_search' => $search, 'pplay_page' => $page_number - 1, 'product_id' => $id ) ) ); ?>"><?php esc_html_e( 'Previous results', 'product-page-layouts' ); ?></a><?php endif; ?>
                <?php if ( $page_number < $query->max_num_pages ) : ?><a href="<?php echo esc_url( self::url( array( 'pplay_search' => $search, 'pplay_page' => $page_number + 1, 'product_id' => $id ) ) ); ?>"><?php esc_html_e( 'Next results', 'product-page-layouts' ); ?></a><?php endif; ?></form>
                <?php if ( ! $product ) : ?><p><?php esc_html_e( 'Create or select a published WooCommerce product first.', 'product-page-layouts' ); ?></p><?php else : ?>
                <h2><?php esc_html_e( '2. Layout', 'product-page-layouts' ); ?></h2>
                <?php if ( ! $supported ) : ?><p class="notice notice-warning inline"><?php esc_html_e( 'This product type, or a page-builder page, keeps the native layout.', 'product-page-layouts' ); ?></p><?php endif; ?>
                <div class="pplay-choices">
                <?php foreach ( self::catalog() as $slug => $row ) : $thumb = self::thumb( $slug ); $is_pro = (bool) $row[2]; $live = isset( $names[ $slug ] ); ?>
                    <?php if ( $live ) : ?>
                    <button type="button" class="pplay-template<?php echo $is_pro ? ' pplay-is-pro' : ''; ?>" aria-pressed="<?php echo esc_attr( $selected === $slug ? 'true' : 'false' ); ?>" data-template="<?php echo esc_attr( $slug ); ?>" data-preview="<?php echo esc_url( self::preview( $id, $slug ) ); ?>"><span class="pplay-thumb"><?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy"><?php endif; ?><?php if ( $is_pro ) : ?><b class="pplay-pro-badge"><?php esc_html_e( 'Pro', 'product-page-layouts' ); ?></b><?php endif; ?></span><strong><?php echo esc_html( $names[ $slug ] ); ?></strong><small><?php echo esc_html( $row[1] ); ?></small></button>
                    <?php else : ?>
                    <button type="button" class="pplay-template pplay-is-pro pplay-static-card" aria-pressed="false" data-static="<?php echo esc_url( self::static_preview( $slug ) ); ?>" data-name="<?php echo esc_attr( $row[0] ); ?>"><span class="pplay-thumb"><?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy"><?php endif; ?><b class="pplay-pro-badge"><?php esc_html_e( 'Pro', 'product-page-layouts' ); ?></b></span><strong><?php echo esc_html( $row[0] ); ?></strong><small><?php echo esc_html( $row[1] ); ?></small></button>
                    <?php endif; ?>
                <?php endforeach; ?>
                </div>
                <div class="pplay-toolbar"><button type="button" class="button pplay-width" data-width="100%"><?php esc_html_e( 'Desktop', 'product-page-layouts' ); ?></button><button type="button" class="button pplay-width" data-width="768px"><?php esc_html_e( 'Tablet', 'product-page-layouts' ); ?></button><button type="button" class="button pplay-width" data-width="390px"><?php esc_html_e( 'Mobile', 'product-page-layouts' ); ?></button><button type="button" class="button pplay-original" data-preview="<?php echo esc_url( self::preview( $id, 'original' ) ); ?>"><?php esc_html_e( 'Compare original', 'product-page-layouts' ); ?></button></div>
                <iframe class="pplay-frame" title="<?php esc_attr_e( 'Read-only product layout preview', 'product-page-layouts' ); ?>" sandbox="allow-same-origin" referrerpolicy="same-origin" loading="lazy" src="<?php echo esc_url( self::preview( $id, $selected ) ); ?>"></iframe>
                <figure id="pplay-static" class="pplay-static" hidden>
                    <img src="" alt="">
                    <figcaption><strong class="pplay-static-name"></strong> <span class="pplay-pro-flag"><?php esc_html_e( 'Pro', 'product-page-layouts' ); ?></span>
                    <span class="pplay-static-note"><?php esc_html_e( 'Static preview of a demo product. Install Pro to preview this layout on your own product and publish it.', 'product-page-layouts' ); ?></span>
                    <span class="pplay-static-actions"><?php if ( self::trial_url() ) : ?><a class="button button-primary" href="<?php echo esc_url( self::trial_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Try 7 days free', 'product-page-layouts' ); ?></a> <?php endif; ?><?php if ( self::pro_url() ) : ?><a class="button" href="<?php echo esc_url( self::pro_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'product-page-layouts' ); ?></a><?php endif; ?></span></figcaption>
                </figure>
                <h2><?php esc_html_e( '3. Apply', 'product-page-layouts' ); ?></h2>
                <?php self::form( 'publish', $id, $state ); ?>
                <div class="pplay-fields">
                    <label><?php esc_html_e( 'Template', 'product-page-layouts' ); ?><select id="pplay-template-select" name="template"><?php foreach ( $names as $slug => $name ) : ?><option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $selected, $slug ); ?>><?php echo esc_html( $name ); ?></option><?php endforeach; ?></select></label>
                    <label><?php esc_html_e( 'Apply to', 'product-page-layouts' ); ?><select name="scope"><option value="single"><?php esc_html_e( 'This product only', 'product-page-layouts' ); ?></option><option value="selected"><?php esc_html_e( 'Selected products', 'product-page-layouts' ); ?></option><option value="global"><?php esc_html_e( 'All current and future products', 'product-page-layouts' ); ?></option></select></label>
                </div>
                <details class="pplay-more"><summary><?php esc_html_e( 'More options: selected products, exclusions, priority', 'product-page-layouts' ); ?></summary><div class="pplay-fields">
                    <label><?php esc_html_e( 'Selected product IDs (comma-separated)', 'product-page-layouts' ); ?><input name="selected_ids" value="<?php echo esc_attr( (string) $id ); ?>"></label>
                    <label><?php esc_html_e( 'Exclude product IDs from this rule', 'product-page-layouts' ); ?><input name="exclude_ids"></label>
                    <label><?php esc_html_e( 'Priority within scope', 'product-page-layouts' ); ?><input type="number" name="priority" value="0" min="-10000" max="10000"></label>
                    <label><input type="checkbox" name="confirm_global" value="yes"><?php esc_html_e( 'Confirm global applies to current and future eligible products', 'product-page-layouts' ); ?></label>
                </div></details>
                <p class="description"><?php esc_html_e( 'Publishing activates the rules. Explicit original overrides still win except when directly redesigning that product.', 'product-page-layouts' ); ?></p>
                <?php submit_button( __( 'Publish layout', 'product-page-layouts' ) ); ?></form>
                <p><a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open live product page', 'product-page-layouts' ); ?></a></p>
                <div class="pplay-toolbar"><?php self::button( 'revert', __( 'Use original page (one-click revert)', 'product-page-layouts' ), $id, $state ); self::button( 'inherit', __( 'Remove original override', 'product-page-layouts' ), $id, $state ); ?></div>
                <details class="pplay-more"><summary><?php esc_html_e( 'Customize content (optional)', 'product-page-layouts' ); ?></summary>
                <p><?php esc_html_e( 'Use only verified product facts. Save a private draft to refresh the preview; publish to apply it. Facts are never copied to other products.', 'product-page-layouts' ); ?></p>
                <?php self::form( 'content', $id, $state ); ?>
                <div class="pplay-fields">
                    <label><?php esc_html_e( 'Accent color', 'product-page-layouts' ); ?> <input type="color" name="color" value="<?php echo esc_attr( $data['color'] ?? '#155e63' ); ?>"></label><p id="pplay-contrast" role="status" data-warning="<?php esc_attr_e( 'Low contrast on white. Choose a darker accent.', 'product-page-layouts' ); ?>"></p>
                    <label><?php esc_html_e( 'Density', 'product-page-layouts' ); ?> <select name="density"><option value="comfortable"><?php esc_html_e( 'Comfortable', 'product-page-layouts' ); ?></option><option value="compact" <?php selected( $data['density'] ?? '', 'compact' ); ?>><?php esc_html_e( 'Compact', 'product-page-layouts' ); ?></option></select></label>
                    <label><?php esc_html_e( 'Button shape', 'product-page-layouts' ); ?> <select name="cta"><option value="rounded"><?php esc_html_e( 'Rounded', 'product-page-layouts' ); ?></option><option value="square" <?php selected( $data['cta'] ?? '', 'square' ); ?>><?php esc_html_e( 'Square', 'product-page-layouts' ); ?></option></select></label>
                    <label><?php esc_html_e( 'Badge text', 'product-page-layouts' ); ?><input name="badge" value="<?php echo esc_attr( $data['badge'] ?? '' ); ?>"></label>
                    <label><?php esc_html_e( 'Guarantee line', 'product-page-layouts' ); ?><input name="guarantee" value="<?php echo esc_attr( $data['guarantee'] ?? '' ); ?>"></label>
                    <label><?php esc_html_e( 'Shipping line', 'product-page-layouts' ); ?><input name="shipping" value="<?php echo esc_attr( $data['shipping'] ?? '' ); ?>"></label>
                    <?php foreach ( array( 'benefit' => __( 'Benefit line', 'product-page-layouts' ), 'trust' => __( 'Trust strip (one short factual item per line)', 'product-page-layouts' ), 'features' => __( 'Features (one factual item per line, optional | image attachment ID)', 'product-page-layouts' ), 'compatibility' => __( 'Details (one per line; optional label | value)', 'product-page-layouts' ), 'faq' => __( 'FAQ (one question | answer per line)', 'product-page-layouts' ), 'transcript' => __( 'Video transcript (optional)', 'product-page-layouts' ) ) as $field => $label ) : ?><label><?php echo esc_html( $label ); ?><textarea name="<?php echo esc_attr( $field ); ?>" rows="3"><?php echo esc_textarea( $data[$field] ?? '' ); ?></textarea></label><?php endforeach; ?>
                    <label><?php esc_html_e( 'MP4 attachment ID (optional)', 'product-page-layouts' ); ?><input type="number" min="0" name="video" value="<?php echo esc_attr( (string) ( $data['video'] ?? 0 ) ); ?>"></label>
                    <label><?php esc_html_e( 'Poster image attachment ID (optional)', 'product-page-layouts' ); ?><input type="number" min="0" name="poster" value="<?php echo esc_attr( (string) ( $data['poster'] ?? 0 ) ); ?>"></label>
                    <label><input type="checkbox" name="hide_related" value="yes" <?php checked( ! empty( $data['hide_related'] ) ); ?>><?php esc_html_e( 'Hide related products in this layout', 'product-page-layouts' ); ?></label>
                    <label><input type="checkbox" name="hide_reviews" value="yes" <?php checked( ! empty( $data['hide_reviews'] ) ); ?>><?php esc_html_e( 'Hide the reviews tab in this layout', 'product-page-layouts' ); ?></label>
                </div><?php submit_button( __( 'Save draft and refresh preview', 'product-page-layouts' ) ); ?></form></details>
                <?php do_action( 'pplay_admin_editor', $id, $state ); ?>
                <?php endif; ?>
            </section>
            <section id="pplay-rules" class="pplay-panel"><h2><?php esc_html_e( 'Rules and history', 'product-page-layouts' ); ?></h2>
                <p><?php esc_html_e( 'Winning template:', 'product-page-layouts' ); ?> <strong><?php echo esc_html( $names[$result['template']] ?? __( 'Original page', 'product-page-layouts' ) ); ?></strong> — <?php echo esc_html( self::reason( $result['reason'] ) ); ?></p>
                <p><?php esc_html_e( 'Matching rule IDs:', 'product-page-layouts' ); ?> <?php echo esc_html( implode( ', ', $result['matches'] ) ); ?></p>
                <div class="pplay-table"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Rule', 'product-page-layouts' ); ?></th><th><?php esc_html_e( 'Scope / products', 'product-page-layouts' ); ?></th><th><?php esc_html_e( 'Priority', 'product-page-layouts' ); ?></th><th><?php esc_html_e( 'Action', 'product-page-layouts' ); ?></th></tr></thead><tbody>
                <?php foreach ( $state['rules'] as $rule ) : ?><tr><td><?php echo esc_html( $names[$rule['template']] ?? $rule['template'] ); ?></td><td><?php echo esc_html( self::reason( $rule['scope'] ) . ' ' . implode( ', ', $rule['ids'] ) ); ?><br><?php esc_html_e( 'Exclusions:', 'product-page-layouts' ); ?> <?php echo esc_html( implode( ', ', $rule['exclude'] ) ); ?></td><td><?php echo esc_html( (string) $rule['priority'] ); ?></td><td><?php self::form( 'remove-rule', $id, $state ); ?><input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>"><?php submit_button( __( 'Remove rule', 'product-page-layouts' ), 'secondary', 'submit', false ); ?></form></td></tr><?php endforeach; ?>
                </tbody></table></div>
                <h3><?php esc_html_e( 'Effective layout for current product search results', 'product-page-layouts' ); ?></h3>
                <p><?php echo esc_html( sprintf( /* translators: %d: number of published products. */ __( 'Global rules can reach %d published products before eligibility, exclusions and overrides.', 'product-page-layouts' ), (int) wp_count_posts( 'product' )->publish ) ); ?></p>
                <div class="pplay-table"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Product', 'product-page-layouts' ); ?></th><th><?php esc_html_e( 'Effective template', 'product-page-layouts' ); ?></th><th><?php esc_html_e( 'Winning rule', 'product-page-layouts' ); ?></th></tr></thead><tbody>
                <?php foreach ( $products as $item ) : $effective = Resolver::resolve( $state, $item->ID, Runtime::supported( wc_get_product( $item->ID ) ), Strings::source_id( $item->ID ) ); ?>
                    <tr><td><a href="<?php echo esc_url( self::url( array( 'product_id' => $item->ID ) ) ); ?>"><?php echo esc_html( $item->post_title ); ?></a></td><td><?php echo esc_html( $names[$effective['template']] ?? __( 'Original page', 'product-page-layouts' ) ); ?></td><td><?php echo esc_html( self::reason( $effective['reason'] ) ); ?></td></tr>
                <?php endforeach; ?></tbody></table></div>
                <p><?php esc_html_e( 'Original overrides:', 'product-page-layouts' ); ?> <?php echo esc_html( implode( ', ', $state['original'] ) ); ?></p>
                <?php self::button( 'undo', __( 'Undo last settings change', 'product-page-layouts' ), $id, $state ); ?>
                <?php do_action( 'pplay_admin_rules', $id, $state ); ?>
            </section>
            <section id="pplay-health" class="pplay-panel"><h2><?php esc_html_e( 'Compatibility and safe mode', 'product-page-layouts' ); ?></h2>
                <p><?php echo esc_html( wp_get_theme()->get( 'Name' ) . ' / WordPress ' . get_bloginfo( 'version' ) . ' / WooCommerce ' . WC_VERSION ); ?></p>
                <p><?php echo esc_html( wp_is_block_theme() ? __( 'Block theme: layouts replace the product template body and keep your header and footer', 'product-page-layouts' ) : __( 'Classic theme: layouts use a full-width canvas between your header and footer', 'product-page-layouts' ) ); ?> — <?php esc_html_e( 'Check a test purchase, the mobile layout and schema on staging after publishing.', 'product-page-layouts' ); ?></p>
                <p><?php echo esc_html( $state['safe'] ? __( 'Safe mode is active; native pages are used.', 'product-page-layouts' ) : __( 'Rules are active for every supported product.', 'product-page-layouts' ) ); ?></p>
                <?php self::button( $state['safe'] ? 'resume' : 'pause', $state['safe'] ? __( 'Resume assignments', 'product-page-layouts' ) : __( 'Enable safe mode', 'product-page-layouts' ), $id, $state ); ?>
                <p><?php esc_html_e( 'After publishing, reverting or pausing, purge your page cache. Check a real purchase, mobile layout and schema on staging. If a builder owns the page, keep the original.', 'product-page-layouts' ); ?></p>
                <?php foreach ( array( 'json', 'html', 'md' ) as $format ) : ?><a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'pplay_export', 'format' => $format ), admin_url( 'admin-post.php' ) ), 'pplay_export' ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: file format. */ __( 'Export %s', 'product-page-layouts' ), strtoupper( $format ) ) ); ?></a> <?php endforeach; ?>
                <?php do_action( 'pplay_admin_health', $id, $state ); ?>
                <?php if ( current_user_can( 'manage_options' ) ) : ?>
                    <details><summary><?php esc_html_e( 'Delete design data after export', 'product-page-layouts' ); ?></summary>
                    <p><?php esc_html_e( 'Deleting settings restores all native pages and removes only plugin assignments, drafts and supplemental content. Original products and orders are never deleted.', 'product-page-layouts' ); ?></p>
                    <?php self::form( 'delete-data', $id, $state ); ?><label><?php esc_html_e( 'Type DELETE to confirm', 'product-page-layouts' ); ?> <input name="confirmation" required></label><?php submit_button( __( 'Delete plugin design data', 'product-page-layouts' ), 'secondary', 'submit', false ); ?></form></details>
                <?php endif; ?>
            </section>
            <section id="pplay-help" class="pplay-panel"><h2><?php esc_html_e( 'Help', 'product-page-layouts' ); ?></h2>
                <?php if ( '' !== self::tutorial_id() ) : ?><p><a href="<?php echo esc_url( self::url( array( 'pplay_quickstart' => 1 ) ) . '#pplay_quickstart-title' ); ?>"><?php esc_html_e( 'Watch the tutorial', 'product-page-layouts' ); ?></a></p><?php endif; ?>
                <details open><summary><?php esc_html_e( 'First redesign', 'product-page-layouts' ); ?></summary><p><?php esc_html_e( 'Choose one product, select a template, compare the desktop and mobile preview, save optional factual content, publish to this product only, then verify the native purchase form.', 'product-page-layouts' ); ?></p></details>
                <details><summary><?php esc_html_e( 'Assignments and exceptions', 'product-page-layouts' ); ?></summary><p><?php esc_html_e( 'Single overrides selected rules, which override the global default. Higher priority wins within a scope. Exclusions apply to one rule. Use original beats every rule.', 'product-page-layouts' ); ?></p></details>
                <details><summary><?php esc_html_e( 'Restore and export', 'product-page-layouts' ); ?></summary><p><?php esc_html_e( 'Use original restores one product. Undo restores the previous settings. Safe mode restores every product. Export before uninstalling; supplemental content is separate from the original product. Purge caches after each change.', 'product-page-layouts' ); ?></p></details>
                <?php do_action( 'pplay_admin_help' ); ?>
                <p><?php esc_html_e( 'Support:', 'product-page-layouts' ); ?> contact@dottechsolution.com.pk</p>
            </section>
            </div>
            <?php self::sidebar(); ?>
            </div>
        </div>
        <?php
    }
    public static function metabox(): void {
        add_meta_box( 'pplay-product', __( 'Product page layout', 'product-page-layouts' ), static function ( $post ) {
            $result = Resolver::resolve( Store::read(), $post->ID, Runtime::supported( wc_get_product( $post->ID ) ), Strings::source_id( $post->ID ) );
            echo '<p>' . esc_html( self::names()[$result['template']] ?? __( 'Original page', 'product-page-layouts' ) ) . '</p><a href="' . esc_url( self::url( array( 'product_id' => $post->ID ) ) ) . '">' . esc_html__( 'Preview, apply or restore a layout', 'product-page-layouts' ) . '</a>';
        }, 'product', 'side' );
    }
    public static function export(): void {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Permission denied.', 'product-page-layouts' ) );
        }
        check_admin_referer( 'pplay_export' );
        $format = isset( $_GET['format'] ) && is_string( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'json';
        $state = apply_filters( 'pplay_export_state', Store::read(), $format );
        if ( 'html' === $format || 'md' === $format ) {
            header( 'Content-Type: text/plain; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="product-page-layouts-content.' . $format . '"' );
            foreach ( $state['content'] as $id => $data ) {
                if ( ! current_user_can( 'edit_post', $id ) ) {
                    continue;
                }
                $title = get_the_title( $id );
                echo 'html' === $format ? '<h2>' . esc_html( $title ) . '</h2>' : '# ' . esc_html( $title ) . "\n";
                foreach ( array( 'benefit', 'features', 'compatibility', 'faq', 'transcript' ) as $key ) {
                    if ( ! empty( $data[$key] ) ) {
                        echo 'html' === $format ? '<p>' . nl2br( esc_html( $data[$key] ) ) . '</p>' : esc_html( $data[$key] ) . "\n\n";
                    }
                }
            }
        } else {
            // Omit editor IDs and history; no customer/order data is read.
            $state = State::snapshot( $state );
            foreach ( $state['rules'] as &$rule ) {
                unset( $rule['editor'] );
            }
            unset( $rule );
            foreach ( array( 'content', 'draft' ) as $field ) {
                foreach ( $state[$field] as $id => $data ) {
                    if ( ! current_user_can( 'edit_post', $id ) ) {
                        unset( $state[$field][$id] );
                    }
                }
            }
            header( 'Content-Type: application/json; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="product-page-layouts.json"' );
            echo wp_json_encode( $state, JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, hex escaped.
        }
        exit;
    }
}
