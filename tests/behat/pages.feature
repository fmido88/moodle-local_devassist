@local @local_devassist
Feature: Developer assistant pages
  In order to use the developer tools
  As an administrator
  I need every page to open and to refuse unsafe input

  Background:
    Given the following config values are set as admin:
      | devtoolsenabled | 1 | local_devassist |
      | local_devassist_allowcodetools | 1 |      |
    And I log in as "admin"

  Scenario: Developer pages are closed when the tools are disabled
    Given the following config values are set as admin:
      | devtoolsenabled | 0 | local_devassist |
    When I visit "/local/devassist/cap_edit.php"
    Then I should see "Access to this page is denied"

  Scenario: Code tools are locked unless config.php allows them
    Given the following config values are set as admin:
      | local_devassist_allowcodetools | 0 |      |
    When I visit "/local/devassist/testcode.php"
    Then I should see "add $CFG->local_devassist_allowcodetools = true; to config.php"

  Scenario: The backup page warns about maintenance mode
    When I visit "/local/devassist/backup.php"
    Then I should see "Archive format"
    And I should see "the site will enter the maintenance mode"

  Scenario: The backup list says the copies are temporary
    When I visit "/local/devassist/backuplist.php"
    Then I should see "Moodle deletes them after some days"
    And I should see "No backed up files found"

  Scenario: Restore without files is refused
    When I visit "/local/devassist/restore.php"
    And I set the field "confirm" to "1"
    And I press "Restore"
    Then I should see "Required"

  Scenario: Check this plugin before a release
    When I visit "/local/devassist/release_check.php"
    And I set the field "type" to "local"
    And I set the field "local" to "devassist"
    And I press "Submit"
    Then "//h3[normalize-space(.)='local_devassist']" "xpath_element" should exist

  Scenario: One page holds the developer tools and one the backup tools
    When I visit "/local/devassist/developing.php"
    Then I should see "Write and run code"
    And I should see "Tools of Moodle and other plugins"
    When I visit "/local/devassist/backuptools.php"
    Then I should see "Restore"

  Scenario: See one plugin at a glance
    When I visit "/local/devassist/plugin.php?component=local_devassist"
    Then I should see "English strings"
    And I should see "Download a release ZIP"

  Scenario: Open the missing strings report
    When I visit "/local/devassist/missing_strings.php?fullcomponent=local_devassist&lang=en"
    Then I should see "Search for missing language string"

  # The pages are only opened. Never submit the multi-site page here, it rewrites config.php.
  Scenario Outline: Open the other developer pages
    When I visit "/local/devassist/<page>.php"
    Then I should see "<text>"

    Examples:
      | page                  | text                  |
      | lang_sorter           | Language strings sorter           |
      | resetcourses          | Reset courses                 |
      | multisite             | Multi-site config manager                 |
      | testcode              | Evaluate a php code                  |
      | editpluginserverfiles | Edit plugin php files                 |

  # Nothing is saved, so no file of the plugin changes.
  @javascript
  Scenario: Add and delete a capability without reloading
    When I visit "/local/devassist/cap_edit.php?component=local_devassist"
    And I press "Yes, I'm a developer and I know what I'm doing."
    And I press "Add more"
    Then "[data-region='capability']" "css_element" should exist
    When I click on "[data-action='delete']" "css_element"
    Then I should see "Undo delete"
