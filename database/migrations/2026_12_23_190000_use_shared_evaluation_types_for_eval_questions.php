<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eval_questions', function (Blueprint $table) {
            if (Schema::hasColumn('eval_questions', 'evaluation_types')) {
                $table->dropColumn('evaluation_types');
            }
        });

        Schema::table('eval_questions', function (Blueprint $table) {
            $table->foreignId('evaluation_type_id')
                ->nullable()
                ->after('question_text')
                ->constrained('evaluation_types')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('eval_questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('evaluation_type_id');
            $table->json('evaluation_types')->nullable()->after('question_text');
        });
    }
};
