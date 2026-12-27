<?php

namespace Drupal\herd_share\Controller;

use Drupal\commerce_recurring\Entity\SubscriptionInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Link;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\herd_share\HerdShareService;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The member's paperwork page, the staff list and the pre-filled copies.
 */
class PaperworkController extends ControllerBase {

  public function __construct(
    protected HerdShareService $herdShare,
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('herd_share.agreement_service'),
      $container->get('date.formatter'),
    );
  }

  /**
   * Sends the current user to their own page, for links in email.
   */
  public function mine() {
    $user = $this->entityTypeManager()->getStorage('user')->load($this->currentUser()->id());
    if (!$this->herdShare->getOpenSubscriptions($user) && !$this->herdShare->getDocuments((int) $user->id())) {
      $this->messenger()->addStatus($this->t('There is no herd share paperwork on your account yet.'));
      return $this->redirect('entity.user.canonical', ['user' => $user->id()]);
    }
    return $this->redirect('herd_share.member', ['user' => $user->id()]);
  }

  /**
   * Access to a member's page: the member or staff, when there is something.
   */
  public function memberAccess(UserInterface $user, AccountInterface $account) {
    $staff = $account->hasPermission('administer herd share paperwork');
    $own = (int) $account->id() === (int) $user->id();
    // Staff can always open someone else's page, even once it is empty, so
    // removing a wrong upload does not leave them locked out of it.
    $relevant = ($staff && !$own)
      || ($own && ($this->herdShare->getOpenSubscriptions($user) || $this->herdShare->getDocuments((int) $user->id())));
    return AccessResult::allowedIf($relevant)
      ->cachePerUser()
      ->addCacheTags(['commerce_subscription_list', 'herd_share_document_list']);
  }

  /**
   * Access to a pre-filled copy.
   */
  public function copyAccess(UserInterface $user, SubscriptionInterface $commerce_subscription, AccountInterface $account) {
    $allowed = (int) $commerce_subscription->getCustomerId() === (int) $user->id()
      && $this->herdShare->isHerdShare($commerce_subscription)
      && ((int) $account->id() === (int) $user->id() || $account->hasPermission('administer herd share paperwork'));
    return AccessResult::allowedIf($allowed)->setCacheMaxAge(0);
  }

  /**
   * A pre-filled, unsigned PDF to print.
   */
  public function copy(UserInterface $user, SubscriptionInterface $commerce_subscription, string $type) {
    $html = $this->herdShare->renderHtml($type, $commerce_subscription, $this->herdShare->getOwnerDetails($commerce_subscription));
    return $this->pdf($html, str_replace('_', '-', $type));
  }

  /**
   * The blank document anyone can read, always from the current template.
   */
  public function blank(string $type): Response {
    $html = $this->herdShare->renderBlank($type);
    // Keyed on the page itself, so a changed template or price is a new PDF.
    $cid = 'herd_share:blank:' . hash('sha256', $html);
    $cached = $this->cache('default')->get($cid);
    $pdf = $cached ? $cached->data : $this->herdShare->toPdf($html);
    if (!$cached) {
      $this->cache('default')->set($cid, $pdf);
    }
    $name = str_replace('_', '-', $type);
    return new Response($pdf, 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => "inline; filename=\"mcgreen-acres-herd-share-$name.pdf\"",
      'Cache-Control' => 'no-cache',
    ]);
  }

  /**
   * A filled-out example to look at or show a member.
   */
  public function example(string $type) {
    return $this->pdf($this->herdShare->renderExample($type), 'example-' . str_replace('_', '-', $type));
  }

  /**
   * Shows a page as a PDF in the browser.
   */
  protected function pdf(string $html, string $name): Response {
    return new Response($this->herdShare->toPdf($html), 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => "inline; filename=\"$name.pdf\"",
      'Cache-Control' => 'private, no-store',
    ]);
  }

  /**
   * A member's paperwork.
   */
  public function member(UserInterface $user) {
    $staff = $this->currentUser()->hasPermission('administer herd share paperwork');
    $own = (int) $this->currentUser()->id() === (int) $user->id();
    $rows = [];
    foreach ($this->herdShare->getOpenSubscriptions($user) as $subscription) {
      $status = $this->herdShare->getStatus($subscription);
      $links = [];
      $route = ['user' => $user->id(), 'commerce_subscription' => $subscription->id()];
      if ($status === 'missing' && $own) {
        $links['sign'] = [
          'title' => $this->t('Review and sign online'),
          'url' => Url::fromRoute('herd_share.sign', $route),
        ];
      }
      if ($status !== 'complete') {
        foreach (HerdShareService::DOCUMENTS as $type => $label) {
          $links[$type] = [
            'title' => $this->t('Print @document', ['@document' => $label]),
            'url' => Url::fromRoute('herd_share.copy', $route + ['type' => $type]),
          ];
        }
      }
      $rows[] = [
        $this->shares($subscription),
        $this->statusLabel($status),
        ['data' => ['#type' => 'operations', '#links' => $links]],
      ];
    }

    $files = [];
    foreach ($this->herdShare->getDocuments((int) $user->id()) as $document) {
      $file = $document->get('file')->entity;
      if (!$file instanceof FileInterface) {
        continue;
      }
      $type = $document->get('doc_type')->value;
      $signed = $document->get('signed')->value;
      $row = [
        Link::fromTextAndUrl(
          HerdShareService::DOCUMENTS[$type] ?? $this->t('Agreement and Bill of Sale'),
          Url::fromUri(\Drupal::service('file_url_generator')->generateAbsoluteString($file->getFileUri())),
        ),
        $signed ? $this->dateFormatter->format($signed, 'custom', 'n/j/Y') : '',
        $document->isComplete() ? $this->t('Signed by both') : $this->t('Waiting for McGreen Acres to countersign'),
      ];
      if ($staff) {
        $links = [];
        if ($document->access('update')) {
          $params = ['herd_share_document' => $document->id()];
          $links['edit'] = [
            'title' => $this->t('Edit'),
            'url' => Url::fromRoute('herd_share.document_edit', $params),
          ];
          $links['delete'] = [
            'title' => $this->t('Delete'),
            'url' => Url::fromRoute('herd_share.document_delete', $params),
          ];
        }
        $row[] = ['data' => ['#type' => 'operations', '#links' => $links]];
      }
      $files[] = $row;
    }

    $build = [
      '#cache' => ['max-age' => 0],
      'todo' => [
        '#type' => 'table',
        '#caption' => $this->t('Your herd shares'),
        '#header' => [$this->t('Shares'), $this->t('Paperwork'), $this->t('Actions')],
        '#rows' => $rows,
        '#empty' => $this->t('No active herd share.'),
      ],
      'files' => [
        '#type' => 'table',
        '#caption' => $this->t('Signed documents'),
        '#header' => array_merge(
          [$this->t('Document'), $this->t('Signed'), $this->t('Status')],
          $staff ? [$this->t('Actions')] : [],
        ),
        '#rows' => $files,
        '#empty' => $this->t('Nothing on file yet.'),
      ],
    ];
    if ($staff) {
      $build['upload'] = [
        '#type' => 'link',
        '#title' => $this->t('Upload a signed copy'),
        '#url' => Url::fromRoute('herd_share.upload', ['user' => $user->id()]),
        '#attributes' => ['class' => ['button']],
      ];
    }
    return $build;
  }

  /**
   * Every open herd share and where its paperwork stands.
   */
  public function overview() {
    $rows = [];
    $order = ['countersign' => 0, 'missing' => 1, 'complete' => 2];
    foreach ($this->herdShare->getOpenSubscriptions() as $subscription) {
      $user = $subscription->getCustomer();
      $status = $this->herdShare->getStatus($subscription);
      $links = [];
      if ($status === 'countersign') {
        $links['countersign'] = [
          'title' => $this->t('Countersign'),
          'url' => Url::fromRoute('herd_share.countersign', ['commerce_subscription' => $subscription->id()]),
        ];
      }
      if ($status === 'missing') {
        $links['request'] = [
          'title' => $this->t('Email signing request'),
          'url' => Url::fromRoute('herd_share.request', ['commerce_subscription' => $subscription->id()]),
        ];
      }
      $links['view'] = [
        'title' => $this->t('Documents'),
        'url' => Url::fromRoute('herd_share.member', ['user' => $user->id()]),
      ];
      $links['upload'] = [
        'title' => $this->t('Upload signed copy'),
        'url' => Url::fromRoute('herd_share.upload', ['user' => $user->id()], [
          'query' => ['subscription' => $subscription->id()],
        ]),
      ];
      $rows[] = [
        'sort' => $order[$status],
        'data' => [
          $user->getDisplayName(),
          $user->getEmail(),
          $this->shares($subscription),
          $this->statusLabel($status),
          $this->requested($subscription),
          ['data' => ['#type' => 'operations', '#links' => $links]],
        ],
      ];
    }
    usort($rows, fn ($a, $b) => $a['sort'] <=> $b['sort']);
    $examples = [];
    foreach (HerdShareService::DOCUMENTS as $type => $label) {
      $examples[] = Link::createFromRoute(
        $this->t('@document, filled out', ['@document' => $label]),
        'herd_share.example',
        ['type' => $type],
        ['attributes' => ['target' => '_blank']],
      )->toRenderable();
    }
    return [
      '#cache' => ['max-age' => 0],
      'link' => [
        '#type' => 'item',
        '#title' => $this->t('Signing link to send members'),
        '#plain_text' => Url::fromRoute('herd_share.paperwork')->setAbsolute()->toString(),
        '#description' => $this->t('The same link works for everyone. They log in and see only their own paperwork.'),
        // Only forms default this, and theming warns without it.
        '#description_display' => 'after',
      ],
      'examples' => [
        '#theme' => 'item_list',
        '#title' => $this->t('Examples'),
        '#items' => $examples,
      ],
      'members' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Member'),
          $this->t('Email'),
          $this->t('Shares'),
          $this->t('Paperwork'),
          $this->t('Last asked'),
          $this->t('Actions'),
        ],
        '#rows' => array_column($rows, 'data'),
        '#empty' => $this->t('No open herd shares.'),
      ],
    ];
  }

  /**
   * When a member was last emailed about a subscription.
   */
  protected function requested(SubscriptionInterface $subscription): string {
    $time = $this->state()->get('herd_share.requested.' . $subscription->id());
    return $time ? $this->dateFormatter->format($time, 'custom', 'n/j/Y') : '';
  }

  /**
   * The share count of a subscription.
   */
  protected function shares(SubscriptionInterface $subscription): int {
    return (int) ceil((float) $subscription->getQuantity());
  }

  /**
   * A status in words.
   */
  protected function statusLabel(string $status) {
    return match ($status) {
      'missing' => $this->t('Not signed'),
      'countersign' => $this->t('Needs countersignature'),
      'complete' => $this->t('Complete'),
    };
  }

}
