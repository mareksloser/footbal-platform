<?php

declare(strict_types=1);

namespace Drupal\club_competition\Entity;

use Drupal\club_competition\Form\CompetitionDeleteForm;
use Drupal\club_competition\Form\CompetitionEntityForm;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Fáze soutěže (skupiny, play-off, …) – formát určuje plugin.
 */
#[ContentEntityType(
  id: 'club_competition_stage',
  label: new TranslatableMarkup('Fáze soutěže'),
  handlers: [
    'form' => [
      'default' => CompetitionEntityForm::class,
      'delete' => CompetitionDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  base_table: 'club_competition_stage',
  admin_permission: 'administer club competitions',
  entity_keys: ['id' => 'id', 'uuid' => 'uuid', 'label' => 'label'],
  links: [
    'add-form' => '/admin/content/competition/stage/add',
    'edit-form' => '/admin/content/competition/stage/{club_competition_stage}/edit',
    'delete-form' => '/admin/content/competition/stage/{club_competition_stage}/delete',
  ],
)]
class Stage extends ContentEntityBase {

  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['competition'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Soutěž'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'club_competition')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -10]);

    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Název fáze'))
      ->setDescription(t('Např. Základní skupiny, Play-off.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0]);

    $fields['weight'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Pořadí fáze'))
      ->setDefaultValue(0)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 1]);

    $fields['format'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Formát'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values_function', 'club_competition_format_options')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 2]);

    $fields['source'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Kdo hraje'))
      ->setRequired(TRUE)
      ->setDefaultValue('participants')
      ->setSetting('allowed_values', [
        'participants' => 'Všichni účastníci soutěže (podle nasazení)',
        'previous' => 'Postupující z předchozí fáze',
      ])
      ->setDisplayOptions('form', ['type' => 'options_buttons', 'weight' => 3]);

    $fields['group_count'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Počet skupin'))
      ->setDescription(t('Každý s každým: týmy se rozdělí do skupin podle nasazení.'))
      ->setDefaultValue(1)
      ->setSetting('min', 1)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 4]);

    $fields['legs'] = BaseFieldDefinition::create('list_integer')
      ->setLabel(t('Kola'))
      ->setDefaultValue(1)
      ->setSetting('allowed_values', [1 => 'Jednokolově', 2 => 'Dvoukolově (doma a venku)'])
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 5]);

    $fields['advance'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Postupuje ze skupiny'))
      ->setDescription(t('Kolik týmů z každé skupiny jde do další fáze.'))
      ->setDefaultValue(2)
      ->setSetting('min', 0)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 6]);

    $fields['bracket_size'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Velikost pavouka'))
      ->setDescription(t('Play-off: počet míst (8, 16 …). Chybějící týmy = volný los pro nejvýš nasazené. 0 = podle počtu týmů.'))
      ->setDefaultValue(0)
      ->setSetting('min', 0)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 7]);

    $fields['third_place'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Hrát zápas o 3. místo'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 8]);

    return $fields;
  }

  public function int(string $field): int {
    return (int) $this->get($field)->value;
  }

  public function competitionId(): int {
    return (int) $this->get('competition')->target_id;
  }

  /**
   * Smaže i zápasy fáze.
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities): void {
    parent::postDelete($storage, $entities);
    $matches = \Drupal::entityTypeManager()->getStorage('club_competition_match');
    $ids = $matches->getQuery()->accessCheck(FALSE)->condition('stage', array_keys($entities), 'IN')->execute();
    $matches->delete($matches->loadMultiple($ids));
  }

}
