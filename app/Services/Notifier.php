<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Notifications are queued to the database, never sent inline: a mail or SMS
 * gateway hiccup must not roll back a status change. A separate worker drains
 * the queue (see docs/notifications.md).
 */
final class Notifier
{
    public static function queueStatusChange(int $applicationId, string $status, ?string $remarks): void
    {
        $app = Database::first(
            'SELECT a.reference_no, t.name AS permit_name, ap.email, ap.mobile_no
               FROM applications a
               JOIN permit_types t ON t.permit_type_id = a.permit_type_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
              WHERE a.application_id = :id',
            ['id' => $applicationId]
        );
        if ($app === null) {
            return;
        }

        $subject = sprintf('[%s] %s', $app['reference_no'], statusLabel($status));
        $body    = sprintf(
            "Your %s application %s is now %s.%s",
            $app['permit_name'],
            $app['reference_no'],
            statusLabel($status),
            $remarks !== null ? "\n\nRemarks: " . $remarks : ''
        );

        $targets = [];
        if (!empty($app['email'])) {
            $targets[] = ['email', $app['email']];
        }
        if (!empty($app['mobile_no'])) {
            $targets[] = ['sms', $app['mobile_no']];
        }
        if ($targets === []) {
            $targets[] = ['in_app', $app['reference_no']];
        }

        foreach ($targets as [$channel, $recipient]) {
            Database::run(
                'INSERT INTO notifications
                   (application_id, channel, recipient, subject, body, status, queued_at)
                 VALUES (:app, :channel, :recipient, :subject, :body, \'queued\', NOW())',
                ['app' => $applicationId, 'channel' => $channel, 'recipient' => $recipient,
                 'subject' => $subject, 'body' => $body]
            );
        }
    }
}
