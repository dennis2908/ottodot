# AI Usage Report

## 🤖 Tools Used
- **Claude / ChatGPT**: Used as a copilot for generating migration skeletons, boilerplate controller methods, and PHPUnit test assertions.

## 🚀 Speed Acceleration
- Generated Laravel 10 database migration scripts and seeder boilerplate in seconds.
- Rapid creation of multi-scenario PHPUnit test suites covering race conditions and payment failure flows.

## 💡 Disagreements & Corrections
- **AI Suggestion**: Initial AI prompt output suggested checking capacity using standard Eloquent queries (`if ($class->bookings()->where('status', 'confirmed')->count() < 4)`).
- **Correction**: Rejected this standard check because under concurrent requests, two threads would both read `count = 3` simultaneously, pass the check, and cause overbooking (5/4 students).
- **Fix Applied**: Enforced explicit pessimistic locking (`lockForUpdate()`) on the `trial_classes` record inside a database transaction (`DB::transaction`).

## 🧪 Verification
- Verified implementation correctness by running `php artisan test`.
- All double-booking, overbooking, payment failure, and last-seat race tests pass cleanly.