<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GuestLearner extends Model
{
    protected $fillable = [
        'guest_id',
        'session_token',
        'ip_address',
        'user_agent',
        'last_activity_at',
    ];

    protected $casts = [
        'last_activity_at' => 'datetime',
    ];

    public function registrations(): HasMany
    {
        return $this->hasMany(CourseRegistration::class);
    }
}
