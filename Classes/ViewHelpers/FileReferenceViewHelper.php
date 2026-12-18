<?php

declare(strict_types=1);

namespace Extcode\Cart\ViewHelpers;

/*
 * This file is part of the package extcode/cart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * The cart keeps only the uid of the file reference in the session. The
 * reference may be deleted or hidden in the meantime, which must not break
 * the rendering of the cart like f:image would.
 */
final class FileReferenceViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function __construct(
        private readonly ResourceFactory $resourceFactory,
    ) {
    }

    public function initializeArguments(): void
    {
        $this->registerArgument('uid', 'int', 'uid of the file reference', true);
        $this->registerArgument('as', 'string', 'name of the variable holding the file reference', true);
    }

    public function render(): string
    {
        $uid = $this->arguments['uid'];
        $as = $this->arguments['as'];
        if (!is_numeric($uid) || !is_string($as)) {
            return '';
        }

        $fileReference = $this->findFileReference((int) $uid);
        if ($fileReference === null) {
            return '';
        }

        $variableProvider = $this->renderingContext?->getVariableProvider();
        if ($variableProvider === null) {
            return '';
        }

        $variableProvider->add($as, $fileReference);
        $content = $this->renderChildren();
        $variableProvider->remove($as);

        return is_scalar($content) ? (string) $content : '';
    }

    private function findFileReference(int $uid): ?FileReference
    {
        if ($uid <= 0) {
            return null;
        }

        try {
            return $this->resourceFactory->getFileReferenceObject($uid);
        } catch (ResourceDoesNotExistException) {
            return null;
        }
    }
}
