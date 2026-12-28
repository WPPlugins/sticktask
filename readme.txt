=== StickTask ===
Contributors: manhastudio
Tags: sticky notes, task management, team collaboration, admin notes, productivity
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage contextual notes, team tasks, and collaboration directly in WordPress with a floating workspace.

== Description ==

StickTask is a lightweight collaboration and task management plugin that provides authorized WordPress team members with a floating workspace for contextual notes, task assignments, and activity tracking.

The workspace is a small panel that sits in the corner of the screen in wp-admin and, for logged-in team members, on the frontend of the site. Notes can be global or attached to the page or post you are viewing, so instructions stay next to the content they are about.

StickTask is fully functional as distributed. Every feature described here is included in this plugin and works without an account, license key or external service.

= Features =

* **Floating workspace:** a panel you can drag, minimize and restore. Its position is remembered in your browser and can be reset from Settings.
* **Notes and tasks:** title and Markdown description, assignee, status (To Do, In Progress, Completed), priority (Low, Medium, High, Urgent) and an optional due date. Overdue tasks are highlighted.
* **Global and page-specific notes:** notes are global by default; attach a note to the current page or post, then use the "This Page" filter to see the notes for that page together with global notes.
* **Replies and @mentions:** reply to a note, mention team members with @name (with autocomplete), and see who was mentioned in the note's activity.
* **Activity history:** each note keeps a timeline of creation, edits, status, priority and due-date changes, reassignments, pins and replies.
* **Search and filters:** search notes and filter them by status.
* **Pinning:** keep important notes at the top of the list.
* **Formatting:** basic Markdown for **bold**, *italic*, `code` and links.
* **Light and dark modes, keyboard shortcuts and sound:** `n` creates a note and `/` focuses search (shortcuts are ignored while you type in fields and editors), `Esc` closes dialogs, and an optional sound plays after your own updates.

= Who can use StickTask =

StickTask is designed for site team members. It is available to users who can manage options or edit others' posts, which by default means **Administrators and Editors** (custom roles with these capabilities also work).

* The creator of a note can edit, pin, reassign and delete it.
* Administrators can edit and delete any note.
* The creator, the assignee and Administrators can change a note's status.
* Authors, Contributors, Subscribers and visitors cannot see the workspace, its notes or its replies.

= Privacy =

StickTask stores notes, replies, task details and activity history in your WordPress database. StickTask itself makes no external requests, loads no third-party scripts or fonts, and has no tracking or analytics. Team member avatars are displayed through WordPress's own avatar setting (Gravatar by default, as elsewhere in wp-admin). Widget position, minimized state and dark-mode preference are stored in each team member's browser (localStorage). StickTask adds suggested text to the Privacy Policy guide under Settings > Privacy.

= Credits =

The interface icons are from, or based on, Feather (https://feathericons.com), Copyright (c) 2013-2023 Cole Bemis, released under the MIT License. The full license text is included in `licenses/feather-icons-LICENSE.txt`.

== Installation ==

1. In wp-admin, go to Plugins > Add New, search for "StickTask", then install and activate it. Alternatively, upload the `sticktask` folder to `/wp-content/plugins/` and activate it on the Plugins screen.
2. Log in as an Administrator or Editor. The StickTask panel appears in the bottom-right corner of the screen.
3. Click **+** to create your first note.

== Frequently Asked Questions ==

= Who can see the notes? =

Only logged-in users who can manage options or edit others' posts (Administrators and Editors by default). Notes and replies are not available to other users or visitors, in the panel, the REST API, feeds or comment lists.

= Can I use it on the frontend? =

Yes. When you are logged in as a team member, the panel also appears on the public pages of your site. On a single page or post you can attach notes to that page.

= What happens when I delete a note? =

It is moved to the trash. Administrators can restore or permanently delete it from the StickTask > All Notes screen.

= What happens to my data if I deactivate or delete the plugin? =

Deactivating keeps all notes and settings. Deleting the plugin from the Plugins screen permanently removes all StickTask notes (including trashed ones), their replies and activity history, and the StickTask user settings. On multisite this is done for every site in the network.

= Does StickTask send data anywhere? =

No. All StickTask data stays in your WordPress database. Avatars are loaded the same way as everywhere else in WordPress, according to your Settings > Discussion avatar options.

== Screenshots ==

1. The floating StickTask workspace in the WordPress dashboard, with priorities, due dates, assignees and statuses.
2. Create a note with a title, description, assignee, status, priority and due date, and attach it to the current page.
3. Search notes and filter by status. This search shows To Do, In Progress and Completed tasks together.
4. Discuss a task in replies and mention team members with @name.
5. Use StickTask on the frontend. The “This Page” filter shows the notes for the current page together with global notes.
6. The activity history of a note, shown in dark mode.

== Changelog ==

= 1.0.7 =
* Security: notes, note meta and replies are no longer exposed through the core REST API (`/wp/v2/`), comment feeds, comment lists or widgets.
* Security: note screens in wp-admin now follow the StickTask access model. Authors and Contributors no longer see the StickTask menu, and Editors can only edit or delete their own notes.
* Security: fixed an attribute-injection issue in Markdown links. Only http, https and mailto links are rendered.
* Security: every REST route now validates note IDs (existing, published StickTask notes only) and enforces ownership, with 403 errors for changes the user is not allowed to make.
* Security: status, priority, due date, assignee, page and settings values are validated against allowed values.
* Replies no longer trigger comment notification emails, flood checks or anti-spam services.
* The assignee and mention list only includes users who can use StickTask, and email addresses are no longer loaded.
* Administrators can now edit and delete any note.
* Priority, due date (with an overdue state) and pinned state are shown on note cards.
* The activity history now records priority and due-date changes and shows translated labels.
* Error messages are shown when a request fails, instead of a success message.
* Keyboard shortcuts no longer fire while typing in editors or when modifier keys are held.
* The widget stays inside the window when it is resized and has a "Reset position" setting. Dragging now uses pointer events.
* Accessibility: visible keyboard focus, labelled dialogs with focus handling, keyboard-operable menus and status control, and reduced-motion support.
* Fixed replies showing "(edited)" on sites whose timezone is not UTC.
* Fixed the unread count using the wrong time zone.
* Faster note list: no slow meta queries, cached user lookups and a bounded result set.
* All interface text is translatable.
* Uninstall now also removes trashed notes and supports multisite.
* Added suggested Privacy Policy text.
* Added the license notice and credit for the Feather interface icons.

= 1.0.1 to 1.0.6 =
* Changes made during the WordPress.org plugin review (these versions were not published): plugin REST API restricted to Administrators and Editors, note type checks on reply endpoints, prefixed uninstall variables, and readme updates.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.7 =
Security and privacy update. Notes and replies are no longer readable through core WordPress endpoints. Upgrading is recommended.
