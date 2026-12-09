<?php

declare(strict_types=1);

namespace Extcode\Cart\Tests\Functional\Domain\Order\Fulfillment\Refund;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Closure;
use Codappix\Typo3PhpDatasets\PhpDataSet;
use Codappix\Typo3PhpDatasets\TestingFramework;
use DateTimeImmutable;
use Extcode\Cart\Domain\Model\Order\Item;
use Extcode\Cart\Domain\Order\Document\DocumentSubject;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNoteGenerationOutcome;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNoteGenerationResult;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNoteGenerationService;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\CreditNotePdfRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\Refund;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLine;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundLineType;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundRepository;
use Extcode\Cart\Domain\Order\Fulfillment\Refund\RefundStatus;
use Extcode\Cart\Domain\Order\History\OrderChange;
use Extcode\Cart\Domain\Order\History\OrderChangeRepository;
use Extcode\Cart\Domain\Order\History\OrderChangeSource;
use Extcode\Cart\Domain\Order\History\OrderChangeType;
use Extcode\Cart\Event\Document\GenerateDocumentEvent;
use Extcode\Cart\EventListener\Order\Create\CreditNoteNumber;
use Extcode\Cart\Tests\Functional\Domain\Order\History\OrderChangeContextTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(CreditNoteGenerationService::class)]
#[CoversClass(CreditNoteGenerationResult::class)]
#[CoversClass(CreditNoteNumber::class)]
#[CoversClass(CreditNotePdfRepository::class)]
final class CreditNoteGenerationServiceTest extends FunctionalTestCase
{
    use OrderChangeContextTrait;

    use TestingFramework;

    private const ORDER_ITEM_TABLE_NAME = 'tx_cart_domain_model_order_item';

    protected array $testExtensionsToLoad = [
        'extcode/cart',
    ];

    private CreditNoteGenerationService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importPHPDataSet(__DIR__ . '/../../../../../Fixtures/BaseDatabase.php');
        $this->importPHPDataSet(__DIR__ . '/../Fixtures/OrderForRefunds.php');
        $this->getConnectionPool()->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)
            ->update(self::ORDER_ITEM_TABLE_NAME, ['invoice_number' => 'I-1', 'cart_pid' => 7], ['uid' => 1])
        ;

        GeneralUtility::makeInstance(Context::class)->setAspect(
            'date',
            new DateTimeAspect(new DateTimeImmutable('2026-12-06 10:30:00'))
        );

        $subject = $this->get(CreditNoteGenerationService::class);
        self::assertInstanceOf(CreditNoteGenerationService::class, $subject);
        $this->subject = $subject;
    }

    #[Test]
    public function generatesTheCreditNoteNumberAndDateAndWritesTheHistory(): void
    {
        $refund = $this->addRefund(RefundStatus::REFUNDED);

        $result = $this->subject->generate($refund, $this->findOrderItem(), context: $this->createOrderChangeContext(OrderChangeSource::Api, 'erp_sync'));

        self::assertSame(CreditNoteGenerationOutcome::Generated, $result->outcome);
        self::assertTrue($result->isNumberGenerated);
        self::assertFalse($result->isPdfGenerated, 'Without a document extension no PDF is generated.');
        $storedRefund = $this->findRefund($refund->uid);
        self::assertSame('1', $storedRefund->creditNoteNumber);
        self::assertSame('2026-12-06', $storedRefund->creditNoteDate?->format('Y-m-d'));
        self::assertEquals($storedRefund, $result->refund);

        $orderChanges = $this->findOrderChanges();
        self::assertCount(1, $orderChanges);
        self::assertSame(OrderChangeType::CREDIT_NOTE, $orderChanges[0]->type);
        self::assertSame('', $orderChanges[0]->oldValue);
        self::assertSame('1', $orderChanges[0]->newValue);
        self::assertSame('refund:' . $refund->uid, $orderChanges[0]->subject);
        self::assertSame('erp_sync', $orderChanges[0]->initiator);
    }

    #[Test]
    public function generatingAgainKeepsTheNumberAndTheNextRefundGetsTheNextNumber(): void
    {
        $refund = $this->addRefund(RefundStatus::PENDING);
        $otherRefund = $this->addRefund(RefundStatus::REFUNDED);

        $this->subject->generate($refund, $this->findOrderItem());
        $result = $this->subject->generate($this->findRefund($refund->uid), $this->findOrderItem());
        $this->subject->generate($otherRefund, $this->findOrderItem());

        self::assertFalse($result->isNumberGenerated);
        self::assertSame('1', $this->findRefund($refund->uid)->creditNoteNumber);
        self::assertSame('2', $this->findRefund($otherRefund->uid)->creditNoteNumber);
        self::assertSame('1', $this->findOrderChanges()[1]->oldValue, 'The second generation of the first refund keeps its number.');
    }

    #[Test]
    public function anEnteredNumberIsKeptAndGetsADateWithoutCountingTheNumberRange(): void
    {
        $refund = $this->addRefund(RefundStatus::REFUNDED, 'CN-2026-7');
        $otherRefund = $this->addRefund(RefundStatus::REFUNDED);

        $this->subject->generate($refund, $this->findOrderItem());
        $this->subject->generate($otherRefund, $this->findOrderItem());

        $storedRefund = $this->findRefund($refund->uid);
        self::assertSame('CN-2026-7', $storedRefund->creditNoteNumber);
        self::assertSame('2026-12-06', $storedRefund->creditNoteDate?->format('Y-m-d'));
        self::assertSame('1', $this->findRefund($otherRefund->uid)->creditNoteNumber);
    }

    #[Test]
    public function aFailedRefundGetsNoCreditNote(): void
    {
        $refund = $this->addRefund(RefundStatus::FAILED);

        $result = $this->subject->generate($refund, $this->findOrderItem());

        self::assertSame(CreditNoteGenerationOutcome::RefundFailed, $result->outcome);
        self::assertSame('', $this->findRefund($refund->uid)->creditNoteNumber);
        self::assertSame([], $this->findOrderChanges());
    }

    #[Test]
    public function anOrderWithoutInvoiceNumberGetsNoCreditNote(): void
    {
        $this->getConnectionPool()->getConnectionForTable(self::ORDER_ITEM_TABLE_NAME)
            ->update(self::ORDER_ITEM_TABLE_NAME, ['invoice_number' => ''], ['uid' => 1])
        ;
        $refund = $this->addRefund(RefundStatus::REFUNDED);

        $result = $this->subject->generate($refund, $this->findOrderItem());

        self::assertSame(CreditNoteGenerationOutcome::NoInvoiceNumber, $result->outcome);
        self::assertSame('', $this->findRefund($refund->uid)->creditNoteNumber);
    }

    #[Test]
    public function aDocumentExtensionGetsTheRefundAndAttachesThePdfToIt(): void
    {
        (new PhpDataSet())->import([
            'sys_file_storage' => [
                [
                    'uid' => 1,
                    'name' => 'fileadmin',
                    'driver' => 'Local',
                    'is_default' => 1,
                    'is_online' => 1,
                    'is_browsable' => 1,
                    'is_public' => 1,
                    'is_writable' => 1,
                    'configuration' => '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="basePath"><value index="vDEF">fileadmin/</value></field><field index="pathType"><value index="vDEF">relative</value></field><field index="caseSensitive"><value index="vDEF">1</value></field></language></sheet></data></T3FlexForms>',
                ],
            ],
        ]);
        $refund = $this->addRefund(RefundStatus::REFUNDED);
        $documentSubjects = [];
        $this->addEventListener(GenerateDocumentEvent::class, function (GenerateDocumentEvent $event) use (&$documentSubjects): void {
            $documentSubject = $event->getDocumentSubject();
            $documentSubjects[] = $documentSubject;
            if (!$documentSubject instanceof Refund) {
                return;
            }
            $storageRepository = $this->get(StorageRepository::class);
            self::assertInstanceOf(StorageRepository::class, $storageRepository);
            $storage = $storageRepository->findByUid(1);
            self::assertNotNull($storage);
            $file = $storage->getRootLevelFolder()->createFile('credit-note-' . $documentSubject->getDocumentNumber() . '.pdf');
            $file->setContents('%PDF-1.4');
            $creditNotePdfRepository = $this->get(CreditNotePdfRepository::class);
            self::assertInstanceOf(CreditNotePdfRepository::class, $creditNotePdfRepository);
            $creditNotePdfRepository->add($documentSubject, $file);
        });

        $result = $this->subject->generate($refund, $this->findOrderItem());

        self::assertTrue($result->isPdfGenerated);
        self::assertCount(1, $documentSubjects);
        self::assertInstanceOf(DocumentSubject::class, $documentSubjects[0]);
        self::assertSame('creditNote', $documentSubjects[0]->getDocumentType());
        self::assertSame('1', $documentSubjects[0]->getDocumentNumber(), 'The document is generated with the generated number.');
        $creditNotePdfRepository = $this->get(CreditNotePdfRepository::class);
        self::assertInstanceOf(CreditNotePdfRepository::class, $creditNotePdfRepository);
        $creditNotePdfs = $creditNotePdfRepository->findByRefund($refund);
        self::assertCount(1, $creditNotePdfs);
        self::assertSame('credit-note-1.pdf', $creditNotePdfs[0]->getName());
        self::assertSame('%PDF-1.4', $creditNotePdfs[0]->getContents());
    }

    #[Test]
    public function generateThrowsAnExceptionForARefundOfAnotherOrder(): void
    {
        $refund = $this->addRefund(RefundStatus::REFUNDED);
        $persistenceManager = $this->get(PersistenceManager::class);
        self::assertInstanceOf(PersistenceManager::class, $persistenceManager);
        $orderItemOfAnotherOrder = $persistenceManager->getObjectByIdentifier(2, Item::class);
        self::assertInstanceOf(Item::class, $orderItemOfAnotherOrder);

        $this->expectExceptionObject(new InvalidArgumentException('A credit note is generated for a stored refund of the given order.', 1796700002));

        $this->subject->generate($refund, $orderItemOfAnotherOrder);
    }

    private function addRefund(string $status, string $creditNoteNumber = ''): Refund
    {
        $refundRepository = $this->get(RefundRepository::class);
        self::assertInstanceOf(RefundRepository::class, $refundRepository);

        return $this->findRefund($refundRepository->add(new Refund(
            orderItemUid: 1,
            status: $status,
            lines: [new RefundLine(RefundLineType::Free, 11.90, 10.00, 1.90, 1, 'Goodwill')],
            creditNoteNumber: $creditNoteNumber,
        )));
    }

    private function findRefund(int $refundUid): Refund
    {
        $refundRepository = $this->get(RefundRepository::class);
        self::assertInstanceOf(RefundRepository::class, $refundRepository);
        $refund = $refundRepository->findByUid($refundUid);
        self::assertInstanceOf(Refund::class, $refund);

        return $refund;
    }

    private function findOrderItem(): Item
    {
        $persistenceManager = $this->get(PersistenceManager::class);
        self::assertInstanceOf(PersistenceManager::class, $persistenceManager);
        $persistenceManager->clearState();
        $orderItem = $persistenceManager->getObjectByIdentifier(1, Item::class);
        self::assertInstanceOf(Item::class, $orderItem);

        return $orderItem;
    }

    /**
     * @return list<OrderChange> the oldest first
     */
    private function findOrderChanges(): array
    {
        $orderChangeRepository = $this->get(OrderChangeRepository::class);
        self::assertInstanceOf(OrderChangeRepository::class, $orderChangeRepository);

        return array_reverse($orderChangeRepository->findByOrderItem(1));
    }

    private function addEventListener(string $eventClass, Closure $listener): void
    {
        $container = $this->getContainer();
        assert($container instanceof Container);

        $identifier = 'cart-test--event-listener--' . md5($eventClass);
        $container->set($identifier, $listener);
        GeneralUtility::makeInstance(ListenerProvider::class)->addListener($eventClass, $identifier);
    }
}
