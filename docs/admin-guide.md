# Developer Assist: guide for site administrators

This guide covers installing Developer Assist, backing up and restoring a site, and deciding who may use its developer tools. It assumes you manage a Moodle site but don't write code.

- Permissions, every setting, command line scripts and troubleshooting are in the [advanced guide](advanced-guide.md).
- Teachers who reset courses have a short [user guide](user-guide.md).

## What it does

Developer Assist adds two links under *Site administration → Development → Developer Assistant Tools*:

- **Backup and restore**: back up your additional plugins, database records or files, and restore them later or on another server.
- **Developing**: tools for people who write plugins. You can also reset many courses at once from here.

![The Backup and restore page](images/admin-backup-page.png)

## Before you start

- Moodle 5.2 or 5.3.
- Cron running. Course reset happens in the background.
- Enough free disk space in the Moodle data folder for your backups.

Decide what kind of site this is. **Backup, restore of database records and course reset** work on any site. The tools which run or write code are for **development sites only**, and stay locked until someone with access to the server unlocks them.

## Install

1. Download the plugin as a ZIP file.
2. Go to *Site administration → Plugins → Install plugins*, upload the ZIP and follow the steps.
3. On the upgrade page, check the settings offered and press **Save changes**.

To install by hand instead, copy the folder to `public/local/devassist` and visit *Site administration → Notifications*.

## Set it up

Open *Site administration → Plugins → Local plugins → Developer Assist*.

![Developer Assist settings](images/admin-settings.png)

| Setting | When to change it |
|---|---|
| **Enable developer tools** | Off by default. Turn it on only if someone develops plugins on this site. |
| **Default copyright for new files** and **Default license for new files** | Only matter to developers. |

On a production site, leave **Enable developer tools** off. Even with it on, the tools which run or write code stay locked until the server is unlocked, and the Developing page says so:

![The Developing page with the code tools locked](images/admin-developing-locked.png)

## Who can do what

- Only people with the site configuration permission (normally site administrators) can open the two pages, back up and restore.
- Anyone who may reset a course, such as an editing teacher, can use the bulk course reset page if they have its address. It lists only the courses they may reset.

## Back up

1. Open **Backup and restore**, then **Backup plugins, files or database records.**
2. Choose **What to back up**: plugins, database records or files.
3. Choose an **Archive format**. zip works everywhere.
4. Press **Backup**. The site goes into maintenance mode until the backup finishes. Don't close or refresh the window.

![The backup form](images/admin-backup-form.png)

The page **Backup files list** shows the copies still on the server. Download the ones you want to keep: they sit in Moodle's temporary folder, and Moodle deletes them after some days.

**Backups of database records and files contain your users' personal data**, including password hashes. Store them as carefully as the site itself.

## Restore

Restoring replaces data and can't be undone. It is experimental, so try it on a test copy of your site first, and make sure you have another backup made by your usual tools.

1. Install the same Moodle version and this plugin on the target site.
2. Restore **plugins** first, then install them from *Site administration → Notifications*.
3. Restore **database records**, then **files**.

For each step, open **Restore**, choose a copy in **Restore from** (or upload all its parts), tick **I understand that this replaces data of this site** and press **Restore**.

![The restore form](images/admin-restore-form.png)

Restoring plugins and files writes into the site's folders, so those two need the [unlock line](advanced-guide.md#unlocking-the-code-tools) in `config.php`, even on a site which isn't for development. Add it on the target site just for the restore, and **remove it straight afterwards**. Restoring database records doesn't need it.

## Daily care

There's nothing to do day to day. Delete old copies from **Backup files list** when you no longer need them.

## Moodle app

The plugin adds nothing to the Moodle app.

## Removing the plugin

Uninstall it from *Site administration → Plugins → Plugins overview*. Two folders in the Moodle data folder are not removed: `temp/local_devassist` (backups) and `local_devassist_history` (earlier copies of edited files). Delete them by hand if you don't need them.
