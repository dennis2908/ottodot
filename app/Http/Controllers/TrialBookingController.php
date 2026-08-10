<?php

namespace App\Http\Controllers;

use App\Exceptions\ClassFullException;
use App\Exceptions\DuplicateBookingException;
use App\Services\TrialBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrialBookingController extends Controller
{
    public function __construct(protected TrialBookingService $bookingService) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'trial_class_id' => 'required|exists:trial_classes,id',
        ]);

        try {
            $booking = $this->bookingService->initiateBooking(
                $validated['student_id'],
                $validated['trial_class_id']
            );

            return response()->json([
                'message' => 'Booking initiated successfully.',
                'booking' => $booking,
            ], 201);
        } catch (DuplicateBookingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function processPayment(Request $request, int $bookingId): JsonResponse
    {
        $validated = $request->validate([
            'payment_success' => 'required|boolean',
        ]);

        try {
            $booking = $this->bookingService->processPaymentAndConfirm(
                $bookingId,
                $validated['payment_success']
            );

            return response()->json([
                'message' => 'Payment processed.',
                'booking' => $booking,
            ]);
        } catch (ClassFullException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        }
    }
}