# Where Used

**Shows where each image and file in the Media Library is used, so you can replace or delete it without leaving a broken image behind.**

WordPress doesn't tell you where a file is used. The Media Library's "Uploaded to" column only shows the post a file was first uploaded to, not the pages, templates and featured images that use it now. So before you delete an old banner or replace a logo, you're left opening pages one by one and hoping you didn't miss one. Delete the wrong file and every page that used it shows a broken image. Where Used gives you the answer on the screens where you make that decision.

![The Media Library list view with a "Used in" column: each file lists the pages and posts that use it, with drafts marked and featured images labelled, the site icon and logo, and "No uses found" for an unused banner](screenshot.png)

*The site, posts and images in the screenshot are demo data.*

## Why it's nice to use

- **Nothing to set up.** Activate it and open **Media → Library**. There's no settings page.
- **Answers right where you decide.** A **Used in** column in the list view, a **Used in** row in the attachment details (also in the block editor's media modal) and a **Used in** box next to *Delete permanently* on the Edit Media screen.
- **Finds the real uses.** Image, cover, media & text, video, audio and file blocks, classic editor images and `[gallery]` shortcodes, links to the file or any of its resized versions, featured images, the site icon and the site logo, across posts, pages, custom post types, synced patterns and block theme templates.
- **Warns before you delete.** In the list view, *Delete Permanently* says how many places still use the file before you confirm.
- **Clear and honest.** Each use links straight to its editor, drafts and private posts are marked, and posts you can't view are counted without showing their titles. When nothing is found it says *No uses found*, not "unused", and reminds you what it can't see.
- **Light on the database.** One query looks up a whole page of the Media Library at once, and results are cached until a post changes when the site has a persistent object cache. The stylesheet loads only on media screens and with the media modal.
- **Accessible.** Plain lists and links, status in text rather than colour alone, and the markers stay visible in Windows High Contrast mode.

## Usage

1. Activate the plugin.
2. Go to **Media → Library** and switch to the list view to see the **Used in** column, or open any file to see where it's used.
3. Before deleting a file, check the column. If it says *No uses found*, also check widgets, page builder layouts and theme files, which store media in places WordPress can't search reliably.

## For developers

| Hook | Type | What it does |
| --- | --- | --- |
| `where_used_meta_keys` | filter | Post meta keys whose value is an attachment ID, mapped to a label. Default `[ '_thumbnail_id' => 'Featured image' ]` |
| `where_used_skip_post_types` | filter | Post types that are never searched. Default: revisions, attachments, changesets, oEmbed caches, privacy requests, menu items and fonts |
| `where_used_max_rows` | filter | How many matching posts one lookup reads, at most. Default `500`, between `50` and `5000` |
| `where_used_uses` | filter | The final list of uses for an attachment (`$uses`, `$attachment_id`). Each use has `title`, `url`, `type`, `how`, `status` and `visible` |

List a custom "hero image" field:

```php
add_filter( 'where_used_meta_keys', function ( $keys ) {
	$keys['hero_image_id'] = __( 'Hero image', 'my-theme' );
	return $keys;
} );
```

How it works: each attachment gets a few search strings (`wp-image-123`, `"id":123` in a media block, the file path without its size suffix, and `[gallery`). A single `LIKE` query collects candidate posts for every file on the screen, then a regular expression confirms each match, so `wp-image-12` doesn't match `wp-image-120` and a navigation link's `"id":12` isn't mistaken for an image. Featured images and registered meta keys come from one `postmeta` query. Results are keyed on `wp_cache_get_last_changed( 'posts' )`, so they refresh as soon as any post is saved or a tracked meta field changes.

The plugin only reads. It adds no tables or options, and the delete warning wraps WordPress's own nonce-protected *Delete Permanently* link.

**Limits:** it searches the database's post content and the meta keys above, so media used only in classic widgets, page builder data stored in custom meta, CSS or theme files isn't found unless you add it through the filters. On very large sites a file used in more than `where_used_max_rows` posts may show only part of its list.

## Install

1. Download the [toolbox repository](https://github.com/memberfixstudio-ind/wordpress-toolbox) as a ZIP and unzip it.
2. Zip the `where-used/` folder.
3. In WordPress go to **Plugins → Add New → Upload Plugin**, upload it and activate it.

Requires WordPress 6.3+ and PHP 7.4+. No build step. It's plain PHP and CSS.

## Files

```
where-used.php            Lookup, Media Library column, attachment details row, Edit Media box, delete warning
assets/where-used.css     Lists, status pills and the "No uses found" marker
```

## License

GPL-2.0-or-later. Built by [Rohan Salave](https://www.linkedin.com/in/rohan-salave-362475189/).
