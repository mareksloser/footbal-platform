<?php

declare(strict_types=1);

namespace Drupal\club_competition\Plugin\CompetitionFormat;

use Drupal\club_competition\Attribute\CompetitionFormat;
use Drupal\club_competition\Entity\Stage;
use Drupal\club_competition\FormatInterface;
use Drupal\club_competition\Schedule;
use Drupal\Component\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Play-off (pavouk) s volným losem a volitelným zápasem o 3. místo.
 */
#[CompetitionFormat(
  id: 'knockout',
  label: new TranslatableMarkup('Play-off (vyřazovací pavouk)'),
  layout: 'bracket',
)]
final class Knockout extends PluginBase implements FormatInterface {

  public function generate(Stage $stage, array $entrants): array {
    $pairs = Schedule::knockoutPairs($entrants, $stage->int('bracket_size'));
    return array_map(
      fn(array $match) => $match + ['group' => ''],
      Schedule::knockout($pairs, (bool) $stage->get('third_place')->value),
    );
  }

  public function exits(Stage $stage): array {
    // Z pavouka se dál nepostupuje – pořadí je dané finále a zápasem o 3. místo.
    return [];
  }

}
