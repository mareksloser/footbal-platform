<?php

declare(strict_types=1);

namespace Drupal\club_competition\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Formulář všech entit soutěže – po uložení zpět na správu soutěže.
 */
class CompetitionEntityForm extends ContentEntityForm {

  public function form(array $form, FormStateInterface $form_state): array {
    // „Přidat účastníka/fázi“ ze správy soutěže předá ?competition=ID.
    $competition = $this->getRequest()->query->get('competition');
    if ($this->entity->isNew() && $this->entity->hasField('competition') && is_numeric($competition)) {
      $this->entity->set('competition', (int) $competition);
    }
    return parent::form($form, $form_state);
  }

  public function save(array $form, FormStateInterface $form_state): int {
    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Uloženo: %label.', ['%label' => $this->entity->label()]));
    $form_state->setRedirectUrl(club_competition_manage_url($this->entity));
    return $status;
  }

}
