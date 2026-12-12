<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Makes sure a test cannot reach anything outside the test database: no outgoing HTTP
 * (Gemini, calendars, webhooks), no real mail, no writes to the real storage disks.
 */
trait IsolatesSideEffects
{
    protected function isolateSideEffects(): void
    {
        Http::fake();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
    }
}
