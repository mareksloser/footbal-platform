<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\club_competition\Entity\Stage;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Vygeneruje zápasy fáze podle jejího formátu.
 */
final class Generator {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FormatManager $formats,
    private readonly Resolver $resolver,
  ) {}

  /**
   * Smaže dosavadní zápasy fáze a vytvoří nové.
   *
   * @return int
   *   Počet vytvořených zápasů.
   *
   * @throws \InvalidArgumentException
   *   Zpráva pro správce, proč to nejde.
   */
  public function generate(Stage $stage): int {
    $competition = $stage->get('competition')->entity;
    $specs = $this->formats->format($stage->get('format')->value)->generate($stage, $this->entrants($stage));

    $storage = $this->entityTypeManager->getStorage('club_competition_match');
    Resolver::$busy = TRUE;
    try {
      $old = $storage->getQuery()->accessCheck(FALSE)->condition('stage', $stage->id())->execute();
      $storage->delete($storage->loadMultiple($old));

      $ids = [];
      // Odkaz na dřívější zápas (#index) → jeho ID; $ids se plní průběžně.
      $source = function (string $s) use (&$ids): string {
        return preg_replace_callback('/#(\d+)/', fn($m) => $ids[$m[1]], $s);
      };
      foreach ($specs as $i => $spec) {
        $match = $storage->create([
          'competition' => $competition->id(),
          'stage' => $stage->id(),
          'group_name' => $spec['group'] ?? '',
          'round' => $spec['round'],
          'position' => $spec['position'] ?? 0,
          'home_source' => $source($spec['home']),
          'away_source' => $source($spec['away']),
        ]);
        $match->save();
        $ids[$i] = $match->id();
      }
    }
    finally {
      Resolver::$busy = FALSE;
    }
    $this->resolver->resolve($competition);
    return count($specs);
  }

  /**
   * Kdo ve fázi hraje – zdroje v pořadí nasazení.
   */
  public function entrants(Stage $stage): array {
    $competition = $stage->get('competition')->entity;
    if ($stage->get('source')->value === 'previous') {
      $previous = NULL;
      foreach ($this->resolver->stages($competition) as $candidate) {
        if ($candidate->id() == $stage->id()) {
          break;
        }
        $previous = $candidate;
      }
      if (!$previous) {
        throw new \InvalidArgumentException('Fáze nemá žádnou předchozí fázi – nastavte pořadí, nebo „Všichni účastníci“.');
      }
      $entrants = $this->formats->format($previous->get('format')->value)->exits($previous);
    }
    else {
      $entrants = array_map(fn($id) => "p:$id", array_keys($this->resolver->participants($competition)));
    }
    if (count($entrants) < 2) {
      throw new \InvalidArgumentException('Fáze potřebuje aspoň 2 týmy (zkontrolujte účastníky nebo „Postupuje ze skupiny“ v předchozí fázi).');
    }
    return $entrants;
  }

}
