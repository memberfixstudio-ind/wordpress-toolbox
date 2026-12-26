# Changelog

## Unreleased

- An invalid selector added through `notice_tray_keep_selectors` no longer disables the built-in ones (errors and "Settings saved" stay on the page), and non-string entries are ignored.
- Deleting the plugin now removes the saved per-user "tray off" choice (`notice_tray_paused` user meta).
- Screen readers are now told when the notice count changes while the tray is closed (the live region no longer sits inside the hidden panel).
- Tab and Shift+Tab now stay inside the open tray instead of walking out to the browser, because the panel sits at the end of the page.
- The tray now opens on the left, and its notices, close button and count badge are mirrored, on right-to-left sites.
- Added a WordPress.org-format `readme.txt`.

## 1.0.0

- First release.
