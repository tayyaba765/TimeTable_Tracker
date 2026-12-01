<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Subject extends Model
{
    protected $fillable = [
        'name', 'periods_per_week', 'grade_from', 'grade_to', 'requires_lab', 'room',
        'double_period', 'max_per_day', 'is_morning_priority', 'color',
    ];

    protected function casts(): array
    {
        return [
            'requires_lab' => 'boolean',
            'double_period' => 'boolean',
            'is_morning_priority' => 'boolean',
        ];
    }

    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(Teacher::class);
    }

    public function appliesToGrade(int $grade): bool
    {
        return $grade >= $this->grade_from && $grade <= $this->grade_to;
    }
}
