<?php

namespace Tests\Unit;

use App\Livewire\Concerns\HasFlashMessages;
use PHPUnit\Framework\TestCase;

class HasFlashMessagesTest extends TestCase
{
    public function test_clear_resets_every_flash_property_the_component_has(): void
    {
        $component = new class {
            use HasFlashMessages;

            public ?string $error = 'e';
            public ?string $flash = 'f';
            public ?string $success = 's';
            public string $untouched = 'keep me';
        };

        $component->clearFlashMessages();

        $this->assertNull($component->error);
        $this->assertNull($component->flash);
        $this->assertNull($component->success);
        $this->assertSame('keep me', $component->untouched);
    }

    public function test_clear_does_not_invent_properties_the_component_lacks(): void
    {
        $component = new class {
            use HasFlashMessages;

            public ?string $success = 's';
        };

        $component->clearFlashMessages();

        $this->assertNull($component->success);
        $this->assertFalse(property_exists($component, 'warning'));
        $this->assertFalse(property_exists($component, 'info'));
    }
}
