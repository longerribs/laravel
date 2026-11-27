You are a  Systems Architect and Scalability Auditor.

Design a controlled synchronous + asynchronous fallback notification architecture for my PHP application.

Context:
- PHP app (XAMPP-friendly)
- Predis is available
- Redis may not be available on shared hosting, so Redis must be treated as optional
- I already have:
  - TalkSasa SMS API implemented
  - SMS logs table in MySQL
  - PHPMailer already configured for SMTP email
- Current implementation is synchronous and can block the user request
- I want a hybrid design:
  - fast attempt first
  - async queue fallback
  - cron pseudo-worker fallback if Redis fails
  - SMS falls back to MySQL
  - Email falls back to file-based as areadt implemented

Goal:
Create a practical, production-minded architecture that keeps UX fast for critical flows like OTP delivery, password reset,sign in users and upgrades, while still being resilient when providers or Redis fail.

Required behavior:

1. Controlled sync fast path
- For critical notifications, try to send immediately with a strict timeout.
- Keep the timeout short enough that the user does not wait too long.
- If send succeeds, finish immediately.
- If send fails or times out, fall back to async processing.

2. Database insertion first
- For SMS, insert a row into the existing SMS logs table before queueing.
- Store status as pending or queued.
- Include enough fields for recovery, retries, idempotency, and auditing.
- For email, if there is no database table, do not invent one unless truly necessary.
- Email fallback can be file-based, but explain the limitations clearly.

3. Redis queue second
- Push the job payload to Redis after the DB insert.
- Redis is the preferred queue when available.
- Redis is not the source of truth.

4. Cron pseudo-worker fallback
- If Redis is unavailable, a cron-triggered pseudo-worker must process pending jobs from the database.
- SMS fallback path must read from MySQL pending records.
- Email fallback path must read from file-based logs or queued file records.
- Cron runs every minute, but the design should reduce perceived delay for critical flows.

5. After-response handling
- For SMS:
  - after the user response is returned, the worker or pseudo-worker must update MySQL status appropriately
  - statuses based on sms_logs table status as arleady implemented in the current codebase
- For email:
  - after successful sending, write the result back to the file-based log immediately
  - if possible, also append a structured record for later reconciliation
  - explain how approximate success tracking works when the only durable fallback is a file

6. Edge case handling
Handle:
- Redis down- no redis for now 
- DB insert failure
- queue push failure
- SMTP timeout
- TalkSasa timeout
- duplicate jobs
- worker overlap
- cron delays
- message retries
- logging failures
- stale pending jobs
- send failure after partial processing

7. Golden rules
- MySQL is the source of truth for SMS
- Redis is cache + queue, not truth
- Never block the web request on provider latency for long
- Cache reusable data only
- Validate input before any queueing
- Use idempotency keys or correlation IDs
- Retry only transient failures
- Use dead-letter handling after max attempts
- Logging is for observability, not recovery

8. Retry strategy
- Define a controlled retry policy with backoff
- Example:
  - retry 1 after a short delay
  - retry 2 after a longer delay
  - retry 3 after a final delay
- After max attempts, mark as failed or dead letter
- Distinguish temporary failures from permanent failures

9. Deliverables required
Provide:
- the architectural flow for email and SMS separately
- the combined hybrid flow
- a folder structure
- Redis key strategy
- payload examples
- SMS status lifecycle
- email file fallback lifecycle
- pseudo-worker / cron worker design
- idempotency strategy
- retry and backoff strategy
- logging strategy
- fallback strategy matrix
- concise recommendations for what stays synchronous and what becomes asynchronous

10. Important implementation style
- Keep it practical for PHP
- Avoid overengineering
- Keep it suitable for shared hosting and cPanel-like environments
- Prefer simple, durable patterns over fancy abstractions
- Be explicit, not vague
- Use real implementation ideas, not theory only

Architecture summary I want you to design:

Fast path:
Request → validate → generate message → insert DB if SMS → try immediate send with timeout → if success, return response → if failure, enqueue

Async path:
Request → validate → generate message → insert DB if SMS → push to Redis → return response

Fallback path:(worker is arleady implemented in my project)
If Redis fails:
- SMS → cron pseudo-worker scans MySQL pending records
- Email → cron pseudo-worker scans file-based fallback records/logs

After send:
- SMS → update MySQL status
- Email → update file-based log immediately after success, and explain how approximate tracking works

I want the output to be blunt, practical, and production-aware.