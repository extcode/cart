<?php

declare(strict_types=1);

namespace Extcode\Cart\Domain\Repository\Order;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

class ItemRepository extends Repository
{
    protected $defaultOrderings = [
        'uid' => QueryInterface::ORDER_DESCENDING,
    ];

    /**
     * Find a order by a given orderNumber
     */
    public function findOneByOrderNumber(string $orderNumber): ?DomainObjectInterface
    {
        $query = $this->createQuery();

        $query->getQuerySettings()->setRespectStoragePage(false);
        $query->getQuerySettings()->setIgnoreEnableFields(true);
        $query->getQuerySettings()->setIncludeDeleted(true);
        $query->getQuerySettings()->setRespectSysLanguage(false);

        $query->matching($query->equals('order_number', $orderNumber));

        return $query->execute()->getFirst();
    }

    /**
     * @param array<string, mixed> $searchArguments
     *
     * @return QueryResultInterface<int, DomainObjectInterface>|list<DomainObjectInterface>
     */
    public function findAll(array $searchArguments = []): QueryResultInterface|array
    {
        $query = $this->createQuery();

        $and = $this->getFilterConstraints($searchArguments, $query);
        $and[] = $query->equals('deleted', 0);
        $constraint = $query->logicalAnd(...$and);

        $query->matching($constraint);

        return $query->execute();
    }

    protected function getFilterConstraints(array $searchArguments, QueryInterface $query): array
    {
        if (empty($searchArguments)) {
            return [];
        }

        $and = [];

        foreach ($searchArguments as $field => $value) {
            if (empty($value)) {
                continue;
            }

            switch ($field) {
                case 'customer':
                    $or = [
                        $query->like('billingAddress.firstName', '%' . $value . '%'),
                        $query->like('billingAddress.lastName', '%' . $value . '%'),
                        $query->like('billingAddress.company', '%' . $value . '%'),
                    ];

                    $and[] = $query->logicalOr(...$or);
                    break;
                case 'orderNumber':
                    $and[] = $query->like('orderNumber', $value);
                    break;
                case 'orderDateStart':
                    $and[] = $query->greaterThan('orderDate', strtotime((string) $value));
                    break;
                case 'orderDateEnd':
                    $and[] = $query->lessThan('orderDate', strtotime((string) $value) + 86400);
                    break;
                case 'invoiceNumber':
                    $and[] = $query->like('invoiceNumber', $value);
                    break;
                case 'invoiceDateStart':
                    $and[] = $query->greaterThan('invoiceDate', strtotime((string) $value));
                    break;
                case 'invoiceDateEnd':
                    $and[] = $query->lessThan('invoiceDate', strtotime((string) $value) + 86400);
                    break;
                case 'paymentStatus':
                    if ($value !== 'all') {
                        $and[] = $query->equals('payment.status', $value);
                    }
                    break;
                case 'shippingStatus':
                    if ($value !== 'all') {
                        $and[] = $query->equals('shipping.status', $value);
                    }
                    break;
                default:
            }
        }

        return $and;
    }
}
