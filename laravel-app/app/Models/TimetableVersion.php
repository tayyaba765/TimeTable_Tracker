<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TimetableVersion extends Model
{
    protected $fillable = [
        'batch', 'algorithm', 'label', 'status', 'rank', 'score', 'metrics', 'violations',
        'seed', 'days', 'periods', 'break_after', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'violations' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimetableEntry::class);
    }

    public static function active(): ?self
    {
        return static::where('is_active', true)->latest()->first();
    }
}
