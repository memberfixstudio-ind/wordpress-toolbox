=== On This Page ===
Contributors: rohansalave
Tags: table of contents, toc, block, headings, navigation
Requires at least: 6.5
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A table of contents block built from the headings on the page, with automatic anchors and a highlight for the section being read.

== Description ==

Add the On This Page block and it lists the headings in your post as links. Headings without an anchor get one automatically, and the list is rebuilt every time the page is shown, so it never goes out of date.

* **Works on activation.** No settings page.
* **Automatic, unique anchors** for headings that don't have one. Your own anchors are kept.
* **Live preview** in the editor.
* **Highlights the current section** with aria-current.
* **H2 to H6**, bulleted or numbered, optional title, optionally collapsible.
* **Skip a heading** by giving it the class no-toc.

= For developers =

Filters: `on_this_page_headings` ( $headings, $post_id ), `on_this_page_heading_id` ( $slug, $text, $position ).

== Installation ==

1. Upload the `on-this-page` folder to `/wp-content/plugins/`, or upload the zipped folder in Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Add the On This Page block in the block editor.

== Changelog ==

= 1.0.0 =
* First release.
