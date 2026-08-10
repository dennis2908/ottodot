<?php

namespace Tests\Feature;

use App\Exceptions\ClassFullException;
use App\Exceptions\DuplicateBookingException;
use App\Models\Booking;

use App\Models\Student;
use App\Models\TrialClass;
use App\Services\TrialBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrialBookingTest extends TestCase
{
    use RefreshDatabase;

    use RefreshDatabase; // Runs migrations and wraps each test in a database transaction

    public function test_can_initiate_trial_booking(): void
    {
        // Creates a fake student record linked to a fake parent user
        $student = Student::factory()->create(); 
        
        // Creates a fake trial class record with capacity set to 4
        $trialClass = TrialClass::factory()->create(['capacity' => 4]); 

        // Sends a POST request to create a new trial booking
        $response = $this->postJson('/api/trial-bookings', [
            'student_id' => $student->id,
            'trial_class_id' => $trialClass->id,
        ]);

        // Asserts the HTTP status code returned is 201 Created
        $response->assertStatus(201); 
        
        // Asserts the response JSON structure contains pending_payment status
        $response->assertJsonPath('booking.status', 'pending_payment'); 
        
        // Asserts the database contains a matching booking entry with pending_payment status
        $this->assertDatabaseHas('bookings', [
            'student_id' => $student->id,
            'trial_class_id' => $trialClass->id,
            'status' => 'pending_payment',
        ]);
    }

    public function test_prevents_duplicate_bookings_for_same_student_and_class(): void
    {
        $class = TrialClass::factory()->create(['capacity' => 4]);
        $student = Student::factory()->create();

        $service = app(TrialBookingService::class);
        $service->initiateBooking($student->id, $class->id);

        $this->expectException(DuplicateBookingException::class);
        $service->initiateBooking($student->id, $class->id);
    }

    public function test_payment_failure_does_not_add_student_to_confirmed_roster(): void
    {
        $class = TrialClass::factory()->create(['capacity' => 4]);
        $student = Student::factory()->create();

        $service = app(TrialBookingService::class);
        $booking = $service->initiateBooking($student->id, $class->id);

        $updatedBooking = $service->processPaymentAndConfirm($booking->id, false);

        $this->assertEquals('payment_failed', $updatedBooking->status);
        $this->assertDatabaseMissing('bookings', [
            'id' => $booking->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_last_seat_race_condition_allows_only_one_winner(): void
{
    $parent = \App\Models\ParentUser::create([
        'name' => 'Test Parent',
        'email' => 'testparent@example.com',
    ]);

    $class = TrialClass::create([
        'subject' => 'Science',
        'starts_at' => now()->addDays(2),
        'capacity' => 4,
    ]);

    // Pre-fill 3 confirmed seats
    for ($i = 0; $i < 3; $i++) {
        $s = Student::create([
            'parent_id' => $parent->id,
            'name' => "Student {$i}",
            'age' => 8,
        ]);
        Booking::create([
            'student_id' => $s->id,
            'trial_class_id' => $class->id,
            'status' => 'confirmed',
        ]);
    }

    $studentA = Student::create(['parent_id' => $parent->id, 'name' => 'Student A', 'age' => 8]);
    $studentB = Student::create(['parent_id' => $parent->id, 'name' => 'Student B', 'age' => 8]);

    $service = app(TrialBookingService::class);

    // User A and User B both select the last slot
    $bookingA = $service->initiateBooking($studentA->id, $class->id);
    $bookingB = $service->initiateBooking($studentB->id, $class->id);

    // User B completes payment first
    $confirmedB = $service->processPaymentAndConfirm($bookingB->id, true);
    $this->assertEquals('confirmed', $confirmedB->status);

    // User A attempts payment second -> gets rejected with ClassFullException
    $this->expectException(ClassFullException::class);
    $service->processPaymentAndConfirm($bookingA->id, true);

    $this->assertEquals(4, Booking::where('trial_class_id', $class->id)->where('status', 'confirmed')->count());
   }
}