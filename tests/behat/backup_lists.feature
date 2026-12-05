@tool @tool_vault
Feature: Lists of the backups and restores
  In order to find my backups and restores
  As an admin
  I need to see them on the history and site restore pages

  Background:
    Given I log in as "admin"

  @javascript
  Scenario: History of the backups, restores and restore pre-checks on this site
    Given the following "tool_vault > operations" exist:
      | type    | status     | description    | backupkey | encrypted | totalsize  | timecreated       | duration |
      | backup  | finished   | Weekly backup  | KEYB1     | 0         | 1572864    | ##4 days ago##    | 125      |
      | dryrun  | failed     | Imported site  | KEYR1     | 1         | 2147483648 | ##3 days ago##    | 20       |
      | dryrun  | finished   | Imported site  | KEYR1     | 1         | 2147483648 | ##2 days ago##    | 42       |
      | restore | finished   | Imported site  | KEYR1     | 1         | 2147483648 | ##1 day ago##     | 3600     |
      | backup  | scheduled  | Next backup    | KEYB2     | 0         |            | ##5 minutes ago## |          |
    When I visit "/admin/tool/vault/index.php?section=logs"
    Then the following should exist in the "reportbuilder-table" table:
      | Type      | Backup        | Size | Passphrase | Duration      | Status      |
      | Backup    | Next backup   |      |            |               | Scheduled   |
      | Restore   | Imported site | 2.0  | Yes        | 1 hour        | Completed   |
      | Pre-check | Imported site | 2.0  | Yes        | 42 secs       | Passed      |
      | Pre-check | Imported site | 2.0  | Yes        | 20 secs       | Failed      |
      | Backup    | Weekly backup | 1.5  |            | 2 mins 5 secs | Completed   |
    And I should not see "Yes" in the "Weekly backup" "table_row"
    And I should see "KEYB2" in the "Next backup" "table_row"
    And "Next backup" "text" should appear before "Weekly backup" "text"
    And I click on "Started on" "link" in the "reportbuilder-table" "table"
    And "Weekly backup" "text" should appear before "Next backup" "text"
    And I click on "Weekly backup" "link" in the "reportbuilder-table" "table"
    And the following should exist in the "Backup details" table:
      | -1-                   | -2-       |
      | Status                | Completed |
      | Total size (archived) | 1.5       |

  @javascript
  Scenario: Remote backups available for restore
    Given the following "tool_vault > remote backups" exist:
      | description   | backupkey | encrypted | totalsize | tags         | timecreated    |
      | Weekly backup | KEYA      | 1         | 1048576   | prod, weekly | ##2 days ago## |
      | Test backup   | KEYB      | 0         | 2097152   |              | ##1 day ago##  |
    And the following config values are set as admin:
      | allowrestore | 1 | tool_vault |
    When I visit "/admin/tool/vault/index.php?section=restore"
    Then the following should exist in the "tool_vault-remotebackups" table:
      | Backup        | Size | Passphrase | Tags        |
      | Weekly backup | 1.0  | Yes        | prod weekly |
      | Test backup   | 2.0  |            |             |
    And I should not see "Yes" in the "Test backup" "table_row"
    And I should see "KEYA" in the "Weekly backup" "table_row"
    And "Test backup" "text" should appear before "Weekly backup" "text"
    And I open the action menu in "Weekly backup" "table_row"
    And I should see "View details" in the "Weekly backup" "table_row"
    And I should see "Run pre-check" in the "Weekly backup" "table_row"
    And I should see "Restore this backup" in the "Weekly backup" "table_row"

  @javascript
  Scenario: Paging of the history
    Given the following "tool_vault > operations" exist:
      | type   | description | timecreated     |
      | backup | Backup 01   | ##11 days ago## |
      | backup | Backup 02   | ##10 days ago## |
      | backup | Backup 03   | ##9 days ago##  |
      | backup | Backup 04   | ##8 days ago##  |
      | backup | Backup 05   | ##7 days ago##  |
      | backup | Backup 06   | ##6 days ago##  |
      | backup | Backup 07   | ##5 days ago##  |
      | backup | Backup 08   | ##4 days ago##  |
      | backup | Backup 09   | ##3 days ago##  |
      | backup | Backup 10   | ##2 days ago##  |
      | backup | Backup 11   | ##1 day ago##   |
    When I visit "/admin/tool/vault/index.php?section=logs"
    Then I should see "Backup 11" in the "reportbuilder-table" "table"
    And I should see "Backup 02" in the "reportbuilder-table" "table"
    And I should not see "Backup 01" in the "reportbuilder-table" "table"
    And I click on "2" "link" in the ".pagination" "css_element"
    And I should see "Backup 01" in the "reportbuilder-table" "table"
    And I should not see "Backup 02" in the "reportbuilder-table" "table"

  @javascript
  Scenario: Paging of the remote backups
    Given the following "tool_vault > remote backups" exist:
      | description | timecreated     |
      | Backup 01   | ##11 days ago## |
      | Backup 02   | ##10 days ago## |
      | Backup 03   | ##9 days ago##  |
      | Backup 04   | ##8 days ago##  |
      | Backup 05   | ##7 days ago##  |
      | Backup 06   | ##6 days ago##  |
      | Backup 07   | ##5 days ago##  |
      | Backup 08   | ##4 days ago##  |
      | Backup 09   | ##3 days ago##  |
      | Backup 10   | ##2 days ago##  |
      | Backup 11   | ##1 day ago##   |
    When I visit "/admin/tool/vault/index.php?section=restore"
    Then I should see "Backup 11" in the "tool_vault-remotebackups" "table"
    And I should see "Backup 02" in the "tool_vault-remotebackups" "table"
    And I should not see "Backup 01" in the "tool_vault-remotebackups" "table"
    And I click on "2" "link" in the ".pagination" "css_element"
    And I should see "Backup 01" in the "tool_vault-remotebackups" "table"
    And I should not see "Backup 02" in the "tool_vault-remotebackups" "table"
