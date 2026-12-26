<?php

declare(strict_types=1);

namespace Drupal\commerce_email\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the email event plugin attribute.
 *
 * Plugin namespace: Plugin\Commerce\EmailEvent.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class CommerceEmailEvent extends Plugin {

  /**
   * Constructs a CommerceEmailEvent attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The email event label.
   * @param string $entity_type
   *   The email event entity type ID.
   *   This is the entity type ID of the entity the event is fired for.
   *   For example: 'commerce_order'.
   * @param string|null $event_name
   *   (optional) The Symfony event name.
   *   For example: 'commerce_order.place.post_transition'. Usually omitted
   *   only when a deriver provides it for each derivative.
   * @param int $priority
   *   (optional) The Symfony event priority. Defaults to 0.
   * @param string|null $provider
   *   (optional) The module that must be installed for this event to be
   *   available, when it differs from the module defining the plugin.
   *   For example: 'commerce_checkout'.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $label,
    public readonly string $entity_type,
    public readonly ?string $event_name = NULL,
    public readonly int $priority = 0,
    ?string $provider = NULL,
    public readonly ?string $deriver = NULL,
  ) {
    if ($provider !== NULL) {
      $this->setProvider($provider);
    }
  }

}
