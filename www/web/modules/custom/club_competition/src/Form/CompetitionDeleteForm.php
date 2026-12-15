<?php

declare(strict_types=1);

namespace Drupal\club_competition\Form;

use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Url;

/**
 * Smazání – zpět na správu soutěže (u soutěže samotné na jejich výpis).
 */
class CompetitionDeleteForm extends ContentEntityDeleteForm {

  protected function getRedirectUrl(): Url {
    return $this->entity->getEntityTypeId() === 'club_competition'
      ? Url::fromRoute('entity.club_competition.collection')
      : club_competition_manage_url($this->entity);
  }

  public function getCancelUrl(): Url {
    return club_competition_manage_url($this->entity);
  }

}
