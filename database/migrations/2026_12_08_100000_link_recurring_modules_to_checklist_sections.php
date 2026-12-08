<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_training_modules', function (Blueprint $table) {
            $table->foreignId('form_id')
                ->nullable()
                ->after('targeted_department_id')
                ->constrained('forms', 'id', 'rtm_form_fk')
                ->nullOnDelete();
            $table->foreignId('form_section_id')
                ->nullable()
                ->after('form_id')
                ->constrained('form_sections', 'id', 'rtm_section_fk')
                ->nullOnDelete();
            $table->decimal('score_threshold_percent', 5, 2)
                ->nullable()
                ->after('form_section_id');
        });

        Schema::create('evaluation_result_override_modules', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('evaluation_result_override_id')
                ->constrained('evaluation_result_overrides', 'id', 'erom_override_fk')
                ->cascadeOnDelete();
            $table->foreignId('recurring_training_module_id')
                ->constrained('recurring_training_modules', 'id', 'erom_module_fk')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(
                ['evaluation_result_override_id', 'recurring_training_module_id'],
                'eval_override_module_unique'
            );
        });

        Schema::table('td_kpi_assignments', function (Blueprint $table) {
            $table->boolean('content_from_evaluation')
                ->default(false)
                ->after('assigned_training_content_id');
        });
    }

    public function down(): void
    {
        Schema::table('td_kpi_assignments', function (Blueprint $table) {
            $table->dropColumn('content_from_evaluation');
        });

        Schema::dropIfExists('evaluation_result_override_modules');

        Schema::table('recurring_training_modules', function (Blueprint $table) {
            $table->dropForeign('rtm_section_fk');
            $table->dropColumn('form_section_id');
            $table->dropForeign('rtm_form_fk');
            $table->dropColumn('form_id');
            $table->dropColumn('score_threshold_percent');
        });
    }
};
