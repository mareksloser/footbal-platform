<?php

declare(strict_types=1);

namespace Drupal\club_competition\Entity;

use Drupal\club_competition\CompetitionAccessControlHandler;
use Drupal\club_competition\CompetitionListBuilder;
use Drupal\club_competition\Form\CompetitionEntityForm;
use Drupal\club_competition\Form\CompetitionDeleteForm;
use Drupal\club_competition\Standings;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\views\EntityViewsData;

/**
 * Soutěž / turnaj – obal pro fáze, účastníky a pravidla bodování.
 */
#[ContentEntityType(
  id: 'club_competition',
  label: new TranslatableMarkup('Soutěž'),
  label_collection: new TranslatableMarkup('Soutěže'),
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'views_data' => EntityViewsData::class,
    'list_builder' => CompetitionListBuilder::class,
    'access' => CompetitionAccessControlHandler::class,
    'form' => [
      'default' => CompetitionEntityForm::class,
      'delete' => CompetitionDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  base_table: 'club_competition',
  admin_permission: 'administer club competitions',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'label',
    'published' => 'status',
  ],
  links: [
    'canonical' => '/turnaje/{club_competition}',
    'add-form' => '/admin/content/competition/add',
    'edit-form' => '/admin/content/competition/{club_competition}/edit',
    'delete-form' => '/admin/content/competition/{club_competition}/delete',
    'collection' => '/admin/content/competition',
  ],
)]
class Competition extends ContentEntityBase implements EntityPublishedInterface {

  use EntityPublishedTrait;

  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::publishedBaseFieldDefinitions($entity_type);

    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Název'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0]);

    $fields['team'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Tým klubu'))
      ->setDescription(t('Kategorie, pod kterou soutěž patří (nepovinné).'))
      ->setSetting('target_type', 'node')
      ->setSetting('handler_settings', ['target_bundles' => ['team' => 'team']])
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 1]);

    foreach (['win' => [t('Body za výhru'), 3], 'draw' => [t('Body za remízu'), 1], 'loss' => [t('Body za prohru'), 0]] as $key => [$label, $default]) {
      $fields['points_' . $key] = BaseFieldDefinition::create('integer')
        ->setLabel($label)
        ->setRequired(TRUE)
        ->setDefaultValue($default)
        ->setDisplayOptions('form', ['type' => 'number', 'weight' => 5]);
    }

    $keys = [];
    foreach (Standings::TIEBREAKERS as $key => $label) {
      $keys[] = "$key ($label)";
    }
    $fields['tiebreakers'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Pořadí při rovnosti bodů'))
      ->setDescription(t('Klíče oddělené čárkou, v pořadí důležitosti: @keys. Při úplné shodě rozhoduje nasazení.', ['@keys' => implode(', ', $keys)]))
      ->setDefaultValue('points,h2h,gd,gf')
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 8]);

    $fields['description'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Popis turnaje'))
      ->setDescription(t('O co jde, jak bude turnaj probíhat, program dne …'))
      ->setDisplayOptions('form', ['type' => 'text_textarea', 'weight' => 2, 'settings' => ['rows' => 8]])
      ->setDisplayOptions('view', ['type' => 'text_default', 'label' => 'hidden', 'weight' => 0]);

    $fields['image'] = BaseFieldDefinition::create('image')
      ->setLabel(t('Titulní obrázek'))
      ->setDescription(t('Zobrazí se v záhlaví turnaje a v archivu turnajů. Ideálně na šířku (16 : 10).'))
      ->setSetting('file_directory', 'turnaje')
      ->setSetting('file_extensions', 'png jpg jpeg webp')
      ->setSetting('alt_field_required', FALSE)
      ->setDisplayOptions('form', ['type' => 'image_image', 'weight' => 2]);

    $fields['date_start'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Začátek'))
      ->setDisplayOptions('form', ['type' => 'datetime_timestamp', 'weight' => 3]);
    $fields['date_end'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Konec'))
      ->setDisplayOptions('form', ['type' => 'datetime_timestamp', 'weight' => 3]);

    $fields['rules'] = BaseFieldDefinition::create('uri')
      ->setLabel(t('Odkaz na pravidla'))
      ->setDescription(t('Celá adresa, např. https://… na PDF nebo stránku s pravidly.'))
      ->setDisplayOptions('form', ['type' => 'uri', 'weight' => 4]);

    $fields['contact'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Kontakt na pořadatele'))
      ->setDescription(t('Jméno, telefon, e-mail – zobrazí se v přehledu turnaje.'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 4, 'settings' => ['rows' => 2]]);

    $fields['status']
      ->setLabel(t('Aktivní'))
      ->setDescription(t('Bez zaškrtnutí je turnaj koncept – na webu ho vidí jen správci.'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 20]);

    return $fields;
  }

  /**
   * Body za výhru / remízu / prohru.
   */
  public function points(): array {
    return [
      'win' => (int) $this->get('points_win')->value,
      'draw' => (int) $this->get('points_draw')->value,
      'loss' => (int) $this->get('points_loss')->value,
    ];
  }

  public function tiebreakers(): array {
    return Standings::parseTiebreakers($this->get('tiebreakers')->value);
  }

  /**
   * Smaže i fáze, účastníky a zápasy soutěže.
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities): void {
    parent::postDelete($storage, $entities);
    $manager = \Drupal::entityTypeManager();
    foreach (['club_competition_match', 'club_competition_stage', 'club_competition_participant'] as $type) {
      $child = $manager->getStorage($type);
      $ids = $child->getQuery()->accessCheck(FALSE)->condition('competition', array_keys($entities), 'IN')->execute();
      $child->delete($child->loadMultiple($ids));
    }
  }

}
