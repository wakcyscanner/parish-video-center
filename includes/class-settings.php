<?php
/**
 * Settings page under the video post type menu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVC_Settings {

	const PAGE = 'svc-settings';

	/**
	 * Hook suffix returned by add_submenu_page(), used to detect our screen.
	 */
	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_svc_test_connection', array( __CLASS__, 'handle_test_connection' ) );
	}

	/**
	 * URL of the settings page.
	 */
	public static function url() {
		return admin_url( 'edit.php?post_type=' . SVC_Post_Type::POST_TYPE . '&page=' . self::PAGE );
	}

	public static function add_page() {
		self::$hook = add_submenu_page(
			'edit.php?post_type=' . SVC_Post_Type::POST_TYPE,
			__( 'Video Center Settings', 'parish-video-center' ),
			__( 'Settings', 'parish-video-center' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function register() {
		register_setting(
			'svc_settings_group',
			'svc_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = svc_get_settings();

		// A blank token field keeps the stored token (the form never echoes it back).
		if ( ! empty( $input['remove_token'] ) ) {
			$token = '';
		} elseif ( isset( $input['vimeo_token'] ) && '' !== trim( $input['vimeo_token'] ) ) {
			$token = trim( sanitize_text_field( $input['vimeo_token'] ) );
		} else {
			$token = $current['vimeo_token'];
		}

		// Same keep-unless-replaced rule for the Bunny API key.
		if ( ! empty( $input['remove_bunny_api_key'] ) ) {
			$bunny_key = '';
		} elseif ( isset( $input['bunny_api_key'] ) && '' !== trim( $input['bunny_api_key'] ) ) {
			$bunny_key = trim( sanitize_text_field( $input['bunny_api_key'] ) );
		} else {
			$bunny_key = $current['bunny_api_key'];
		}

		$singular = isset( $input['singular'] ) ? sanitize_text_field( $input['singular'] ) : $current['singular'];
		$plural   = isset( $input['plural'] ) ? sanitize_text_field( $input['plural'] ) : $current['plural'];
		if ( '' === trim( $singular ) ) {
			$singular = 'Video';
		}
		if ( '' === trim( $plural ) ) {
			$plural = 'Videos';
		}

		$slug = isset( $input['slug'] ) ? sanitize_title( $input['slug'] ) : $current['slug'];
		if ( '' === $slug ) {
			$slug = 'videos';
		}
		if ( $slug !== $current['slug'] ) {
			update_option( 'svc_flush_rewrite', 1 );
		}

		$frequency = isset( $input['sync_frequency'] ) ? $input['sync_frequency'] : $current['sync_frequency'];
		if ( ! in_array( $frequency, SVC_Sync::FREQUENCIES, true ) ) {
			$frequency = 'hourly';
		}

		return array(
			'vimeo_token'    => $token,
			'showcase_id'    => isset( $input['showcase_id'] ) ? preg_replace( '/\D/', '', $input['showcase_id'] ) : $current['showcase_id'],
			'bunny_library_id' => isset( $input['bunny_library_id'] ) ? preg_replace( '/\D/', '', $input['bunny_library_id'] ) : $current['bunny_library_id'],
			'bunny_api_key'    => $bunny_key,
			'bunny_cdn_host'   => isset( $input['bunny_cdn_host'] ) ? svc_sanitize_hostname( $input['bunny_cdn_host'] ) : $current['bunny_cdn_host'],
			'live_host'        => isset( $input['live_host'] ) ? svc_sanitize_hostname( $input['live_host'] ) : $current['live_host'],
			'singular'       => $singular,
			'plural'         => $plural,
			'slug'           => $slug,
			'publisher'      => isset( $input['publisher'] ) ? sanitize_text_field( $input['publisher'] ) : $current['publisher'],
			'per_page'       => isset( $input['per_page'] ) ? min( 48, max( 1, (int) $input['per_page'] ) ) : $current['per_page'],
			'related_count'  => isset( $input['related_count'] ) ? min( 12, max( 0, (int) $input['related_count'] ) ) : $current['related_count'],
			'sync_frequency' => $frequency,
			'update_channel' => ( isset( $input['update_channel'] ) && 'beta' === $input['update_channel'] ) ? 'beta' : 'stable',
		);
	}

	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen      = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_settings = $screen && self::$hook === $screen->id;

		// Setup nag anywhere in admin until a video provider is configured:
		// Vimeo (token + showcase) or Bunny Stream (library + key).
		$settings    = svc_get_settings();
		$vimeo_ready = svc_get_token() && ( $settings['showcase_id'] || SVC_Topics::synced_topics( 'vimeo' ) );
		if ( ! $vimeo_ready && ! svc_bunny_configured() ) {
			if ( ! $on_settings ) {
				printf(
					'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
					esc_html__( 'Parish Video Center needs a video provider before it can sync: a Vimeo access token and showcase, or a Bunny Stream library ID and API key.', 'parish-video-center' ),
					esc_url( self::url() ),
					esc_html__( 'Open settings', 'parish-video-center' )
				);
			}
		}

		if ( ! $on_settings ) {
			return;
		}

		if ( isset( $_GET['svc-synced'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$flag = sanitize_key( wp_unslash( $_GET['svc-synced'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'ok' === $flag ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Sync completed.', 'parish-video-center' ) . '</p></div>';
			} elseif ( 'locked' === $flag ) {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'A sync is already running — try again in a few minutes.', 'parish-video-center' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Sync failed — see the last sync status below.', 'parish-video-center' ) . '</p></div>';
			}
		}

		if ( isset( $_GET['svc-tested'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$result = get_transient( 'svc_test_result' );
			delete_transient( 'svc_test_result' );
			if ( is_array( $result ) ) {
				$class = 'ok' === $result['status'] ? 'notice-success' : 'notice-error';
				echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $result['message'] ) . '</p></div>';
			}
		}

		$last = get_option( 'svc_last_sync' );
		if ( is_array( $last ) && 'error' === $last['status'] ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Video Center sync error:', 'parish-video-center' ) . '</strong> ' . esc_html( $last['message'] ) . '</p></div>';
		}
	}

	/**
	 * Test the configured providers' credentials without writing anything.
	 */
	public static function handle_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'parish-video-center' ) );
		}
		check_admin_referer( 'svc_test_connection' );

		$parts  = array();
		$status = 'ok';
		$ran    = false;

		// Vimeo: every showcase-backed topic; legacy single-showcase config as
		// fallback. Skipped on a site that only uses Bunny.
		$settings = svc_get_settings();
		$topics   = SVC_Topics::synced_topics( 'vimeo' );
		if ( ! $topics && ( $settings['showcase_id'] || ! svc_bunny_configured() ) ) {
			$topics = array(
				array(
					'term_id'   => 0,
					'source_id' => $settings['showcase_id'],
					'name'      => __( 'Showcase', 'parish-video-center' ),
				),
			);
		}

		foreach ( $topics as $topic ) {
			$ran    = true;
			$result = SVC_Vimeo_API::test_connection( $topic['source_id'] );
			if ( is_wp_error( $result ) ) {
				$status  = 'error';
				$parts[] = sprintf( 'Vimeo — %s: %s', $topic['name'], $result->get_error_message() );
			} else {
				/* translators: 1: topic name, 2: number of videos */
				$parts[] = 'Vimeo — ' . sprintf( __( '%1$s: %2$d videos', 'parish-video-center' ), $topic['name'], $result );
			}
		}

		if ( svc_bunny_configured() || SVC_Topics::synced_topics( 'bunny' ) ) {
			$ran    = true;
			$result = SVC_Bunny_API::test_connection();
			if ( is_wp_error( $result ) ) {
				$status  = 'error';
				$parts[] = 'Bunny — ' . $result->get_error_message();
			} else {
				/* translators: %d: number of videos */
				$parts[] = 'Bunny — ' . sprintf( __( 'library reachable, %d videos', 'parish-video-center' ), $result );
			}
		}

		if ( ! $ran ) {
			$status  = 'error';
			$parts[] = __( 'Nothing to test — no video provider is configured', 'parish-video-center' );
		}

		set_transient(
			'svc_test_result',
			array(
				'status'  => $status,
				'message' => ( 'ok' === $status ? __( 'Connection OK — ', 'parish-video-center' ) : '' ) . implode( '; ', $parts ) . '.',
			),
			5 * MINUTE_IN_SECONDS
		);

		wp_safe_redirect( add_query_arg( 'svc-tested', '1', self::url() ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings       = svc_get_settings();
		$token_constant = defined( 'VIMEO_TOKEN' ) && VIMEO_TOKEN;
		$has_token      = '' !== $settings['vimeo_token'];
		$has_bunny_key  = '' !== $settings['bunny_api_key'];
		$last           = get_option( 'svc_last_sync' );
		$next           = wp_next_scheduled( SVC_Sync::CRON_HOOK );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Video Center Settings', 'parish-video-center' ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( 'svc_settings_group' ); ?>

				<h2><?php esc_html_e( 'Vimeo', 'parish-video-center' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="svc-token"><?php esc_html_e( 'Access Token', 'parish-video-center' ); ?></label></th>
						<td>
							<?php if ( $token_constant ) : ?>
								<p><em><?php esc_html_e( 'Defined as VIMEO_TOKEN in wp-config.php — the constant overrides this field.', 'parish-video-center' ); ?></em></p>
							<?php endif; ?>
							<input type="password" id="svc-token" name="svc_settings[vimeo_token]" value="" class="regular-text" autocomplete="off"
								placeholder="<?php echo $has_token ? esc_attr__( 'Saved — leave blank to keep', 'parish-video-center' ) : ''; ?>">
							<p class="description"><?php esc_html_e( 'Personal access token from developer.vimeo.com/apps with the "public" and "private" scopes. The saved token is never displayed here.', 'parish-video-center' ); ?></p>
							<?php if ( $has_token ) : ?>
								<label>
									<input type="checkbox" name="svc_settings[remove_token]" value="1">
									<?php esc_html_e( 'Remove the saved token', 'parish-video-center' ); ?>
								</label>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Showcases', 'parish-video-center' ); ?></th>
						<td>
							<p class="description">
								<?php esc_html_e( 'Showcases are configured per topic: each topic with a Vimeo Showcase ID syncs automatically and gets its own landing page.', 'parish-video-center' ); ?>
								<a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . SVC_Topics::TAXONOMY . '&post_type=' . SVC_Post_Type::POST_TYPE ) ); ?>"><?php esc_html_e( 'Manage Topics', 'parish-video-center' ); ?></a>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Bunny Stream', 'parish-video-center' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="svc-bunny-library"><?php esc_html_e( 'Library ID', 'parish-video-center' ); ?></label></th>
						<td>
							<?php if ( defined( 'BUNNY_STREAM_LIBRARY_ID' ) && BUNNY_STREAM_LIBRARY_ID ) : ?>
								<p><em><?php esc_html_e( 'Defined as BUNNY_STREAM_LIBRARY_ID in wp-config.php — the constant overrides this field.', 'parish-video-center' ); ?></em></p>
							<?php endif; ?>
							<input type="text" id="svc-bunny-library" name="svc_settings[bunny_library_id]" value="<?php echo esc_attr( $settings['bunny_library_id'] ); ?>" class="regular-text" inputmode="numeric">
							<p class="description"><?php esc_html_e( 'The Video Library ID shown on the library\'s API page in the Bunny dashboard (Stream → your library → API).', 'parish-video-center' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svc-bunny-key"><?php esc_html_e( 'API Key', 'parish-video-center' ); ?></label></th>
						<td>
							<?php if ( defined( 'BUNNY_STREAM_API_KEY' ) && BUNNY_STREAM_API_KEY ) : ?>
								<p><em><?php esc_html_e( 'Defined as BUNNY_STREAM_API_KEY in wp-config.php — the constant overrides this field.', 'parish-video-center' ); ?></em></p>
							<?php endif; ?>
							<input type="password" id="svc-bunny-key" name="svc_settings[bunny_api_key]" value="" class="regular-text" autocomplete="off"
								placeholder="<?php echo $has_bunny_key ? esc_attr__( 'Saved — leave blank to keep', 'parish-video-center' ) : ''; ?>">
							<p class="description"><?php esc_html_e( 'The library\'s own API key from the same page — not the account-wide key. The saved key is never displayed here.', 'parish-video-center' ); ?></p>
							<?php if ( $has_bunny_key ) : ?>
								<label>
									<input type="checkbox" name="svc_settings[remove_bunny_api_key]" value="1">
									<?php esc_html_e( 'Remove the saved key', 'parish-video-center' ); ?>
								</label>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svc-bunny-host"><?php esc_html_e( 'CDN Hostname', 'parish-video-center' ); ?></label></th>
						<td>
							<?php if ( defined( 'BUNNY_STREAM_CDN_HOST' ) && BUNNY_STREAM_CDN_HOST ) : ?>
								<p><em><?php esc_html_e( 'Defined as BUNNY_STREAM_CDN_HOST in wp-config.php — the constant overrides this field.', 'parish-video-center' ); ?></em></p>
							<?php endif; ?>
							<input type="text" id="svc-bunny-host" name="svc_settings[bunny_cdn_host]" value="<?php echo esc_attr( $settings['bunny_cdn_host'] ); ?>" class="regular-text" placeholder="vz-xxxxxxxx-xxx.b-cdn.net">
							<p class="description"><?php esc_html_e( 'The library\'s pull zone hostname, also on the API page. Used for thumbnails and for the direct .mp4 link in structured data (which also needs "MP4 fallback" enabled in the library\'s encoding settings).', 'parish-video-center' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Collections', 'parish-video-center' ); ?></th>
						<td>
							<p class="description">
								<?php esc_html_e( 'Collections are linked per topic: every video in a linked collection gets its own post and appears on that topic\'s landing page.', 'parish-video-center' ); ?>
								<a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . SVC_Topics::TAXONOMY . '&post_type=' . SVC_Post_Type::POST_TYPE ) ); ?>"><?php esc_html_e( 'Manage Topics', 'parish-video-center' ); ?></a>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Live streaming', 'parish-video-center' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="svc-live-host"><?php esc_html_e( 'Streaming system address', 'parish-video-center' ); ?></label></th>
						<td>
							<input type="text" id="svc-live-host" name="svc_settings[live_host]" value="<?php echo esc_attr( $settings['live_host'] ); ?>" class="regular-text" placeholder="stream.yourparish.org">
							<p class="description"><?php esc_html_e( 'Where the "Parish Live" block and the [parish_live] shortcode look to see what is on. Leave empty if you don\'t stream live this way.', 'parish-video-center' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Display', 'parish-video-center' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="svc-singular"><?php esc_html_e( 'Video Name (singular)', 'parish-video-center' ); ?></label></th>
						<td>
							<input type="text" id="svc-singular" name="svc_settings[singular]" value="<?php echo esc_attr( $settings['singular'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'What one of these videos is called, e.g. Homily, Sermon, Message.', 'parish-video-center' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svc-plural"><?php esc_html_e( 'Video Name (plural)', 'parish-video-center' ); ?></label></th>
						<td><input type="text" id="svc-plural" name="svc_settings[plural]" value="<?php echo esc_attr( $settings['plural'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'URLs', 'parish-video-center' ); ?></th>
						<td>
							<p class="description">
								<?php
								printf(
									/* translators: 1: single video URL pattern, 2: topic URL pattern */
									esc_html__( 'Single videos live at %1$s; each topic\'s landing page lives at %2$s.', 'parish-video-center' ),
									'<code>' . esc_html( home_url( '/video/…/' ) ) . '</code>',
									'<code>' . esc_html( home_url( '/<topic-slug>/' ) ) . '</code>'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svc-publisher"><?php esc_html_e( 'Publisher Name', 'parish-video-center' ); ?></label></th>
						<td>
							<input type="text" id="svc-publisher" name="svc_settings[publisher]" value="<?php echo esc_attr( $settings['publisher'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'Used in VideoObject structured data.', 'parish-video-center' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svc-per-page"><?php esc_html_e( 'Videos Per Page', 'parish-video-center' ); ?></label></th>
						<td><input type="number" id="svc-per-page" name="svc_settings[per_page]" value="<?php echo esc_attr( $settings['per_page'] ); ?>" min="1" max="48" class="small-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="svc-related-count"><?php esc_html_e( 'Related Videos', 'parish-video-center' ); ?></label></th>
						<td>
							<input type="number" id="svc-related-count" name="svc_settings[related_count]" value="<?php echo esc_attr( $settings['related_count'] ); ?>" min="0" max="12" class="small-text">
							<p class="description"><?php esc_html_e( 'How many other videos to show at the bottom of a single video page. Set to 0 to hide the module — worth testing if Search Console keeps ruling the video "not the main content" of its page.', 'parish-video-center' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="svc-frequency"><?php esc_html_e( 'Sync Frequency', 'parish-video-center' ); ?></label></th>
						<td>
							<select id="svc-frequency" name="svc_settings[sync_frequency]">
								<option value="hourly" <?php selected( $settings['sync_frequency'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'parish-video-center' ); ?></option>
								<option value="twicedaily" <?php selected( $settings['sync_frequency'], 'twicedaily' ); ?>><?php esc_html_e( 'Twice Daily', 'parish-video-center' ); ?></option>
								<option value="daily" <?php selected( $settings['sync_frequency'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'parish-video-center' ); ?></option>
								<option value="weekly" <?php selected( $settings['sync_frequency'], 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'parish-video-center' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Updates', 'parish-video-center' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Update Channel', 'parish-video-center' ); ?></th>
						<td>
							<?php if ( defined( 'SVC_UPDATE_CHANNEL' ) && SVC_UPDATE_CHANNEL ) : ?>
								<p><em>
									<?php
									printf(
										/* translators: %s: the channel forced by the constant */
										esc_html__( 'Forced to "%s" by SVC_UPDATE_CHANNEL in wp-config.php — the constant overrides this checkbox.', 'parish-video-center' ),
										esc_html( SVC_Updates::channel() )
									);
									?>
								</em></p>
							<?php endif; ?>
							<label>
								<input type="checkbox" name="svc_settings[update_channel]" value="beta" <?php checked( 'beta', $settings['update_channel'] ); ?>>
								<?php esc_html_e( 'Receive beta (pre-release) updates', 'parish-video-center' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'For staging sites: offers pre-release versions from the beta channel as plugin updates. Leave unchecked on production — it then only ever sees stable releases.', 'parish-video-center' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Sync', 'parish-video-center' ); ?></h2>
			<?php if ( is_array( $last ) ) : ?>
				<p>
					<strong><?php esc_html_e( 'Last sync:', 'parish-video-center' ); ?></strong>
					<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last['time'] + (int) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ); ?>
					— <?php echo esc_html( $last['message'] ); ?>
				</p>
			<?php else : ?>
				<p><?php esc_html_e( 'No sync has run yet.', 'parish-video-center' ); ?></p>
			<?php endif; ?>
			<?php if ( $next ) : ?>
				<p>
					<strong><?php esc_html_e( 'Next scheduled sync:', 'parish-video-center' ); ?></strong>
					<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next + (int) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ); ?>
				</p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:0.5em;">
				<input type="hidden" name="action" value="svc_test_connection">
				<?php wp_nonce_field( 'svc_test_connection' ); ?>
				<?php submit_button( __( 'Test Connection', 'parish-video-center' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
				<input type="hidden" name="action" value="svc_sync_now">
				<?php wp_nonce_field( 'svc_sync_now' ); ?>
				<?php submit_button( __( 'Sync Now', 'parish-video-center' ), 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
