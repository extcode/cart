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
 * Disabled by default, because shops update without expecting new output in
 * the product list of the cart, which their theme does not style yet.
 *
 * @internal
 */
final class ProductListFeatureToggle
{
    public const LINK_TO_DETAIL_PAGE = 'cart.linkProductToDetailPage';

    public const SHOW_IMAGE = 'cart.showProductImage';
}
