<?php
namespace PPLAY;
defined( 'ABSPATH' ) || exit;

// Pure data model: no WordPress dependency for State or Resolver.
final class State {
    public const VERSION = 1;
    public const TEMPLATES = array( 'conversion-hero', 'essential-split', 'digital-launch' );
    public const EXTENSION_API = 1;
    public static function templates(): array {
        return function_exists( 'apply_filters' ) ? array_values( array_unique( apply_filters( 'pplay_templates', self::TEMPLATES ) ) ) : self::TEMPLATES;
    }
    public static function empty(): array {
        return array( 'version' => self::VERSION, 'revision' => 0, 'safe' => true, 'rules' => array(), 'original' => array(), 'content' => array(), 'draft' => array(), 'previous' => null );
    }
    public static function migrate( $raw ): array {
        if ( ! is_array( $raw ) ) {
            return self::empty();
        }
        $version = (int) ( $raw['version'] ?? 0 );
        if ( $version > self::VERSION ) {
            // Do not downgrade or overwrite data written by a newer version.
            throw new \UnexpectedValueException( 'Unsupported data version' );
        }
        if ( $version === 0 ) {
            $raw['version'] = 1;
        }
        $next = array_intersect_key( array_replace( self::empty(), $raw ), self::empty() );
        foreach ( array( 'rules', 'original', 'content', 'draft' ) as $field ) {
            if ( ! is_array( $next[$field] ) ) {
                throw new \UnexpectedValueException( 'Invalid data structure' );
            }
        }
        $next['version'] = self::VERSION;
        $next['original'] = self::ids( $next['original'] );
        $next['revision'] = max( 0, (int) $next['revision'] );
        $next['safe'] = (bool) $next['safe'];
        return $next;
    }
    public static function ids( array $ids ): array {
        return array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( $id ) => $id > 0 ) ) );
    }
    public static function snapshot( array $state ): array {
        unset( $state['previous'] );
        return $state;
    }
    public static function change( array $state, callable $edit ): array {
        $next = $edit( self::snapshot( $state ) );
        $next['previous'] = self::snapshot( $state );
        $next['revision'] = (int) $state['revision'] + 1;
        return $next;
    }
    public static function revert( array $state, int $id ): array {
        return self::change( $state, static function ( $next ) use ( $id ) {
            $next['original'] = self::ids( array_merge( $next['original'], array( $id ) ) );
            return $next;
        } );
    }
    public static function undo( array $state ): array {
        if ( ! is_array( $state['previous'] ) ) {
            return $state;
        }
        $next = self::migrate( $state['previous'] );
        $next['revision'] = (int) $state['revision'] + 1;
        $next['previous'] = self::snapshot( $state );
        return $next;
    }
}
/** Pure rules for the one-time activation redirect and the Quick Start panel (no WordPress calls). */
final class Welcome {
    public const DISMISSED = 'dismissed';
    /**
     * A post-activation redirect may only be armed or followed for a single, interactive, privileged activation.
     * Bulk (activate-multi), network, WP-CLI, AJAX and REST contexts and users without access never redirect.
     */
    public static function redirect_allowed( array $ctx ): bool {
        foreach ( array( 'multi', 'network', 'cli', 'ajax', 'rest' ) as $blocked ) {
            if ( ! empty( $ctx[ $blocked ] ) ) {
                return false;
            }
        }
        return ! empty( $ctx['can'] ) && ! empty( $ctx['dependencies'] );
    }
    /** A YouTube video ID is exactly 11 characters from A-Z a-z 0-9 _ -. Anything else (empty, placeholder, wrong length) returns ''. */
    public static function youtube_id( $id ): string {
        return is_string( $id ) && 1 === preg_match( '/\A[A-Za-z0-9_-]{11}\z/', $id ) ? $id : '';
    }
    /** Privacy-enhanced embed URL used only after the Play button is pressed. '' for an invalid ID. */
    public static function embed_url( $id ): string {
        $id = self::youtube_id( $id );
        return '' === $id ? '' : 'https://www.youtube-nocookie.com/embed/' . $id . '?autoplay=1&rel=0'; // pplay-approved-url
    }
    /** Plain link for people who block embeds. Sends nothing until clicked. '' for an invalid ID. */
    public static function watch_url( $id ): string {
        $id = self::youtube_id( $id );
        return '' === $id ? '' : 'https://www.youtube.com/watch?v=' . $id; // pplay-approved-url
    }
    /**
     * Whether the tutorial poster shows. It shows on the first visit after an armed (single, interactive) activation,
     * stays while the panel is open, is hidden after a dismiss, and is always available through the reopen link.
     */
    public static function tutorial_visible( bool $armed, bool $seen, bool $dismissed, bool $reopen ): bool {
        if ( $reopen ) {
            return true;
        }
        return ! $dismissed && ( $armed || $seen );
    }
    /** The Quick Start panel shows until dismissed, and can always be reopened on request. */
    public static function quickstart_visible( $flag, bool $reopen ): bool {
        return $reopen || self::DISMISSED !== $flag;
    }
}
final class Resolver {
    public static function resolve( array $state, int $id, bool $supported = true, int $source_id = 0 ): array {
        $native = static fn( $reason ) => array( 'template' => null, 'reason' => $reason, 'rule' => null, 'matches' => array() );
        if ( ! $supported || $id <= 0 ) {
            return $native( 'unsupported' );
        }
        if ( ! empty( $state['safe'] ) ) {
            return $native( 'safe' );
        }
        if ( in_array( $id, State::ids( $state['original'] ?? array() ), true ) ) {
            return $native( 'original' );
        }
        $rank = array( 'global' => 10, 'selected' => 40, 'single' => 50 );
        if ( function_exists( 'apply_filters' ) ) {
            $rank = array_replace( apply_filters( 'pplay_scope_ranks', $rank ), $rank );
        }
        $templates = State::templates();
        $source_original = $source_id > 0 && $source_id !== $id && in_array( $source_id, State::ids( $state['original'] ?? array() ), true );
        $matches = array();
        foreach ( $state['rules'] ?? array() as $rule ) {
            if ( ! is_array( $rule ) || empty( $rule['id'] ) || empty( $rule['enabled'] ) || ! is_string( $rule['template'] ?? null ) ) {
                continue;
            }
            $scope = $rule['scope'] ?? '';
            $available = in_array( $rule['template'], $templates, true );
            $extension = ! $available || ! empty( $rule['extension_required'] );
            $active = ! $extension || ( function_exists( 'apply_filters' ) && apply_filters( 'pplay_rule_extension_active', false, $rule ) );
            if ( ! $active ) {
                // Generic persisted fallback snapshot; no extension code is needed.
                $fallback = $rule['fallback_template'] ?? '';
                if ( ! in_array( $fallback, array_merge( State::TEMPLATES, array( 'original' ) ), true ) ) {
                    continue;
                }
                if ( ! empty( $rule['extension_required'] ) || ! isset( $rank[$scope] ) ) {
                    if ( ! in_array( $id, State::ids( $rule['fallback_ids'] ?? array() ), true ) ) {
                        continue;
                    }
                    $rule['_snapshot_match'] = true;
                    if ( ! isset( $rank[$scope] ) ) {
                        $rank[$scope] = max( 11, min( 39, (int) ( $rule['fallback_rank'] ?? 15 ) ) );
                    }
                }
                $rule['template'] = 'original' === $fallback ? null : $fallback;
                $rule['_fallback'] = true;
            }
            if ( ! isset( $rank[$scope] ) || ( empty( $rule['_fallback'] ) && ! in_array( $rule['template'], $templates, true ) ) ) {
                continue;
            }
            $ids = State::ids( $rule['ids'] ?? array() );
            $exclude = State::ids( $rule['exclude'] ?? array() );
            $exact = in_array( $id, $ids, true );
            $inherited = $source_id > 0 && in_array( $source_id, $ids, true ) && ! in_array( $source_id, $exclude, true );
            $scope_match = ! empty( $rule['_snapshot_match'] ) || 'global' === $rule['scope'] || $exact || $inherited;
            if ( empty( $rule['_fallback'] ) && function_exists( 'apply_filters' ) ) {
                $scope_match = apply_filters( 'pplay_rule_matches', $scope_match, $rule, $id, $source_id );
            }
            if ( in_array( $id, $exclude, true ) || ( $source_id > 0 && ( 'global' === $rule['scope'] || ! empty( $rule['_snapshot_match'] ) ) && in_array( $source_id, $exclude, true ) ) || ! $scope_match || ( 'single' === $rule['scope'] && count( $ids ) !== 1 ) ) {
                continue;
            }
            if ( $source_original && ! ( 'single' === $rule['scope'] && $exact ) ) {
                continue;
            }
            $rule['_exact'] = $exact ? 1 : 0;
            $matches[] = $rule;
        }
        usort( $matches, static function ( $a, $b ) use ( $rank ) {
            return ( $rank[ $b['scope'] ] <=> $rank[ $a['scope'] ] ) ?: ( 'single' === $a['scope'] ? ( $b['_exact'] <=> $a['_exact'] ) : 0 ) ?: ( (int) ( $b['priority'] ?? 0 ) <=> (int) ( $a['priority'] ?? 0 ) ) ?: strcmp( (string) $a['id'], (string) $b['id'] );
        } );
        if ( ! $matches ) {
            return $native( $source_original ? 'original' : 'unassigned' );
        }
        return array( 'template' => $matches[0]['template'], 'reason' => $matches[0]['scope'], 'rule' => $matches[0]['id'], 'matches' => array_column( $matches, 'id' ) );
    }
}
final class Store {
    public const KEY = 'pplay_state';
    public static function read(): array {
        try {
            return State::migrate( get_option( self::KEY, array() ) );
        } catch ( \UnexpectedValueException $e ) {
            return State::empty();
        }
    }
    public static function write( array $state ): bool {
        if ( ! self::writable() ) {
            return false;
        }
        return update_option( self::KEY, $state, false );
    }
    public static function writable(): bool {
        try {
            State::migrate( get_option( self::KEY, array() ) );
            return true;
        } catch ( \UnexpectedValueException $e ) {
            return false;
        }
    }
}
