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
            ->assertSee('data-sheet-open="moreSheet"', false)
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
        $this->assertMatchesRegularExpression('~data-sheet-open="moreSheet"[^>]*font-semibold~s', $bar);
    }

    public function test_more_opens_a_sheet_of_every_other_page(): void
    {
        $this->actingAs(User::where('role', 'Administrator')->firstOrFail(), 'web');

        $html = $this->get('/dashboard')->assertOk()->getContent();
        preg_match('~<dialog id="moreSheet".*?</dialog>~s', $html, $match);
        $sheet = $match[0] ?? '';
        $this->assertNotSame('', $sheet, 'the sheet is on the page');

        // Pages that are not tabs, the Careers submenu opened out into tiles...
        foreach (['Offices', 'Tardiness', 'SPMS', 'Positions &amp; Vacancies', 'Applications', 'Selection Board', 'Users', 'Settings'] as $page) {
            $this->assertStringContainsString('>' . $page . '</span>', $sheet, $page);
        }
        // ...but not the tabs themselves, nor the submenu's own "#" parent.
        foreach (['DTR', 'Employees', 'Leave', 'Careers'] as $tab) {
            $this->assertStringNotContainsString('>' . $tab . '</span>', $sheet, $tab);
        }
        $this->assertStringNotContainsString('href="#"', $sheet);
        $this->assertStringContainsString('Sign out', $sheet);
    }
}
