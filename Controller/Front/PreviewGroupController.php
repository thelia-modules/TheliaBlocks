<?php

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

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Controller\Front\BaseFrontController;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\SecurityContext;
use TheliaBlocks\TheliaBlocks;

#[Route("/TheliaBlocks", name: "thelia_blocks_front")]
class PreviewGroupController extends BaseFrontController
{
    #[Route("/preview", name: "_preview", methods: ["POST"])]
    public function previewBlockGroup(Request $request, SecurityContext $securityContext)
    {
        // The page renders the HTML it receives, on the domain of the shop: only the editor may ask for it.
        if (!$this->isSentByTheShop($request)
            || !$securityContext->isGranted(['ADMIN'], [], [TheliaBlocks::getModuleCode()], [AccessManager::VIEW])) {
            return new Response('', Response::HTTP_FORBIDDEN);
        }

        return $this->render('thelia-blocks-preview', [
            'json' => $request->attributes->get('json', $request->query->get('json', $request->request->get('json'))),
        ]);
    }

    /**
     * The editor sends no token. The browser says where the request comes from, in headers a page
     * cannot forge: Sec-Fetch-Site, or Origin for the browsers and the plain HTTP sites without it.
     */
    private function isSentByTheShop(Request $request): bool
    {
        $fetchSite = $request->headers->get('Sec-Fetch-Site');

        if (null !== $fetchSite) {
            return 'same-origin' === $fetchSite;
        }

        // The scheme is left out: behind a proxy ending TLS, the shop may see its own requests as HTTP.
        $origin = preg_replace('#^https?://#', '', (string) $request->headers->get('Origin'), 1, $schemes);

        return 1 === $schemes && $origin === $request->getHttpHost();
    }
}
