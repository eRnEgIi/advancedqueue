<?php

namespace Drupal\advancedqueue;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;

/**
 * Modifies the language manager service.
 */
class AdvancedQueueServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container) {
    // Overrides language_manager class to test domain language negotiation.
    $queue_service_definition = $container->getDefinition('queue');
    $queue_service_definition->setClass('Drupal\advancedqueue\AdvancedQueueFactory');
  }
}

