<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Order\History;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use DateTimeImmutable;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;

/**
 * @internal
 */
final readonly class OrderChangeContextFactory
{
    public function __construct(
        private Context $context,
    ) {
    }

    /**
     * The source is backend, frontend or CLI, by default determined from the
     * request in $GLOBALS['TYPO3_REQUEST'].
     */
    public function fromRequest(?ServerRequestInterface $request = null, string $initiator = ''): OrderChangeContext
    {
        $request ??= $GLOBALS['TYPO3_REQUEST'] ?? null;

        return $this->withSource(
            OrderChangeSource::fromRequest($request instanceof ServerRequestInterface ? $request : null),
            $initiator
        );
    }

    /**
     * For a source which can not be determined from the request, e.g.
     * OrderChangeSource::Api for the notification of a payment provider.
     */
    public function withSource(OrderChangeSource $source, string $initiator = ''): OrderChangeContext
    {
        $date = $this->context->getPropertyFromAspect('date', 'full');
        $backendUserUid = $this->context->getPropertyFromAspect('backend.user', 'id', 0);

        return new OrderChangeContext(
            $source,
            $date instanceof DateTimeImmutable ? $date : new DateTimeImmutable(),
            is_int($backendUserUid) ? $backendUserUid : 0,
            $initiator,
        );
    }
}
