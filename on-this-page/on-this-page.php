<?php
/**
 * Plugin Name:       On This Page
 * Plugin URI:        https://github.com/memberfixstudio-ind/wordpress-toolbox/tree/main/on-this-page
 * Description:       A table of contents block built from the headings on the page. It adds missing heading anchors, stays in sync as you edit and highlights the section being read. No settings.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Rohan Salave
 * Author URI:        https://www.linkedin.com/in/rohan-salave-362475189/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       on-this-page
 * Domain Path:       /languages
 *
 * @package OnThisPage
 */

defined( 'ABSPATH' ) || exit;

define( 'ON_THIS_PAGE_VERSION', '1.0.0' );
define( 'ON_THIS_PAGE_URL', plugin_dir_url( __FILE__ ) );
define( 'ON_THIS_PAGE_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Load translations shipped in /languages.
 */
function on_this_page_load_textdomain() {
	load_plugin_textdomain( 'on-this-page', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'on_this_page_load_textdomain', 0 );

/**
 * Register the assets and the block.
 */
function on_this_page_register() {
	wp_register_style( 'on-this-page', ON_THIS_PAGE_URL . 'assets/style.css', array(), ON_THIS_PAGE_VERSION );
	wp_register_style( 'on-this-page-editor', ON_THIS_PAGE_URL . 'assets/editor.css', array(), ON_THIS_PAGE_VERSION );

	wp_register_script(
		'on-this-page-editor',
		ON_THIS_PAGE_URL . 'assets/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-html-entities', 'wp-i18n' ),
		ON_THIS_PAGE_VERSION,
		true
	);
	wp_set_script_translations( 'on-this-page-editor', 'on-this-page', ON_THIS_PAGE_DIR . 'languages' );

	wp_register_script(
		'on-this-page-view',
		ON_THIS_PAGE_URL . 'assets/view.js',
		array(),
		ON_THIS_PAGE_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	register_block_type(
		ON_THIS_PAGE_DIR . 'block.json',
		array(
			'render_callback' => 'on_this_page_render',
		)
	);
}
add_action( 'init', 'on_this_page_register' );

/**
 * Settings of the blocks rendered so far in this request, keyed by placeholder number.
 *
 * @param array|null $add Block settings to store, or null to read.
 * @return array|int All stored settings, or the number given to the new entry.
 */
function on_this_page_queue( $add = null ) {
	static $queue = array();

	if ( null === $add ) {
		return $queue;
	}

	$queue[] = $add;
	return count( $queue ) - 1;
}

/**
 * Normalize block attributes into the settings the list builder uses.
 *
 * @param array $attributes Block attributes.
 * @return array
 */
function on_this_page_settings( $attributes ) {
	$min = isset( $attributes['minLevel'] ) ? (int) $attributes['minLevel'] : 2;
	$max = isset( $attributes['maxLevel'] ) ? (int) $attributes['maxLevel'] : 3;
	$min = min( 6, max( 2, $min ) );
	$max = min( 6, max( 2, $max ) );

	if ( $max < $min ) {
		list( $min, $max ) = array( $max, $min );
	}

	return array(
		'min'      => $min,
		'max'      => $max,
		'numbered' => ! empty( $attributes['numbered'] ),
	);
}

/**
 * Render callback.
 *
 * The headings aren't known yet when the block renders: they may come from
 * patterns, synced patterns or shortcodes further down the page. So this prints
 * the box with a placeholder, and on_this_page_fill() swaps in the list once
 * the whole post content has been rendered.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function on_this_page_render( $attributes ) {
	// The list is built from post content, so there is nothing to show elsewhere.
	if ( ! doing_filter( 'the_content' ) ) {
		return '';
	}

	$number = on_this_page_queue( on_this_page_settings( $attributes ) );
	$title  = isset( $attributes['title'] ) ? trim( (string) $attributes['title'] ) : '';
	if ( '' === $title ) {
		$title = __( 'On this page', 'on-this-page' );
	}
	$show_title   = ! isset( $attributes['showTitle'] ) || $attributes['showTitle'];
	$collapsible  = ! empty( $attributes['collapsible'] );
	$start_closed = $collapsible && ! empty( $attributes['startCollapsed'] );

	$wrapper = get_block_wrapper_attributes(
		array(
			'aria-label' => $title,
			'class'      => $collapsible ? 'is-collapsible' : '',
		)
	);

	$list = '<!--on-this-page-list:' . $number . '-->';

	if ( $collapsible ) {
		$inner = sprintf(
			'<details class="on-this-page__details"%1$s><summary class="on-this-page__title">%2$s</summary>%3$s</details>',
			$start_closed ? '' : ' open',
			esc_html( $title ),
			$list
		);
	} else {
		$inner = ( $show_title ? '<p class="on-this-page__title">' . esc_html( $title ) . '</p>' : '' ) . $list;
	}

	return sprintf(
		'<!--on-this-page:%1$d--><nav %2$s>%3$s</nav><!--/on-this-page:%1$d-->',
		$number,
		$wrapper,
		$inner
	);
}

/**
 * Give headings anchors and fill in the table of contents.
 *
 * Runs after blocks (9), shortcodes (11) and image tags (12) so every heading
 * the visitor will see is already in the HTML.
 *
 * @param string $content Rendered post content.
 * @return string
 */
function on_this_page_fill( $content ) {
	if ( false === strpos( $content, '<!--on-this-page:' ) ) {
		return $content;
	}

	$headings = array();
	$content  = on_this_page_anchor_headings( $content, $headings );

	/**
	 * Filters the headings the table of contents lists.
	 *
	 * Each heading is an array with `level` (2-6), `id` and `text` (plain text).
	 * Remove items to hide them, or change `text` to shorten long headings.
	 *
	 * @param array[] $headings Headings in page order.
	 * @param int     $post_id  Current post ID.
	 */
	$headings = apply_filters( 'on_this_page_headings', $headings, (int) get_the_ID() );
	$headings = is_array( $headings ) ? $headings : array();

	return preg_replace_callback(
		'/<!--on-this-page:(\d+)-->(.*?)<!--\/on-this-page:\1-->/s',
		static function ( $match ) use ( $headings ) {
			$queue    = on_this_page_queue();
			$settings = isset( $queue[ (int) $match[1] ] ) ? $queue[ (int) $match[1] ] : on_this_page_settings( array() );
			$list     = on_this_page_list_html( $headings, $settings );

			// No headings in range: leave no empty box behind.
			if ( '' === $list ) {
				return '';
			}

			return str_replace( '<!--on-this-page-list:' . $match[1] . '-->', $list, $match[2] );
		},
		$content
	);
}
add_filter( 'the_content', 'on_this_page_fill', 13 );

/**
 * Find the h2-h6 headings in rendered HTML and add an id to those without one.
 *
 * @param string $html     Rendered HTML.
 * @param array  $headings Filled with the headings found, in page order.
 * @return string HTML with every listed heading anchored.
 */
function on_this_page_anchor_headings( $html, &$headings ) {
	$headings = array();

	// Ids already on the page, so generated ones never collide with them.
	$used = array();
	if ( preg_match_all( '/\sid\s*=\s*(["\'])(.*?)\1/i', $html, $ids ) ) {
		$used = array_fill_keys( $ids[2], true );
	}

	return preg_replace_callback(
		'/<h([2-6])(\s[^>]*)?>(.*?)<\/h\1\s*>/is',
		static function ( $match ) use ( &$headings, &$used ) {
			$level = (int) $match[1];
			$attrs = isset( $match[2] ) ? $match[2] : '';
			$text  = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $match[3] ), ENT_QUOTES, get_bloginfo( 'charset' ) ) ) );

			if ( '' === $text || on_this_page_is_skipped( $attrs ) ) {
				return $match[0];
			}

			$id = '';
			if ( preg_match( '/\sid\s*=\s*(["\'])(.*?)\1/i', $attrs, $existing ) ) {
				$id = html_entity_decode( $existing[2], ENT_QUOTES );
			}

			if ( '' === $id ) {
				$id          = on_this_page_unique_id( on_this_page_slug( $text, count( $headings ) + 1 ), $used );
				$used[ $id ] = true;
				$match[0]    = '<h' . $level . ' id="' . esc_attr( $id ) . '"' . $attrs . '>' . $match[3] . '</h' . $level . '>';
			}

			$headings[] = array(
				'level' => $level,
				'id'    => $id,
				'text'  => $text,
			);

			return $match[0];
		},
		$html
	);
}

/**
 * Whether a heading's attributes mark it to be left out of the list.
 *
 * Add the class `no-toc` to a heading (Advanced → Additional CSS class) to skip it.
 *
 * @param string $attrs Attribute string of the opening tag.
 * @return bool
 */
function on_this_page_is_skipped( $attrs ) {
	if ( ! preg_match( '/\sclass\s*=\s*(["\'])(.*?)\1/i', $attrs, $class ) ) {
		return false;
	}
	return in_array( 'no-toc', preg_split( '/\s+/', $class[2] ), true );
}

/**
 * A readable anchor for a heading.
 *
 * @param string $text     Heading text.
 * @param int    $position Heading number on the page, for headings with no Latin letters.
 * @return string
 */
function on_this_page_slug( $text, $position ) {
	$slug = sanitize_title( remove_accents( $text ) );

	// Non-Latin headings come back percent-encoded; a short numbered anchor reads better in a link.
	if ( '' === $slug || false !== strpos( $slug, '%' ) ) {
		$slug = 'section-' . $position;
	}

	$slug = substr( $slug, 0, 60 );
	$slug = rtrim( $slug, '-' );

	/**
	 * Filters the anchor given to a heading that has none.
	 *
	 * @param string $slug     Suggested anchor. Made unique on the page afterwards.
	 * @param string $text     Heading text.
	 * @param int    $position Heading number on the page.
	 */
	$slug = sanitize_title( (string) apply_filters( 'on_this_page_heading_id', $slug, $text, $position ) );

	return '' !== $slug ? $slug : 'section-' . $position;
}

/**
 * Add -2, -3 ... until an anchor is not taken.
 *
 * @param string $slug Wanted anchor.
 * @param array  $used Anchors on the page, as keys.
 * @return string
 */
function on_this_page_unique_id( $slug, $used ) {
	$id     = $slug;
	$suffix = 2;
	while ( isset( $used[ $id ] ) ) {
		$id = $slug . '-' . $suffix;
		++$suffix;
	}
	return $id;
}

/**
 * Nested list of links for the headings in a block's level range.
 *
 * Skipped levels (an h4 straight after an h2) nest one step, not two, and a
 * section that starts deeper than the ones after it doesn't break the outline.
 *
 * @param array[] $headings Headings with level, id and text.
 * @param array   $settings Block settings from on_this_page_settings().
 * @return string Empty when no heading is in range.
 */
function on_this_page_list_html( $headings, $settings ) {
	$tag   = $settings['numbered'] ? 'ol' : 'ul';
	$html  = '';
	$stack = array();

	foreach ( $headings as $heading ) {
		if ( ! isset( $heading['level'], $heading['id'], $heading['text'] ) ) {
			continue;
		}
		$level = (int) $heading['level'];
		if ( $level < $settings['min'] || $level > $settings['max'] ) {
			continue;
		}

		if ( ! $stack ) {
			$html   .= '<' . $tag . ' class="on-this-page__list">';
			$stack[] = $level;
		} elseif ( $level > end( $stack ) ) {
			$html   .= '<' . $tag . '>';
			$stack[] = $level;
		} else {
			while ( count( $stack ) > 1 && $level < end( $stack ) && $stack[ count( $stack ) - 2 ] >= $level ) {
				$html .= '</li></' . $tag . '>';
				array_pop( $stack );
			}
			$html .= '</li>';
			// A shallower heading than the rest of its list takes that list's place.
			$stack[ count( $stack ) - 1 ] = min( $level, end( $stack ) );
		}

		$html .= sprintf(
			'<li><a href="#%1$s">%2$s</a>',
			esc_attr( rawurlencode( (string) $heading['id'] ) ),
			esc_html( $heading['text'] )
		);
	}

	while ( $stack ) {
		$html .= '</li></' . $tag . '>';
		array_pop( $stack );
	}

	return $html;
}
