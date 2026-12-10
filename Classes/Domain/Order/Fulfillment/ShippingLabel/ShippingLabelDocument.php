<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\Cart\Domain\Order\Fulfillment\ShippingLabel\Carrier\LabelDocumentType;

/**
 * A stored document of a label without its content, which is loaded only for
 * the download.
 *
 * @internal
 */
final readonly class ShippingLabelDocument
{
    public function __construct(
        public int $shippingLabelUid,
        public LabelDocumentType $type,
        public string $mediaType,
        public string $title = '',
        public int $uid = 0,
    ) {
    }

    public function getFileExtension(): string
    {
        return match ($this->mediaType) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/svg+xml' => 'svg',
            'application/zpl', 'application/x-zpl' => 'zpl',
            default => 'txt',
        };
    }
}
