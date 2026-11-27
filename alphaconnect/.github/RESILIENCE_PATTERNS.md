# Skill: Non-Blocking Service Isolation

## Context
In modern web applications, high-reliability endpoints (like payment callbacks or user registration) often trigger secondary side-effects such as sending SMS, dispatching emails, or processing gamification achievements. These secondary services often rely on external APIs or heavy database logic which can fail, time out, or throw uncaught exceptions.

## Goal
To prevent failures in non-critical secondary services from interrupting, rolling back, or blocking the core business transaction (e.g., a financial payment or account creation).

## Core Principles
First, Notify Later"
External side-effects should never hold a database transaction open. If the core record is saved, the business operation is a success regardless of whether the notification succeeds.

### 1. Commit the Primary Action First
This rule ensures that the main user goal (paying for an upgrade, registration, or purchasing a package) is successfully saved in the database **before** the system attempts any external calls.
- **Why**: External APIs (SMS providers, email services) can take 5–10 seconds to respond or fail entirely. 
- **Benefit**: If an SMS fails, the user is still correctly upgraded and has their rewards recorded. If we didn't commit first, a failed SMS could cause a database rollback, deleting the user's payment record even after they paid.

### 2. Explicit Service Isolation
Every external service (SMS, Achievements, Upline rewards) must be logically separated from each other. 
- **Rule**: If Service A (SMS) is down, it should never prevent Service B (Achievements) from running.
- **Implementation**: Each service gets its own independent block of logic that starts and ends cleanly.

### 3. Non-Blocking Try-Catch Behavior
Unlike a standard `try-catch` that stops the script on an error, a **resilience try-catch** is designed to "absorb" the error and keep going.
- **Behavior**: The `catch` block logs a "Non-critical" error message but **does not** throw a new exception or exit the script. 
- **Result**: The script "skips over" the broken service and continues to the final line, ensuring the user (and Safaricom/the payment gateway) gets a successful response.

## Constraints & Implementation Rules
1. **Financial Integrity**: The `COMMIT` command must occur immediately after core database updates and *before* any external API calls.
2. **Isolation**: Every external service (SMS, Email, Achievement Service) must be wrapped in its own `try-catch` block.
3. **Non-Fatal Failures**: Catch blocks for secondary services should log the error but allow the script to proceed to a successful HTTP 200 response.
4. **Latency Management**: Services that take >2 seconds should be pushed to a background queue (Cron/Redis) whenever possible, but isolation is the first line of defense.

## Standard Implementation Pattern (PHP Example)
```php
// Phase 1: Core Transaction
$db->beginTransaction();
try {
    // 1. Perform critical DB updates
    // 2. Insert financial reward records
    $db->commit(); 
} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    log_critical("Core Failure: " . $e->getMessage());
    exit; // Stop here only if core fails
}

// Phase 2: Isolated Side-Effects
try {
    // Isolated Achievement Processing
    $achievementService->process($userId);
} catch (Exception $e) {
    log_non_critical("Achievement failure: " . $e->getMessage());
}

try {
    // Isolated SMS Notification
    $sms->send($phone, "Success!");
} catch (Exception $e) {
    log_non_critical("SMS failure: " . $e->getMessage());
}

// Phase 3: Final Response
http_response_code(200);
echo json_encode(['status' => 'success']);
```

## Deliverables & Acceptance Criteria
* [ ] The core database transaction is successful even if the SMS provider is offline.
* [ ] No uncaught exceptions from secondary services reach the global error handler.
* [ ] External API latency does not keep the main database row locked.
* [ ] "Non-critical" failures are logged separately from "Critical" system failures.

## Notes
- This pattern is especially critical for **M-Pesa / STK Push callbacks** where Safaricom expects a fast response (usually < 3 seconds) and the financial record must be permanent.
