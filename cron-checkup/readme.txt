=== Cron Checkup ===
Contributors: rohansalave
Tags: cron, wp-cron, scheduled events, site health, performance
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See every scheduled event and the plugin behind it, find the late and missed ones, run them now and remove the leftovers, with one-click undo.

== Description ==

Site Health warns when "A scheduled event has failed", but names only one event and offers nothing to do about it. Cron Checkup lists every scheduled event in Tools > Cron Checkup.

* **Nothing to set up.** The Site Health warning links straight to the late and missed events.
* **See the problem at a glance.** Counts of late, missed and orphaned events, and how cron runs on this site.
* **Know who scheduled it.** Each event is traced to the plugin or theme whose code handles it.
* **Fix it from the same row.** Run an event now, the way wp-cron.php does, or remove an event nothing handles any more. WordPress's own events are never removed.
* **Every removal can be undone** with a "Put back" button.

= For developers =

Filters: `cron_checkup_capability`, `cron_checkup_protected`, `cron_checkup_source`. Actions: `cron_checkup_ran`, `cron_checkup_removed`, `cron_checkup_restored`.

== Installation ==

1. Upload the `cron-checkup` folder to `/wp-content/plugins/`, or upload the ZIP in Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to Tools > Cron Checkup.

== Frequently Asked Questions ==

= Which events can be removed? =

Only events with no action attached, and never WordPress's own. Removed events can be put back from the same screen.

= What does it store? =

Only the list of events removed from its screen, in the `cron_checkup_removed` option. It is deleted when the plugin is deleted.

== Changelog ==

= 1.0.0 =
* First release.
