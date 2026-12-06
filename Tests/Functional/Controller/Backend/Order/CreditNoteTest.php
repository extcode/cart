<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Controller\Backend\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Codappix\Typo3PhpDatasets\PhpDataSet;
use Extcode\Cart\Domain\Order\Fulfillment\FeatureToggle as FulfillmentFeatureToggle;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\Status\PaymentStatus;
use Extcode\Cart\Domain\Order\Status\ShippingStatus;
use PHPUnit\Framework\Attributes\Test;

/**
 * Generates credit notes of refunds with the buttons of the backend module,
 * like a click of an editor does.
 */
final class CreditNoteTest extends AbstractOrderStatusTestCase
{
    private const CREDIT_NOTE_CREATE_ROUTE = 'cart_cart_orders.Backend\Order\CreditNote_create';

    private const CREDIT_NOTE_DOWNLOAD_ROUTE = 'cart_cart_orders.Backend\Order\CreditNote_download';

    private const REFUND_TABLE_NAME = 'tx_cart_domain_model_order_refund';

    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'features' => [
                FulfillmentFeatureToggle::NAME => true,
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrder(1, PaymentStatus::PARTIALLY_REFUNDED, ShippingStatus::SHIPPED);
        $this->setInvoiceNumber('I-1');
        (new PhpDataSet())->import([
            self::REFUND_TABLE_NAME => [
                ['uid' => 5, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'status' => RefundStatus::REFUNDED, 'gross' => '11.90', 'net' => '10.00'],
                ['uid' => 6, 'pid' => self::ORDER_STORAGE_PID, 'item' => 1, 'status' => RefundStatus::FAILED, 'gross' => '5.00', 'net' => '4.20'],
            ],
        ]);
    }

    #[Test]
    public function aRefundOffersToGenerateItsCreditNoteButAFailedRefundDoesNot(): void
    {
        $html = (string) self::dispatchShowAction(1)->getBody();

        self::assertStringContainsString('name="creditNote-5"', $html);
        self::assertStringNotContainsString('name="creditNote-6"', $html);
        self::assertStringNotContainsString('Download credit note', $html, 'There is no PDF yet.');
    }

    #[Test]
    public function theButtonGeneratesTheCreditNoteNumber(): void
    {
        self::submitForm((string) self::dispatchShowAction(1)->getBody(), 'creditNote-5', self::CREDIT_NOTE_CREATE_ROUTE, []);

        self::assertSame('1', $this->fetchCreditNoteNumber(5));
        $html = (string) self::dispatchShowAction(1)->getBody();
        self::assertStringContainsString('The credit note number is 1, but no PDF was generated.', $html);
    }

    #[Test]
    public function withoutInvoiceNumberTheCreditNoteIsRefused(): void
    {
        $this->setInvoiceNumber('');

        self::submitForm((string) self::dispatchShowAction(1)->getBody(), 'creditNote-5', self::CREDIT_NOTE_CREATE_ROUTE, []);

        self::assertSame('', $this->fetchCreditNoteNumber(5));
        self::assertStringContainsString(
            'The credit note references the invoice, but the order has no invoice number yet.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function aRefundOfAnotherOrderGetsNoCreditNote(): void
    {
        $this->createOrder(2, PaymentStatus::PAID, ShippingStatus::OPEN);
        (new PhpDataSet())->import([
            self::REFUND_TABLE_NAME => [
                ['uid' => 9, 'pid' => self::ORDER_STORAGE_PID, 'item' => 2, 'status' => RefundStatus::REFUNDED],
            ],
        ]);

        self::dispatchRequestWithQueryParameters(
            ['id' => self::ORDER_STORAGE_PID, 'orderItem' => 1, 'refund' => 9],
            self::CREDIT_NOTE_CREATE_ROUTE,
            []
        );

        self::assertSame('', $this->fetchCreditNoteNumber(9));
        self::assertStringContainsString(
            'The refund does not belong to this order, nothing was changed.',
            (string) self::dispatchShowAction(1)->getBody()
        );
    }

    #[Test]
    public function theDownloadOfARefundWithoutPdfShowsAMessage(): void
    {
        $response = self::dispatchRequestWithQueryParameters(
            ['id' => self::ORDER_STORAGE_PID, 'orderItem' => 1, 'refund' => 5],
            self::CREDIT_NOTE_DOWNLOAD_ROUTE
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('The refund has no credit note PDF.', (string) self::dispatchShowAction(1)->getBody());
    }

    private function setInvoiceNumber(string $invoiceNumber): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)
            ->update(self::ORDER_ITEM_TABLE_NAME, ['invoice_number' => $invoiceNumber], ['uid' => 1])
        ;
    }

    private function fetchCreditNoteNumber(int $refundUid): mixed
    {
        return $this->getConnectionPool()->getConnectionForTable(self::REFUND_TABLE_NAME)
            ->select(['credit_note_number'], self::REFUND_TABLE_NAME, ['uid' => $refundUid])
            ->fetchOne()
        ;
    }
}
