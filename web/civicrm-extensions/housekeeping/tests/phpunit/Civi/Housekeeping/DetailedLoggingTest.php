<?php
declare(strict_types = 1);

namespace Civi\Housekeeping;

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Contact;
use Civi\Api4\HousekeepingTask;
use Civi\Housekeeping\Task\DetailedLogging;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\EntityTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\HookInterface;

/**
 * Tests for DetailedLogging cleanup task.
 *
 * @group headless
 */
class DetailedLoggingTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, HookInterface {

  use EntityTrait;

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function tearDown(): void {
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    \CRM_Core_Session::singleton()->reset();
    \Civi::settings()->set('logging', FALSE);
    (new \CRM_Logging_Schema())->dropAllLogTables();
    if (!empty($this->ids['Contact'])) {
      Contact::delete(FALSE)
        ->addWhere('id', 'IN', array_values($this->ids['Contact']))
        ->execute();
    }
    parent::tearDown();
  }

  /**
   * Each record keeps its newest row from before the cutoff, as the baseline for later changes.
   *
   * @see https://lab.civicrm.org/extensions/housekeeping/-/issues/1
   */
  public function testKeepsNewestRowBeforeCutoff(): void {
    \Civi::settings()->set('logging', FALSE);
    (new \CRM_Logging_Schema())->dropAllLogTables();
    // Logged as 'Initialization' when logging is switched on.
    $before = $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Before'], 'before');
    \Civi::settings()->set('logging', TRUE);
    // Logged as 'Insert'.
    $after = $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'After'], 'after');
    $deleted = $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Deleted'], 'deleted');

    foreach ([$before['id'], $after['id']] as $id) {
      for ($i = 1; $i <= 3; $i++) {
        Contact::update(FALSE)->addWhere('id', '=', $id)->addValue('job_title', "Update {$i}")->execute();
      }
    }
    Contact::delete(FALSE)->addWhere('id', '=', $deleted['id'])->setUseTrash(FALSE)->execute();

    // Spread the rows out in time, all before the cutoff: creation 100 days ago, then a day apart.
    $ids = [1 => [$before['id'], 'Positive'], 2 => [$after['id'], 'Positive'], 3 => [$deleted['id'], 'Positive']];
    \CRM_Core_DAO::executeQuery("UPDATE log_civicrm_contact SET log_date = NOW() - INTERVAL 100 DAY WHERE id IN (%1, %2, %3) AND job_title IS NULL", $ids);
    \CRM_Core_DAO::executeQuery("UPDATE log_civicrm_contact SET log_date = NOW() - INTERVAL 99 DAY WHERE id = %3 AND log_action = 'Delete'", $ids);
    for ($i = 1; $i <= 3; $i++) {
      \CRM_Core_DAO::executeQuery("UPDATE log_civicrm_contact SET log_date = NOW() - INTERVAL (100 - {$i}) DAY WHERE id IN (%1, %2) AND job_title = 'Update {$i}'", $ids);
    }

    // A change inside the retention, from another connection as a real one would be.
    Contact::update(FALSE)->addWhere('id', '=', $after['id'])->addValue('job_title', 'Recent')->execute();
    \CRM_Core_DAO::executeQuery("UPDATE log_civicrm_contact SET log_conn_id = 'recent' WHERE id = %2 AND job_title = 'Recent'", $ids);

    $dryRun = (new DetailedLogging('-1 month'))->run(TRUE);
    $run = (new DetailedLogging('-1 month'))->run(FALSE);
    $this->assertGreaterThan(0, $run['count']);
    $this->assertSame($dryRun['count'], $run['count']);

    $this->assertSame(['Update 3'], $this->getLoggedJobTitles($before['id']));
    $this->assertSame(['Update 3', 'Recent'], $this->getLoggedJobTitles($after['id']));
    $this->assertSame([], $this->getLoggedJobTitles($deleted['id']));

    $logDate = \CRM_Core_DAO::singleValueQuery("SELECT log_date FROM log_civicrm_contact WHERE log_conn_id = 'recent'");
    $diffs = (new \CRM_Logging_Differ('recent', $logDate))->diffsInTable('civicrm_contact', $after['id']);
    $jobTitle = array_values(array_filter($diffs, fn($diff) => $diff['field'] === 'job_title'));
    $this->assertSame([['Update 3', 'Recent']], array_map(fn($diff) => [$diff['from'], $diff['to']], $jobTitle));
  }

  /**
   * @return array<string|null> job_title of each log row for the contact, oldest first.
   */
  private function getLoggedJobTitles(int $id): array {
    $dao = \CRM_Core_DAO::executeQuery(
      'SELECT job_title FROM log_civicrm_contact WHERE id = %1 ORDER BY log_date',
      [1 => [$id, 'Positive']]
    );
    return array_column($dao->fetchAll(), 'job_title');
  }

  /**
   * ARCHIVE tables cannot delete rows, so they are skipped rather than failing the run.
   */
  public function testArchiveTablesAreSkipped(): void {
    $support = \CRM_Core_DAO::singleValueQuery("SELECT SUPPORT FROM information_schema.ENGINES WHERE ENGINE = 'ARCHIVE'");
    if (!in_array($support, ['YES', 'DEFAULT'], TRUE)) {
      $this->markTestSkipped('The ARCHIVE storage engine is not available on this server.');
    }
    \Civi::settings()->set('logging', TRUE);
    $contact = $this->createTestEntity('Contact', [
      'contact_type' => 'Individual',
      'first_name' => 'Archived',
      'last_name' => 'Contact',
    ]);
    // Backdated first: ARCHIVE cannot update rows either.
    \CRM_Core_DAO::executeQuery(
      "UPDATE `log_civicrm_contact` SET log_date = DATE_SUB(NOW(), INTERVAL 2 MONTH) WHERE id = %1",
      [1 => [$contact['id'], 'Positive']]
    );
    \CRM_Core_DAO::executeQuery('ALTER TABLE `log_civicrm_contact` ENGINE=ARCHIVE');

    $this->assertSame(['log_civicrm_contact'], DetailedLogging::getArchiveTables(new \CRM_Logging_Schema()));

    $result = (new DetailedLogging('-1 month'))->run(FALSE);

    $this->assertStringContainsString('Skipped 1 table(s)', $result['note']);
    $this->assertGreaterThanOrEqual(1, (int) \CRM_Core_DAO::singleValueQuery(
      "SELECT COUNT(*) FROM `log_civicrm_contact` WHERE id = %1",
      [1 => [$contact['id'], 'Positive']]
    ));
  }

  /**
   * Extension tables keyed on something other than id are skipped rather than failing the run.
   */
  public function testTablesWithoutIdAreSkipped(): void {
    \Civi::settings()->set('logging', FALSE);
    \CRM_Core_DAO::executeQuery("CREATE TABLE IF NOT EXISTS civicrm_hktest_noid (identifier VARCHAR(255) NOT NULL PRIMARY KEY, suffix VARCHAR(32) NOT NULL DEFAULT '')");
    try {
      \Civi::settings()->set('logging', TRUE);
      \CRM_Core_DAO::executeQuery("INSERT INTO civicrm_hktest_noid (identifier) VALUES ('a')");
      \CRM_Core_DAO::executeQuery('UPDATE log_civicrm_hktest_noid SET log_date = NOW() - INTERVAL 2 MONTH');

      $result = (new DetailedLogging('-1 month'))->run(FALSE);

      $this->assertStringContainsString('Skipped 1 table(s) with no id column', $result['note']);
      $this->assertSame(1, (int) \CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM log_civicrm_hktest_noid'));
    }
    finally {
      \CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS civicrm_hktest_noid');
    }
  }

  /**
   * A log table outlives its table, e.g. when an extension is uninstalled, and a status check lists it.
   */
  public function testOrphanedLogTablesAreReported(): void {
    \Civi::settings()->set('logging', FALSE);
    \CRM_Core_DAO::executeQuery('CREATE TABLE IF NOT EXISTS civicrm_hktest_orphan (id INT UNSIGNED NOT NULL PRIMARY KEY)');
    \Civi::settings()->set('logging', TRUE);
    \CRM_Core_DAO::executeQuery('DROP TABLE civicrm_hktest_orphan');

    $this->assertSame(['log_civicrm_hktest_orphan'], DetailedLogging::getOrphanedTables(new \CRM_Logging_Schema()));

    $messages = [];
    (new \CRM_Housekeeping_Check())->check($messages);
    $orphans = array_values(array_filter($messages, fn($message) => $message->getName() === 'housekeeping_detailed_logging_orphans'));
    $this->assertCount(1, $orphans);
    $this->assertSame(\Psr\Log\LogLevel::INFO, $orphans[0]->getSeverity());
    $this->assertStringContainsString('<li>log_civicrm_hktest_orphan</li>', $orphans[0]->getMessage());
    $this->assertStringContainsString('HousekeepingTask.dropOrphanedLogTables', $orphans[0]->getMessage());
  }

  /**
   * The API drops orphaned log tables, and only those: all of them, or the ones named.
   */
  public function testDropOrphanedLogTables(): void {
    \Civi::settings()->set('logging', FALSE);
    foreach (['a', 'b', 'c'] as $suffix) {
      \CRM_Core_DAO::executeQuery("CREATE TABLE IF NOT EXISTS civicrm_hktest_orphan_{$suffix} (id INT UNSIGNED NOT NULL PRIMARY KEY)");
    }
    \Civi::settings()->set('logging', TRUE);
    foreach (['a', 'b', 'c'] as $suffix) {
      \CRM_Core_DAO::executeQuery("DROP TABLE civicrm_hktest_orphan_{$suffix}");
    }

    try {
      HousekeepingTask::dropOrphanedLogTables(FALSE)
        ->setTables(['log_civicrm_hktest_orphan_a', 'log_civicrm_contact'])
        ->execute();
      $this->fail('The log table of a table that still exists must be refused.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('log_civicrm_contact', $e->getMessage());
    }
    $this->assertCount(3, DetailedLogging::getOrphanedTables(new \CRM_Logging_Schema()), 'A refused call drops nothing.');

    $dropped = HousekeepingTask::dropOrphanedLogTables(FALSE)
      ->setTables(['log_civicrm_hktest_orphan_b'])
      ->execute()
      ->column('table');
    $this->assertSame(['log_civicrm_hktest_orphan_b'], $dropped);
    $this->assertSame(
      ['log_civicrm_hktest_orphan_a', 'log_civicrm_hktest_orphan_c'],
      DetailedLogging::getOrphanedTables(new \CRM_Logging_Schema())
    );

    $dropped = HousekeepingTask::dropOrphanedLogTables(FALSE)->execute()->column('table');
    $this->assertSame(['log_civicrm_hktest_orphan_a', 'log_civicrm_hktest_orphan_c'], $dropped);
    $this->assertSame([], DetailedLogging::getOrphanedTables(new \CRM_Logging_Schema()));
    $this->assertContains('log_civicrm_contact', (new \CRM_Logging_Schema())->getLogTableNames());
  }

  /**
   * Dropping tables takes "administer CiviCRM".
   */
  public function testDropOrphanedLogTablesPermission(): void {
    \Civi::settings()->set('logging', FALSE);
    \CRM_Core_DAO::executeQuery('CREATE TABLE IF NOT EXISTS civicrm_hktest_orphan (id INT UNSIGNED NOT NULL PRIMARY KEY)');
    \Civi::settings()->set('logging', TRUE);
    \CRM_Core_DAO::executeQuery('DROP TABLE civicrm_hktest_orphan');

    $contact = $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Unprivileged']);
    \CRM_Core_Session::singleton()->set('userID', $contact['id']);
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];
    try {
      HousekeepingTask::dropOrphanedLogTables()->execute();
      $this->fail('Dropping log tables without "administer CiviCRM" must be refused.');
    }
    catch (UnauthorizedException $e) {
      $this->assertSame(['log_civicrm_hktest_orphan'], DetailedLogging::getOrphanedTables(new \CRM_Logging_Schema()));
    }

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer CiviCRM'];
    $this->assertSame(['log_civicrm_hktest_orphan'], HousekeepingTask::dropOrphanedLogTables()->execute()->column('table'));
  }

}
