<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection\EventSubscriber;

use Drupal\commerce_cart\CartManagerInterface;
use Drupal\commerce_cart\Event\CartEntityAddEvent;
use Drupal\commerce_cart\Event\CartEvents;
use Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface;
use Drupal\commerce_cart_redirection\Event\RedirectUrlEvent;
use Drupal\commerce_cart_redirection\RedirectionRuleMatcherInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\RedirectCommand;
use Drupal\Core\EventSubscriber\MainContentViewSubscriber;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\Token;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects add to cart requests that match a redirection rule.
 */
class CommerceCartRedirectionSubscriber implements EventSubscriberInterface {

  /**
   * CartEventSubscriber constructor.
   *
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   * @param \Drupal\Core\Routing\RouteProviderInterface $routeProvider
   *   The route provider.
   * @param \Drupal\commerce_cart_redirection\RedirectionRuleMatcherInterface $ruleMatcher
   *   The redirection rule matcher.
   * @param \Drupal\commerce_cart\CartManagerInterface $cartManager
   *   The cart manager.
   * @param \Drupal\Core\Utility\Token $token
   *   The token service.
   * @param \Symfony\Component\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher.
   * @param \Psr\Log\LoggerInterface $logger
   *   The module's logger channel.
   */
  public function __construct(
    protected RequestStack $requestStack,
    protected RouteProviderInterface $routeProvider,
    protected RedirectionRuleMatcherInterface $ruleMatcher,
    protected CartManagerInterface $cartManager,
    protected Token $token,
    protected EventDispatcherInterface $eventDispatcher,
    protected LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      CartEvents::CART_ENTITY_ADD => 'tryRedirect',
      // Run after core's RedirectResponseSubscriber (priority 0) so the
      // rule's redirect wins over e.g. a ?destination query parameter.
      // Overriding the requested destination is the module's whole purpose,
      // so this is intentional.
      KernelEvents::RESPONSE => ['checkRedirectIssued', -10],
    ];
  }

  /**
   * Conditionally skip cart and send user to an alternative location.
   *
   * If the added item matches an enabled redirection rule then redirect.
   *
   * @param \Drupal\commerce_cart\Event\CartEntityAddEvent $event
   *   The add to cart event.
   */
  public function tryRedirect(CartEntityAddEvent $event): void {
    $request = $this->requestStack->getCurrentRequest();
    // There is nothing to redirect when the item is added outside of an
    // HTTP request, e.g. by a drush command, a queue worker or a migration
    // calling the cart manager.
    if (!$request) {
      return;
    }

    $rule = $this->ruleMatcher->getMatchingRule($event->getOrderItem());
    if (!$rule) {
      return;
    }

    if ($rule->shouldClearCart()) {
      $this->clearCartAndAdd($event);
    }
    // Let other modules alter the redirect URL or cancel the redirect by
    // setting the URL to an empty string.
    $url_event = new RedirectUrlEvent($this->getRedirectionUrl($rule, $event), $rule, $event);
    $this->eventDispatcher->dispatch($url_event);
    $redirection_url = $url_event->getUrl();
    if ($redirection_url === '') {
      return;
    }
    $request->attributes->set('commerce_cart_redirection_url', $redirection_url);
  }

  /**
   * Checks if a redirect url was set and sets the event response if possible.
   *
   * Redirects to the provided url if there is one. Requests that expect a
   * non-HTML response keep their response and get the URL as a header.
   *
   * @param \Symfony\Component\HttpKernel\Event\ResponseEvent $event
   *   The response event.
   */
  public function checkRedirectIssued(ResponseEvent $event): void {
    $request = $event->getRequest();
    $redirect_url = $request->attributes->get('commerce_cart_redirection_url');
    if (!isset($redirect_url)) {
      return;
    }

    // Decoupled cart adds (e.g. JSON:API or REST) expect a serialized
    // response: replacing it with an HTML redirect would hand the client an
    // unexpected document, since HTTP clients follow redirects
    // transparently. Advertise the resolved URL in a header instead, so a
    // headless front end can choose to honor the store's redirect policy.
    if ($request->getRequestFormat() !== 'html') {
      $event->getResponse()->headers->set('X-Commerce-Cart-Redirect', $redirect_url);
      return;
    }

    // Ajax add to cart submissions can not use a normal redirect response:
    // the browser would follow it transparently and hand the resulting HTML
    // to the ajax framework, so nothing visible would happen. Issue a
    // redirect command instead, which makes the browser navigate.
    if ($request->isXmlHttpRequest() || $request->query->get(MainContentViewSubscriber::WRAPPER_FORMAT) === 'drupal_ajax') {
      $response = new AjaxResponse();
      $response->addCommand(new RedirectCommand($redirect_url));
      $event->setResponse($response);
    }
    else {
      $event->setResponse(new RedirectResponse($redirect_url));
    }
  }

  /**
   * Clear the existing content of the cart and add the new item.
   *
   * If the item being added already exists in the cart this will set the
   * quantity in the cart to the quantity in the current request.
   *
   * @param \Drupal\commerce_cart\Event\CartEntityAddEvent $event
   *   The add to cart event.
   */
  protected function clearCartAndAdd(CartEntityAddEvent $event): void {
    $cart = $event->getCart();
    $current_order_item = $event->getOrderItem();
    foreach ($cart->getItems() as $order_item) {
      if ($current_order_item->id() !== $order_item->id()) {
        // Remove through the cart manager so that other modules are told
        // about the removal, e.g. to release stock reservations. The cart
        // itself is saved by the cart manager after this event has run.
        $this->cartManager->removeOrderItem($cart, $order_item, FALSE);
      }
      else {
        $current_order_item->setQuantity($event->getQuantity())->save();
      }
    }

    // Drop the adjustments along with the items they were calculated for.
    // Adjustments that still apply to the remaining item (promotions, tax,
    // fees) are recalculated by the order refresh on the cart save that
    // follows this event; adjustments added outside an order processor do
    // not survive, matching what happens when their items are removed from
    // the cart page.
    $cart->setAdjustments([]);
  }

  /**
   * Get the url that we redirect to after add to cart event.
   *
   * @param \Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface $rule
   *   The redirection rule that matched the added item.
   * @param \Drupal\commerce_cart\Event\CartEntityAddEvent $event
   *   The add to cart event.
   *
   * @return string
   *   The url to redirect to.
   */
  protected function getRedirectionUrl(RedirectionRuleInterface $rule, CartEntityAddEvent $event): string {
    switch ($rule->getRedirectTarget()) {
      case 'other':
        // Replace tokens like [current-page:url] first, then accept only
        // absolute external urls or local paths starting with '/'. Anything
        // else would be resolved by the browser relative to the submitted
        // form's path and end up somewhere unintended. Invalid urls fall
        // back to the checkout redirect.
        $custom_url = $rule->getRedirectCustomUrl();
        if ($custom_url !== '') {
          $had_tokens = (bool) $this->token->scan($custom_url);
          $raw_is_external = UrlHelper::isExternal($custom_url);
          // replacePlain(): replace() would HTML-escape the token values,
          // turning e.g. the "&" of a query string into "&amp;".
          $custom_url = $this->token->replacePlain($custom_url, $this->getTokenData($event), ['clear' => TRUE], new BubbleableMetadata());
          $valid = UrlHelper::isExternal($custom_url)
            ? UrlHelper::isValid($custom_url, TRUE)
            : str_starts_with($custom_url, '/');
          // Guard against an open redirect: tokens such as
          // [current-page:query:*] resolve from the incoming request, so a
          // crafted link could turn a local url into an external one. A
          // token-resolved url may only leave the site when the configured
          // url was already external before replacement; otherwise the
          // resolved external url must point back at this site, which keeps
          // the documented [current-page:url] use case working.
          if ($valid && $had_tokens && !$raw_is_external && UrlHelper::isExternal($custom_url)) {
            $request = $this->requestStack->getCurrentRequest();
            try {
              $valid = UrlHelper::externalIsLocal($custom_url, $request->getSchemeAndHttpHost() . $request->getBasePath());
            }
            catch (\InvalidArgumentException $e) {
              $valid = FALSE;
            }
          }
          if ($valid) {
            // Local paths are relative to the Drupal root: prefix the base
            // path for sites installed in a subdirectory, unless a token
            // (e.g. [current-page:url:relative]) already included it.
            $base_path = $this->requestStack->getCurrentRequest()->getBasePath();
            if ($base_path !== '' && !UrlHelper::isExternal($custom_url) && !str_starts_with($custom_url, $base_path . '/')) {
              $custom_url = $base_path . $custom_url;
            }
            return $custom_url;
          }
        }
        $this->logger->warning('The custom URL "@url" of cart redirection rule %rule is not an absolute external URL or a local path starting with "/" after token replacement, or tokens resolved to an external site. Redirecting to the checkout instead (or to the front page when no checkout route exists).', [
          '@url' => $custom_url,
          '%rule' => $rule->id(),
        ]);
        return $this->getCheckoutUrl($event);

      case 'cart':
        return Url::fromRoute('commerce_cart.page')->toString();

      case 'checkout':
      default:
        return $this->getCheckoutUrl($event);
    }
  }

  /**
   * Gets the token data for the item being added to the cart.
   *
   * Makes the order item, the purchased entity and, for product variations,
   * the product available to tokens in the custom redirect url.
   *
   * @param \Drupal\commerce_cart\Event\CartEntityAddEvent $event
   *   The add to cart event.
   *
   * @return array
   *   The token data, keyed by token type.
   */
  protected function getTokenData(CartEntityAddEvent $event): array {
    $order_item = $event->getOrderItem();
    $data = [
      'commerce_order_item' => $order_item,
    ];
    $purchased_entity = $order_item->getPurchasedEntity();
    if ($purchased_entity) {
      $data[$purchased_entity->getEntityTypeId()] = $purchased_entity;
      if ($purchased_entity instanceof ProductVariationInterface && $purchased_entity->getProduct()) {
        $data['commerce_product'] = $purchased_entity->getProduct();
      }
    }
    return $data;
  }

  /**
   * Get the url of the checkout form for the cart, or a fallback.
   *
   * Since the hard dependency on the commerce_checkout module has been
   * removed in order to be compatible with any module that provides its own
   * checkout, e.g. BigCommerce, we can not guarantee that the checkout route
   * exists. If it does not, the home page is used so we always end up
   * somewhere.
   *
   * @param \Drupal\commerce_cart\Event\CartEntityAddEvent $event
   *   The add to cart event.
   *
   * @return string
   *   The checkout url, or the front page url when there is no checkout.
   */
  protected function getCheckoutUrl(CartEntityAddEvent $event): string {
    if (count($this->routeProvider->getRoutesByNames(['commerce_checkout.form'])) === 1) {
      return Url::fromRoute('commerce_checkout.form', [
        'commerce_order' => $event->getCart()->id(),
      ])->toString();
    }
    return Url::fromRoute('<front>')->toString();
  }

}
