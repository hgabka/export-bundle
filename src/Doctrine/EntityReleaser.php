<?php

namespace Hgabka\ExportBundle\Doctrine;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use InvalidArgumentException;
use WeakMap;

/**
 * Keeps the memory of a long export flat: the entities loaded while it runs are detached from time to time. The ones
 * that were there before it (the signed in user, what the request works on) are not touched, unlike with clear().
 */
final readonly class EntityReleaser
{
    /**
     * @param int $every after this many rows; 0: never
     */
    public function __construct(
        private ManagerRegistry $registry,
        private int $every = 200,
    ) {
    }

    /**
     * Remembers what is loaded now; the returned function is to be called after every row, with the number of the row.
     *
     * @throws InvalidArgumentException
     *
     * @return Closure(int): void
     */
    public function start(): Closure
    {
        if ($this->every < 1) {
            return static function (int $row): void {
            };
        }

        $managers = [];
        foreach ($this->registry->getManagers() as $manager) {
            if (!$manager instanceof EntityManagerInterface) {
                continue;
            }
            /** @var WeakMap<object, true> $keep */
            $keep = new WeakMap();
            foreach ($manager->getUnitOfWork()->getIdentityMap() as $entities) {
                foreach ($entities as $entity) {
                    $keep[$entity] = true;
                }
            }
            $managers[] = [$manager, $keep];
        }

        return function (int $row) use ($managers): void {
            if (0 !== $row % $this->every) {
                return;
            }
            foreach ($managers as [$manager, $keep]) {
                foreach ($manager->getUnitOfWork()->getIdentityMap() as $entities) {
                    foreach ($entities as $entity) {
                        if (!isset($keep[$entity])) {
                            $manager->detach($entity);
                        }
                    }
                }
            }
        };
    }
}
