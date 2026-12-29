<?php
/**
 * System status: schema health, environment checks, storage protection,
 * uninstall data policy and recent operational errors.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Admin;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Core\Cron;
use SoftTara\LiveChatSupport\Core\Requirements;
use SoftTara\LiveChatSupport\Database\Migrator;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Storage\PrivateStorage;
use SoftTara\LiveChatSupport\Support\Logger;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class StatusPage {

	private const ACTION = 'softtara_slcs_status';
	private const TASKS  = array( 'repair_schema', 'probe_storage', 'data_policy', 'clear_errors' );

	public function register_handlers(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Handles a status-screen form post (admin-post.php).
	 */
	public function handle(): void {
		$task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		if ( ! in_array( $task, self::TASKS, true ) ) {
			wp_die( esc_html__( 'Unknown action.', 'softtara-live-chat' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( self::ACTION . '_' . $task );
		if ( ! current_user_can( Capabilities::SETTINGS_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'softtara-live-chat' ), '', array( 'response' => 403 ) );
		}

		$notice = '';
		switch ( $task ) {
			case 'repair_schema':
				Migrator::repair();
				$result = Migrator::run();
				$notice = ( 'failed' !== $result['status'] && Schema::is_healthy() ) ? 'repaired' : 'repair_failed';
				break;
			case 'probe_storage':
				$notice = 'probed';
				PrivateStorage::probe();
				break;
			case 'data_policy':
				$enable  = ! empty( $_POST['delete_data'] );
				$confirm = ! empty( $_POST['confirm_delete'] );
				if ( $enable && ! $confirm ) {
					$notice = 'confirm_needed';
					break;
				}
				Settings::update( array( 'delete_data_on_uninstall' => $enable ) );
				$notice = $enable ? 'delete_on' : 'delete_off';
				break;
			case 'clear_errors':
				Logger::clear();
				$notice = 'errors_cleared';
				break;
		}

		wp_safe_redirect( add_query_arg( 'stlc_notice', $notice, admin_url( 'admin.php?page=' . Menu::STATUS_SLUG ) ) );
		exit;
	}

	/**
	 * @return array<int,array{label:string,state:string,detail:string}>
	 */
	public function checks(): array {
		global $wpdb;
		$checks = array();

		$checks[] = array(
			'label'  => __( 'PHP version', 'softtara-live-chat' ),
			'state'  => Requirements::php_ok() ? 'pass' : 'fail',
			/* translators: 1: running PHP version, 2: required version */
			'detail' => sprintf( __( 'Running %1$s. Needs %2$s or newer.', 'softtara-live-chat' ), PHP_VERSION, SOFTTARA_SLCS_MIN_PHP ),
		);
		$checks[] = array(
			'label'  => __( 'WordPress version', 'softtara-live-chat' ),
			'state'  => Requirements::wp_ok() ? 'pass' : 'fail',
			/* translators: 1: running WordPress version, 2: required version */
			'detail' => sprintf( __( 'Running %1$s. Needs %2$s or newer.', 'softtara-live-chat' ), get_bloginfo( 'version' ), SOFTTARA_SLCS_MIN_WP ),
		);

		$installed = Migrator::installed_version();
		$checks[]  = array(
			'label'  => __( 'Database schema', 'softtara-live-chat' ),
			'state'  => $installed >= Migrator::SCHEMA_VERSION ? 'pass' : 'fail',
			'detail' => $installed >= Migrator::SCHEMA_VERSION
				/* translators: %d: schema version number */
				? sprintf( __( 'Up to date at version %d.', 'softtara-live-chat' ), $installed )
				/* translators: 1: installed version, 2: expected version */
				: sprintf( __( 'Installed version %1$d, expected %2$d. Use “Repair database tables” below.', 'softtara-live-chat' ), $installed, Migrator::SCHEMA_VERSION ),
		);

		$health   = Schema::health();
		$broken   = array_filter( $health, static fn( $t ) => ! $t['exists'] || $t['missing'] );
		$checks[] = array(
			'label'  => __( 'Database tables', 'softtara-live-chat' ),
			'state'  => $broken ? 'fail' : 'pass',
			'detail' => $broken
				/* translators: 1: number of problem tables, 2: total tables */
				? sprintf( _n( '%1$d of %2$d table is missing or incomplete.', '%1$d of %2$d tables are missing or incomplete.', count( $broken ), 'softtara-live-chat' ), count( $broken ), count( $health ) )
				/* translators: %d: number of tables */
				: sprintf( __( 'All %d tables are present with every expected column.', 'softtara-live-chat' ), count( $health ) ),
		);

		$utf8mb4  = 'utf8mb4' === $wpdb->charset;
		$checks[] = array(
			'label'  => __( 'Database character set', 'softtara-live-chat' ),
			'state'  => $utf8mb4 ? 'pass' : 'warn',
			'detail' => $utf8mb4
				? __( 'utf8mb4, so messages can contain emoji and every script.', 'softtara-live-chat' )
				/* translators: %s: character set name */
				: sprintf( __( 'The database uses %s. Messages with emoji may be rejected; ask your host to convert to utf8mb4.', 'softtara-live-chat' ), $wpdb->charset ),
		);

		$checks[] = $this->storage_check();

		$https    = wp_is_using_https();
		$checks[] = array(
			'label'  => __( 'HTTPS', 'softtara-live-chat' ),
			'state'  => $https ? 'pass' : 'warn',
			'detail' => $https
				? __( 'Visitor session cookies are sent only over encrypted connections.', 'softtara-live-chat' )
				: __( 'The site address is not HTTPS, so visitor cookies cannot be marked Secure. Switch the site to HTTPS before going live.', 'softtara-live-chat' ),
		);

		$next = wp_next_scheduled( Cron::DAILY_HOOK );
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$cron_state  = $next ? 'info' : 'warn';
			$cron_detail = __( 'WP-Cron is turned off on this site. Make sure a server cron job calls wp-cron.php, or expired sessions will not be cleaned up.', 'softtara-live-chat' );
		} else {
			$cron_state  = $next ? 'pass' : 'warn';
			$cron_detail = $next
				/* translators: %s: human time difference, e.g. "3 hours" */
				? sprintf( __( 'Daily clean-up of expired sessions and links runs next in %s.', 'softtara-live-chat' ), human_time_diff( time(), $next ) )
				: __( 'Daily clean-up is not scheduled. Deactivate and reactivate the plugin to schedule it.', 'softtara-live-chat' );
		}
		$checks[] = array(
			'label'  => __( 'Scheduled maintenance', 'softtara-live-chat' ),
			'state'  => $cron_state,
			'detail' => $cron_detail,
		);

		$checks[] = array(
			'label'  => __( 'Persistent object cache', 'softtara-live-chat' ),
			'state'  => 'info',
			'detail' => wp_using_ext_object_cache()
				? __( 'In use. Agent permissions are cached between requests.', 'softtara-live-chat' )
				: __( 'Not in use. The plugin works without one; busy sites benefit from Redis or Memcached.', 'softtara-live-chat' ),
		);

		return $checks;
	}

	/**
	 * @return array{label:string,state:string,detail:string}
	 */
	private function storage_check(): array {
		$label = __( 'Private file storage', 'softtara-live-chat' );
		if ( ! PrivateStorage::is_ready() ) {
			return array(
				'label'  => $label,
				'state'  => 'fail',
				'detail' => __( 'The web server cannot write to the storage folder, so attachments cannot be saved (messages still are). Make the folder and its sub-folders owned by the web server user. This usually happens when WP-CLI or a deploy script ran as a different user.', 'softtara-live-chat' ),
			);
		}
		$probe = PrivateStorage::last_probe();
		if ( ! $probe ) {
			return array(
				'label'  => $label,
				'state'  => 'info',
				'detail' => __( 'The folder is ready. Run the storage check below to confirm files cannot be opened by URL.', 'softtara-live-chat' ),
			);
		}
		/* translators: %s: human time difference */
		$when = sprintf( __( 'Checked %s ago.', 'softtara-live-chat' ), human_time_diff( (int) $probe['checked_at'], time() ) );
		switch ( $probe['result'] ) {
			case 'protected':
				return array(
					'label'  => $label,
					'state'  => 'pass',
					'detail' => __( 'Files cannot be opened by URL. They are served only after a permission check.', 'softtara-live-chat' ) . ' ' . $when,
				);
			case 'exposed':
				return array(
					'label'  => $label,
					'state'  => 'warn',
					'detail' => __( 'Your web server ignores the deny rules (common on Nginx). File names are random and links never point here, but add a deny rule for the folder (see the plugin’s installation notes).', 'softtara-live-chat' ) . ' ' . $when,
				);
			default:
				return array(
					'label'  => $label,
					'state'  => 'info',
					'detail' => __( 'The site could not request its own URL, so exposure could not be tested. This is common on local or firewalled servers.', 'softtara-live-chat' ) . ' ' . $when,
				);
		}
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::SETTINGS_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'softtara-live-chat' ), '', array( 'response' => 403 ) );
		}

		$checks  = $this->checks();
		$fails   = count( array_filter( $checks, static fn( $c ) => 'fail' === $c['state'] ) );
		$warns   = count( array_filter( $checks, static fn( $c ) => 'warn' === $c['state'] ) );
		$overall = $fails ? 'fail' : ( $warns ? 'warn' : 'pass' );
		$health  = Schema::health();
		$errors  = array_reverse( Logger::recent() );

		if ( $fails ) {
			/* translators: %d: number of failed checks */
			$summary = sprintf( _n( '%d check failed. The plugin may not work until it is fixed.', '%d checks failed. The plugin may not work until they are fixed.', $fails, 'softtara-live-chat' ), $fails );
		} elseif ( $warns ) {
			/* translators: %d: number of warnings */
			$summary = sprintf( _n( 'Everything required is working. %d item needs attention before going live.', 'Everything required is working. %d items need attention before going live.', $warns, 'softtara-live-chat' ), $warns );
		} else {
			$summary = __( 'Everything required is working.', 'softtara-live-chat' );
		}
		?>
		<div class="wrap stlc-desk">
			<h1 class="stlc-title"><?php esc_html_e( 'System status', 'softtara-live-chat' ); ?></h1>
			<?php ServicesBanner::render(); ?>
			<p class="stlc-lede">
				<?php
				/* translators: %s: plugin version */
				echo esc_html( sprintf( __( 'Softtara Live Chat, version %s', 'softtara-live-chat' ), SOFTTARA_SLCS_VERSION ) );
				?>
			</p>

			<?php $this->render_notice(); ?>

			<p class="stlc-summary stlc-summary--<?php echo esc_attr( $overall ); ?>" role="status"><?php echo esc_html( $summary ); ?></p>

			<ul class="stlc-ledger" aria-label="<?php esc_attr_e( 'Checks', 'softtara-live-chat' ); ?>">
				<?php foreach ( $checks as $check ) : ?>
					<li class="stlc-ledger__row stlc-state--<?php echo esc_attr( $check['state'] ); ?>">
						<span class="stlc-mark" aria-hidden="true"><?php echo esc_html( self::glyph( $check['state'] ) ); ?></span>
						<span class="stlc-ledger__label"><?php echo esc_html( $check['label'] ); ?></span>
						<span class="stlc-ledger__state"><?php echo esc_html( self::state_label( $check['state'] ) ); ?></span>
						<span class="stlc-ledger__detail"><?php echo esc_html( $check['detail'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>

			<section class="stlc-section" aria-labelledby="stlc-tables-heading">
				<h2 id="stlc-tables-heading" class="stlc-heading"><?php esc_html_e( 'Database tables', 'softtara-live-chat' ); ?></h2>
				<p class="stlc-help"><?php esc_html_e( 'Row counts are estimates from the database engine and can lag slightly behind.', 'softtara-live-chat' ); ?></p>
				<div class="stlc-scroll">
					<table class="stlc-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Table', 'softtara-live-chat' ); ?></th>
								<th scope="col"><?php esc_html_e( 'State', 'softtara-live-chat' ); ?></th>
								<th scope="col" class="stlc-num"><?php esc_html_e( 'Rows', 'softtara-live-chat' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $health as $entry ) : ?>
								<?php $state = ! $entry['exists'] || $entry['missing'] ? 'fail' : 'pass'; ?>
								<tr>
									<td><code><?php echo esc_html( $entry['table'] ); ?></code></td>
									<td class="stlc-state--<?php echo esc_attr( $state ); ?>">
										<span class="stlc-mark stlc-mark--small" aria-hidden="true"><?php echo esc_html( self::glyph( $state ) ); ?></span>
										<?php
										if ( ! $entry['exists'] ) {
											esc_html_e( 'Missing', 'softtara-live-chat' );
										} elseif ( $entry['missing'] ) {
											/* translators: %s: comma-separated column names */
											echo esc_html( sprintf( __( 'Missing columns: %s', 'softtara-live-chat' ), implode( ', ', $entry['missing'] ) ) );
										} else {
											esc_html_e( 'Complete', 'softtara-live-chat' );
										}
										?>
									</td>
									<td class="stlc-num"><?php echo null === $entry['rows'] ? '&ndash;' : esc_html( number_format_i18n( $entry['rows'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>

			<section class="stlc-section stlc-actions" aria-labelledby="stlc-tools-heading">
				<h2 id="stlc-tools-heading" class="stlc-heading"><?php esc_html_e( 'Tools', 'softtara-live-chat' ); ?></h2>
				<div class="stlc-tool">
					<div>
						<h3 class="stlc-subheading"><?php esc_html_e( 'Repair database tables', 'softtara-live-chat' ); ?></h3>
						<p class="stlc-help"><?php esc_html_e( 'Creates missing tables, columns and indexes, then runs any pending upgrades. Existing conversations and tickets are never removed.', 'softtara-live-chat' ); ?></p>
					</div>
					<?php $this->task_form( 'repair_schema', __( 'Repair database tables', 'softtara-live-chat' ) ); ?>
				</div>
				<div class="stlc-tool">
					<div>
						<h3 class="stlc-subheading"><?php esc_html_e( 'Check file storage', 'softtara-live-chat' ); ?></h3>
						<p class="stlc-help"><?php esc_html_e( 'Writes a temporary file to private storage and tries to open it by URL, then deletes it.', 'softtara-live-chat' ); ?></p>
					</div>
					<?php $this->task_form( 'probe_storage', __( 'Run storage check', 'softtara-live-chat' ), 'secondary' ); ?>
				</div>
			</section>

			<section class="stlc-section" aria-labelledby="stlc-data-heading">
				<h2 id="stlc-data-heading" class="stlc-heading"><?php esc_html_e( 'When the plugin is deleted', 'softtara-live-chat' ); ?></h2>
				<?php $deleting = (bool) Settings::get( 'delete_data_on_uninstall' ); ?>
				<p class="stlc-help">
					<?php
					echo esc_html(
						$deleting
							? __( 'Currently: deleting the plugin from the Plugins screen permanently removes all conversations, tickets, contacts, files and settings.', 'softtara-live-chat' )
							: __( 'Currently: all data is kept if the plugin is deleted, so reinstalling restores everything. Deactivating never removes data.', 'softtara-live-chat' )
					);
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="stlc-policy">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<input type="hidden" name="task" value="data_policy">
					<?php wp_nonce_field( self::ACTION . '_data_policy' ); ?>
					<label class="stlc-check">
						<input type="checkbox" name="delete_data" value="1" <?php checked( $deleting ); ?>>
						<span><?php esc_html_e( 'Delete all plugin data when the plugin is deleted', 'softtara-live-chat' ); ?></span>
					</label>
					<label class="stlc-check stlc-check--confirm">
						<input type="checkbox" name="confirm_delete" value="1">
						<span><?php esc_html_e( 'I understand this cannot be undone (required when turning deletion on)', 'softtara-live-chat' ); ?></span>
					</label>
					<?php submit_button( __( 'Save data policy', 'softtara-live-chat' ), 'secondary', 'submit', false ); ?>
				</form>
			</section>

			<section class="stlc-section" aria-labelledby="stlc-errors-heading">
				<h2 id="stlc-errors-heading" class="stlc-heading"><?php esc_html_e( 'Recent errors', 'softtara-live-chat' ); ?></h2>
				<?php if ( ! $errors ) : ?>
					<p class="stlc-empty"><?php esc_html_e( 'No errors recorded. Failures such as undelivered email or a failed upgrade will be listed here, without message contents or personal details.', 'softtara-live-chat' ); ?></p>
				<?php else : ?>
					<ol class="stlc-errors">
						<?php foreach ( $errors as $entry ) : ?>
							<li>
								<time datetime="<?php echo esc_attr( gmdate( 'c', (int) $entry['time'] ) ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) ); ?></time>
								<code><?php echo esc_html( $entry['code'] ); ?></code>
								<?php if ( ! empty( $entry['context'] ) ) : ?>
									<span class="stlc-errors__context"><?php echo esc_html( wp_json_encode( $entry['context'] ) ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ol>
					<?php $this->task_form( 'clear_errors', __( 'Clear error list', 'softtara-live-chat' ), 'secondary' ); ?>
				<?php endif; ?>
			</section>

			<section class="stlc-section" aria-labelledby="stlc-access-heading">
				<h2 id="stlc-access-heading" class="stlc-heading"><?php esc_html_e( 'Your access', 'softtara-live-chat' ); ?></h2>
				<p class="stlc-help">
					<?php
					$agents = AgentDirectory::count();
					/* translators: %d: number of agents */
					echo esc_html( sprintf( _n( '%d person is set up as an agent.', '%d people are set up as agents.', $agents, 'softtara-live-chat' ), $agents ) );
					echo ' ';
					esc_html_e( 'The Agents screen arrives in the next release; until then agents are managed through the REST API.', 'softtara-live-chat' );
					?>
				</p>
				<ul class="stlc-caps">
					<?php foreach ( Capabilities::all() as $cap => $label ) : ?>
						<?php $has = current_user_can( $cap ); ?>
						<li class="stlc-state--<?php echo esc_attr( $has ? 'pass' : 'off' ); ?>">
							<span class="stlc-mark stlc-mark--small" aria-hidden="true"><?php echo esc_html( $has ? '✓' : '–' ); ?></span>
							<span><?php echo esc_html( $label ); ?></span>
							<span class="screen-reader-text"><?php echo esc_html( $has ? __( 'allowed', 'softtara-live-chat' ) : __( 'not allowed', 'softtara-live-chat' ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		</div>
		<?php
	}

	private function task_form( string $task, string $label, string $type = 'primary' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="task" value="<?php echo esc_attr( $task ); ?>">
			<?php wp_nonce_field( self::ACTION . '_' . $task ); ?>
			<?php submit_button( $label, $type, 'submit', false ); ?>
		</form>
		<?php
	}

	private function render_notice(): void {
		$code     = isset( $_GET['stlc_notice'] ) ? sanitize_key( wp_unslash( $_GET['stlc_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$messages = array(
			'repaired'       => array( 'success', __( 'Database tables repaired. All tables are complete.', 'softtara-live-chat' ) ),
			'repair_failed'  => array( 'error', __( 'Some tables could still not be created. Check that the database user may create and alter tables, then try again.', 'softtara-live-chat' ) ),
			'probed'         => array( 'success', __( 'Storage check finished. The result is shown under “Private file storage”.', 'softtara-live-chat' ) ),
			'delete_on'      => array( 'warning', __( 'Data policy saved. All plugin data will be deleted when the plugin is deleted.', 'softtara-live-chat' ) ),
			'delete_off'     => array( 'success', __( 'Data policy saved. Data will be kept if the plugin is deleted.', 'softtara-live-chat' ) ),
			'confirm_needed' => array( 'error', __( 'Nothing changed. Tick “I understand this cannot be undone” to turn on deletion.', 'softtara-live-chat' ) ),
			'errors_cleared' => array( 'success', __( 'Error list cleared.', 'softtara-live-chat' ) ),
		);
		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}
		[ $type, $text ] = $messages[ $code ];
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
	}

	private static function glyph( string $state ): string {
		return array(
			'pass' => '✓',
			'warn' => '!',
			'fail' => '×',
			'info' => 'i',
		)[ $state ] ?? '–';
	}

	private static function state_label( string $state ): string {
		return array(
			'pass' => __( 'Passed', 'softtara-live-chat' ),
			'warn' => __( 'Needs attention', 'softtara-live-chat' ),
			'fail' => __( 'Failed', 'softtara-live-chat' ),
			'info' => __( 'Note', 'softtara-live-chat' ),
		)[ $state ] ?? '';
	}
}
