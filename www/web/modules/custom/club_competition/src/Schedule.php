<?php

declare(strict_types=1);

namespace Drupal\club_competition;

/**
 * Rozpisy zápasů – čistá logika bez Drupalu (testuje ScheduleTest).
 *
 * Týmy jsou tu jen „zdroje slotů“ (řetězce p:12, g:3:A:1, …), na jejich
 * obsahu rozpis nezávisí. Prázdný řetězec = volné místo (volný los).
 */
final class Schedule {

  /**
   * Každý s každým (kruhová metoda). Při lichém počtu má v kole jeden volno.
   *
   * @return array<int, array{round: int, home: string, away: string}>
   */
  public static function roundRobin(array $teams, int $legs = 1): array {
    $teams = array_values($teams);
    if (count($teams) % 2) {
      $teams[] = NULL;
    }
    $n = count($teams);
    $matches = [];
    for ($r = 0; $r < $n - 1; $r++) {
      for ($i = 0; $i < $n / 2; $i++) {
        [$a, $b] = [$teams[$i], $teams[$n - 1 - $i]];
        if ($a === NULL || $b === NULL) {
          continue;
        }
        // Pevný tým by jinak hrál pořád doma – střídáme ho po kolech.
        if ($i === 0 && $r % 2) {
          [$a, $b] = [$b, $a];
        }
        $matches[] = ['round' => $r + 1, 'home' => $a, 'away' => $b];
      }
      // První zůstává, ostatní se otočí o jedno místo.
      $teams = array_merge([$teams[0], $teams[$n - 1]], array_slice($teams, 1, $n - 2));
    }
    if ($legs > 1) {
      foreach ($matches as $m) {
        $matches[] = ['round' => $m['round'] + $n - 1, 'home' => $m['away'], 'away' => $m['home']];
      }
    }
    return $matches;
  }

  /**
   * Rozdělí nasazené týmy do skupin „hadem“ (A B C D D C B A …).
   *
   * @return array<string, string[]> Písmeno skupiny => týmy.
   */
  public static function snakeGroups(array $teams, int $groups): array {
    $groups = max(1, $groups);
    $out = [];
    for ($g = 0; $g < $groups; $g++) {
      $out[chr(65 + $g)] = [];
    }
    foreach (array_values($teams) as $i => $team) {
      $row = intdiv($i, $groups);
      $g = $row % 2 ? $groups - 1 - $i % $groups : $i % $groups;
      $out[chr(65 + $g)][] = $team;
    }
    return $out;
  }

  /**
   * Pořadí nasazených v pavouku: 8 → 1, 8, 4, 5, 2, 7, 3, 6.
   */
  public static function seedOrder(int $size): array {
    $seeds = [1];
    while (count($seeds) < $size) {
      $m = count($seeds) * 2;
      $next = [];
      foreach ($seeds as $s) {
        array_push($next, $s, $m + 1 - $s);
      }
      $seeds = $next;
    }
    return $seeds;
  }

  /**
   * Dvojice prvního kola pavouka.
   *
   * Postup ze skupin (1. a 2. z každé, počet skupin 2/4/8…) se kříží
   * A1–B2, C1–D2 | B1–A2, D1–C2, takže týmy ze stejné skupiny se potkají
   * nejdřív ve finále. Jinak standardní nasazení, chybějící místa = volný los
   * pro nejvýš nasazené.
   *
   * @param string[] $entrants
   *   Zdroje v pořadí nasazení.
   * @param int $size
   *   Požadovaná velikost pavouka (0 = podle počtu účastníků).
   *
   * @return array<int, array{0: string, 1: string}>
   */
  public static function knockoutPairs(array $entrants, int $size = 0): array {
    $entrants = array_values($entrants);
    if ($cross = self::groupCross($entrants)) {
      return $cross;
    }
    $bracket = 2;
    while ($bracket < max($size, count($entrants))) {
      $bracket *= 2;
    }
    $pairs = [];
    foreach (array_chunk(self::seedOrder($bracket), 2) as [$a, $b]) {
      $pairs[] = [$entrants[$a - 1] ?? '', $entrants[$b - 1] ?? ''];
    }
    return $pairs;
  }

  /**
   * Celý pavouk z dvojic prvního kola.
   *
   * Další kola odkazují na předchozí zápasy jako „w:#index“ / „l:#index“
   * (index v poli výsledku), Generator je po uložení přepíše na ID.
   *
   * @return array<int, array{round: int, position: int, home: string, away: string}>
   */
  public static function knockout(array $pairs, bool $third_place): array {
    $specs = [];
    $prev = [];
    foreach (array_values($pairs) as $i => [$home, $away]) {
      $prev[] = count($specs);
      $specs[] = ['round' => 1, 'position' => $i, 'home' => $home, 'away' => $away];
    }
    $round = 1;
    $semis = [];
    while (count($prev) > 1) {
      $round++;
      $next = [];
      foreach (array_chunk($prev, 2) as $i => [$x, $y]) {
        $next[] = count($specs);
        $specs[] = ['round' => $round, 'position' => $i, 'home' => "w:#$x", 'away' => "w:#$y"];
      }
      [$semis, $prev] = [$prev, $next];
    }
    // Zápas o 3. místo je ve stejném kole jako finále, na pozici 1.
    if ($third_place && count($semis) === 2) {
      $specs[] = ['round' => $round, 'position' => 1, 'home' => "l:#$semis[0]", 'away' => "l:#$semis[1]"];
    }
    return $specs;
  }

  /**
   * Křížení A1–B2 … když postupují přesně dva z 2^n skupin, jinak [].
   */
  private static function groupCross(array $entrants): array {
    $slots = [];
    foreach ($entrants as $source) {
      if (!preg_match('/^g:\d+:([A-Z]):([12])$/', $source, $m)) {
        return [];
      }
      $slots[$m[1]][$m[2]] = $source;
    }
    $groups = array_keys($slots);
    $count = count($groups);
    if ($count < 2 || ($count & ($count - 1)) || count($entrants) !== $count * 2) {
      return [];
    }
    $top = $bottom = [];
    foreach (array_chunk($groups, 2) as [$x, $y]) {
      $top[] = [$slots[$x][1], $slots[$y][2]];
      $bottom[] = [$slots[$y][1], $slots[$x][2]];
    }
    return array_merge($top, $bottom);
  }

}
