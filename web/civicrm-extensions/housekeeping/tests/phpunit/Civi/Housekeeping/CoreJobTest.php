<?php
declare(strict_types = 1);

namespace Civi\Housekeeping;

use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;

/**
 * Tests the takeover from core's "Clean-up Temporary Data and Files" job.
 *
 * @group headless
 */
class CoreJobTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function testInstallDisablesCoreJob(): void {
    $this->assertTrue(CoreJob::isOurJobActive());
    $this->assertSame([], CoreJob::get());
    // Recorded, so that disabling the extension puts the core job back.
    $this->assertNotEmpty(\Civi::settings()->get('housekeeping_core_job'));
  }

}
