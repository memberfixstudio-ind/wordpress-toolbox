<?php
/**
 * Tools → Cron Checkup: the summary, the list of events and the removed list.
 *
 * @package CronCheckup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Add Tools → Cron Checkup, with its CSS and JavaScript on that screen only.
 */
function cron_checkup_menu() {
	$hook = add_management_page(
		__( 'Cron Checkup', 'cron-checkup' ),
		__( 'Cron Checkup', 'cron-checkup' ),
		cron_checkup_capability(),
		CRON_CHECKUP_PAGE,
		'cron_checkup_render_page'
	);

	if ( $hook ) {
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook_suffix ) use ( $hook ) {
				if ( $hook_suffix !== $hook ) {
					return;
				}
				wp_enqueue_style( 'cron-checkup', CRON_CHECKUP_URL . 'assets/cron-checkup.css', array(), CRON_CHECKUP_VERSION );
				wp_enqueue_script(
					'cron-checkup',
					CRON_CHECKUP_URL . 'assets/cron-checkup.js',
					array(),
					CRON_CHECKUP_VERSION,
					array(
						'strategy'  => 'defer',
						'in_footer' => true,
					)
				);
			}
		);
	}
}
add_action( 'admin_menu', 'cron_checkup_menu' );

/**
 * Show the result of the last action.
 */
function cron_checkup_result_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
	$result = isset( $_GET['cron_checkup'] ) ? sanitize_key( wp_unslash( $_GET['cron_checkup'] ) ) : '';
	$hook   = isset( $_GET['hook'] ) ? sanitize_text_field( wp_unslash( $_GET['hook'] ) ) : '';
	// phpcs:enable

	$messages = array(
		/* translators: %s: event hook name. */
		'ran'       => array( 'success', __( '%s ran just now. If it repeats, its next run is shown below.', 'cron-checkup' ) ),
		/* translators: %s: event hook name. */
		'failed'    => array( 'error', __( '%s stopped with an error while running. Check your PHP error log for the details.', 'cron-checkup' ) ),
		/* translators: %s: event hook name. */
		'removed'   => array( 'success', __( '%s is no longer scheduled. You can put it back under "Removed from here".', 'cron-checkup' ) ),
		/* translators: %s: event hook name. */
		'restored'  => array( 'success', __( '%s is scheduled again and runs in about a minute.', 'cron-checkup' ) ),
		/* translators: %s: event hook name. */
		'unchanged' => array( 'warning', __( '%s could not be scheduled again. A very similar event may already be waiting to run.', 'cron-checkup' ) ),
		/* translators: %s: event hook name. */
		'missing'   => array( 'warning', __( '%s could not be found. It may have just run or been changed by something else.', 'cron-checkup' ) ),
		/* translators: %s: event hook name. */
		'noaction'  => array( 'warning', __( '%s has no action attached, so there is nothing to run.', 'cron-checkup' ) ),
		/* translators: %s: event hook name. */
		'protected' => array( 'warning', __( '%s belongs to WordPress or still has an action attached, so it was left as it is.', 'cron-checkup' ) ),
	);

	if ( ! isset( $messages[ $result ] ) ) {
		return;
	}

	wp_admin_notice(
		sprintf( esc_html( $messages[ $result ][1] ), '<code>' . esc_html( $hook ) . '</code>' ),
		array(
			'type'        => $messages[ $result ][0],
			'dismissible' => true,
		)
	);
}

/**
 * Render one POST button for an event.
 *
 * @param string $action admin-post action, also the nonce prefix.
 * @param int    $time   Event timestamp.
 * @param string $hook   Event hook.
 * @param string $sig    Argument signature.
 * @param string $label  Visible button text.
 * @param string $view   List view to come back to.
 * @param string $class  Button classes.
 */
function cron_checkup_button( $action, $time, $hook, $sig, $label, $view, $class = 'button' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cc-action">';
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	echo '<input type="hidden" name="time" value="' . esc_attr( (string) $time ) . '">';
	echo '<input type="hidden" name="hook" value="' . esc_attr( $hook ) . '">';
	echo '<input type="hidden" name="sig" value="' . esc_attr( $sig ) . '">';
	echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
	wp_nonce_field( $action . '_' . $time . '_' . $hook . '_' . $sig );
	// Keep the visible text first in the accessible name (WCAG 2.5.3, Label in Name).
	echo '<button type="submit" class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label . ': ' . $hook ) . '">' . esc_html( $label ) . '</button>';
	echo '</form>';
}

/**
 * A short, readable preview of an event's arguments.
 *
 * @param array $args Event arguments.
 * @return string
 */
function cron_checkup_args_preview( $args ) {
	if ( ! $args ) {
		return '';
	}
	$json = (string) wp_json_encode( array_values( $args ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
	return strlen( $json ) > 80 ? substr( $json, 0, 77 ) . '…' : $json;
}

/**
 * Render Tools → Cron Checkup.
 */
function cron_checkup_render_page() {
	if ( ! current_user_can( cron_checkup_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'cron-checkup' ), '', array( 'response' => 403 ) );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
	$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
	$view = in_array( $view, array( 'overdue', 'orphan' ), true ) ? $view : 'all';

	$now       = time();
	$events    = cron_checkup_events();
	$overdue   = array_values( array_filter( $events, static function ( $e ) { return 'ok' !== $e['status']; } ) );
	$missed    = array_filter( $overdue, static function ( $e ) { return 'missed' === $e['status']; } );
	$orphans   = array_values( array_filter( $events, static function ( $e ) { return 0 === $e['callbacks']; } ) );
	$repeating = count( array_filter( $events, static function ( $e ) { return '' !== $e['schedule']; } ) );
	$shown     = 'overdue' === $view ? $overdue : ( 'orphan' === $view ? $orphans : $events );
	$removed   = get_option( CRON_CHECKUP_REMOVED, array() );
	$removed   = is_array( $removed ) ? array_reverse( $removed, true ) : array();

	if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
		$runner = array( __( 'Server cron', 'cron-checkup' ), __( 'DISABLE_WP_CRON is on, so your server must call wp-cron.php on a schedule.', 'cron-checkup' ) );
	} elseif ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) {
		$runner = array( __( 'Alternate cron', 'cron-checkup' ), __( 'Runs on page visits through a redirect (ALTERNATE_WP_CRON).', 'cron-checkup' ) );
	} else {
		$runner = array( __( 'Page visits', 'cron-checkup' ), __( 'Runs when someone visits the site, so a quiet site runs events late.', 'cron-checkup' ) );
	}

	echo '<div class="wrap cc-wrap">';
	echo '<h1>' . esc_html__( 'Cron Checkup', 'cron-checkup' ) . '</h1>';
	echo '<hr class="wp-header-end">';
	cron_checkup_result_notice();

	echo '<p class="cc-intro">' . esc_html__( 'WordPress and your plugins schedule tasks such as update checks, emails, backups and renewals. Here is every scheduled event, where it comes from and whether it ran on time. Events with no action attached are usually left behind by plugins that were removed.', 'cron-checkup' ) . '</p>';

	$overdue_state = $missed ? 'is-bad' : ( $overdue ? 'is-warn' : 'is-good' );
	if ( $overdue ) {
		/* translators: %s: length of time such as "3 hours". */
		$overdue_note = sprintf( __( 'The oldest is %s late', 'cron-checkup' ), human_time_diff( $overdue[0]['time'], $now ) );
	} else {
		$overdue_note = __( 'Everything is on time', 'cron-checkup' );
	}

	echo '<ul class="cc-stats">';
	echo '<li class="cc-stat"><span class="cc-stat-label">' . esc_html__( 'Scheduled events', 'cron-checkup' ) . '</span><span class="cc-stat-number">' . esc_html( number_format_i18n( count( $events ) ) ) . '</span>';
	/* translators: 1: number of repeating events, 2: number of one-off events. */
	echo '<span class="cc-stat-note">' . esc_html( sprintf( __( '%1$s repeating, %2$s one-off', 'cron-checkup' ), number_format_i18n( $repeating ), number_format_i18n( count( $events ) - $repeating ) ) ) . '</span></li>';
	echo '<li class="cc-stat ' . esc_attr( $overdue_state ) . '"><span class="cc-stat-label">' . esc_html__( 'Late or missed', 'cron-checkup' ) . '</span><span class="cc-stat-number">' . esc_html( number_format_i18n( count( $overdue ) ) ) . '</span>';
	echo '<span class="cc-stat-note">' . esc_html( $overdue_note ) . '</span></li>';
	echo '<li class="cc-stat ' . ( $orphans ? 'is-warn' : '' ) . '"><span class="cc-stat-label">' . esc_html__( 'No action attached', 'cron-checkup' ) . '</span><span class="cc-stat-number">' . esc_html( number_format_i18n( count( $orphans ) ) ) . '</span>';
	echo '<span class="cc-stat-note">' . esc_html( $orphans ? __( 'Likely left by removed plugins', 'cron-checkup' ) : __( 'Every event has an action', 'cron-checkup' ) ) . '</span></li>';
	echo '<li class="cc-stat"><span class="cc-stat-label">' . esc_html__( 'How cron runs', 'cron-checkup' ) . '</span><span class="cc-stat-number cc-stat-word">' . esc_html( $runner[0] ) . '</span>';
	echo '<span class="cc-stat-note">' . esc_html( $runner[1] ) . '</span></li>';
	echo '</ul>';

	$views = array(
		'all'     => array( __( 'All', 'cron-checkup' ), count( $events ) ),
		'overdue' => array( __( 'Late or missed', 'cron-checkup' ), count( $overdue ) ),
		'orphan'  => array( __( 'No action', 'cron-checkup' ), count( $orphans ) ),
	);
	echo '<h2 id="cc-events-heading">' . esc_html__( 'Scheduled events', 'cron-checkup' ) . '</h2>';
	echo '<ul class="subsubsub cc-views">';
	$links = array();
	foreach ( $views as $key => $item ) {
		$url     = cron_checkup_page_url( 'all' === $key ? array() : array( 'view' => $key ) );
		$current = $key === $view ? ' class="current" aria-current="page"' : '';
		$links[] = '<li><a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html( $item[0] ) . ' <span class="count">(' . esc_html( number_format_i18n( $item[1] ) ) . ')</span></a>';
	}
	echo implode( ' |</li>', $links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
	echo '</ul>';

	if ( ! $shown ) {
		$empty = array(
			'all'     => __( 'Nothing is scheduled. That is unusual: WordPress schedules its own update checks as soon as someone visits the site.', 'cron-checkup' ),
			'overdue' => __( 'No event is late. Everything ran on time.', 'cron-checkup' ),
			'orphan'  => __( 'Every scheduled event has an action attached. Nothing to tidy up here.', 'cron-checkup' ),
		);
		echo '<p class="cc-empty">' . esc_html( $empty[ $view ] ) . '</p>';
	} else {
		echo '<table class="widefat striped cc-table" aria-labelledby="cc-events-heading"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Event', 'cron-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Likely from', 'cron-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Next run', 'cron-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Repeats', 'cron-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'cron-checkup' ) . '</th>';
		echo '<th scope="col" class="cc-col-action"><span class="screen-reader-text">' . esc_html__( 'Action', 'cron-checkup' ) . '</span></th>';
		echo '</tr></thead><tbody>';

		foreach ( $shown as $event ) {
			$args = cron_checkup_args_preview( $event['args'] );
			if ( 'ok' === $event['status'] ) {
				/* translators: %s: length of time such as "5 mins". */
				$when  = $event['time'] <= $now ? __( 'Due now', 'cron-checkup' ) : sprintf( __( 'In %s', 'cron-checkup' ), human_time_diff( $now, $event['time'] ) );
				$state = array( 'ok', __( 'On time', 'cron-checkup' ) );
			} else {
				/* translators: %s: length of time such as "3 hours". */
				$when  = sprintf( __( '%s late', 'cron-checkup' ), human_time_diff( $event['time'], $now ) );
				$state = 'missed' === $event['status'] ? array( 'missed', __( 'Missed', 'cron-checkup' ) ) : array( 'late', __( 'Late', 'cron-checkup' ) );
			}

			echo '<tr>';
			echo '<td class="cc-name"><code>' . esc_html( $event['hook'] ) . '</code>';
			if ( '' !== $args ) {
				echo '<span class="cc-args"><span class="screen-reader-text">' . esc_html__( 'Arguments:', 'cron-checkup' ) . ' </span>' . esc_html( $args ) . '</span>';
			}
			echo '</td>';
			echo '<td><span class="cc-source cc-source-' . esc_attr( $event['source']['kind'] ) . '">' . esc_html( $event['source']['label'] ) . '</span></td>';
			echo '<td class="cc-when"><time datetime="' . esc_attr( gmdate( 'c', $event['time'] ) ) . '" title="' . esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $event['time'] ) ) . '">' . esc_html( $when ) . '</time></td>';
			echo '<td class="cc-nowrap">' . esc_html( cron_checkup_schedule_label( $event['schedule'], $event['interval'] ) ) . '</td>';
			echo '<td class="cc-nowrap"><span class="cc-state cc-state-' . esc_attr( $state[0] ) . '">' . esc_html( $state[1] ) . '</span>';
			if ( 0 === $event['callbacks'] ) {
				echo ' <span class="cc-state cc-state-orphan">' . esc_html__( 'No action', 'cron-checkup' ) . '</span>';
			}
			echo '</td><td class="cc-col-action">';
			if ( $event['callbacks'] ) {
				cron_checkup_button( 'cron_checkup_run', $event['time'], $event['hook'], $event['sig'], __( 'Run now', 'cron-checkup' ), $view );
			} elseif ( $event['protected'] ) {
				echo '<span class="cc-locked">' . esc_html__( 'Kept for WordPress', 'cron-checkup' ) . '</span>';
			} else {
				cron_checkup_button( 'cron_checkup_remove', $event['time'], $event['hook'], $event['sig'], __( 'Remove', 'cron-checkup' ), $view );
			}
			echo '</td></tr>';
		}

		echo '</tbody></table>';
		echo '<p class="cc-hint cc-footnote">' . esc_html__( '"No action" means nothing in wp-admin handles the event. A few plugins only attach their action while cron runs, so check the source before you remove an event you don\'t recognise.', 'cron-checkup' ) . '</p>';
	}

	if ( $removed ) {
		echo '<h2 id="cc-removed-heading">' . esc_html__( 'Removed from here', 'cron-checkup' ) . '</h2>';
		echo '<p class="cc-hint">' . esc_html__( 'If something stops working after a removal, put the event back. It is scheduled again on its old schedule.', 'cron-checkup' ) . '</p>';
		echo '<table class="widefat striped cc-table" aria-labelledby="cc-removed-heading"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Event', 'cron-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Repeated', 'cron-checkup' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Removed', 'cron-checkup' ) . '</th>';
		echo '<th scope="col" class="cc-col-action"><span class="screen-reader-text">' . esc_html__( 'Action', 'cron-checkup' ) . '</span></th>';
		echo '</tr></thead><tbody>';

		foreach ( $removed as $key => $item ) {
			if ( ! is_array( $item ) || empty( $item['hook'] ) ) {
				continue;
			}
			$hook = (string) $item['hook'];
			$sig  = substr( (string) $key, strlen( $hook ) + 1 );
			$time = isset( $item['time'] ) ? (int) $item['time'] : 0;
			$args = cron_checkup_args_preview( isset( $item['args'] ) && is_array( $item['args'] ) ? $item['args'] : array() );

			echo '<tr><td class="cc-name"><code>' . esc_html( $hook ) . '</code>';
			if ( '' !== $args ) {
				echo '<span class="cc-args"><span class="screen-reader-text">' . esc_html__( 'Arguments:', 'cron-checkup' ) . ' </span>' . esc_html( $args ) . '</span>';
			}
			echo '</td>';
			echo '<td>' . esc_html( cron_checkup_schedule_label( isset( $item['schedule'] ) ? (string) $item['schedule'] : '', isset( $item['interval'] ) ? (int) $item['interval'] : 0 ) ) . '</td>';
			echo '<td>' . ( $time ? '<time datetime="' . esc_attr( gmdate( 'c', $time ) ) . '">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) . '</time>' : '' ) . '</td>';
			echo '<td class="cc-col-action">';
			cron_checkup_button( 'cron_checkup_restore', $time, $hook, $sig, __( 'Put back', 'cron-checkup' ), $view );
			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	echo '</div>';
}
