<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

final class Product
{
    public function __construct(
        private readonly string $name,
        private readonly int $price,
        private readonly ?Brand $brand = null,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function getBrand(): ?Brand
    {
        return $this->brand;
    }
}
