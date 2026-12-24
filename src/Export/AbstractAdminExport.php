<?php

namespace Hgabka\ExportBundle\Export;

use Doctrine\ORM\QueryBuilder;
use Hgabka\ExportBundle\Exception\ExportException;
use InvalidArgumentException;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\DoctrineORMAdminBundle\Datagrid\ProxyQueryInterface;
use Throwable;

/**
 * The export of a Sonata list: the rows are the ones the list shows, filtered and sorted the same way, on every page.
 * The class gives the columns, and names its admin in AsExport.
 */
abstract class AbstractAdminExport extends AbstractExport
{
    /** the name of the parameter the admin arrives in */
    public const string ADMIN = 'hg_export_admin';

    /**
     * @throws ExportException
     * @throws Throwable
     */
    public function source(ExportContext $context): iterable
    {
        $admin = $context->get(self::ADMIN);
        if (!$admin instanceof AdminInterface) {
            throw new ExportException(sprintf('%s exports the list of an admin, it can only be started from there.', static::class));
        }

        return $this->rows($admin);
    }

    /**
     * @param AdminInterface<object> $admin
     *
     * @throws ExportException
     * @throws Throwable
     *
     * @return iterable<mixed>
     */
    protected function rows(AdminInterface $admin): iterable
    {
        $datagrid = $admin->getDatagrid();
        $datagrid->buildPager();
        $query = $datagrid->getQuery();
        if (!$query instanceof ProxyQueryInterface) {
            throw new ExportException('Only the lists of the Doctrine ORM can be exported.');
        }

        // the same steps as the export of Sonata takes, but the entities are what is needed
        $builder = $query->getQueryBuilder();
        $root = (string) current($builder->getRootAliases());
        $builder->distinct()->select($root);

        $sortBy = $query->getSortBy();
        $alias = null === $sortBy ? false : strstr($sortBy, '.', true);
        if (false !== $alias && $alias !== $root) {
            // rows cannot be read one by one when a collection is joined: then there is no sorting by it
            if ($this->isCollection($builder, $alias)) {
                $query->setSortBy([], []);
            } else {
                $builder->addSelect($alias);
            }
        }

        $query->setFirstResult(null);
        $query->setMaxResults(null);

        yield from $query->getDoctrineQuery()->toIterable();
    }

    /**
     * @throws InvalidArgumentException
     */
    private function isCollection(QueryBuilder $builder, string $alias): bool
    {
        $classes = array_combine($builder->getRootAliases(), $builder->getRootEntities());
        foreach ($builder->getDQLPart('join') as $joins) {
            foreach ($joins as $join) {
                [$parent, $field] = explode('.', (string) $join->getJoin(), 2) + [1 => ''];
                if (!isset($classes[$parent]) || '' === $field) {
                    continue;
                }
                $metadata = $builder->getEntityManager()->getClassMetadata($classes[$parent]);
                if (!$metadata->hasAssociation($field)) {
                    continue;
                }
                $classes[(string) $join->getAlias()] = $metadata->getAssociationTargetClass($field);
                if ($join->getAlias() === $alias) {
                    return $metadata->isCollectionValuedAssociation($field);
                }
            }
        }

        return false;
    }
}
