<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Leave credits are earned in thousandths: the CSC table gives 0.042 for one
 * day of service, 0.125 for three, 1.25 for a full month, and HR's credit
 * screens take three decimals. The columns kept two, so every partial month
 * was rounded on the way in (0.042 -> 0.04, 0.125 -> 0.13) and balances drifted
 * from the leave card a little with every entry, edit and leave.
 *
 * Widened to decimal(10,3); nullability and defaults are kept as they were.
 */
return new class extends Migration
{
    /** table => [column => [nullable, default]] */
    private array $columns = [
        'employees' => [
            'vl' => [false, 0], 'sl' => [false, 0], 'mat_leave' => [false, 0], 'special_pl' => [false, 0],
            'solo_pl' => [false, 0], 'study_leave' => [false, 0], 'vawc_leave' => [false, 0],
            'rehab_leave' => [false, 0], 'benefits_leave' => [false, 0], 'calamity_leave' => [false, 0],
            'adopt_leave' => [false, 0], 'servcred_leave' => [false, 0], 'well_leave' => [false, 0],
        ],
        'leave_credits' => [
            'days' => [false, 0], 'earn_sl' => [false, 0], 'earn_vl' => [false, 0],
        ],
        'leave_applications' => [
            'days' => [true, null], 'total_vl' => [true, null], 'total_sl' => [true, null],
            'less_vl' => [true, null], 'less_sl' => [true, null], 'day_wpay' => [true, 0],
        ],
    ];

    public function up(): void
    {
        $this->resize(10, 3);
    }

    public function down(): void
    {
        $this->resize(8, 2);
    }

    private function resize(int $total, int $places): void
    {
        foreach ($this->columns as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $present = array_filter(array_keys($columns), fn ($column) => Schema::hasColumn($table, $column));

            Schema::table($table, function (Blueprint $blueprint) use ($columns, $present, $total, $places) {
                foreach ($present as $column) {
                    [$nullable, $default] = $columns[$column];
                    $definition = $blueprint->decimal($column, $total, $places)->nullable($nullable);
                    if ($default !== null) {
                        $definition->default($default);
                    }
                    $definition->change();
                }
            });
        }
    }
};
