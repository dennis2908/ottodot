<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = ['student_id', 'trial_class_id', 'status', 'expires_at'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function trialClass(): BelongsTo
    {
        return $this->belongsTo(TrialClass::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }
}