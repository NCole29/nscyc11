<?php

namespace Civi\Api4\Action\MailingArchiveUtilities;
use CRM_Archivemailing_ExtensionUtil as E;

/**
 * RecordEmailEngagement updats the last opened and last click custom fields for
 * each contact. 
 *
 * @method int getMaxContacts
 * @method $this setMaxContacts(int $maxContacts)
 * @method int getMaxSeconds
 * @method $this setMaxSeconds(int $maxSeconds)
 *
 */
class RecordEmailEngagement extends \Civi\Api4\Generic\AbstractAction {
  
  /*
   * Max Seconds
   *
   * The maximum number of seconds per run. When this limit
   * is hit, the job stops (and will resume on the next cron
   * job or the next time it is called manually).
   *
   * @var int
   */
  protected $maxSeconds = 5000;

  /*
   * Max Contacts
   *
   * The maximum number of contacts to update per run. When this
   * limit is hit, the job stops (and will resume on the next cron
   * job or the next time it is called manually).
   *
   * @var int
   */
  protected $maxContacts = 1800;


  /*
   * Contact Id
   *
   * Only calculate for the given contact id.
   *
   * $var int
   */
  protected $contactId = NULL;

  /*
   * Track the number of records we have updated on each
   * run and return to the user.
   */
  private $lastOpenedCount = 0;
  private $lastClickedCount = 0;

  public function _run(\Civi\Api4\Generic\Result $result) {
    if ($this->getContactId()) {
      $this->runForContact();
    }
    else {
      $this->runLastOpenedQueue();
      $this->runLastClickedQueue();
    }

    $result[] = [
      'last_opened_count' => $this->lastOpenedCount,
      'last_clicked_count' => $this->lastClickedCount,
    ];
  }

  /**
   *
   * Get Custom Table Info
   *
   * Record the table and column names of our custom fields that track the last
   * open and click dates for a given contact.
   *
   * With the table/column names we can run a raw sql upsert query to update
   * them, which is faster then using the API.
   *
   */
  static function getCustomTableInfo() {
    $customTableInfo = \Civi::cache()->get('ArchiveMailingCustomTableInfo');
    if (!$customTableInfo) {
      $tableName = \Civi\Api4\CustomGroup::get()
	->addSelect('table_name')
	->addWhere('name', '=', 'archivemailing_engagement_history')
	->execute()->first()['table_name'];
      $openColumnName = \Civi\Api4\CustomField::get()
	->addSelect('column_name')
	->addWhere('name', '=', 'archivemailing_date_of_last_open')
	->execute()->first()['column_name'];
      $clickColumnName = \Civi\Api4\CustomField::get()
	->addSelect('column_name')
	->addWhere('name', '=', 'archivemailing_date_of_last_click')
	->execute()->first()['column_name'];
      $customTableInfo = [
	'archivemailing_engagement_history.archivemailing_date_of_last_open' => [
	  'table' => $tableName,
	  'column' => $openColumnName
	],
	'archivemailing_engagement_history.archivemailing_date_of_last_click' => [
	  'table' => $tableName,
	  'column' => $clickColumnName
	],
      ];
      \Civi::cache()->set('ArchiveMailingCustomTableInfo', $customTableInfo);
    }
    return $customTableInfo;
  }

  /**
   * Run for one given contact.
   */
  private function runForContact() {
    $sql = "SELECT 
        MAX(time_stamp) AS max_time_stamp
      FROM 
        civicrm_mailing_event_opened jt JOIN 
        civicrm_mailing_event_queue eq ON jt.event_queue_id = eq.id 
      WHERE eq.contact_id = %0
      GROUP BY contact_id
      ORDER BY jt.id ASC";
    $params = [ 0 => [ $this->getContactId(), 'Integer' ] ];
    $dao = \CRM_Core_DAO::executeQuery($sql, $params);
    $dao->fetch();
    $openTimeStamp = $dao->max_time_stamp ?? NULL;
    if ($openTimeStamp) {
      $field = 'archivemailing_engagement_history.archivemailing_date_of_last_open';
      \Civi\Api4\Action\MailingArchiveUtilities\RecordEmailEngagement::updateContact($this->contactId, $openTimeStamp, $field); 
      $this->lastOpenedCount++;
    }

    $sql = "SELECT 
        MAX(time_stamp) AS max_time_stamp
      FROM 
        civicrm_mailing_event_trackable_url_open jt JOIN 
        civicrm_mailing_event_queue eq ON jt.event_queue_id = eq.id 
      WHERE eq.contact_id = %0
      GROUP BY contact_id
      ORDER BY jt.id ASC";
    $params = [ 0 => [ $this->getContactId(), 'Integer' ] ];
    $dao = \CRM_Core_DAO::executeQuery($sql, $params);
    $dao->fetch();
    $clickTimeStamp = $dao->max_time_stamp ?? NULL;
    if ($clickTimeStamp) {
      $field = 'archivemailing_engagement_history.archivemailing_date_of_last_click';
      \Civi\Api4\Action\MailingArchiveUtilities\RecordEmailEngagement::updateContact($this->contactId, $clickTimeStamp, $field); 
      $this->lastClickedCount++;
    }
  }

  /**
   *
   * Update the last opened dates for every contact.
   *
   */
  private function runLastOpenedQueue() {
    $name = 'archivemailing-update-last-opened';
    $field = "archivemailing_engagement_history.archivemailing_date_of_last_open";
    $joinTable = "civicrm_mailing_event_opened";
    $this->lastOpenedCount = $this->runQueue($name, $joinTable, $field);
  }

  /**
   *
   * Update the last clicked dates for every contact.
   *
   */
  private function runLastClickedQueue() {
    $name = 'archivemailing-update-last-clicked';
    $joinTable = "civicrm_mailing_event_trackable_url_open";
    $field = "archivemailing_engagement_history.archivemailing_date_of_last_click";
    $this->lastClickedCount = $this->runQueue($name, $joinTable, $field);
  }

  private function runQueue($name, $joinTable, $field) {
    $queue = \CRM_Queue_Service::singleton()->create([
      'type' => 'Sql',
      'name' => $name,
      'reset' => FALSE,
    ]);

    // We may be building a new queue or picking up an existing queue that
    // did not complete all it's items. 
    $count = $queue->numberOfItems();
    if ($count == 0) {
      // No items left, so build a new queue.
      if ($field == "archivemailing_engagement_history.archivemailing_date_of_last_open") {
        $lastIdSetting = 'archivemailing_last_opened_id';
      }
      else {
        $lastIdSetting = 'archivemailing_last_clicked_id';
      }

      // Get the last event id for this queue that we calculated so we don't
      // re-calculate events that have already been recorded. 
      $lastId = intval(\Civi::settings()->get($lastIdSetting));

      \Civi::log()->debug("Populating queue $name atfer id $lastId");
      $sql = "SELECT 
          jt.id,
          eq.contact_id AS contact_id, 
          MAX(time_stamp) AS max_time_stamp
        FROM 
          $joinTable jt JOIN 
          civicrm_mailing_event_queue eq ON jt.event_queue_id = eq.id 
        WHERE jt.id > %0
        GROUP BY contact_id
        ORDER BY jt.id ASC";
      $params = [ 0 => [ $lastId, 'Integer' ] ];
      $dao = \CRM_Core_DAO::executeQuery($sql, $params);
      \Civi::log()->debug("Populating $name queue with tasks...");
      // Reset the lastId in prep for next run.
      $lastId = NULL;
      while ($dao->fetch()) {
        $queue->createItem(new \CRM_Queue_Task(
          ['Civi\Api4\Action\MailingArchiveUtilities\RecordEmailEngagement', 'updateContactViaQueue'],
          [$dao->contact_id, $dao->max_time_stamp, $field],
          "$name for Contact ID:  " . $dao->contact_id
        ));
        $lastId = $dao->id;
      }
      // If we populated the queue, then record the last id we got so that on our
      // next run we don't repeat oursevles. 
      if ($lastId) {
        \Civi::settings()->set($lastIdSetting, $lastId);
        \Civi::log()->debug("Done populating {$name} queue last id: {$lastId}.");
      }
    }
    else {
      \Civi::log()->debug("$name already populated.");
    }

    $runner = new \CRM_Queue_Runner([
      'title' => $name,
      'queue' => $queue,
    ]);

    $maxRunTime = time() + $this->maxSeconds; 
    $count = 0;
    // Now that the queue is populated, let's run through it respecting our
    // max contacts and time out settings.
    while(TRUE) { 
      $result = $runner->runNext();
      if ($result['is_error'] == 1) {
        \Civi::log()->debug($result['exception']->getMessage());
        break;
      }
      $count++;
      if (!$result['is_continue']) {
        \Civi::log()->debug("$name finished.");
        break;
      }
      if ($count == $this->maxContacts) {
        \Civi::log()->debug("$name exceeded max run count.");
        break;
      }
      if (time() > $maxRunTime) {
        \Civi::log()->debug("$name exceeded max run time.");
        break;
      }
    }
    return $count;
  }

  public static function updateContactViaQueue(\CRM_Queue_TaskContext $ctx, $contactId, $timeStamp, $field) {
    return \Civi\Api4\Action\MailingArchiveUtilities\RecordEmailEngagement::updateContact($contactId, $timeStamp, $field);
  } 

  public static function updateContact($contactId, $timeStamp, $field) {
    // Doing an upsert is about 7 times faster then using the API.
    $customTableInfo = self::getCustomTableInfo();
    $tableName = $customTableInfo[$field]['table'] ?? NULL;
    $columnName = $customTableInfo[$field]['column'] ?? NULL;

    $sql = "INSERT INTO $tableName (entity_id, $columnName) 
      VALUES(%0, %1)
      ON DUPLICATE KEY UPDATE
      $columnName = %1 
    ";
    $timeStamp = preg_replace('/[^0-9]/', '', $timeStamp);
    $params = [
      0 => [ $contactId, "Integer" ],
      1 => [ $timeStamp, "Timestamp" ],
    ];
    \CRM_Core_DAO::executeQuery($sql, $params);
    return TRUE;
  } 

}






?>
