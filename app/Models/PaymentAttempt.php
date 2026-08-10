<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    use HasFactory;

    protected $fillable = ['booking_id', 'transaction_id', 'status', 'failure_reason'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}