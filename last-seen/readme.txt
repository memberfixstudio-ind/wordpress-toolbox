=== Last Seen ===
Contributors: rohansalave
Tags: users, last login, inactive users, membership, memberpress
Requires at least: 6.4
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See when each person last used your site. Sort and filter users by activity, find members who have gone quiet and export them as CSV.

== Description ==

WordPress doesn't record when someone was last on your site. Last Seen records each person's last visit (not just their last login, since "Remember me" keeps people signed in for two weeks) and shows it on Users > All Users.

* **Nothing to set up.** No settings page.
* **Not blank on day one.** Fills in everyone who is signed in right now from WordPress's own sessions.
* **Light.** At most one small write per person every 15 minutes. Idle wp-admin tabs don't count.
* **Sort and filter.** A sortable Last seen column and Seen this month, Away 90+ days and Not seen views.
* **Membership-aware.** Shows Active member tags for MemberPress and course counts for LearnDash when they are active.
* **CSV export** of the current view, safe to open in a spreadsheet.
* **Member activity dashboard widget.**
* **Privacy tools.** Included in Export and Erase Personal Data.

= For developers =

Filters: `last_seen_capability`, `last_seen_away_days`, `last_seen_throttle`, `last_seen_track_user`, `last_seen_member_info`, `last_seen_csv_row`. Action: `last_seen_recorded` ( $user_id, $time, $context ).

== Installation ==

1. Upload the `last-seen` folder to `/wp-content/plugins/`, or upload the ZIP in Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to Users > All Users.

== Frequently Asked Questions ==

= Why does someone show "No visits since" the activation date? =

WordPress keeps no history of past visits. People who were signed in when you activated the plugin are filled in from their sessions; everyone else gets a time on their next visit.

= Does it slow the site down? =

For signed-in people it saves one timestamp at most every 15 minutes. Visitors who aren't logged in are not tracked at all.

= Who can see the data? =

Users with the `list_users` capability (administrators). Change it with the `last_seen_capability` filter.

== Changelog ==

= 1.0.0 =
* First release.
