<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * The type decides what a document is used for, e.g. an email to the
 * customer may attach the label and show the QR code inline.
 *
 * @internal
 */
enum LabelDocumentType: string
{
    case Label = 'label';

    case QrCode = 'qr_code';

    case CustomsDeclaration = 'customs_declaration';

    case CashOnDelivery = 'cash_on_delivery';

    case Other = 'other';
}
