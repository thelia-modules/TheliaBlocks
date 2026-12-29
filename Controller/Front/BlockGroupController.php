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

namespace TheliaBlocks\Controller\Front;

use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Controller\Front\BaseFrontController;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\SecurityContext;
use Thelia\Model\Lang;
use TheliaBlocks\Controller\Admin\Support\LegacyBlockGroupSerializer;
use TheliaBlocks\Model\BlockGroup;
use TheliaBlocks\Model\BlockGroupI18nQuery;
use TheliaBlocks\Model\BlockGroupQuery;
use TheliaBlocks\TheliaBlocks;

/**
 * Backwards-compatibility shim for the legacy `/open_api/block_group` GET
 * endpoints (front, public) still consumed by integrations relying on the
 * pre-AP4 contract.
 *
 * The canonical API lives under `/api/front/block_groups` (AP 4.3).
 */
#[Route('/open_api/block_group', name: 'theliablocks_legacy_block_group_front')]
final class BlockGroupController extends BaseFrontController
{
    #[Route('', name: '_get', methods: ['GET'])]
    public function getBlockGroup(Request $request, SecurityContext $securityContext): JsonResponse
    {
        $blockGroupQuery = BlockGroupQuery::create();

        if (null !== $id = $request->attributes->get('id', $request->query->get('id', $request->request->get('id')))) {
            $blockGroupQuery->filterById((int) $id);
        }

        if (null !== $slug = $request->attributes->get('slug', $request->query->get('slug', $request->request->get('slug')))) {
            $blockGroupQuery->filterBySlug($slug);
        }

        $this->filterByVisibility($blockGroupQuery, $request, $securityContext);

        $blockGroup = $blockGroupQuery->findOne();

        if (null === $blockGroup) {
            return $this->legacyJson(null, 404);
        }

        $locale = $request->attributes->get('locale', $request->query->get('locale', $request->request->get('locale')));
        $payload = LegacyBlockGroupSerializer::toArray($blockGroup, $locale);

        if (empty($payload['jsonContent'])) {
            $fallbackLocale = $this->resolveFallbackLocale($payload['locales'] ?? [], $locale);

            if (null !== $fallbackLocale) {
                $fallbackI18n = BlockGroupI18nQuery::create()
                    ->filterById($blockGroup->getId())
                    ->filterByLocale($fallbackLocale)
                    ->findOne();

                if (null !== $fallbackI18n) {
                    $payload['jsonContent'] = $fallbackI18n->getJsonContent();
                }
            }
        }

        return $this->legacyJson($payload);
    }

    #[Route('/list', name: '_list', methods: ['GET'])]
    public function getBlockGroups(Request $request, SecurityContext $securityContext): JsonResponse
    {
        $blockGroupQuery = BlockGroupQuery::create();

        if (null !== $limit = $request->attributes->get('limit', $request->query->get('limit', $request->request->get('limit')))) {
            $blockGroupQuery->limit((int) $limit);
        }

        if (null !== $offset = $request->attributes->get('offset', $request->query->get('offset', $request->request->get('offset')))) {
            $blockGroupQuery->offset((int) $offset);
        }

        if (null !== $title = $request->attributes->get('title', $request->query->get('title', $request->request->get('title')))) {
            $blockGroupQuery
                ->useBlockGroupI18nQuery()
                ->filterByTitle('%'.$title.'%', Criteria::LIKE)
                ->endUse();
        }

        if (null !== $itemType = $request->attributes->get('itemType', $request->query->get('itemType', $request->request->get('itemType')))) {
            $itemBlockGroupQuery = $blockGroupQuery->useItemBlockGroupQuery()
                ->filterByItemType($itemType);

            if (null !== $itemId = $request->attributes->get('itemId', $request->query->get('itemId', $request->request->get('itemId')))) {
                $itemBlockGroupQuery->filterByItemId((int) $itemId);
            }

            $itemBlockGroupQuery->endUse();
        }

        $this->filterByVisibility($blockGroupQuery, $request, $securityContext);

        $order = $request->attributes->get('order', $request->query->get('order', $request->request->get('order')));
        $blockGroupQuery->orderById('id' === $order ? Criteria::ASC : Criteria::DESC);

        $blockGroups = $blockGroupQuery->find();
        $locale = $request->attributes->get('locale', $request->query->get('locale', $request->request->get('locale')));

        $payload = array_map(
            static fn (BlockGroup $blockGroup): array => LegacyBlockGroupSerializer::toArray($blockGroup, $locale),
            iterator_to_array($blockGroups),
        );

        return $this->legacyJson($payload);
    }

    /**
     * The editor lists every block group through these endpoints; anybody else gets the visible ones only.
     */
    private function filterByVisibility(BlockGroupQuery $blockGroupQuery, Request $request, SecurityContext $securityContext): void
    {
        if (!$securityContext->isGranted(['ADMIN'], [], [TheliaBlocks::getModuleCode()], [AccessManager::VIEW])) {
            $blockGroupQuery->filterByVisible(1);
        }

        $visibleParam = $request->attributes->get('visible', $request->query->get('visible', $request->request->get('visible')));
        if (null !== $visibleParam) {
            $blockGroupQuery->filterByVisible((bool) json_decode(strtolower((string) $visibleParam)));
        }
    }

    /**
     * @param array<int, string> $availableLocales
     */
    private function resolveFallbackLocale(array $availableLocales, ?string $requestLocale): ?string
    {
        if ([] === $availableLocales) {
            return null;
        }

        if (null !== $requestLocale && \in_array($requestLocale, $availableLocales, true)) {
            return null;
        }

        $defaultLocale = Lang::getDefaultLanguage()->getLocale();

        if (\in_array($defaultLocale, $availableLocales, true)) {
            return $defaultLocale;
        }

        return $availableLocales[0];
    }

    private function legacyJson(mixed $data, int $status = 200): JsonResponse
    {
        $response = (new JsonResponse())->setContent(json_encode($data));
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->setStatusCode($status);

        return $response;
    }
}
