<?php
/**
 * Admin menu, assets and shared helpers.
 *
 * @package LinkKeeper
 */

namespace LinkKeeper\Admin;

use LinkKeeper\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin screens. Nothing is shown outside the plugin's own pages.
 */
final class Admin {

	public const SLUG          = 'calmora-link-audit';
	public const SLUG_STATUS   = 'calmora-link-audit-status';
	public const SLUG_SETTINGS = 'calmora-link-audit-settings';
	public const SLUG_AUDIT    = 'calmora-link-audit-content';

	public const ACTION_CONSENT = 'lkeeper_consent';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Report page.
	 *
	 * @var ReportPage
	 */
	private ReportPage $report;

	/**
	 * Status page.
	 *
	 * @var StatusPage
	 */
	private StatusPage $status;

	/**
	 * Settings page.
	 *
	 * @var SettingsPage
	 */
	private SettingsPage $settings;

	/**
	 * Audit page.
	 *
	 * @var AuditPage
	 */
	private AuditPage $audit;

	/**
	 * Page hook suffixes.
	 *
	 * @var string[]
	 */
	private array $hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin   = $plugin;
		$this->report   = new ReportPage( $plugin );
		$this->status   = new StatusPage( $plugin );
		$this->settings = new SettingsPage( $plugin );
		$this->audit    = new AuditPage( $plugin );
	}

	/**
	 * Capability needed for every screen and action.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability required to use Calmora Link Audit.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'lkeeper_capability', 'manage_options' );
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_init', array( $this->settings, 'register' ) );
		add_action( 'admin_post_' . ReportPage::ACTION_LINK, array( $this->report, 'handle_link_action' ) );
		add_action( 'admin_post_' . ReportPage::ACTION_APPLY, array( $this->report, 'handle_apply' ) );
		add_action( 'admin_post_' . StatusPage::ACTION, array( $this->status, 'handle_action' ) );
		add_action( 'admin_post_' . AuditPage::ACTION, array( $this->audit, 'handle_action' ) );
		add_action( 'admin_post_' . ReportPage::ACTION_WAYBACK, array( $this->report, 'handle_wayback' ) );
		add_action( 'admin_post_' . CsvExport::ACTION, array( new CsvExport( $this->plugin ), 'handle' ) );
		add_action( 'admin_post_' . self::ACTION_CONSENT, array( $this, 'handle_consent' ) );
		add_action( 'admin_notices', array( $this, 'consent_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LKEEPER_FILE ), array( $this, 'action_links' ) );
		add_filter( 'set_screen_option_lkeeper_per_page', array( self::class, 'save_per_page' ), 10, 3 );
	}

	/**
	 * On the plugin's own pages, until the site owner allows it: explains that
	 * external links are not checked yet and what allowing it means.
	 */
	public function consent_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! in_array( $screen->id, $this->hooks, true ) ) {
			return;
		}
		if ( $this->plugin->options->external_checks() || ! current_user_can( self::capability() ) ) {
			return;
		}
		echo '<div class="notice notice-info lkeeper-consent"><p><strong>' . esc_html__( 'External links are not checked yet.', 'calmora-link-audit' ) . '</strong> ';
		echo esc_html__( 'Internal links and the content audit work on your server alone. To check links to other websites, your server has to request each linked URL, so those websites see your server\'s IP address and the plugin\'s user agent. Nothing is sent anywhere else.', 'calmora-link-audit' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_CONSENT ) . '" />';
		wp_nonce_field( self::ACTION_CONSENT );
		submit_button( __( 'Allow external link checks', 'calmora-link-audit' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( self::url( self::SLUG_SETTINGS ) ) . '">' . esc_html__( 'Settings', 'calmora-link-audit' ) . '</a>';
		echo '</p></form></div>';
	}

	/**
	 * "Allow external link checks" button.
	 */
	public function handle_consent(): void {
		self::verify( self::ACTION_CONSENT );
		$this->plugin->options->update( array( 'external_checks' => true ) );
		$back = wp_get_referer();
		$back = false === $back ? self::url() : $back;
		wp_safe_redirect( add_query_arg( 'lkeeper_msg', 'consent', remove_query_arg( array( 'lkeeper_msg', 'lkeeper_n', 'lkeeper_m' ), $back ) ) );
		exit;
	}

	/**
	 * Saves the "rows per page" screen option.
	 *
	 * @param mixed  $status Default false.
	 * @param string $option Option name.
	 * @param mixed  $value  Submitted value.
	 * @return int
	 */
	public static function save_per_page( $status, $option, $value ): int {
		return min( 200, max( 1, (int) $value ) );
	}

	/**
	 * Menu entries.
	 */
	public function menu(): void {
		$cap = self::capability();

		$problems = $this->plugin->links()->count_by_status();
		$count    = (int) ( $problems['broken'] ?? 0 );
		$bubble   = $count > 0 ? ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . number_format_i18n( $count ) . '</span></span>' : '';

		$this->hooks[] = (string) add_menu_page(
			__( 'Calmora Link Audit', 'calmora-link-audit' ),
			__( 'Link Audit', 'calmora-link-audit' ) . $bubble,
			$cap,
			self::SLUG,
			array( $this->report, 'render' ),
			'dashicons-admin-links',
			81
		);
		$report_hook   = (string) add_submenu_page( self::SLUG, __( 'Link report', 'calmora-link-audit' ), __( 'Link report', 'calmora-link-audit' ), $cap, self::SLUG, array( $this->report, 'render' ) );
		$this->hooks[] = $report_hook;
		$audit_hook    = (string) add_submenu_page( self::SLUG, __( 'Content audit', 'calmora-link-audit' ), __( 'Content audit', 'calmora-link-audit' ), $cap, self::SLUG_AUDIT, array( $this->audit, 'render' ) );
		$this->hooks[] = $audit_hook;
		$this->hooks[] = (string) add_submenu_page( self::SLUG, __( 'Scan status', 'calmora-link-audit' ), __( 'Status', 'calmora-link-audit' ), $cap, self::SLUG_STATUS, array( $this->status, 'render' ) );
		$this->hooks[] = (string) add_submenu_page( self::SLUG, __( 'Calmora Link Audit settings', 'calmora-link-audit' ), __( 'Settings', 'calmora-link-audit' ), $cap, self::SLUG_SETTINGS, array( $this->settings, 'render' ) );

		add_action( 'load-' . $report_hook, array( $this->report, 'load' ) );
		add_action( 'load-' . $audit_hook, array( $this->audit, 'load' ) );
	}

	/**
	 * Styles on the plugin's own pages only.
	 *
	 * @param string $hook Current page hook.
	 */
	public function assets( $hook ): void {
		if ( ! in_array( (string) $hook, $this->hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'calmora-link-audit-admin', plugins_url( 'assets/admin.css', LKEEPER_FILE ), array(), LKEEPER_VERSION );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ): array {
		$links   = (array) $links;
		$links[] = '<a href="' . esc_url( self::url( self::SLUG_SETTINGS ) ) . '">' . esc_html__( 'Settings', 'calmora-link-audit' ) . '</a>';
		return $links;
	}

	/**
	 * URL of a plugin page.
	 *
	 * @param string               $page Page slug.
	 * @param array<string, mixed> $args Query args.
	 */
	public static function url( string $page = self::SLUG, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Stops unless the current user may use the plugin and the nonce is valid.
	 *
	 * @param string $nonce_action Nonce action.
	 */
	public static function verify( string $nonce_action ): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'calmora-link-audit' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	/**
	 * Prints a notice passed through the lkeeper_msg query arg.
	 */
	public static function print_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$msg = isset( $_GET['lkeeper_msg'] ) ? sanitize_key( wp_unslash( $_GET['lkeeper_msg'] ) ) : '';
		$n   = isset( $_GET['lkeeper_n'] ) ? absint( $_GET['lkeeper_n'] ) : 0;
		$m   = isset( $_GET['lkeeper_m'] ) ? absint( $_GET['lkeeper_m'] ) : 0;
		// phpcs:enable
		if ( '' === $msg ) {
			return;
		}

		$type = 'success';
		switch ( $msg ) {
			case 'recheck':
				/* translators: %d: number of links. */
				$text = sprintf( _n( '%d link checked.', '%d links checked.', $n, 'calmora-link-audit' ), $n );
				if ( $m > 0 ) {
					/* translators: %d: number of links. */
					$text .= ' ' . sprintf( _n( '%d more will be checked in the background.', '%d more will be checked in the background.', $m, 'calmora-link-audit' ), $m );
				}
				break;
			case 'ignore':
				/* translators: %d: number of links. */
				$text = sprintf( _n( '%d link ignored.', '%d links ignored.', $n, 'calmora-link-audit' ), $n );
				break;
			case 'unignore':
				/* translators: %d: number of links. */
				$text = sprintf( _n( '%d link returned to checking.', '%d links returned to checking.', $n, 'calmora-link-audit' ), $n );
				break;
			case 'fixed':
				/* translators: %d: number of posts. */
				$text = sprintf( _n( '%d post updated. A revision was saved.', '%d posts updated. Revisions were saved.', $n, 'calmora-link-audit' ), $n );
				if ( $m > 0 ) {
					$type = 'warning';
					/* translators: %d: number of posts. */
					$text .= ' ' . sprintf( _n( '%d post was not changed.', '%d posts were not changed.', $m, 'calmora-link-audit' ), $m );
				}
				break;
			case 'nothing':
				$type = 'warning';
				$text = __( 'Nothing selected.', 'calmora-link-audit' );
				break;
			case 'consent':
				$text = __( 'External link checks are on. They start with the next background run.', 'calmora-link-audit' );
				break;
			case 'ran':
				/* translators: 1: number of posts indexed, 2: number of links checked. */
				$text = sprintf( __( 'Run finished: %1$d posts indexed, %2$d links checked.', 'calmora-link-audit' ), $n, $m );
				break;
			case 'overloaded':
				$type = 'warning';
				$text = __( 'Your site seems overloaded, so scanning waits for a while. See the note below.', 'calmora-link-audit' );
				break;
			case 'busy':
				$type = 'warning';
				$text = __( 'A background run is in progress or scanning is paused. Try again in a minute.', 'calmora-link-audit' );
				break;
			case 'rescan':
				/* translators: %d: number of posts. */
				$text = sprintf( _n( '%d post queued for a full rescan.', '%d posts queued for a full rescan.', $n, 'calmora-link-audit' ), $n );
				break;
			case 'recheck_all':
				/* translators: %d: number of links. */
				$text = sprintf( _n( '%d link queued for checking.', '%d links queued for checking.', $n, 'calmora-link-audit' ), $n );
				break;
			case 'paused':
				$text = __( 'Scanning paused.', 'calmora-link-audit' );
				break;
			case 'resumed':
				$text = __( 'Scanning resumed.', 'calmora-link-audit' );
				break;
			case 'dismissed':
				/* translators: %d: number of issues. */
				$text = sprintf( _n( '%d issue hidden.', '%d issues hidden.', $n, 'calmora-link-audit' ), $n );
				break;
			case 'restored':
				/* translators: %d: number of issues. */
				$text = sprintf( _n( '%d issue shown again.', '%d issues shown again.', $n, 'calmora-link-audit' ), $n );
				break;
			case 'wayback':
				$text = __( 'A saved copy was found in the Web Archive. Check it, then apply the replacement below.', 'calmora-link-audit' );
				break;
			case 'wayback_none':
				$type = 'warning';
				$text = __( 'The Web Archive has no saved copy of this URL.', 'calmora-link-audit' );
				break;
			case 'wayback_error':
				$type = 'error';
				$text = __( 'The Web Archive could not be reached. Try again later.', 'calmora-link-audit' );
				break;
			case 'digest':
				$type = $n ? 'success' : 'error';
				$text = $n ? __( 'Summary email sent.', 'calmora-link-audit' ) : __( 'The summary email could not be sent. Check that this site can send email.', 'calmora-link-audit' );
				break;
			default:
				return;
		}

		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
	}
}
