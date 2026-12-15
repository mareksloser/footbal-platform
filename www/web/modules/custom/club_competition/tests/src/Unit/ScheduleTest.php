<?php

declare(strict_types=1);

namespace Drupal\Tests\club_competition\Unit;

use Drupal\club_competition\Schedule;
use Drupal\club_competition\Standings;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\club_competition\Schedule
 * @group club_competition
 */
final class ScheduleTest extends TestCase {

  public function testRoundRobinEveryPairOnce(): void {
    foreach ([2, 3, 4, 5, 6] as $n) {
      $teams = array_map(fn($i) => "p:$i", range(1, $n));
      $matches = Schedule::roundRobin($teams);
      $pairs = array_map(function ($m) {
        $p = [$m['home'], $m['away']];
        sort($p);
        return implode('-', $p);
      }, $matches);
      $this->assertCount($n * ($n - 1) / 2, $matches);
      $this->assertSame($pairs, array_unique($pairs));
      // Nikdo nehraje dvakrát v jednom kole.
      foreach (array_count_values(array_column($matches, 'round')) as $round => $count) {
        $playing = [];
        foreach ($matches as $m) {
          if ($m['round'] === $round) {
            array_push($playing, $m['home'], $m['away']);
          }
        }
        $this->assertSame($playing, array_unique($playing));
      }
    }
    $this->assertCount(12, Schedule::roundRobin(['a', 'b', 'c', 'd'], 2));
  }

  public function testSnakeGroups(): void {
    $groups = Schedule::snakeGroups(range(1, 8), 4);
    $this->assertSame(['A' => [1, 8], 'B' => [2, 7], 'C' => [3, 6], 'D' => [4, 5]], $groups);
  }

  public function testKnockoutWithByes(): void {
    $pairs = Schedule::knockoutPairs(['p:1', 'p:2', 'p:3', 'p:4', 'p:5', 'p:6']);
    // Nasazení 1 a 2 mají volný los.
    $this->assertSame([['p:1', ''], ['p:4', 'p:5'], ['p:2', ''], ['p:3', 'p:6']], $pairs);
    // Pavouk na 8 se 3 týmy: 1 jde rovnou dál, 2 a 3 hrají.
    $this->assertCount(4, Schedule::knockoutPairs(['p:1', 'p:2', 'p:3'], 8));
  }

  public function testGroupCrossAndThirdPlace(): void {
    $entrants = [];
    foreach ([1, 2] as $rank) {
      foreach (['A', 'B', 'C', 'D'] as $g) {
        $entrants[] = "g:7:$g:$rank";
      }
    }
    $pairs = Schedule::knockoutPairs($entrants);
    $this->assertSame([
      ['g:7:A:1', 'g:7:B:2'],
      ['g:7:C:1', 'g:7:D:2'],
      ['g:7:B:1', 'g:7:A:2'],
      ['g:7:D:1', 'g:7:C:2'],
    ], $pairs);

    $specs = Schedule::knockout($pairs, TRUE);
    // 4 ČF + 2 SF + finále + o 3. místo.
    $this->assertCount(8, $specs);
    $this->assertSame(['round' => 3, 'position' => 0, 'home' => 'w:#4', 'away' => 'w:#5'], $specs[6]);
    $this->assertSame(['round' => 3, 'position' => 1, 'home' => 'l:#4', 'away' => 'l:#5'], $specs[7]);
  }

  public function testStandingsTiebreakers(): void {
    $points = ['win' => 3, 'draw' => 1, 'loss' => 0];
    $matches = [
      [1, 2, 1, 0],
      [2, 3, 5, 0],
      [3, 1, 1, 0],
    ];
    // Všichni 3 body; podle skóre vede 2 (+4), pak 1 (0), pak 3 (-4).
    $rows = Standings::compute([1, 2, 3], $matches, $points, ['points', 'gd']);
    $this->assertSame([2, 1, 3], array_column($rows, 'team'));
    // Vzájemný zápas před skóre: 1 porazil 2, i když má 2 lepší skóre.
    $matches = [[1, 2, 1, 0], [2, 3, 5, 0]];
    $this->assertSame([2, 1, 3], array_column(Standings::compute([1, 2, 3], $matches, $points, ['gd']), 'team'));
    $this->assertSame([1, 2, 3], array_column(Standings::compute([1, 2, 3], $matches, $points, ['h2h', 'gd']), 'team'));
    $this->assertSame(['points', 'gd'], Standings::parseTiebreakers('points, nesmysl ,gd'));
  }

}
