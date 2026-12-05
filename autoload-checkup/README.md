# Autoload Checkup

**Shows which options are behind the "Autoloaded options could affect performance" warning, and stops autoloading the ones you choose, with one-click undo.**

Since WordPress 6.6, Site Health flags a critical issue when autoloaded options add up to more than 800 KB. Those options are loaded from the database on every single page, admin or front end, whether the page needs them or not. The warning tells you the total, but not which options are to blame or which plugin left them there, and the usual advice is to open phpMyAdmin and edit the `wp_options` table by hand. Autoload Checkup puts the answer on one screen in wp-admin.

![Tools → Autoload Checkup, showing the autoloaded total within the limit, the largest options with the plugin they likely come from, and two options stopped from here with Autoload again buttons](screenshot.png)

*The plugins and options in the screenshot are demo data with made-up names.*

## Why it's nice to use

- **Nothing to set up.** Activate it and open **Tools → Autoload Checkup**. The Site Health warning links straight to it, and so does the Plugins screen.
- **See the problem at a glance.** The total loaded on every page, measured against the same limit Site Health uses, turns amber as you get close and red when you're over.
- **Know who left it there.** Each option is matched to the installed plugin or theme it likely belongs to. Options from *inactive* plugins and options nothing claims any more are highlighted, because those are the easiest wins.
- **Safe by design.** Stopping autoload only changes one flag. Nothing is deleted, and the option is still there when a plugin asks for it. WordPress's own options (such as `cron`, `active_plugins` and user roles) are never offered for change.
- **Every change can be undone.** Options you stop are listed with the size saved and an **Autoload again** button. If a plugin switches autoload back on when it saves its settings, the list says so and offers **Stop again**.
- **Accessible.** Real buttons and tables, each button names its option for screen readers, the size bars are decorative with the numbers in text, and the bars stay visible in Windows High Contrast mode. Works on phones.

## Usage

1. Activate the plugin.
2. Go to **Tools → Autoload Checkup** (or follow the link on the Site Health warning).
3. Look for large options from inactive plugins, unknown sources or caches, and click **Stop autoloading**.
4. Check the site. If anything looks wrong, click **Autoload again** under *Stopped from here*.

## For developers

| Hook | Type | What it does |
| --- | --- | --- |
| `autoload_checkup_capability` | filter | Capability needed to use the screen. Default `manage_options` |
| `autoload_checkup_rows` | filter | How many of the largest options to list. Default `30`, at most `500` |
| `autoload_checkup_min_bytes` | filter | Smallest option, in bytes, worth listing. Default `1024` |
| `autoload_checkup_protected` | filter | Whether an option is kept autoloading and never offered for change (`$protected`, `$name`) |
| `autoload_checkup_source` | filter | The guessed source of an option: `label` and `kind` (`$source`, `$name`) |
| `autoload_checkup_stopped` | action | Fires after an option stops autoloading (`$name`) |
| `autoload_checkup_restored` | action | Fires after an option autoloads again (`$name`) |

Protect an option of your own plugin:

```php
add_filter( 'autoload_checkup_protected', function ( $protected, $name ) {
	return 0 === strpos( $name, 'my_plugin_' ) ? true : $protected;
}, 10, 2 );
```

The limit comes from WordPress's own `site_status_autoloaded_options_size_limit` filter, so a site that changes the Site Health threshold sees the same number here. Changes use `wp_set_option_autoload()`, which also clears the options cache. Every button posts to `admin-post.php` with a nonce tied to that exact option name and checks the capability. Options stopped from this screen are remembered in the `autoload_checkup_stopped` option (not autoloaded); `uninstall.php` removes that list when the plugin is deleted, and the autoload changes themselves stay in place.

The "likely from" column is a guess based on option name prefixes, plugin folder names and text domains, so a plugin that uses a short or unrelated prefix shows up as *Unknown*. Check before you stop an option you don't recognise.

## Install

1. Download the [toolbox repository](https://github.com/memberfixstudio-ind/wordpress-toolbox) as a ZIP and unzip it.
2. Zip the `autoload-checkup/` folder.
3. In WordPress go to **Plugins → Add New → Upload Plugin**, upload it and activate it.

Requires WordPress 6.6+ and PHP 7.4+. No build step. It's plain PHP, CSS and JavaScript.

## Files

```
autoload-checkup.php             Tools screen, source guessing, stop and undo handlers, Site Health link
uninstall.php                    Removes the list of stopped options when the plugin is deleted
assets/autoload-checkup.css      Summary cards, size bars and badges
assets/autoload-checkup.js       Stops double submits (loaded with defer)
```

## License

GPL-2.0-or-later. Built by [Rohan Salave](https://www.linkedin.com/in/rohan-salave-362475189/).
