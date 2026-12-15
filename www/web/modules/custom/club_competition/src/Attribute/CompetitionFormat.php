<?php

declare(strict_types=1);

namespace Drupal\club_competition\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Formát fáze soutěže.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class CompetitionFormat extends Plugin {

  /**
   * @param string $id
   *   ID pluginu.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   Název v administraci.
   * @param string $layout
   *   Jak fázi vykreslit: „groups“ (tabulky) nebo „bracket“ (pavouk).
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $label,
    public readonly string $layout = 'groups',
  ) {}

}
