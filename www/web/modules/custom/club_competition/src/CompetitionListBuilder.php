<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Url;

/**
 * Výpis soutěží v administraci.
 */
final class CompetitionListBuilder extends EntityListBuilder {

  public function buildHeader(): array {
    return ['label' => $this->t('Název'), 'status' => $this->t('Stav')] + parent::buildHeader();
  }

  public function buildRow(EntityInterface $entity): array {
    return [
      'label' => $entity->toLink(NULL, 'canonical'),
      'status' => $entity->isPublished() ? $this->t('Aktivní') : $this->t('Koncept'),
    ] + parent::buildRow($entity);
  }

  protected function getDefaultOperations(EntityInterface $entity): array {
    return [
      'manage' => [
        'title' => $this->t('Správa'),
        'weight' => -10,
        'url' => Url::fromRoute('club_competition.manage', ['club_competition' => $entity->id()]),
      ],
      'toggle' => [
        'title' => $entity->isPublished() ? $this->t('Vrátit do konceptu') : $this->t('Aktivovat'),
        'weight' => -5,
        'url' => Url::fromRoute('club_competition.toggle', ['club_competition' => $entity->id()]),
      ],
    ] + parent::getDefaultOperations($entity);
  }

}
