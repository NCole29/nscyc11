<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Old rows from the Detailed Logging (log_civicrm_*) tables.
 */
class DetailedLogging extends AbstractCleanupTask {

  private const BATCH_SIZE = 5000;

  private const MAX_BATCHES = 1000;

  public static function getName(): string {
    return 'detailedLogging';
  }

  public static function getTitle(): string {
    return E::ts('Detailed logging history');
  }

  public static function getDescription(): string {
    return E::ts("Rows older than the retention from the log_civicrm_* tables written when Detailed Logging is enabled. Every change to every record is kept there forever. Each record's last row from before the retention is kept, so the change log can still show what later changes changed. Off by default: on some sites that permanent audit trail is the whole reason logging is switched on, and there may be a legal requirement to keep it.");
  }

  public static function getType(): string {
    return 'table';
  }

  public static function getPolicy(): string {
    return 'DeleteOld';
  }

  public static function getDefaultRetention(): ?string {
    return '-1 year';
  }

  public static function isEnabledByDefault(): bool {
    return FALSE;
  }

  public function run(bool $dryRun): array {
    if ($this->isDisabled()) {
      return $this->result(0, 0, 'Disabled');
    }
    $schema = new \CRM_Logging_Schema();
    if (!$schema->isEnabled()) {
      return $this->result(0, 0, 'Detailed logging is not enabled');
    }

    $cutoff = date('Y-m-d H:i:s', $this->getCutoffTimestamp());
    $params = [1 => [$cutoff, 'String']];
    $database = self::getLoggingDatabase();
    $archive = self::getArchiveTables($schema);
    $noId = self::getTablesWithoutId($schema);
    $count = 0;

    $purge = \CRM_Utils_SQL_TempTable::build()
      ->setCategory('hklog')
      ->createWithColumns('id INT UNSIGNED NOT NULL PRIMARY KEY, keep_date TIMESTAMP NULL DEFAULT NULL, deleted_date TIMESTAMP NULL DEFAULT NULL');
    try {
      foreach (array_diff($schema->getLogTableNames(), $archive, $noId) as $table) {
        $qualified = '`' . $database . '`.`' . $table . '`';
        $this->fillPurgeTable($purge->getName(), $qualified, $params);
        $where = "log_date < %1 AND EXISTS (
          SELECT 1 FROM {$purge->getName()} p
          WHERE p.id = {$qualified}.id AND ({$qualified}.log_date < p.keep_date OR p.deleted_date = p.keep_date))";
        if ($dryRun) {
          $count += (int) \CRM_Core_DAO::singleValueQuery("SELECT COUNT(*) FROM {$qualified} WHERE {$where}", $params);
          continue;
        }
        $batches = 0;
        do {
          $dao = \CRM_Core_DAO::executeQuery("DELETE FROM {$qualified} WHERE {$where} LIMIT " . self::BATCH_SIZE, $params);
          $affected = $dao->affectedRows();
          $count += $affected;
          $batches++;
        } while ($affected >= self::BATCH_SIZE && $batches < self::MAX_BATCHES);
      }
    }
    finally {
      $purge->drop();
    }

    $notes = [];
    if ($archive) {
      $notes[] = E::ts('Skipped %1 table(s) using ARCHIVE storage engine (DELETE not supported; convert to InnoDB)', [1 => count($archive)]);
    }
    if ($noId) {
      $notes[] = E::ts('Skipped %1 table(s) with no id column: %2', [1 => count($noId), 2 => implode(', ', $noId)]);
    }
    return $this->result($count, 0, implode('. ', $notes));
  }

  /**
   * Fill the purge table with the records in a log table that have rows to purge.
   *
   * Each record keeps its newest row from before the cutoff, whatever its log_action:
   * CRM_Logging_Differ diffs a change against the newest earlier row for that id, so that row is
   * the baseline for any later change. Rows tied on log_date are all kept, as there is no telling
   * which one the Differ would read. A record whose newest row is its Delete no longer exists, so
   * none of its old rows are kept.
   */
  private function fillPurgeTable(string $purge, string $qualified, array $params): void {
    // DELETE, not TRUNCATE: TRUNCATE is DDL and may commit an open transaction.
    \CRM_Core_DAO::executeQuery("DELETE FROM {$purge}");
    // Cast, as MySQL 8 in strict mode fails MAX() over a TIMESTAMP-or-NULL with "Incorrect datetime value".
    $deletedDate = "MAX(IF(log_action = 'Delete', CAST(log_date AS DATETIME), NULL))";
    \CRM_Core_DAO::executeQuery(
      "INSERT INTO {$purge} (id, keep_date, deleted_date)
       SELECT id, MAX(log_date), {$deletedDate}
       FROM {$qualified}
       WHERE log_date < %1 AND id IS NOT NULL
       GROUP BY id
       HAVING COUNT(*) > 1 OR {$deletedDate} = MAX(log_date)",
      $params
    );
  }

  /**
   * Log tables using the ARCHIVE engine, which cannot delete rows.
   *
   * One query for every table rather than CRM_Logging_Schema::getEngineForLogTable() per table,
   * which would be a query per log table on every status check.
   *
   * @return string[]
   */
  public static function getArchiveTables(\CRM_Logging_Schema $schema): array {
    $engines = \CRM_Core_DAO::executeQuery(
      "SELECT TABLE_NAME, UPPER(ENGINE) AS engine
       FROM INFORMATION_SCHEMA.TABLES
       WHERE TABLE_SCHEMA = %1 AND TABLE_NAME LIKE 'log_%'",
      [1 => [self::getLoggingDatabase(), 'String']]
    )->fetchMap('TABLE_NAME', 'engine');
    return array_values(array_filter($schema->getLogTableNames(), fn($table) => ($engines[$table] ?? NULL) === 'ARCHIVE'));
  }

  /**
   * Log tables whose table no longer exists, e.g. after its extension was uninstalled or its custom
   * group deleted: core never drops a log table, and still lists it as one.
   *
   * @return string[]
   */
  public static function getOrphanedTables(\CRM_Logging_Schema $schema): array {
    $tables = \CRM_Core_DAO::executeQuery(
      'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %1',
      [1 => [\CRM_Core_DAO::getDatabaseName(), 'String']]
    )->fetchAll();
    $existing = array_flip(array_column($tables, 'TABLE_NAME'));
    $orphans = array_filter($schema->getLogTableNames(), fn($log) => !isset($existing[substr($log, 4)]));
    // INFORMATION_SCHEMA returns them in no particular order.
    sort($orphans);
    return $orphans;
  }

  /**
   * Drop orphaned log tables: all of them, or only the ones named.
   *
   * A name is only ever matched against the current list of orphans, so this cannot drop the log
   * table of a table that still exists, or any other table.
   *
   * @param string[] $only
   * @return string[] The tables dropped.
   * @throws \CRM_Core_Exception
   */
  public static function dropOrphanedTables(array $only = []): array {
    $orphans = self::getOrphanedTables(new \CRM_Logging_Schema());
    $notOrphans = array_diff($only, $orphans);
    if ($notOrphans) {
      throw new \CRM_Core_Exception('Not an orphaned Detailed Logging table: ' . implode(', ', $notOrphans));
    }
    $database = self::getLoggingDatabase();
    $dropped = $only ? array_values(array_intersect($orphans, $only)) : $orphans;
    foreach ($dropped as $table) {
      \CRM_Core_DAO::executeQuery('DROP TABLE `' . $database . '`.`' . $table . '`');
    }
    return $dropped;
  }

  /**
   * Log tables with no id column, e.g. an extension table keyed on a string.
   *
   * The purge keeps a baseline row per id, and CRM_Logging_Differ keys on id too, so there is no
   * safe way to tell which of their rows to keep.
   *
   * @return string[]
   */
  private static function getTablesWithoutId(\CRM_Logging_Schema $schema): array {
    $withId = \CRM_Core_DAO::executeQuery(
      "SELECT TABLE_NAME
       FROM INFORMATION_SCHEMA.COLUMNS
       WHERE TABLE_SCHEMA = %1 AND TABLE_NAME LIKE 'log_%' AND COLUMN_NAME = 'id'",
      [1 => [self::getLoggingDatabase(), 'String']]
    )->fetchAll();
    return array_values(array_diff($schema->getLogTableNames(), array_column($withId, 'TABLE_NAME')));
  }

  /**
   * Log tables can live in their own database, so they have to be addressed by name.
   */
  private static function getLoggingDatabase(): string {
    $dsn = defined('CIVICRM_LOGGING_DSN') ? CIVICRM_LOGGING_DSN : CIVICRM_DSN;
    return \DB::parseDSN($dsn)['database'];
  }

}
