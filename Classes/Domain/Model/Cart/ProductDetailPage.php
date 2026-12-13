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

final readonly class ProductDetailPage implements JsonSerializable
{
    public const ADDITIONAL_KEY = 'detailPage';

    /**
     * @param array<string, mixed> $arguments query parameters including the plugin namespace,
     *                                        e.g. ['tx_cartproducts_showproduct' => ['product' => 5]]
     */
    public function __construct(
        private int $pageUid,
        private array $arguments = [],
    ) {
    }

    public static function fromAdditionals(AdditionalDataInterface $additionalData): ?self
    {
        $detailPage = CartAdditionals::get($additionalData, self::ADDITIONAL_KEY);

        return $detailPage instanceof self ? $detailPage : null;
    }

    public function addTo(AdditionalDataInterface $additionalData): void
    {
        CartAdditionals::set($additionalData, self::ADDITIONAL_KEY, $this);
    }

    public function getPageUid(): int
    {
        return $this->pageUid;
    }

    /**
     * @return array<string, mixed>
     */
    public function getArguments(): array
    {
        return $this->arguments;
    }

    /**
     * @return array{pageUid: int, arguments: array<string, mixed>}
     */
    public function jsonSerialize(): array
    {
        return [
            'pageUid' => $this->pageUid,
            'arguments' => $this->arguments,
        ];
    }
}
