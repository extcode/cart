<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Model\Cart;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use JsonSerializable;

final readonly class ProductImage implements JsonSerializable
{
    public const ADDITIONAL_KEY = 'image';

    public function __construct(
        private int $fileReferenceUid,
    ) {
    }

    public static function fromAdditionals(AdditionalDataInterface $additionalData): ?self
    {
        $productImage = CartAdditionals::get($additionalData, self::ADDITIONAL_KEY);

        return $productImage instanceof self ? $productImage : null;
    }

    public function addTo(AdditionalDataInterface $additionalData): void
    {
        CartAdditionals::set($additionalData, self::ADDITIONAL_KEY, $this);
    }

    public function getFileReferenceUid(): int
    {
        return $this->fileReferenceUid;
    }

    /**
     * @return array{fileReferenceUid: int}
     */
    public function jsonSerialize(): array
    {
        return [
            'fileReferenceUid' => $this->fileReferenceUid,
        ];
    }
}
