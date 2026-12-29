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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Test\WebIntegrationTestCase;
use TheliaBlocks\Model\BlockGroup;
use TheliaBlocks\Model\ItemBlockGroup;

/**
 * Block groups are managed only by an administrator holding the matching access on the module.
 */
final class BlockGroupAccessTest extends WebIntegrationTestCase
{
    use SendsRequestsWithModuleAccesses;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function writeProvider(): iterable
    {
        yield 'creation' => ['create', AccessManager::CREATE];
        yield 'update' => ['update', AccessManager::UPDATE];
        yield 'duplication' => ['duplicate', AccessManager::CREATE];
        yield 'deletion' => ['delete', AccessManager::DELETE];
        yield 'link to an item' => ['link', AccessManager::CREATE];
        yield 'removal of a link' => ['unlink', AccessManager::DELETE];
    }

    #[Test]
    #[DataProvider('writeProvider')]
    public function aWriteNeedsTheMatchingAccess(string $write, string $access): void
    {
        $all = [AccessManager::VIEW, AccessManager::CREATE, AccessManager::UPDATE, AccessManager::DELETE];
        $before = $this->snapshot();
        $group = $this->blockGroup(1, 'Block text');
        $link = (new ItemBlockGroup())->setItemType('content')->setItemId(987654)->setBlockGroupId($group->getId());
        $link->save();
        $created = $this->snapshot();
        self::assertNotSame($before, $created);

        $this->logIn(array_values(array_diff($all, [$access])));
        $this->write($write, $group, $link);
        self::assertSame(403, $this->statusCode());
        self::assertSame($created, $this->snapshot());

        $this->logIn([AccessManager::VIEW, $access]);
        $this->write($write, $group, $link);
        self::assertContains($this->statusCode(), [200, 204]);
        self::assertNotSame($created, $this->snapshot());
    }

    #[Test]
    public function theScreensAndTheMenuEntryNeedTheViewAccess(): void
    {
        $group = $this->blockGroup(1, 'Block text');
        $screens = ['/admin/TheliaBlocks', '/admin/TheliaBlocks/new', '/admin/TheliaBlocks/'.$group->getId()];

        $this->logIn([]);
        foreach ($screens as $screen) {
            $this->client->request('GET', $screen);
            self::assertSame(403, $this->statusCode(), $screen);
        }

        $this->logIn([], [AdminResources::FOLDER => [AccessManager::VIEW]]);
        $this->client->request('GET', '/admin/folders');
        self::assertSame(200, $this->statusCode());
        self::assertSame('', $this->menuEntry());

        $this->logIn([AccessManager::VIEW]);
        foreach ($screens as $screen) {
            $this->client->request('GET', $screen);
            self::assertSame(200, $this->statusCode(), $screen);
        }
        self::assertStringContainsString('Content blocks', $this->menuEntry());
    }

    private function menuEntry(): string
    {
        return $this->client->getCrawler()->filter('nav a[href$="/admin/TheliaBlocks"]')->text('');
    }

    private function write(string $write, BlockGroup $group, ItemBlockGroup $link): void
    {
        $groupId = $group->getId();
        [$method, $uri, $body] = match ($write) {
            'create' => ['POST', '/open_api/block_group', ['blockGroup' => ['title' => 'Created'], 'locale' => 'en_US']],
            'update' => ['PATCH', '/open_api/block_group', ['blockGroup' => ['id' => $groupId, 'title' => 'Updated'], 'locale' => 'en_US']],
            'duplicate' => ['POST', '/open_api/block_group/duplicate/'.$this->blockGroupWithoutSlug($group), []],
            'delete' => ['DELETE', '/open_api/block_group/'.$groupId, []],
            'link' => ['POST', '/open_api/item_block_group', ['itemBlockGroup' => ['blockGroupId' => $groupId, 'itemType' => 'content', 'itemId' => 987655]]],
            'unlink' => ['DELETE', '/open_api/item_block_group/'.$link->getId(), []],
        };

        $this->client->request($method, $uri, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /**
     * The slug is unique: a group carrying one cannot be copied as it is.
     */
    private function blockGroupWithoutSlug(BlockGroup $group): int
    {
        $group->setSlug(null)->save();

        return $group->getId();
    }

    private function snapshot(): string
    {
        $connection = $this->getPropelConnection();

        return json_encode([
            $connection->query('SELECT id, title FROM block_group_i18n ORDER BY id, locale')->fetchAll(\PDO::FETCH_NUM),
            $connection->query('SELECT id FROM block_group ORDER BY id')->fetchAll(\PDO::FETCH_NUM),
            $connection->query('SELECT id FROM item_block_group ORDER BY id')->fetchAll(\PDO::FETCH_NUM),
        ], \JSON_THROW_ON_ERROR);
    }
}
