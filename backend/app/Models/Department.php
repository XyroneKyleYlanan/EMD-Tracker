<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = ['name', 'short_name', 'other_names', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Events also keep the name as text, for the Schedule, its search and its exports.
        static::updated(function (Department $department) {
            if ($department->wasChanged(['name', 'short_name'])) {
                $department->events()->update(['department' => $department->label()]);
            }
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    // What the Schedule shows: "CAS", or the full name when there's no short one.
    public function label(): string
    {
        return $this->short_name ?: $this->name;
    }
}
