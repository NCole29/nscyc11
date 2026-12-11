<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Per-recipient mailing event rows for mailings that finished long ago.
 *
 * civicrm_mailing_recipients is deliberately left alone despite growing the same way. It is what
 * "include/exclude recipients of prior mailings" reads (CRM_Mailing_BAO_Mailing::getRecipients()),
 * so purging it would silently change who a future mailing goes to.
 */
class MailingEvents extends AbstractCleanupTask {

  private const BATCH_SIZE = 5000;

  private const MAX_BATCHES = 1000;

  /**
   * Tables keyed by event_queue_id, deleted before the queue rows they point at.
   *
   * All six cascade from civicrm_mailing_event_queue, so clearing them first is not required for
   * correctness - it keeps each statement's work bounded, which a cascade from a 5000-row batch
   * would not be.
   *
   * civicrm_mailing_event_subscribe and _confirm are deliberately absent: they record opt-in rather
   * than the delivery of one mailing, and are worth keeping. Neither cascades from the queue.
   */
  private const CHILD_TABLES = [
    'civicrm_mailing_event_bounce',
    'civicrm_mailing_event_delivered',
    'civicrm_mailing_event_opened',
    'civicrm_mailing_event_reply',
    'civicrm_mailing_event_trackable_url_open',
    'civicrm_mailing_event_unsubscribe',
  ];

  public static function getName(): string {
    return 'mailingEvents';
  }

  public static function getTitle(): string {
    return E::ts('Mailing event history');
  }

  public static function getDescription(): string {
    return E::ts('Per-recipient delivery, open, click, bounce and unsubscribe rows for mailings that finished before the retention. Usually the largest tables on a site that mails. Off by default: this permanently destroys the statistics and reports for those mailings.');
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
    $cutoff = date('Y-m-d H:i:s', $this->getCutoffTimestamp());
    $params = [1 => [$cutoff, 'String']];

    // A mailing's recipients are reachable only through its jobs, so age comes from the job.
    $queueFilter = 'q.job_id IN (SELECT id FROM civicrm_mailing_job WHERE end_date IS NOT NULL AND end_date < %1)';
    $count = (int) \CRM_Core_DAO::singleValueQuery(
      "SELECT COUNT(*) FROM civicrm_mailing_event_queue q WHERE {$queueFilter}", $params);
    if ($dryRun || !$count) {
      return $this->result($count, 0, $count ? 'Recipients across mailings older than ' . $cutoff : '');
    }

    foreach (self::CHILD_TABLES as $table) {
      if (!\CRM_Core_DAO::checkTableExists($table)) {
        continue;
      }
      $childFilter = "event_queue_id IN (SELECT q.id FROM civicrm_mailing_event_queue q WHERE {$queueFilter})";
      $this->deleteInBatches($table, $childFilter, $params);
    }
    $this->deleteInBatches('civicrm_mailing_event_queue', str_replace('q.', '', $queueFilter), $params);

    return $this->result($count);
  }

  private function deleteInBatches(string $table, string $where, array $params): void {
    $batches = 0;
    do {
      $dao = \CRM_Core_DAO::executeQuery("DELETE FROM `{$table}` WHERE {$where} LIMIT " . self::BATCH_SIZE, $params);
      $affected = $dao->affectedRows();
      $batches++;
    } while ($affected >= self::BATCH_SIZE && $batches < self::MAX_BATCHES);
  }

}
