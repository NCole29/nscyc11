<?php

namespace Civi\Housekeeping;

abstract class AbstractCleanupTask implements CleanupTaskInterface {

  /**
   * A strtotime interval, eg. '-3 month'.
   *
   * @var string|null
   */
  protected ?string $retention = NULL;

  public function __construct(?string $retention = NULL) {
    $this->retention = $retention ?? static::getDefaultRetention();
  }

  public static function getDefaultRetention(): ?string {
    return NULL;
  }

  public static function isEnabledByDefault(): bool {
    return TRUE;
  }

  public function getRetention(): ?string {
    return $this->retention;
  }

  /**
   * Resolve the retention interval to a timestamp.
   *
   * A retention that resolves to the future would purge everything, so treat it as a
   * configuration error rather than doing what it says.
   *
   * @throws \CRM_Core_Exception
   */
  protected function getCutoffTimestamp(): int {
    $cutoff = strtotime((string) $this->retention);
    if ($cutoff === FALSE || $cutoff >= \CRM_Utils_Time::time()) {
      throw new \CRM_Core_Exception('Invalid retention "' . $this->retention . '" for cleanup task ' . static::getName() . '. It must be a strtotime interval in the past, eg. "-3 month".');
    }
    return $cutoff;
  }

  /**
   * A retention of '' or '0' switches the task off. NULL means the task has no age component.
   */
  protected function isDisabled(): bool {
    return in_array($this->retention, ['', '0'], TRUE);
  }

  /**
   * @return array{count: int, bytes: int, note: string, items: array}
   */
  protected function result(int $count = 0, int $bytes = 0, string $note = '', array $items = []): array {
    return [
      'count' => $count,
      'bytes' => $bytes,
      'note' => $note,
      'items' => $items,
    ];
  }

}
