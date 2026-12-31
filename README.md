# Developer Assist (`local_devassist`)

Back up and restore your Moodle site, and build plugins faster.

- **Backup and restore** additional plugins, database records and files.
- **Add to a plugin:** observers, hook callbacks, tasks, web services, events, messages, caches, `lib.php` callbacks and more.
- **Edit safely:** capability, db file and file editors which show every change before writing it.
- **Check a plugin** before you release it, find missing language strings, and reset many courses at once.

![The Developing page](docs/images/admin-developing.png)

![Adding an event observer](docs/images/developer-add-observer.png)

## Guides

| Guide | For |
|---|---|
| [Site administrators](docs/admin-guide.md) | Installing, backup and restore |
| [Advanced](docs/advanced-guide.md) | Developer tools, settings, command line, troubleshooting |
| [Teachers](docs/user-guide.md) | Resetting several courses |

## Requirements

- Moodle 5.2 or 5.3
- Cron running

## Install

Upload the ZIP file at *Site administration → Plugins → Install plugins*, or copy the folder to `public/local/devassist` and visit *Site administration → Notifications*.

## Code tools are locked

Tools which run or write code need this line in `config.php`, on **development sites only**:

```php
$CFG->local_devassist_allowcodetools = true;
```

See [unlocking the code tools](docs/advanced-guide.md#unlocking-the-code-tools).

## Privacy

The plugin stores no personal data. Its backups are copies of your site's data: keep them safe. See [privacy](docs/advanced-guide.md#privacy).

## License

GNU GPL v3 or later. Copyright Mohammad Farouk.
