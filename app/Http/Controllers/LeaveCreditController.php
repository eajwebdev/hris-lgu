<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Employee;
use App\Models\LeaveCredit;
use App\Models\Notification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LeaveCreditController extends Controller
{
    public function getGuard()
    {
        if(\Auth::guard('web')->check()) {
            return 'web';
        } elseif(\Auth::guard('employee')->check()) {
            return 'employee';
        }
    }

    /**
     * Leave credits are HR's to change. These routes used to be open to any
     * signed-in employee, who could post credits to themselves.
     */
    private function hrOnly(): void
    {
        abort_unless($this->getGuard() === 'web', 403, 'Only HR can change leave credits.');
    }

    /**
     * The month a ledger entry is for, as the date column stores it. The
     * dialogs send a month ("2026-12", from <input type="month">), which a
     * DATE column refuses, so every add and deduct used to fail; it is kept
     * as the first of that month.
     */
    private function creditMonth(?string $value): string
    {
        $value = trim((string) $value);
        $month = preg_match('/^\d{4}-\d{2}$/', $value)
            ? Carbon::createFromFormat('!Y-m', $value)
            : ($value !== '' ? Carbon::parse($value) : Carbon::now());

        return $month->startOfMonth()->toDateString();
    }

    public function leavesRead($id = null){
        // An employee's own credits are on their filing screen; this one lets
        // HR open anybody's.
        if ($this->getGuard() !== 'web') {
            return redirect()->route('leavesReadEmp');
        }

        $emplalls = Employee::leaveEligible()->get();
        $guard = $this->getGuard();
        // From the menu there is no id: the HR account's own id is a users id,
        // not an employee's, and used to open whichever employee shared it.
        $empid = $id ?: optional($emplalls->sortBy(fn ($emp) => strtolower($emp->lname . ' ' . $emp->fname))->first())->id;

        // Administrators have no employee record of their own, and the id in the
        // menu link may not exist, so fall back to the first active employee.
        $employee = Employee::find($empid) ?? $emplalls->first();

        if (!$employee) {
            return redirect()->route('dashboard')->with('error', 'No active employees on record yet.');
        }

        $empid = $employee->id;

        $leaves = LeaveCredit::where('empid', $employee->emp_ID)
        ->join('users', 'leave_credits.add_by', '=', 'users.id')
        ->select('leave_credits.*', 'users.fname', 'users.mname', 'users.lname')
        ->orderBy('leave_credits.created_at', 'desc')
        ->get();    

        return view('leaves.emp-leaves', compact('leaves', 'guard', 'employee', 'emplalls', 'empid'));
    }
    
    public function leavesReadEmp(){
        $guard = $this->getGuard();

        // The filing screen is the employee's own. An HR account reaching it
        // has no employee record of its own (the page died on the missing
        // employee picker); its leave screen is the credits one.
        if ($guard === 'web') {
            return redirect()->route('leavesRead');
        }
        $empid = auth()->guard($guard)->user()->id;
        $employee = Employee::find($empid);

        if (!$employee) {
            return redirect()->route('dashboard')->with('error', 'Employee record not found.');
        }
        $leaves = LeaveCredit::where('empid', $employee->emp_ID)
        ->join('users', 'leave_credits.add_by', '=', 'users.id')
        ->select('leave_credits.*', 'users.fname', 'users.mname', 'users.lname')
        ->orderBy('leave_credits.created_at', 'desc')
        ->get();    

        return view('leaves.emp-leaves', compact('leaves', 'guard', 'employee'));
    }

    /**
     * Add to an employee's leave credits, either:
     *   - a month's earned credits (days of service, 1 to 30, with the SL / VL
     *     the CSC table gives for them), or
     *   - the starting balance (`starting`): what they had already earned
     *     before this system, entered once. Employees start at zero, so this is
     *     how HR brings over the balance from the old leave card. It is the
     *     ledger's stat-0 entry, corrected later rather than added twice.
     */
    public function leavesCreate(Request $request)
    {
        $this->hrOnly();

        $starting = $request->boolean('starting');

        $request->validate([
            'empid' => 'required|exists:employees,id',
            'days' => $starting ? 'nullable' : 'required|integer|between:1,30',
            'sl' => 'required|numeric|min:0',
            'vl' => 'required|numeric|min:0',
            'date' => 'nullable|date_format:Y-m',
        ]);

        $employee = Employee::find($request->empid);

        if ($starting && LeaveCredit::where('empid', $employee->emp_ID)->where('stat', 0)->exists()) {
            return redirect()->back()->with('error', 'This employee already has a starting balance. Edit it in the credit history instead.');
        }

        // The balance and its ledger entry change together or not at all.
        DB::transaction(function () use ($request, $employee, $starting) {
            $employee->sl += $request->sl;
            $employee->vl += $request->vl;
            $employee->save();

            $leavecredit = LeaveCredit::create([
                'empid' => $employee->emp_ID,
                'days' => $starting ? 0 : $request->days,
                'earn_sl' => $request->sl,
                'earn_vl' => $request->vl,
                'remarks' => $request->remarks ?? ($starting ? 'Starting balance' : null),
                'date' => $this->creditMonth($request->date),
                'add_by' => auth()->guard('web')->id(),
                'stat' => $starting ? 0 : 1,
            ]);

            Notification::create([
                'empid' => $employee->emp_ID,
                'lapp_id' => $leavecredit->id,
                'category' => 1,
                'utype' => 'employee',
                'module' => 'leavecreditadd',
                'status' => 1,
            ]);
        });

        return redirect()->back()->with('success', $starting ? 'Starting balance saved.' : 'Save successfully.');
    }

    public function leavescreditDeduct(Request $request)
    {
        $this->hrOnly();

        $request->validate([
            'empid' => 'required|exists:employees,id',
            'sl' => 'required|numeric|min:0',
            'vl' => 'required|numeric|min:0',
            'date' => 'nullable|date_format:Y-m',
        ]);

        DB::transaction(function () use ($request) {
            $employee = Employee::whereKey($request->empid)->lockForUpdate()->first();

            $leavecredit = LeaveCredit::create([
                'empid' => $employee->emp_ID,
                'days' => 0,
                'earn_sl' => $request->sl,
                'earn_vl' => $request->vl,
                'remarks' => $request->remarks,
                'date' => $this->creditMonth($request->date),
                'add_by' => auth()->guard('web')->id(),
                'stat' => 1,
            ]);

            $this->moveBalance($employee, -(float) $request->sl, -(float) $request->vl);

            Notification::create([
                'empid' => $employee->emp_ID,
                'lapp_id' => $leavecredit->id,
                'category' => 1,
                'utype' => 'employee',
                'module' => 'leavecreditadd',
                'status' => 1,
            ]);
        });

        return redirect()->back()->with('success', 'Save successfully.');
    }

    public function leavesEdit(Request $request){
        $this->hrOnly();
        $leavecredit = LeaveCredit::find($request->id);

        if (!$leavecredit) {
            return response()->json(['message' => 'That credit entry no longer exists.'], 404);
        }

        return response()->json([
            'data'=> $leavecredit,
        ]);
    }

    /*
     * A ledger entry is one of three kinds, and each moves the balance its own
     * way: the starting balance (stat 0) and a month earned (stat 1, days > 0)
     * add to it; a deduction (stat 1, days 0) takes from it. An edit or a
     * delete undoes the entry's old effect and applies the new one, on the
     * employee the entry belongs to. These used to trust the employee id the
     * form posted, apply "earned" arithmetic to deductions (and the reverse),
     * and turn an edited starting balance into a deduction.
     */

    private function kindOf(LeaveCredit $entry): string
    {
        if ((string) $entry->stat === '0') {
            return 'starting';
        }

        return (float) $entry->days == 0 ? 'deduction' : 'earned';
    }

    /** +1 if the entry added to the balance, -1 if it took from it. */
    private function signOf(LeaveCredit $entry): int
    {
        return $this->kindOf($entry) === 'deduction' ? -1 : 1;
    }

    private function moveBalance(Employee $employee, float $sl, float $vl): void
    {
        $employee->sl = round((float) $employee->sl + $sl, 3);
        $employee->vl = round((float) $employee->vl + $vl, 3);
        $employee->save();
    }

    /** The entry and its owner, both locked; null if either is gone. */
    private function lockedEntry($id): ?array
    {
        $entry = LeaveCredit::lockForUpdate()->find($id);
        $employee = $entry ? Employee::where('emp_ID', $entry->empid)->lockForUpdate()->first() : null;

        return $entry && $employee ? [$entry, $employee] : null;
    }

    public function leavescreditDeductUpdate(Request $request){
        $this->hrOnly();

        $request->validate([
            'lcid' => 'required|integer',
            'sl' => 'required|numeric|min:0',
            'vl' => 'required|numeric|min:0',
            'date' => 'nullable|date_format:Y-m',
        ]);

        return DB::transaction(function () use ($request) {
            [$entry, $employee] = $this->lockedEntry($request->lcid) ?? [null, null];
            if (!$entry) {
                return redirect()->back()->with('error', 'That credit entry no longer exists.');
            }
            if ($this->kindOf($entry) !== 'deduction') {
                return redirect()->back()->with('error', 'That entry is not a deduction.');
            }

            // Give back the old deduction, take the new one.
            $this->moveBalance($employee, (float) $entry->earn_sl - (float) $request->sl, (float) $entry->earn_vl - (float) $request->vl);

            $entry->update([
                'earn_sl' => $request->sl,
                'earn_vl' => $request->vl,
                'remarks' => $request->remarks,
                // A deduction keeps the month it was made in unless one is given.
                'date' => $request->filled('date') ? $this->creditMonth($request->date) : $entry->date,
                'add_by' => auth()->guard('web')->id(),
            ]);

            return redirect()->back()->with('success', 'Save successfully.');
        });
    }

    public function leavesUpdate(Request $request)
    {
        $this->hrOnly();

        $request->validate([
            'lcid' => 'required|integer',
            'sl' => 'required|numeric|min:0',
            'vl' => 'required|numeric|min:0',
            'date' => 'nullable|date_format:Y-m',
        ]);

        return DB::transaction(function () use ($request) {
            [$entry, $employee] = $this->lockedEntry($request->lcid) ?? [null, null];
            if (!$entry) {
                return redirect()->back()->with('error', 'That credit entry no longer exists.');
            }

            $kind = $this->kindOf($entry);
            if ($kind === 'deduction') {
                return redirect()->back()->with('error', 'Edit a deduction with its own form.');
            }
            if ($kind === 'earned') {
                $request->validate(['days' => 'required|integer|between:1,30']);
            }

            // Take off what the entry added, add the corrected figures.
            $this->moveBalance($employee, (float) $request->sl - (float) $entry->earn_sl, (float) $request->vl - (float) $entry->earn_vl);

            $entry->update([
                // The starting balance stays the starting balance: no days.
                'days' => $kind === 'starting' ? 0 : $request->days,
                'earn_sl' => $request->sl,
                'earn_vl' => $request->vl,
                'remarks' => $request->remarks,
                'date' => $request->filled('date') ? $this->creditMonth($request->date) : $entry->date,
                'add_by' => auth()->guard('web')->id(),
            ]);

            return redirect()->back()->with('success', 'Save successfully.');
        });
    }

    public function leavesDelete($id, $empid){
        $this->hrOnly();

        return DB::transaction(function () use ($id) {
            [$entry, $employee] = $this->lockedEntry($id) ?? [null, null];
            if (!$entry) {
                return response()->json(['status' => 404, 'message' => 'That credit entry no longer exists.'], 404);
            }
            // The starting balance is corrected, never removed (the screen
            // already said so; a direct post used to remove it anyway).
            if ($this->kindOf($entry) === 'starting') {
                return response()->json(['status' => 422, 'message' => 'The starting balance cannot be deleted. Edit it instead.'], 422);
            }

            $sign = $this->signOf($entry);
            $this->moveBalance($employee, -$sign * (float) $entry->earn_sl, -$sign * (float) $entry->earn_vl);
            $entry->delete();

            return response()->json([
                'status'=>200,
                'sl' =>  $employee->sl,
                'vl' => $employee->vl,
                'message'=>"Deleted Successfully",
            ]);
        });
    }
}
