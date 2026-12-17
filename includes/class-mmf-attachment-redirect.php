<?php
/**
 * Old attachment-page URLs.
 *
 * WordPress builds an attachment page URL as parent permalink + attachment slug.
 * A file uploaded without a title gets the slug "image", so old posts were
 * indexed as /update/<slug>/image. Once attachment pages are disabled those URLs
 * answer 404 although the post itself is fine.
 *
 * The switch is on the Advanced tab; when it is on, such a 404 is answered with
 * a 301 to the post that the path names. Nothing else is redirected.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MMF_Attachment_Redirect {

    public static function register_hooks(): void {
        add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
    }

    public static function maybe_redirect(): void {
        if ( ! MMF_Config::get( 'redirect_attachment_links' ) ) {
            return;
        }

        if ( ! is_404() ) {
            return;
        }

        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
        $path = (string) wp_parse_url( $uri, PHP_URL_PATH );

        if ( '' === $path ) {
            return;
        }

        $home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );

        if ( '' !== $home_path && '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
            $path = substr( $path, strlen( $home_path ) );
        }

        $path = trim( rawurldecode( $path ), '/' );

        if ( ! preg_match( '~^(.+)/image$~', $path, $matches ) ) {
            return;
        }

        // get_page_by_path() wants the post path, not the URL path: for a post
        // /update/<slug>/ the post path is just <slug>.
        $slug = basename( $matches[1] );
        $post = '' !== $slug ? get_page_by_path( $slug, OBJECT, 'post' ) : null;

        // The post branch must not end the function: /tag/<slug>/image names no
        // post, and returning here is what left the tag URL unredirected.
        if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
            $url = get_permalink( $post );

            if ( is_string( $url ) && '' !== $url ) {
                // Only when the address really is this post plus /image: another
                // rewrite with the same ending must not be redirected to a guess.
                $target_path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );

                if ( ( $target_path . '/image' ) === $path ) {
                    wp_safe_redirect( $url, 301 );
                    exit;
                }
            }
        }

        // The same suffix appears on taxonomy archives: /tag/<slug>/image was the
        // archive URL plus a stale child segment. The segment before the slug
        // tells which taxonomy base it is.
        $segments = explode( '/', $matches[1] );
        $slug     = (string) end( $segments );
        $base     = count( $segments ) > 1 ? (string) $segments[ count( $segments ) - 2 ] : '';

        if ( '' === $slug || '' === $base ) {
            return;
        }

        foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
            $rewrite = isset( $taxonomy->rewrite ) && is_array( $taxonomy->rewrite ) ? $taxonomy->rewrite : array();
            $tax_base = isset( $rewrite['slug'] ) ? (string) $rewrite['slug'] : (string) $taxonomy->name;

            if ( $tax_base !== $base ) {
                continue;
            }

            $term = get_term_by( 'slug', $slug, $taxonomy->name );

            if ( ! $term instanceof WP_Term ) {
                continue;
            }

            $term_url = get_term_link( $term );

            if ( is_wp_error( $term_url ) || ! is_string( $term_url ) ) {
                continue;
            }

            $term_path = trim( (string) wp_parse_url( $term_url, PHP_URL_PATH ), '/' );

            if ( ( $term_path . '/image' ) === $path ) {
                wp_safe_redirect( $term_url, 301 );
                exit;
            }
        }
    }
}
