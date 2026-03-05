<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseRegistration extends Model
{
    protected $fillable = [
        'guest_learner_id',
        'registration_id',
        'course_id',
        'launch_url',
        'launch_url_expires_at',
        'completion_status',
        'score',
        'total_seconds_tracked',
        'completed_at',
        'last_synced_at',
    ];

    protected $casts = [
        'launch_url_expires_at' => 'datetime',
        'completed_at'          => 'datetime',
        'last_synced_at'        => 'datetime',
    ];

    public function learner(): BelongsTo
    {
        return $this->belongsTo(GuestLearner::class, 'guest_learner_id');
    }

    public function chapterTracking(): HasMany
    {
        return $this->hasMany(ChapterTracking::class, 'registration_id');
    }

    public function isLaunchUrlValid(): bool
    {
        return $this->launch_url
            && $this->launch_url_expires_at
            && $this->launch_url_expires_at->isFuture();
    }
}
