<?php

declare(strict_types=1);

namespace Drupal\club_competition\Controller;

use Drupal\club_competition\Entity\Competition;
use Drupal\club_competition\Entity\CompetitionMatch;
use Drupal\club_competition\Entity\Stage;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Veřejné stránky fází a skupin, odkaz na zápas, přepnutí koncept/aktivní.
 */
final class PageController extends ControllerBase {

  public function stage(Competition $club_competition, Stage $club_competition_stage, string $group = ''): array {
    $group = $this->checkStage($club_competition, $club_competition_stage, $group);
    return [
      'back' => [
        '#markup' => Link::fromTextAndUrl('← ' . $club_competition->label(), $club_competition->toUrl())->toString(),
        '#prefix' => '<p class="cmp-back">',
        '#suffix' => '</p>',
      ],
      'standings' => \Drupal::service('club_competition.builder')->build($club_competition, $club_competition_stage, $group),
    ];
  }

  public function stageTitle(Competition $club_competition, Stage $club_competition_stage, string $group = ''): string {
    $title = $club_competition_stage->label();
    return $group === '' ? $title : $title . ' – skupina ' . strtoupper($group);
  }

  public function match(CompetitionMatch $club_competition_match): RedirectResponse {
    $competition = $club_competition_match->get('competition')->entity;
    if (!$competition || !$competition->access('view')) {
      throw new AccessDeniedHttpException();
    }
    $url = \Drupal::service('club_competition.builder')->matchUrl($club_competition_match);
    return new RedirectResponse($url->toString());
  }

  public function toggle(Competition $club_competition): RedirectResponse {
    ($club_competition->isPublished() ? $club_competition->setUnpublished() : $club_competition->setPublished())->save();
    $this->messenger()->addStatus($club_competition->isPublished()
      ? $this->t('Turnaj %label je aktivní a zobrazuje se na webu.', ['%label' => $club_competition->label()])
      : $this->t('Turnaj %label je zpět v konceptu.', ['%label' => $club_competition->label()]));
    return $this->redirect('club_competition.manage', ['club_competition' => $club_competition->id()]);
  }

  /**
   * Fáze musí patřit k soutěži a skupina existovat, jinak 404.
   *
   * @return string|null
   *   Písmeno skupiny velkým, nebo NULL pro celou fázi.
   */
  private function checkStage(Competition $competition, Stage $stage, string $group): ?string {
    if ($stage->competitionId() !== (int) $competition->id()) {
      throw new NotFoundHttpException();
    }
    if ($group === '') {
      return NULL;
    }
    $group = strtoupper($group);
    $exists = \Drupal::entityTypeManager()->getStorage('club_competition_match')->getQuery()
      ->accessCheck(FALSE)
      ->condition('stage', $stage->id())
      ->condition('group_name', $group)
      ->range(0, 1)
      ->execute();
    if (!$exists) {
      throw new NotFoundHttpException();
    }
    return $group;
  }

}
