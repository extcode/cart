<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Model\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Extbase\Attribute\ORM\Lazy;
use TYPO3\CMS\Extbase\Attribute\Validate;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

class Product extends AbstractEntity
{
    #[Lazy]
    protected Item|LazyLoadingProxy $item;

    protected int $productId = 0;

    protected string $productType = '';

    /**
     * BeVariantInterface::getId() of the ordered backend variant, empty for a product without backend variants.
     */
    protected string $beVariantIdentifier = '';

    #[Validate(validator: 'NotEmpty')]
    protected string $sku = '';

    #[Validate(validator: 'NotEmpty')]
    protected string $title = '';

    #[Validate(validator: 'NotEmpty')]
    protected int $count = 0;

    #[Validate(validator: 'NotEmpty')]
    protected float $price = 0.0;

    #[Validate(validator: 'NotEmpty')]
    protected float $discount = 0.0;

    #[Validate(validator: 'NotEmpty')]
    protected float $gross = 0.0;

    #[Validate(validator: 'NotEmpty')]
    protected float $net = 0.0;

    #[Validate(validator: 'NotEmpty')]
    protected TaxClass $taxClass;

    #[Validate(validator: 'NotEmpty')]
    protected float $tax = 0.0;

    protected string $additionalData = '';

    protected bool $shippable = true;

    protected bool $cancelable = true;

    protected bool $returnable = true;

    /**
     * @var ObjectStorage<ProductAdditional>
     */
    protected ObjectStorage $productAdditional;

    /**
     * @var string don't remove, it's necessary for extbase database mapping
     */
    protected string $additional = '';

    public function __construct()
    {
        $this->initStorageObjects();
    }

    public function getItem(): ?Item
    {
        if ($this->item instanceof LazyLoadingProxy) {
            $this->item->_loadRealInstance();
        }

        return $this->item;
    }

    public function getProductId(): int
    {
        return $this->productId;
    }

    public function setProductId(int $productId): void
    {
        $this->productId = $productId;
    }

    /**
     * @internal
     */
    public function getBeVariantIdentifier(): string
    {
        return $this->beVariantIdentifier;
    }

    /**
     * @internal
     */
    public function setBeVariantIdentifier(string $beVariantIdentifier): void
    {
        $this->beVariantIdentifier = $beVariantIdentifier;
    }

    public function getProductType(): string
    {
        return $this->productType;
    }

    public function setProductType(string $productType): void
    {
        $this->productType = $productType;
    }

    public function getAdditionalData(): string
    {
        return $this->additionalData;
    }

    public function setAdditionalData(string $additionalData): void
    {
        $this->additionalData = $additionalData;
    }

    public function getCount(): int
    {
        return $this->count;
    }

    public function setCount(int $count): void
    {
        $this->count = $count;
    }

    public function setPrice(float $price): void
    {
        $this->price = $price;
    }

    public function getPrice(): float
    {
        return $this->price;
    }

    public function setDiscount(float $discount): void
    {
        $this->discount = $discount;
    }

    public function getDiscount(): float
    {
        return $this->discount;
    }

    public function setGross(float $gross): void
    {
        $this->gross = $gross;
    }

    public function getGross(): float
    {
        return $this->gross;
    }

    public function setNet(float $net): void
    {
        $this->net = $net;
    }

    public function getNet(): float
    {
        return $this->net;
    }

    public function setSku(string $sku): void
    {
        $this->sku = $sku;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getTaxClass(): ?TaxClass
    {
        return $this->taxClass;
    }

    public function setTaxClass(TaxClass $taxClass): void
    {
        $this->taxClass = $taxClass;
    }

    public function getTax(): float
    {
        return $this->tax;
    }

    public function setTax(float $tax): void
    {
        $this->tax = $tax;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function isShippable(): bool
    {
        return $this->shippable;
    }

    /**
     * Set once when the order is persisted, see BeforePersistOrderProductEvent.
     */
    public function setShippable(bool $shippable): void
    {
        $this->shippable = $shippable;
    }

    public function isCancelable(): bool
    {
        return $this->cancelable;
    }

    /**
     * Set once when the order is persisted, see BeforePersistOrderProductEvent.
     */
    public function setCancelable(bool $cancelable): void
    {
        $this->cancelable = $cancelable;
    }

    public function isReturnable(): bool
    {
        return $this->returnable;
    }

    /**
     * Set once when the order is persisted, see BeforePersistOrderProductEvent.
     */
    public function setReturnable(bool $returnable): void
    {
        $this->returnable = $returnable;
    }

    public function addProductAdditional(ProductAdditional $productAdditional): void
    {
        $this->productAdditional->attach($productAdditional);
    }

    public function removeProductAdditional(ProductAdditional $productAdditional): void
    {
        $this->productAdditional->detach($productAdditional);
    }

    /**
     * @return ObjectStorage<ProductAdditional>
     */
    public function getProductAdditional(): ObjectStorage
    {
        return $this->productAdditional;
    }

    /**
     * @param ObjectStorage<ProductAdditional> $productAdditional
     */
    public function setProductAdditional(ObjectStorage $productAdditional): void
    {
        $this->productAdditional = $productAdditional;
    }

    public function getAdditional(): array
    {
        if ($this->additional) {
            return json_decode($this->additional, true);
        }

        return [];
    }

    public function setAdditional(array $additional): void
    {
        $this->additional = json_encode($additional);
    }

    protected function initStorageObjects(): void
    {
        $this->productAdditional = new ObjectStorage();
    }
}
