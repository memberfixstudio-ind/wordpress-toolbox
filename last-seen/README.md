# Last Seen

**See when each person last used your site, not just when they last typed a password, and find the members who have gone quiet.**

WordPress records when someone registered, but not when they were last on the site. On a membership or course site that is the question you keep asking: who is still using what they pay for, and who hasn't been back in months? Last-login plugins only half answer it, because "Remember me" keeps people signed in for two weeks, so a member who visits every day can still show a login from 13 days ago. Last Seen records the last *visit*, adds it to **Users → All Users** and gives you filters, a CSV export and a dashboard summary.

![The Users screen sorted by Last seen: coloured dots for recent, quiet and away people, Active member and course tags, the Seen this month, Away 90+ days and Not seen views, and a Download CSV button](screenshot.png)

![The Member activity dashboard widget: four counts and the five people seen most recently](dashboard-widget.png)

*The people and site in the screenshots are made up. The Active member and course tags come from a demo callback on the `last_seen_member_info` filter, standing in for MemberPress and LearnDash.*

## Why it's nice to use

- **Nothing to set up.** Activate it and open **Users → All Users**. There's no settings page.
- **Not blank on day one.** On activation it reads the sessions WordPress already keeps, so everyone who is signed in right now gets a last-seen time straight away. Others show *No visits since* the day you activated it, instead of a misleading "Never".
- **Visits, not just logins.** A visit is saved at most once every 15 minutes per person, so it costs one small database write now and then. An open but idle wp-admin tab (the Heartbeat) doesn't count.
- **Readable at a glance.** "3 days ago" with the exact date and time on hover, in your site's timezone, and a dot that goes green, blue, amber or red as someone drifts away.
- **Find who has gone quiet.** Sort by *Last seen*, or use the new **Seen this month**, **Away 90+ days** and **Not seen** views.
- **Membership-aware.** With MemberPress active, people with an active membership get an *Active member* tag (hover for the plan names). With LearnDash active, you see how many courses they're enrolled in. Neither is required.
- **Export the list you're looking at.** *Download CSV* exports the current view and role, with last visit, last login and registration date, plus memberships and courses when those plugins are active. Cells that start with `=`, `+`, `-` or `@` are escaped so spreadsheets don't run them as formulas.
- **A dashboard summary.** The **Member activity** widget shows how many people were seen in the last 7 and 30 days, how many are away and the five most recent visitors, each count linking to the matching list.
- **Privacy tools included.** Visit and login times are part of WordPress's **Export Personal Data** and **Erase Personal Data** tools.
- **Accessible.** The dots are decoration; the words carry the meaning. The views use `aria-current`, the tiles have visible focus, and the dots stay visible in Windows High Contrast mode.

## Usage

1. Activate the plugin.
2. Go to **Users → All Users** and click the **Last seen** column to sort, or pick **Away 90+ days** to see who hasn't been back.
3. Click **Download CSV** to export that list, for example for a "we miss you" email in your newsletter tool.

Each person's profile also shows their last visit and last login under **Activity**.

## For developers

| Hook | Type | What it does |
| --- | --- | --- |
| `last_seen_capability` | filter | Capability needed to see the column, views, widget and export. Default `list_users`. |
| `last_seen_away_days` | filter | Days without a visit before someone counts as away. Default `90`, minimum `1`. |
| `last_seen_throttle` | filter | Seconds between saved visits for the same person. Default `900`, minimum `60`. |
| `last_seen_track_user` | filter | Return `false` to skip recording for a user (`$track`, `$user_id`). |
| `last_seen_member_info` | filter | Membership details shown in the column and CSV (`$info` with `memberships` and `courses`, `$user_id`). Use it to add another membership plugin. |
| `last_seen_csv_row` | filter | Change a CSV row before it is written (`$row`, `$user`). |
| `last_seen_recorded` | action | Fires after a visit or login is saved (`$user_id`, `$time`, `$context` of `login` or `activity`). |

Don't record visits from administrators:

```php
add_filter( 'last_seen_track_user', function ( $track, $user_id ) {
	return $track && ! user_can( $user_id, 'manage_options' );
}, 10, 2 );
```

Data is stored as two user meta keys, `last_seen_at` and `last_seen_login`, holding Unix timestamps, so you can use them in your own `WP_User_Query` (`'orderby' => 'meta_value_num'`). Deleting the plugin removes both keys and the "tracking since" date. User meta is shared across a multisite network, so a visit to any site in the network counts.

## Install

1. Download the [toolbox repository](https://github.com/memberfixstudio-ind/wordpress-toolbox) as a ZIP and unzip it.
2. Zip the `last-seen/` folder.
3. In WordPress go to **Plugins → Add New → Upload Plugin**, upload it and activate it.

Requires WordPress 6.4+ and PHP 7.4+. No build step and no JavaScript. It's plain PHP and CSS.

## Files

```
last-seen.php          Recording, Users column and views, CSV export, profile row, dashboard widget, privacy tools
assets/last-seen.css   Styles for the column, profile row and widget
uninstall.php          Removes the stored times when the plugin is deleted
```

## License

GPL-2.0-or-later. Built by [Rohan Salave](https://www.linkedin.com/in/rohan-salave-362475189/). Not affiliated with MemberPress or LearnDash.
