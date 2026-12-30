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

namespace TheliaBlocks\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;
use TheliaBlocks\TheliaBlocks;

/**
 * The content of a block group fits in the same column whether the module was installed with the shop, activated
 * later or updated.
 *
 * ALTER TABLE commits implicitly: no test transaction, the column and the row are put back by hand.
 */
final class JsonContentColumnTest extends IntegrationTestCase
{
    protected bool $useTransaction = false;

    private ConnectionInterface $con;

    protected function setUp(): void
    {
        parent::setUp();

        $this->con = Propel::getWriteConnection('TheliaMain');
    }

    protected function tearDown(): void
    {
        $this->con->exec("DELETE FROM `block_group` WHERE `slug` = 'json-content-test'");
        $this->con->exec('ALTER TABLE `block_group_i18n` MODIFY `json_content` MEDIUMTEXT');

        parent::tearDown();
    }

    #[Test]
    public function theInstallScriptCreatesAMediumText(): void
    {
        self::assertMatchesRegularExpression(
            '/`json_content` MEDIUMTEXT/',
            (string) file_get_contents(__DIR__.'/../../Config/TheliaMain.sql'),
        );
    }

    #[Test]
    public function theUpdateWidensTheColumnAndKeepsItsContent(): void
    {
        $this->con->exec('ALTER TABLE `block_group_i18n` MODIFY `json_content` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->con->exec("INSERT INTO `block_group` (`slug`) VALUES ('json-content-test')");
        $id = (int) $this->con->lastInsertId();
        $this->con->prepare("INSERT INTO `block_group_i18n` (`id`, `locale`, `title`, `json_content`) VALUES (:id, 'en_US', 'Test', :content)")
            ->execute(['id' => $id, 'content' => '[{"text":"é 🎁"}]']);

        // Played twice: an update interrupted halfway is launched again.
        (new TheliaBlocks())->update('3.3.6', '3.3.7', $this->con);
        (new TheliaBlocks())->update('3.3.6', '3.3.7', $this->con);

        self::assertSame(['mediumtext', 'utf8mb4_unicode_ci'], $this->column());
        self::assertSame('[{"text":"é 🎁"}]', $this->con->query('SELECT `json_content` FROM `block_group_i18n` WHERE `id` = '.$id)->fetchColumn());

        $long = str_repeat('x', 100_000);
        $this->con->prepare('UPDATE `block_group_i18n` SET `json_content` = :content WHERE `id` = :id')->execute(['id' => $id, 'content' => $long]);
        self::assertSame(100_000, (int) $this->con->query('SELECT LENGTH(`json_content`) FROM `block_group_i18n` WHERE `id` = '.$id)->fetchColumn());
    }

    #[Test]
    public function aLargerColumnIsLeftAsItIs(): void
    {
        $this->con->exec('ALTER TABLE `block_group_i18n` MODIFY `json_content` LONGTEXT');

        (new TheliaBlocks())->update('3.3.6', '3.3.7', $this->con);

        self::assertSame('longtext', $this->column()[0]);
    }

    /**
     * @return array{string, string} its type and its collation
     */
    private function column(): array
    {
        return $this->con->query(
            "SELECT DATA_TYPE, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'block_group_i18n' AND COLUMN_NAME = 'json_content'",
        )->fetch(\PDO::FETCH_NUM);
    }
}
