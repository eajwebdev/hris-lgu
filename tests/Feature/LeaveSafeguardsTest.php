<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveCredit;
use App\Models\Office;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * The holes found reviewing the leave module, one test each: who may act on
 * an application, what each action may do to it, the credit history, and the
 * printed form and transmittal.
 */
class LeaveSafeguardsTest extends TestCase
{
    use DatabaseTransactions;

    private Employee $applicant;
    private Employee $supervisor;
    private Employee $hrHead;
    private Employee $mayor;
    private Employee $viceMayor;
    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->applicant, $this->supervisor, $this->hrHead, $this->mayor, $this->viceMayor]
            = Employee::where('emp_status', 1)->orderBy('id')->take(5)->get()->all();

        $esign = Crypt::encrypt($this->png());
        foreach ([$this->applicant, $this->supervisor, $this->hrHead, $this->mayor, $this->viceMayor] as $person) {
            $person->esign = $esign;
            $person->supervisor = null;
            $person->save();
        }

        $this->applicant->forceFill([
            'supervisor' => $this->supervisor->id, 'vl' => 10, 'sl' => 10,
            'special_pl' => 3, 'servcred_leave' => 0, 'well_leave' => 0,
        ])->save();
        $this->mayor->emp_status = 5;
        $this->mayor->save();

        LeaveApplication::where('empid', $this->applicant->emp_ID)->delete();
        LeaveCredit::where('empid', $this->applicant->emp_ID)->delete();
        Setting::query()->update(['hr' => $this->hrHead->id, 'mayor' => $this->mayor->id, 'vice_mayor' => $this->viceMayor->id]);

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

    private function file(int $type = 1, float $days = 2, array $extra = []): LeaveApplication
    {
        $this->as($this->applicant, 'employee')->from('/leave')->post('/leave/create', $extra + [
            'empid' => $this->applicant->emp_ID, 'leave_type' => $type, 'leave_purpose' => $type == 3 ? 4 : 1,
            'leave_detail' => ['Dumaguete'], 'date_range' => '2026-12-14 to 2026-12-15',
            'days' => $days, 'date_filing' => '2026-12-03',
        ])->assertSessionHas('success');

        return LeaveApplication::where('empid', $this->applicant->emp_ID)->latest('id')->firstOrFail();
    }

    private function checkDays(LeaveApplication $leave, float $withoutPay = 0): void
    {
        $this->as($this->hr, 'web')->postJson('/leave/leave-wpay', ['id' => $leave->id, 'holiday' => 0, 'day_wpay' => $withoutPay])->assertOk();
    }

    /** Filed, days checked, signed by the employee, approved by the HRMO. */
    private function toSupervisor(int $type = 1, float $days = 2): LeaveApplication
    {
        $leave = $this->file($type, $days);
        $this->checkDays($leave);
        $this->as($this->applicant, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 0])->assertOk();
        $this->as($this->hr, 'web')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 1])->assertOk();

        return $leave->fresh();
    }

    private function toMayor(): LeaveApplication
    {
        $leave = $this->toSupervisor();
        $this->as($this->supervisor, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 2])->assertOk();

        return $leave->fresh();
    }

    // ------------------------------------------------------- who may act

    public function test_an_oic_cannot_sign_their_own_leave(): void
    {
        $office = Office::where('id', '>', 2)->firstOrFail();
        $office->update(['oic_id' => $this->applicant->id]);
        $this->applicant->update(['emp_dept' => $office->id]);

        $leave = $this->toSupervisor();

        $this->as($this->applicant, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 2])->assertForbidden();
        $this->as($this->applicant, 'employee')->postJson('/leave/return', ['id' => $leave->id, 'to' => 2])->assertForbidden();
        $this->assertSame('2', (string) $leave->fresh()->status);
        $this->assertEquals(10, (float) $this->applicant->fresh()->vl);
    }

    public function test_the_vice_mayor_cannot_give_final_approval_to_their_own_leave(): void
    {
        Setting::query()->update(['vice_mayor' => $this->applicant->id]);
        $leave = $this->toMayor();

        $this->as($this->applicant, 'employee')->postJson('/leave/approve-pres', ['id' => $leave->id, 'by' => 3])->assertForbidden();
        $this->as($this->applicant, 'employee')->postJson('/leave/dis-approve', ['id' => $leave->id, 'by' => 3, 'remarks' => 'x'])->assertForbidden();
        $this->as($this->applicant, 'employee')->postJson('/leave/return', ['id' => $leave->id, 'to' => 3])->assertForbidden();

        $this->as($this->mayor, 'employee')->postJson('/leave/approve-pres', ['id' => $leave->id, 'by' => 3])->assertOk();
    }

    public function test_hr_without_the_leave_right_cannot_act_on_applications(): void
    {
        $leave = $this->file();
        $this->hr->access = '1,1,1,1,1,1,1,0';
        $this->hr->save();

        $this->as($this->hr, 'web')->postJson('/leave/leave-wpay', ['id' => $leave->id, 'holiday' => 0, 'day_wpay' => 0])->assertForbidden();
        $this->as($this->hr, 'web')->postJson('/leave/cacelLeave/' . $leave->id)->assertForbidden();
        $this->assertNotNull($leave->fresh());
    }

    // ---------------------------------------------- what an action may do

    public function test_return_and_undo_cannot_skip_hrs_check_of_the_days(): void
    {
        $leave = $this->file(6, 3); // Special Privilege, 3 days against a balance of 3

        $this->as($this->hr, 'web')->postJson('/leave/return', ['id' => $leave->id, 'to' => 1])->assertStatus(422);
        $this->as($this->hr, 'web')->postJson('/leave/undo', ['id' => $leave->id, 'to' => 1])->assertStatus(422);
        $this->assertSame('0', (string) $leave->fresh()->emp_esign, 'still waiting on HR to check the days');
    }

    public function test_undo_only_moves_back_and_takes_the_hrmo_signature_with_it(): void
    {
        $leave = $this->file();
        $this->checkDays($leave);

        // Not signed by the employee yet: cannot jump to the supervisor.
        $this->as($this->hr, 'web')->postJson('/leave/undo', ['id' => $leave->id, 'to' => 3])->assertStatus(422);
        $this->assertSame('1', (string) $leave->fresh()->status);

        $this->as($this->applicant, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 0])->assertOk();
        $this->as($this->hr, 'web')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 1])->assertOk();

        $this->as($this->hr, 'web')->postJson('/leave/undo', ['id' => $leave->id, 'to' => 2])->assertOk();
        $leave->refresh();
        $this->assertSame('1', (string) $leave->status);
        $this->assertNull($leave->hr_sign);
        $this->as($this->supervisor, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 2])->assertStatus(422);
    }

    public function test_one_application_at_a_time_includes_one_waiting_on_the_mayor(): void
    {
        $this->toMayor();

        $this->as($this->applicant, 'employee')->from('/leave')->post('/leave/create', [
            'empid' => $this->applicant->emp_ID, 'leave_type' => 1, 'leave_purpose' => 1,
            'date_range' => '2026-12-21', 'days' => 1,
        ])->assertSessionHas('error', 'One Leave Application at a time');
    }

    public function test_only_the_leave_types_the_form_offers_are_accepted(): void
    {
        foreach ([4, 5, 7, 8, 9, 10, 11, 12, 13] as $type) {
            $this->as($this->applicant, 'employee')->from('/leave')->post('/leave/create', [
                'empid' => $this->applicant->emp_ID, 'leave_type' => $type, 'date_range' => '2026-12-21', 'days' => 1,
            ])->assertSessionHasErrors('leave_type');
        }
        $this->as($this->applicant, 'employee')->from('/leave')->post('/leave/create', [
            'empid' => $this->applicant->emp_ID, 'leave_type' => 1, 'date_range' => 'next week', 'days' => 1,
        ])->assertSessionHasErrors('date_range');

        $this->assertFalse(LeaveApplication::where('empid', $this->applicant->emp_ID)->exists());
    }

    public function test_credits_spent_since_hr_checked_the_days_stop_the_supervisor(): void
    {
        $leave = $this->toSupervisor(1, 3);

        // HR takes 8 days of VL off in the meantime: 2 are left for a 3-day leave.
        $this->as($this->hr, 'web')->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-deduct', ['empid' => $this->applicant->id, 'vl' => 8, 'sl' => 0])->assertSessionHas('success');

        $this->as($this->supervisor, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 2])
            ->assertStatus(422)->assertJsonFragment(['success' => false]);
        $this->assertEquals(2, (float) $this->applicant->fresh()->vl, 'not overdrawn');
        $this->assertSame('2', (string) $leave->fresh()->status);
    }

    public function test_a_negative_sick_balance_does_not_inflate_the_vacation_taken(): void
    {
        $this->applicant->forceFill(['sl' => -1, 'vl' => 10])->save();
        $leave = $this->file(3, 2);
        $this->checkDays($leave);

        $leave->refresh();
        $this->assertEquals(0, (float) $leave->less_sl);
        $this->assertEquals(2, (float) $leave->less_vl);
    }

    public function test_hr_forwarding_signs_for_nobody_and_closes_the_employees_signature(): void
    {
        $leave = $this->file();
        $this->checkDays($leave);

        $this->as($this->hr, 'web')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 2])->assertOk();
        $leave->refresh();
        $this->assertSame('3', (string) $leave->status);
        $this->assertNotEquals(2, (int) $leave->sup_sign, 'the supervisor never signed');

        $this->as($this->applicant, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 0])->assertStatus(422);
    }

    // ------------------------------------------------------ credit history

    public function test_the_starting_balance_stays_one_and_its_edit_keeps_it_one(): void
    {
        $this->applicant->forceFill(['vl' => 0, 'sl' => 0])->save();

        // The form shown on an empty credit history.
        $this->as($this->hr, 'web')->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-create', ['empid' => $this->applicant->id, 'starting' => 1, 'sl' => 12.5, 'vl' => 20.042])
            ->assertSessionHas('success');
        $entry = LeaveCredit::where('empid', $this->applicant->emp_ID)->firstOrFail();
        $this->assertSame('0', (string) $entry->stat);
        $this->assertEquals(20.042, (float) $this->applicant->fresh()->vl, 'kept to three decimals');

        // The edit dialog posts days "0" for a starting balance.
        $this->as($this->hr, 'web')->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-update', ['lcid' => $entry->id, 'empid' => $this->applicant->id, 'days' => '0', 'sl' => 13, 'vl' => 21, 'date' => '2026-12'])
            ->assertSessionHas('success');
        $this->assertSame('0', (string) $entry->fresh()->stat);
        $this->assertEquals(21, (float) $this->applicant->fresh()->vl);
        $this->assertEquals(13, (float) $this->applicant->fresh()->sl);

        $this->as($this->hr, 'web')->postJson('/leaves/delete/' . $entry->id . '/' . $this->applicant->id)->assertStatus(422);
        $this->assertNotNull($entry->fresh());
    }

    public function test_editing_and_deleting_entries_moves_the_right_balance_the_right_way(): void
    {
        $this->applicant->forceFill(['vl' => 10, 'sl' => 10])->save();

        $this->as($this->hr, 'web')->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-deduct', ['empid' => $this->applicant->id, 'vl' => 2, 'sl' => 0, 'date' => '2026-03']);
        $deduction = LeaveCredit::where('empid', $this->applicant->emp_ID)->latest('id')->firstOrFail();
        $this->assertEquals(8, (float) $this->applicant->fresh()->vl);

        // A deduction of 2 corrected to 3 takes one more, and keeps its month.
        $supervisorVl = (float) $this->supervisor->fresh()->vl;
        $this->as($this->hr, 'web')->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-deduct-update', ['lcid' => $deduction->id, 'empid' => $this->supervisor->id, 'vl' => 3, 'sl' => 0])
            ->assertSessionHas('success');
        $this->assertEquals(7, (float) $this->applicant->fresh()->vl);
        $this->assertSame('2026-03-01', substr((string) $deduction->fresh()->date, 0, 10));
        $this->assertEquals($supervisorVl, (float) $this->supervisor->fresh()->vl,
            'the posted employee id is ignored; the entry belongs to the applicant');

        // The earned-credit form cannot turn a deduction around.
        $this->as($this->hr, 'web')->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-update', ['lcid' => $deduction->id, 'empid' => $this->applicant->id, 'days' => 1, 'vl' => 3, 'sl' => 0])
            ->assertSessionHas('error');

        // Deleting the deduction gives the 3 back.
        $this->as($this->hr, 'web')->postJson('/leaves/delete/' . $deduction->id . '/' . $this->applicant->id)->assertOk();
        $this->assertEquals(10, (float) $this->applicant->fresh()->vl);

        $this->as($this->hr, 'web')->postJson('/leaves/leaves-edit/999999999')->assertNotFound();
    }

    public function test_a_months_credits_are_kept_to_three_decimals(): void
    {
        $this->applicant->forceFill(['vl' => 0, 'sl' => 0])->save();

        $this->as($this->hr, 'web')->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-create', ['empid' => $this->applicant->id, 'days' => 1, 'sl' => 0.042, 'vl' => 0.042, 'date' => '2026-11']);
        $this->as($this->hr, 'web')->from('/leaves/' . $this->applicant->id)
            ->post('/leaves/leaves-create', ['empid' => $this->applicant->id, 'days' => 3, 'sl' => 0.125, 'vl' => 0.125, 'date' => '2026-12']);

        $this->assertEquals(0.167, (float) $this->applicant->fresh()->vl);
    }

    public function test_hrs_leave_menu_opens_an_eligible_employee(): void
    {
        $this->as($this->hr, 'web')->get('/leaves')->assertOk()
            ->assertViewHas('employee', fn ($employee) => $employee->isLeaveEligible());
    }

    // ------------------------------------------- form, report, dashboard

    public function test_the_signed_form_is_kept_out_of_public_storage(): void
    {
        $leave = $this->toMayor();
        $this->as($this->mayor, 'employee')->postJson('/leave/approve-pres', ['id' => $leave->id, 'by' => 3])->assertOk();

        $path = $leave->fresh()->gen_app;
        $this->assertStringStartsWith('leave-forms/', $path);
        $this->assertFileExists(storage_path('app/' . $path));
        $this->assertFileDoesNotExist(storage_path('app/public/' . $path));

        $this->as($this->applicant, 'employee')->postJson('/leave/get-pdf-path', ['id' => $leave->id])
            ->assertOk()->assertJson(['path' => route('previewLeave', $leave->id)]);
    }

    public function test_the_transmittal_prints_with_only_a_vice_mayor_chosen(): void
    {
        $this->toMayor();
        Setting::query()->update(['mayor' => null]);

        $this->as($this->hr, 'web')->post('/leave/leaves-report', ['date' => '2026-12-31 to 2026-12-01'])
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_hr_dashboard_counts_applications_waiting_on_the_hrmo(): void
    {
        $leave = $this->file();
        $this->assertTrue(LeaveApplication::waitingOnHr()->whereKey($leave->id)->exists(), 'days to check');

        $this->checkDays($leave);
        $this->assertFalse(LeaveApplication::waitingOnHr()->whereKey($leave->id)->exists(), 'with the employee to sign');

        $this->as($this->applicant, 'employee')->postJson('/leave/approve', ['id' => $leave->id, 'by' => 0])->assertOk();
        $this->assertTrue(LeaveApplication::waitingOnHr()->whereKey($leave->id)->exists(), 'signed, waiting on the HRMO');
    }
}
