=== Autoload Checkup ===
Contributors: rohansalave
Tags: performance, autoload, options, site health, database
Requires at least: 6.6
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find the options behind the Site Health autoload warning, see which plugin left them, and stop autoloading them with one-click undo.

== Description ==

Since WordPress 6.6, Site Health warns when autoloaded options add up to more than 800 KB. Autoload Checkup shows which options make up that total and where they likely come from, in Tools > Autoload Checkup.

* **Nothing to set up.** The Site Health warning links straight to the screen.
* **See the problem at a glance.** The total is measured against the same limit Site Health uses.
* **Know who left it there.** Options are matched to installed plugins and themes; inactive and unknown sources are highlighted.
* **Safe by design.** Only the autoload flag changes. Nothing is deleted, and WordPress's own options are never offered for change.
* **Every change can be undone** with an "Autoload again" button.

= For developers =

Filters: `autoload_checkup_capability`, `autoload_checkup_rows`, `autoload_checkup_min_bytes`, `autoload_checkup_protected`, `autoload_checkup_source`. Actions: `autoload_checkup_stopped`, `autoload_checkup_restored`.

== Installation ==

1. Upload the `autoload-checkup` folder to `/wp-content/plugins/`, or upload the ZIP in Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to Tools > Autoload Checkup.

== Frequently Asked Questions ==

= Does stopping autoload delete anything? =

No. The option stays in the database and WordPress reads it when something asks for it.

= What does it store? =

Only the list of options stopped from its screen, in the `autoload_checkup_stopped` option. It is removed when the plugin is deleted; the autoload changes stay.

== Changelog ==

= 1.0.0 =
* First release.
