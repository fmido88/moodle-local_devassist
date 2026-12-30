<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Plugin strings are defined here.
 *
 * @package     local_devassist
 * @category    string
 * @copyright   2024 MohammadFarouk <phun.for.physics@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();


$string['about_callbacks'] = 'Hook callbacks';
$string['about_capabilities'] = 'Capabilities';
$string['about_dependencies'] = 'Depends on';
$string['about_errors'] = 'Latest lines of the error log about this plugin';
$string['about_events'] = 'Events';
$string['about_fields'] = 'Fields';
$string['about_functions'] = 'Web service functions';
$string['about_hooks'] = 'Hooks it defines';
$string['about_missingtable'] = 'Not in the database';
$string['about_noerrors'] = 'No line of the latest part of the log names it.';
$string['about_nolog'] = 'PHP has no error log file which this site can read.';
$string['about_path'] = 'Folder';
$string['about_records'] = 'Records';
$string['about_release'] = 'Release';
$string['about_strings'] = 'English strings';
$string['about_tables'] = 'Database tables';
$string['about_tasks'] = 'Scheduled tasks';
$string['about_versiondb'] = 'Installed version';
$string['about_versiondisk'] = 'Version of the code';
$string['add_cache'] = 'Cache';
$string['add_callback'] = 'lib.php callback';
$string['add_event'] = 'Event';
$string['add_hook'] = 'Hook callback';
$string['add_message'] = 'Message';
$string['add_observer'] = 'Event observer';
$string['add_payment'] = 'Payment provider';
$string['add_privacy'] = 'Privacy provider';
$string['add_route'] = 'Routed page';
$string['add_task'] = 'Scheduled task';
$string['add_upgradestep'] = 'Upgrade step';
$string['add_webservice'] = 'Web service';
$string['addentry'] = 'Add an entry';
$string['addmore'] = 'Add more';
$string['addpart'] = 'Add to a plugin';
$string['advancebackup'] = 'Advanced backup options';


$string['alreadythere'] = '{$a} is already there, nothing was changed.';
$string['backup_confirm'] = 'Your are about to create backup for the selected type of backup and download it as a zip file, this will take some time and get downloaded automatically after it.';
$string['backup_database_tables'] = 'Backup database records';
$string['backup_file_warning'] = 'WARNING! This action will change the content of the file {$a} Make sure you have a backup from it';
$string['backup_files'] = 'Backup files';
$string['backup_format'] = 'Archive format';
$string['backup_format_help'] = 'zip works everywhere. The tar formats make smaller files and take longer. Only formats this server can write are listed, and the server which restores needs the same one.';
$string['backup_general_warning'] = 'WARNING! Please backup the plugin files before submitting the form as these actions may change some of its files content';
$string['backup_instruction'] = 'If you use this backup and restore for migration, you should backup and restore all things but for upgrading you only need backing up plugins and restore it manually before upgrade script run.
<br>In order to restore these data after migration you should do it in order:
<br>1- install new moodle in the new location.
<br>2- restore plugins
<br>3- install these plugins by going to \admin\index.php
<br>4- restore files
<br>5- restore database records
<br><br>This tool is still considered to be experimental so use it with cation.';
$string['backup_plugins'] = 'Backup plugins';
$string['backup_temporary'] = 'These copies are in the temporary folder, Moodle deletes them after some days. Download what you want to keep.';
$string['backup_type'] = 'What you want to backup?';
$string['backup_type_help'] = 'Select what you want to backup:
Plugins: backup all additional plugins in a single zip file.
Database tables: All database tables except log store.
Files: all moodle data saved files in the system except draft and assignment feedbacks.';
$string['backupfileslist'] = 'Backup files list';
$string['backups'] = 'Backup plugins, files or database records.';
$string['backuptime'] = 'Backup time';
$string['backuptools'] = 'Backup and restore';
$string['buildnotupdated'] = 'This changes the JavaScript source only. Run grunt to update the built file which the site uses.';
$string['bulkresetcourses'] = 'Bulk reset courses';


$string['bumpversion'] = 'Also raise the version number in version.php';
$string['cannot_write_file'] = 'Error while try to write the lang file';
$string['cap_edit'] = 'Edit capabilities on access.php file';
$string['cap_edit_component'] = 'Edit capabilities for component ({$a})';
$string['cap_edit_page'] = 'Add/Edit capability in access.php files';
$string['capability_deprecation_warn'] = 'WARNING! This tool not edit or deprecate capabilities, and if the original file has a deprecated capability it may misbehave and you must re-edit it manually.';
$string['capname'] = 'Capability name';
$string['capno'] = 'Capability {$a}';
$string['captype'] = 'Capability type';
$string['changes'] = 'Changes';
$string['changessaved'] = 'Saved. Copies of the replaced files were kept.';
$string['check_build'] = 'JavaScript source without a built file';
$string['check_capstring'] = 'Capability without a name string';
$string['check_component'] = 'version.php names another component';
$string['check_database'] = 'Database differs from db/install.xml';
$string['check_debug'] = 'Possible debugging leftover';
$string['check_passed'] = 'Nothing was found.';
$string['check_privacy'] = 'No privacy provider';
$string['check_savepoint'] = 'Upgrade step without its savepoint';
$string['check_savepointfuture'] = 'Savepoint newer than version.php';
$string['check_stale'] = 'JavaScript source changed since it was built';
$string['check_string'] = 'Missing language string';
$string['check_thirdparty'] = 'Listed in thirdpartylibs.xml but missing';
$string['check_version'] = 'Not set in version.php';
$string['chunksize'] = 'Chunk size';
$string['chunksize_help'] = 'The max size of the output chunks (zip files) as if the backed up data exceeds this size it will divided into several files.';
$string['clonepermissionsfrom'] = 'Clone permission from:';
$string['codetoolslocked'] = 'Tools which run or write code, including the restore of files and plugins, are locked on this site. On a development site only, add $CFG->local_devassist_allowcodetools = true; to config.php.';
$string['comparerestore'] = 'Compare and restore';
$string['contextlevel'] = 'Context Level';


$string['dbfiles'] = 'Edit the db files';
$string['def_copyright'] = 'Default copyright for new files';
$string['def_copyright_desc'] = 'If you left it empty the name of the editing user and email will be put by default.';
$string['def_license'] = 'Default license for new file';
$string['def_license_desc'] = 'leaving empty will use GNU GPL v3 by default';
$string['delete'] = 'Delete';
$string['devassist_settings'] = 'Settings of Developer Assistant';
$string['developerconfirmation'] = 'Are you a developer?';
$string['developerconfirmationbutton'] = 'Yes, I\'m a developer and I know what I\'m doing.';
$string['developerconfirmationtext'] = 'Make sure you know what are you doing before you use this page. This plugin is meant to be used on developing environment not a production site and by a developer.
This page could change the plugin file content, so make sure that you have a backup of these files before doing anything. ';
$string['developerwarning'] = 'This page could change the plugin file content or database, so make sure that you have a backup of these files before doing anything.';
$string['developing'] = 'Developing';
$string['devtools'] = 'Developer Assistant Tools';
$string['download'] = 'Download';
$string['downloadfile'] = 'Download {$a}';


$string['earliercopies'] = 'Earlier copies';
$string['editpluginserverfiles'] = 'Edit plugin php files';
$string['enabledevtools'] = 'Enable developer tools';
$string['enabledevtools_desc'] = 'Enable the access to development pages, this must be enabled only if you are a developer and know the risks.<br />
The developer tools available:
<ul>
<li>Language string sorter</li>
<li>Search for missing language strings</li>
<li>Edit access file</li>
<li>Test a php code</li>
<li>Edit plugins files</li>
</ul>';
$string['enabledevtools_error'] = 'Access to this page is denied untill developer tools option is enables in the plugin setting.';
$string['evaluatephpcode'] = 'Evaluate a php code';


$string['field_callback'] = 'Callback';
$string['field_name_cache'] = 'Cache name';
$string['field_name_callback'] = 'Fragment name, for output_fragment only';
$string['field_name_event'] = 'Class name';
$string['field_name_hook'] = 'Method name';
$string['field_name_message'] = 'Message name';
$string['field_name_observer'] = 'Method name';
$string['field_name_route'] = 'Class name';
$string['field_name_task'] = 'Class name';
$string['field_name_webservice'] = 'Class name';
$string['field_target_hook'] = 'Hook class';
$string['field_target_observer'] = 'Event class';
$string['file_edit_error'] = 'Error while try to edit the file';
$string['file_edit_success'] = 'File edited successfully';
$string['filechanged'] = 'The file changed after you opened it, so nothing was saved. Open it again.';
$string['filename'] = 'File name';
$string['filenoteditable'] = 'This file cannot be edited here.';
$string['filenotwritten'] = 'The file could not be written, so nothing was changed.';
$string['filesaved'] = 'Saved {$a}. A copy of the old content was kept.';
$string['filesize'] = 'File size';
$string['ignoredfileareas'] = 'Ignored file areas';
$string['ignoredfileareas_help'] = 'Write down the list of fileareas to be ignored (This should match that in both backups of db tables and files) each in separate line
<br>each line contain:
<br>component: required
<br>filearea: optional
<br>separated by ","
<br><br>example:
<br>user, icon
<br>course, overviewfiles
<br>local_myplugin, description
<br>mod_page';
$string['ignoredtables'] = 'Ignored database tables';
$string['ignoredtables_help'] = 'Database tables to be ignored in the backup process.';
$string['instruction'] = 'Instructions';


$string['invalidname'] = 'Use lower case letters, digits and underscores, starting with a letter.';
$string['keepediting'] = 'Keep editing';
$string['kind_caches'] = 'caches';
$string['kind_functions'] = 'web service functions';
$string['kind_hooks'] = 'hook callbacks';
$string['kind_messages'] = 'messages';
$string['kind_observers'] = 'event observers';
$string['kind_services'] = 'web services';
$string['kind_tasks'] = 'scheduled tasks';
$string['lang_file_skipped'] = 'Not changed, it has code between its strings or cannot be read: {$a}';
$string['lang_sorter'] = 'Language strings sorter';
$string['language'] = 'Language';
$string['language_help'] = 'Select the language required to search the lang strings, WARNING you should search for the English language first';
$string['letters_spaces'] = 'Add line spaces between different letters';


$string['maintenance_warning'] = 'When the process started the site will enter the maintenance mode and will return after completion, the process may take a long time. Make sure to not interrupt the process by closing the window or refreshing it.';
$string['missing_lang_strings'] = 'Search for missing language string and make a local translation';
$string['missing_strings'] = 'Missing strings for component ({$a})';


$string['multisite_action'] = 'Actions';
$string['multisite_build_dynamic_error'] = 'Unable to convert config.php into the dynamic multi-site loader after creating the site configuration.';
$string['multisite_configuration_mode'] = 'Configuration mode';
$string['multisite_create'] = 'Create site config';
$string['multisite_create_description'] = 'Create a config file for another site from the current one, with its own database and data folder. Create the empty database and the folder yourself, then install Moodle there. If config.php is not a multi-site loader yet, it is converted and a copy is kept.';
$string['multisite_create_error'] = 'Unable to create the site configuration.';
$string['multisite_create_exists'] = 'Cannot create {$a}. The site may exist already, or the database or data folder is the same as this site, or config.php does not set wwwroot, dbname and dataroot.';
$string['multisite_create_title'] = 'Create a new site configuration';
$string['multisite_created'] = 'New site configuration created for {$a}.';
$string['multisite_current_config'] = 'Current config source';
$string['multisite_current_site'] = 'Active site for this request';
$string['multisite_dataroot'] = 'Data folder of the new site';
$string['multisite_dbname'] = 'Database name of the new site';
$string['multisite_delete_confirm'] = 'Delete the site-specific configuration file for {$a}? This action cannot be undone.';
$string['multisite_deleted'] = 'Deleted configuration for {$a}.';
$string['multisite_domain'] = 'Site domain or wwwroot';
$string['multisite_edit_site'] = 'Edit the configuration of {$a}';
$string['multisite_file_contents'] = 'File contents';
$string['multisite_file_path'] = 'File path';
$string['multisite_manager'] = 'Multi-site config manager';
$string['multisite_missing_domain'] = 'Please provide a domain or wwwroot for the new site configuration.';
$string['multisite_no_config'] = 'No active configuration file is available.';
$string['multisite_no_sites'] = 'No site-specific configuration files were found.';
$string['multisite_not_found'] = 'Site configuration {$a} was not found.';
$string['multisite_save_error'] = 'Failed to save configuration for {$a}.';
$string['multisite_saved'] = 'Saved configuration for {$a}.';
$string['multisite_site'] = 'Site';
$string['multisite_site_configs_title'] = 'Managed site configurations';
$string['multisite_state_title'] = 'Multi-site configuration state';
$string['multisite_status_dynamic'] = 'Dynamic multi-site loader';
$string['multisite_status_installation'] = 'Single installation config';
$string['no_missing_strings'] = 'No missing strings for component ({$a})';
$string['nobackupfiles'] = 'No backed up files found';
$string['nochanges'] = 'Nothing is different from the file.';
$string['noentries'] = 'No entries yet.';
$string['noevent'] = 'This is not an event class of this site.';
$string['nohook'] = 'This is not a hook class of this site.';
$string['noreturn'] = 'db/upgrade.php has no "return true;" to put the step before.';
$string['notoneclass'] = '{$a} does not end with a single class, add the method in the file editor.';
$string['notplainarray'] = '{$a} in this file is not one array written out in full, so change it in the file editor.';
$string['noversion'] = 'No version number was found in version.php.';
$string['numberofchunks'] = 'Number of parts';


$string['othercomponentmissingstring'] = 'The string identifier \'{$a->identifier}\' in another component \'{$a->component}\' is missing and called from this component {$a->currentcomponent}.';


$string['otherplugin'] = 'Choose another plugin';
$string['plugin_backup_confirm'] = 'Your are about to create backup of all additional plugins and download it as a zip file, this will take some time and downloaded automatically after it.';
$string['plugin_page'] = 'One plugin at a glance';
$string['plugin_type'] = 'Plugin type';
$string['pluginname'] = 'Developer  Assist';
$string['plugins_backup'] = 'Plugins backup';
$string['postrequired'] = 'Send this from the form on its page.';
$string['privacy:metadata'] = 'The Developer assist plugin does not store any personal data.';


$string['read'] = 'Capability Read';
$string['release_check'] = 'Plugin release check';
$string['release_zip'] = 'Download a release ZIP';
$string['resetcourses'] = 'Reset courses';
$string['restcoursesqueued'] = 'The course reset has been queued and will run in the background.';
$string['restore'] = 'Restore';
$string['restore_auto'] = 'Detect from the file names';
$string['restore_badfile'] = 'The backup file of the table {$a} cannot be read. Nothing was restored.';
$string['restore_badparts'] = 'The parts of the backup are not complete: {$a}';
$string['restore_badzip'] = 'The uploaded archive cannot be extracted. Check that all chunks are uploaded in order.';
$string['restore_confirm'] = 'I understand that this replaces data of this site';
$string['restore_database_tables'] = 'Restore database records';
$string['restore_database_tables_help'] = 'In order to restore database records, the moodle installation should be new and has no records added already, if the table not exist it will not be restored as this tool restores records only.
Cation: This is still experimental tool and must be used with cation, any existence record will be overridden.';
$string['restore_files'] = 'Restore files';
$string['restore_files_help'] = 'Restoring all files from a single zip file, this will not work until the database table files is restored first.';
$string['restore_files_upload'] = 'Backup file or all of its parts';
$string['restore_help'] = 'Restore files, plugins and database tables that is backed up by this plugin in another moodle installation.';
$string['restore_notables'] = 'No table files were found in the uploaded archive.';
$string['restore_plugins'] = 'Restore plugins';
$string['restore_plugins_help'] = 'The plugins will be uploaded directly to the system files, if one of the plugins already exists it will be overridden which may case misbehave in some cases, so make sure that all plugins need to be restored is not installed in this installation.';
$string['restore_source'] = 'Restore from';
$string['restore_type'] = 'What to restore?';
$string['restore_type_help'] = 'Select what you want to restore and it should match ';
$string['restore_unknowntype'] = 'The file names do not tell the kind of backup, choose it.';
$string['restore_upload'] = 'Uploaded files';
$string['restore_wrongtype'] = 'These files are another kind of backup than the chosen one.';
$string['restorefromzipfile'] = 'Restore from zip file';
$string['riskbitunmask'] = 'Risks';


$string['savedupgrade'] = 'Saved, with a new version number. Upgrade the site from the upgrade page.';
$string['search_missing_strings'] = 'Select component to look for missing strings';
$string['section_code'] = 'Write and run code';
$string['section_connected'] = 'Tools of Moodle and other plugins';
$string['section_plugin'] = 'Check a plugin';
$string['section_site'] = 'Site tools';
$string['showchanges'] = 'Show changes';
$string['string_files_nothing'] = 'No lang files found for component {$a} or there is no permission to read or write these files';
$string['string_files_success'] = 'Language files successfully sorted:';
$string['strings_added_success'] = '{$a} strings added successfully.';


$string['strings_untranslated'] = 'Not translated yet ({$a})';
$string['strings_unused'] = 'Possibly unused ({$a}), check before deleting';
$string['syntaxerror'] = 'Syntax error, the file cannot be saved: {$a}';
$string['undodelete'] = 'Undo delete';
$string['testcommands'] = 'Commands which run the tests of this plugin';
$string['unknownplugin'] = 'This is not an additional plugin of this site.';
$string['upgradepage'] = 'Upgrade page';
$string['uploadzipfile'] = 'Upload zip file {$a}';
$string['uploadzipfile_help'] = 'The uploaded zip file should be created by the same plugin during the backup process.';


$string['write'] = 'Capability Write';
