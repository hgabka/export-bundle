<?php

namespace Hgabka\ExportBundle\Notification;

use Hgabka\NotificationBundle\Type\NotificationType;
use Hgabka\NotificationBundle\Type\NotificationTypeProviderInterface;

/**
 * The names of the notifications of the exports in the settings of the bell (hgabka/notification-bundle).
 */
final readonly class NotificationTypeProvider implements NotificationTypeProviderInterface
{
    /** an export asked for in the background is ready, or failed */
    public const string JOB = 'export_job';

    /** a published file could not be made, or was held back */
    public const string PUBLISH = 'export_publish';

    public function __construct(private string $defaultRole)
    {
    }

    public function types(): iterable
    {
        yield new NotificationType(self::JOB, 'hg_export.notification.type.job');
        yield new NotificationType(self::PUBLISH, 'hg_export.notification.type.publish', role: $this->defaultRole);
    }
}
