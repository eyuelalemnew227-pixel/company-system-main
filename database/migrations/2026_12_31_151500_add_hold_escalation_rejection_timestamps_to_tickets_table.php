<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'hold_at')) {
                $table->timestamp('hold_at')->nullable()->after('closed_at');
            }
            if (!Schema::hasColumn('tickets', 'escalation_at')) {
                $table->timestamp('escalation_at')->nullable()->after('hold_at');
            }
            if (!Schema::hasColumn('tickets', 'rejection_at')) {
                $table->timestamp('rejection_at')->nullable()->after('escalation_at');
            }
        });

        // Backfill latest hold/escalation/rejection timestamps from ticket_status_history
        if (Schema::hasTable('ticket_status_history')) {
            $pairs = [
                'hold' => 'hold_at',
                'escalated' => 'escalation_at',
                'rejected' => 'rejection_at',
            ];

            foreach ($pairs as $statusValue => $column) {
                $rows = DB::table('ticket_status_history')
                    ->where('new_status', $statusValue)
                    ->select('ticket_id', DB::raw('MAX(created_at) as last_at'))
                    ->groupBy('ticket_id')
                    ->get();

                foreach ($rows as $row) {
                    DB::table('tickets')
                        ->where('id', $row->ticket_id)
                        ->whereNull($column)
                        ->update([$column => $row->last_at]);
                }
            }

            // Also backfill completion rejections (done -> in_progress) for tickets with rejection_reason
            $completionRejections = DB::table('ticket_status_history')
                ->where('old_status', 'done')
                ->where('new_status', 'in_progress')
                ->whereNotNull('reason')
                ->whereRaw("TRIM(reason) != ''")
                ->select('ticket_id', DB::raw('MAX(created_at) as last_at'))
                ->groupBy('ticket_id')
                ->get();

            foreach ($completionRejections as $row) {
                DB::table('tickets')
                    ->where('id', $row->ticket_id)
                    ->whereNotNull('rejection_reason')
                    ->whereNull('rejection_at')
                    ->update(['rejection_at' => $row->last_at]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $columns = array_filter(
                ['hold_at', 'escalation_at', 'rejection_at'],
                fn (string $col) => Schema::hasColumn('tickets', $col)
            );

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};

