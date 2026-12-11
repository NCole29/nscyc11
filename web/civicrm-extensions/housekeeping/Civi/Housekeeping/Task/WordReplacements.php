<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the wordRplc option of core's Job.cleanup, which defaults to off there too.
 */
class WordReplacements extends AbstractCleanupTask {

  public static function getName(): string {
    return 'wordReplacements';
  }

  public static function getTitle(): string {
    return E::ts('Word replacement cache');
  }

  public static function getDescription(): string {
    return E::ts("Rebuilds the word replacement cache. Ports the wordRplc option of core's Job.cleanup, which is off there too.");
  }

  public static function getType(): string {
    return 'cache';
  }

  public static function getPolicy(): string {
    return 'Flush';
  }

  public static function isEnabledByDefault(): bool {
    return FALSE;
  }

  public function run(bool $dryRun): array {
    if ($dryRun) {
      return $this->result(0, 0, 'Would run CRM_Core_BAO_WordReplacement::rebuild()');
    }
    \CRM_Core_BAO_WordReplacement::rebuild();
    return $this->result();
  }

}
