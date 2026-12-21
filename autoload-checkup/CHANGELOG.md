# Changelog

## Unreleased

- A malformed request that sends the option name as an array no longer triggers a PHP "Array to string conversion" warning; it is treated as an empty name and rejected.
- Deleting the plugin on a multisite network now removes the stopped-options list from every site, not only the main one.

## 1.0.0

- First release.
