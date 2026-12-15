<?php

declare(strict_types=1);

namespace Drupal\club\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Drupal\Core\Url;

final class RidesEntryController extends ControllerBase {

  public function redirectToRides(): RedirectResponse {
    return new RedirectResponse(Url::fromRoute('view.content_rides.rides')->toString());
  }

  public function access(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIf(
      $account->hasRole('ride_leader')
      && !$account->hasPermission('access content overview')
    )->cachePerPermissions();
  }

}
