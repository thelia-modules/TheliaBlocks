<?php

declare(strict_types=1);

namespace TheliaBlocks\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\IntegrationTestCase;
use TheliaBlocks\Hook\TheliaBlocksBackHook;

/**
 * The block editor opens in the language the administrator edits the catalogue in, not in the default language
 * of the shop.
 */
final class EditorLocaleTest extends IntegrationTestCase
{
    #[Test]
    public function theEditorOpensInTheEditionLanguage(): void
    {
        $other = $this->anotherLanguage();
        $session = new Session(new MockArraySessionStorage());
        $session->setAdminEditionLang($other);

        self::assertSame([$other->getLocale()], $this->activeLocales($session));
    }

    #[Test]
    public function beforeAnyEditionTheEditorOpensInTheBackOfficeLanguage(): void
    {
        $other = $this->anotherLanguage();
        $session = new Session(new MockArraySessionStorage());
        $session->setAdminLang($other);

        self::assertSame([$other->getLocale()], $this->activeLocales($session));
    }

    private function anotherLanguage(): Lang
    {
        $lang = LangQuery::create()->filterByByDefault(false)->orderByPosition()->findOne();
        self::assertNotNull($lang);
        $lang->setActive(true)->save();

        return $lang;
    }

    /**
     * @return list<string>
     */
    private function activeLocales(Session $session): array
    {
        $request = Request::create('/admin');
        $request->setSession($session);

        $hook = new TheliaBlocksBackHook();
        (new \ReflectionProperty($hook, 'request'))->setValue($hook, $request);
        $locales = (new \ReflectionMethod($hook, 'getEditorLocales'))->invoke($hook);

        return array_values(array_column(array_filter($locales, static fn (array $locale): bool => $locale['active']), 'code'));
    }
}
