<?php

namespace Hgabka\ExportBundle\Publish;

use Hgabka\ExportBundle\Exception\PublishRejectedException;
use Hgabka\ExportBundle\ExportDefinition;
use Hgabka\ExportBundle\Notification\NotificationTypeProvider;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;
use InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Tells the admin (hgabka/notification-bundle) when a file could not be made, and takes it back when it could.
 */
final readonly class PublishNotifier
{
    public function __construct(
        private NotifierInterface $notifier,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function failed(ExportDefinition $definition, Throwable $error): void
    {
        $rejected = $error instanceof PublishRejectedException;
        $parameters = ['%export%' => $this->translator->trans($definition->label)];
        if ($rejected) {
            $parameters['%rows%'] = $error->rows;
        }

        // no text of the error: it can name what a bell should not show
        $this->notifier->notify(new Notice(
            key: $this->key($definition->code),
            title: 'hg_export.notification.' . ($rejected ? 'rejected' : 'failed'),
            params: $parameters,
            severity: $rejected ? Severity::Warning : Severity::Error,
            route: 'hgabka_export_pricelists',
            role: $definition->role,
            standing: true,
            type: NotificationTypeProvider::PUBLISH,
        ));
    }

    public function succeeded(ExportDefinition $definition): void
    {
        $this->notifier->resolve($this->key($definition->code));
    }

    private function key(string $code): string
    {
        return 'export.publish.' . $code;
    }
}
