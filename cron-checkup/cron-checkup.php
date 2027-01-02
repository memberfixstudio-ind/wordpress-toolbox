<?php
/**
 * Plugin Name:       Cron Checkup
 * Plugin URI:        https://github.com/memberfixstudio-ind/wordpress-toolbox/tree/main/cron-checkup
 * Description:       Lists every scheduled event with the plugin it comes from, flags the missed ones behind the Site Health "A scheduled event has failed" warning, runs any event now and removes events that nothing handles any more, with one-click undo. No settings.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Rohan Salave
 * Author URI:        https://www.linkedin.com/in/rohan-salave-362475189/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cron-checkup
 * Domain Path:       /languages
 *
 * @package CronCheckup
 */

defined( 'ABSPATH' ) || exit;

define( 'CRON_CHECKUP_VERSION', '1.0.0' );
define( 'CRON_CHECKUP_URL', plugin_dir_url( __FILE__ ) );

/**
 * Admin page slug, under Tools.
 */
const CRON_CHECKUP_PAGE = 'cron-checkup';

/**
 * Option that remembers the events removed from this screen, so each one can
 * be put back. It is never autoloaded.
 */
const CRON_CHECKUP_REMOVED = 'cron_checkup_removed';

/**
 * Load translations shipped in /languages.
 */
function cron_checkup_load_textdomain() {
	load_plugin_textdomain( 'cron-checkup', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'cron_checkup_load_textdomain' );

/**
 * Capability needed to open the screen and run or remove events.
 *
 * @return string
 */
function cron_checkup_capability() {
	/**
	 * Filters the capability needed to use Tools → Cron Checkup.
	 *
	 * @param string $capability Default 'manage_options'.
	 */
	return (string) apply_filters( 'cron_checkup_capability', 'manage_options' );
}

/**
 * URL of the screen, with optional query arguments (values are URL-encoded).
 *
 * @param array $args Query arguments.
 * @return string
 */
function cron_checkup_page_url( $args = array() ) {
	$args = array_map( 'rawurlencode', array_map( 'strval', $args ) );
	return add_query_arg( array_merge( array( 'page' => CRON_CHECKUP_PAGE ), $args ), admin_url( 'tools.php' ) );
}

/**
 * How many seconds past due an event is late, and then missed. These follow
 * WordPress's own Site Health check, which allows more time when a server
 * cron runs wp-cron.php instead of page visits. An event due in the last
 * minute is simply waiting for the next visit, so it isn't called late.
 *
 * @return array{late: int, missed: int}
 */
function cron_checkup_thresholds() {
	$server = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	return array(
		'late'   => $server ? 15 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS,
		'missed' => $server ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS,
	);
}

/**
 * Events WordPress schedules itself. They are never offered for removal,
 * because core adds some of their actions only when cron runs.
 *
 * @param string $hook Event hook.
 * @return bool
 */
function cron_checkup_is_core( $hook ) {
	$core = array(
		'wp_version_check', 'wp_update_plugins', 'wp_update_themes', 'wp_maybe_auto_update', 'wp_scheduled_delete',
		'wp_scheduled_auto_draft_delete', 'delete_expired_transients', 'wp_privacy_delete_old_export_files',
		'recovery_mode_clean_expired_keys', 'wp_site_health_scheduled_check', 'wp_https_detection', 'wp_update_user_counts',
		'wp_delete_temp_updater_backups', 'upgrader_scheduled_cleanup', 'importer_scheduled_cleanup', 'do_pings',
		'publish_future_post', 'wp_split_shared_term_batch', 'wp_batch_split_terms', 'wp_update_comment_type_batch',
	);

	/**
	 * Filters whether an event is protected from removal on the Cron Checkup screen.
	 *
	 * Return true to protect an event of your own whose action is only added during cron requests.
	 *
	 * @param bool   $protected Whether the event belongs to WordPress.
	 * @param string $hook      Event hook.
	 */
	return (bool) apply_filters( 'cron_checkup_protected', in_array( $hook, $core, true ), $hook );
}

/**
 * Installed plugins and themes by folder, used to name the owner of a callback file.
 *
 * @return array{plugins: array, themes: array}
 */
function cron_checkup_installed() {
	static $installed = null;
	if ( null !== $installed ) {
		return $installed;
	}

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$installed = array(
		'plugins' => array(),
		'themes'  => array(),
	);
	foreach ( get_plugins() as $file => $data ) {
		$slug = false === strpos( $file, '/' ) ? basename( $file, '.php' ) : dirname( $file );

		$installed['plugins'][ $slug ] = array(
			'label'    => '' !== $data['Name'] ? $data['Name'] : $slug,
			'inactive' => ! is_plugin_active( $file ),
			'domain'   => isset( $data['TextDomain'] ) ? (string) $data['TextDomain'] : '',
		);
	}
	foreach ( wp_get_themes() as $stylesheet => $theme ) {
		$installed['themes'][ $stylesheet ] = (string) $theme->get( 'Name' );
	}

	return $installed;
}

/**
 * The file a callback is defined in, or '' when it can't be told.
 *
 * @param mixed $callback Any callable.
 * @return string
 */
function cron_checkup_callback_file( $callback ) {
	try {
		if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
			$callback = explode( '::', $callback, 2 );
		}
		if ( is_array( $callback ) && 2 === count( $callback ) ) {
			$reflection = new ReflectionMethod( $callback[0], (string) $callback[1] );
		} elseif ( is_object( $callback ) && ! $callback instanceof Closure ) {
			$reflection = new ReflectionMethod( $callback, '__invoke' );
		} elseif ( is_string( $callback ) || $callback instanceof Closure ) {
			$reflection = new ReflectionFunction( $callback );
		} else {
			return '';
		}
		return (string) $reflection->getFileName();
	} catch ( ReflectionException $e ) {
		return '';
	}
}

/**
 * Best guess at where an event comes from: the file of its first action, or
 * for an event with no action, its hook name matched to an installed plugin.
 *
 * @param string $hook      Event hook.
 * @param array  $callbacks Callables attached to the hook.
 * @return array{label: string, kind: string} Kind is core, plugin, inactive, theme or unknown.
 */
function cron_checkup_source( $hook, $callbacks ) {
	$installed = cron_checkup_installed();
	$source    = array(
		'label' => __( 'Unknown, possibly a removed plugin', 'cron-checkup' ),
		'kind'  => 'unknown',
	);
	$plugin    = static function ( $slug ) use ( $installed ) {
		$info = $installed['plugins'][ $slug ];
		return array(
			/* translators: %s: plugin name. */
			'label' => $info['inactive'] ? sprintf( __( '%s (inactive)', 'cron-checkup' ), $info['label'] ) : $info['label'],
			'kind'  => $info['inactive'] ? 'inactive' : 'plugin',
		);
	};

	$file = $callbacks ? wp_normalize_path( cron_checkup_callback_file( $callbacks[0] ) ) : '';
	$dirs = array(
		'plugin' => trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) ),
		'mu'     => trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) ),
		'theme'  => trailingslashit( wp_normalize_path( get_theme_root() ) ),
		'core'   => wp_normalize_path( ABSPATH ),
	);

	if ( cron_checkup_is_core( $hook ) ) {
		$source = array(
			'label' => __( 'WordPress', 'cron-checkup' ),
			'kind'  => 'core',
		);
	} elseif ( '' !== $file && 0 === strpos( $file, $dirs['plugin'] ) ) {
		$slug   = strtok( substr( $file, strlen( $dirs['plugin'] ) ), '/' );
		$slug   = isset( $installed['plugins'][ $slug ] ) ? $slug : basename( $slug, '.php' );
		$source = isset( $installed['plugins'][ $slug ] ) ? $plugin( $slug ) : array(
			'label' => $slug,
			'kind'  => 'plugin',
		);
	} elseif ( '' !== $file && 0 === strpos( $file, $dirs['mu'] ) ) {
		$source = array(
			/* translators: %s: file name of a must-use plugin. */
			'label' => sprintf( __( 'Must-use plugin: %s', 'cron-checkup' ), basename( $file ) ),
			'kind'  => 'plugin',
		);
	} elseif ( '' !== $file && 0 === strpos( $file, $dirs['theme'] ) ) {
		$slug   = strtok( substr( $file, strlen( $dirs['theme'] ) ), '/' );
		$source = array(
			'label' => isset( $installed['themes'][ $slug ] ) ? $installed['themes'][ $slug ] : $slug,
			'kind'  => 'theme',
		);
	} elseif ( '' !== $file && 0 === strpos( $file, $dirs['core'] ) && preg_match( '#/wp-(includes|admin)/#', $file ) ) {
		$source = array(
			'label' => __( 'WordPress', 'cron-checkup' ),
			'kind'  => 'core',
		);
	} elseif ( ! $callbacks ) {
		// No action to follow, so match the hook name against plugin folders and text domains, longest first.
		$lower = strtolower( ltrim( $hook, '_' ) );
		$best  = '';
		foreach ( $installed['plugins'] as $slug => $info ) {
			foreach ( array_unique( array( $slug, $info['domain'] ) ) as $prefix ) {
				$prefix = strtolower( trim( $prefix, ' _-' ) );
				foreach ( array_unique( array( $prefix, str_replace( '-', '_', $prefix ) ) ) as $candidate ) {
					if ( strlen( $candidate ) >= 3 && 0 === strpos( $lower, $candidate ) && strlen( $candidate ) > strlen( $best ) ) {
						$best   = $candidate;
						$source = $plugin( $slug );
					}
				}
			}
		}
	}

	/**
	 * Filters the guessed source of a scheduled event.
	 *
	 * @param array  $source    Keys: label (string), kind (core, plugin, inactive, theme or unknown).
	 * @param string $hook      Event hook.
	 * @param array  $callbacks Callables attached to the hook.
	 */
	$source = apply_filters( 'cron_checkup_source', $source, $hook, $callbacks );

	return array(
		'label' => isset( $source['label'] ) ? (string) $source['label'] : '',
		'kind'  => isset( $source['kind'] ) ? sanitize_key( $source['kind'] ) : 'unknown',
	);
}

/**
 * The callables attached to a hook, in the order they would run.
 *
 * @param string $hook Event hook.
 * @return array
 */
function cron_checkup_callbacks( $hook ) {
	global $wp_filter;

	$callbacks = array();
	if ( isset( $wp_filter[ $hook ] ) && $wp_filter[ $hook ] instanceof WP_Hook ) {
		ksort( $wp_filter[ $hook ]->callbacks );
		foreach ( $wp_filter[ $hook ]->callbacks as $priority ) {
			foreach ( $priority as $item ) {
				$callbacks[] = $item['function'];
			}
		}
	}
	return $callbacks;
}

/**
 * Every scheduled event, soonest first, with its status and likely source.
 *
 * @return array[] Each item: time, hook, sig, args, schedule, interval, callbacks, source, status, protected.
 */
function cron_checkup_events() {
	$crons = _get_cron_array();
	$now   = time();
	$limit = cron_checkup_thresholds();
	$items = array();

	foreach ( (array) $crons as $time => $hooks ) {
		foreach ( (array) $hooks as $hook => $events ) {
			$callbacks = cron_checkup_callbacks( (string) $hook );
			foreach ( (array) $events as $sig => $event ) {
				$overdue = $now - (int) $time;
				$items[] = array(
					'time'      => (int) $time,
					'hook'      => (string) $hook,
					'sig'       => (string) $sig,
					'args'      => isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array(),
					'schedule'  => isset( $event['schedule'] ) && is_string( $event['schedule'] ) ? $event['schedule'] : '',
					'interval'  => isset( $event['interval'] ) ? (int) $event['interval'] : 0,
					'callbacks' => count( $callbacks ),
					'source'    => cron_checkup_source( (string) $hook, $callbacks ),
					'status'    => $overdue > $limit['missed'] ? 'missed' : ( $overdue > $limit['late'] ? 'late' : 'ok' ),
					'protected' => cron_checkup_is_core( (string) $hook ),
				);
			}
		}
	}

	return $items;
}

/**
 * Find one scheduled event by its time, hook and argument signature.
 *
 * @param int    $time Timestamp.
 * @param string $hook Event hook.
 * @param string $sig  md5 of the serialized arguments, as WordPress stores it.
 * @return array|null Keys: args, schedule, interval.
 */
function cron_checkup_find( $time, $hook, $sig ) {
	$crons = _get_cron_array();
	if ( ! isset( $crons[ $time ][ $hook ][ $sig ] ) || ! is_array( $crons[ $time ][ $hook ][ $sig ] ) ) {
		return null;
	}
	$event = $crons[ $time ][ $hook ][ $sig ];
	return array(
		'args'     => isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array(),
		'schedule' => isset( $event['schedule'] ) && is_string( $event['schedule'] ) ? $event['schedule'] : '',
		'interval' => isset( $event['interval'] ) ? (int) $event['interval'] : 0,
	);
}

/**
 * "Every hour" for a recurring event, "Once" for a single one.
 *
 * @param string $schedule Schedule name, or '' for a single event.
 * @param int    $interval Interval in seconds.
 * @return string
 */
function cron_checkup_schedule_label( $schedule, $interval ) {
	if ( '' === $schedule ) {
		return __( 'Once', 'cron-checkup' );
	}
	$schedules = wp_get_schedules();
	if ( isset( $schedules[ $schedule ]['display'] ) ) {
		return (string) $schedules[ $schedule ]['display'];
	}
	/* translators: %s: length of time such as "2 hours". */
	return sprintf( __( 'Every %s', 'cron-checkup' ), human_time_diff( 0, max( 1, $interval ) ) );
}


/**
 * Read and check the event sent by a button: nonce first, then capability.
 *
 * @param string $action admin-post action, also the nonce prefix.
 * @return array{time: int, hook: string, sig: string}
 */
function cron_checkup_request_event( $action ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Hook names are arbitrary strings; the nonce below is tied to this exact event and the values are only used as array keys.
	$hook = isset( $_POST['hook'] ) && is_scalar( $_POST['hook'] ) ? (string) wp_unslash( $_POST['hook'] ) : '';
	$sig  = isset( $_POST['sig'] ) && is_scalar( $_POST['sig'] ) ? sanitize_key( wp_unslash( $_POST['sig'] ) ) : '';
	$time = isset( $_POST['time'] ) && is_scalar( $_POST['time'] ) ? absint( $_POST['time'] ) : 0;
	// phpcs:enable

	check_admin_referer( $action . '_' . $time . '_' . $hook . '_' . $sig );

	if ( ! current_user_can( cron_checkup_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cron-checkup' ), '', array( 'response' => 403 ) );
	}

	return array(
		'time' => $time,
		'hook' => $hook,
		'sig'  => $sig,
	);
}

/**
 * Go back to the screen with a result message.
 *
 * @param string $result Result code.
 * @param string $hook   Event hook.
 */
function cron_checkup_redirect( $result, $hook ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only keeps the list view the button was pressed on.
	$view = isset( $_POST['view'] ) && is_scalar( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : '';
	$args = array(
		'cron_checkup' => $result,
		'hook'         => $hook,
	);
	if ( in_array( $view, array( 'overdue', 'orphan' ), true ) ) {
		$args['view'] = $view;
	}
	wp_safe_redirect( cron_checkup_page_url( $args ) );
	exit;
}

/**
 * Run one event now, the same way wp-cron.php does: move a recurring event to
 * its next run (or drop a single one) first, then call its actions.
 */
function cron_checkup_handle_run() {
	$request = cron_checkup_request_event( 'cron_checkup_run' );
	$event   = cron_checkup_find( $request['time'], $request['hook'], $request['sig'] );

	if ( null === $event ) {
		cron_checkup_redirect( 'missing', $request['hook'] );
	}
	if ( ! has_action( $request['hook'] ) ) {
		cron_checkup_redirect( 'noaction', $request['hook'] );
	}

	if ( '' !== $event['schedule'] ) {
		wp_reschedule_event( $request['time'], $event['schedule'], $request['hook'], $event['args'] );
	}
	wp_unschedule_event( $request['time'], $request['hook'], $event['args'] );

	try {
		do_action_ref_array( $request['hook'], $event['args'] );
	} catch ( Throwable $error ) {
		cron_checkup_redirect( 'failed', $request['hook'] );
	}

	/**
	 * Fires after an event is run from the Cron Checkup screen.
	 *
	 * @param string $hook Event hook.
	 * @param array  $args Event arguments.
	 */
	do_action( 'cron_checkup_ran', $request['hook'], $event['args'] );

	cron_checkup_redirect( 'ran', $request['hook'] );
}
add_action( 'admin_post_cron_checkup_run', 'cron_checkup_handle_run' );

/**
 * Remove one event that has no action attached. WordPress's own events and
 * events that something still handles are never removed.
 */
function cron_checkup_handle_remove() {
	$request = cron_checkup_request_event( 'cron_checkup_remove' );
	$event   = cron_checkup_find( $request['time'], $request['hook'], $request['sig'] );

	if ( null === $event ) {
		cron_checkup_redirect( 'missing', $request['hook'] );
	}
	if ( cron_checkup_is_core( $request['hook'] ) || has_action( $request['hook'] ) ) {
		cron_checkup_redirect( 'protected', $request['hook'] );
	}

	$done = wp_unschedule_event( $request['time'], $request['hook'], $event['args'] );
	if ( true !== $done ) {
		cron_checkup_redirect( 'missing', $request['hook'] );
	}

	$removed = get_option( CRON_CHECKUP_REMOVED, array() );
	$removed = is_array( $removed ) ? $removed : array();

	$removed[ $request['hook'] . '|' . $request['sig'] ] = array(
		'hook'     => $request['hook'],
		'args'     => $event['args'],
		'schedule' => $event['schedule'],
		'interval' => $event['interval'],
		'time'     => time(),
	);
	// Keep the 50 most recent, newest last.
	$removed = array_slice( $removed, -50, null, true );
	update_option( CRON_CHECKUP_REMOVED, $removed, false );

	/**
	 * Fires after an event with no action is removed from the Cron Checkup screen.
	 *
	 * @param string $hook Event hook.
	 * @param array  $args Event arguments.
	 */
	do_action( 'cron_checkup_removed', $request['hook'], $event['args'] );

	cron_checkup_redirect( 'removed', $request['hook'] );
}
add_action( 'admin_post_cron_checkup_remove', 'cron_checkup_handle_remove' );

/**
 * Schedule a removed event again, on its old schedule when that still exists.
 * Only events removed from this screen can be put back.
 */
function cron_checkup_handle_restore() {
	$request = cron_checkup_request_event( 'cron_checkup_restore' );
	$key     = $request['hook'] . '|' . $request['sig'];
	$removed = get_option( CRON_CHECKUP_REMOVED, array() );
	$removed = is_array( $removed ) ? $removed : array();

	if ( ! isset( $removed[ $key ] ) || ! is_array( $removed[ $key ] ) ) {
		cron_checkup_redirect( 'missing', $request['hook'] );
	}

	$item = $removed[ $key ];
	$args = isset( $item['args'] ) && is_array( $item['args'] ) ? $item['args'] : array();
	$next = time() + MINUTE_IN_SECONDS;

	if ( ! empty( $item['schedule'] ) && array_key_exists( (string) $item['schedule'], wp_get_schedules() ) ) {
		$done = wp_next_scheduled( $request['hook'], $args ) ? true : wp_schedule_event( $next, (string) $item['schedule'], $request['hook'], $args );
	} else {
		$done = wp_next_scheduled( $request['hook'], $args ) ? true : wp_schedule_single_event( $next, $request['hook'], $args );
	}
	if ( true !== $done ) {
		cron_checkup_redirect( 'unchanged', $request['hook'] );
	}

	unset( $removed[ $key ] );
	update_option( CRON_CHECKUP_REMOVED, $removed, false );

	/**
	 * Fires after a removed event is scheduled again from the Cron Checkup screen.
	 *
	 * @param string $hook Event hook.
	 * @param array  $args Event arguments.
	 */
	do_action( 'cron_checkup_restored', $request['hook'], $args );

	cron_checkup_redirect( 'restored', $request['hook'] );
}
add_action( 'admin_post_cron_checkup_restore', 'cron_checkup_handle_restore' );

/**
 * Point the Site Health scheduled events warning at this screen.
 *
 * @param array $result Site Health test result.
 * @return array
 */
function cron_checkup_site_health_action( $result ) {
	if ( ! is_array( $result ) || ! isset( $result['test'], $result['status'] ) || 'scheduled_events' !== $result['test'] || 'good' === $result['status'] ) {
		return $result;
	}
	if ( ! current_user_can( cron_checkup_capability() ) ) {
		return $result;
	}

	$result['actions'] = '<p><a href="' . esc_url( cron_checkup_page_url( array( 'view' => 'overdue' ) ) ) . '">' . esc_html__( 'See every late and missed event, and run or remove it', 'cron-checkup' ) . '</a></p>' . ( isset( $result['actions'] ) ? (string) $result['actions'] : '' );
	return $result;
}
add_filter( 'site_status_test_result', 'cron_checkup_site_health_action' );

/**
 * Link to the screen from the Plugins list.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function cron_checkup_action_links( $links ) {
	if ( current_user_can( cron_checkup_capability() ) ) {
		array_unshift( $links, '<a href="' . esc_url( cron_checkup_page_url() ) . '">' . esc_html__( 'Check cron', 'cron-checkup' ) . '</a>' );
	}
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'cron_checkup_action_links' );

if ( is_admin() ) {
	require_once __DIR__ . '/includes/screen.php';
}
