<?php

namespace WPBitcoinPayPerComment\Settings;

defined( 'ABSPATH' ) || exit();

/**
 * Static helper for reading per-post-type payment settings.
 *
 * Data is stored under:
 *   wbppc_settings['post_type_settings'][$post_type] = [
 *       'enabled'              => bool,
 *       'auto_approve'         => bool,
 *       'confirmation_message' => string,
 *   ]
 *
 * WP's options cache means get_option() is cheap to call repeatedly.
 */
class PostTypeSettings {

    /**
     * Read a single setting for a given post type.
     *
     * @param  string $post_type WordPress post type slug.
     * @param  string $key       'enabled' | 'auto_approve' | 'confirmation_message'.
     * @param  mixed  $default   Returned when the key is absent.
     * @return mixed
     */
    public static function get( string $post_type, string $key, $default = null ) {
        $opts = get_option( WBPPC_OPTION_KEY, [] );
        $pts  = ( isset( $opts['post_type_settings'] ) && is_array( $opts['post_type_settings'] ) )
            ? $opts['post_type_settings']
            : [];

        if ( ! isset( $pts[ $post_type ] ) || ! is_array( $pts[ $post_type ] ) ) {
            // Legacy fallback: before Task 5, 'enabled_post_types' was the source.
            if ( $key === 'enabled' && isset( $opts['enabled_post_types'] ) && is_array( $opts['enabled_post_types'] ) ) {
                return in_array( $post_type, $opts['enabled_post_types'], true );
            }
            if ( $key === 'auto_approve' && isset( $opts['auto_approve'] ) ) {
                return (bool) $opts['auto_approve'];
            }

            return $default;
        }

        return $pts[ $post_type ][ $key ] ?? $default;
    }

    /**
     * Determine whether a Lightning payment is required for the given post.
     *
     * @param  int $post_id WordPress post ID.
     * @return bool
     */
    public static function is_required( int $post_id ): bool {
        $post = get_post( $post_id );

        if ( ! $post ) {
            return false;
        }

        return (bool) self::get( $post->post_type, 'enabled', false );
    }

    /**
     * Default settings applied to a post type that has no explicit configuration.
     *
     * @return array{enabled: bool, auto_approve: bool, confirmation_message: string}
     */
    public static function type_defaults(): array {
        return [
            'enabled'              => false,
            'auto_approve'         => true,
            'confirmation_message' => '',
        ];
    }
}
