<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveCredit;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every leave type the filing form offers, run from filing to the Mayor's
 * approval, and the start every employee now has: no credits until HR posts
 * them. LeaveWorkflowTest covers who may act at each stop; this covers that
 * each kind of leave gets through and draws on the right balance.
 */
class LeaveTypesEndToEndTest extends TestCase
{
    use DatabaseTransactions;

    private const BALANCES = ['vl', 'sl', 'special_pl', 'servcred_leave', 'well_leave'];

    private Employee $applicant;
    private Employee $supervisor;
    private Employee $mayor;
    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->applicant, $this->supervisor, $hrHead, $this->mayor, $viceMayor]
            = Employee::where('emp_status', 1)->orderBy('id')->take(5)->get()->all();

        $esign = Crypt::encrypt($this->png());
        foreach ([$this->applicant, $this->supervisor, $hrHead, $this->mayor, $viceMayor] as $person) {
            $person->esign = $esign;
            $person->supervisor = null;
            $person->save();
        }

        $this->applicant->supervisor = $this->supervisor->id;
        $this->applicant->save();

        $this->mayor->emp_status = 5;
        $this->mayor->save();

        LeaveApplication::where('empid', $this->applicant->emp_ID)->delete();
        Setting::query()->update(['hr' => $hrHead->id, 'mayor' => $this->mayor->id, 'vice_mayor' => $viceMayor->id]);

        $this->hr = User::where('role', 'HR Administrator')->firstOrFail();
        $this->hr->access = null;
        $this->hr->save();
    }

    protected function tearDown(): void
    {
        foreach (LeaveApplication::whereNotNull('gen_app')->where('empid', $this->applicant->emp_ID ?? '')->pluck('gen_app') as $path) {
            @unlink(storage_path('app/' . $path));
        }

        parent::tearDown();
    }

    private function as($user, string $guard): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, $guard);
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(20, 10);
        ob_start();
        imagepng($image);
        imagedestroy($image);

        return ob_get_clean();
    }

    private function setBalances(array $balances): void
    {
        $this->applicant->forceFill(array_merge(array_fill_keys(self::BALANCES, 0), $balances))->save();
    }

    private function balances(): array
    {
        $fresh = $this->applicant->fresh();

        return collect(self::BALANCES)->mapWithKeys(fn ($column) => [$column => (float) $fresh->{$column}])->all();
    }

    private function file(int $type, float $days): LeaveApplication
    {
        $this->as($this->applicant, 'employee')
            ->from('/leave')
            ->post('/leave/create', [
                'empid' => $this->applicant->emp_ID,
                'leave_type' => $type,
                'leave_purpose' => $type == 3 ? 4 : 1,
                'leave_detail' => ['', 'Dumaguete', '', ''],
                'date_range' => '2026-12-14 to 2026-12-15',
                'days' => $days,
                'date_filing' => '2026-12-03',
            ])
            ->assertRedirect('/leave')
            ->assertSessionHas('success');

        return LeaveApplication::where('empid', $this->applicant->emp_ID)->latest('id')->firstOrFail();
    }

    /** HR has checked the days; everything after that, to the Mayor's signature. */
    private function signThrough(LeaveApplication $leave): LeaveApplication
    {
        $this->as($this->applicant, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 0])->assertOk();
        $this->as($this->hr, 'web')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 1])->assertOk();
        $this->as($this->supervisor, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 2])->assertOk();
        $this->as($this->mayor, 'employee')->postJson('/leave/approve-pres', ['id' => $leave->id, 'by' => 3])->assertOk();

        $leave->refresh();
        $this->assertSame('4', (string) $leave->status, 'approved by the Mayor');
        $this->assertSame(2, (int) $leave->history, 'closed and moved to history');

        return $leave;
    }

    /** The six types the filing form lets an employee choose, and what each draws on. */
    public static function selectableTypes(): array
    {
        return [
            'vacation'               => [1, ['vl' => -2]],
            'mandatory / forced'     => [2, ['vl' => -2]],
            'sick'                   => [3, ['sl' => -2]],
            'special privilege'      => [6, ['special_pl' => -2]],
            'vacation service credit' => [14, ['servcred_leave' => -2]],
            'wellness'               => [15, ['well_leave' => -2]],
        ];
    }

    #[DataProvider('selectableTypes')]
    public function test_each_leave_type_runs_from_filing_to_final_approval(int $type, array $drawn): void
    {
        $start = ['vl' => 10, 'sl' => 10, 'special_pl' => 3, 'servcred_leave' => 5, 'well_leave' => 5];
        $this->setBalances($start);

        $leave = $this->file($type, 2);
        $this->assertSame($type, (int) $leave->leave_type);

        $this->as($this->hr, 'web')
            ->postJson('/leave/leave-wpay', ['id' => $leave->id, 'holiday' => 0, 'day_wpay' => 0])
            ->assertOk()->assertJson(['success' => true, 'withpay' => 2]);

        $this->signThrough($leave);

        $expected = $start;
        foreach ($drawn as $column => $change) {
            $expected[$column] += $change;
        }
        $this->assertEquals($expected, $this->balances(), 'only the matching balance is drawn on, once');

        // The finished form (CS Form 6) opens for the employee and for HR.
        $this->as($this->applicant, 'employee')->get('/leave/preview-leave/' . $leave->id)->assertOk();
        $this->as($this->hr, 'web')->get('/leave/preview-leave/' . $leave->id)->assertOk();
        $this->as($this->applicant, 'employee')->get('/leave/history')
            ->assertOk()->assertViewHas('leaveApplication', fn ($rows) => $rows->contains('id', $leave->id));
    }

    #[DataProvider('selectableTypes')]
    public function test_with_no_credits_yet_hr_cannot_check_the_days_as_paid(int $type): void
    {
        $this->setBalances([]);

        $leave = $this->file($type, 2);

        $this->as($this->hr, 'web')
            ->postJson('/leave/leave-wpay', ['id' => $leave->id, 'holiday' => 0, 'day_wpay' => 0])
            ->assertStatus(400)->assertJson(['error' => 'Insufficient leave credits']);

        $this->assertSame('0', (string) $leave->fresh()->emp_esign, 'still waiting on HR');
    }

    public function test_with_no_credits_yet_the_leave_can_go_through_without_pay(): void
    {
        $this->setBalances([]);

        $leave = $this->file(1, 2);

        $this->as($this->hr, 'web')
            ->postJson('/leave/leave-wpay', ['id' => $leave->id, 'holiday' => 0, 'day_wpay' => 2])
            ->assertOk()->assertJson(['withpay' => 0, 'withoutpay' => 2]);

        $leave = $this->signThrough($leave);

        $this->assertEquals(2, (float) $leave->day_wpay);
        $this->assertEquals(array_fill_keys(self::BALANCES, 0.0), $this->balances(), 'nothing to draw on, nothing drawn');
    }

    public function test_hr_posts_the_opening_balance_and_the_leave_then_draws_on_it(): void
    {
        $this->setBalances([]);

        $this->as($this->hr, 'web')
            ->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-create', [
                'empid' => $this->applicant->id,
                'starting' => 1, 'vl' => 15, 'sl' => 15, 'days' => '',
                'remarks' => 'Opening balance', 'date' => '2026-12',
            ])
            ->assertRedirect('/leaves/' . $this->applicant->id)
            ->assertSessionHas('success');

        $this->assertEquals(15, $this->balances()['vl']);
        $this->assertEquals(15, $this->balances()['sl']);
        $this->assertTrue(LeaveCredit::where('empid', $this->applicant->emp_ID)->where('remarks', 'Opening balance')->where('stat', 0)->exists(),
            'the opening balance is the starting entry in the credit history');

        // Entered once: a second starting balance is refused and changes nothing.
        $this->as($this->hr, 'web')
            ->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-create', ['empid' => $this->applicant->id, 'starting' => 1, 'vl' => 5, 'sl' => 5])
            ->assertSessionHas('error');
        $this->assertEquals(15, $this->balances()['vl']);

        // A month's earned credits still need the days of service.
        $this->as($this->hr, 'web')
            ->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-create', ['empid' => $this->applicant->id, 'vl' => 1.25, 'sl' => 1.25, 'date' => '2026-12'])
            ->assertSessionHasErrors('days');
        $this->as($this->hr, 'web')
            ->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-create', ['empid' => $this->applicant->id, 'days' => 30, 'vl' => 1.25, 'sl' => 1.25, 'date' => '2026-12'])
            ->assertSessionHas('success');
        $this->assertEquals(16.25, $this->balances()['vl']);

        $leave = $this->file(1, 3);
        $this->as($this->hr, 'web')
            ->postJson('/leave/leave-wpay', ['id' => $leave->id, 'holiday' => 0, 'day_wpay' => 0])
            ->assertOk();
        $this->signThrough($leave);

        $this->assertEquals(13.25, $this->balances()['vl']);
        $this->assertEquals(16.25, $this->balances()['sl']);
    }

    public function test_an_employee_cannot_give_themselves_leave_credits(): void
    {
        $this->setBalances([]);

        $this->as($this->applicant, 'employee')
            ->postJson('/employees/employee-update', ['id' => $this->applicant->id, 'column' => 'vl', 'value' => 999])
            ->assertForbidden();
        $this->as($this->applicant, 'employee')
            ->postJson('/employees/employee-update', ['id' => $this->applicant->id, 'column' => 'special_pl', 'value' => 999])
            ->assertForbidden();
        $this->as($this->applicant, 'employee')
            ->post('/leaves/leaves-create', ['empid' => $this->applicant->id, 'starting' => 1, 'vl' => 999, 'sl' => 999])
            ->assertForbidden();
        $this->as($this->applicant, 'employee')
            ->post('/leaves/leaves-deduct', ['empid' => $this->applicant->id, 'vl' => 0, 'sl' => 0])
            ->assertForbidden();

        $this->assertEquals(array_fill_keys(self::BALANCES, 0.0), $this->balances());
        $this->assertFalse(LeaveCredit::where('empid', $this->applicant->emp_ID)->exists());

        // HR's credits screen sends an employee to their own leave screen.
        $this->as($this->applicant, 'employee')->get('/leaves/' . $this->supervisor->id)->assertRedirect(route('leavesReadEmp'));
    }

    public function test_an_employee_still_edits_their_own_personal_data_sheet_and_no_one_elses(): void
    {
        $this->as($this->applicant, 'employee')
            ->postJson('/employees/employee-update', ['id' => $this->applicant->id, 'column' => 'mobile', 'value' => '09171234567'])
            ->assertOk();
        $this->assertSame('09171234567', $this->applicant->fresh()->mobile);

        $before = $this->supervisor->fresh()->mobile;
        $this->as($this->applicant, 'employee')
            ->postJson('/employees/employee-update', ['id' => $this->supervisor->id, 'column' => 'mobile', 'value' => '09999999999'])
            ->assertForbidden();
        $this->assertSame($before, $this->supervisor->fresh()->mobile);

        // HR still sets the other balances from the leave screen.
        $this->as($this->hr, 'web')
            ->postJson('/employees/employee-update', ['id' => $this->applicant->id, 'column' => 'special_pl', 'value' => 3])
            ->assertOk();
        $this->assertEquals(3, $this->balances()['special_pl']);
    }
}
