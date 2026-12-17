<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection\Plugin\Validation\Constraint;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\Core\Utility\Token;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Validates the CommerceCartRedirectionCustomUrl constraint.
 */
class CustomRedirectUrlConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(protected Token $token) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static($container->get('token'));
  }

  /**
   * {@inheritdoc}
   */
  public function validate($value, Constraint $constraint): void {
    assert($constraint instanceof CustomRedirectUrlConstraint);
    if ($value === NULL) {
      $value = '';
    }
    if (!is_string($value)) {
      throw new UnexpectedTypeException($value, 'string');
    }

    $object = $this->context->getObject();
    $parent = $object instanceof TypedDataInterface ? $object->getParent() : NULL;
    if ($parent === NULL || $parent->get('redirect_target')->getValue() !== 'other') {
      return;
    }

    $value = trim($value);
    if ($value === '') {
      $this->context->addViolation($constraint->requiredMessage);
    }
    elseif ($this->token->scan($value)) {
      // Urls containing tokens can only be checked after the tokens have
      // been replaced at redirect time, where invalid results fall back to
      // the checkout redirect, so only token free urls are validated.
      return;
    }
    elseif (UrlHelper::isExternal($value)) {
      if (!UrlHelper::isValid($value, TRUE)) {
        $this->context->addViolation($constraint->externalMessage);
      }
    }
    elseif (!str_starts_with($value, '/')) {
      $this->context->addViolation($constraint->localMessage);
    }
  }

}
