<?php

namespace Tests\Feature\Notifications;

use App\Jobs\SendNotificationEmail;
use App\Mail\BrandedMail;
use App\Models\Notification;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

/**
 * Rule under test: every notification shown in the portal is also emailed.
 */
class NotificationEmailTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    public function test_sending_a_notification_queues_an_email_for_it(): void
    {
        Queue::fake();
        $user = $this->makeUser('employee');

        $n = app(NotificationService::class)->send($user, 'GENERAL_NOTICE', 'Hello', 'Body text');

        $this->assertSame('both', $n->channel);
        Queue::assertPushed(SendNotificationEmail::class, fn ($job) => $job->notificationId === $n->id);
    }

    public function test_notifications_created_directly_are_emailed_too(): void
    {
        Queue::fake();
        $user = $this->makeUser('employee');

        $n = Notification::create([
            'user_id' => $user->id,
            'type' => 'GENERAL_NOTICE',
            'title' => 'Direct',
            'message' => 'Created without the service',
        ]);

        $this->assertSame('both', $n->fresh()->channel);
        Queue::assertPushed(SendNotificationEmail::class, fn ($job) => $job->notificationId === $n->id);
    }

    public function test_the_email_reaches_the_user_when_the_queue_runs_inline(): void
    {
        Mail::fake();
        $user = $this->makeUser('employee');

        $n = app(NotificationService::class)->send($user, 'GENERAL_NOTICE', 'Inline', 'Delivered straight away');

        Mail::assertSent(BrandedMail::class, 1);
        Mail::assertSent(BrandedMail::class, fn ($mail) => $mail->hasTo($user->email));
        $this->assertNotNull($n->fresh()->sent_at);
    }

    public function test_the_job_sends_a_branded_email_and_marks_it_sent(): void
    {
        [$user, $n] = $this->queuedNotification(['title' => 'Hello', 'message' => 'Body text']);
        Mail::fake();

        (new SendNotificationEmail($n->id))->handle();

        Mail::assertSent(BrandedMail::class, function (BrandedMail $mail) use ($user) {
            return $mail->hasTo($user->email)
                && $mail->mailSubject === '[NKS EMS] Hello'
                && $mail->heading === 'Hello'
                && $mail->greeting === "Hi {$user->first_name},"
                && $mail->paragraphs === ['Body text'];
        });

        $fresh = $n->fresh();
        $this->assertNotNull($fresh->sent_at);
        $this->assertNull($fresh->failed_at);
    }

    public function test_the_job_never_sends_the_same_notification_twice(): void
    {
        [, $n] = $this->queuedNotification();
        Mail::fake();

        (new SendNotificationEmail($n->id))->handle();
        (new SendNotificationEmail($n->id))->handle();

        Mail::assertSent(BrandedMail::class, 1);
    }

    public function test_a_deactivated_user_is_not_emailed_and_the_failure_is_recorded(): void
    {
        [, $n] = $this->queuedNotification([], ['is_active' => false]);
        Mail::fake();

        (new SendNotificationEmail($n->id))->handle();

        Mail::assertNothingSent();
        $fresh = $n->fresh();
        $this->assertNotNull($fresh->failed_at);
        $this->assertStringContainsString('No active recipient', $fresh->failure_reason);
        $this->assertNull($fresh->sent_at);
    }

    public function test_a_notification_deleted_before_the_job_runs_is_ignored(): void
    {
        Mail::fake();

        (new SendNotificationEmail(987654321))->handle();

        Mail::assertNothingSent();
    }

    public function test_html_is_stripped_and_blank_lines_split_paragraphs(): void
    {
        [, $n] = $this->queuedNotification(['message' => "<b>First</b> part\n\nSecond part"]);
        Mail::fake();

        (new SendNotificationEmail($n->id))->handle();

        Mail::assertSent(BrandedMail::class, fn ($m) => $m->paragraphs === ['First part', 'Second part']);
    }

    public function test_a_relative_action_link_becomes_a_full_url_in_the_email(): void
    {
        [, $n] = $this->queuedNotification(['action_url' => '/portal/employee/leave', 'action_label' => 'View leave']);
        Mail::fake();

        (new SendNotificationEmail($n->id))->handle();

        Mail::assertSent(BrandedMail::class, fn ($m) => $m->actionUrl === url('/portal/employee/leave') && $m->actionLabel === 'View leave');
    }

    public function test_the_email_colour_follows_the_type_and_priority(): void
    {
        $cases = [
            ['LEAVE_REJECTED', 'normal', 'danger'],
            ['TIMESHEET_L1_REJECTED', 'normal', 'danger'],
            ['LEAVE_APPROVED', 'normal', 'success'],
            ['TIMESHEET_APPROVED', 'normal', 'success'],
            ['GENERAL_NOTICE', 'normal', 'info'],
            ['LEAVE_APPROVED', 'high', 'warning'],
            ['GENERAL_NOTICE', 'urgent', 'warning'],
        ];

        foreach ($cases as [$type, $priority, $tone]) {
            [, $n] = $this->queuedNotification(['type' => $type, 'priority' => $priority]);
            Mail::fake();

            (new SendNotificationEmail($n->id))->handle();

            Mail::assertSent(BrandedMail::class, fn ($m) => $m->tone === $tone);
        }
    }

    public function test_priority_is_shown_in_the_email_details_only_when_not_normal(): void
    {
        [, $high] = $this->queuedNotification(['priority' => 'high']);
        Mail::fake();
        (new SendNotificationEmail($high->id))->handle();
        Mail::assertSent(BrandedMail::class, fn ($m) => ($m->details['Priority'] ?? null) === 'High');

        [, $normal] = $this->queuedNotification(['priority' => 'normal']);
        Mail::fake();
        (new SendNotificationEmail($normal->id))->handle();
        Mail::assertSent(BrandedMail::class, fn ($m) => ! array_key_exists('Priority', $m->details));
    }

    public function test_broadcast_skips_deactivated_users_and_counts_the_rest(): void
    {
        Queue::fake();
        $active = $this->makeUser('employee');
        $inactive = $this->makeUser('employee', ['is_active' => false]);

        $sent = app(NotificationService::class)->broadcast([$active->id, $inactive->id, 999999], 'GENERAL_NOTICE', 'Hi all', 'Message');

        $this->assertSame(1, $sent);
        $this->assertSame(1, Notification::where('title', 'Hi all')->count());
        $this->assertSame(1, Notification::where('user_id', $active->id)->where('title', 'Hi all')->count());
    }

    public function test_a_user_cannot_mark_or_delete_someone_elses_notification(): void
    {
        Queue::fake();
        $owner = $this->makeUser('employee');
        $other = $this->makeUser('employee');
        $n = app(NotificationService::class)->send($owner, 'GENERAL_NOTICE', 'Private', 'Mine');
        $service = app(NotificationService::class);

        try {
            $service->markRead($n, $other);
            $this->fail('markRead should refuse another user');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('another user', $e->getMessage());
        }

        try {
            $service->delete($n, $other);
            $this->fail('delete should refuse another user');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('another user', $e->getMessage());
        }

        $this->assertTrue(Notification::whereKey($n->id)->exists());
    }

    public function test_owner_can_mark_read_and_mark_all_read(): void
    {
        Queue::fake();
        $user = $this->makeUser('employee');
        $service = app(NotificationService::class);

        $first = $service->send($user, 'GENERAL_NOTICE', 'One', 'a');
        $service->send($user, 'GENERAL_NOTICE', 'Two', 'b');
        $service->send($user, 'GENERAL_NOTICE', 'Three', 'c');

        $this->assertTrue($service->markRead($first, $user)->is_read);
        $this->assertSame(2, $service->markAllRead($user));
        $this->assertSame(0, Notification::where('user_id', $user->id)->unread()->count());
    }

    /**
     * Creates a notification without letting the queue send anything yet.
     *
     * @return array{0: \App\Models\User, 1: Notification}
     */
    private function queuedNotification(array $attrs = [], array $userAttrs = []): array
    {
        Queue::fake();
        $user = $this->makeUser('employee', $userAttrs);

        $n = Notification::create(array_merge([
            'user_id' => $user->id,
            'type' => 'GENERAL_NOTICE',
            'title' => 'Title',
            'message' => 'Message',
        ], $attrs));

        return [$user, $n];
    }
}
