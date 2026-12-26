<?php

namespace Hgabka\ExportBundle\Background;

use Hgabka\ExportBundle\Notification\NotificationTypeProvider;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;
use InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells who asked for an export (hgabka/notification-bundle) that it is ready, or that it failed.
 */
final readonly class JobNotifier
{
    public function __construct(
        private NotifierInterface $notifier,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function finished(Job $job, string $label): void
    {
        $done = Job::DONE === $job->status;
        $this->notifier->notify(new Notice(
            key: $this->key($job),
            title: 'hg_export.notification.' . ($done ? 'ready' : 'job_failed'),
            params: ['%export%' => $this->translator->trans($label, [], null, $job->locale)],
            severity: $done ? Severity::Info : Severity::Error,
            route: 'hgabka_export_list',
            recipients: [$job->user],
            type: NotificationTypeProvider::JOB,
        ));
    }

    /**
     * The file is taken or deleted: there is nothing left to do with it.
     */
    public function seen(Job $job): void
    {
        $this->notifier->resolve($this->key($job));
    }

    private function key(Job $job): string
    {
        return 'export.job.' . $job->id;
    }
}
