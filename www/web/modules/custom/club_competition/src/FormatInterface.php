<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\club_competition\Entity\Stage;

/**
 * Formát fáze: z nasazených účastníků udělá rozpis zápasů.
 */
interface FormatInterface {

  /**
   * Rozpis zápasů fáze.
   *
   * @param string[] $entrants
   *   Zdroje slotů (p:12, g:3:A:1 …) v pořadí nasazení.
   *
   * @return array<int, array>
   *   Zápasy: group, round, position, home, away. Zdroj „w:#3“ / „l:#3“
   *   odkazuje na zápas s indexem 3 v tomto poli.
   *
   * @throws \InvalidArgumentException
   *   Když se s tímto nastavením rozpis udělat nedá (zpráva pro správce).
   */
  public function generate(Stage $stage, array $entrants): array;

  /**
   * Zdroje týmů, které z fáze postupují dál, v pořadí nasazení.
   */
  public function exits(Stage $stage): array;

}
