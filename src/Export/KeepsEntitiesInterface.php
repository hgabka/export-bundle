<?php

namespace Hgabka\ExportBundle\Export;

/**
 * The entities loaded by this export stay managed, e.g. because it changes and saves them.
 */
interface KeepsEntitiesInterface extends ExportInterface
{
}
