<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Model\Cart;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * @internal
 */
final class CartAdditionals
{
    public const KEY = 'tx_cart';

    public static function get(AdditionalDataInterface $additionalData, string $key): mixed
    {
        return self::getAll($additionalData)[$key] ?? null;
    }

    public static function set(AdditionalDataInterface $additionalData, string $key, mixed $value): void
    {
        $cartAdditionals = self::getAll($additionalData);
        $cartAdditionals[$key] = $value;

        $additionalData->setAdditional(self::KEY, $cartAdditionals);
    }

    /**
     * @return array<mixed>
     */
    private static function getAll(AdditionalDataInterface $additionalData): array
    {
        $cartAdditionals = $additionalData->getAdditionals()[self::KEY] ?? null;

        return is_array($cartAdditionals) ? $cartAdditionals : [];
    }
}
