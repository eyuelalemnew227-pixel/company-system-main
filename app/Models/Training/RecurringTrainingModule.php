<?php

namespace App\Models\Training;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Form;
use App\Models\FormSection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringTrainingModule extends Model
{
    use HasFactory;

    protected $table = 'recurring_training_modules';

    protected $fillable = [
        'training_name',
        'description',
        'conducting_department_id',
        'trainer_employee_id',
        'targeted_department_id',
        'form_id',
        'form_section_id',
        'score_threshold_percent',
    ];

    protected $casts = [
        'score_threshold_percent' => 'decimal:2',
    ];

    public function conductingDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'conducting_department_id');
    }

    public function trainerEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'trainer_employee_id');
    }

    public function targetedDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'targeted_department_id');
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class, 'form_id');
    }

    public function formSection(): BelongsTo
    {
        return $this->belongsTo(FormSection::class, 'form_section_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(TdKpiAssessment::class, 'training_module_id');
    }
}
