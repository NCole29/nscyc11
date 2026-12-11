<?php

namespace Civi\Housekeeping;

/**
 * A single housekeeping policy: one thing that gets purged, on one schedule.
 *
 * getType()/getPolicy()/getRetention() deliberately mirror the fields proposed for a core
 * "HouseKeeping" entity (https://lab.civicrm.org/dev/core/-/issues/5347) so these tasks can become
 * managed entity records without rewriting them.
 */
interface CleanupTaskInterface {

  /**
   * Machine name, used in the tasks parameter and in the result rows.
   */
  public static function getName(): string;

  public static function getTitle(): string;

  /**
   * One or two sentences on what this task removes, shown in the admin screen.
   */
  public static function getDescription(): string;

  /**
   * What is being purged: cache, table, logfile, file.
   */
  public static function getType(): string;

  /**
   * How it is purged: DeleteOld, Truncate, Rotate, Flush.
   */
  public static function getPolicy(): string;

  /**
   * Run by default when no explicit task list is given?
   *
   * The tasks that flush rather than purge are off by default, matching core's Job.cleanup.
   */
  public static function isEnabledByDefault(): bool;

  /**
   * A strtotime interval such as '-3 month', or NULL for tasks with no age component.
   */
  public function getRetention(): ?string;

  /**
   * @param bool $dryRun Report what would be purged without purging it.
   *
   * @return array{count: int, bytes: int, note: string, items: array}
   */
  public function run(bool $dryRun): array;

}
