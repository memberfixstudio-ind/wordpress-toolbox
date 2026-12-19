# On This Page

**A table of contents block that builds itself from your headings, links to every section and highlights the one being read.**

Long guides, documentation pages and course lessons need a "jump to section" box, and WordPress still doesn't ship one: core's Table of Contents block has been experimental for years, and it's only available if you run the Gutenberg plugin. The usual workarounds are hand-typing anchors into every heading and keeping a list of links in sync by hand, or installing a large TOC plugin with its own settings screen, shortcodes and front-end framework. On This Page is one block: add it, and the list is there.

![An article titled "Moving a WordPress site to a new host" with an "On this page" box listing its four sections and their subsections as a numbered list](screenshot.png)

*The screenshot shows the block's own HTML and stylesheet on a sample article. The article is made up.*

## Why it's nice to use

- **Works on activation.** No settings page. Add the **On This Page** block where you want the list.
- **No anchors to type.** Headings without an HTML anchor get a readable one (`#make-a-backup-first`) when the page is shown. Anchors you set yourself are kept, and duplicate headings get `-2`, `-3` so every link goes to the right place.
- **Always in sync.** The list is built when the page is rendered, so renaming, moving or deleting a heading can't leave a stale link. Headings from patterns, synced patterns, groups and columns are included.
- **Live preview in the editor.** The block shows the real list as you write, and the sidebar tells you how many headings will be listed.
- **Shows where the reader is.** A small script (about 70 lines, no dependencies, loaded only on pages with the block) marks the current section's link with `aria-current="location"` and a bolder style.
- **Lands headings in view.** Headings scroll to just below the admin bar instead of under it, with smooth scrolling unless the visitor prefers reduced motion.
- **Your choice of look.** H2–H3 by default, or any range from H2 to H6. Bulleted or numbered (1, a, ...), with or without a title, and optionally collapsible. Text, background, link colors, spacing and font size come from the usual block settings.
- **Leaves nothing behind.** If a page has no headings in range, the box isn't printed at all.
- **Accessible.** It's a `<nav>` landmark named after its title, the list is a real nested list, the collapsible version uses a native `<details>` element, focus outlines are visible, and the current-section mark stays visible in Windows High Contrast mode. When printed, a collapsed list prints open.

## Usage

1. Activate the plugin.
2. In the block editor, add **On This Page** (search "contents", "toc" or "headings"), usually after the introduction.
3. In the sidebar under **Contents**:
   - **Title**: "On this page" by default. Screen readers also announce it as the name of the navigation.
   - **From / To**: which heading levels to list, H2–H3 by default.
   - **Numbered list**, **Let readers collapse it** and **Start collapsed**.
4. To leave one heading out, select it and add `no-toc` under **Advanced → Additional CSS class(es)**.

The block lists the headings in the post content and can be used once per post. In a block theme template outside the post content, it prints nothing.

## For developers

| Hook | Type | What it does |
| --- | --- | --- |
| `on_this_page_headings` | filter | The headings to list, in page order: arrays with `level`, `id` and `text` (`$headings`, `$post_id`). Remove items or shorten `text`. |
| `on_this_page_heading_id` | filter | The anchor for a heading that has none (`$slug`, `$text`, `$position`). The result is sanitized and made unique on the page. |

Shorten long headings in the list only:

```php
add_filter( 'on_this_page_headings', function ( $headings ) {
	foreach ( $headings as &$heading ) {
		$heading['text'] = wp_trim_words( $heading['text'], 6, '…' );
	}
	return $headings;
} );
```

How it works: the block is dynamic. Its PHP render callback prints the box with a placeholder, because headings further down the page haven't been rendered yet. A `the_content` filter at priority 13 (after blocks, shortcodes and image tags) then finds the `h2`–`h6` headings in the finished HTML, adds an `id` to those without one and swaps in the nested list. Nothing is stored or changed in the post itself. Headings with no Latin letters get `section-N` anchors, which stay short in links.

## Install

1. Download the [toolbox repository](https://github.com/memberfixstudio-ind/wordpress-toolbox) as a ZIP and unzip it.
2. Zip the `on-this-page/` folder.
3. In WordPress go to **Plugins → Add New → Upload Plugin**, upload it and activate it.

Requires WordPress 6.5+ and PHP 7.4+. No build step. It's plain PHP, CSS and JavaScript.

## Files

```
on-this-page.php     Block registration, heading anchors, list builder
block.json           Block metadata (apiVersion 3)
assets/editor.js     Editor: live preview and sidebar settings
assets/editor.css    Editor preview and sidebar layout
assets/style.css     Front-end box, list, scroll offset
assets/view.js       Marks the section being read
```

## License

GPL-2.0-or-later. Built by [Rohan Salave](https://www.linkedin.com/in/rohan-salave-362475189/).
