<?php
namespace PPLAY;
defined( 'ABSPATH' ) || exit;
final class Strings {
    private static function values( array $data ): array {
        $values = array( 'benefit' => $data['benefit'] ?? '', 'compatibility' => $data['compatibility'] ?? '', 'transcript' => $data['transcript'] ?? '', 'badge' => $data['badge'] ?? '', 'guarantee' => $data['guarantee'] ?? '', 'shipping' => $data['shipping'] ?? '' );
        foreach ( explode( "\n", $data['trust'] ?? '' ) as $index => $line ) {
            $values['trust-' . $index] = trim( $line );
        }
        foreach ( explode( "\n", $data['features'] ?? '' ) as $index => $line ) {
            $values['features-' . $index] = trim( explode( '|', $line, 2 )[0] );
        }
        foreach ( explode( "\n", $data['faq'] ?? '' ) as $index => $line ) {
            $parts = explode( '|', $line, 2 );
            $values['faq-question-' . $index] = trim( $parts[0] );
            $values['faq-answer-' . $index] = trim( $parts[1] ?? '' );
        }
        return array_filter( $values, static fn( $value ) => '' !== trim( $value ) );
    }
    public static function register( int $id, array $data ): void {
        foreach ( self::values( $data ) as $key => $value ) {
            $name = 'product-' . $id . '-' . $key;
            if ( function_exists( 'pll_register_string' ) ) {
                pll_register_string( $name, $value, 'Product Page Layouts', true );
            } elseif ( has_action( 'wpml_register_single_string' ) ) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public third-party hook; exact upstream name required.
                do_action( 'wpml_register_single_string', 'Product Page Layouts', $name, $value );
            }
        }
    }
    public static function translate( string $value, int $id, string $key ): string {
        if ( Runtime::is_preview() ) {
            return $value;
        }
        if ( function_exists( 'pll__' ) ) {
            return pll__( $value );
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public third-party hook; exact upstream name required.
        return (string) apply_filters( 'wpml_translate_single_string', $value, 'Product Page Layouts', 'product-' . $id . '-' . $key );
    }
    public static function source_id( int $id ): int {
        if ( function_exists( 'pll_get_post' ) && function_exists( 'pll_default_language' ) ) {
            return (int) ( pll_get_post( $id, pll_default_language() ) ?: $id );
        }
        if ( has_filter( 'wpml_object_id' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public third-party hook; exact upstream name required.
            return (int) ( apply_filters( 'wpml_object_id', $id, 'product', true, apply_filters( 'wpml_default_language', null ) ) ?: $id );
        }
        return $id;
    }
}
