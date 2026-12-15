<?php

declare(strict_types=1);

namespace Drupal\club_competition;

/**
 * Tabulka skupiny – čistá logika bez Drupalu.
 */
final class Standings {

  /**
   * Kritéria pořadí, která jde zapsat do nastavení soutěže.
   */
  public const TIEBREAKERS = [
    'points' => 'body',
    'h2h' => 'vzájemný zápas',
    'gd' => 'rozdíl skóre',
    'gf' => 'vstřelené góly',
    'wins' => 'počet výher',
  ];

  /**
   * Spočítá a seřadí tabulku.
   *
   * @param array $teams
   *   ID týmů v pořadí nasazení – to rozhodne, když se shoduje všechno (los).
   * @param array $matches
   *   Odehrané zápasy: [home, away, home_score, away_score].
   * @param array{win: int, draw: int, loss: int} $points
   * @param string[] $tiebreakers
   *   Klíče z TIEBREAKERS v pořadí důležitosti.
   *
   * @return array<int, array> Řádky tabulky od prvního místa.
   */
  public static function compute(array $teams, array $matches, array $points, array $tiebreakers): array {
    $rows = [];
    foreach ($teams as $team) {
      $rows[$team] = ['team' => $team, 'played' => 0, 'won' => 0, 'drawn' => 0, 'lost' => 0, 'gf' => 0, 'ga' => 0, 'gd' => 0, 'points' => 0];
    }
    $h2h = [];
    foreach ($matches as [$home, $away, $hs, $as]) {
      if (!isset($rows[$home], $rows[$away])) {
        continue;
      }
      foreach ([[$home, $away, $hs, $as], [$away, $home, $as, $hs]] as [$team, $other, $for, $against]) {
        $result = $for <=> $against;
        $gain = [1 => $points['win'], 0 => $points['draw'], -1 => $points['loss']][$result];
        $row = &$rows[$team];
        $row['played']++;
        $row[[1 => 'won', 0 => 'drawn', -1 => 'lost'][$result]]++;
        $row['gf'] += $for;
        $row['ga'] += $against;
        $row['gd'] = $row['gf'] - $row['ga'];
        $row['points'] += $gain;
        unset($row);
        $h2h[$team][$other] = ($h2h[$team][$other] ?? 0) + $gain;
      }
    }

    $order = array_flip(array_values($teams));
    uasort($rows, function (array $a, array $b) use ($tiebreakers, $h2h, $order): int {
      foreach ($tiebreakers as $key) {
        // shortcut: vzájemný zápas se bere jen mezi dvojicí; při shodě 3+ týmů
        // by měla rozhodovat mini-tabulka – doplnit, až to soutěž bude chtít.
        $cmp = $key === 'h2h'
          ? ($h2h[$b['team']][$a['team']] ?? 0) <=> ($h2h[$a['team']][$b['team']] ?? 0)
          : ($b[$key === 'wins' ? 'won' : $key] ?? 0) <=> ($a[$key === 'wins' ? 'won' : $key] ?? 0);
        if ($cmp) {
          return $cmp;
        }
      }
      return $order[$a['team']] <=> $order[$b['team']];
    });
    return array_values($rows);
  }

  /**
   * Kritéria z textu „points,h2h,gd“ – neznámé klíče zahodí.
   */
  public static function parseTiebreakers(?string $value): array {
    $keys = array_map('trim', explode(',', (string) $value));
    $keys = array_values(array_intersect($keys, array_keys(self::TIEBREAKERS)));
    return $keys ?: ['points', 'gd', 'gf'];
  }

}
