# 🛡️ Payment Webhook & Form Security Checklist
**Expert-Level Security Standard for Payment Gateways & External Callbacks**

This checklist outlines the **MUST-HAVE** security controls for implementing safe, high-integrity payment integrations (e.g., Safaricom Daraja, Stripe, PayPal) and protecting the forms that initiate them.

---

## 1. Webhook Authentication & Authorization
Webhooks are public endpoints. Without strict validation, an attacker can "fake" a payment by hitting the URL with a crafted payload.

- [ ] **Layer 1: IP Whitelisting**: Only accept requests from the payment provider's official IP ranges (e.g., Safaricom's `196.201.*`).
- [ ] **Layer 2: Secret Token Verification**:
    - Use a high-entropy secret (32+ chars) stored in server-side environment variables.
    - Append this secret as a query parameter or header to the `CALLBACK_URL`.
    - Always use `hash_equals()` for comparison to prevent **Timing Attacks**.
- [ ] **Method Enforcement**: Strictly enforce the expected HTTP method (usually `POST`). Reject all `GET`, `PUT`, or `DELETE` requests with a `405 Method Not Allowed`.
- [ ] **HTTPS Only**: Never receive callbacks over plain HTTP. Ensure modern TLS (1.2+) is enforced.

---

## 2. Integrity & Anti-Tampering
Never trust the data sent in a callback without cross-referencing it with your internal session or database state.

- [ ] **Strict Amount Verification**:
    - Extract the `Amount` from the provider's metadata.
    - Compare it against the `ExpectedAmount` stored in your system when the transaction was initiated.
    - If `ProvidedAmount < ExpectedAmount`, fail the transaction and log a **Fraud Alert**.
- [ ] **Status Mapping**: Do not rely on "success strings". Use the provider's official `ResultCode` (e.g., `0` for Safaricom success).
- [ ] **Metadata Validation**: Ensure the `TransID` or `CheckoutRequestID` matches an existing, pending record in your system.

---

## 3. Concurrency & Race Condition Prevention
Attackers may "replay" a valid success callback 100 times in 1 second to trigger multiple payouts or credits for a single payment.

- [ ] **Database Locking**:
    - Use **Advisory Locks** (`GET_LOCK`) or **Row-level Locks** (`SELECT ... FOR UPDATE`) to ensure only one thread processes a specific `CheckoutID` at a time.
- [ ] **Idempotency Dual-Check**:
    - Inside the lock, perform a final check: "Has this Transaction ID already been marked as 'Completed' or 'Processed'?"
    - If yes, roll back immediately and return success (to appease the provider) without re-applying the credit.

---

## 4. Transactional Integrity (Database Performance)
- [ ] **Minimize Lock Duration**: Perform database updates first, then `COMMIT` **immediately**.
- [ ] **Out-of-Transaction Side Effects**: Move slow third-party API calls (SMS, Email, Push Notifications) **outside** the database transaction block. If an external API hangs for 10 seconds, it should not hold your database rows hostage.

---

## 5. Form & Initiation Security
The forms that trigger payments are the primary target for injection and forgery.

- [ ] **CSRF Protection**:
    - Generate a cryptographically secure token (`random_bytes(32)`) for every user session.
    - Validate this token using `hash_equals()` before initiating any payment request.
- [ ] **SQL Injection Prevention**:
    - Use **Prepared Statements** (PDO/MySQLi) for every query. Never concatenate `$_POST` variables into SQL strings.
- [ ] **Input Sanitization/Validation**:
    - Validate phone number formats via regex on the server side.
    - Sanitize names and emails to prevent XSS (Cross-Site Scripting).
- [ ] **Rate Limiting**:
    - Throttling: Implement a sliding window rate limit per User ID or IP (e.g., max 5 payment attempts per hour) to prevent STK Push spamming.

---

## 6. Logging, Auditing & Data Leaks
- [ ] **Secure Logging**:
    - Log raw payloads for debugging, but **mask sensitive PII** (Physical addresses, full unmasked phone numbers if not needed).
    - Never log passwords or full card details (CVV/PIN).
- [ ] **Privacy (PII Protection)**:
    - Protect directories containing temporary transaction files (JSON/CSV) using `.htaccess` (`Deny from all`) or move them outside the web root.
- [ ] **Failure Tracking**:
    - Log why transactions failed (Invalid secret? Amount mismatch? IP spoofing?). This is critical for forensic analysis after an attempted breach.

---

## 7. Expert Tip: The "Fail-Closed" Principle
If any security check fails (IP mismatch, Secret mismatch, DB error), the logic must **default to failure**. Never allow a transaction to proceed because a check was "skipped" or "errored out".
