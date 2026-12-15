<?php

declare(strict_types=1);

namespace Drupal\club_competition\Entity;

use Drupal\club_competition\Form\CompetitionDeleteForm;
use Drupal\club_competition\Form\CompetitionEntityForm;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Účastník soutěže – libovolný tým, volitelně propojený s týmem klubu.
 */
#[ContentEntityType(
  id: 'club_competition_participant',
  label: new TranslatableMarkup('Účastník soutěže'),
  handlers: [
    'form' => [
      'default' => CompetitionEntityForm::class,
      'delete' => CompetitionDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  base_table: 'club_competition_participant',
  admin_permission: 'administer club competitions',
  entity_keys: ['id' => 'id', 'uuid' => 'uuid', 'label' => 'label'],
  links: [
    'add-form' => '/admin/content/competition/participant/add',
    'edit-form' => '/admin/content/competition/participant/{club_competition_participant}/edit',
    'delete-form' => '/admin/content/competition/participant/{club_competition_participant}/delete',
  ],
)]
class Participant extends ContentEntityBase {

  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['competition'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Soutěž'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'club_competition')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -10]);

    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Název týmu'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0]);

    $fields['team'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Tým klubu'))
      ->setDescription(t('Vyplňte, pokud jde o náš tým – ve výpisu se zvýrazní.'))
      ->setSetting('target_type', 'node')
      ->setSetting('handler_settings', ['target_bundles' => ['team' => 'team']])
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 1]);

    $fields['seed'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Nasazení'))
      ->setDescription(t('1 = nejsilnější. Určuje rozdělení do skupin a volné losy v pavouku.'))
      ->setDefaultValue(0)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 2]);

    return $fields;
  }

}
