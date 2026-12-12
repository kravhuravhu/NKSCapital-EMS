<?php

namespace Tests\Unit;

use App\Support\RoleLabels;
use PHPUnit\Framework\TestCase;

class RoleLabelsTest extends TestCase
{
    public function test_labels(): void
    {
        $this->assertSame('Super Admin', RoleLabels::label('super_admin'));
        $this->assertSame('Administrator', RoleLabels::label('admin'));
        $this->assertSame('Director', RoleLabels::label('director'));
        $this->assertSame('Operational Manager', RoleLabels::label('operational_manager'));
        $this->assertSame('Manager', RoleLabels::label('manager'));
        $this->assertSame('Recruiter', RoleLabels::label('recruiter'));
        $this->assertSame('Employee', RoleLabels::label('employee'));
    }

    public function test_unknown_and_null_default_to_employee(): void
    {
        $this->assertSame('Employee', RoleLabels::label(null));
        $this->assertSame('Employee', RoleLabels::label('something_else'));
    }
}
