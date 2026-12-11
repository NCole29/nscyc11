<?php

namespace Civi\Housekeeping;

/**
 * Base for tasks that delete rows older than the retention from one table.
 *
 * Deletes in batches: these tables get very large on neglected sites, and a single unbounded DELETE
 * can hold locks for long enough to take the site down.
 */
abstract class AbstractSqlDeleteTask extends AbstractCleanupTask {

  private const BATCH_SIZE = 5000;

  /**
   * Guards against looping forever if rows are being written as fast as we delete them.
   */
  private const MAX_BATCHES = 1000;

  abstract protected function getTable(): string;

  /**
   * The column holding the row's age.
   */
  abstract protected function getDateColumn(): string;

  /**
   * Extra SQL ANDed onto the age condition, eg. " AND queue_name IS NULL".
   */
  protected function getExtraWhere(): string {
    return '';
  }

  public static function getType(): string {
    return 'table';
  }

  public static function getPolicy(): string {
    return 'DeleteOld';
  }

  public function run(bool $dryRun): array {
    if ($this->isDisabled()) {
      return $this->result(0, 0, 'Disabled');
    }
    $table = $this->getTable();
    if (!\CRM_Core_DAO::checkTableExists($table)) {
      return $this->result(0, 0, 'Table ' . $table . ' not found');
    }

    $cutoff = date('Y-m-d H:i:s', $this->getCutoffTimestamp());
    $where = '`' . $this->getDateColumn() . '` < %1' . $this->getExtraWhere();
    $params = [1 => [$cutoff, 'String']];

    $count = $this->countMatching($table, $where, $params);
    if ($dryRun || !$count) {
      return $this->result($count);
    }

    $deleted = 0;
    $batches = 0;
    do {
      $dao = \CRM_Core_DAO::executeQuery("DELETE FROM `{$table}` WHERE {$where} LIMIT " . self::BATCH_SIZE, $params);
      $affected = $dao->affectedRows();
      $deleted += $affected;
      $batches++;
    } while ($affected >= self::BATCH_SIZE && $batches < self::MAX_BATCHES);

    $note = ($batches >= self::MAX_BATCHES && $affected >= self::BATCH_SIZE) ? 'Stopped after ' . self::MAX_BATCHES . ' batches; run again' : '';
    return $this->result($deleted, 0, $note);
  }

  private function countMatching(string $table, string $where, array $params): int {
    return (int) \CRM_Core_DAO::singleValueQuery("SELECT COUNT(*) FROM `{$table}` WHERE {$where}", $params);
  }

}
