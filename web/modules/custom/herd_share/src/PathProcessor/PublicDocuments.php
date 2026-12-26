<?php

namespace Drupal\herd_share\PathProcessor;

use Drupal\Core\PathProcessor\InboundPathProcessorInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Serves the public agreement addresses from the current templates.
 */
class PublicDocuments implements InboundPathProcessorInterface {

  const PATHS = [
    '/herd-share/agreement' => '/herd-share/blank/agreement',
    '/herd-share/bill-of-sale' => '/herd-share/blank/bill_of_sale',
  ];

  /**
   * {@inheritdoc}
   */
  public function processInbound($path, Request $request) {
    return self::PATHS[strtolower($path)] ?? $path;
  }

}
