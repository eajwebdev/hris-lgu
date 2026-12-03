<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * employees.vl and employees.sl defaulted to 15, so every employee, whether
 * seeded or added by HR, started with 15 days of vacation and sick leave that
 * had never been earned and had no entry in leave_credits behind them.
 *
 * Employees now start with no leave balance. HR posts the opening balance
 * under Leave Credits, which also writes the leave_credits history entry.
 *
 * Existing rows are reset only while they still hold the untouched default
 * (exactly 15 / 15) and have neither a leave_credits entry nor a leave
 * application. A balance HR has actually posted, or one a filed leave has
 * drawn on, is never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees') || ! Schema::hasColumns('employees', ['vl', 'sl'])) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('vl', 8, 2)->default(0)->change();
            $table->decimal('sl', 8, 2)->default(0)->change();
        });

        $untouched = DB::table('employees')->where('vl', 15)->where('sl', 15);

        if (Schema::hasTable('leave_credits')) {
            $untouched->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('leave_credits')->whereColumn('leave_credits.empid', 'employees.emp_ID'));
        }
        if (Schema::hasTable('leave_applications')) {
            $untouched->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('leave_applications')->whereColumn('leave_applications.empid', 'employees.emp_ID'));
        }

        $untouched->update(['vl' => 0, 'sl' => 0]);
    }

    public function down(): void
    {
        // Only the column default is restored; balances reset in up() are not
        // put back, because nothing records which rows were reset.
        if (! Schema::hasTable('employees') || ! Schema::hasColumns('employees', ['vl', 'sl'])) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('vl', 8, 2)->default(15)->change();
            $table->decimal('sl', 8, 2)->default(15)->change();
        });
    }
};
