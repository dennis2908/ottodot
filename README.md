## 🗄 How to install

This application is using Laravel 10 and MYSQL 8.0

Install Laravel 10 dan MYSQL 8.0

Download the application via github

Install Composer

-- On the main directory run cmd and type:

   -> composer install (and type enter)

   -> php artisan key:generate (and type enter)

   -> php artisan optimize:clear (and type enter)

   -> php artisan migrate --seed (and type enter)

   -> php artisan test (and type enter)
 

```markdown
## 🗄 Data Model & Schema

The schema uses five core tables to manage trial bookings, handle concurrency safely, and keep an accurate audit trail:

- **`parents`**: Stores parent profiles (`id`, `name`, `email`).
- **`students`**: Stores child profiles (`id`, `parent_id`, `name`, `age`).
- **`trial_classes`**: Defines upcoming classes and limits (`id`, `subject`, `starts_at`, `capacity` [default: 4]).
- **`bookings`**: Tracks class reservations and status (`id`, `student_id`, `trial_class_id`, `status`, `expires_at`).
  - *`status` values*: `pending_payment`, `confirmed`, `payment_failed`, `cancelled`.
  - *Guards*: Has a composite unique constraint `UNIQUE(student_id, trial_class_id)` to block double-bookings and an index `(trial_class_id, status)` for fast capacity checks.
- **`payment_attempts`**: Logs payment outcomes independently (`id`, `booking_id`, `transaction_id`, `status`, `failure_reason`).

### Key Database Guardrails
1. **No Duplicate Bookings**: The system (The `UNIQUE(student_id, trial_class_id)`) does not let a student book the same class twice. This is because of the UNIQUE key that includes the student id and the trial class id. This key is, in the database.
2. **Race Condition Prevention**: There is an index ( The `(trial_class_id, status)` ) that helps when two people try to book the last seat at the same time (`SELECT ... FOR UPDATE`). This index includes the trial class id and the status. It makes the system lock the row so one person can book the seat.
3. **Clean Audit History**: When someone tries to pay for a class the system keeps this attempt separate (`payment_attempts`). This is done in the payment attempts section. So the booking records are clean. Only show the actual status of the class. The payment attempts do not clutter the booking records.

```

## ⚙️ Key Endpoints & Backend Functions

### 1. Backend Core Logic (`App\Services\TrialBookingService`)
- **`initiateBooking($studentId, $trialClassId)`**  
  Checks for existing bookings and creates a record in `pending_payment` status with a temporary 15-minute hold. Throws `DuplicateBookingException` if a booking already exists.
- **`processPaymentAndConfirm($bookingId, $paymentSuccess)`**  
  Executes inside a database transaction. Locks the `trial_classes` row using `SELECT ... FOR UPDATE`, recalculates confirmed seats, and marks the booking as `confirmed`. If the class filled up during checkout or payment fails, it transitions the booking to `cancelled` or `payment_failed` and logs the attempt.

---

### 2. API Endpoints

| Method | Endpoint | Description | Expected Status Codes |
| :--- | :--- | :--- | :--- |
| **`POST`** | `/api/trial-bookings` | Initiates a new trial class booking. | `201 Created`, `422 Unprocessable` (Duplicate) |
| **`POST`** | `/api/trial-bookings/{id}/payment` | Processes payment and finalizes the seat. | `200 OK` (Confirmed/Failed), `409 Conflict` (Class Full) |
| **`GET`** | `/api/classes/{id}/roster` | Fetches class details and confirmed student roster. | `200 OK`, `404 Not Found` |

## 🔄 Booking Status Lifecycle

Bookings move through a clear state machine to handle reservations, checkout, and edge cases cleanly:

- **`pending_payment`**: Initial state when a parent selects a class. Holds the seat temporarily (with an `expires_at` timestamp) while the user finishes payment.
- **`confirmed`**: The spot is done. The student is put on the list for the class.
- **`payment_failed`**: The money payment did not go through. The spot is given back, to the class. The student is **not**  put on the list.
- **`cancelled`**: Happens automatically if a person tries to pay for a class that's full (`capacity = 4`) while they are paying (last seat competition) or if the payment time runs out.

## 🛡 Preventing Duplicate Bookings

Duplicate bookings (a student reserving the same trial class twice) are blocked using a two-layer guardrail:

1. **Database Enforcement (Hard Guardrail)**  
   A composite unique constraint `UNIQUE(student_id, trial_class_id)` on the `bookings` table ensures the database engine itself rejects duplicate rows, even under parallel API requests.

2. **Application Pre-Flight Check (Soft Guardrail)**  
   Before creating a booking, `TrialBookingService` checks for any existing active record (`pending_payment` or `confirmed`) for the student and class. If found, it throws a `DuplicateBookingException`, returning an immediate `422 Unprocessable Entity` response to the user.

## 💳 Handling Payment Failure

Payment failures (e.g., card declines, insufficient funds) are handled without leaving orphaned holds or incorrectly enrolling students:

1. **State Transition**: The booking status moves directly from `pending_payment` to `payment_failed`.
2. **Roster Protection**: Students with `payment_failed` bookings are strictly excluded from class capacity counts and teacher roster endpoints (`GET /api/classes/{id}/roster`).
3. **Audit Logging**: Every failed transaction creates an entry in `payment_attempts` with a specific `failure_reason` (e.g., *"Simulated card decline"*).
4. **Seat Release**: By updating the status away from `pending_payment` without reaching `confirmed`, the seat is instantly available for other parents to book.   

## 🏎️ Handling Two Users Competing for the Last Seat

When two parents select the 4th (and final) available seat at the same time, the system uses **pessimistic row locking inside a database transaction** to guarantee that at most one user gets confirmed:

1. **Transaction & Row Lock**: When a user submits payment, a DB transaction opens and locks the `trial_classes` row using `$trialClass->lockForUpdate()`. This serializes concurrent payment attempts for the class.
2. **Atomic Capacity Check**: Inside the lock boundary, the service recalculates the current confirmed count (`status = 'confirmed'`).
3. **Winner (User B)**: First to acquire the lock sees `confirmed_count = 3` (< capacity 4). The booking transitions to `confirmed`, the transaction commits, and the seat is claimed.
4. **Second Arrival (User A)**: After User B's lock releases, User A's transaction proceeds and sees `confirmed_count = 4`. The service marks User A's booking as `cancelled`, records the attempt in `payment_attempts` (`"Class reached capacity during checkout"`), aborts the payment, and throws a `ClassFullException` (`409 Conflict`).

## 🧩 Responsibilities Matrix (UI vs. Backend vs. DB vs. Background Jobs)

To build a reliable system, each layer handles specific checks based on its strengths:

- **UI (Client Layer)**:
  - *Immediate Feedback*: Disables select buttons when a class displays 0 available seats.
  - *Input Validation*: Formats inputs (e.g., valid student ID selection) before sending API requests.
  - *UX States*: Displays real-time loading spinners during payment processing and handles error alerts (`409 Class Full`, `422 Duplicate`).

- **Backend / Service Layer (`TrialBookingService`)**:
  - *Business Logic & State Transitions*: Initiates pending holds, triggers mock payment calls, and updates booking statuses.
  - *Orchestration*: Opens database transactions (`DB::transaction`) and executes lock queries.
  - *Pre-flight Checks*: Throws early exceptions (`DuplicateBookingException`) prior to database writes.

- **Database (Data Layer)**:
  - *Absolute Invariants*: Enforces `UNIQUE(student_id, trial_class_id)` to physically block duplicate entries.
  - *Concurrency Serialization*: Executes `SELECT ... FOR UPDATE` locks on `trial_classes` to make seat counting race-proof.
  - *Referential Integrity*: Handles cascade deletes and foreign key constraints between parents, students, and classes.

- **Background Jobs (Async Layer)**:
  - *Hold Expiration*: Regular cron or queue workers check `pending_payment` bookings where `expires_at`'s less, than the current time and change their status to `cancelled` to free up resources.
  - *Notifications*: Sends payment receipts or confirmation emails to parents and updates teacher calendars in the background without affecting the speed of the HTTP response.


  For my video : 

  https://drive.google.com/file/d/1n87nXeRbF_bEveknY5QKba1SrHmTWUYs/view?usp=sharing

  Noted : used Use headphones to watch it. 
