<?php

declare(strict_types=1);

namespace Drupal\club_competition\Controller;

use Drupal\club_competition\Entity\Competition;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;

/**
 * Správa soutěže na jednom místě: účastníci, fáze, zápasy.
 */
final class ManageController extends ControllerBase {

  public function page(Competition $club_competition): array {
    $resolver = \Drupal::service('club_competition.resolver');
    $builder = \Drupal::service('club_competition.builder');
    $query = ['query' => ['competition' => $club_competition->id()]];

    $state = $builder->state($club_competition);
    $build['state'] = [
      '#type' => 'container',
      'text' => [
        '#markup' => $this->t('Stav: <strong>@state</strong>', ['@state' => $builder::STATES[$state]]),
        '#prefix' => '<p>',
        '#suffix' => ' · ',
      ],
      'view' => [
        '#type' => 'link',
        '#title' => $this->t('Zobrazit na webu'),
        '#url' => $club_competition->toUrl(),
        '#suffix' => '</p>',
      ],
      'toggle' => [
        '#type' => 'link',
        '#title' => $club_competition->isPublished() ? $this->t('Vrátit do konceptu') : $this->t('Aktivovat turnaj'),
        '#url' => Url::fromRoute('club_competition.toggle', ['club_competition' => $club_competition->id()]),
        '#attributes' => ['class' => ['button', $club_competition->isPublished() ? 'button--danger' : 'button--primary']],
      ],
    ];

    $participants = $resolver->participants($club_competition);
    $build['participants'] = [
      '#type' => 'details',
      '#title' => $this->t('Účastníci (@count)', ['@count' => count($participants)]),
      '#open' => TRUE,
      'add' => $this->addLink($this->t('Přidat účastníka'), 'club_competition_participant', $query),
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Nasazení'), $this->t('Tým'), $this->t('Operace')],
        '#empty' => $this->t('Zatím žádní účastníci.'),
      ],
    ];
    foreach ($participants as $participant) {
      $build['participants']['table'][] = [
        ['#markup' => $participant->get('seed')->value ?: '–'],
        ['#markup' => $participant->label()],
        $this->operations($participant),
      ];
    }

    $stages = $resolver->stages($club_competition);
    $build['stages'] = [
      '#type' => 'details',
      '#title' => $this->t('Fáze'),
      '#open' => TRUE,
      'add' => $this->addLink($this->t('Přidat fázi'), 'club_competition_stage', $query),
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Fáze'), $this->t('Formát'), $this->t('Kdo hraje'), $this->t('Operace')],
        '#empty' => $this->t('Přidejte první fázi, např. „Skupiny“ nebo „Play-off“.'),
      ],
    ];
    foreach ($stages as $stage) {
      $ops = $this->operations($stage);
      $ops['#links'] = ['generate' => [
        'title' => $this->t('Vygenerovat zápasy'),
        'url' => Url::fromRoute('club_competition.stage_generate', ['club_competition_stage' => $stage->id()]),
      ]] + $ops['#links'];
      $build['stages']['table'][] = [
        ['#markup' => $stage->label()],
        ['#markup' => $this->formatLabel($stage->get('format')->value)],
        ['#markup' => $stage->get('source')->value === 'previous' ? $this->t('postupující z předchozí fáze') : $this->t('účastníci')],
        $ops,
      ];
    }

    $by_stage = [];
    foreach ($resolver->loadMatches($club_competition) as $match) {
      $by_stage[$match->get('stage')->target_id][] = $match;
    }
    // Názvy zápasů a popisky slotů („Vítěz SF 1“) jako na webu.
    $builder->build($club_competition);
    foreach ($stages as $id => $stage) {
      $rows = [];
      foreach ($by_stage[$id] ?? [] as $match) {
        $score = $match->score('home') === NULL ? '' : $match->score('home') . ':' . $match->score('away');
        if ($match->score('home', 'penalties') !== NULL) {
          $score .= sprintf(' (pen. %d:%d)', $match->score('home', 'penalties'), $match->score('away', 'penalties'));
        }
        $rows[] = [
          ['#markup' => Link::fromTextAndUrl('#' . $match->id(), Url::fromRoute('club_competition.match', ['club_competition_match' => $match->id()]))->toString()],
          ['#markup' => $match->get('group_name')->value ? $match->get('group_name')->value . ' / ' . $match->get('round')->value . '. kolo' : $builder->matchName($match)],
          ['#markup' => $builder->slotLabel($match, 'home')],
          ['#markup' => $builder->slotLabel($match, 'away')],
          ['#markup' => $score],
          ['#markup' => $match->get('status')->getSetting('allowed_values')[$match->get('status')->value] ?? ''],
          $this->operations($match, ['edit']),
        ];
      }
      $build['matches_' . $id] = [
        '#type' => 'details',
        '#title' => $this->t('Zápasy – @stage', ['@stage' => $stage->label()]),
        '#open' => TRUE,
        'table' => [
          '#type' => 'table',
          '#header' => [$this->t('ID'), $this->t('Kolo'), $this->t('Domácí'), $this->t('Hosté'), $this->t('Skóre'), $this->t('Stav'), ''],
          '#empty' => $this->t('Zápasy ještě nejsou – u fáze klikněte na „Vygenerovat zápasy“.'),
        ] + $rows,
      ];
    }

    $build['#cache']['tags'] = array_merge($club_competition->getCacheTags(), [
      'club_competition_match_list',
      'club_competition_stage_list',
      'club_competition_participant_list',
    ]);
    return $build;
  }

  private function addLink($title, string $entity_type, array $options): array {
    return [
      '#type' => 'link',
      '#title' => $title,
      '#url' => Url::fromRoute("entity.$entity_type.add_form", [], $options),
      '#attributes' => ['class' => ['button', 'button--small', 'button--primary']],
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];
  }

  private function operations(EntityInterface $entity, array $only = ['edit', 'delete']): array {
    $links = [];
    foreach ($only as $op) {
      $links[$op] = [
        'title' => $op === 'edit' ? $this->t('Upravit') : $this->t('Smazat'),
        'url' => $entity->toUrl($op . '-form'),
      ];
    }
    return ['#type' => 'operations', '#links' => $links];
  }

  private function formatLabel(?string $id): string {
    return (string) (club_competition_format_options()[$id] ?? $id);
  }

}
