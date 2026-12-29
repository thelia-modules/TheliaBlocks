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

namespace TheliaBlocks\Tests\Http;

use PHPUnit\Framework\Attributes\Test;
use ShortCode\Event\ShortCodeEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use TheliaBlocks\TheliaBlocks;
use Thelia\Core\Security\AccessManager;
use Thelia\Test\WebIntegrationTestCase;

/**
 * A hidden block group is read by the editor and never by a visitor.
 */
final class HiddenBlockGroupTest extends WebIntegrationTestCase
{
    use SendsRequestsWithModuleAccesses;

    private const HIDDEN_TEXT = 'Hidden block text';

    #[Test]
    public function aHiddenBlockGroupIsNotShownToAVisitor(): void
    {
        $group = $this->blockGroup(0, self::HIDDEN_TEXT);
        $visible = $this->blockGroup(1, 'Visible block text');

        foreach ([
            '/open_api/block_group?id='.$group->getId(),
            '/open_api/block_group?slug='.$group->getSlug(),
            '/open_api/block_group?visible=false&id='.$group->getId(),
            '/api/front/block_groups/'.$group->getId(),
        ] as $uri) {
            $this->read($uri);
            self::assertSame(404, $this->statusCode(), $uri);
            self::assertStringNotContainsString(self::HIDDEN_TEXT, $this->content(), $uri);
        }

        foreach (['/open_api/block_group/list', '/open_api/block_group/list?visible=false', '/api/front/block_groups?order[id]=desc', '/api/front/block_groups?visible=false'] as $uri) {
            $this->read($uri);
            self::assertSame(200, $this->statusCode(), $uri);
            self::assertStringNotContainsString(self::HIDDEN_TEXT, $this->content(), $uri);
        }

        foreach (['/open_api/block_group/list', '/open_api/block_group?id='.$visible->getId(), '/api/front/block_groups/'.$visible->getId()] as $uri) {
            $this->read($uri);
            self::assertSame(200, $this->statusCode(), $uri);
            self::assertStringContainsString('Visible block text', $this->content(), $uri);
        }
    }

    #[Test]
    public function theShortCodeOfAHiddenBlockGroupRendersNothing(): void
    {
        $dispatcher = $this->getService(EventDispatcherInterface::class);

        foreach ([[0, false], [1, true]] as [$visible, $rendered]) {
            $event = new ShortCodeEvent('', ['slug' => $this->blockGroup($visible, self::HIDDEN_TEXT)->getSlug()]);
            $dispatcher->dispatch($event, TheliaBlocks::BLOCK_GROUP_SHORT_CODE);

            self::assertSame($rendered, str_contains((string) $event->getResult(), self::HIDDEN_TEXT));
        }
    }

    #[Test]
    public function theEditorStillReadsAHiddenBlockGroup(): void
    {
        $group = $this->blockGroup(0, self::HIDDEN_TEXT);
        $this->logIn([AccessManager::VIEW]);

        foreach (['/open_api/block_group/list', '/open_api/block_group?id='.$group->getId()] as $uri) {
            $this->read($uri);
            self::assertStringContainsString(self::HIDDEN_TEXT, $this->content(), $uri);
        }

        $this->logIn([]);
        $this->read('/open_api/block_group?id='.$group->getId());
        self::assertSame(404, $this->statusCode());
    }

    private function read(string $uri): void
    {
        $this->client->request('GET', $uri, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);
    }
}
