<?php

namespace Drupal\commerce_product\Entity;

use Drupal\commerce\Entity\CommerceBundleEntityBase;
use Drupal\entity\BundleFieldDefinition;
use Drupal\field\Entity\FieldStorageConfig;

/**
 * Defines the product type entity class.
 *
 * @ConfigEntityType(
 *   id = "commerce_product_type",
 *   label = @Translation("Product type"),
 *   label_collection = @Translation("Product types"),
 *   label_singular = @Translation("product type"),
 *   label_plural = @Translation("product types"),
 *   label_count = @PluralTranslation(
 *     singular = "@count product type",
 *     plural = "@count product types",
 *   ),
 *   handlers = {
 *     "access" = "Drupal\commerce\CommerceBundleAccessControlHandler",
 *     "list_builder" = "Drupal\commerce_product\ProductTypeListBuilder",
 *     "form" = {
 *       "add" = "Drupal\commerce_product\Form\ProductTypeForm",
 *       "edit" = "Drupal\commerce_product\Form\ProductTypeForm",
 *       "duplicate" = "Drupal\commerce_product\Form\ProductTypeForm",
 *       "delete" = "Drupal\commerce\Form\CommerceBundleEntityDeleteFormBase"
 *     },
 *     "local_task_provider" = {
 *       "default" = "Drupal\entity\Menu\DefaultEntityLocalTaskProvider",
 *     },
 *     "route_provider" = {
 *       "default" = "Drupal\entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *   },
 *   config_prefix = "commerce_product_type",
 *   admin_permission = "administer commerce_product_type",
 *   bundle_of = "commerce_product",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "label",
 *     "uuid" = "uuid"
 *   },
 *   config_export = {
 *     "id",
 *     "label",
 *     "description",
 *     "variationTypes",
 *     "multipleVariations",
 *     "injectVariationFields",
 *     "traits",
 *     "locked",
 *   },
 *   links = {
 *     "add-form" = "/admin/commerce/config/product-types/add",
 *     "edit-form" = "/admin/commerce/config/product-types/{commerce_product_type}/edit",
 *     "duplicate-form" = "/admin/commerce/config/product-types/{commerce_product_type}/duplicate",
 *     "delete-form" = "/admin/commerce/config/product-types/{commerce_product_type}/delete",
 *     "collection" = "/admin/commerce/config/product-types"
 *   }
 * )
 */
class ProductType extends CommerceBundleEntityBase implements ProductTypeInterface {

  /**
   * The product type description.
   *
   * @var string
   */
  protected $description = '';

  /**
   * The variation type IDs.
   *
   * @var array
   */
  protected $variationTypes = [];

  /**
   * Whether products of this type can have multiple variations.
   *
   * @var bool
   */
  protected $multipleVariations = TRUE;

  /**
   * Whether variation fields should be injected.
   *
   * @var bool
   */
  protected $injectVariationFields = TRUE;

  /**
   * {@inheritdoc}
   */
  public function getDescription() : string {
    return $this->description;
  }

  /**
   * {@inheritdoc}
   */
  public function setDescription($description) : ProductTypeInterface {
    $this->description = $description;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getVariationTypeIds() : array {
    return array_filter($this->variationTypes ?? []);
  }

  /**
   * {@inheritdoc}
   */
  public function setVariationTypeIds(array $variation_type_ids) : ProductTypeInterface {
    $this->variationTypes = $variation_type_ids;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function allowsMultipleVariations() : bool {
    return $this->multipleVariations;
  }

  /**
   * {@inheritdoc}
   */
  public function setMultipleVariations(bool $multiple_variations) : ProductTypeInterface {
    $this->multipleVariations = $multiple_variations;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function shouldInjectVariationFields() : bool {
    return $this->injectVariationFields;
  }

  /**
   * {@inheritdoc}
   */
  public function setInjectVariationFields(bool $inject) : ProductTypeInterface {
    $this->injectVariationFields = $inject;
    return $this;
  }

  /**
   * Adds the default body field to a product type.
   *
   * @param \Drupal\commerce_product\Entity\ProductTypeInterface $product_type
   *   The product type.
   * @param string $label
   *   (optional) The label for the body instance. Defaults to 'Body'.
   */
  public static function addBodyField(ProductTypeInterface $product_type, string $label = 'Body'): void {
    // Sites installed before Commerce 4.x have a text_with_summary body field
    // storage, which the new field must match.
    $field_storage = FieldStorageConfig::loadByName('commerce_product', 'body');
    $type = $field_storage ? $field_storage->getType() : 'text_long';
    $field_definition = BundleFieldDefinition::create($type)
      ->setTargetEntityTypeId('commerce_product')
      ->setTargetBundle($product_type->id())
      ->setName('body')
      ->setLabel($label)
      ->setTranslatable(TRUE)
      ->setDisplayOptions('form', [
        'type' => $type === 'text_with_summary' ? 'text_textarea_with_summary' : 'text_textarea',
        'weight' => 1,
      ])
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'text_default',
      ]);
    if ($type === 'text_with_summary') {
      $field_definition->setSetting('display_summary', FALSE);
    }

    \Drupal::service('commerce.configurable_field_manager')->createField($field_definition, FALSE);
  }

}
