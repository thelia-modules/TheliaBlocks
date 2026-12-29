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
use Thelia\Test\WebIntegrationTestCase;

/**
 * The preview renders the HTML it receives: only the editor, opened by an administrator, gets it.
 */
final class PreviewTest extends WebIntegrationTestCase
{
    use SendsRequestsWithModuleAccesses;

    private const PREVIEW = '[{"type":{"id":"blockText"},"data":{"value":"<b>previewed</b>"}}]';

    #[Test]
    public function thePreviewIsRefusedToAVisitor(): void
    {
        $this->requestPreview(['HTTP_ORIGIN' => 'http://localhost', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);

        $this->assertPreviewRefused();
    }

    #[Test]
    public function thePreviewIsRefusedToAnAdministratorWithoutAccessToTheModule(): void
    {
        $this->logIn([]);
        $this->requestPreview(['HTTP_ORIGIN' => 'http://localhost', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);

        $this->assertPreviewRefused();
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function foreignRequestProvider(): iterable
    {
        yield 'another site' => [['HTTP_ORIGIN' => 'https://other.example', 'HTTP_SEC_FETCH_SITE' => 'cross-site']];
        yield 'a sibling domain' => [['HTTP_ORIGIN' => 'http://blog.localhost', 'HTTP_SEC_FETCH_SITE' => 'same-site']];
        yield 'an address typed by the user' => [['HTTP_SEC_FETCH_SITE' => 'none']];
        yield 'another site, from a browser without fetch metadata' => [['HTTP_ORIGIN' => 'https://other.example']];
        yield 'another port, from a browser without fetch metadata' => [['HTTP_ORIGIN' => 'http://localhost:8080']];
        yield 'an opaque origin' => [['HTTP_ORIGIN' => 'null']];
        yield 'no origin at all' => [[]];
    }

    /**
     * @param array<string, string> $server
     */
    #[Test]
    #[DataProvider('foreignRequestProvider')]
    public function thePreviewIsRefusedWhenTheRequestDoesNotComeFromTheShop(array $server): void
    {
        $this->logIn([AccessManager::VIEW]);
        $this->requestPreview($server);

        $this->assertPreviewRefused();
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function editorRequestProvider(): iterable
    {
        yield 'with fetch metadata' => [['HTTP_ORIGIN' => 'http://localhost', 'HTTP_SEC_FETCH_SITE' => 'same-origin']];
        yield 'without fetch metadata' => [['HTTP_ORIGIN' => 'http://localhost']];
    }

    /**
     * @param array<string, string> $server
     */
    #[Test]
    #[DataProvider('editorRequestProvider')]
    public function theEditorGetsItsPreview(array $server): void
    {
        $this->logIn([AccessManager::VIEW]);
        $this->requestPreview($server);

        self::assertSame(200, $this->statusCode());
        self::assertStringContainsString('<b>previewed</b>', $this->content());
    }

    /**
     * @param array<string, string> $server
     */
    private function requestPreview(array $server): void
    {
        $this->client->request('POST', '/TheliaBlocks/preview', [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode(['json' => self::PREVIEW], \JSON_THROW_ON_ERROR));
    }

    private function assertPreviewRefused(): void
    {
        self::assertSame(403, $this->statusCode());
        self::assertStringNotContainsString('previewed', $this->content());
    }
}
