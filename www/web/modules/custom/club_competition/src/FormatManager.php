<?php

declare(strict_types=1);

namespace Drupal\club_competition;

use Drupal\club_competition\Attribute\CompetitionFormat;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;

/**
 * Pluginy formátů fází (src/Plugin/CompetitionFormat v libovolném modulu).
 */
final class FormatManager extends DefaultPluginManager {

  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    parent::__construct('Plugin/CompetitionFormat', $namespaces, $module_handler, FormatInterface::class, CompetitionFormat::class);
    $this->alterInfo('club_competition_format_info');
    $this->setCacheBackend($cache_backend, 'club_competition_format');
  }

  public function format(string $id): FormatInterface {
    return $this->createInstance($id);
  }

}
