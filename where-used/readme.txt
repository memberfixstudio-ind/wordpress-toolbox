=== Where Used ===
Contributors: rohansalave
Tags: media library, images, unused media, attachments, featured image
Requires at least: 6.3
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See where each image and file in the Media Library is used before you replace or delete it.

== Description ==

WordPress doesn't tell you which pages use a file. Where Used adds a "Used in" column to the Media Library, a "Used in" row to the attachment details and a "Used in" box on the Edit Media screen.

* **Nothing to set up.** No settings page.
* **Finds the real uses.** Media blocks, classic images, gallery shortcodes, links to the file or its sizes, featured images, the site icon and the logo.
* **Warns before you delete.** "Delete Permanently" in the list view says how many places still use the file.
* **Respects permissions.** Posts you can't view are counted without showing their titles.
* **Light on the database.** One query per Media Library page.

= For developers =

Filters: `where_used_meta_keys`, `where_used_skip_post_types`, `where_used_max_rows`, `where_used_uses`.

== Installation ==

1. Upload the `where-used` folder to `/wp-content/plugins/`, or upload the ZIP in Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to Media > Library.

== Frequently Asked Questions ==

= Does "No uses found" mean I can delete the file? =

Usually, but check classic widgets, page builder layouts and theme files first. Those store media in places this plugin doesn't search unless you add them through the filters.

= Does it store anything? =

No. It only reads, and adds no tables or options.

== Changelog ==

= 1.0.0 =
* First release.
