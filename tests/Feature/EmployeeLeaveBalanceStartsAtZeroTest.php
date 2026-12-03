<?php

namespace Tests\Feature;

use App\Models\Employee;
use Database\Seeders\EmployeeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Employees start with no leave balance until HR posts one under Leave Credits. */
class EmployeeLeaveBalanceStartsAtZeroTest extends TestCase
{
    use DatabaseTransactions;

    public function test_an_employee_added_without_a_balance_has_none(): void
    {
        $employee = Employee::create([
            'emp_ID' => 'TEST-ZERO-001', 'fname' => 'Zero', 'lname' => 'Balance',
            'role' => 'employee', 'stat_1' => 1, 'password' => 'Secret123!',
        ])->fresh();

        $this->assertEquals(0, (float) $employee->vl);
        $this->assertEquals(0, (float) $employee->sl);
    }

    public function test_seeded_employees_start_with_no_balance(): void
    {
        Employee::where('emp_ID', '8711-153')->delete();

        $this->seed(EmployeeSeeder::class);

        $seeded = Employee::where('emp_ID', '8711-153')->firstOrFail();
        $this->assertEquals(0, (float) $seeded->vl);
        $this->assertEquals(0, (float) $seeded->sl);
    }
}
