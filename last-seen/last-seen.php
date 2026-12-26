<?php
/**
 * Plugin Name:       Last Seen
 * Plugin URI:        https://github.com/memberfixstudio-ind/wordpress-toolbox/tree/main/last-seen
 * Description:       See when each person last used your site, not just when they last typed a password. Sort and filter the Users screen by activity, spot members who have gone quiet and export them as CSV. No settings.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Rohan Salave
 * Author URI:        https://www.linkedin.com/in/rohan-salave-362475189/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       last-seen
 * Domain Path:       /languages
 *
 * @package LastSeen
 */

defined( 'ABSPATH' ) || exit;

define( 'LAST_SEEN_VERSION', '1.0.0' );
define( 'LAST_SEEN_URL', plugin_dir_url( __FILE__ ) );

/**
 * User meta key for the last time someone used the site (Unix timestamp, UTC).
 */
const LAST_SEEN_META = 'last_seen_at';

/**
 * User meta key for the last time someone logged in with their password.
 */
const LAST_SEEN_LOGIN_META = 'last_seen_login';

/**
 * Option holding the time tracking started on this site.
 */
const LAST_SEEN_SINCE_OPTION = 'last_seen_since';

/**
 * Filters the Users screen understands, as `?last_seen=`.
 */
const LAST_SEEN_FILTERS = array( 'week', 'month', 'away', 'never' );

/**
 * Load translations shipped in /languages.
 */
function last_seen_load_textdomain() {
	load_plugin_textdomain( 'last-seen', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'last_seen_load_textdomain' );

/**
 * Capability needed to see activity, filter by it and export it.
 *
 * @return string
 */
function last_seen_capability() {
	/**
	 * Filters the capability needed to see Last Seen data.
	 *
	 * @param string $capability Default 'list_users', the capability that opens Users → All Users.
	 */
	return (string) apply_filters( 'last_seen_capability', 'list_users' );
}

/**
 * Whether the current person may see activity data.
 *
 * @return bool
 */
function last_seen_can_view() {
	return current_user_can( last_seen_capability() );
}

/**
 * After how many days without a visit someone counts as "away".
 *
 * @return int
 */
function last_seen_away_days() {
	/**
	 * Filters how many days without a visit mark someone as away.
	 *
	 * @param int $days Default 90.
	 */
	return max( 1, (int) apply_filters( 'last_seen_away_days', 90 ) );
}

/**
 * When tracking started on this site. Set on activation, or on first use
 * after a network activation.
 *
 * @return int Unix timestamp.
 */
function last_seen_since() {
	$since = (int) get_option( LAST_SEEN_SINCE_OPTION, 0 );
	if ( $since <= 0 ) {
		$since = time();
		add_option( LAST_SEEN_SINCE_OPTION, $since, '', false );
	}
	return $since;
}

/*
 * ---------------------------------------------------------------------------
 * Recording
 * ---------------------------------------------------------------------------
 */

/**
 * Whether activity should be recorded for a user.
 *
 * @param int $user_id User ID.
 * @return bool
 */
function last_seen_should_track( $user_id ) {
	/**
	 * Filters whether Last Seen records activity for a user.
	 *
	 * @param bool $track   Default true.
	 * @param int  $user_id User ID.
	 */
	return (bool) apply_filters( 'last_seen_track_user', true, $user_id );
}

/**
 * Save a timestamp and tell anyone listening.
 *
 * @param int    $user_id User ID.
 * @param int    $time    Unix timestamp.
 * @param string $context 'login' or 'activity'.
 */
function last_seen_record( $user_id, $time, $context ) {
	update_user_meta( $user_id, LAST_SEEN_META, $time );
	if ( 'login' === $context ) {
		update_user_meta( $user_id, LAST_SEEN_LOGIN_META, $time );
	}

	/**
	 * Fires after Last Seen saves a visit or a login.
	 *
	 * @param int    $user_id User ID.
	 * @param int    $time    Unix timestamp.
	 * @param string $context 'login' or 'activity'.
	 */
	do_action( 'last_seen_recorded', $user_id, $time, $context );
}

/**
 * Record a password login.
 *
 * @param string  $user_login Username.
 * @param WP_User $user       User who logged in.
 */
function last_seen_on_login( $user_login, $user ) {
	if ( $user instanceof WP_User && last_seen_should_track( $user->ID ) ) {
		last_seen_record( $user->ID, time(), 'login' );
	}
}
add_action( 'wp_login', 'last_seen_on_login', 10, 2 );

/**
 * Record that a logged-in person is using the site, at most once per
 * throttle window. "Remember me" keeps people logged in for two weeks, so the
 * login time alone says little about who is still around.
 */
function last_seen_on_request() {
	if ( wp_doing_cron() || ! is_user_logged_in() ) {
		return;
	}

	// An open but idle wp-admin tab sends heartbeats every minute; that isn't a visit.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only read to skip tracking.
	if ( wp_doing_ajax() && isset( $_POST['action'] ) && 'heartbeat' === $_POST['action'] ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( ! last_seen_should_track( $user_id ) ) {
		return;
	}

	/**
	 * Filters how often, at most, a visit is saved for the same person.
	 *
	 * @param int $seconds Default 15 minutes. Minimum 60.
	 */
	$throttle = max( MINUTE_IN_SECONDS, (int) apply_filters( 'last_seen_throttle', 15 * MINUTE_IN_SECONDS ) );
	$now      = time();
	$last     = (int) get_user_meta( $user_id, LAST_SEEN_META, true );

	if ( $now - $last >= $throttle ) {
		last_seen_record( $user_id, $now, 'activity' );
	}
}
add_action( 'init', 'last_seen_on_request', 20 );

/**
 * On activation, fill in the last login of everyone who is signed in right
 * now from the sessions WordPress already keeps, so the column isn't blank
 * on day one.
 */
function last_seen_activate() {
	global $wpdb;

	last_seen_since();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off read of core's session meta.
	$rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", 'session_tokens' )
	);

	foreach ( (array) $rows as $row ) {
		$sessions = maybe_unserialize( $row->meta_value );
		if ( ! is_array( $sessions ) ) {
			continue;
		}

		$latest = 0;
		foreach ( $sessions as $session ) {
			if ( is_array( $session ) && isset( $session['login'] ) ) {
				$latest = max( $latest, (int) $session['login'] );
			}
		}

		$user_id = (int) $row->user_id;
		if ( $latest > 0 && $latest <= time() && '' === get_user_meta( $user_id, LAST_SEEN_META, true ) ) {
			update_user_meta( $user_id, LAST_SEEN_META, $latest );
			update_user_meta( $user_id, LAST_SEEN_LOGIN_META, $latest );
		}
	}
}
register_activation_hook( __FILE__, 'last_seen_activate' );

/*
 * ---------------------------------------------------------------------------
 * Shared display helpers
 * ---------------------------------------------------------------------------
 */

/**
 * Last-seen timestamp for a user, or 0.
 *
 * @param int $user_id User ID.
 * @return int
 */
function last_seen_get( $user_id ) {
	return (int) get_user_meta( $user_id, LAST_SEEN_META, true );
}

/**
 * Bucket a timestamp falls in, used for the coloured dot.
 *
 * @param int $time Unix timestamp or 0.
 * @return string fresh|recent|quiet|away|never
 */
function last_seen_state( $time ) {
	if ( $time <= 0 ) {
		return 'never';
	}
	$age = time() - $time;
	if ( $age <= WEEK_IN_SECONDS ) {
		return 'fresh';
	}
	if ( $age <= 30 * DAY_IN_SECONDS ) {
		return 'recent';
	}
	return $age >= last_seen_away_days() * DAY_IN_SECONDS ? 'away' : 'quiet';
}

/**
 * Full date and time in the site's timezone.
 *
 * @param int $time Unix timestamp.
 * @return string
 */
function last_seen_full_date( $time ) {
	/* translators: 1: date, 2: time. */
	return sprintf( __( '%1$s at %2$s', 'last-seen' ), wp_date( get_option( 'date_format' ), $time ), wp_date( get_option( 'time_format' ), $time ) );
}

/**
 * "3 days ago" inside a <time> element, with the exact date on hover, or a
 * muted "Not since …" when nothing was recorded.
 *
 * @param int $time Unix timestamp or 0.
 * @return string Escaped HTML.
 */
function last_seen_time_html( $time ) {
	$state = last_seen_state( $time );

	if ( 'never' === $state ) {
		return sprintf(
			'<span class="last-seen-time is-never"><span class="last-seen-dot" aria-hidden="true"></span>%s</span>',
			esc_html(
				/* translators: %s: date Last Seen started tracking. */
				sprintf( __( 'No visits since %s', 'last-seen' ), wp_date( get_option( 'date_format' ), last_seen_since() ) )
			)
		);
	}

	$label = ( time() - $time < 2 * MINUTE_IN_SECONDS )
		? __( 'Just now', 'last-seen' )
		/* translators: %s: human-readable time difference, e.g. "3 days". */
		: sprintf( __( '%s ago', 'last-seen' ), human_time_diff( $time ) );

	return sprintf(
		'<span class="last-seen-time is-%1$s"><span class="last-seen-dot" aria-hidden="true"></span><time datetime="%2$s" title="%3$s">%4$s</time></span>',
		esc_attr( $state ),
		esc_attr( gmdate( 'c', $time ) ),
		esc_attr( last_seen_full_date( $time ) ),
		esc_html( $label )
	);
}

/**
 * Active MemberPress memberships and LearnDash courses for a user. Empty
 * when neither plugin is active; never fatal if their APIs change.
 *
 * @param int $user_id User ID.
 * @return array { memberships: string[], courses: int|null }
 */
function last_seen_member_info( $user_id ) {
	$info = array(
		'memberships' => array(),
		'courses'     => null,
	);

	if ( class_exists( 'MeprUser' ) ) {
		try {
			$member = new MeprUser( $user_id );
			$ids    = method_exists( $member, 'active_product_subscriptions' ) ? $member->active_product_subscriptions( 'ids' ) : array();
			foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $product_id ) {
				$title = $product_id ? trim( wp_strip_all_tags( get_the_title( $product_id ) ) ) : '';
				if ( '' !== $title ) {
					$info['memberships'][] = $title;
				}
			}
		} catch ( Throwable $e ) {
			$info['memberships'] = array();
		}
	}

	if ( function_exists( 'learndash_user_get_enrolled_courses' ) ) {
		try {
			$info['courses'] = count( (array) learndash_user_get_enrolled_courses( $user_id, array(), true ) );
		} catch ( Throwable $e ) {
			$info['courses'] = null;
		}
	}

	/**
	 * Filters the membership details shown next to a user's last visit and in the CSV.
	 *
	 * @param array $info    { memberships: string[], courses: int|null }.
	 * @param int   $user_id User ID.
	 */
	$info = apply_filters( 'last_seen_member_info', $info, $user_id );

	return array(
		'memberships' => isset( $info['memberships'] ) ? array_map( 'strval', (array) $info['memberships'] ) : array(),
		'courses'     => isset( $info['courses'] ) && is_numeric( $info['courses'] ) ? max( 0, (int) $info['courses'] ) : null,
	);
}

/**
 * Counts for each activity bucket among this site's users, in one query.
 *
 * @return array { total, week, month, away, never }
 */
function last_seen_counts() {
	global $wpdb;

	$now = time();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- aggregate over user meta, no API for this.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT COUNT(*) AS total,
				SUM( CASE WHEN CAST( ls.meta_value AS UNSIGNED ) >= %d THEN 1 ELSE 0 END ) AS week,
				SUM( CASE WHEN CAST( ls.meta_value AS UNSIGNED ) >= %d THEN 1 ELSE 0 END ) AS month,
				SUM( CASE WHEN CAST( ls.meta_value AS UNSIGNED ) < %d THEN 1 ELSE 0 END ) AS away,
				SUM( CASE WHEN ls.meta_value IS NULL THEN 1 ELSE 0 END ) AS never
			FROM {$wpdb->usermeta} cap
			LEFT JOIN {$wpdb->usermeta} ls ON ls.user_id = cap.user_id AND ls.meta_key = %s
			WHERE cap.meta_key = %s",
			$now - WEEK_IN_SECONDS,
			$now - 30 * DAY_IN_SECONDS,
			$now - last_seen_away_days() * DAY_IN_SECONDS,
			LAST_SEEN_META,
			$wpdb->get_blog_prefix() . 'capabilities'
		),
		ARRAY_A
	);

	$counts = array();
	foreach ( array( 'total', 'week', 'month', 'away', 'never' ) as $key ) {
		$counts[ $key ] = isset( $row[ $key ] ) ? (int) $row[ $key ] : 0;
	}
	return $counts;
}

/**
 * Link to the Users screen filtered by an activity bucket.
 *
 * @param string $filter One of LAST_SEEN_FILTERS.
 * @return string
 */
function last_seen_users_url( $filter ) {
	return add_query_arg(
		array(
			'last_seen' => $filter,
			'orderby'   => 'last_seen',
			'order'     => 'never' === $filter ? 'asc' : 'desc',
		),
		admin_url( 'users.php' )
	);
}

/**
 * The activity filter in the current request, or ''.
 *
 * @return string
 */
function last_seen_current_filter() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
	$filter = isset( $_GET['last_seen'] ) && is_scalar( $_GET['last_seen'] ) ? sanitize_key( wp_unslash( $_GET['last_seen'] ) ) : '';
	return in_array( $filter, LAST_SEEN_FILTERS, true ) ? $filter : '';
}

/**
 * Add the activity filter and sorting to WP_User_Query arguments.
 *
 * @param array  $args    Query arguments.
 * @param string $filter  One of LAST_SEEN_FILTERS, or ''.
 * @param bool   $sort    Whether to order by last visit.
 * @param string $order   ASC or DESC.
 * @return array
 */
function last_seen_apply_query( $args, $filter, $sort, $order ) {
	$now = time();

	switch ( $filter ) {
		case 'week':
		case 'month':
			$clause = array(
				'key'     => LAST_SEEN_META,
				'value'   => $now - ( 'week' === $filter ? WEEK_IN_SECONDS : 30 * DAY_IN_SECONDS ),
				'compare' => '>=',
				'type'    => 'NUMERIC',
			);
			break;
		case 'away':
			$clause = array(
				'key'     => LAST_SEEN_META,
				'value'   => $now - last_seen_away_days() * DAY_IN_SECONDS,
				'compare' => '<',
				'type'    => 'NUMERIC',
			);
			break;
		case 'never':
			$clause = array(
				'key'     => LAST_SEEN_META,
				'compare' => 'NOT EXISTS',
			);
			$sort   = false;
			break;
		default:
			$clause = null;
	}

	if ( $sort && null === $clause ) {
		// Keep people with no visit in the list; they sort as the oldest.
		$clause = array(
			'relation'      => 'OR',
			'last_seen_any' => array(
				'key'     => LAST_SEEN_META,
				'compare' => 'NOT EXISTS',
			),
			'last_seen_sort' => array(
				'key'  => LAST_SEEN_META,
				'type' => 'NUMERIC',
			),
		);
	} elseif ( $sort ) {
		$clause = array( 'last_seen_sort' => $clause );
	}

	if ( null === $clause ) {
		return $args;
	}

	$args['meta_query'] = empty( $args['meta_query'] ) // phpcs:ignore WordPress.DB.SlowDBQuery
		? array( $clause )
		: array(
			'relation' => 'AND',
			$args['meta_query'],
			$clause,
		);

	if ( $sort ) {
		$order           = 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC';
		$args['orderby'] = array(
			'last_seen_sort' => $order,
			'user_login'     => 'ASC',
		);
	}

	return $args;
}

/*
 * ---------------------------------------------------------------------------
 * Users → All Users
 * ---------------------------------------------------------------------------
 */

/**
 * Add the Last seen column after the Role column.
 *
 * @param array $columns Columns.
 * @return array
 */
function last_seen_add_column( $columns ) {
	if ( ! last_seen_can_view() ) {
		return $columns;
	}
	$out = array();
	foreach ( $columns as $key => $label ) {
		$out[ $key ] = $label;
		if ( 'role' === $key ) {
			$out['last_seen'] = __( 'Last seen', 'last-seen' );
		}
	}
	if ( ! isset( $out['last_seen'] ) ) {
		$out['last_seen'] = __( 'Last seen', 'last-seen' );
	}
	return $out;
}
add_filter( 'manage_users_columns', 'last_seen_add_column' );

/**
 * Sort by last visit, newest first on the first click.
 *
 * @param array $columns Sortable columns.
 * @return array
 */
function last_seen_sortable_column( $columns ) {
	$columns['last_seen'] = array( 'last_seen', true );
	return $columns;
}
add_filter( 'manage_users_sortable_columns', 'last_seen_sortable_column' );

/**
 * Column content: last visit, plus membership details when available.
 *
 * @param string $output  Existing output.
 * @param string $column  Column name.
 * @param int    $user_id User ID.
 * @return string
 */
function last_seen_column_content( $output, $column, $user_id ) {
	if ( 'last_seen' !== $column || ! last_seen_can_view() ) {
		return $output;
	}

	$html = last_seen_time_html( last_seen_get( $user_id ) );
	$info = last_seen_member_info( $user_id );
	$tags = array();

	if ( $info['memberships'] ) {
		$tags[] = sprintf(
			'<span class="last-seen-tag is-member" title="%1$s">%2$s</span>',
			esc_attr( implode( ', ', $info['memberships'] ) ),
			esc_html__( 'Active member', 'last-seen' )
		);
	}
	if ( null !== $info['courses'] && $info['courses'] > 0 ) {
		$tags[] = sprintf(
			'<span class="last-seen-tag">%s</span>',
			/* translators: %s: number of courses. */
			esc_html( sprintf( _n( '%s course', '%s courses', $info['courses'], 'last-seen' ), number_format_i18n( $info['courses'] ) ) )
		);
	}
	if ( $tags ) {
		$html .= '<span class="last-seen-tags">' . implode( ' ', $tags ) . '</span>';
	}

	return $html;
}
add_filter( 'manage_users_custom_column', 'last_seen_column_content', 10, 3 );

/**
 * Apply the activity filter and sorting to the Users list.
 *
 * @param array $args WP_User_Query arguments from the list table.
 * @return array
 */
function last_seen_list_table_args( $args ) {
	if ( ! last_seen_can_view() ) {
		return $args;
	}
	$sort = isset( $args['orderby'] ) && 'last_seen' === $args['orderby'];
	return last_seen_apply_query( $args, last_seen_current_filter(), $sort, isset( $args['order'] ) ? (string) $args['order'] : 'DESC' );
}
add_filter( 'users_list_table_query_args', 'last_seen_list_table_args' );

/**
 * Add activity views next to the role links: Seen this month, Away, Not seen.
 *
 * @param array $views View links.
 * @return array
 */
function last_seen_views( $views ) {
	if ( ! last_seen_can_view() ) {
		return $views;
	}

	$current = last_seen_current_filter();
	$counts  = last_seen_counts();
	$labels  = array(
		'week'  => __( 'Seen this week', 'last-seen' ),
		'month' => __( 'Seen this month', 'last-seen' ),
		/* translators: %s: number of days. */
		'away'  => sprintf( __( 'Away %s+ days', 'last-seen' ), number_format_i18n( last_seen_away_days() ) ),
		'never' => __( 'Not seen', 'last-seen' ),
	);

	if ( $current && isset( $views['all'] ) ) {
		// Core marks "All" as current whenever no role is chosen.
		$views['all'] = str_replace( array( ' class="current"', ' aria-current="page"' ), '', $views['all'] );
	}

	foreach ( $labels as $filter => $label ) {
		if ( 'week' === $filter && 'week' !== $current ) {
			continue; // Reachable from the dashboard widget; kept out of the row to keep it short.
		}
		$is_current                    = $current === $filter;
		$views[ 'last_seen_' . $filter ] = sprintf(
			'<a href="%1$s" class="last-seen-view%2$s"%3$s>%4$s <span class="count">(%5$s)</span></a>',
			esc_url( last_seen_users_url( $filter ) ),
			$is_current ? ' current' : '',
			$is_current ? ' aria-current="page"' : '',
			esc_html( $label ),
			esc_html( number_format_i18n( $counts[ $filter ] ) )
		);
	}

	return $views;
}
add_filter( 'views_users', 'last_seen_views' );

/**
 * "Download CSV" next to the bulk actions, for the list as currently filtered.
 *
 * @param string $which top or bottom.
 */
function last_seen_csv_button( $which ) {
	if ( 'top' !== $which || ! last_seen_can_view() ) {
		return;
	}

	$args = array( 'action' => 'last_seen_csv' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- carrying list filters into the link.
	if ( last_seen_current_filter() ) {
		$args['last_seen'] = last_seen_current_filter();
	}
	if ( isset( $_GET['role'] ) && is_scalar( $_GET['role'] ) ) {
		$args['role'] = sanitize_text_field( wp_unslash( $_GET['role'] ) );
	}
	// phpcs:enable

	$url = wp_nonce_url( add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin-post.php' ) ), 'last_seen_csv' );

	printf(
		'<div class="alignleft actions last-seen-export"><a class="button" href="%1$s">%2$s</a></div>',
		esc_url( $url ),
		esc_html__( 'Download CSV', 'last-seen' )
	);
}
add_action( 'manage_users_extra_tablenav', 'last_seen_csv_button' );

/**
 * Make a cell safe to open in a spreadsheet: a leading = + - @ or tab would
 * otherwise be run as a formula.
 *
 * @param mixed $value Cell value.
 * @return string
 */
function last_seen_csv_cell( $value ) {
	$value = (string) $value;
	return ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) ? "'" . $value : $value;
}

/**
 * Stream the filtered user list as CSV.
 */
function last_seen_export_csv() {
	if ( ! last_seen_can_view() ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to export this list.', 'last-seen' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'last_seen_csv' );

	$filter = last_seen_current_filter();
	$role   = isset( $_GET['role'] ) && is_scalar( $_GET['role'] ) ? sanitize_text_field( wp_unslash( $_GET['role'] ) ) : '';
	$format = 'Y-m-d H:i';

	$has_mepr = class_exists( 'MeprUser' );
	$has_ld   = function_exists( 'learndash_user_get_enrolled_courses' );

	$header = array(
		__( 'Username', 'last-seen' ),
		__( 'Name', 'last-seen' ),
		__( 'Email', 'last-seen' ),
		__( 'Roles', 'last-seen' ),
		/* translators: %s: timezone name. */
		sprintf( __( 'Last seen (%s)', 'last-seen' ), wp_timezone_string() ),
		__( 'Last login', 'last-seen' ),
		__( 'Registered', 'last-seen' ),
	);
	if ( $has_mepr ) {
		$header[] = __( 'Active memberships', 'last-seen' );
	}
	if ( $has_ld ) {
		$header[] = __( 'Courses', 'last-seen' );
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="last-seen-' . ( $filter ? $filter . '-' : '' ) . gmdate( 'Y-m-d' ) . '.csv"' );

	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // BOM, so Excel reads UTF-8 names correctly.
	fputcsv( $out, $header );

	$page = 1;
	do {
		$args  = last_seen_apply_query(
			array(
				'number'      => 500,
				'paged'       => $page,
				'role'        => $role,
				'count_total' => false,
			),
			$filter,
			'never' !== $filter,
			'DESC'
		);
		$users = get_users( $args );

		foreach ( $users as $user ) {
			$seen  = last_seen_get( $user->ID );
			$login = (int) get_user_meta( $user->ID, LAST_SEEN_LOGIN_META, true );
			$row   = array(
				$user->user_login,
				$user->display_name,
				$user->user_email,
				implode( ', ', (array) $user->roles ),
				$seen ? wp_date( $format, $seen ) : '',
				$login ? wp_date( $format, $login ) : '',
				wp_date( $format, strtotime( $user->user_registered . ' UTC' ) ),
			);
			if ( $has_mepr || $has_ld ) {
				$info = last_seen_member_info( $user->ID );
				if ( $has_mepr ) {
					$row[] = implode( ', ', $info['memberships'] );
				}
				if ( $has_ld ) {
					$row[] = (string) $info['courses'];
				}
			}

			/**
			 * Filters one CSV row before it is written. Return the same number of cells as the header.
			 *
			 * @param array   $row  Cells.
			 * @param WP_User $user User.
			 */
			$row = (array) apply_filters( 'last_seen_csv_row', $row, $user );
			fputcsv( $out, array_map( 'last_seen_csv_cell', $row ) );
		}
		++$page;
	} while ( count( $users ) === 500 );

	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	exit;
}
add_action( 'admin_post_last_seen_csv', 'last_seen_export_csv' );

/*
 * ---------------------------------------------------------------------------
 * Profile and dashboard
 * ---------------------------------------------------------------------------
 */

/**
 * Show last visit and last login on a user's profile screen.
 *
 * @param WP_User $user User being edited.
 */
function last_seen_profile_row( $user ) {
	if ( ! last_seen_can_view() ) {
		return;
	}
	$login = (int) get_user_meta( $user->ID, LAST_SEEN_LOGIN_META, true );
	?>
	<h2><?php esc_html_e( 'Activity', 'last-seen' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Last seen', 'last-seen' ); ?></th>
			<td><?php echo last_seen_time_html( last_seen_get( $user->ID ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper. ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Last login', 'last-seen' ); ?></th>
			<td><?php echo $login ? esc_html( last_seen_full_date( $login ) ) : '&mdash;'; ?></td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', 'last_seen_profile_row' );
add_action( 'edit_user_profile', 'last_seen_profile_row' );

/**
 * Register the Member activity dashboard widget.
 */
function last_seen_register_widget() {
	if ( last_seen_can_view() ) {
		wp_add_dashboard_widget( 'last_seen_activity', __( 'Member activity', 'last-seen' ), 'last_seen_render_widget' );
	}
}
add_action( 'wp_dashboard_setup', 'last_seen_register_widget' );

/**
 * Dashboard widget: four activity counts and the five most recent visitors.
 */
function last_seen_render_widget() {
	$counts = last_seen_counts();
	$tiles  = array(
		'week'  => __( 'Seen in the last 7 days', 'last-seen' ),
		'month' => __( 'Seen in the last 30 days', 'last-seen' ),
		/* translators: %s: number of days. */
		'away'  => sprintf( __( 'Away for %s+ days', 'last-seen' ), number_format_i18n( last_seen_away_days() ) ),
		'never' => __( 'Not seen yet', 'last-seen' ),
	);

	$recent = get_users(
		array(
			'number'      => 5,
			'count_total' => false,
			'meta_key'    => LAST_SEEN_META, // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'     => 'meta_value_num',
			'order'       => 'DESC',
		)
	);
	?>
	<ul class="last-seen-tiles">
		<?php foreach ( $tiles as $filter => $label ) : ?>
			<li class="last-seen-tile is-<?php echo esc_attr( $filter ); ?>">
				<a href="<?php echo esc_url( last_seen_users_url( $filter ) ); ?>">
					<span class="last-seen-tile-count"><?php echo esc_html( number_format_i18n( $counts[ $filter ] ) ); ?></span>
					<span class="last-seen-tile-label"><?php echo esc_html( $label ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>

	<h3 class="last-seen-heading"><?php esc_html_e( 'Recently seen', 'last-seen' ); ?></h3>
	<?php if ( $recent ) : ?>
		<ul class="last-seen-recent">
			<?php foreach ( $recent as $user ) : ?>
				<li>
					<?php echo get_avatar( $user->ID, 32, '', '', array( 'class' => 'last-seen-avatar' ) ); ?>
					<span class="last-seen-who">
						<?php if ( current_user_can( 'edit_user', $user->ID ) ) : ?>
							<a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->display_name ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $user->display_name ); ?>
						<?php endif; ?>
					</span>
					<?php echo last_seen_time_html( last_seen_get( $user->ID ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper. ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<p class="last-seen-empty"><?php esc_html_e( 'No visits recorded yet. They appear here as people use the site.', 'last-seen' ); ?></p>
	<?php endif; ?>

	<p class="last-seen-footnote">
		<?php
		printf(
			/* translators: 1: date tracking started, 2: link to the Users screen. */
			esc_html__( 'Tracking since %1$s. %2$s', 'last-seen' ),
			esc_html( wp_date( get_option( 'date_format' ), last_seen_since() ) ),
			'<a href="' . esc_url( add_query_arg( array( 'orderby' => 'last_seen', 'order' => 'desc' ), admin_url( 'users.php' ) ) ) . '">' . esc_html__( 'All users by last visit', 'last-seen' ) . '</a>'
		);
		?>
	</p>
	<?php
}

/**
 * Load the stylesheet on the screens that show activity, and nowhere else.
 *
 * @param string $hook_suffix Current admin screen.
 */
function last_seen_enqueue( $hook_suffix ) {
	if ( in_array( $hook_suffix, array( 'users.php', 'profile.php', 'user-edit.php', 'index.php' ), true ) && last_seen_can_view() ) {
		wp_enqueue_style( 'last-seen', LAST_SEEN_URL . 'assets/last-seen.css', array(), LAST_SEEN_VERSION );
	}
}
add_action( 'admin_enqueue_scripts', 'last_seen_enqueue' );

/*
 * ---------------------------------------------------------------------------
 * Privacy tools
 * ---------------------------------------------------------------------------
 */

/**
 * Register the personal data exporter and eraser.
 *
 * @param array $items Exporters or erasers.
 * @return array
 */
function last_seen_register_privacy( $items ) {
	$is_eraser          = 'wp_privacy_personal_data_erasers' === current_filter();
	$items['last-seen'] = array(
		$is_eraser ? 'eraser_friendly_name' : 'exporter_friendly_name' => __( 'Last Seen activity', 'last-seen' ),
		'callback' => $is_eraser ? 'last_seen_privacy_erase' : 'last_seen_privacy_export',
	);
	return $items;
}
add_filter( 'wp_privacy_personal_data_exporters', 'last_seen_register_privacy' );
add_filter( 'wp_privacy_personal_data_erasers', 'last_seen_register_privacy' );

/**
 * Export the stored visit and login times.
 *
 * @param string $email Email address.
 * @return array
 */
function last_seen_privacy_export( $email ) {
	$user = get_user_by( 'email', $email );
	$data = array();
	if ( $user ) {
		$fields = array(
			LAST_SEEN_META       => __( 'Last seen', 'last-seen' ),
			LAST_SEEN_LOGIN_META => __( 'Last login', 'last-seen' ),
		);
		foreach ( $fields as $key => $name ) {
			$time = (int) get_user_meta( $user->ID, $key, true );
			if ( $time ) {
				$data[] = array(
					'name'  => $name,
					'value' => wp_date( 'Y-m-d H:i:s T', $time ),
				);
			}
		}
	}

	return array(
		'data' => $data ? array(
			array(
				'group_id'    => 'last-seen',
				'group_label' => __( 'Site activity', 'last-seen' ),
				'item_id'     => 'last-seen-' . $user->ID,
				'data'        => $data,
			),
		) : array(),
		'done' => true,
	);
}

/**
 * Erase the stored visit and login times.
 *
 * @param string $email Email address.
 * @return array
 */
function last_seen_privacy_erase( $email ) {
	$user    = get_user_by( 'email', $email );
	$removed = false;
	if ( $user ) {
		$removed = delete_user_meta( $user->ID, LAST_SEEN_META );
		$removed = delete_user_meta( $user->ID, LAST_SEEN_LOGIN_META ) || $removed;
	}
	return array(
		'items_removed'  => $removed,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}
