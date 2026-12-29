<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TheliaBlocks\Api\Extension;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use Propel\Runtime\ActiveQuery\ModelCriteria;
use Thelia\Api\Bridge\Propel\Extension\QueryCollectionExtensionInterface;
use Thelia\Api\Bridge\Propel\Extension\QueryItemExtensionInterface;
use TheliaBlocks\Model\BlockGroupQuery;

/**
 * The storefront operations only answer with the visible block groups.
 */
final readonly class VisibleBlockGroupExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function applyToCollection(ModelCriteria $query, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->hideHiddenGroups($query, $operation);
    }

    public function applyToItem(ModelCriteria $query, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->hideHiddenGroups($query, $operation);
    }

    private function hideHiddenGroups(ModelCriteria $query, ?Operation $operation): void
    {
        if ($query instanceof BlockGroupQuery
            && $operation instanceof HttpOperation
            && str_starts_with((string) $operation->getUriTemplate(), '/front/')) {
            $query->filterByVisible(1);
        }
    }
}
