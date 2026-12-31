# Developer Assist: advanced guide

For plugin developers, and for administrators who need to unlock the developer tools or find out why something didn't work. Start with the [administrator guide](admin-guide.md) for installation, backup and restore.

## Permissions

The plugin adds no capabilities of its own. It uses Moodle's:

| To | Needs |
|---|---|
| Open the two admin pages, back up, restore, use the developer tools | `moodle/site:config` |
| Reset courses in bulk | `moodle/course:reset` in each course |

## Unlocking the code tools

The tools which run code, or write code and configuration files, need this line in `config.php`, above the line which includes `lib/setup.php`:

```php
$CFG->local_devassist_allowcodetools = true;
```

A value stored in the database doesn't count, so these tools can't be switched on from a browser. **Add it on development sites only.** Anyone who can then log in as an administrator can run any code on your server. The one exception is restoring files or plugins: add the line for the restore and remove it straight afterwards.

The developer pages also need **Enable developer tools** turned on; restoring files and plugins needs only the line. The line unlocks: the file editor, the db file editors, the capability editor, **Add to a plugin**, the language sorter, **Evaluate a php code**, the multi-site tool, writing translation files, restoring files and plugins, and the error log lines on the plugin page.

## Settings

*Site administration → Plugins → Local plugins → Developer Assist*

| Setting (config name in `local_devassist`) | Default | What it does | Change it when |
|---|---|---|---|
| Default copyright for new files (`def_copyright`) | Empty: your name and email | Written after the year in the header of generated files | Files should carry your organisation's name. |
| Default license for new files (`def_license`) | Empty: GNU GPL v3 or later | Written in the `@license` line | You use another license. |
| Enable developer tools (`devtoolsenabled`) | Off | Opens the developer pages | Someone develops plugins here. |

One more value has no field on the settings page. `bundle_archive` puts the parts of a split backup into a single archive: `php admin/cli/cfg.php --component=local_devassist --name=bundle_archive --set=1`.

## The developing page

![The Developing page](images/admin-developing.png)

It shows a message instead of a button for each tool which is closed. It also links to Moodle's and other installed developer tools, such as Code checker, PHPdoc check, XMLDB editor, scheduled tasks and **Purge all caches**. The first time you open an editing tool in a session, it asks **Are you a developer?**

### One plugin at a glance

Choose a plugin to see its versions, dependencies, tables, capabilities, tasks, web services, events and hooks, the commands which run its tests, and links to the tools with the plugin already chosen. **Download a release ZIP** packs an additional plugin without hidden files, `node_modules` and files marked `export-ignore`.

![One plugin at a glance](images/developer-plugin.png)

### Plugin release check

Lists likely problems before you publish: missing values in `version.php`, a missing privacy provider, third party libraries listed but missing, upgrade steps without savepoints, a database which differs from `db/install.xml`, capabilities without name strings, missing language strings, JavaScript which wasn't rebuilt and debugging leftovers. It doesn't replace the code checker or your tests.

![A release check](images/developer-release-check.png)

### Add to a plugin

Adds an event observer or hook callback with its class and method, a scheduled task, web service, event, message, cache, `lib.php` callback, routed page, payment or privacy provider, or upgrade step. Press **Show changes**, read the difference, then **Save changes**. Nothing which is already there is replaced.

![Adding an event observer](images/developer-add-observer.png)

### Edit the db files

Changes one entry at a time in `db/tasks.php`, `events.php`, `hooks.php`, `services.php`, `messages.php` and `caches.php`, keeping constants and comments. A file whose list isn't one array written out in full has to be edited in the file editor.

![Editing db/tasks.php](images/developer-db-files.png)

### Capabilities

Adds, changes and deletes entries of `db/access.php`. It shows the difference first and can raise the plugin's version number. It doesn't deprecate capabilities.

![The capability editor](images/developer-capabilities.png)

### Edit plugin files

Works inside one additional plugin, never on Moodle's own files. It edits text files up to 1 MB, shows the changes before saving, refuses PHP, XML, SVG and JSON with a syntax error, and refuses to overwrite a file which changed after you opened it. Earlier copies can be compared and restored.

Changing a file in `amd/src` doesn't rebuild it: run grunt.

### Other tools

- **Search for missing language string:** finds strings the code asks for but the language file lacks, and possibly unused or untranslated ones. It can write them into the language file.
- **Language strings sorter:** sorts a plugin's language files by key.
- **Evaluate a php code:** runs PHP inside a database transaction, which is rolled back if the code throws an error. Changes to files or other systems aren't undone.
- **Multi-site config manager:** creates a `config.php` for another site with its own database and data folder, and turns `config.php` into a loader, keeping a copy. Back up `config.php` yourself first. Create the empty database and data folder, then install Moodle there.

## Backup and restore in detail

- Database backups leave out the tables `logstore_standard_log`, `log`, `config_log` and `sessions` by default.
- File and database backups leave out draft files, the recycle bin and assignment PDF feedback by default.
- Formats: zip, and tar.gz, tar.bz2, tar.xz or tar.zst when the server can write them. The restoring server needs the same one.
- Restoring database records empties each table in the backup and fills it again. All records load in one transaction. Tables which aren't in the backup are renamed with `_del`; delete them by hand when you're sure.
- The site is in maintenance mode while a backup or restore runs.

## Command line

Run these from the Moodle folder. Anyone with server access can use them, so they don't need the unlock line.

```
php public/local/devassist/cli/missing_strings.php --type=local --plugin=myplugin
php public/local/devassist/cli/lang_sorter.php --type=local --plugin=myplugin
php public/local/devassist/cli/capabilities.php --type=local --plugin=myplugin --list
php public/local/devassist/cli/multiconfig.php --help
```

## Tasks

| Task | Type | When |
|---|---|---|
| Bulk course reset (`\local_devassist\task\reset_courses`) | Ad hoc | Queued when you press **Reset courses** |

## Notifications, events and web services

The plugin sends no notifications, defines no events and has no web services.

## Privacy

The plugin's privacy provider states that it stores no personal data. Its backups are copies of your site's data, though, and earlier copies of edited files stay in `local_devassist_history` in the data folder.

## Troubleshooting

| What you see | Cause and fix |
|---|---|
| "This page is closed until the setting "Enable developer tools" of Developer Assist is turned on." | Turn the setting on, on a development site. |
| "Tools which run or write code, including the restore of files and plugins, are locked on this site." | Add the line from [unlocking the code tools](#unlocking-the-code-tools) to `config.php`. |
| "The file changed after you opened it, so nothing was saved. Open it again." | Someone or something else edited the file. |
| "The parts of the backup are not complete" | Upload every part of the backup together. |
| "The backup file of the table … cannot be read. Nothing was restored." | The archive is damaged. Copy it again or make a new backup. |
| The site stays in maintenance mode | A backup or restore was interrupted. Run `php admin/cli/maintenance.php --disable`, then check the site. |
| A course reset never happens | Cron isn't running. |

## Upgrading

From 2.2.0 to 2.3.0, the code tools become locked. Add the line to `config.php` on your development site. Capability editing and file editing now work only inside additional plugins.
