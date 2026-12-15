<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\club_competition\Entity\Competition;
use Drupal\club_competition\Entity\CompetitionMatch;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Data pro výpis soutěže na webu (tabulky skupin a pavouk).
 */
final class Builder {

  /**
   * Názvy zápasů podle ID („ČF 2“, „Finále“) pro popisky „Vítěz ČF 2“.
   */
  private array $names = [];

  /**
   * Názvy účastníků podle ID.
   */
  private array $labels = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FormatManager $formats,
    private readonly Resolver $resolver,
  ) {}

  public function build(Competition $competition): array {
    $this->labels = [];
    $ours = [];
    foreach ($this->resolver->participants($competition) as $id => $participant) {
      $this->labels[$id] = $participant->label();
      if ($participant->get('team')->target_id) {
        $ours[$id] = TRUE;
      }
    }

    $by_stage = [];
    foreach ($this->resolver->loadMatches($competition) as $match) {
      $by_stage[$match->get('stage')->target_id][] = $match;
    }

    $stages = $this->resolver->stages($competition);
    $this->names = [];
    foreach ($stages as $id => $stage) {
      $this->nameMatches($by_stage[$id] ?? [], $this->layout($stage->get('format')->value));
    }

    $out = [];
    foreach ($stages as $id => $stage) {
      $matches = $by_stage[$id] ?? [];
      $item = ['label' => $stage->label(), 'layout' => $this->layout($stage->get('format')->value)];
      if ($item['layout'] === 'bracket') {
        foreach ($matches as $match) {
          $item['rounds'][(int) $match->get('round')->value]['matches'][] = $this->match($match);
        }
        $rounds = array_keys($item['rounds'] ?? []);
        foreach ($rounds as $round) {
          $item['rounds'][$round]['name'] = $this->roundName($round, max($rounds));
        }
      }
      else {
        $groups = [];
        foreach ($matches as $match) {
          $groups[$match->get('group_name')->value][] = $match;
        }
        ksort($groups);
        $advance = $stage->int('advance');
        foreach ($groups as $name => $group_matches) {
          $rows = [];
          foreach ($this->resolver->table($competition, $group_matches) as $i => $row) {
            $rows[] = $row + [
              'rank' => $i + 1,
              'label' => $this->labels[$row['team']] ?? '?',
              'ours' => isset($ours[$row['team']]),
              'advances' => $i < $advance && $this->hasNextStage($stages, $id),
            ];
          }
          usort($group_matches, fn($a, $b) => (int) $a->get('round')->value <=> (int) $b->get('round')->value);
          $item['groups'][] = [
            'name' => count($groups) > 1 ? 'Skupina ' . $name : '',
            'rows' => $rows,
            'matches' => array_map($this->match(...), $group_matches),
          ];
        }
      }
      $out[] = $item;
    }

    return [
      '#theme' => 'club_competition_standings',
      '#stages' => $out,
      '#attached' => ['library' => ['club_competition/competition']],
      '#cache' => [
        'tags' => array_merge($competition->getCacheTags(), [
          'club_competition_match_list',
          'club_competition_stage_list',
          'club_competition_participant_list',
        ]),
      ],
    ];
  }

  /**
   * Popisek slotu – tým, nebo odkud teprve přijde („1. sk. A“, „Vítěz SF 1“).
   */
  public function slotLabel(CompetitionMatch $match, string $side): string {
    if ($id = $match->get($side)->target_id) {
      return $this->labels[$id] ?? $match->get($side)->entity?->label() ?? '?';
    }
    $parts = explode(':', (string) $match->get($side . '_source')->value);
    return match ($parts[0]) {
      'g' => sprintf('%d. sk. %s', $parts[3], $parts[2]),
      'w' => 'Vítěz ' . ($this->names[$parts[1]] ?? '#' . $parts[1]),
      'l' => 'Poražený ' . ($this->names[$parts[1]] ?? '#' . $parts[1]),
      default => $match->get('status')->value === CompetitionMatch::STATUS_BYE ? 'volný los' : '?',
    };
  }

  /**
   * Název zápasu („ČF 2“, „Sk. A“) – platí po zavolání build().
   */
  public function matchName(CompetitionMatch $match): string {
    return $this->names[$match->id()] ?? '';
  }

  private function match(CompetitionMatch $match): array {
    $score = '';
    if ($match->get('status')->value === CompetitionMatch::STATUS_PLAYED) {
      $score = $match->score('home') . ':' . $match->score('away');
      if ($match->score('home', 'penalties') !== NULL) {
        $score .= sprintf(' (pen. %d:%d)', $match->score('home', 'penalties'), $match->score('away', 'penalties'));
      }
    }
    $winner = $match->outcome()[0] ?? NULL;
    $start = $match->get('start')->value;
    return [
      'name' => $this->matchName($match),
      'home' => $this->slotLabel($match, 'home'),
      'away' => $this->slotLabel($match, 'away'),
      'home_won' => $winner !== NULL && $winner == $match->get('home')->target_id,
      'away_won' => $winner !== NULL && $winner == $match->get('away')->target_id,
      'score' => $score,
      'bye' => $match->get('status')->value === CompetitionMatch::STATUS_BYE,
      'start' => $start ? \Drupal::service('date.formatter')->format((int) $start, 'custom', 'j. n. H:i') : '',
    ];
  }

  private function nameMatches(array $matches, string $layout): void {
    $last = 0;
    foreach ($matches as $match) {
      $last = max($last, (int) $match->get('round')->value);
    }
    foreach ($matches as $match) {
      $round = (int) $match->get('round')->value;
      $position = (int) $match->get('position')->value;
      if ($layout !== 'bracket') {
        $this->names[$match->id()] = trim('Sk. ' . $match->get('group_name')->value);
        continue;
      }
      $short = ['Finále', 'SF', 'ČF', 'OF'][$last - $round] ?? $round . '. kolo';
      $this->names[$match->id()] = match (TRUE) {
        $round === $last && $position === 1 => 'O 3. místo',
        $round === $last => 'Finále',
        default => $short . ' ' . ($position + 1),
      };
    }
  }

  private function roundName(int $round, int $last): string {
    return ['Finále', 'Semifinále', 'Čtvrtfinále', 'Osmifinále'][$last - $round] ?? $round . '. kolo';
  }

  private function layout(?string $format): string {
    return $format && $this->formats->hasDefinition($format)
      ? $this->formats->getDefinition($format)['layout'] ?? 'groups'
      : 'groups';
  }

  private function hasNextStage(array $stages, $id): bool {
    $keys = array_keys($stages);
    $next = $stages[$keys[array_search($id, $keys) + 1] ?? NULL] ?? NULL;
    return $next && $next->get('source')->value === 'previous';
  }

}
