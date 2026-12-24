<?php
/**
 * Plugin Name:       Where Used
 * Plugin URI:        https://github.com/memberfixstudio-ind/wordpress-toolbox/tree/main/where-used
 * Description:       Shows where each image and file in the Media Library is used (posts, pages, templates, featured images, site icon and logo) before you replace or delete it. No settings.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Rohan Salave
 * Author URI:        https://www.linkedin.com/in/rohan-salave-362475189/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       where-used
 * Domain Path:       /languages
 *
 * @package WhereUsed
 */

defined( 'ABSPATH' ) || exit;

define( 'WHERE_USED_VERSION', '1.0.0' );
define( 'WHERE_USED_URL', plugin_dir_url( __FILE__ ) );

/**
 * How many uses the Media Library column lists before "and N more".
 */
const WHERE_USED_COLUMN_LIMIT = 3;

/**
 * How many uses the attachment details list before "and N more".
 */
const WHERE_USED_DETAILS_LIMIT = 25;

/**
 * Load translations shipped in /languages.
 */
function where_used_load_textdomain() {
	load_plugin_textdomain( 'where-used', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'where_used_load_textdomain' );

/*
 * -------------------------------------------------------------------------
 * Finding uses
 * -------------------------------------------------------------------------
 */

/**
 * Post types never searched: revisions, the attachments themselves and
 * internal records that don't show on the site.
 *
 * @return string[]
 */
function where_used_skipped_post_types() {
	/**
	 * Filters the post types that are not searched for uses.
	 *
	 * @param string[] $post_types Post type names.
	 */
	$types = apply_filters(
		'where_used_skip_post_types',
		array( 'revision', 'attachment', 'customize_changeset', 'oembed_cache', 'user_request', 'nav_menu_item', 'wp_font_face', 'wp_font_family' )
	);

	return array_values( array_unique( array_filter( array_map( 'strval', (array) $types ) ) ) );
}

/**
 * Meta keys whose value is an attachment ID, mapped to a label.
 *
 * @return array<string,string>
 */
function where_used_meta_keys() {
	/**
	 * Filters the post meta keys whose value is a single attachment ID.
	 *
	 * Add the keys your theme or plugin uses, e.g. a "hero image" field, so
	 * those uses are listed too.
	 *
	 * @param array<string,string> $keys Meta key => label shown next to the post.
	 */
	$keys = apply_filters( 'where_used_meta_keys', array( '_thumbnail_id' => __( 'Featured image', 'where-used' ) ) );

	$clean = array();
	foreach ( (array) $keys as $key => $label ) {
		if ( is_string( $key ) && '' !== $key ) {
			$clean[ $key ] = is_string( $label ) && '' !== $label ? $label : __( 'Custom field', 'where-used' );
		}
	}
	return $clean;
}

/**
 * The most rows one lookup reads from the posts table.
 *
 * @return int
 */
function where_used_max_rows() {
	/**
	 * Filters how many matching posts one lookup reads, at most.
	 *
	 * @param int $rows Default 500.
	 */
	return min( 5000, max( 50, (int) apply_filters( 'where_used_max_rows', 500 ) ) );
}

/**
 * Text to look for in post content for one attachment. Each needle has a
 * cheap `like` string for SQL and a `regex` that confirms a real match.
 *
 * @param int $id Attachment ID.
 * @return array[] Each item: like, regex.
 */
function where_used_needles( $id ) {
	$id      = (int) $id;
	$block   = '/<!--\s+wp:(?:image|cover|media-text|video|audio|file)\s+\{(?:(?!-->).)*?"(?:id|mediaId)":' . $id . '(?!\d)/s';
	$needles = array(
		// Image, cover and media & text blocks, and classic editor images.
		array(
			'like'  => 'wp-image-' . $id,
			'regex' => '/\bwp-image-' . $id . '(?!\d)/',
		),
		// Media block attributes: <!-- wp:video {"id":12} -->, <!-- wp:media-text {"mediaId":12} -->.
		array(
			'like'  => '"id":' . $id,
			'regex' => $block,
		),
		array(
			'like'  => '"mediaId":' . $id,
			'regex' => $block,
		),
		// Classic [gallery ids="1,2,3"] shortcodes.
		array(
			'like'  => '[gallery',
			'regex' => '/\[gallery[^\]]*\bids=["\']?[\d,\s]*(?<!\d)' . $id . '(?!\d)/',
		),
	);

	// The file itself or any of its sizes: 2026/12/photo-300x200.jpg.
	$file = (string) get_post_meta( $id, '_wp_attached_file', true );
	if ( '' !== $file ) {
		$ext  = pathinfo( $file, PATHINFO_EXTENSION );
		$base = '' === $ext ? $file : substr( $file, 0, -1 - strlen( $ext ) );
		$base = preg_replace( '/-(?:scaled|rotated)$/', '', $base );

		if ( '' !== $base && strlen( basename( $base ) ) >= 3 ) {
			$needles[] = array(
				'like'  => '/' . $base,
				'regex' => '#/' . preg_quote( $base, '#' ) . '(?:-e\d+)?(?:-scaled|-rotated)?(?:-\d+x\d+)?\.[a-z0-9]{2,5}#i',
			);
		}
	}

	return $needles;
}

/**
 * Attachment IDs waiting to be looked up together. Filled from the queries
 * that build the Media Library, so one database pass covers a whole page.
 *
 * @param int[]|null $add IDs to add, or null to read and empty the queue.
 * @return int[]
 */
function where_used_queue( $add = null ) {
	static $queue = array();

	if ( null === $add ) {
		$ids   = array_keys( $queue );
		$queue = array();
		return $ids;
	}

	foreach ( $add as $id ) {
		$queue[ (int) $id ] = true;
	}
	return array();
}

/**
 * Queue attachments listed by an admin query so they are looked up in one go.
 *
 * @param WP_Post[] $posts Posts returned by the query.
 * @return WP_Post[]
 */
function where_used_collect( $posts ) {
	global $pagenow;

	$media_screen = 'upload.php' === $pagenow
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which core Ajax action is running.
		|| ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'query-attachments' === $_REQUEST['action'] );

	if ( ! is_admin() || ! $media_screen || ! is_array( $posts ) ) {
		return $posts;
	}

	$ids = array();
	foreach ( $posts as $post ) {
		if ( $post instanceof WP_Post && 'attachment' === $post->post_type ) {
			$ids[] = $post->ID;
		}
	}
	if ( $ids ) {
		where_used_queue( $ids );
	}

	return $posts;
}
add_filter( 'the_posts', 'where_used_collect' );

/**
 * Raw uses of attachments: post ID => list of how it is used. Looks up the
 * requested IDs plus anything queued, with one content query and one meta
 * query, and caches each result until a post changes.
 *
 * @param int $id Attachment ID.
 * @return array<int,string[]> Post ID => list of `content` or meta keys.
 */
function where_used_raw( $id ) {
	global $wpdb;

	static $found = array();

	$id = (int) $id;
	if ( isset( $found[ $id ] ) ) {
		return $found[ $id ];
	}

	$last_changed = wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'where_used' );
	$cached       = wp_cache_get( $id . ':' . $last_changed, 'where_used' );
	if ( is_array( $cached ) ) {
		$found[ $id ] = $cached;
		return $cached;
	}

	$ids = array( $id => array() );
	foreach ( where_used_queue() as $queued ) {
		if ( ! isset( $found[ $queued ] ) && $queued > 0 ) {
			$ids[ $queued ] = array();
		}
	}

	$skip      = where_used_skipped_post_types();
	$skip_list = $skip ? implode( ', ', array_fill( 0, count( $skip ), '%s' ) ) : "''";
	$max       = where_used_max_rows();

	// Content: one pass over the posts table for every queued attachment.
	$needles = array();
	$likes   = array();
	foreach ( array_keys( $ids ) as $attachment_id ) {
		$needles[ $attachment_id ] = where_used_needles( $attachment_id );
		foreach ( $needles[ $attachment_id ] as $needle ) {
			$likes[ $needle['like'] ] = '%' . $wpdb->esc_like( $needle['like'] ) . '%';
		}
	}

	$where = implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) );
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are built above.
			"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type NOT IN ( {$skip_list} ) AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND ( {$where} ) ORDER BY post_modified_gmt DESC LIMIT %d",
			array_merge( $skip, array_values( $likes ), array( $max ) )
		)
	);

	foreach ( (array) $rows as $row ) {
		foreach ( $needles as $attachment_id => $list ) {
			foreach ( $list as $needle ) {
				if ( false !== strpos( $row->post_content, $needle['like'] ) && preg_match( $needle['regex'], $row->post_content ) ) {
					$ids[ $attachment_id ][ (int) $row->ID ][] = 'content';
					break;
				}
			}
		}
	}

	// Meta: featured images and any registered "attachment ID" fields.
	$keys = array_keys( where_used_meta_keys() );
	if ( $keys ) {
		$id_values = array_map( 'strval', array_keys( $ids ) );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are built here.
				"SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ( " . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ' ) AND m.meta_value IN ( ' . implode( ', ', array_fill( 0, count( $id_values ), '%s' ) ) . " ) AND p.post_type NOT IN ( {$skip_list} ) AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) LIMIT %d",
				array_merge( $keys, $id_values, $skip, array( $max ) )
			)
		);

		foreach ( (array) $rows as $row ) {
			$attachment_id = (int) $row->meta_value;
			if ( isset( $ids[ $attachment_id ] ) ) {
				$ids[ $attachment_id ][ (int) $row->post_id ][] = (string) $row->meta_key;
			}
		}
	}

	foreach ( $ids as $attachment_id => $uses ) {
		$found[ $attachment_id ] = $uses;
		wp_cache_set( $attachment_id . ':' . $last_changed, $uses, 'where_used', DAY_IN_SECONDS );
	}

	return $found[ $id ];
}

/**
 * Forget cached results when a tracked meta key changes. Saving only post
 * meta, e.g. set_post_thumbnail() or a custom field update, doesn't clear
 * the posts cache, so cached lookups would stay stale for up to a day.
 *
 * @param int|int[] $meta_id   Meta ID (unused).
 * @param int       $object_id Post ID (unused).
 * @param string    $meta_key  Meta key.
 */
function where_used_meta_changed( $meta_id, $object_id, $meta_key ) {
	if ( isset( where_used_meta_keys()[ $meta_key ] ) ) {
		wp_cache_set( 'last_changed', microtime(), 'where_used' );
	}
}
add_action( 'added_post_meta', 'where_used_meta_changed', 10, 3 );
add_action( 'updated_post_meta', 'where_used_meta_changed', 10, 3 );
add_action( 'deleted_post_meta', 'where_used_meta_changed', 10, 3 );

/**
 * Every use of an attachment, ready to show to the current user.
 *
 * @param int $id Attachment ID.
 * @return array[] Each item: title, url, type, how, status, visible.
 */
function where_used_get( $id ) {
	$id   = (int) $id;
	$uses = array();

	// Site-wide places that keep an attachment ID in an option.
	$site = array(
		array( (int) get_option( 'site_icon' ), __( 'Site icon', 'where-used' ), admin_url( 'options-general.php' ), 'manage_options' ),
		array( (int) get_theme_mod( 'custom_logo' ), __( 'Site logo', 'where-used' ), admin_url( 'customize.php?autofocus[control]=custom_logo' ), 'edit_theme_options' ),
	);
	foreach ( $site as $place ) {
		list( $place_id, $label, $url, $cap ) = $place;
		if ( $place_id === $id ) {
			$uses[] = array(
				'title'   => $label,
				'url'     => current_user_can( $cap ) ? $url : '',
				'type'    => __( 'Site', 'where-used' ),
				'how'     => '',
				'status'  => '',
				'visible' => true,
			);
		}
	}

	$meta_labels = where_used_meta_keys();
	$raw         = where_used_raw( $id );

	if ( $raw ) {
		_prime_post_caches( array_keys( $raw ), false, false );
	}

	foreach ( $raw as $post_id => $hows ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			continue;
		}

		$type_object = get_post_type_object( $post->post_type );
		$can_edit    = current_user_can( 'edit_post', $post->ID );
		$is_public   = 'publish' === $post->post_status && $type_object && $type_object->public;
		$labels      = array();
		foreach ( array_unique( $hows ) as $how ) {
			$labels[] = 'content' === $how ? __( 'In content', 'where-used' ) : ( isset( $meta_labels[ $how ] ) ? $meta_labels[ $how ] : $how );
		}

		$status = '';
		if ( 'publish' !== $post->post_status ) {
			$status_object = get_post_status_object( $post->post_status );
			$status        = $status_object ? $status_object->label : $post->post_status;
		}

		// The raw title: the status is shown separately, so skip core's "Private:" prefix.
		$title = (string) $post->post_title;

		$uses[] = array(
			'title'   => '' !== trim( wp_strip_all_tags( $title ) ) ? wp_strip_all_tags( $title ) : __( '(no title)', 'where-used' ),
			'url'     => $can_edit ? (string) get_edit_post_link( $post->ID, 'raw' ) : ( $is_public ? (string) get_permalink( $post ) : '' ),
			'type'    => $type_object ? $type_object->labels->singular_name : $post->post_type,
			'how'     => implode( ', ', $labels ),
			'status'  => $status,
			'visible' => $can_edit || $is_public,
		);
	}

	/**
	 * Filters the uses listed for an attachment.
	 *
	 * Add places your plugin or page builder stores media, or remove ones
	 * you don't want listed. Each item has these keys: title, url (may be
	 * empty), type, how, status, visible (false hides the title and counts
	 * it as an item the user can't view).
	 *
	 * @param array[] $uses Uses found.
	 * @param int     $id   Attachment ID.
	 */
	$uses = apply_filters( 'where_used_uses', $uses, $id );

	$clean = array();
	foreach ( (array) $uses as $use ) {
		if ( ! is_array( $use ) || empty( $use['title'] ) ) {
			continue;
		}
		$clean[] = array(
			'title'   => (string) $use['title'],
			'url'     => isset( $use['url'] ) ? (string) $use['url'] : '',
			'type'    => isset( $use['type'] ) ? (string) $use['type'] : '',
			'how'     => isset( $use['how'] ) ? (string) $use['how'] : '',
			'status'  => isset( $use['status'] ) ? (string) $use['status'] : '',
			'visible' => ! isset( $use['visible'] ) || (bool) $use['visible'],
		);
	}

	return $clean;
}

/*
 * -------------------------------------------------------------------------
 * Showing uses
 * -------------------------------------------------------------------------
 */

/**
 * HTML list of uses.
 *
 * @param array[] $uses     Uses from where_used_get().
 * @param int     $limit    How many to show by name.
 * @param string  $more_url Where "and N more" links to, or '' for plain text.
 * @return string
 */
function where_used_render( $uses, $limit, $more_url = '' ) {
	if ( ! $uses ) {
		return '<p class="where-used-none">' . esc_html__( 'No uses found', 'where-used' ) . '</p>';
	}

	$shown  = array();
	$hidden = 0;
	foreach ( $uses as $use ) {
		if ( $use['visible'] ) {
			$shown[] = $use;
		} else {
			++$hidden;
		}
	}

	$more  = max( 0, count( $shown ) - $limit );
	$shown = array_slice( $shown, 0, $limit );

	$html = '<ul class="where-used-list">';
	foreach ( $shown as $use ) {
		$title = esc_html( $use['title'] );
		if ( '' !== $use['url'] ) {
			$title = '<a href="' . esc_url( $use['url'] ) . '">' . $title . '</a>';
		}

		$meta = array_filter( array( $use['type'], $use['how'] ) );
		$html .= '<li><span class="where-used-title">' . $title . '</span>';
		if ( '' !== $use['status'] ) {
			$html .= ' <span class="where-used-status">' . esc_html( $use['status'] ) . '</span>';
		}
		if ( $meta ) {
			$html .= '<span class="where-used-meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>';
		}
		$html .= '</li>';
	}

	if ( $more ) {
		/* translators: %s: number of further uses. */
		$text  = esc_html( sprintf( _n( 'and %s more', 'and %s more', $more, 'where-used' ), number_format_i18n( $more ) ) );
		$html .= '<li class="where-used-more">' . ( '' !== $more_url ? '<a href="' . esc_url( $more_url ) . '">' . $text . '</a>' : $text ) . '</li>';
	}

	if ( $hidden ) {
		/* translators: %s: number of uses in posts the user can't view. */
		$html .= '<li class="where-used-more">' . esc_html( sprintf( _n( '%s private item you can’t view', '%s private items you can’t view', $hidden, 'where-used' ), number_format_i18n( $hidden ) ) ) . '</li>';
	}

	return $html . '</ul>';
}

/**
 * Add the "Used in" column to the Media Library list view, after "Uploaded to".
 *
 * @param string[] $columns Columns.
 * @return string[]
 */
function where_used_add_column( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'parent' === $key ) {
			$new['where_used'] = __( 'Used in', 'where-used' );
		}
	}
	if ( ! isset( $new['where_used'] ) ) {
		$new['where_used'] = __( 'Used in', 'where-used' );
	}
	return $new;
}
add_filter( 'manage_media_columns', 'where_used_add_column' );

/**
 * Print the "Used in" cell.
 *
 * @param string $column Column key.
 * @param int    $id     Attachment ID.
 */
function where_used_column( $column, $id ) {
	if ( 'where_used' !== $column ) {
		return;
	}
	// where_used_render() escapes everything it prints.
	echo where_used_render( where_used_get( $id ), WHERE_USED_COLUMN_LIMIT, (string) get_edit_post_link( $id, 'raw' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'manage_media_custom_column', 'where_used_column', 10, 2 );

/**
 * Add "Used in" to the attachment details: the media modal and the Edit Media screen.
 *
 * @param array   $fields Fields.
 * @param WP_Post $post   Attachment.
 * @return array
 */
function where_used_details_field( $fields, $post ) {
	if ( ! $post instanceof WP_Post || ! current_user_can( 'upload_files' ) ) {
		return $fields;
	}

	// The Edit Media screen shows a sidebar box instead, near "Delete permanently".
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'attachment' === $screen->id ) {
		return $fields;
	}

	$uses = where_used_get( $post->ID );

	$fields['where_used'] = array(
		'label' => __( 'Used in', 'where-used' ),
		'input' => 'html',
		'html'  => '<div class="where-used-details">' . where_used_render( $uses, WHERE_USED_DETAILS_LIMIT ) . '</div>',
		'helps' => $uses ? '' : __( 'Not found in posts, pages, templates, featured images, the site icon or the logo. Check widgets, page builders and theme files before deleting.', 'where-used' ),
	);

	return $fields;
}
add_filter( 'attachment_fields_to_edit', 'where_used_details_field', 10, 2 );

/**
 * Add a "Used in" box to the Edit Media screen's sidebar.
 */
function where_used_add_meta_box() {
	add_meta_box( 'where-used', __( 'Used in', 'where-used' ), 'where_used_meta_box', 'attachment', 'side', 'default' );
}
add_action( 'add_meta_boxes_attachment', 'where_used_add_meta_box' );

/**
 * Print the "Used in" box.
 *
 * @param WP_Post $post Attachment.
 */
function where_used_meta_box( $post ) {
	$uses = where_used_get( $post->ID );

	echo '<div class="where-used-details">';
	// where_used_render() escapes everything it prints.
	echo where_used_render( $uses, WHERE_USED_DETAILS_LIMIT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	if ( ! $uses ) {
		echo '<p class="description">' . esc_html__( 'Not found in posts, pages, templates, featured images, the site icon or the logo. Check widgets, page builders and theme files before deleting.', 'where-used' ) . '</p>';
	}
	echo '</div>';
}

/**
 * Make "Delete Permanently" in the list view say where the file is used.
 *
 * @param string[] $actions Row actions.
 * @param WP_Post  $post    Attachment.
 * @return string[]
 */
function where_used_delete_warning( $actions, $post ) {
	if ( empty( $actions['delete'] ) || ! $post instanceof WP_Post || false === strpos( $actions['delete'], 'showNotice.warn()' ) ) {
		return $actions;
	}

	$count = count( where_used_get( $post->ID ) );
	if ( ! $count ) {
		return $actions;
	}

	$message = sprintf(
		/* translators: 1: file title, 2: number of places it is used. */
		_n(
			'“%1$s” is used in %2$s place. Deleting it leaves a broken image or link there.',
			'“%1$s” is used in %2$s places. Deleting it leaves broken images or links there.',
			$count,
			'where-used'
		),
		wp_strip_all_tags( get_the_title( $post ) ),
		number_format_i18n( $count )
	) . "\n\n" . __( 'Delete it permanently anyway?', 'where-used' );

	$onclick = 'return window.confirm(' . wp_json_encode( $message ) . ');';

	$actions['delete'] = preg_replace(
		'/onclick=(["\'])return showNotice\.warn\(\);?\1/',
		'onclick="' . esc_attr( $onclick ) . '"',
		$actions['delete'],
		1
	);

	return $actions;
}
add_filter( 'media_row_actions', 'where_used_delete_warning', 10, 2 );

/**
 * Load the small stylesheet on the Media Library and Edit Media screens.
 *
 * @param string $hook_suffix Current admin page.
 */
function where_used_enqueue( $hook_suffix ) {
	$screen = get_current_screen();
	if ( 'upload.php' === $hook_suffix || ( $screen && 'attachment' === $screen->id ) ) {
		where_used_enqueue_style();
	}
}
add_action( 'admin_enqueue_scripts', 'where_used_enqueue' );

/**
 * Load the stylesheet wherever the media modal is used, e.g. the block editor.
 */
function where_used_enqueue_style() {
	if ( is_admin() && current_user_can( 'upload_files' ) ) {
		wp_enqueue_style( 'where-used', WHERE_USED_URL . 'assets/where-used.css', array(), WHERE_USED_VERSION );
	}
}
add_action( 'wp_enqueue_media', 'where_used_enqueue_style' );
