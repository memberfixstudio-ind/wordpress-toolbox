<?php
/**
 * Plugin Name:       Autoload Checkup
 * Plugin URI:        https://github.com/memberfixstudio-ind/wordpress-toolbox/tree/main/autoload-checkup
 * Description:       Shows which options make up the "Autoloaded options could affect performance" warning, which plugin they likely belong to, and stops autoloading the ones you choose, with one-click undo. Nothing is deleted. No settings.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Rohan Salave
 * Author URI:        https://www.linkedin.com/in/rohan-salave-362475189/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       autoload-checkup
 * Domain Path:       /languages
 *
 * @package AutoloadCheckup
 */

defined( 'ABSPATH' ) || exit;

define( 'AUTOLOAD_CHECKUP_VERSION', '1.0.0' );
define( 'AUTOLOAD_CHECKUP_URL', plugin_dir_url( __FILE__ ) );

/**
 * Admin page slug, under Tools.
 */
const AUTOLOAD_CHECKUP_PAGE = 'autoload-checkup';

/**
 * Option that remembers which options this plugin stopped autoloading, so
 * each one can be undone. It is never autoloaded itself.
 */
const AUTOLOAD_CHECKUP_STOPPED = 'autoload_checkup_stopped';

/**
 * Load translations shipped in /languages.
 */
function autoload_checkup_load_textdomain() {
	load_plugin_textdomain( 'autoload-checkup', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'autoload_checkup_load_textdomain' );

/**
 * Capability needed to open the screen and change autoload values.
 *
 * @return string
 */
function autoload_checkup_capability() {
	/**
	 * Filters the capability needed to use Tools → Autoload Checkup.
	 *
	 * @param string $capability Default 'manage_options'.
	 */
	return (string) apply_filters( 'autoload_checkup_capability', 'manage_options' );
}

/**
 * URL of the screen, with optional query arguments (values are URL-encoded).
 *
 * @param array $args Query arguments.
 * @return string
 */
function autoload_checkup_page_url( $args = array() ) {
	$args = array_map( 'rawurlencode', array_map( 'strval', $args ) );
	return add_query_arg( array_merge( array( 'page' => AUTOLOAD_CHECKUP_PAGE ), $args ), admin_url( 'tools.php' ) );
}

/**
 * The size WordPress's Site Health check warns at, in bytes.
 *
 * @return int
 */
function autoload_checkup_limit() {
	/** This filter is documented in wp-admin/includes/class-wp-site-health.php */
	return max( 1, (int) apply_filters( 'site_status_autoloaded_options_size_limit', 800000 ) );
}

/**
 * WordPress's own options. They are listed but never offered for change:
 * core reads most of them on every request.
 *
 * @param string $name Option name.
 * @return bool
 */
function autoload_checkup_is_core( $name ) {
	global $wpdb;

	static $core = null;
	if ( null === $core ) {
		$core = array_flip(
			array(
				'siteurl', 'home', 'blogname', 'blogdescription', 'users_can_register', 'admin_email', 'start_of_week', 'use_smilies',
				'require_name_email', 'comments_notify', 'posts_per_rss', 'rss_use_excerpt', 'mailserver_url', 'mailserver_login',
				'mailserver_pass', 'mailserver_port', 'default_category', 'default_comment_status', 'default_ping_status',
				'default_pingback_flag', 'posts_per_page', 'date_format', 'time_format', 'links_updated_date_format',
				'comment_moderation', 'moderation_notify', 'permalink_structure', 'rewrite_rules', 'hack_file', 'blog_charset',
				'moderation_keys', 'active_plugins', 'category_base', 'ping_sites', 'comment_max_links', 'gmt_offset',
				'default_email_category', 'recently_edited', 'template', 'stylesheet', 'comment_registration', 'html_type',
				'use_trackback', 'default_role', 'db_version', 'uploads_use_yearmonth_folders', 'upload_path', 'blog_public',
				'default_link_category', 'show_on_front', 'tag_base', 'show_avatars', 'avatar_rating', 'upload_url_path',
				'thumbnail_size_w', 'thumbnail_size_h', 'thumbnail_crop', 'medium_size_w', 'medium_size_h', 'avatar_default',
				'large_size_w', 'large_size_h', 'image_default_link_type', 'image_default_size', 'image_default_align',
				'close_comments_for_old_posts', 'close_comments_days_old', 'thread_comments', 'thread_comments_depth',
				'page_comments', 'comments_per_page', 'default_comments_page', 'comment_order', 'sticky_posts', 'uninstall_plugins',
				'timezone_string', 'page_for_posts', 'page_on_front', 'default_post_format', 'link_manager_enabled',
				'finished_splitting_shared_terms', 'site_icon', 'medium_large_size_w', 'medium_large_size_h',
				'wp_page_for_privacy_policy', 'show_comments_cookies_opt_in', 'admin_email_lifespan', 'disallowed_keys',
				'comment_previously_approved', 'auto_plugin_theme_update_emails', 'auto_update_core_dev', 'auto_update_core_minor',
				'auto_update_core_major', 'wp_force_deactivated_plugins', 'wp_attachment_pages_enabled', 'wp_notes_notify',
				'wp_random_base', 'cron', 'sidebars_widgets', 'initial_db_version', 'fresh_site', 'WPLANG', 'recovery_keys',
				'can_compress_scripts', 'user_count', 'site_logo', 'nav_menu_options', 'recently_activated', 'db_upgraded',
				'auto_core_update_notified', 'https_detection_errors', 'new_admin_email', 'wp_calendar_block_has_published_posts',
				'recovery_mode_email_last_sent', '_split_terms', 'theme_switched', 'auto_update_plugins', 'auto_update_themes',
				$wpdb->get_blog_prefix() . 'user_roles', AUTOLOAD_CHECKUP_STOPPED,
			)
		);
	}

	$is_core = isset( $core[ $name ] ) || 0 === strpos( $name, 'widget_' );

	/**
	 * Filters whether an option is treated as WordPress's own and kept autoloading.
	 *
	 * Return true to protect an option of your own from being changed here.
	 *
	 * @param bool   $is_core Whether the option belongs to WordPress.
	 * @param string $name    Option name.
	 */
	return (bool) apply_filters( 'autoload_checkup_protected', $is_core, $name );
}

/**
 * Name prefixes of installed plugins and themes, longest first, used to
 * guess where an option came from.
 *
 * @return array[] Each item: prefix, label, inactive.
 */
function autoload_checkup_owners() {
	static $owners = null;
	if ( null !== $owners ) {
		return $owners;
	}

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$owners = array();
	$add    = static function ( $prefix, $label, $inactive ) use ( &$owners ) {
		$prefix = strtolower( trim( (string) $prefix, " _-\t" ) );
		if ( strlen( $prefix ) < 3 ) {
			return;
		}
		foreach ( array_unique( array( $prefix, str_replace( '-', '_', $prefix ) ) ) as $candidate ) {
			$owners[] = array(
				'prefix'   => $candidate,
				'label'    => $label,
				'inactive' => $inactive,
			);
		}
	};

	foreach ( get_plugins() as $file => $data ) {
		$slug     = false === strpos( $file, '/' ) ? basename( $file, '.php' ) : dirname( $file );
		$label    = '' !== $data['Name'] ? $data['Name'] : $slug;
		$inactive = ! is_plugin_active( $file );
		$add( $slug, $label, $inactive );
		if ( ! empty( $data['TextDomain'] ) && $data['TextDomain'] !== $slug ) {
			$add( $data['TextDomain'], $label, $inactive );
		}
	}

	$active_theme = get_stylesheet();
	foreach ( wp_get_themes() as $stylesheet => $theme ) {
		$add( $stylesheet, $theme->get( 'Name' ), $stylesheet !== $active_theme && get_template() !== $stylesheet );
	}

	usort(
		$owners,
		static function ( $a, $b ) {
			return strlen( $b['prefix'] ) - strlen( $a['prefix'] );
		}
	);

	return $owners;
}

/**
 * Best guess at where an option comes from.
 *
 * @param string $name Option name.
 * @return array{label: string, kind: string} Kind is core, plugin, inactive, theme, transient or unknown.
 */
function autoload_checkup_source( $name ) {
	$lower  = strtolower( ltrim( $name, '_' ) );
	$source = array(
		'label' => __( 'Unknown, possibly a removed plugin', 'autoload-checkup' ),
		'kind'  => 'unknown',
	);

	if ( autoload_checkup_is_core( $name ) ) {
		$source = array(
			'label' => __( 'WordPress', 'autoload-checkup' ),
			'kind'  => 'core',
		);
	} elseif ( 0 === strpos( $lower, 'transient_' ) || 0 === strpos( $lower, 'site_transient_' ) ) {
		$source = array(
			'label' => __( 'Cached data (transient)', 'autoload-checkup' ),
			'kind'  => 'transient',
		);
	} elseif ( 0 === strpos( $lower, 'theme_mods_' ) ) {
		$source = array(
			'label' => __( 'Theme settings', 'autoload-checkup' ),
			'kind'  => 'theme',
		);
	} else {
		foreach ( autoload_checkup_owners() as $owner ) {
			if ( 0 === strpos( $lower, $owner['prefix'] ) ) {
				$source = array(
					'label' => $owner['inactive']
						/* translators: %s: plugin or theme name. */
						? sprintf( __( '%s (inactive)', 'autoload-checkup' ), $owner['label'] )
						: $owner['label'],
					'kind'  => $owner['inactive'] ? 'inactive' : 'plugin',
				);
				break;
			}
		}
	}

	/**
	 * Filters the guessed source of an option.
	 *
	 * @param array  $source Keys: label (string), kind (core, plugin, inactive, theme, transient or unknown).
	 * @param string $name   Option name.
	 */
	$source = apply_filters( 'autoload_checkup_source', $source, $name );

	return array(
		'label' => isset( $source['label'] ) ? (string) $source['label'] : '',
		'kind'  => isset( $source['kind'] ) ? sanitize_key( $source['kind'] ) : 'unknown',
	);
}

/**
 * Total size and count of autoloaded options, plus the largest ones.
 *
 * @return array{total: int, count: int, min: int, rows: array[]}
 */
function autoload_checkup_collect() {
	global $wpdb;

	$values       = wp_autoload_values_to_autoload();
	$placeholders = implode( ', ', array_fill( 0, count( $values ), '%s' ) );

	/**
	 * Filters how many of the largest autoloaded options are listed.
	 *
	 * @param int $rows Default 30.
	 */
	$limit = min( 500, max( 1, (int) apply_filters( 'autoload_checkup_rows', 30 ) ) );

	/**
	 * Filters the smallest option, in bytes, worth listing. Tiny options cost almost nothing.
	 *
	 * @param int $bytes Default 1024.
	 */
	$min = max( 0, (int) apply_filters( 'autoload_checkup_min_bytes', KB_IN_BYTES ) );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Placeholders are built above; this is a live report.
	$totals = $wpdb->get_row(
		$wpdb->prepare( "SELECT COUNT(*) AS options, COALESCE( SUM( LENGTH( option_value ) ), 0 ) AS bytes FROM {$wpdb->options} WHERE autoload IN ( $placeholders )", $values )
	);
	$rows   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT option_name, LENGTH( option_value ) AS bytes FROM {$wpdb->options} WHERE autoload IN ( $placeholders ) AND LENGTH( option_value ) >= %d ORDER BY bytes DESC, option_name ASC LIMIT %d",
			array_merge( $values, array( $min, $limit ) )
		)
	);
	// phpcs:enable

	return array(
		'total' => $totals ? (int) $totals->bytes : 0,
		'count' => $totals ? (int) $totals->options : 0,
		'min'   => $min,
		'rows'  => array_map(
			static function ( $row ) {
				return array(
					'name' => (string) $row->option_name,
					'size' => (int) $row->bytes,
				);
			},
			(array) $rows
		),
	);
}

/**
 * Options stopped from this screen, with their current autoload value.
 *
 * @return array[] Each item: name, size, time, autoload (current value, or '' when the option is gone).
 */
function autoload_checkup_stopped() {
	global $wpdb;

	$stopped = get_option( AUTOLOAD_CHECKUP_STOPPED, array() );
	if ( ! is_array( $stopped ) || ! $stopped ) {
		return array();
	}

	$names        = array_map( 'strval', array_keys( $stopped ) );
	$placeholders = implode( ', ', array_fill( 0, count( $names ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Placeholders are built above.
	$current = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, autoload, LENGTH( option_value ) AS bytes FROM {$wpdb->options} WHERE option_name IN ( $placeholders )", $names ), OBJECT_K );

	$items = array();
	foreach ( $stopped as $name => $data ) {
		$name    = (string) $name;
		$items[] = array(
			'name'     => $name,
			'size'     => isset( $current[ $name ] ) ? (int) $current[ $name ]->bytes : 0,
			'time'     => isset( $data['time'] ) ? (int) $data['time'] : 0,
			'autoload' => isset( $current[ $name ] ) ? (string) $current[ $name ]->autoload : '',
		);
	}

	usort(
		$items,
		static function ( $a, $b ) {
			return $b['time'] - $a['time'];
		}
	);

	return $items;
}

/**
 * Human-readable size: "312.5 KB", or "30 B" for tiny values.
 *
 * @param int $bytes Size in bytes.
 * @return string
 */
function autoload_checkup_size( $bytes ) {
	$bytes = (int) $bytes;
	return (string) size_format( $bytes, $bytes >= KB_IN_BYTES ? 1 : 0 );
}

/**
 * Add Tools → Autoload Checkup.
 */
function autoload_checkup_menu() {
	$hook = add_management_page(
		__( 'Autoload Checkup', 'autoload-checkup' ),
		__( 'Autoload Checkup', 'autoload-checkup' ),
		autoload_checkup_capability(),
		AUTOLOAD_CHECKUP_PAGE,
		'autoload_checkup_render_page'
	);

	if ( $hook ) {
		add_action(
			'admin_print_styles-' . $hook,
			static function () {
				wp_enqueue_style( 'autoload-checkup', AUTOLOAD_CHECKUP_URL . 'assets/autoload-checkup.css', array(), AUTOLOAD_CHECKUP_VERSION );
			}
		);
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook_suffix ) use ( $hook ) {
				if ( $hook_suffix === $hook ) {
					wp_enqueue_script(
						'autoload-checkup',
						AUTOLOAD_CHECKUP_URL . 'assets/autoload-checkup.js',
						array(),
						AUTOLOAD_CHECKUP_VERSION,
						array(
							'strategy'  => 'defer',
							'in_footer' => true,
						)
					);
				}
			}
		);
	}
}
add_action( 'admin_menu', 'autoload_checkup_menu' );

/**
 * Read and check the option name sent by a button, then return it.
 *
 * @param string $nonce_prefix Nonce action prefix.
 * @return string
 */
function autoload_checkup_request_option( $nonce_prefix ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Option names are arbitrary strings; the nonce below is tied to this exact name and it is only used in prepared queries.
	$name = isset( $_POST['option'] ) && is_scalar( $_POST['option'] ) ? (string) wp_unslash( $_POST['option'] ) : '';

	check_admin_referer( $nonce_prefix . $name );

	if ( ! current_user_can( autoload_checkup_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'autoload-checkup' ), 403 );
	}

	return $name;
}

/**
 * Go back to the screen with a result message.
 *
 * @param string $result Result code.
 * @param string $name   Option name.
 */
function autoload_checkup_redirect( $result, $name ) {
	wp_safe_redirect(
		autoload_checkup_page_url(
			array(
				'autoload_checkup' => $result,
				'option'           => $name,
			)
		)
	);
	exit;
}

/**
 * Stop autoloading one option.
 */
function autoload_checkup_handle_stop() {
	global $wpdb;

	$name = autoload_checkup_request_option( 'autoload_checkup_stop_' );

	if ( '' === $name || autoload_checkup_is_core( $name ) ) {
		autoload_checkup_redirect( 'protected', $name );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Needs the stored size before the change.
	$size = $wpdb->get_var( $wpdb->prepare( "SELECT LENGTH( option_value ) FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	if ( null === $size ) {
		autoload_checkup_redirect( 'missing', $name );
	}

	if ( ! wp_set_option_autoload( $name, false ) ) {
		autoload_checkup_redirect( 'unchanged', $name );
	}

	$stopped = get_option( AUTOLOAD_CHECKUP_STOPPED, array() );
	$stopped = is_array( $stopped ) ? $stopped : array();

	$stopped[ $name ] = array(
		'size' => (int) $size,
		'time' => time(),
	);
	update_option( AUTOLOAD_CHECKUP_STOPPED, $stopped, false );

	/**
	 * Fires after an option is stopped from autoloading on the Autoload Checkup screen.
	 *
	 * @param string $name Option name.
	 */
	do_action( 'autoload_checkup_stopped', $name );

	autoload_checkup_redirect( 'stopped', $name );
}
add_action( 'admin_post_autoload_checkup_stop', 'autoload_checkup_handle_stop' );

/**
 * Autoload an option again. Only options stopped from this screen can be restored here.
 */
function autoload_checkup_handle_restore() {
	$name    = autoload_checkup_request_option( 'autoload_checkup_restore_' );
	$stopped = get_option( AUTOLOAD_CHECKUP_STOPPED, array() );
	$stopped = is_array( $stopped ) ? $stopped : array();

	if ( ! isset( $stopped[ $name ] ) ) {
		autoload_checkup_redirect( 'missing', $name );
	}

	unset( $stopped[ $name ] );
	update_option( AUTOLOAD_CHECKUP_STOPPED, $stopped, false );

	// The option may have been deleted since; then there is nothing to restore.
	if ( null === get_option( $name, null ) ) {
		autoload_checkup_redirect( 'forgotten', $name );
	}

	wp_set_option_autoload( $name, true );

	/**
	 * Fires after an option is set to autoload again on the Autoload Checkup screen.
	 *
	 * @param string $name Option name.
	 */
	do_action( 'autoload_checkup_restored', $name );

	autoload_checkup_redirect( 'restored', $name );
}
add_action( 'admin_post_autoload_checkup_restore', 'autoload_checkup_handle_restore' );

/**
 * Show the result of the last action.
 */
function autoload_checkup_result_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
	$result = isset( $_GET['autoload_checkup'] ) ? sanitize_key( wp_unslash( $_GET['autoload_checkup'] ) ) : '';
	$name   = isset( $_GET['option'] ) ? sanitize_text_field( wp_unslash( $_GET['option'] ) ) : '';
	// phpcs:enable

	$messages = array(
		/* translators: %s: option name. */
		'stopped'   => array( 'success', __( '%s no longer loads on every page. WordPress will read it only when something asks for it.', 'autoload-checkup' ) ),
		/* translators: %s: option name. */
		'restored'  => array( 'success', __( '%s loads on every page again.', 'autoload-checkup' ) ),
		/* translators: %s: option name. */
		'forgotten' => array( 'info', __( '%s no longer exists, so it was removed from the list.', 'autoload-checkup' ) ),
		/* translators: %s: option name. */
		'missing'   => array( 'warning', __( '%s could not be found. It may have been deleted or already changed.', 'autoload-checkup' ) ),
		/* translators: %s: option name. */
		'unchanged' => array( 'info', __( '%s was already not autoloading.', 'autoload-checkup' ) ),
		/* translators: %s: option name. */
		'protected' => array( 'warning', __( '%s belongs to WordPress and is needed on every page, so it was left as it is.', 'autoload-checkup' ) ),
	);

	if ( ! isset( $messages[ $result ] ) ) {
		return;
	}

	wp_admin_notice(
		sprintf( esc_html( $messages[ $result ][1] ), '<code>' . esc_html( $name ) . '</code>' ),
		array(
			'type'        => $messages[ $result ][0],
			'dismissible' => true,
		)
	);
}

/**
 * Render one POST button for an option.
 *
 * @param string $action admin-post action, also the nonce prefix.
 * @param string $name   Option name.
 * @param string $label  Visible button text.
 * @param string $class  Button classes.
 */
function autoload_checkup_button( $action, $name, $label, $class = 'button' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ac-action">';
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	echo '<input type="hidden" name="option" value="' . esc_attr( $name ) . '">';
	wp_nonce_field( $action . '_' . $name );
	// Keep the visible text first in the accessible name (WCAG 2.5.3, Label in Name).
	echo '<button type="submit" class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label . ': ' . $name ) . '">' . esc_html( $label ) . '</button>';
	echo '</form>';
}

/**
 * Render Tools → Autoload Checkup.
 */
function autoload_checkup_render_page() {
	if ( ! current_user_can( autoload_checkup_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'autoload-checkup' ), 403 );
	}

	$data    = autoload_checkup_collect();
	$limit   = autoload_checkup_limit();
	$stopped = autoload_checkup_stopped();
	$saved   = 0;
	foreach ( $stopped as $item ) {
		if ( '' !== $item['autoload'] && ! in_array( $item['autoload'], wp_autoload_values_to_autoload(), true ) ) {
			$saved += $item['size'];
		}
	}

	$ratio  = $data['total'] / $limit;
	$status = $ratio >= 1 ? 'over' : ( $ratio >= 0.75 ? 'near' : 'ok' );
	$label  = array(
		'over' => __( 'Over the Site Health limit', 'autoload-checkup' ),
		'near' => __( 'Getting close to the limit', 'autoload-checkup' ),
		'ok'   => __( 'Within the limit', 'autoload-checkup' ),
	);
	$widest = $data['rows'] ? max( 1, $data['rows'][0]['size'] ) : 1;

	echo '<div class="wrap ac-wrap">';
	echo '<h1>' . esc_html__( 'Autoload Checkup', 'autoload-checkup' ) . '</h1>';
	echo '<hr class="wp-header-end">';
	autoload_checkup_result_notice();

	echo '<p class="ac-intro">' . esc_html__( 'WordPress loads every autoloaded option on every page, whether the page needs it or not. Here are the biggest ones and where they likely come from. Stopping autoload never deletes anything: the option is simply read when it is needed.', 'autoload-checkup' ) . '</p>';

	echo '<ul class="ac-stats">';
	echo '<li class="ac-stat ac-stat-total is-' . esc_attr( $status ) . '">';
	echo '<span class="ac-stat-label">' . esc_html__( 'Loaded on every page', 'autoload-checkup' ) . '</span>';
	echo '<span class="ac-stat-number">' . esc_html( size_format( $data['total'], 1 ) ) . '</span>';
	echo '<span class="ac-meter" aria-hidden="true"><span style="width:' . esc_attr( (string) min( 100, round( $ratio * 100 ) ) ) . '%"></span></span>';
	/* translators: 1: status such as "Within the limit", 2: size limit such as "781 KB". */
	echo '<span class="ac-stat-note">' . esc_html( sprintf( __( '%1$s of %2$s', 'autoload-checkup' ), $label[ $status ], size_format( $limit ) ) ) . '</span>';
	echo '</li>';
	echo '<li class="ac-stat"><span class="ac-stat-label">' . esc_html__( 'Autoloaded options', 'autoload-checkup' ) . '</span><span class="ac-stat-number">' . esc_html( number_format_i18n( $data['count'] ) ) . '</span></li>';
	echo '<li class="ac-stat"><span class="ac-stat-label">' . esc_html__( 'Saved from here', 'autoload-checkup' ) . '</span><span class="ac-stat-number">' . esc_html( autoload_checkup_size( $saved ) ) . '</span>';
	/* translators: %s: number of options. */
	echo '<span class="ac-stat-note">' . esc_html( sprintf( _n( '%s option stopped', '%s options stopped', count( $stopped ), 'autoload-checkup' ), number_format_i18n( count( $stopped ) ) ) ) . '</span></li>';
	echo '</ul>';

	echo '<h2 id="ac-largest-heading">' . esc_html__( 'Largest autoloaded options', 'autoload-checkup' ) . '</h2>';

	if ( ! $data['rows'] ) {
		/* translators: %s: size such as "1 KB". */
		echo '<p class="ac-empty">' . esc_html( sprintf( __( 'No autoloaded option is %s or larger. Nothing to tidy up here.', 'autoload-checkup' ), size_format( $data['min'] ) ) ) . '</p>';
	} else {
		echo '<table class="widefat striped ac-table" aria-labelledby="ac-largest-heading"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Option', 'autoload-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Likely from', 'autoload-checkup' ) . '</th>';
		echo '<th scope="col" class="ac-col-size">' . esc_html__( 'Size', 'autoload-checkup' ) . '</th>';
		echo '<th scope="col" class="ac-col-action"><span class="screen-reader-text">' . esc_html__( 'Action', 'autoload-checkup' ) . '</span></th>';
		echo '</tr></thead><tbody>';

		foreach ( $data['rows'] as $row ) {
			$source = autoload_checkup_source( $row['name'] );
			echo '<tr>';
			echo '<td class="ac-name"><code>' . esc_html( $row['name'] ) . '</code></td>';
			echo '<td><span class="ac-source ac-source-' . esc_attr( $source['kind'] ) . '">' . esc_html( $source['label'] ) . '</span></td>';
			echo '<td class="ac-col-size"><span class="ac-size">' . esc_html( autoload_checkup_size( $row['size'] ) ) . '</span>';
			echo '<span class="ac-bar" aria-hidden="true"><span style="width:' . esc_attr( (string) max( 1, round( $row['size'] / $widest * 100 ) ) ) . '%"></span></span></td>';
			echo '<td class="ac-col-action">';
			if ( 'core' === $source['kind'] ) {
				echo '<span class="ac-locked">' . esc_html__( 'Needed by WordPress', 'autoload-checkup' ) . '</span>';
			} else {
				autoload_checkup_button( 'autoload_checkup_stop', $row['name'], __( 'Stop autoloading', 'autoload-checkup' ) );
			}
			echo '</td></tr>';
		}

		echo '</tbody></table>';
		/* translators: %s: size such as "1 KB". */
		echo '<p class="ac-hint ac-footnote">' . esc_html( sprintf( __( 'Options smaller than %s are not listed: they cost almost nothing to load.', 'autoload-checkup' ), size_format( $data['min'] ) ) ) . '</p>';
	}

	if ( $stopped ) {
		echo '<h2 id="ac-stopped-heading">' . esc_html__( 'Stopped from here', 'autoload-checkup' ) . '</h2>';
		echo '<p class="ac-hint">' . esc_html__( 'If something looks wrong after a change, autoload the option again. A plugin that saves its settings may also switch autoload back on by itself.', 'autoload-checkup' ) . '</p>';
		echo '<table class="widefat striped ac-table ac-stopped" aria-labelledby="ac-stopped-heading"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Option', 'autoload-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'autoload-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Stopped', 'autoload-checkup' ) . '</th>';
		echo '<th scope="col" class="ac-col-action"><span class="screen-reader-text">' . esc_html__( 'Action', 'autoload-checkup' ) . '</span></th>';
		echo '</tr></thead><tbody>';

		foreach ( $stopped as $item ) {
			if ( '' === $item['autoload'] ) {
				$state = array( 'gone', __( 'Deleted since', 'autoload-checkup' ) );
			} elseif ( in_array( $item['autoload'], wp_autoload_values_to_autoload(), true ) ) {
				$state = array( 'back', __( 'Autoloading again', 'autoload-checkup' ) );
			} else {
				/* translators: %s: size such as "120 KB". */
				$state = array( 'off', sprintf( __( 'Not autoloaded, %s saved', 'autoload-checkup' ), autoload_checkup_size( $item['size'] ) ) );
			}

			echo '<tr>';
			echo '<td class="ac-name"><code>' . esc_html( $item['name'] ) . '</code></td>';
			echo '<td><span class="ac-state ac-state-' . esc_attr( $state[0] ) . '">' . esc_html( $state[1] ) . '</span></td>';
			echo '<td>' . ( $item['time'] ? '<time datetime="' . esc_attr( gmdate( 'c', $item['time'] ) ) . '">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['time'] ) ) . '</time>' : '' ) . '</td>';
			echo '<td class="ac-col-action">';
			if ( 'back' === $state[0] ) {
				autoload_checkup_button( 'autoload_checkup_stop', $item['name'], __( 'Stop again', 'autoload-checkup' ) );
			} elseif ( 'gone' === $state[0] ) {
				autoload_checkup_button( 'autoload_checkup_restore', $item['name'], __( 'Remove from list', 'autoload-checkup' ), 'button-link' );
			} else {
				autoload_checkup_button( 'autoload_checkup_restore', $item['name'], __( 'Autoload again', 'autoload-checkup' ) );
			}
			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	echo '</div>';
}

/**
 * Point the Site Health "Autoloaded options" warning at this screen.
 *
 * @param string $actions HTML of the warning's actions.
 * @return string
 */
function autoload_checkup_site_health_action( $actions ) {
	if ( ! current_user_can( autoload_checkup_capability() ) ) {
		return $actions;
	}

	return '<p><a href="' . esc_url( autoload_checkup_page_url() ) . '">' . esc_html__( 'See which options are autoloaded, and stop the ones you choose', 'autoload-checkup' ) . '</a></p>' . $actions;
}
add_filter( 'site_status_autoloaded_options_action_to_perform', 'autoload_checkup_site_health_action' );

/**
 * Link to the screen from the Plugins list.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function autoload_checkup_action_links( $links ) {
	if ( current_user_can( autoload_checkup_capability() ) ) {
		array_unshift( $links, '<a href="' . esc_url( autoload_checkup_page_url() ) . '">' . esc_html__( 'Check autoload', 'autoload-checkup' ) . '</a>' );
	}
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'autoload_checkup_action_links' );
