<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Zveřejněnou soutěž vidí každý s „access content“, jinak jen správce.
 */
final class CompetitionAccessControlHandler extends EntityAccessControlHandler {

  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($operation === 'view') {
      return AccessResult::allowedIf($entity->isPublished())
        ->andIf(AccessResult::allowedIfHasPermission($account, 'access content'))
        ->addCacheableDependency($entity)
        ->orIf(AccessResult::allowedIfHasPermission($account, 'administer club competitions'));
    }
    return parent::checkAccess($entity, $operation, $account);
  }

}
