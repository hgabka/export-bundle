<?php

namespace Hgabka\ExportBundle\Tests;

use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Column\ValueReader;
use Hgabka\ExportBundle\Doctrine\EntityReleaser;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\KeepsEntitiesInterface;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\Tests\Fixtures\Entity\Item;
use Hgabka\ExportBundle\Tests\Fixtures\Entity\Maker;
use Hgabka\ExportBundle\Tests\Support\Database;
use Hgabka\ExportBundle\Tests\Support\TemporaryDirectory;
use Hgabka\ExportBundle\Writer\JsonWriterFactory;
use Hgabka\ExportBundle\Writer\WriterRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyAccess\PropertyAccess;

use function count;

#[CoversClass(EntityReleaser::class)]
class EntityReleaserTest extends TestCase
{
    use TemporaryDirectory;

    #[TestWith([false])]
    #[TestWith([true])]
    public function testOnlyWhatTheExportLoadedIsDetached(bool $allAtOnce): void
    {
        $manager = Database::create(25);
        $before = $manager->find(Item::class, 3);
        self::assertInstanceOf(Item::class, $before);
        $maker = $before->getMaker();

        $export = new class($manager, $allAtOnce) extends AbstractExport {
            public function __construct(private readonly \Doctrine\ORM\EntityManager $manager, private readonly bool $allAtOnce)
            {
            }

            public function source(ExportContext $context): iterable
            {
                $query = $this->manager->createQuery('SELECT i FROM ' . Item::class . ' i ORDER BY i.id');

                // loaded in one go, the rows not written yet are detached too: their lazy relations must still work
                return $this->allAtOnce ? $query->getResult() : $query->toIterable();
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns->add('name')->add('maker.name');
            }
        };
        $path = $this->directory . '/a.json';
        $this->exporter(new EntityReleaser(Database::registry($manager), 10))->toFile($export, $path, Format::Json);

        $rows = json_decode((string) file_get_contents($path), true);
        self::assertCount(25, $rows);
        self::assertSame(['name' => 'Item 25', 'maker.name' => 'Maker 25'], $rows[24]);
        self::assertTrue($manager->contains($before));
        self::assertTrue($manager->contains($maker));
        // 2 from before, and what came after the last round of 10
        $loaded = array_sum(array_map(count(...), $manager->getUnitOfWork()->getIdentityMap()));
        self::assertLessThanOrEqual($allAtOnce ? 14 : 12, $loaded);
    }

    public function testAnExportCanKeepItsEntities(): void
    {
        $manager = Database::create(25);
        $export = new class($manager) extends AbstractExport implements KeepsEntitiesInterface {
            public function __construct(private readonly \Doctrine\ORM\EntityManager $manager)
            {
            }

            public function source(ExportContext $context): iterable
            {
                return $this->manager->createQuery('SELECT i FROM ' . Item::class . ' i')->toIterable();
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns->add('name')->add('maker.name');
            }
        };
        $this->exporter(new EntityReleaser(Database::registry($manager), 10))->toFile($export, $this->directory . '/a.json', Format::Json);

        self::assertCount(25, $manager->getUnitOfWork()->getIdentityMap()[Maker::class]);
    }

    private function exporter(EntityReleaser $releaser): Exporter
    {
        return new Exporter(new WriterRegistry([new JsonWriterFactory()]), new ValueReader(PropertyAccess::createPropertyAccessor()), releaser: $releaser);
    }
}
