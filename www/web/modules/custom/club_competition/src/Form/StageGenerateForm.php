<?php

declare(strict_types=1);

namespace Drupal\club_competition\Form;

use Drupal\club_competition\Entity\Stage;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Potvrzení „Vygenerovat zápasy“ – přepíše dosavadní zápasy fáze.
 */
final class StageGenerateForm extends ConfirmFormBase {

  private Stage $stage;

  public function getFormId(): string {
    return 'club_competition_stage_generate';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?Stage $club_competition_stage = NULL): array {
    $this->stage = $club_competition_stage;
    return parent::buildForm($form, $form_state);
  }

  public function getQuestion(): TranslatableMarkup {
    return $this->t('Vygenerovat zápasy fáze %stage?', ['%stage' => $this->stage->label()]);
  }

  public function getDescription(): TranslatableMarkup {
    return $this->t('Dosavadní zápasy této fáze včetně výsledků se smažou a vytvoří se nové podle nastavení.');
  }

  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Vygenerovat');
  }

  public function getCancelUrl(): Url {
    return club_competition_manage_url($this->stage);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    try {
      $count = \Drupal::service('club_competition.generator')->generate($this->stage);
      $this->messenger()->addStatus($this->t('Vytvořeno zápasů: @count.', ['@count' => $count]));
    }
    catch (\InvalidArgumentException $e) {
      $this->messenger()->addError($e->getMessage());
    }
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
