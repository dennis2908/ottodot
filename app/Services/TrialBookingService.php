<?php

namespace App\Services;

use App\Exceptions\ClassFullException;
use App\Exceptions\DuplicateBookingException;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\TrialClass;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class TrialBookingService
{
    /**
     * Step 1: Initiate booking intent in pending_payment state.
     */
    public function initiateBooking(int $studentId, int $trialClassId): Booking
    {
        // Pre-flight check for duplicate active booking
        $existingBooking = Booking::where('student_id', $studentId)
            ->where('trial_class_id', $trialClassId)
            ->whereIn('status', ['pending_payment', 'confirmed'])
            ->first();

        if ($existingBooking) {
            throw new DuplicateBookingException("Student already has a pending or confirmed booking for this class.");
        }

        try {
            return Booking::create([
                'student_id' => $studentId,
                'trial_class_id' => $trialClassId,
                'status' => 'pending_payment',
                'expires_at' => now()->addMinutes(15),
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                throw new DuplicateBookingException("Duplicate booking detected by database integrity constraint.");
            }
            throw $e;
        }
    }

    /**
     * Step 2: Process payment result and confirm seat safely using pessimistic lock.
     */
    public function processPaymentAndConfirm(int $bookingId, bool $mockPaymentSuccess): Booking
    {
        return DB::transaction(function () use ($bookingId, $mockPaymentSuccess) {
            $booking = Booking::findOrFail($bookingId);

            if ($booking->status === 'confirmed') {
                return $booking; // Idempotent execution
            }

            // Lock TrialClass record to serialize concurrent confirmations
            $trialClass = TrialClass::where('id', $booking->trial_class_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Handle payment failure case
            if (!$mockPaymentSuccess) {
                $booking->update(['status' => 'payment_failed']);
                PaymentAttempt::create([
                    'booking_id' => $booking->id,
                    'status' => 'failed',
                    'failure_reason' => 'Simulated card payment failure',
                ]);
                return $booking;
            }

            // Recalculate confirmed capacity inside lock scope (prevents last-seat race condition)
            $confirmedCount = Booking::where('trial_class_id', $trialClass->id)
                ->where('status', 'confirmed')
                ->count();

            if ($confirmedCount >= $trialClass->capacity) {
                $booking->update(['status' => 'cancelled']);
                PaymentAttempt::create([
                    'booking_id' => $booking->id,
                    'status' => 'failed',
                    'failure_reason' => 'Class reached capacity before payment confirmation completed',
                ]);
                throw new ClassFullException("Class is full. Seat could not be reserved.");
            }

            // Confirm seat
            $booking->update(['status' => 'confirmed']);
            PaymentAttempt::create([
                'booking_id' => $booking->id,
                'transaction_id' => 'TXN_' . strtoupper(uniqid()),
                'status' => 'success',
            ]);

            return $booking;
        });
    }
}