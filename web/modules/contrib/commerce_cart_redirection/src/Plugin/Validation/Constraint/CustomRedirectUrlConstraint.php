<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Validates the custom redirect URL of a cart redirection rule.
 *
 * The constraint sits on the redirect_custom_url key of the rule config
 * schema and reads the sibling redirect_target key: the URL is only
 * required, and only checked, when the rule redirects to "other".
 *
 * @Constraint(
 *   id = "CommerceCartRedirectionCustomUrl",
 *   label = @Translation("Custom redirect URL", context = "Validation"),
 *   type = "string"
 * )
 */
#[Constraint(
  id: 'CommerceCartRedirectionCustomUrl',
  label: new TranslatableMarkup('Custom redirect URL', [], ['context' => 'Validation']),
  type: 'string',
)]
class CustomRedirectUrlConstraint extends SymfonyConstraint {

  /**
   * The violation message for an empty URL.
   *
   * @var string
   */
  public string $requiredMessage = 'A custom URL is required when redirecting to "Other".';

  /**
   * The violation message for an invalid external URL.
   *
   * @var string
   */
  public string $externalMessage = 'The custom URL is not a valid external URL.';

  /**
   * The violation message for a local URL without a leading slash.
   *
   * @var string
   */
  public string $localMessage = 'A local custom URL must start with a "/", otherwise the browser would resolve it relative to the page the product was added from.';

}
