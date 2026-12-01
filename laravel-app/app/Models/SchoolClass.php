<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolClass extends Model
{
    protected $fillable = ['name', 'grade', 'section'];

    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('grade')->orderBy('section', 'desc');
    }
}
