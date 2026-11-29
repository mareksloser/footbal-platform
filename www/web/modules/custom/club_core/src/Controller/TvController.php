<?php

declare(strict_types=1);

namespace Drupal\club_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\club_core\TeamContext;

/**
 * Obrazovka do klubovny (/tv, volitelně /tv?tym=u15).
 *
 * Data a vzhled dodává téma (club_preprocess_club_tv, club-tv.html.twig);
 * stránka se v prohlížeči sama znovu načítá, takže stačí krátká cache.
 */
final class TvController extends ControllerBase {

  public function page(): array {
    // Interní page cache (anonymní) ignoruje max-age – „nejbližší zápasy“
    // by zůstaly do další změny obsahu. Dynamic page cache s max-age stačí.
    \Drupal::service('page_cache_kill_switch')->trigger();
    return [
      '#theme' => 'club_tv',
      '#attached' => [
        'html_head' => [[
          ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex, nofollow']],
          'club_tv_robots',
        ]],
      ],
      '#cache' => [
        'contexts' => ['url.query_args:' . TeamContext::QUERY_KEY],
        'tags' => ['node_list:match', 'node_list:article', 'node_list:event', 'taxonomy_term_list:partner'],
        // Pořadí „nejbližší / poslední“ se mění s časem.
        'max-age' => 300,
      ],
    ];
  }

}
