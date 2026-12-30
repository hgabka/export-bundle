<?php

namespace Hgabka\ExportBundle\Tests\Support;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\AbstractManagerRegistry;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Proxy;
use Hgabka\ExportBundle\Tests\Fixtures\Entity\Item;
use Hgabka\ExportBundle\Tests\Fixtures\Entity\Maker;
use PHPUnit\Framework\Assert;

use function extension_loaded;

/**
 * A real entity manager on SQLite in the memory, with the given number of items, each with its own maker.
 */
final class Database
{
    /** the tests that use a database are skipped where PHP has no SQLite */
    public static function requireSqlite(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            Assert::markTestSkipped('The pdo_sqlite extension is missing.');
        }
    }

    public static function create(int $items): EntityManager
    {
        self::requireSqlite();

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../Fixtures/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($manager)->createSchema([$manager->getClassMetadata(Item::class), $manager->getClassMetadata(Maker::class)]);

        $connection = $manager->getConnection();
        $connection->beginTransaction();
        for ($i = 1; $i <= $items; ++$i) {
            $connection->insert('Maker', ['id' => $i, 'name' => 'Maker ' . $i]);
            $connection->insert('Item', ['id' => $i, 'name' => 'Item ' . $i, 'maker_id' => $i]);
        }
        $connection->commit();

        return $manager;
    }

    public static function registry(EntityManager $manager): ManagerRegistry
    {
        return new class($manager) extends AbstractManagerRegistry {
            public function __construct(private readonly EntityManager $manager)
            {
                parent::__construct('orm', ['default' => 'db'], ['default' => 'em'], 'default', 'default', Proxy::class);
            }

            protected function getService(string $name): object
            {
                return $this->manager;
            }

            protected function resetService(string $name): void
            {
            }
        };
    }
}
