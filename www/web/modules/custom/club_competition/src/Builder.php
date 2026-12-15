<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\club_competition\Entity\Competition;
use Drupal\club_competition\Entity\CompetitionMatch;
use Drupal\club_competition\Entity\Stage;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\image\Entity\ImageStyle;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * Data pro výpis soutěže na webu: info box, tabulky skupin, pavouk.
 */
final class Builder {

  public const STATES = [
    'draft' => 'Koncept',
    'planned' => 'Plánovaný',
    'running' => 'Probíhá',
    'finished' => 'Ukončený',
  ];

  /**
   * Názvy zápasů podle ID („ČF 2“, „Finále“) pro popisky „Vítěz ČF 2“.
   */
  private array $names = [];

  /**
   * Názvy účastníků podle ID.
   */
  private array $labels = [];

  /**
   * Účastníci propojení s týmem klubu (zvýraznění).
   */
  private array $ours = [];

  /**
   * Fáze soutěže podle pořadí.
   *
   * @var \Drupal\club_competition\Entity\Stage[]
   */
  private array $stages = [];

  /**
   * Zápasy podle ID fáze.
   *
   * @var array<int, \Drupal\club_competition\Entity\CompetitionMatch[]>
   */
  private array $byStage = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FormatManager $formats,
    private readonly Resolver $resolver,
  ) {}

  /**
   * Render array stránky turnaje – detail, jedna fáze, nebo jedna skupina.
   *
   * Šablonu club-competition.html.twig si může téma přepsat; dostane
   * proměnnou „page“ (viz page()) a „content“ (popis z entity).
   */
  public function render(Competition $competition, ?Stage $stage = NULL, ?string $group = NULL): array {
    return [
      '#theme' => 'club_competition',
      '#club_competition' => $competition,
      '#club_page' => $this->page($competition, $stage, $group),
      '#attached' => ['library' => ['club_competition/competition']],
      '#cache' => $this->cache($competition),
    ];
  }

  /**
   * Data stránky turnaje pro šablonu.
   *
   * @return array
   *   - box: stav, týmy, termín, pravidla, kontakt, umístění, obrázek (viz box())
   *   - nav: [{label, url, active, group}] – přehled, fáze, skupiny
   *   - stages: tabulky a pavouky (viz stages())
   *   - current: název podstránky („Play-off“, „Skupina A“), na detailu NULL
   *   - detail: je to detail turnaje (zobrazit popis)
   *   - url: odkaz na detail turnaje
 *   - archive: odkaz na archiv /turnaje (NULL bez view)
   */
  public function page(Competition $competition, ?Stage $stage = NULL, ?string $group = NULL): array {
    $this->load($competition);
    $nav = [['label' => 'Přehled', 'url' => $competition->toUrl()->toString(), 'active' => !$stage, 'group' => FALSE]];
    foreach ($this->stages as $id => $item) {
      $nav[] = [
        'label' => $item->label(),
        'url' => $this->stageUrl($competition, $item)->toString(),
        'active' => $stage && $stage->id() == $id && $group === NULL,
        'group' => FALSE,
      ];
      $groups = $this->layout($item) === 'groups' ? array_keys($this->groups($this->byStage[$id] ?? [])) : [];
      if (count($groups) > 1) {
        foreach ($groups as $name) {
          $nav[] = [
            'label' => 'Skupina ' . $name,
            'url' => $this->stageUrl($competition, $item, $name)->toString(),
            'active' => $stage && $stage->id() == $id && $group === $name,
            'group' => TRUE,
          ];
        }
      }
    }
    return [
      'box' => $this->box($competition),
      'nav' => $nav,
      'stages' => $this->stages($competition, $stage, $group),
      'current' => $stage ? ($group === NULL ? $stage->label() : 'Skupina ' . $group) : NULL,
      'detail' => !$stage,
      'url' => $competition->toUrl()->toString(),
      'archive' => $this->archiveUrl(),
    ];
  }

  /**
   * Archiv /turnaje – view club_competitions, pokud existuje.
   */
  private function archiveUrl(): ?string {
    try {
      return Url::fromRoute('view.club_competitions.page_1')->toString();
    }
    catch (RouteNotFoundException) {
      return NULL;
    }
  }

  /**
   * Tabulky a pavouky – celá soutěž, jedna fáze, nebo jedna skupina.
   */
  public function stages(Competition $competition, ?Stage $only = NULL, ?string $group = NULL): array {
    $this->load($competition);
    $out = [];
    foreach ($this->stages as $id => $stage) {
      if ($only && $only->id() != $id) {
        continue;
      }
      $matches = $this->byStage[$id] ?? [];
      $item = [
        // Na stránce jedné fáze je její název už v titulku stránky.
        'label' => $only ? NULL : $stage->label(),
        'url' => $only ? NULL : $this->stageUrl($competition, $stage)->toString(),
        'layout' => $this->layout($stage),
      ];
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
        $groups = $this->groups($matches);
        $advance = $stage->int('advance');
        foreach ($groups as $name => $group_matches) {
          if ($group !== NULL && $name !== $group) {
            continue;
          }
          $rows = [];
          foreach ($this->resolver->table($competition, $group_matches) as $i => $row) {
            $rows[] = $row + [
              'rank' => $i + 1,
              'label' => $this->labels[$row['team']] ?? '?',
              'ours' => isset($this->ours[$row['team']]),
              'advances' => $i < $advance && $this->hasNextStage($id),
            ];
          }
          usort($group_matches, fn($a, $b) => (int) $a->get('round')->value <=> (int) $b->get('round')->value);
          $rounds = [];
          foreach ($group_matches as $match) {
            $rounds[(int) $match->get('round')->value][] = $this->match($match);
          }
          $item['groups'][] = [
            'name' => count($groups) > 1 ? 'Skupina ' . $name : '',
            // Samostatná stránka skupiny – na ní samotné už odkaz nedává smysl.
            'url' => $group === NULL && count($groups) > 1 ? $this->stageUrl($competition, $stage, $name)->toString() : NULL,
            'rows' => $rows,
            'matches' => array_merge(...array_values($rounds ?: [[]])),
            // Zápasy po kolech: [kolo => zápasy].
            'rounds' => $rounds,
            'played' => count(array_filter($group_matches, fn($m) => $m->get('status')->value === CompetitionMatch::STATUS_PLAYED)),
          ];
        }
      }
      $out[] = $item;
    }
    return $out;
  }

  /**
   * Přehled turnaje: stav, počet týmů, termín, pravidla, kontakt, umístění.
   */
  public function box(Competition $competition): array {
    $this->load($competition);
    $formatter = \Drupal::service('date.formatter');
    $date = function (string $field) use ($competition, $formatter): ?array {
      $value = (int) $competition->get($field)->value;
      // Téma si z timestampu udělá vlastní podobu (dlaždice s datem …).
      return $value ? [
        'full' => $formatter->format($value, 'custom', 'j. n. Y H:i'),
        'timestamp' => $value,
      ] : NULL;
    };
    $state = $this->state($competition);
    return [
      'state' => $state,
      'state_label' => self::STATES[$state],
      'teams' => count($this->labels),
      'start' => $date('date_start'),
      'end' => $date('date_end'),
      'rules' => ($rules = $competition->get('rules')->value) ? UrlHelper::stripDangerousProtocols($rules) : NULL,
      'contact' => $competition->get('contact')->value,
      'placings' => $this->placings(),
      'image' => $this->image($competition, 'club_competition_cover'),
      'image_card' => $this->image($competition, 'club_competition_card'),
    ];
  }

  /**
   * Data karty turnaje (view mode „teaser“ – archiv /turnaje).
   */
  public function teaser(Competition $competition): array {
    return [
      'box' => $this->box($competition),
      'url' => $competition->toUrl()->toString(),
      'teaser' => TRUE,
    ];
  }

  /**
   * Titulní obrázek v daném stylu: {url, alt}, nebo NULL.
   */
  private function image(Competition $competition, string $style): ?array {
    $item = $competition->get('image')->first();
    $file = $item?->entity;
    if (!$file) {
      return NULL;
    }
    $uri = $file->getFileUri();
    $image_style = ImageStyle::load($style);
    return [
      'url' => $image_style ? $image_style->buildUrl($uri) : \Drupal::service('file_url_generator')->generateString($uri),
      'alt' => (string) $item->alt,
    ];
  }

  /**
   * Cache stránky: změny soutěže a zápasů, přechod stavu podle termínu.
   */
  public function cache(Competition $competition): array {
    $now = \Drupal::time()->getRequestTime();
    $next = match ($this->state($competition)) {
      'planned' => (int) $competition->get('date_start')->value,
      'running' => (int) $competition->get('date_end')->value,
      default => 0,
    };
    return [
      'tags' => $this->cacheTags($competition),
      'max-age' => $next > $now ? $next - $now : -1,
    ];
  }

  /**
   * Stav turnaje pro návštěvníky.
   */
  public function state(Competition $competition): string {
    $this->load($competition);
    if (!$competition->isPublished()) {
      return 'draft';
    }
    $now = \Drupal::time()->getRequestTime();
    $start = (int) $competition->get('date_start')->value;
    $end = (int) $competition->get('date_end')->value;
    $matches = array_merge([], ...array_values($this->byStage));
    $decided = $matches && !array_filter($matches, fn($m) => !$m->isDecided());
    $played = (bool) array_filter($matches, fn($m) => $m->get('status')->value === CompetitionMatch::STATUS_PLAYED);
    return match (TRUE) {
      $decided || ($end && $now > $end) => 'finished',
      $played || ($start && $now >= $start) => 'running',
      default => 'planned',
    };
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
   * Název zápasu („ČF 2“, „Sk. A“) – platí po zavolání build() nebo box().
   */
  public function matchName(CompetitionMatch $match): string {
    return $this->names[$match->id()] ?? '';
  }

  /**
   * Stránka, kde zápas je: skupina, nebo celá fáze (pavouk).
   */
  public function matchUrl(CompetitionMatch $match): Url {
    $competition = $match->get('competition')->entity;
    $stage = $match->get('stage')->entity;
    $group = $match->get('group_name')->value;
    $this->load($competition);
    $multi = $group !== '' && count($this->groups($this->byStage[$stage->id()] ?? [])) > 1;
    $url = $this->stageUrl($competition, $stage, $multi ? $group : NULL);
    return $url->setOption('fragment', 'zapas-' . $match->id());
  }

  public function stageUrl(Competition $competition, Stage $stage, ?string $group = NULL): Url {
    return Url::fromRoute('club_competition.stage', [
      'club_competition' => $competition->id(),
      'club_competition_stage' => $stage->id(),
      'group' => $group === NULL ? '' : strtolower($group),
    ]);
  }

  private function load(Competition $competition): void {
    $this->labels = $this->ours = [];
    foreach ($this->resolver->participants($competition) as $id => $participant) {
      $this->labels[$id] = $participant->label();
      if ($participant->get('team')->target_id) {
        $this->ours[$id] = TRUE;
      }
    }
    $this->byStage = [];
    foreach ($this->resolver->loadMatches($competition) as $match) {
      $this->byStage[$match->get('stage')->target_id][] = $match;
    }
    $this->stages = $this->resolver->stages($competition);
    $this->names = [];
    foreach ($this->stages as $id => $stage) {
      $this->nameMatches($this->byStage[$id] ?? [], $this->layout($stage));
    }
  }

  /**
   * Konečné umístění [místo => tým] – z finále a zápasu o 3. místo poslední
   * fáze, nebo z tabulky, když poslední fáze je jedna dohraná skupina.
   */
  private function placings(): array {
    $stage = end($this->stages);
    if (!$stage) {
      return [];
    }
    $matches = $this->byStage[$stage->id()] ?? [];
    $places = [];
    if ($this->layout($stage) === 'bracket') {
      $last = max(array_map(fn($m) => (int) $m->get('round')->value, $matches) ?: [0]);
      foreach ($matches as $match) {
        if ((int) $match->get('round')->value === $last && ($outcome = $match->outcome())) {
          $offset = (int) $match->get('position')->value === 1 ? 3 : 1;
          $places[$offset] = $outcome[0];
          $places[$offset + 1] = $outcome[1];
        }
      }
      // Bez rozhodnutého finále nejde o konečné pořadí.
      if (!isset($places[1])) {
        return [];
      }
    }
    elseif (count($this->groups($matches)) === 1 && $matches && !array_filter($matches, fn($m) => !$m->isDecided())) {
      foreach ($this->resolver->table($stage->get('competition')->entity, $matches) as $i => $row) {
        $places[$i + 1] = $row['team'];
      }
    }
    ksort($places);
    $out = [];
    foreach (array_filter($places) as $rank => $team) {
      $out[] = ['rank' => $rank, 'label' => $this->labels[$team] ?? '?', 'ours' => isset($this->ours[$team])];
    }
    return $out;
  }

  /**
   * Zápasy podle skupiny (písmeno => zápasy), seřazené.
   */
  private function groups(array $matches): array {
    $groups = [];
    foreach ($matches as $match) {
      $groups[$match->get('group_name')->value][] = $match;
    }
    ksort($groups);
    return $groups;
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
      'id' => $match->id(),
      'anchor' => 'zapas-' . $match->id(),
      'url' => Url::fromRoute('club_competition.match', ['club_competition_match' => $match->id()])->toString(),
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

  private function layout(Stage $stage): string {
    $format = $stage->get('format')->value;
    return $format && $this->formats->hasDefinition($format)
      ? $this->formats->getDefinition($format)['layout'] ?? 'groups'
      : 'groups';
  }

  private function hasNextStage($id): bool {
    $keys = array_keys($this->stages);
    $next = $this->stages[$keys[array_search($id, $keys) + 1] ?? NULL] ?? NULL;
    return $next && $next->get('source')->value === 'previous';
  }

  private function cacheTags(Competition $competition): array {
    return array_merge($competition->getCacheTags(), [
      'club_competition_match_list',
      'club_competition_stage_list',
      'club_competition_participant_list',
    ]);
  }

}
