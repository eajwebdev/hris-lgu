<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** On phones the shell's bottom bar stands in for the sidebar (layouts/app-frame). */
class BottomNavTest extends TestCase
{
    use DatabaseTransactions;

    private function tabs(): array
    {
        return array_column(bottom_nav(sidebar_menu(guard()))['items'], 'short');
    }

    public function test_hr_gets_home_dtr_employees_and_leave_then_more(): void
    {
        $this->actingAs(User::where('role', 'Administrator')->firstOrFail(), 'web');

        $this->get('/dashboard')->assertOk()
            ->assertSee('id="bottomNav"', false)
            ->assertSee('data-drawer-open', false)
            ->assertSeeInOrder(['id="bottomNav"', 'Home', 'DTR', 'Employees', 'Leave', 'More'], false);

        $this->assertSame(['Home', 'DTR', 'Employees', 'Leave'], $this->tabs());
    }

    public function test_an_employee_gets_their_own_pages(): void
    {
        $employee = Employee::where('emp_status', 1)->orderBy('id')->firstOrFail();
        $employee->dpn = 1;
        $employee->save();
        $this->actingAs($employee, 'employee');

        $this->get('/dashboard')->assertOk()->assertSee('id="bottomNav"', false);

        $this->assertSame(['Home', 'DTR', 'PDS', 'Leave'], $this->tabs());
    }

    /** The bottom bar's own markup: from <nav id="bottomNav"> to its </nav>. */
    private function bar(string $html): string
    {
        preg_match('~<nav id="bottomNav".*?</nav>~s', $html, $match);

        return $match[0] ?? '';
    }

    public function test_the_current_page_lights_its_tab_and_other_pages_light_more(): void
    {
        $this->actingAs(User::where('role', 'Administrator')->firstOrFail(), 'web');

        $bar = $this->bar($this->get('/dtr')->assertOk()->getContent());
        $this->assertMatchesRegularExpression('~title="Daily Time Record"\s+aria-current="page"~', $bar);
        $this->assertSame(1, substr_count($bar, 'aria-current="page"'), 'one tab lit');

        // Settings has no tab of its own, so "More" is lit (its icon in the disc).
        $bar = $this->bar($this->get('/settings')->assertOk()->getContent());
        $this->assertStringNotContainsString('aria-current="page"', $bar);
        $this->assertMatchesRegularExpression('~data-drawer-open[^>]*font-semibold~s', $bar);
    }
}
