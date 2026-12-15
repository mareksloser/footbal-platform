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
 * Každý s každým, v jedné nebo více skupinách (liga = 1 skupina).
 */
#[CompetitionFormat(
  id: 'round_robin',
  label: new TranslatableMarkup('Každý s každým (skupiny / liga)'),
  layout: 'groups',
)]
final class RoundRobin extends PluginBase implements FormatInterface {

  public function generate(Stage $stage, array $entrants): array {
    $groups = Schedule::snakeGroups($entrants, $stage->int('group_count'));
    $matches = [];
    foreach ($groups as $group => $teams) {
      if (count($teams) < 2) {
        throw new \InvalidArgumentException((string) new TranslatableMarkup('Ve skupině @group by byl jen @count tým – snižte počet skupin.', ['@group' => $group, '@count' => count($teams)]));
      }
      foreach (Schedule::roundRobin($teams, max(1, $stage->int('legs'))) as $i => $match) {
        $matches[] = $match + ['group' => $group, 'position' => $i];
      }
    }
    return $matches;
  }

  public function exits(Stage $stage): array {
    $exits = [];
    $groups = max(1, $stage->int('group_count'));
    // Nejdřív všichni první, pak všichni druzí … – tak se i nasazují.
    for ($rank = 1; $rank <= $stage->int('advance'); $rank++) {
      for ($g = 0; $g < $groups; $g++) {
        $exits[] = sprintf('g:%d:%s:%d', $stage->id(), chr(65 + $g), $rank);
      }
    }
    return $exits;
  }

}
