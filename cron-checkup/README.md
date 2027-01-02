# Cron Checkup

**Shows every scheduled event, which plugin it comes from and whether it ran on time, then runs it now or removes the leftovers, with one-click undo.**

WordPress runs its update checks, scheduled posts and a lot of plugin work (emails, backups, membership renewals, course reminders) through WP-Cron. When that goes wrong, Site Health says "A scheduled event has failed" or "A scheduled event is late", but it names only one event, doesn't say which plugin it belongs to, and offers nothing to do about it. Plugins that were deactivated or deleted also tend to leave their events behind, so the schedule slowly fills up with jobs that nothing runs. Cron Checkup puts the whole schedule on one screen in wp-admin.

![Tools → Cron Checkup, showing 15 scheduled events with three missed, two with no action attached, the plugin each event likely comes from, Run now and Remove buttons, and one event under Removed from here with a Put back button](screenshot.png)

*The plugins and events in the screenshot are demo data with made-up names.*

## Why it's nice to use

- **Nothing to set up.** Activate it and open **Tools → Cron Checkup**. The Site Health warning links straight to the late and missed events, and so does the Plugins screen.
- **See the problem at a glance.** Four cards: how many events there are, how many are late or missed (and how late the oldest is), how many have no action attached, and how cron runs on this site (page visits, a server cron or the alternate cron).
- **Know who scheduled it.** Each event is traced to the plugin, theme or must-use plugin whose code handles it. Events nothing handles any more are matched to installed plugins by name, and inactive or unknown sources are highlighted.
- **Fix it from the same row.** **Run now** runs an event the way `wp-cron.php` does: a repeating event moves on to its next run and a one-off event is used up, so a missed event stops being missed. **Remove** is offered only for events with no action attached, and never for WordPress's own.
- **Every removal can be undone.** Removed events are listed with a **Put back** button that schedules them again on their old schedule.
- **Same rules as Site Health.** An event counts as late and missed after the same delays Site Health uses, with more time allowed when `DISABLE_WP_CRON` hands the job to a server cron.
- **Accessible.** Real buttons and tables named by their headings, each button names its event for screen readers, the filters mark the current view, and badges keep a border in Windows High Contrast mode. Works on phones.

## Usage

1. Activate the plugin.
2. Go to **Tools → Cron Checkup** (or follow the link on the Site Health warning).
3. Open **Late or missed** and click **Run now** on anything that should have run.
4. Open **No action** and **Remove** the events left behind by plugins you no longer use. If something stops working, click **Put back** under *Removed from here*.

If many events are late on a quiet site, the site probably doesn't get enough visits to trigger WP-Cron. The *How cron runs* card tells you which setup you have; a real server cron that calls `wp-cron.php` every few minutes is the usual fix.

## For developers

| Hook | Type | What it does |
| --- | --- | --- |
| `cron_checkup_capability` | filter | Capability needed to use the screen. Default `manage_options` |
| `cron_checkup_protected` | filter | Whether an event is never offered for removal (`$protected`, `$hook`). WordPress's own events are protected |
| `cron_checkup_source` | filter | The guessed source of an event: `label` and `kind` (`$source`, `$hook`, `$callbacks`) |
| `cron_checkup_ran` | action | Fires after an event is run from the screen (`$hook`, `$args`) |
| `cron_checkup_removed` | action | Fires after an event is removed (`$hook`, `$args`) |
| `cron_checkup_restored` | action | Fires after a removed event is scheduled again (`$hook`, `$args`) |

Protect an event whose action your plugin only adds during cron requests, so it never shows a **Remove** button:

```php
add_filter( 'cron_checkup_protected', function ( $protected, $hook ) {
	return 0 === strpos( $hook, 'my_plugin_' ) ? true : $protected;
}, 10, 2 );
```

The source of an event with an action comes from the file that defines its first callback (found with PHP reflection), so it is reliable. For an event with no action, the source is a guess from the hook name, plugin folder names and text domains. "No action" means nothing in wp-admin handles the hook; a plugin that attaches its action only while cron runs looks the same, so check before removing an event you don't recognise.

Run now uses `wp_reschedule_event()`, `wp_unschedule_event()` and `do_action_ref_array()`, in the same order as `wp-cron.php`, and runs in your admin request, so a slow event makes the page wait. Every button posts to `admin-post.php` with a nonce tied to that exact event (time, hook and arguments) and checks the capability; Remove checks again on the server that the hook still has no action and isn't protected. Removed events are remembered in the `cron_checkup_removed` option (not autoloaded, the 50 most recent); `uninstall.php` deletes that list when the plugin is deleted, on every site of a network.

## Install

1. Download the [toolbox repository](https://github.com/memberfixstudio-ind/wordpress-toolbox) as a ZIP and unzip it.
2. Zip the `cron-checkup/` folder.
3. In WordPress go to **Plugins → Add New → Upload Plugin**, upload it and activate it.

Requires WordPress 6.4+ and PHP 7.4+. No build step. It's plain PHP, CSS and JavaScript.

## Files

```
cron-checkup.php            Reading the schedule, source tracing, run, remove and put back handlers, Site Health link
includes/screen.php         Tools screen: summary cards, filters and tables (loaded in wp-admin only)
uninstall.php               Removes the list of removed events when the plugin is deleted
assets/cron-checkup.css     Summary cards and badges
assets/cron-checkup.js      Stops double submits (loaded with defer)
```

## License

GPL-2.0-or-later. Built by [Rohan Salave](https://www.linkedin.com/in/rohan-salave-362475189/).
