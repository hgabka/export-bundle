<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;

#[AsExport(code: 'products', label: 'Products', group: 'Shop')]
class ProductExport extends AbstractExport
{
    public function source(ExportContext $context): iterable
    {
        yield new Product('Árvíz', 1000, new Brand('Acme'));
        yield new Product('=1+1', -5);
    }

    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns
            ->add('name', 'Name')
            ->add('price', 'Price', numberFormat: '0')
            ->add('brand.name', 'Brand', tag: 'brand')
        ;
    }
}
