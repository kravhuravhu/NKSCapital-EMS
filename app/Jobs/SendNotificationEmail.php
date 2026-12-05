<?php

namespace App\Jobs;

use App\Mail\BrandedMail;
use App\Models\Notification;
use App\Services\AuditService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Emails one in-app notification. Dispatched from the Notification model's
 * `created` event, so every notification, wherever it is created, is also
 * delivered by email.
 */
class SendNotificationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $notificationId)
    {
    }

    public function handle(): void
    {
        $notification = Notification::with('user')->find($this->notificationId);

        // Deleted before we got to it, or already emailed (job retried after success)
        if (! $notification || $notification->sent_at) {
            return;
        }

        $user = $notification->user;

        if (! $user || ! $user->email || ! $user->is_active) {
            $notification->forceFill([
                'failed_at' => now(),
                'failure_reason' => 'No active recipient with an email address.',
            ])->saveQuietly();

            return;
        }

        Mail::to($user->email)->send($this->buildMail($notification, $user));

        $notification->forceFill(['sent_at' => now(), 'failed_at' => null, 'failure_reason' => null])->saveQuietly();
    }

    public function failed(\Throwable $e): void
    {
        $notification = Notification::find($this->notificationId);

        if (! $notification) {
            return;
        }

        $notification->forceFill(['failed_at' => now(), 'failure_reason' => mb_substr($e->getMessage(), 0, 1000)])->saveQuietly();

        AuditService::log(
            action: 'NOTIFICATION_EMAIL_FAILED',
            tableName: 'notifications',
            recordId: $notification->id,
            newValues: ['user_id' => $notification->user_id, 'error' => $e->getMessage()],
            logType: 'error',
            severity: 'error'
        );
    }

    private function buildMail(Notification $n, $user): BrandedMail
    {
        $type = (string) $n->type;

        $tone = match (true) {
            in_array($n->priority, ['high', 'urgent'], true) => 'warning',
            (bool) preg_match('/(REJECTED|FAILED|CANCELLED|REVOKED|LOST|OVERDUE|CONFLICT|STALE|EXPIRED|LATE)/', $type) => 'danger',
            (bool) preg_match('/(APPROVED|ACTIVATED|CONVERTED|CHECKED_IN|ADDED|WELCOME|SENT|STORED)/', $type) => 'success',
            default => 'info',
        };

        $url = $n->action_url;
        if ($url && str_starts_with($url, '/')) {
            $url = url($url);
        }

        $details = ['Received' => ($n->created_at ?? now())->timezone(config('app.timezone'))->format('d M Y, H:i')];
        if (! in_array($n->priority, [null, 'normal'], true)) {
            $details['Priority'] = ucfirst((string) $n->priority);
        }

        return new BrandedMail(
            mailSubject: '[NKS EMS] ' . $n->title,
            heading: $n->title,
            paragraphs: preg_split('/\R{2,}/', trim(strip_tags((string) $n->message))) ?: [],
            details: $details,
            actionUrl: $url,
            actionLabel: $n->action_label ?: ($url ? 'Open in portal' : null),
            greeting: 'Hi ' . ($user->first_name ?: 'there') . ',',
            footnote: 'You are receiving this because of activity on your NKS Capital EMS account. The same message is waiting in your portal notifications.',
            tone: $tone,
            preheader: mb_substr(strip_tags((string) $n->message), 0, 110),
        );
    }
}
