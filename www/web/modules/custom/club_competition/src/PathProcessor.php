<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\PathProcessor\InboundPathProcessorInterface;
use Drupal\Core\PathProcessor\OutboundPathProcessorInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Symfony\Component\HttpFoundation\Request;

/**
 * Čitelné adresy turnajů z názvu, jako u aktualit.
 *
 *   /turnaje/24578-jarni-turnaj                     ↔ /turnaje/24578
 *   /turnaje/24578-jarni-turnaj/zakladni-skupiny/a  ↔ /turnaje/24578/3/a
 *
 * Turnaj se pozná podle čísla, takže po přejmenování fungují i staré odkazy.
 */
final class PathProcessor implements InboundPathProcessorInterface, OutboundPathProcessorInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  public function processInbound($path, Request $request): string {
    if (!preg_match('#^/turnaje/(\d+)(?:-[^/]*)?(?:/([^/]+))?(/[a-z])?/?$#', $path, $m)) {
      return $path;
    }
    $out = '/turnaje/' . $m[1];
    if (!empty($m[2])) {
      // Neznámý název fáze projde beze změny a skončí jako 404.
      $stage = array_search($m[2], $this->stageSlugs((int) $m[1]), TRUE);
      $out .= '/' . ($stage === FALSE ? $m[2] : $stage);
    }
    return $out . ($m[3] ?? '');
  }

  public function processOutbound($path, &$options = [], ?Request $request = NULL, ?BubbleableMetadata $bubbleable_metadata = NULL): string {
    if (!preg_match('#^/turnaje/(\d+)(?:/(\d+)(/[a-z])?)?$#', $path, $m)) {
      return $path;
    }
    $competition = $this->entityTypeManager->getStorage('club_competition')->load($m[1]);
    if (!$competition) {
      return $path;
    }
    $bubbleable_metadata?->addCacheableDependency($competition);
    $out = '/turnaje/' . $m[1] . '-' . self::slug((string) $competition->label(), 'turnaj');
    if (!empty($m[2])) {
      $bubbleable_metadata?->addCacheTags(['club_competition_stage_list']);
      $out .= '/' . ($this->stageSlugs((int) $m[1])[$m[2]] ?? $m[2]);
    }
    return $out . ($m[3] ?? '');
  }

  /**
   * „Základní skupiny“ → „zakladni-skupiny“.
   */
  public static function slug(string $text, string $fallback): string {
    $text = \Drupal::transliteration()->transliterate($text, 'cs');
    $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
    return $text === '' ? $fallback : $text;
  }

  /**
   * Názvy fází turnaje v adrese [ID => slug]; shodné názvy dostanou ID.
   */
  private function stageSlugs(int $competition): array {
    $storage = $this->entityTypeManager->getStorage('club_competition_stage');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('competition', $competition)->sort('weight')->sort('id')->execute();
    $slugs = [];
    foreach ($storage->loadMultiple($ids) as $id => $stage) {
      $slug = self::slug((string) $stage->label(), 'faze');
      $slugs[$id] = in_array($slug, $slugs, TRUE) || ctype_digit($slug) ? $slug . '-' . $id : $slug;
    }
    return $slugs;
  }

}
