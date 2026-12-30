# Changelog

## Unreleased

- Fixed: chosen roles whose slug has capital letters (created with `add_role( 'Premium', ... )`) never matched, because the saved slugs were lowercased before the check. Slugs are now compared as stored.
- New `members_only_editor_choices_limit` filter: sites with more than 200 memberships or courses can raise the number the sidebar pickers list.
- The "Shown to" bar in the editor now reads "Members of ..." for MemberPress audiences, matching the label editors see on the front end.
- Added `languages/members-only.pot`, a translation template for the PHP, editor and block.json strings, so the plugin can be translated without hunting for strings.

## 1.0.0

- First release.
