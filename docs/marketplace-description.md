# Marketplace listing text

Text for the Marketplace listing of `local_devassist`. **It describes version 2.3.0: don't paste it before 2.3.0 is released.** Listing text can only be edited by hand on the site.

## Short description

Backup and restore for your site, and tools for plugin developers: add observers, tasks and web services, edit db files and capabilities, check a plugin before release.

## Full description

Developer Assist puts the jobs around a Moodle site and its plugins in two admin pages.

**Backup and restore.** Back up your additional plugins, database records or files, in zip or tar formats, split into parts if you like, and restore them on this or another server.

**One plugin at a glance.** Versions, tables, capabilities, tasks, web services, events and hooks, with a release check and a release ZIP.

**Write less boilerplate.** Add an event observer, hook callback, task, web service, event, message, cache, `lib.php` callback, routed page, payment or privacy provider or upgrade step. You see every change before it is written.

**Edit safely.** Capability, db file and file editors which show the difference, keep earlier copies and refuse broken or outdated saves.

**Language strings.** Find missing, unused and untranslated strings and sort language files.

**Also:** bulk course reset, a PHP test page and a multi-site configuration tool.

**Safe by default.** Developer tools are off after installation, and the ones which run or write code stay locked until `config.php` allows them. Use them on development sites only.

**Requirements:** Moodle 5.2 or 5.3.

**Guides:** administrators, developers and teachers, in the `docs` folder of the [source repository](https://github.com/fmido88/moodle-local_devassist/tree/main/docs).

## Not in 2.2.0

If the listing must be updated while 2.2.0 is the latest release, leave out: the plugin page and release ZIP, **Add to a plugin**, the db file editors, the safer file and capability editors, the two-page layout, the `config.php` lock and Moodle 5.3.
