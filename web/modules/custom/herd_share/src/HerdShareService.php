<?php

namespace Drupal\herd_share;

use Dompdf\Dompdf;
use Dompdf\Options;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\commerce_recurring\Entity\SubscriptionInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use Drupal\file\FileInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\herd_share\Entity\HerdShareDocument;
use Drupal\profile\ProfileStorageInterface;
use Drupal\user\UserInterface;

/**
 * Builds, signs and keeps track of herd share paperwork.
 */
class HerdShareService {

  /**
   * UUID of the herd share product.
   */
  const PRODUCT_UUID = '8d66f141-4b15-4413-84fd-d84cd1754cf6';

  /**
   * Subscription states that need paperwork.
   */
  const OPEN_STATES = ['pending', 'trial', 'active'];

  /**
   * The documents every member signs.
   */
  const DOCUMENTS = [
    'agreement' => 'Bovine Agistment Agreement',
    'bill_of_sale' => 'Bovine Bill of Sale',
  ];

  /**
   * Herd details used until they are changed on the settings form.
   *
   * These live in state, not config, so a deployment does not revert them.
   */
  const DEFAULTS = [
    'total_shares' => 28,
    'cow_count' => 1,
    'share_price' => '15.00',
    'farm_phone' => '(469) 248-5703',
  ];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RendererInterface $renderer,
    protected StateInterface $state,
    protected DateFormatterInterface $dateFormatter,
    protected TimeInterface $time,
    protected FileRepositoryInterface $fileRepository,
    protected FileSystemInterface $fileSystem,
  ) {}

  /**
   * Returns a herd detail.
   */
  public function getSetting(string $name): mixed {
    return $this->state->get("herd_share.$name", self::DEFAULTS[$name]);
  }

  /**
   * Returns the number of shares in the herd.
   *
   * The variation's subscription limit wins where the capacity feature has set
   * one, so the paperwork and the sales cap cannot disagree.
   */
  public function getTotalShares(SubscriptionInterface $subscription): int {
    $variation = $subscription->getPurchasedEntity();
    if ($variation && $variation->hasField('field_subscription_limit') && !$variation->get('field_subscription_limit')->isEmpty()) {
      return (int) $variation->get('field_subscription_limit')->value;
    }
    return (int) $this->getSetting('total_shares');
  }

  /**
   * Whether a subscription is for herd shares.
   */
  public function isHerdShare(SubscriptionInterface $subscription): bool {
    $variation = $subscription->getPurchasedEntity();
    return $variation instanceof ProductVariationInterface && $variation->getProduct()?->uuid() === self::PRODUCT_UUID;
  }

  /**
   * Returns the herd share subscriptions that need paperwork.
   *
   * @return \Drupal\commerce_recurring\Entity\SubscriptionInterface[]
   *   The subscriptions, of one member or of everyone.
   */
  public function getOpenSubscriptions(?UserInterface $user = NULL): array {
    $storage = $this->entityTypeManager->getStorage('commerce_subscription');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('state', self::OPEN_STATES, 'IN')
      ->sort('subscription_id');
    if ($user) {
      $query->condition('uid', $user->id());
    }
    return array_filter($storage->loadMultiple($query->execute()), $this->isHerdShare(...));
  }

  /**
   * Returns a member's documents, newest first.
   *
   * @return \Drupal\herd_share\Entity\HerdShareDocument[]
   *   The documents.
   */
  public function getDocuments(int $uid): array {
    $storage = $this->entityTypeManager->getStorage('herd_share_document');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', $uid)
      ->sort('id', 'DESC')
      ->execute();
    return $storage->loadMultiple($ids);
  }

  /**
   * Returns where a subscription's paperwork stands.
   *
   * @return string
   *   "missing", "countersign" or "complete".
   */
  public function getStatus(SubscriptionInterface $subscription): string {
    $covered = [];
    $complete = TRUE;
    foreach ($this->getDocuments((int) $subscription->getCustomerId()) as $document) {
      $target = $document->get('subscription')->target_id;
      // An upload that names no subscription covers the ones that had already
      // started when it was signed, not shares bought later.
      $applies = $target
        ? (int) $target === (int) $subscription->id()
        : (int) $document->get('signed')->value >= (int) $subscription->getStartTime();
      if (!$applies) {
        continue;
      }
      $type = $document->get('doc_type')->value;
      foreach ($type === 'both' ? array_keys(self::DOCUMENTS) : [$type] as $key) {
        if (!isset($covered[$key])) {
          $covered[$key] = TRUE;
          $complete = $complete && $document->isComplete();
        }
      }
    }
    if (count($covered) < count(self::DOCUMENTS)) {
      return 'missing';
    }
    return $complete ? 'complete' : 'countersign';
  }

  /**
   * Returns what is known about the owner, for pre-filling.
   *
   * @return array
   *   The name, address_line1, address_line2, email and phone.
   */
  public function getOwnerDetails(SubscriptionInterface $subscription): array {
    $user = $subscription->getCustomer();
    $details = [
      'name' => '',
      'address_line1' => '',
      'address_line2' => '',
      'email' => (string) $user->getEmail(),
      'phone' => '',
    ];
    $profiles = $this->entityTypeManager->getStorage('profile');
    assert($profiles instanceof ProfileStorageInterface);
    $profile = $subscription->getInitialOrder()?->getBillingProfile()
      ?: $profiles->loadByUser($user, 'customer');
    if ($profile && $profile->hasField('address') && !$profile->get('address')->isEmpty()) {
      $address = $profile->get('address')->first()->getValue();
      $details['name'] = trim($address['given_name'] . ' ' . $address['family_name']);
      $details['address_line1'] = implode(', ', array_filter([$address['address_line1'], $address['address_line2']]));
      $details['address_line2'] = trim($address['locality'] . ', ' . $address['administrative_area'] . ' ' . $address['postal_code'], ', ');
    }
    return $details;
  }

  /**
   * Renders one document as a complete HTML page.
   *
   * @param string $type
   *   A key of self::DOCUMENTS.
   * @param \Drupal\commerce_recurring\Entity\SubscriptionInterface $subscription
   *   The subscription.
   * @param array $owner
   *   The owner details, as returned by getOwnerDetails().
   * @param int|null $signed
   *   When the owner signed electronically, or NULL for a copy to sign by
   *   hand.
   */
  public function renderHtml(string $type, SubscriptionInterface $subscription, array $owner, ?int $signed = NULL): string {
    $shares = (int) ceil((float) $subscription->getQuantity());
    $price = $subscription->getUnitPrice()->getNumber();
    $share_price = (string) $this->getSetting('share_price');
    $total = $this->getTotalShares($subscription);
    $format = fn (string $pattern) => $signed ? $this->dateFormatter->format($signed, 'custom', $pattern) : '';

    $variables = [
      'agreement_date' => $format('j'),
      'agreement_month' => $format('F'),
      'agreement_year' => $format('Y'),
      'owner_name' => $owner['name'],
      'owner_address_line1' => $owner['address_line1'],
      'owner_address_line2' => $owner['address_line2'],
      'owner_email' => $owner['email'],
      'owner_phone' => $owner['phone'],
      'shares' => $shares,
      'price_per_share_text' => $this->formatPriceText($price),
      'herd_share_fee_text' => $this->formatPriceText($share_price),
      'purchase_total_words' => $shares ? $this->amountInWords($shares * (float) $share_price) : '',
      'purchase_total' => $shares ? number_format($shares * (float) $share_price, 2) : '',
      'total_shares' => $total,
      'total_shares_words' => $this->numberToWords($total),
      'cow_count' => (int) $this->getSetting('cow_count'),
      'cow_count_words' => strtolower($this->numberToWords((int) $this->getSetting('cow_count'))),
      'farm_phone' => $this->getSetting('farm_phone'),
      'owner_signature' => $signed ? '/s/ ' . $owner['name'] : '',
      'owner_signature_date' => $format('n/j/Y'),
      // Filled in by countersign(). Typed text is escaped by Twig, so it can
      // never produce one of these comments.
      'agister_signature' => Markup::create('<!--agister:signature-->'),
      'agister_date' => Markup::create('<!--agister:date-->'),
      'agister_name' => Markup::create('<!--agister:name-->'),
    ];
    $build = ['#theme' => "herd_share_$type"];
    foreach ($variables as $key => $value) {
      $build["#$key"] = $value;
    }
    return (string) $this->renderer->renderInIsolation($build);
  }

  /**
   * A document with nothing filled in about the member, for the public.
   */
  public function renderBlank(string $type): string {
    $owner = array_fill_keys(['name', 'address_line1', 'address_line2', 'email', 'phone'], '');
    return $this->renderHtml($type, $this->sampleSubscription(0), $owner);
  }

  /**
   * A document as it looks once both have signed, with made-up details.
   */
  public function renderExample(string $type): string {
    $subscription = $this->sampleSubscription(2);
    $now = $this->time->getRequestTime();
    $html = $this->renderHtml($type, $subscription, [
      'name' => 'Jane Example',
      'address_line1' => '123 Sample Street',
      'address_line2' => 'Red Oak, TX 75154',
      'email' => 'jane@example.com',
      'phone' => '(555) 555-0100',
    ], $now);
    $banner = '<body><div style="text-align: center; color: #c00; font-weight: bold; font-size: 14pt;">EXAMPLE ONLY - NOT A SIGNED DOCUMENT</div>';
    return str_replace(
      ['<body>', '<!--agister:signature-->', '<!--agister:date-->', '<!--agister:name-->'],
      [$banner, '/s/ Farm Example', $this->dateFormatter->format($now, 'custom', 'n/j/Y'), 'Farm Example'],
      $html,
    );
  }

  /**
   * A subscription at today's price, to fill a template without a member.
   *
   * Never saved: it only carries the price and share count.
   */
  protected function sampleSubscription(int $quantity): SubscriptionInterface {
    $products = $this->entityTypeManager->getStorage('commerce_product')
      ->loadByProperties(['uuid' => self::PRODUCT_UUID]);
    $product = reset($products);
    $variation = $product instanceof ProductInterface ? $product->getDefaultVariation() : NULL;
    if (!$variation) {
      throw new \RuntimeException('The herd share product has no variation.');
    }
    $subscription = $this->entityTypeManager->getStorage('commerce_subscription')->create([
      'type' => 'product_variation',
      'purchased_entity' => $variation,
      'quantity' => $quantity,
      'unit_price' => $variation->getPrice(),
    ]);
    if (!$subscription instanceof SubscriptionInterface) {
      throw new \UnexpectedValueException('commerce_subscription storage returned an unexpected class.');
    }
    return $subscription;
  }

  /**
   * Turns a rendered page into a PDF.
   */
  public function toPdf(string $html): string {
    $options = new Options();
    $options->set('isHtml5ParserEnabled', TRUE);
    // Nothing in the documents is remote, so never fetch anything.
    $options->set('isRemoteEnabled', FALSE);
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('letter', 'portrait');
    $dompdf->render();
    return $dompdf->output();
  }

  /**
   * Records the member's electronic signature on both documents.
   *
   * @param \Drupal\commerce_recurring\Entity\SubscriptionInterface $subscription
   *   The subscription.
   * @param array $owner
   *   The owner details the member confirmed.
   * @param array $record
   *   Facts about the signing, such as the IP address.
   */
  public function sign(SubscriptionInterface $subscription, array $owner, array $record): void {
    $now = $this->time->getRequestTime();
    $uid = (int) $subscription->getCustomerId();
    $record += [
      'Signed by' => $owner['name'],
      'Account email' => $subscription->getCustomer()->getEmail(),
      'Signed at' => $this->dateFormatter->format($now, 'custom', 'n/j/Y g:i:s a T'),
    ];
    $trail = '<div class="page-break"><h2>Electronic signature record</h2><table>' . $this->recordRows('Member', $record) . '<!--agister:record--></table></div></body>';

    foreach (array_keys(self::DOCUMENTS) as $type) {
      $html = str_replace('</body>', $trail, $this->renderHtml($type, $subscription, $owner, $now));
      $document = $this->entityTypeManager->getStorage('herd_share_document')->create([
        'uid' => $uid,
        'subscription' => $subscription->id(),
        'doc_type' => $type,
        'method' => 'online',
        'signed' => $now,
        'html' => $html,
        'file' => $this->savePdf($html, $uid, $type),
      ]);
      if (!$document instanceof HerdShareDocument) {
        throw new \UnexpectedValueException('herd_share_document storage returned an unexpected class.');
      }
      $document->set('record', json_encode($record + ['Fingerprint' => $this->fingerprint($document)]))->save();
    }
  }

  /**
   * Whether the stored wording is still what the member signed.
   */
  public function isUnaltered(HerdShareDocument $document): bool {
    $record = json_decode((string) $document->get('record')->value, TRUE);
    return hash_equals($this->fingerprint($document), (string) ($record['Fingerprint'] ?? ''));
  }

  /**
   * A keyed hash of a document's wording and who it belongs to.
   *
   * The key is the site's hash salt, which is not in the database, so someone
   * who can only write to the database cannot make a matching one.
   */
  protected function fingerprint(HerdShareDocument $document): string {
    return hash_hmac('sha256', implode("\n", [
      $document->get('uid')->target_id,
      $document->get('subscription')->target_id,
      $document->get('doc_type')->value,
      $document->get('html')->value,
    ]), Settings::getHashSalt());
  }

  /**
   * Adds the farm's signature to a document the member signed online.
   *
   * The PDF is rebuilt from the stored wording, never from the current
   * template.
   */
  public function countersign(HerdShareDocument $document, string $name, AccountInterface $account, array $record): void {
    $now = $this->time->getRequestTime();
    $date = $this->dateFormatter->format($now, 'custom', 'n/j/Y');
    $safe = htmlspecialchars($name);
    $record += [
      'Signed by' => $name,
      'Account email' => $account->getEmail(),
      'Signed at' => $this->dateFormatter->format($now, 'custom', 'n/j/Y g:i:s a T'),
    ];
    if (!$this->isUnaltered($document)) {
      throw new \LogicException('Document ' . $document->id() . ' no longer matches what the member signed.');
    }
    // Never mark a document countersigned without a place for the signature.
    if (!str_contains($document->get('html')->value, '<!--agister:signature-->')) {
      throw new \LogicException('Document ' . $document->id() . ' has no signature line for McGreen Acres.');
    }
    $html = str_replace(
      [
        '<!--agister:signature-->',
        '<!--agister:date-->',
        '<!--agister:name-->',
        '<!--agister:record-->',
      ],
      [
        "/s/ $safe",
        $date,
        $safe,
        $this->recordRows('McGreen Acres', $record),
      ],
      $document->get('html')->value,
    );
    $document
      ->set('html', $html)
      ->set('countersigned', $now)
      ->set('countersigned_by', $account->id())
      // The member's details stay at the top level of the record.
      ->set('record', json_encode((json_decode((string) $document->get('record')->value, TRUE) ?: []) + ['Countersignature' => $record]))
      ->set('file', $this->savePdf($html, (int) $document->get('uid')->target_id, $document->get('doc_type')->value))
      ->save();
  }

  /**
   * Table rows for one party on the signature record page.
   */
  protected function recordRows(string $party, array $record): string {
    $rows = '<tr><th colspan="2">' . htmlspecialchars($party) . '</th></tr>';
    foreach ($record as $label => $value) {
      $rows .= '<tr><td>' . htmlspecialchars($label) . ':</td><td>' . htmlspecialchars((string) $value) . '</td></tr>';
    }
    return $rows;
  }

  /**
   * Writes a page as a PDF in the private file system.
   */
  protected function savePdf(string $html, int $uid, string $type): FileInterface {
    $directory = "private://herd-share/$uid";
    if (!$this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY)) {
      throw new \RuntimeException("Cannot create $directory.");
    }
    $name = str_replace('_', '-', $type) . '-' . date('Y-m-d', $this->time->getRequestTime()) . '.pdf';
    return $this->fileRepository->writeData($this->toPdf($html), "$directory/$name", FileExists::Rename);
  }

  /**
   * Formats a price like "Forty-Five Dollars ($45.00)".
   */
  public function formatPriceText(string|float $amount): string {
    return $this->amountInWords($amount) . ' ($' . number_format((float) $amount, 2) . ')';
  }

  /**
   * Spells an amount of money.
   */
  protected function amountInWords(string|float $amount): string {
    [$dollars, $cents] = explode('.', number_format((float) $amount, 2, '.', ''));
    $words = $this->numberToWords((int) $dollars) . ' Dollars';
    if ((int) $cents > 0) {
      $words .= ' and ' . $this->numberToWords((int) $cents) . ' Cents';
    }
    return $words;
  }

  /**
   * Spells a whole number up to 9,999.
   */
  protected function numberToWords(int $number): string {
    $ones = [
      'Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight',
      'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen',
      'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
    ];
    $tens = [
      2 => 'Twenty',
      3 => 'Thirty',
      4 => 'Forty',
      5 => 'Fifty',
      6 => 'Sixty',
      7 => 'Seventy',
      8 => 'Eighty',
      9 => 'Ninety',
    ];
    if ($number < 20) {
      return $ones[$number];
    }
    if ($number < 100) {
      return $tens[intdiv($number, 10)] . ($number % 10 ? '-' . $ones[$number % 10] : '');
    }
    if ($number < 1000) {
      return $ones[intdiv($number, 100)] . ' Hundred' . ($number % 100 ? ' ' . $this->numberToWords($number % 100) : '');
    }
    if ($number < 10000) {
      return $ones[intdiv($number, 1000)] . ' Thousand' . ($number % 1000 ? ' ' . $this->numberToWords($number % 1000) : '');
    }
    return (string) $number;
  }

}
