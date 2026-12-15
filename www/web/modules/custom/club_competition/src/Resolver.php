<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\club_competition\Entity\Competition;
use Drupal\club_competition\Entity\CompetitionMatch;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Doplňuje týmy do zápasů podle zdrojů (pořadí ve skupině, vítěz zápasu …).
 *
 * Volá se po každém uložení zápasu. Přepočítá celou soutěž od první fáze,
 * takže oprava výsledku se promítne i do dalších kol.
 */
final class Resolver {

  /**
   * Během přepočtu / generování se ukládání zápasů znovu nepřepočítává.
   */
  public static bool $busy = FALSE;

  /**
   * Zápasy právě počítané soutěže podle ID.
   *
   * @var \Drupal\club_competition\Entity\CompetitionMatch[]
   */
  private array $matches = [];

  /**
   * Tabulky skupin, které už jsou dohrané: "stage:group" => řádky.
   */
  private array $tables = [];

  private ?Competition $competition = NULL;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  public function resolve(Competition $competition): void {
    if (self::$busy) {
      return;
    }
    self::$busy = TRUE;
    try {
      $this->competition = $competition;
      $this->matches = $this->loadMatches($competition);
      $this->tables = [];
      // Zdroje vždy míří do dřívější fáze / kola, takže stačí jeden průchod.
      foreach ($this->matches as $match) {
        $this->resolveMatch($match);
      }
    }
    finally {
      self::$busy = FALSE;
    }
  }

  /**
   * Zápasy soutěže seřazené podle fáze, kola a pozice.
   *
   * @return \Drupal\club_competition\Entity\CompetitionMatch[]
   */
  public function loadMatches(Competition $competition): array {
    $stages = $this->stages($competition);
    $order = array_flip(array_keys($stages));
    $storage = $this->entityTypeManager->getStorage('club_competition_match');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('competition', $competition->id())->execute();
    $matches = $storage->loadMultiple($ids);
    uasort($matches, fn(CompetitionMatch $a, CompetitionMatch $b) => [
      $order[$a->get('stage')->target_id] ?? PHP_INT_MAX,
      (int) $a->get('round')->value,
      $a->get('group_name')->value,
      (int) $a->get('position')->value,
      (int) $a->id(),
    ] <=> [
      $order[$b->get('stage')->target_id] ?? PHP_INT_MAX,
      (int) $b->get('round')->value,
      $b->get('group_name')->value,
      (int) $b->get('position')->value,
      (int) $b->id(),
    ]);
    return $matches;
  }

  /**
   * Fáze soutěže podle pořadí.
   *
   * @return \Drupal\club_competition\Entity\Stage[]
   */
  public function stages(Competition $competition): array {
    $storage = $this->entityTypeManager->getStorage('club_competition_stage');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('competition', $competition->id())
      ->sort('weight')
      ->sort('id')
      ->execute();
    return $storage->loadMultiple($ids);
  }

  /**
   * Účastníci soutěže podle nasazení (bez nasazení na konci).
   *
   * @return \Drupal\club_competition\Entity\Participant[]
   */
  public function participants(Competition $competition): array {
    $storage = $this->entityTypeManager->getStorage('club_competition_participant');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('competition', $competition->id())->execute();
    $participants = $storage->loadMultiple($ids);
    uasort($participants, fn($a, $b) => [(int) $a->get('seed')->value ?: PHP_INT_MAX, (int) $a->id()] <=> [(int) $b->get('seed')->value ?: PHP_INT_MAX, (int) $b->id()]);
    return $participants;
  }

  /**
   * Tabulka skupiny ze zadaných zápasů (i rozehrané – pro výpis na webu).
   *
   * @param \Drupal\club_competition\Entity\CompetitionMatch[] $matches
   *   Zápasy jedné skupiny.
   */
  public function table(Competition $competition, array $matches): array {
    $seeds = array_flip(array_keys($this->participants($competition)));
    $teams = $played = [];
    foreach ($matches as $match) {
      foreach (['home', 'away'] as $side) {
        if ($id = $match->get($side)->target_id) {
          $teams[(int) $id] = $seeds[$id] ?? PHP_INT_MAX;
        }
      }
      if ($match->get('status')->value === CompetitionMatch::STATUS_PLAYED && $match->isDecided()) {
        $played[] = [(int) $match->get('home')->target_id, (int) $match->get('away')->target_id, $match->score('home'), $match->score('away')];
      }
    }
    asort($teams);
    return Standings::compute(array_keys($teams), $played, $competition->points(), $competition->tiebreakers());
  }

  private function resolveMatch(CompetitionMatch $match): void {
    [$home_ready, $home] = $this->slot((string) $match->get('home_source')->value);
    [$away_ready, $away] = $this->slot((string) $match->get('away_source')->value);

    $status = $match->get('status')->value;
    if ($home_ready && $away_ready && ($home === NULL || $away === NULL)) {
      $status = CompetitionMatch::STATUS_BYE;
    }
    elseif ($status === CompetitionMatch::STATUS_BYE) {
      $status = CompetitionMatch::STATUS_SCHEDULED;
    }

    $old = [$match->get('home')->target_id, $match->get('away')->target_id, $match->get('status')->value];
    if ([$home, $away, $status] !== array_map(fn($v) => is_numeric($v) ? (int) $v : $v, $old)) {
      $match->set('home', $home)->set('away', $away)->set('status', $status)->save();
    }
  }

  /**
   * Vyřeší zdroj slotu.
   *
   * @return array{0: bool, 1: ?int}
   *   [je už jasné, ID účastníka nebo NULL = prázdné místo].
   */
  private function slot(string $source): array {
    $parts = explode(':', $source);
    switch ($parts[0]) {
      case '':
        return [TRUE, NULL];

      case 'p':
        return [TRUE, (int) $parts[1]];

      case 'w':
      case 'l':
        $match = $this->matches[$parts[1]] ?? NULL;
        if (!$match) {
          return [TRUE, NULL];
        }
        $outcome = $match->outcome();
        return $outcome ? [TRUE, $outcome[$parts[0] === 'w' ? 0 : 1]] : [FALSE, NULL];

      case 'g':
        [, $stage, $group, $rank] = $parts + [NULL, NULL, NULL, 0];
        $key = "$stage:$group";
        if (!isset($this->tables[$key])) {
          $matches = array_filter($this->matches, fn(CompetitionMatch $m) => $m->get('stage')->target_id == $stage && $m->get('group_name')->value === $group);
          foreach ($matches as $m) {
            if (!$m->isDecided()) {
              return [FALSE, NULL];
            }
          }
          $this->tables[$key] = $this->table($this->competition, $matches);
        }
        return [TRUE, $this->tables[$key][(int) $rank - 1]['team'] ?? NULL];
    }
    return [TRUE, NULL];
  }

}
