<?php
/**
 * Human-readable labels.
 *
 * @package LinkKeeper
 */

namespace LinkKeeper\Admin;

use LinkKeeper\Checking\LinkStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Translatable texts for statuses, tabs and error codes.
 */
final class Labels {

	/**
	 * Status label.
	 *
	 * @param string $status Status.
	 */
	public static function status( string $status ): string {
		$labels = array(
			LinkStatus::PENDING  => __( 'Waiting for check', 'calmora-link-audit' ),
			LinkStatus::OK       => __( 'OK', 'calmora-link-audit' ),
			LinkStatus::REDIRECT => __( 'Redirect', 'calmora-link-audit' ),
			LinkStatus::SUSPECT  => __( 'Rechecking', 'calmora-link-audit' ),
			LinkStatus::BROKEN   => __( 'Broken', 'calmora-link-audit' ),
			LinkStatus::TIMEOUT  => __( 'Timeout', 'calmora-link-audit' ),
			LinkStatus::MANUAL   => __( 'Needs manual check', 'calmora-link-audit' ),
			LinkStatus::IGNORED  => __( 'Ignored', 'calmora-link-audit' ),
			LinkStatus::EXCLUDED => __( 'Excluded', 'calmora-link-audit' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Report tab label.
	 *
	 * @param string $tab Tab key.
	 */
	public static function tab( string $tab ): string {
		$labels = array(
			'problems' => __( 'Problems', 'calmora-link-audit' ),
			'broken'   => __( 'Broken', 'calmora-link-audit' ),
			'manual'   => __( 'Manual check', 'calmora-link-audit' ),
			'timeout'  => __( 'Timeout', 'calmora-link-audit' ),
			'redirect' => __( 'Redirects', 'calmora-link-audit' ),
			'suspect'  => __( 'Rechecking', 'calmora-link-audit' ),
			'pending'  => __( 'Not checked yet', 'calmora-link-audit' ),
			'ok'       => __( 'OK', 'calmora-link-audit' ),
			'ignored'  => __( 'Ignored', 'calmora-link-audit' ),
			'excluded' => __( 'Excluded', 'calmora-link-audit' ),
			'all'      => __( 'All', 'calmora-link-audit' ),
		);
		return $labels[ $tab ] ?? $tab;
	}

	/**
	 * Element label.
	 *
	 * @param string $element Element name.
	 */
	public static function element( string $element ): string {
		$labels = array(
			'a'      => __( 'Link', 'calmora-link-audit' ),
			'img'    => __( 'Image', 'calmora-link-audit' ),
			'iframe' => __( 'Iframe', 'calmora-link-audit' ),
			'embed'  => __( 'Embed', 'calmora-link-audit' ),
		);
		return $labels[ $element ] ?? $element;
	}

	/**
	 * Explanation of a check result.
	 *
	 * @param string|null $error_code Error code.
	 * @param int|null    $http_code  HTTP status.
	 */
	public static function reason( ?string $error_code, ?int $http_code ): string {
		$fixed = array(
			'dns'              => __( 'Domain does not exist', 'calmora-link-audit' ),
			'connect'          => __( 'Server refused the connection', 'calmora-link-audit' ),
			'timeout'          => __( 'Server did not answer in time', 'calmora-link-audit' ),
			'ssl'              => __( 'SSL certificate problem', 'calmora-link-audit' ),
			'cf_challenge'     => __( 'Bot protection (Cloudflare) — open it in a browser', 'calmora-link-audit' ),
			'redirect_loop'    => __( 'Redirect loop — open it in a browser', 'calmora-link-audit' ),
			'redirect_to_home' => __( 'Redirects to the home page: the page was probably removed', 'calmora-link-audit' ),
			'bad_redirect'     => __( 'Invalid redirect', 'calmora-link-audit' ),
			'blocked'          => __( 'Address in a private network, not checked', 'calmora-link-audit' ),
			'bot_blocked'      => __( 'Works in a browser, refuses automated checks', 'calmora-link-audit' ),
			'file_missing'     => __( 'File is missing from the uploads folder', 'calmora-link-audit' ),
			'post_missing'     => __( 'Post does not exist', 'calmora-link-audit' ),
			'post_draft'       => __( 'Links to a draft', 'calmora-link-audit' ),
			'post_pending'     => __( 'Links to a post pending review', 'calmora-link-audit' ),
			'post_trash'       => __( 'Links to a post in the trash', 'calmora-link-audit' ),
			'post_private'     => __( 'Links to a private post', 'calmora-link-audit' ),
			'post_future'      => __( 'Links to a scheduled post', 'calmora-link-audit' ),
		);
		if ( null !== $error_code && isset( $fixed[ $error_code ] ) ) {
			return $fixed[ $error_code ];
		}

		$http = array(
			401 => __( 'Requires login (401)', 'calmora-link-audit' ),
			403 => __( 'Access denied (403)', 'calmora-link-audit' ),
			404 => __( 'Not found (404)', 'calmora-link-audit' ),
			410 => __( 'Gone (410)', 'calmora-link-audit' ),
			429 => __( 'Too many requests (429)', 'calmora-link-audit' ),
			500 => __( 'Server error (500)', 'calmora-link-audit' ),
			502 => __( 'Bad gateway (502)', 'calmora-link-audit' ),
			503 => __( 'Service unavailable (503)', 'calmora-link-audit' ),
		);
		if ( null !== $http_code && isset( $http[ $http_code ] ) ) {
			return $http[ $http_code ];
		}
		if ( null !== $http_code && $http_code > 0 ) {
			/* translators: %d: HTTP status code. */
			return sprintf( __( 'HTTP %d', 'calmora-link-audit' ), $http_code );
		}
		return null === $error_code ? '' : $error_code;
	}

	/**
	 * Why a post was not changed.
	 *
	 * @param string $code Skip or error code.
	 */
	public static function skip( string $code ): string {
		if ( 0 === strpos( $code, 'block:' ) ) {
			/* translators: %s: block name, e.g. core/button. */
			return sprintf( __( 'Part of a %s block — change it in the editor', 'calmora-link-audit' ), substr( $code, 6 ) );
		}
		$labels = array(
			'media'             => __( 'Used as an image or iframe — only “Replace URL” applies', 'calmora-link-audit' ),
			'embed'             => __( 'Embedded URL — only “Replace URL” applies', 'calmora-link-audit' ),
			'changed_meanwhile' => __( 'The content was edited meanwhile — nothing saved, try again', 'calmora-link-audit' ),
			'save_failed'       => __( 'Could not save', 'calmora-link-audit' ),
			'missing'           => __( 'The post or comment no longer exists', 'calmora-link-audit' ),
			'no_final_url'      => __( 'No final URL to use', 'calmora-link-audit' ),
			'invalid_url'       => __( 'The new URL is not valid', 'calmora-link-audit' ),
		);
		return $labels[ $code ] ?? $code;
	}

	/**
	 * Name of a content audit check (tab title).
	 *
	 * @param string $check Check type.
	 */
	public static function audit_check( string $check ): string {
		$labels = array(
			'alt_missing'         => __( 'Images without alt text', 'calmora-link-audit' ),
			'alt_empty'           => __( 'Decorative images (empty alt)', 'calmora-link-audit' ),
			'no_thumbnail'        => __( 'No featured image', 'calmora-link-audit' ),
			'no_meta_description' => __( 'No meta description', 'calmora-link-audit' ),
			'orphan'              => __( 'Orphan posts', 'calmora-link-audit' ),
			'dismissed'           => __( 'Hidden', 'calmora-link-audit' ),
		);
		return $labels[ $check ] ?? $check;
	}

	/**
	 * Short explanation shown above an audit tab.
	 *
	 * @param string $check Check type.
	 */
	public static function audit_help( string $check ): string {
		$help = array(
			'alt_missing'         => __( 'Images in the content with no alt attribute, and images that are the only content of a link but have an empty alt. Screen readers and search engines cannot tell what they show.', 'calmora-link-audit' ),
			'alt_empty'           => __( 'Images with alt="". This is correct for purely decorative images, so these are not counted as problems. Check that none of them carries meaning.', 'calmora-link-audit' ),
			'no_thumbnail'        => __( 'Published posts without a featured image. Pages are not checked.', 'calmora-link-audit' ),
			'no_meta_description' => __( 'Posts with neither their own meta description nor a template for their post type in the SEO plugin.', 'calmora-link-audit' ),
			'orphan'              => __( 'Published posts that no other scanned post links to. Links in menus, widgets, theme templates and page builders are not scanned, so check before acting. The front page, blog page and privacy policy are skipped.', 'calmora-link-audit' ),
			'dismissed'           => __( 'Issues you chose not to see. They come back here as long as they still exist.', 'calmora-link-audit' ),
		);
		return $help[ $check ] ?? '';
	}
}
