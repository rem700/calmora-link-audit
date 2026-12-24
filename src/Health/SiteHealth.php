<?php
/**
 * Site Health integration: a background-queue test and a debug section.
 *
 * @package LinkKeeper
 */

namespace LinkKeeper\Health;

use LinkKeeper\Admin\Admin;
use LinkKeeper\Checking\SelfOverload;
use LinkKeeper\Database\Migrator;
use LinkKeeper\Plugin;
use LinkKeeper\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Calmora Link Audit to Tools → Site Health.
 */
final class SiteHealth {

	/**
	 * A queue with work that has not run for this long is reported as stalled.
	 */
	public const STALL_SECONDS = 30 * MINUTE_IN_SECONDS;

	/**
	 * Test id.
	 */
	public const TEST = 'lkeeper_background_queue';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers the filters (Site Health also runs its tests from cron).
	 */
	public function register_hooks(): void {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
		add_filter( 'debug_information', array( $this, 'add_debug_information' ) );
	}

	/**
	 * Adds the background queue test.
	 *
	 * @param mixed $tests Tests by type.
	 * @return array<string, mixed>
	 */
	public function add_tests( $tests ): array {
		$tests                         = is_array( $tests ) ? $tests : array();
		$tests['direct'][ self::TEST ] = array(
			'label' => __( 'Calmora Link Audit background checks', 'calmora-link-audit' ),
			'test'  => array( $this, 'queue_test' ),
		);
		return $tests;
	}

	/**
	 * Is the background queue running?
	 *
	 * @return array<string, mixed>
	 */
	public function queue_test(): array {
		$status = $this->plugin->status_report()->collect();
		$result = array(
			'label'       => __( 'Calmora Link Audit checks links in the background', 'calmora-link-audit' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Performance', 'calmora-link-audit' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'The background queue runs on schedule.', 'calmora-link-audit' ) . '</p>',
			'actions'     => sprintf(
				'<p><a href="%s">%s</a></p>',
				esc_url( Admin::url( Admin::SLUG_STATUS ) ),
				esc_html__( 'Open the Calmora Link Audit status page', 'calmora-link-audit' )
			),
			'test'        => self::TEST,
		);

		$verdict = self::verdict( $status, SelfOverload::until(), Migrator::last_error(), time() );
		if ( 'good' === $verdict ) {
			return $result;
		}

		$result['status'] = 'recommended';
		switch ( $verdict ) {
			case 'migration':
				$result['label']       = __( 'Calmora Link Audit could not update its database tables', 'calmora-link-audit' );
				$result['description'] = '<p>' . esc_html__( 'Scanning is paused until the tables are updated. Your content is safe. Deactivating and activating the plugin retries the update.', 'calmora-link-audit' ) . '</p>';
				break;
			case 'overload':
				$result['label']       = __( 'Calmora Link Audit paused itself because the site was overloaded', 'calmora-link-audit' );
				$result['description'] = '<p>' . esc_html(
					sprintf(
						/* translators: %s: date and time. */
						__( 'While checking links to this site, the server answered with an overload error or timed out. Checks resume automatically at %s. If this happens again, turn on gentle mode in the Calmora Link Audit settings.', 'calmora-link-audit' ),
						Time::format( SelfOverload::until() )
					)
				) . '</p>';
				break;
			case 'paused':
				$result['label']       = __( 'Calmora Link Audit checks are paused', 'calmora-link-audit' );
				$result['description'] = '<p>' . esc_html__( 'Links are not being checked. Resume the checks on the Calmora Link Audit status page.', 'calmora-link-audit' ) . '</p>';
				break;
			default: // Stalled.
				$result['label']       = __( 'Calmora Link Audit background checks are not running', 'calmora-link-audit' );
				$result['description'] = '<p>' . esc_html__( 'There are posts or links waiting to be checked, but the background queue has not run for more than 30 minutes.', 'calmora-link-audit' ) . '</p><p>' . esc_html(
					$status['cron_disabled']
						? __( 'WP-Cron is turned off on this site (DISABLE_WP_CRON). Make sure a server cron job calls wp-cron.php regularly, for example every 5 minutes.', 'calmora-link-audit' )
						: __( 'WordPress runs scheduled tasks when someone visits the site. On a site with few visitors, or when loopback requests fail, ask your host to set up a server cron job for wp-cron.php.', 'calmora-link-audit' )
				) . '</p>';
				break;
		}
		return $result;
	}

	/**
	 * Decides the test result.
	 *
	 * @param array<string, mixed>      $status         Status report figures.
	 * @param int                       $overload_until Self-overload pause end, or 0.
	 * @param array<string, mixed>|null $migration      Last migration error.
	 * @param int                       $now            Current time.
	 * @return string good, migration, overload, paused or stalled.
	 */
	public static function verdict( array $status, int $overload_until, ?array $migration, int $now ): string {
		if ( null !== $migration ) {
			return 'migration';
		}
		if ( $overload_until > 0 ) {
			return 'overload';
		}
		if ( ! empty( $status['paused'] ) ) {
			return 'paused';
		}
		if ( (int) $status['posts_queued'] + (int) $status['links_due'] <= 0 ) {
			return 'good';
		}
		$last = is_array( $status['last_run'] ) ? (int) $status['last_run']['time'] : 0;
		$next = null === $status['next_run'] ? 0 : (int) $status['next_run'];
		// Never run yet: stalled only once the first run is long overdue.
		$since = $last > 0 ? $last : ( $next > 0 ? $next : $now );
		return $now - $since > self::STALL_SECONDS ? 'stalled' : 'good';
	}

	/**
	 * Adds a Calmora Link Audit section to Site Health → Info (and its copy-to-clipboard text).
	 *
	 * @param mixed $info Sections.
	 * @return array<string, mixed>
	 */
	public function add_debug_information( $info ): array {
		$info    = is_array( $info ) ? $info : array();
		$options = $this->plugin->options;
		$status  = $this->plugin->status_report()->collect();
		$yes     = __( 'Yes', 'calmora-link-audit' );
		$no      = __( 'No', 'calmora-link-audit' );
		$never   = __( 'Never', 'calmora-link-audit' );
		$last    = $status['last_run'];
		$links   = (int) array_sum( array_map( 'intval', $status['tabs'] ) );

		$info['calmora-link-audit'] = array(
			'label'  => __( 'Calmora Link Audit', 'calmora-link-audit' ),
			'fields' => array(
				'version'       => array(
					'label' => __( 'Version', 'calmora-link-audit' ),
					'value' => defined( 'LKEEPER_VERSION' ) ? LKEEPER_VERSION : '',
				),
				'db_version'    => array(
					'label' => __( 'Database schema', 'calmora-link-audit' ),
					'value' => Migrator::current_version() . ' / ' . Migrator::target_version(),
				),
				'paused'        => array(
					'label' => __( 'Checks paused', 'calmora-link-audit' ),
					'value' => $status['paused'] ? $yes : $no,
					'debug' => $status['paused'],
				),
				'gentle'        => array(
					'label' => __( 'Gentle mode', 'calmora-link-audit' ),
					'value' => $options->gentle() ? $yes : $no,
					'debug' => $options->gentle(),
				),
				'overload'      => array(
					'label' => __( 'Paused after overload until', 'calmora-link-audit' ),
					'value' => SelfOverload::until() > 0 ? Time::format( SelfOverload::until() ) : $no,
				),
				'cron_disabled' => array(
					'label' => __( 'WP-Cron disabled (DISABLE_WP_CRON)', 'calmora-link-audit' ),
					'value' => $status['cron_disabled'] ? $yes : $no,
					'debug' => $status['cron_disabled'],
				),
				'last_run'      => array(
					'label' => __( 'Last background run', 'calmora-link-audit' ),
					'value' => is_array( $last ) ? sprintf(
						/* translators: 1: date and time, 2: posts indexed, 3: links checked, 4: seconds. */
						__( '%1$s: %2$d posts indexed, %3$d links checked, %4$s s', 'calmora-link-audit' ),
						Time::format( (int) $last['time'] ),
						(int) ( $last['indexed'] ?? 0 ),
						(int) ( $last['checked'] ?? 0 ),
						(string) ( $last['duration'] ?? '' )
					) : $never,
				),
				'next_run'      => array(
					'label' => __( 'Next background run', 'calmora-link-audit' ),
					'value' => null === $status['next_run'] ? $never : Time::format( (int) $status['next_run'] ),
				),
				'links'         => array(
					'label' => __( 'Links', 'calmora-link-audit' ),
					'value' => $links,
				),
				'posts_queued'  => array(
					'label' => __( 'Posts waiting to be scanned', 'calmora-link-audit' ),
					'value' => (int) $status['posts_queued'],
				),
				'links_due'     => array(
					'label' => __( 'Links due for a check', 'calmora-link-audit' ),
					'value' => (int) $status['links_due'] + (int) $status['links_paused_host'],
				),
				'batch'         => array(
					'label' => __( 'Batch size and time budget', 'calmora-link-audit' ),
					'value' => sprintf( '%d / %d / %d s', $options->index_batch_size(), $options->check_batch_size(), $options->time_budget() ),
				),
			),
		);
		return $info;
	}
}
