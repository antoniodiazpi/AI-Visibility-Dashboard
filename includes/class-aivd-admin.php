<?php
/**
 * Settings screen and form handlers.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings → AI Visibility screen.
 */
class AIVD_Admin {

	const PAGE = 'ai-visibility-dashboard';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_aivd_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_aivd_save_general', array( __CLASS__, 'handle_save_general' ) );
		add_action( 'admin_post_aivd_save_integrations', array( __CLASS__, 'handle_save_integrations' ) );
		add_action( 'admin_post_aivd_refresh', array( __CLASS__, 'handle_refresh' ) );
	}

	/**
	 * Registers the screen.
	 */
	public static function menu() {
		add_options_page(
			__( 'AI Visibility', 'trailseo-ai-visibility' ),
			__( 'AI Visibility', 'trailseo-ai-visibility' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Loads the stylesheet on the dashboard and on the settings screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'index.php' !== $hook && 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'aivd-admin', AIVD_URL . 'assets/admin.css', array(), AIVD_VERSION );
	}

	/**
	 * Human names for the AI engines.
	 *
	 * @return array
	 */
	public static function engine_labels() {
		return array(
			'chatgpt'            => 'ChatGPT',
			'claude'             => 'Claude',
			'perplexity'         => 'Perplexity',
			'google_ai_overview' => __( 'Google AI Overviews', 'trailseo-ai-visibility' ),
			'google_ai_mode'     => __( 'Google AI Mode', 'trailseo-ai-visibility' ),
		);
	}

	/**
	 * Saves the form, then checks the key against the API.
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'trailseo-ai-visibility' ), 403 );
		}
		check_admin_referer( 'aivd_save' );

		$changes     = array();
		$invalid_key = false;

		if ( 'option' === AIVD_Settings::key_source() || '' === AIVD_Settings::key_source() ) {
			if ( ! empty( $_POST['aivd_remove_key'] ) ) {
				$changes['api_key']         = '';
				$changes['organization_id'] = '';
				$changes['project_id']      = '';
			} else {
				$key = isset( $_POST['aivd_api_key'] ) ? self::sanitize_key_input( sanitize_text_field( wp_unslash( $_POST['aivd_api_key'] ) ) ) : '';
				if ( false === $key ) {
					$invalid_key = true;
				} elseif ( '' !== $key ) {
					$changes['api_key'] = $key;
				}
			}
		} else {
			// The key now comes from wp-config.php or the environment: drop any copy left in the database.
			$changes['api_key'] = '';
		}

		if ( isset( $_POST['aivd_project'] ) ) {
			$project = sanitize_text_field( wp_unslash( $_POST['aivd_project'] ) );
			$parts   = explode( '|', $project );
			if ( 2 === count( $parts ) && self::is_uuid( $parts[0] ) && self::is_uuid( $parts[1] ) ) {
				$changes['organization_id'] = $parts[0];
				$changes['project_id']      = $parts[1];
			} elseif ( '' === $project ) {
				$changes['organization_id'] = '';
				$changes['project_id']      = '';
			}
		}

		if ( isset( $_POST['aivd_range'] ) ) {
			$changes['range'] = AIVD_Settings::range( absint( $_POST['aivd_range'] ) );
		}

		$engines = isset( $_POST['aivd_engines'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['aivd_engines'] ) ) : array();
		$engines = array_values( array_intersect( AIVD_Settings::AI_ENGINES, $engines ) );
		// Every engine ticked is stored as "all", so engines added later are included too.
		$changes['engines'] = count( $engines ) === count( AIVD_Settings::AI_ENGINES ) ? array() : $engines;

		// Now in the General section; still accepted here from a form left open during the update.
		if ( isset( $_POST['aivd_audience'] ) ) {
			$changes['audience'] = 'editors' === sanitize_key( wp_unslash( $_POST['aivd_audience'] ) ) ? 'editors' : 'administrators';
		}

		AIVD_Settings::update( $changes );
		AIVD_Settings::flush_cache();

		if ( $invalid_key ) {
			self::notice( 'error', __( 'That does not look like a Mencoro API key, so it was not saved. Copy it again from Mencoro: it starts with mencoro_sk_ and has no spaces.', 'trailseo-ai-visibility' ) );
		} elseif ( '' === AIVD_Settings::api_key() ) {
			self::notice( 'success', __( 'Settings saved.', 'trailseo-ai-visibility' ) );
		} else {
			$me = ( new AIVD_API() )->me();
			if ( is_wp_error( $me ) ) {
				self::notice( 'error', $me->get_error_message() );
			} elseif ( ! AIVD_Settings::is_configured() ) {
				self::notice( 'success', __( 'Key saved and working. Now choose the project to show.', 'trailseo-ai-visibility' ) );
			} else {
				self::notice( 'success', __( 'Settings saved. The widget is ready on your Dashboard.', 'trailseo-ai-visibility' ) );
			}
		}

		wp_safe_redirect( AIVD_Settings::page_url( 'mencoro' ) );
		exit;
	}

	/**
	 * Saves the General section. Never touches Mencoro nor contacts it.
	 */
	public static function handle_save_general() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'trailseo-ai-visibility' ), 403 );
		}
		check_admin_referer( 'aivd_save_general' );

		$audience = isset( $_POST['aivd_audience'] ) ? sanitize_key( wp_unslash( $_POST['aivd_audience'] ) ) : '';
		AIVD_Settings::update( array( 'audience' => 'editors' === $audience ? 'editors' : 'administrators' ) );

		$types = isset( $_POST['aivd_post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['aivd_post_types'] ) ) : array();
		update_option(
			AIVD_Radar::LOCAL_OPTION,
			array(
				'post_types' => array_values( array_intersect( array_keys( AIVD_Radar::available_post_types() ), $types ) ),
				'column'     => ! empty( $_POST['aivd_column'] ),
			),
			false
		);

		self::notice( 'success', __( 'Settings saved.', 'trailseo-ai-visibility' ) );
		wp_safe_redirect( AIVD_Settings::page_url( 'general' ) );
		exit;
	}

	/**
	 * Saves the Integrations section. Never touches Mencoro nor contacts anyone.
	 */
	public static function handle_save_integrations() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'trailseo-ai-visibility' ), 403 );
		}
		check_admin_referer( 'aivd_save_integrations' );
		AIVD_Integrations::save( isset( $_POST['aivd_enabled'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['aivd_enabled'] ) ) : array() );
		self::notice( 'success', __( 'Settings saved.', 'trailseo-ai-visibility' ) );
		wp_safe_redirect( AIVD_Settings::page_url( 'integrations' ) );
		exit;
	}

	/**
	 * Updates the data from the widget's "Refresh" link.
	 *
	 * One person waiting for one update is fine; several people clicking at
	 * once, or someone clicking repeatedly, still makes at most one update.
	 */
	public static function handle_refresh() {
		if ( ! current_user_can( AIVD_Settings::widget_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'trailseo-ai-visibility' ), 403 );
		}
		check_admin_referer( 'aivd_refresh' );

		$range = isset( $_GET['aivd_range'] ) ? AIVD_Settings::range( absint( $_GET['aivd_range'] ) ) : AIVD_Settings::range();

		if ( AIVD_Settings::is_configured() ) {
			$result   = AIVD_Data::refresh_now( $range );
			$messages = array(
				'running'      => __( 'An update was already running. The figures below are the latest available.', 'trailseo-ai-visibility' ),
				'too_soon'     => __( 'The data was updated less than a minute ago. Try again in a moment.', 'trailseo-ai-visibility' ),
				'rate_limited' => __( 'Mencoro asked to wait before the next update. The widget will update on its own as soon as it can.', 'trailseo-ai-visibility' ),
			);
			if ( isset( $messages[ $result ] ) ) {
				set_transient( 'aivd_widget_notice_' . get_current_user_id(), $messages[ $result ], MINUTE_IN_SECONDS );
			}
		}

		wp_safe_redirect( add_query_arg( 'aivd_range', $range, admin_url( 'index.php' ) ) . '#aivd_widget' );
		exit;
	}

	/**
	 * Validates a pasted API key.
	 *
	 * @param string $value Sanitized input.
	 * @return string|false The key, '' when nothing was typed, false when it cannot be a key.
	 */
	private static function sanitize_key_input( $value ) {
		// Keys are opaque tokens: strip the spaces a copy and paste can add, keep the rest as typed.
		$value = (string) preg_replace( '/\s+/', '', $value );
		if ( '' === $value ) {
			return '';
		}
		// Printable ASCII only, so the key can never break the Authorization header.
		if ( strlen( $value ) < 8 || strlen( $value ) > 255 || ! preg_match( '/^[\x21-\x7E]+$/', $value ) ) {
			return false;
		}
		return $value;
	}

	/**
	 * Whether a string looks like a UUID.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_uuid( $value ) {
		return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value );
	}

	/**
	 * Stores a one-time notice for the current user.
	 *
	 * @param string $type    'success' or 'error'.
	 * @param string $message Message.
	 */
	private static function notice( $type, $message ) {
		set_transient(
			'aivd_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Projects the key can read, cached for a few minutes per key.
	 *
	 * @return array|WP_Error
	 */
	private static function projects() {
		$cache_key = 'aivd_projects_' . md5( AIVD_Settings::cache_version() . '|' . AIVD_Settings::api_key() );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$projects = ( new AIVD_API() )->all_projects();
		if ( ! is_wp_error( $projects ) ) {
			set_transient( $cache_key, $projects, 10 * MINUTE_IN_SECONDS );
		}
		return $projects;
	}

	/**
	 * Renders the screen: one section at a time, each with its own form.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$sections = array(
			'general'      => __( 'General', 'trailseo-ai-visibility' ),
			'mencoro'      => 'Mencoro',
			'integrations' => __( 'Integrations', 'trailseo-ai-visibility' ),
		);
		$section  = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chooses what to show.
		if ( ! isset( $sections[ $section ] ) ) {
			// Connected sites keep landing where they always did.
			$section = '' !== AIVD_Settings::key_source() ? 'mencoro' : 'general';
		}
		$notice = get_transient( 'aivd_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'aivd_notice_' . get_current_user_id() );
		}

		echo '<div class="wrap aivd-settings"><h1>' . esc_html__( 'AI Visibility', 'trailseo-ai-visibility' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Sections', 'trailseo-ai-visibility' ) . '">';
		foreach ( $sections as $id => $label ) {
			echo '<a class="nav-tab' . ( $id === $section ? ' nav-tab-active' : '' ) . '"' . ( $id === $section ? ' aria-current="page"' : '' ) . ' href="' . esc_url( AIVD_Settings::page_url( $id ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '<a class="aivd-tabs__settings" href="' . esc_url( AIVD_Workspace::url() ) . '">' . esc_html__( 'Open the overview', 'trailseo-ai-visibility' ) . '</a></nav>';

		if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
			echo '<div class="notice notice-' . ( 'error' === $notice['type'] ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
		}

		if ( 'general' === $section ) {
			self::render_general();
		} elseif ( 'integrations' === $section ) {
			self::render_integrations();
		} else {
			self::render_mencoro();
		}
		echo '</div>';
	}

	/**
	 * General section: who uses the plugin and what is analysed. Local only.
	 */
	private static function render_general() {
		$local    = AIVD_Radar::local_settings();
		$audience = AIVD_Settings::get( 'audience' );
		?>
		<p class="aivd-lead"><?php esc_html_e( 'The local analysis works on your own site, without an account and without sending your texts to anyone.', 'trailseo-ai-visibility' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="aivd_save_general">
			<?php wp_nonce_field( 'aivd_save_general' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Who sees the widget', 'trailseo-ai-visibility' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Who sees the widget', 'trailseo-ai-visibility' ); ?></legend>
							<label class="aivd-check"><input type="radio" name="aivd_audience" value="administrators" <?php checked( 'editors' !== $audience ); ?>> <?php esc_html_e( 'Administrators', 'trailseo-ai-visibility' ); ?></label>
							<label class="aivd-check"><input type="radio" name="aivd_audience" value="editors" <?php checked( 'editors' === $audience ); ?>> <?php esc_html_e( 'Editors and administrators', 'trailseo-ai-visibility' ); ?></label>
							<p class="description"><?php esc_html_e( 'Also for the overview, the column and the box in the editor. Editors only see content they can edit, and never the settings or the key.', 'trailseo-ai-visibility' ); ?></p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Content to analyse', 'trailseo-ai-visibility' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Content to analyse', 'trailseo-ai-visibility' ); ?></legend>
							<?php foreach ( AIVD_Radar::available_post_types() as $name => $type ) : ?>
								<label class="aivd-check"><input type="checkbox" name="aivd_post_types[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, AIVD_Radar::post_types(), true ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Only published, public content without a password. After changing this, analyse your content again.', 'trailseo-ai-visibility' ); ?></p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Lists of content', 'trailseo-ai-visibility' ); ?></th>
					<td><label><input type="checkbox" name="aivd_column" value="1" <?php checked( $local['column'] ); ?>> <?php esc_html_e( 'Show the “Editorial review” column', 'trailseo-ai-visibility' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save general settings', 'trailseo-ai-visibility' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Integrations section: what the active add-ons offer.
	 */
	private static function render_integrations() {
		$available = AIVD_Integrations::available();
		echo '<p class="aivd-lead">' . esc_html__( 'Optional links to other tools, added by separate add-ons and off by default. The scripts can always be prepared, copied and downloaded without them.', 'trailseo-ai-visibility' ) . '</p>';
		if ( ! $available ) {
			echo '<p>' . esc_html__( 'No add-on with integrations is active on this site.', 'trailseo-ai-visibility' ) . '</p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aivd_save_integrations">';
		wp_nonce_field( 'aivd_save_integrations' );
		echo '<table class="form-table" role="presentation">';
		foreach ( $available as $id => $item ) {
			echo '<tr><th scope="row">' . esc_html( $item['label'] ) . '</th><td><label><input type="checkbox" name="aivd_enabled[]" value="' . esc_attr( $id ) . '"' . checked( AIVD_Integrations::is_enabled( $id ), true, false ) . '> ' . esc_html( $item['description'] ) . '</label><p class="description">' . esc_html( $item['disclosure'] ) . '</p></td></tr>';
		}
		echo '</table>';
		submit_button( __( 'Save integrations', 'trailseo-ai-visibility' ) );
		echo '</form>';
	}

	/**
	 * Mencoro section: the only one that talks to Mencoro, and only with a key.
	 */
	private static function render_mencoro() {
		$settings   = AIVD_Settings::all();
		$key_source = AIVD_Settings::key_source();
		$hint       = AIVD_Settings::key_hint();

		$projects = '' !== $key_source ? self::projects() : array();
		$selected = $settings['organization_id'] && $settings['project_id'] ? $settings['organization_id'] . '|' . $settings['project_id'] : '';
		if ( '' === $selected && is_array( $projects ) && 1 === count( $projects ) ) {
			$selected = $projects[0]['organization_id'] . '|' . $projects[0]['project_id'];
		}
		$engines = empty( $settings['engines'] ) ? AIVD_Settings::AI_ENGINES : (array) $settings['engines'];
		?>
			<p class="aivd-lead">
				<?php esc_html_e( 'See on your Dashboard how ChatGPT, Claude, Perplexity and Google AI mention your brand: Share of Voice, mention rate, sentiment, competitors and the sources they cite. The data comes from your Mencoro project.', 'trailseo-ai-visibility' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="aivd_save">
				<?php wp_nonce_field( 'aivd_save' ); ?>

				<h2><?php esc_html_e( '1. Mencoro API key', 'trailseo-ai-visibility' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aivd_api_key"><?php esc_html_e( 'API key', 'trailseo-ai-visibility' ); ?></label></th>
						<td>
							<?php if ( 'constant' === $key_source || 'env' === $key_source ) : ?>
								<p>
									<?php
									echo esc_html(
										'constant' === $key_source
											/* translators: %s: last four characters of the API key. */
											? sprintf( __( 'Defined in wp-config.php with the MENCORO_API_KEY constant (ends in %s).', 'trailseo-ai-visibility' ), $hint )
											/* translators: %s: last four characters of the API key. */
											: sprintf( __( 'Read from the MENCORO_API_KEY environment variable (ends in %s).', 'trailseo-ai-visibility' ), $hint )
									);
									?>
								</p>
							<?php else : ?>
								<input type="password" id="aivd_api_key" name="aivd_api_key" class="regular-text code" autocomplete="off" spellcheck="false"
									placeholder="<?php echo esc_attr( $hint ? '•••• ' . $hint : 'mencoro_sk_…' ); ?>">
								<?php if ( 'option' === $key_source ) : ?>
									<p class="description">
										<?php
										/* translators: %s: last four characters of the API key. */
										echo esc_html( sprintf( __( 'A key ending in %s is saved. Leave the field empty to keep it.', 'trailseo-ai-visibility' ), $hint ) );
										?>
									</p>
									<p><label><input type="checkbox" name="aivd_remove_key" value="1"> <?php esc_html_e( 'Remove the saved key', 'trailseo-ai-visibility' ); ?></label></p>
								<?php else : ?>
									<p class="description">
										<?php
										printf(
											/* translators: %s: link to Mencoro. */
											esc_html__( 'Create a key in your %s account, under API keys in the user menu. The "read" capability is enough: the plugin never changes anything in Mencoro.', 'trailseo-ai-visibility' ),
											'<a href="https://mencoro.com/" target="_blank" rel="noopener noreferrer">Mencoro</a>'
										);
										?>
									</p>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Tip: on shared or client sites, define it in wp-config.php instead: define( \'MENCORO_API_KEY\', \'…\' );', 'trailseo-ai-visibility' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( '2. What to show', 'trailseo-ai-visibility' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aivd_project"><?php esc_html_e( 'Project', 'trailseo-ai-visibility' ); ?></label></th>
						<td>
							<?php if ( '' === $key_source ) : ?>
								<p class="description"><?php esc_html_e( 'Save your API key first to list your projects.', 'trailseo-ai-visibility' ); ?></p>
							<?php elseif ( is_wp_error( $projects ) ) : ?>
								<p class="aivd-error"><?php echo esc_html( $projects->get_error_message() ); ?></p>
							<?php elseif ( empty( $projects ) ) : ?>
								<p class="description"><?php esc_html_e( 'This key cannot see any active project yet. Create one in Mencoro and come back.', 'trailseo-ai-visibility' ); ?></p>
							<?php else : ?>
								<select id="aivd_project" name="aivd_project">
									<option value=""><?php esc_html_e( '— Choose a project —', 'trailseo-ai-visibility' ); ?></option>
									<?php
									$current_org = null;
									foreach ( $projects as $project ) {
										if ( $project['organization_id'] !== $current_org ) {
											if ( null !== $current_org ) {
												echo '</optgroup>';
											}
											echo '<optgroup label="' . esc_attr( $project['organization_name'] ) . '">';
											$current_org = $project['organization_id'];
										}
										$value = $project['organization_id'] . '|' . $project['project_id'];
										echo '<option value="' . esc_attr( $value ) . '"' . selected( $selected, $value, false ) . '>' . esc_html( $project['project_name'] ) . '</option>';
									}
									echo '</optgroup>';
									?>
								</select>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'AI engines', 'trailseo-ai-visibility' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'AI engines', 'trailseo-ai-visibility' ); ?></legend>
								<?php foreach ( self::engine_labels() as $code => $label ) : ?>
									<label class="aivd-check"><input type="checkbox" name="aivd_engines[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $engines, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Only the engines your project tracks in Mencoro are used. Google classic results and Shopping are left out on purpose.', 'trailseo-ai-visibility' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aivd_range"><?php esc_html_e( 'Default period', 'trailseo-ai-visibility' ); ?></label></th>
						<td>
							<select id="aivd_range" name="aivd_range">
								<?php foreach ( AIVD_Settings::RANGES as $days ) : ?>
									<option value="<?php echo esc_attr( (string) $days ); ?>" <?php selected( AIVD_Settings::range(), $days ); ?>>
										<?php
										/* translators: %d: number of days. */
										echo esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $days, 'trailseo-ai-visibility' ), $days ) );
										?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Trends compare with the previous period of the same length.', 'trailseo-ai-visibility' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save and check connection', 'trailseo-ai-visibility' ) ); ?>
			</form>

			<?php
			if ( AIVD_Settings::is_configured() ) {
				self::render_status();
			}
			?>

			<h2><?php esc_html_e( 'External service and privacy', 'trailseo-ai-visibility' ); ?></h2>
			<div class="aivd-privacy">
				<p>
					<?php
					printf(
						/* translators: %s: API host name. */
						esc_html__( 'This plugin shows data from Mencoro, an external service. It only talks to %s, with your key and in read-only mode, and only from the admin.', 'trailseo-ai-visibility' ),
						'<code>' . esc_html( (string) wp_parse_url( AIVD_API::base_url(), PHP_URL_HOST ) ) . '</code>'
					);
					?>
				</p>
				<ul>
					<li><?php esc_html_e( 'What is sent: your API key (in a request header), the organization and project chosen, the period and the AI engines. Nothing about your site, its content, its users or its visitors.', 'trailseo-ai-visibility' ); ?></li>
					<li><?php esc_html_e( 'When: when you save this screen, when you open it to list your projects, when the Dashboard data is out of date (every 6 hours by default) and when someone clicks Refresh.', 'trailseo-ai-visibility' ); ?></li>
					<li><?php esc_html_e( 'What is stored here: these settings and the last figures received, never your visitors\' data. Deleting the plugin removes all of it.', 'trailseo-ai-visibility' ); ?></li>
					<li><?php esc_html_e( 'Nothing is added to the front end, no external scripts are loaded and no usage data is collected.', 'trailseo-ai-visibility' ); ?></li>
				</ul>
				<p>
					<?php
					printf(
						/* translators: %s: link to the Mencoro legal page. */
						esc_html__( 'Mencoro terms of use and privacy policy: %s. This plugin is independent and is not made by Mencoro.', 'trailseo-ai-visibility' ),
						'<a href="https://mencoro.com/legal/" target="_blank" rel="noopener noreferrer">mencoro.com/legal</a>'
					);
					?>
				</p>
			</div>
		<?php
	}

	/**
	 * Health of the connection for the default period, for troubleshooting.
	 * Shows no data from the project and never the key.
	 */
	private static function render_status() {
		$state  = AIVD_Data::peek( AIVD_Settings::range() );
		$labels = array(
			'fresh'   => __( 'Up to date', 'trailseo-ai-visibility' ),
			'partial' => __( 'Up to date, some sections missing', 'trailseo-ai-visibility' ),
			'empty'   => __( 'Connected, no data in this period yet', 'trailseo-ai-visibility' ),
			'stale'   => __( 'Out of date, update pending', 'trailseo-ai-visibility' ),
			'pending' => __( 'Fetching', 'trailseo-ai-visibility' ),
			'error'   => __( 'Not updated yet', 'trailseo-ai-visibility' ),
		);
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$rows   = array(
			__( 'Status', 'trailseo-ai-visibility' )      => isset( $labels[ $state['status'] ] ) ? $labels[ $state['status'] ] : $state['status'],
			__( 'Last update', 'trailseo-ai-visibility' ) => $state['fetched_at'] ? wp_date( $format, $state['fetched_at'] ) : __( 'Never', 'trailseo-ai-visibility' ),
		);
		if ( $state['error'] instanceof WP_Error && 'aivd_pending' !== $state['error']->get_error_code() ) {
			$rows[ __( 'Last error', 'trailseo-ai-visibility' ) ] = $state['error']->get_error_message();
		}
		if ( $state['retry_at'] > time() ) {
			$rows[ __( 'Next automatic attempt', 'trailseo-ai-visibility' ) ] = wp_date( $format, $state['retry_at'] );
		}
		$rows[ __( 'Background updates', 'trailseo-ai-visibility' ) ] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON
			? __( 'WP-Cron is disabled on this site: updates run when your server calls wp-cron.php, or when someone clicks Refresh.', 'trailseo-ai-visibility' )
			: __( 'Handled by WP-Cron. The Dashboard never waits for Mencoro when it has data to show.', 'trailseo-ai-visibility' );
		$rows[ __( 'Plugin version', 'trailseo-ai-visibility' ) ]     = AIVD_VERSION;
		?>
		<h2><?php esc_html_e( 'Connection status', 'trailseo-ai-visibility' ); ?></h2>
		<table class="widefat striped aivd-status-table" role="presentation">
			<tbody>
				<?php foreach ( $rows as $label => $value ) : ?>
					<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
