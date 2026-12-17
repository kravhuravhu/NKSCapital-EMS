<?php

namespace Tests\Feature\Rbac;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ManagerProjectActionsTest extends TestCase
{
    public function test_team_rows_have_one_actions_column_and_only_authorized_removal(): void
    {
        $source = file_get_contents(resource_path('views/livewire/manager/projects.blade.php'));
        $this->assertSame(1, preg_match('~<table class="mp-assign-table">.*?</table>~s', $source, $table));
        $assigned = [
            ['user' => ['id' => 7, 'first_name' => 'QA-A', 'last_name' => "O'Neil"]],
            ['user' => ['id' => 8, 'first_name' => 'QA-B']],
        ];

        foreach ([[true, true], [true, false], [false, true], [false, false]] as [$canManageTeam, $isProjectManager]) {
            $html = Blade::render($table[0], compact('assigned', 'canManageTeam', 'isProjectManager'));
            $this->assertSame(5, preg_match_all('~<th\\b~', $html));
            $this->assertStringContainsString('>Actions</th>', $html);
            $this->assertSame(2, preg_match_all('~<tr wire:key="mp-assign-.*?</tr>~s', $html, $rows));
            foreach ($rows[0] as $index => $row) {
                $id = $assigned[$index]['user']['id'];
                $this->assertSame(5, substr_count($row, '<td>'));
                $this->assertSame(1, substr_count($row, 'wire:click="openOnboarding('));
                $this->assertStringContainsString("openOnboarding($id)", $row);
                $this->assertStringContainsString('aria-label="Onboarding for QA-', $row);
                $allowed = $canManageTeam && $isProjectManager;
                $this->assertSame((int) $allowed, substr_count($row, 'wire:click="openRemove('));
                $this->assertSame((int) $allowed, substr_count($row, 'aria-label="Remove '));
                if ($allowed) {
                    $this->assertStringContainsString("openRemove($id,", $row);
                }
                $this->assertStringNotContainsString('submitRemove', $row);
            }
        }
    }
}
