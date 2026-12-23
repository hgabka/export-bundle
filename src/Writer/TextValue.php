<?php

namespace Hgabka\ExportBundle\Writer;

use DateTimeInterface;
use Hgabka\ExportBundle\Column\Column;
use Hgabka\ExportBundle\Exception\ExportException;
use InvalidArgumentException;
use Stringable;
use Symfony\Contracts\Translation\TranslatorInterface;

use function is_bool;
use function is_scalar;

/**
 * A value as text, the same way in every format.
 */
final readonly class TextValue
{
    public function __construct(private ?TranslatorInterface $translator = null)
    {
    }

    /**
     * @throws ExportException
     * @throws InvalidArgumentException
     */
    public function __invoke(mixed $value, Column $column): string
    {
        if (null === $value) {
            return '';
        }
        if (is_bool($value)) {
            $key = 'hg_export.' . ($value ? 'yes' : 'no');

            return $this->translator?->trans($key) ?? ($value ? '1' : '0');
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format($column->dateFormat);
        }
        if (is_scalar($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        throw new ExportException(sprintf('The column "%s" has a value of type %s, give it a formatter.', $column->name, get_debug_type($value)));
    }
}
