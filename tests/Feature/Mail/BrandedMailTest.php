<?php

namespace Tests\Feature\Mail;

use App\Mail\BrandedMail;
use Tests\TestCase;

class BrandedMailTest extends TestCase
{
    public function test_renders_every_part_of_the_message(): void
    {
        $mail = new BrandedMail(
            mailSubject: 'Subject line',
            heading: 'Big Heading',
            paragraphs: ['First paragraph', 'Second paragraph'],
            details: ['Reference' => 'REF-123', 'Status' => 'Open'],
            actionUrl: 'https://example.test/open',
            actionLabel: 'Open it',
            greeting: 'Hi Sam,',
            footnote: 'A footnote for the reader',
            tone: 'success',
            preheader: 'Preview text',
        );

        $html = $mail->render();

        foreach (['Big Heading', 'Hi Sam,', 'First paragraph', 'Second paragraph', 'Reference', 'REF-123', 'Status',
                  'Open', 'https://example.test/open', 'Open it', 'A footnote for the reader', 'Preview text'] as $expected) {
            $this->assertStringContainsString($expected, $html, "missing: {$expected}");
        }

        $this->assertStringNotContainsString('Undefined variable', $html);
    }

    public function test_user_text_is_escaped(): void
    {
        $html = (new BrandedMail(
            mailSubject: 's',
            heading: 'h',
            paragraphs: ['<script>alert(1)</script>'],
            details: ['Label' => '<img src=x onerror=alert(1)>'],
        ))->render();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_one_time_code_is_shown(): void
    {
        $html = (new BrandedMail(mailSubject: 'Your code', heading: 'Sign in', code: '482913'))->render();

        $this->assertStringContainsString('482913', $html);
    }

    public function test_no_button_is_rendered_without_an_action_link(): void
    {
        $html = (new BrandedMail(mailSubject: 's', heading: 'h', actionLabel: 'Never shown'))->render();

        $this->assertStringNotContainsString('Never shown', $html);
    }

    public function test_every_tone_renders_and_the_accent_differs(): void
    {
        $rendered = [];

        foreach (['info', 'success', 'warning', 'danger'] as $tone) {
            $rendered[$tone] = (new BrandedMail(mailSubject: 's', heading: 'h', tone: $tone))->render();
            $this->assertStringNotContainsString('Undefined', $rendered[$tone], $tone);
        }

        $this->assertCount(4, array_unique($rendered), 'each tone should have its own accent colour');
    }

    public function test_subject_and_reply_to(): void
    {
        $mail = new BrandedMail(
            mailSubject: 'Hello there',
            heading: 'h',
            replyToAddress: ['email' => 'hr@example.test', 'name' => 'HR Team'],
        );

        $envelope = $mail->envelope();

        $this->assertSame('Hello there', $envelope->subject);
        $this->assertCount(1, $envelope->replyTo);
        $this->assertSame('hr@example.test', $envelope->replyTo[0]->address);
    }

    public function test_no_reply_to_when_none_is_given(): void
    {
        $this->assertCount(0, (new BrandedMail(mailSubject: 's', heading: 'h'))->envelope()->replyTo);
    }

    public function test_only_files_that_exist_are_attached(): void
    {
        $real = tempnam(sys_get_temp_dir(), 'nks');
        file_put_contents($real, 'x');

        try {
            $mail = new BrandedMail(
                mailSubject: 's',
                heading: 'h',
                files: [
                    ['path' => $real, 'as' => 'report.pdf', 'mime' => 'application/pdf'],
                    ['path' => '/definitely/not/here.pdf'],
                    ['as' => 'no-path.pdf'],
                ],
            );

            $this->assertCount(1, $mail->attachments());
        } finally {
            @unlink($real);
        }
    }
}
