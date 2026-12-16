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
        // /update/<slug>/ the post path is just <slug>. Asking for the full path
        // was the first version and it found nothing, so the 404 stayed.
        $slug = basename( $matches[1] );
        $post = '' !== $slug ? get_page_by_path( $slug, OBJECT, 'post' ) : null;

        if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
            return;
        }

        $url = get_permalink( $post );

        if ( ! is_string( $url ) || '' === $url ) {
            return;
        }

        // Only when the address really is this post plus /image: another rewrite
        // that happens to end the same way must not be redirected to a guess.
        $target_path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );

        if ( ( $target_path . '/image' ) !== $path ) {
            return;
        }

        wp_safe_redirect( $url, 301 );
        exit;
    }
}
