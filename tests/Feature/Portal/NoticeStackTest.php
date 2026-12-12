<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Regression cover for the "Undefined variable $flash" family of errors: the notice stack
 * must render with any combination of messages, including none at all.
 */
class NoticeStackTest extends TestCase
{
    public function test_renders_nothing_without_messages(): void
    {
        $html = Blade::render('<x-nks.notice-stack />');

        $this->assertSame('', trim($html));
    }

    public function test_renders_each_message_type(): void
    {
        $html = Blade::render(
            '<x-nks.notice-stack :error="$e" :success="$s" :warning="$w" :info="$i" />',
            ['e' => 'Went wrong', 's' => 'Saved it', 'w' => 'Careful now', 'i' => 'Just so you know'],
        );

        foreach (['Went wrong', 'Saved it', 'Careful now', 'Just so you know'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        foreach (['nks-notice--error', 'nks-notice--success', 'nks-notice--warning', 'nks-notice--info'] as $class) {
            $this->assertStringContainsString($class, $html);
        }
    }

    public function test_only_the_messages_that_are_set_are_shown(): void
    {
        $html = Blade::render('<x-nks.notice-stack :success="$s" />', ['s' => 'Only this']);

        $this->assertStringContainsString('Only this', $html);
        $this->assertStringNotContainsString('nks-notice--error', $html);
    }

    public function test_messages_are_escaped(): void
    {
        $html = Blade::render('<x-nks.notice-stack :error="$e" />', ['e' => '<script>x()</script>']);

        $this->assertStringNotContainsString('<script>x()</script>', $html);
    }
}
