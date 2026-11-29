<?php
/**
 * One-shot admin notice storage.
 *
 * @package Shipping_Migrator_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SMFW_Notices
 *
 * The import finishes with a log to show on the plugin screen, but it ends
 * in a redirect back to that screen, so the screen is rendered by the next
 * request.
 *
 * A short-lived transient carries the message across that boundary, one per
 * user, so two people working in the same store never see, or overwrite,
 * each other's log. It is deliberately one-shot: read once, then deleted, so
 * a refresh does not redisplay a stale import log.
 */
class SMFW_Notices {

	/**
	 * Transient key prefix; the user ID completes it.
	 *
	 * @var string
	 */
	const TRANSIENT_PREFIX = 'smfw_admin_notice_';

	/**
	 * How long a queued notice survives if never displayed, in seconds.
	 *
	 * Sixty seconds is enough to cover the redirect that follows a POST.
	 * Anything longer risks showing a message from a previous session.
	 *
	 * @var int
	 */
	const TTL = 60;

	/**
	 * Queue a notice for display on the next admin page load.
	 *
	 * @param string $message Notice body. May contain limited HTML; it is run
	 *                        through wp_kses_post() at render time.
	 * @param string $type    One of: success, error, warning, info. Maps onto
	 *                        the core `notice-{type}` CSS classes.
	 * @return void
	 */
	public static function add( $message, $type = 'success' ) {
		set_transient(
			self::transient_key(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			self::TTL
		);
	}

	/**
	 * Retrieve and consume the pending notice.
	 *
	 * @return array|false Array with 'message' and 'type' keys, or false when
	 *                     no notice is queued.
	 */
	public static function pull() {
		$notice = get_transient( self::transient_key() );

		if ( $notice ) {
			// Consume immediately so a page refresh does not repeat it.
			delete_transient( self::transient_key() );
		}

		return $notice;
	}

	/**
	 * The current user's transient key.
	 *
	 * @return string
	 */
	private static function transient_key() {
		return self::TRANSIENT_PREFIX . get_current_user_id();
	}
}
