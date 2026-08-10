<?php

namespace App\Http\Controllers;

use App\Models\TrialClass;
use Illuminate\Http\JsonResponse;

class RosterController extends Controller
{
    public function show(int $classId): JsonResponse
    {
        $class = TrialClass::with(['bookings' => function ($query) {
            $query->where('status', 'confirmed')->with('student');
        }])->findOrFail($classId);

        return response()->json([
            'class_id' => $class->id,
            'subject' => $class->subject,
            'starts_at' => $class->starts_at,
            'capacity' => $class->capacity,
            'confirmed_students_count' => $class->bookings->count(),
            'roster' => $class->bookings->map(fn($booking) => [
                'booking_id' => $booking->id,
                'student_id' => $booking->student->id,
                'student_name' => $booking->student->name,
            ]),
        ]);
    }
}