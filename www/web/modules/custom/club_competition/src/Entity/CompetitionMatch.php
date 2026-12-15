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
 * Zápas soutěže.
 *
 * Domácí i hosté mají „zdroj“ – odkud se tým doplní:
 *   p:12        účastník 12
 *   g:3:A:2     2. místo skupiny A ve fázi 3
 *   w:45 / l:45 vítěz / poražený zápasu 45
 *   (prázdné)   volné místo → volný los
 * Pole home/away drží už vyřešeného účastníka (doplňuje Resolver).
 */
#[ContentEntityType(
  id: 'club_competition_match',
  label: new TranslatableMarkup('Zápas soutěže'),
  handlers: [
    'form' => [
      'default' => CompetitionEntityForm::class,
      'delete' => CompetitionDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  base_table: 'club_competition_match',
  admin_permission: 'administer club competitions',
  entity_keys: ['id' => 'id', 'uuid' => 'uuid'],
  links: [
    'edit-form' => '/admin/content/competition/match/{club_competition_match}/edit',
    'delete-form' => '/admin/content/competition/match/{club_competition_match}/delete',
  ],
)]
class CompetitionMatch extends ContentEntityBase {

  public const STATUS_SCHEDULED = 'scheduled';
  public const STATUS_PLAYED = 'played';
  public const STATUS_BYE = 'bye';

  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['competition'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Soutěž'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'club_competition');
    $fields['stage'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Fáze'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'club_competition_stage');
    $fields['group_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Skupina'))
      ->setSetting('max_length', 8)
      ->setDefaultValue('');
    $fields['round'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Kolo'))
      ->setDefaultValue(1);
    $fields['position'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Pozice v kole'))
      ->setDefaultValue(0);

    foreach (['home' => t('Domácí'), 'away' => t('Hosté')] as $side => $label) {
      $fields[$side . '_source'] = BaseFieldDefinition::create('string')
        ->setLabel($label)
        ->setSetting('max_length', 64)
        ->setDefaultValue('');
      $fields[$side] = BaseFieldDefinition::create('entity_reference')
        ->setLabel($label)
        ->setSetting('target_type', 'club_competition_participant');
    }

    $fields['start'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Začátek'))
      ->setDisplayOptions('form', ['type' => 'datetime_timestamp', 'weight' => 0]);

    foreach ([
      'home_score' => t('Góly domácích'),
      'away_score' => t('Góly hostů'),
      'home_penalties' => t('Penalty domácích'),
      'away_penalties' => t('Penalty hostů'),
    ] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('integer')
        ->setLabel($label)
        ->setSetting('min', 0)
        ->setDisplayOptions('form', ['type' => 'number', 'weight' => str_contains($name, 'penalties') ? 3 : 2]);
    }
    $fields['home_penalties']->setDescription(t('Jen v play-off, když zápas skončí remízou.'));

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Stav'))
      ->setRequired(TRUE)
      ->setDefaultValue(self::STATUS_SCHEDULED)
      ->setSetting('allowed_values', [
        self::STATUS_SCHEDULED => 'Naplánováno',
        self::STATUS_PLAYED => 'Odehráno',
        self::STATUS_BYE => 'Volný los',
      ])
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 5]);

    return $fields;
  }

  public function label(): string {
    $name = fn(string $side) => $this->get($side)->entity?->label() ?? '?';
    return $name('home') . ' – ' . $name('away');
  }

  /**
   * Zapsané skóre = odehráno, smazané skóre = zpět naplánováno.
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    $scored = $this->score('home') !== NULL && $this->score('away') !== NULL;
    $status = $this->get('status')->value;
    if ($scored && $status === self::STATUS_SCHEDULED) {
      $this->set('status', self::STATUS_PLAYED);
    }
    elseif (!$scored && $status === self::STATUS_PLAYED) {
      $this->set('status', self::STATUS_SCHEDULED);
    }
  }

  public function score(string $side, string $kind = 'score'): ?int {
    $value = $this->get($side . '_' . $kind)->value;
    return $value === NULL || $value === '' ? NULL : (int) $value;
  }

  /**
   * Vítěz a poražený [ID, ID], NULL když zápas ještě nerozhodl.
   *
   * U volného losu je poražený NULL (prázdné místo).
   */
  public function outcome(): ?array {
    $home = $this->get('home')->target_id;
    $away = $this->get('away')->target_id;
    $home = $home === NULL ? NULL : (int) $home;
    $away = $away === NULL ? NULL : (int) $away;
    $status = $this->get('status')->value;
    if ($status === self::STATUS_BYE) {
      return [$home ?? $away, NULL];
    }
    if ($status !== self::STATUS_PLAYED || $home === NULL || $away === NULL) {
      return NULL;
    }
    $cmp = $this->score('home') <=> $this->score('away')
      ?: (int) $this->score('home', 'penalties') <=> (int) $this->score('away', 'penalties');
    return match ($cmp) {
      1 => [$home, $away],
      -1 => [$away, $home],
      default => NULL,
    };
  }

  public function isDecided(): bool {
    $status = $this->get('status')->value;
    return $status === self::STATUS_BYE
      || ($status === self::STATUS_PLAYED && $this->get('home')->target_id && $this->get('away')->target_id);
  }

}
