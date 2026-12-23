<?php

namespace Hgabka\ExportBundle\Export;

/**
 * The download page asks for parameters with this form; its data (an array) is in ExportContext::$parameters.
 */
interface ParameterizedExportInterface extends ExportInterface
{
    /**
     * @return class-string<\Symfony\Component\Form\FormTypeInterface>
     */
    public function formType(): string;

    /**
     * @return array<string, mixed>
     */
    public function formOptions(): array;
}
