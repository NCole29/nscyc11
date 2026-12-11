<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Contacts left in the trash, deleted permanently.
 */
class TrashedContacts extends AbstractCleanupTask {

  /**
   * Deleting a contact cascades across dozens of tables, so cap what one run will attempt. A
   * backlog is worked through over successive runs rather than in one that times out.
   */
  private const MAX_PER_RUN = 500;

  public static function getName(): string {
    return 'trashedContacts';
  }

  public static function getTitle(): string {
    return E::ts('Trashed contacts');
  }

  public static function getDescription(): string {
    return E::ts('Contacts that have been in the trash since before the retention, deleted permanently. Off by default: this is real data rather than housekeeping debris, and the deletion cannot be undone. Contacts CiviCRM refuses to delete permanently - those with a live contribution, those a membership type belongs to, and those linked to a site user - are always left alone.');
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
    $where = $this->getWhere();

    $eligible = (int) \CRM_Core_DAO::singleValueQuery(
      "SELECT COUNT(*) FROM civicrm_contact c WHERE {$where}", $params);
    if ($dryRun || !$eligible) {
      return $this->result($eligible, 0, $eligible ? 'Trashed before ' . $cutoff : '');
    }

    $ids = \CRM_Core_DAO::executeQuery(
      "SELECT c.id FROM civicrm_contact c WHERE {$where} ORDER BY c.id LIMIT " . self::MAX_PER_RUN, $params)
      ->fetchMap('id', 'id');

    $deleted = 0;
    $failed = 0;
    foreach ($ids as $id) {
      // FALSE/TRUE/FALSE: not a restore, skip the trash, no permission check - the job has no user.
      if (\CRM_Contact_BAO_Contact::deleteContact((int) $id, FALSE, TRUE, FALSE)) {
        $deleted++;
      }
      else {
        $failed++;
      }
    }

    $note = [];
    if ($failed) {
      // Something outside the three conditions we filter on refused. Naming the count makes a
      // permanently stuck backlog visible rather than looking like an empty run.
      $note[] = $failed . ' could not be deleted';
    }
    if ($eligible > count($ids)) {
      $note[] = ($eligible - count($ids)) . ' more to do on the next run';
    }

    return $this->result($deleted, 0, implode('. ', $note));
  }

  /**
   * Trashed long enough ago, and not one of the contacts core refuses to delete permanently.
   *
   * Those exclusions duplicate the guards in CRM_Contact_BAO_Contact::deleteContact() on purpose:
   * without them the same undeletable contacts would fill every run's batch and the rest of the
   * backlog would never be reached. There is no "trashed on" column, so age comes from
   * modified_date, which trashing updates - a contact edited after being trashed is treated as
   * having been trashed then.
   */
  private function getWhere(): string {
    $clauses = [
      'c.is_deleted = 1',
      'c.modified_date < %1',
      'NOT EXISTS (SELECT 1 FROM civicrm_membership_type mt WHERE mt.member_of_contact_id = c.id)',
      'NOT EXISTS (SELECT 1 FROM civicrm_uf_match uf WHERE uf.contact_id = c.id)',
    ];
    if (!\Civi::settings()->get('allowPermDeleteFinancial')) {
      $clauses[] = 'NOT EXISTS (SELECT 1 FROM civicrm_contribution con WHERE con.contact_id = c.id AND con.is_test = 0)';
    }
    return implode(' AND ', $clauses);
  }

}
