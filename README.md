# WordPress Toolbox

**Small, focused WordPress plugins, one new one each week.**

Each folder here is a complete plugin you can zip and upload. They follow the same rules as my other plugins: they work the moment they're activated, keep settings to a minimum and look at home in wp-admin.

## Plugins

| Plugin | What it does | Added |
| --- | --- | --- |
| [**Cron Checkup**](cron-checkup/) | Adds **Tools → Cron Checkup**: every scheduled event with the plugin it comes from and whether it ran on time. Flags the late and missed events behind the Site Health warning, runs any event now and removes events nothing handles any more, with one-click undo. | 2027-01-02 |
| [**Last Seen**](last-seen/) | Records when each person was last on the site, not just when they last logged in. Adds a sortable **Last seen** column and *Seen this month*, *Away 90+ days* and *Not seen* views to **Users**, a CSV export and a dashboard summary, with MemberPress and LearnDash details when active. | 2026-12-26 |
| [**On This Page**](on-this-page/) | A table of contents block built from the headings on the page. Adds missing anchors, stays in sync as you edit, highlights the section being read and can be numbered or collapsible. | 2026-12-19 |
| [**Where Used**](where-used/) | Adds a **Used in** column to the Media Library and a **Used in** list to each file's details: the posts, pages, templates and featured images that use it, plus the site icon and logo. *Delete Permanently* warns when a file is still in use. | 2026-12-12 |
| [**Autoload Checkup**](autoload-checkup/) | Adds **Tools → Autoload Checkup**: the options behind the Site Health "Autoloaded options" warning, largest first, with the plugin they likely come from. Stops autoloading the ones you pick, with one-click undo. Nothing is deleted. | 2026-12-05 |
| [**Members Only**](members-only/) | A block that shows the blocks inside it only to signed-in or signed-out visitors, chosen roles, MemberPress members or LearnDash students. Everyone else sees a short Log in message, or nothing. | 2026-11-28 |
| [**Session Watch**](session-watch/) | Adds **Users → Signed in**: every active session with its device, IP address and login time. Flags accounts signed in from several IP addresses and signs out one device, one person or everyone else. | 2026-11-21 |
| [**Notice Tray**](notice-tray/) | Moves plugin and theme notices off the top of every admin screen into a tray in the admin bar, with a count. Errors stay visible. | 2026-11-14 |

New plugins are added to the top of this table.

## Install a plugin

1. Download this repository as a ZIP and unzip it.
2. Zip the folder of the plugin you want, for example `plugin-name/`.
3. Upload it in **Plugins → Add New → Upload Plugin** and activate it.

## Checks

A GitHub Actions workflow lints every PHP file on PHP 7.4, 8.1 and 8.3 and syntax-checks every JavaScript file, so a plugin that declares PHP 7.4 support can't quietly use newer syntax.

## License

GPL-2.0-or-later. Built by [Rohan Salave](https://www.linkedin.com/in/rohan-salave-362475189/).
