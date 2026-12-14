---
description: Standardized Kenyan phone validation for client and server code.
argument-hint: "[feature or file] to apply the phone validation rules to"
---

# Standardized Kenyan Phone Validation

## Objective
Implement robust phone number validation across client and server sides that accepts both local (07...) and international (+254...) formats, handling common user input symbols (spaces, +, hyphens) gracefully.

## 1. Acceptance Rules
- **Local Form:** `07xxxxxxxx` or `01xxxxxxxx` (10 digits starting with `0`).
- **International Form:** `+254 7xxxxxxxx`, `254 7xxxxxxxx`, `+2547xxxxxxxx`, or `2547xxxxxxxx` (12 digits total after stripping symbols).
- **M-Pesa Requirement:** Final formatted string for API must be `254...`.

## 2. Normalization Strategy
Before any regex check, follow these steps:
1. Strip all non-numeric characters: ` ` (space), `+`, `-`, `(`, `)`.
2. If the resulting string is 12 digits and starts with `254`, convert it to local `0...` (10 digits starting with `0`).
3. Validate against the normalized local form.

---

## 3. Implementation Patterns

### A) PHP (Server-Side)
```php
// Robust Normalization: Strip non-numeric characters (spaces, +, hyphens)
$phone = preg_replace('/[^0-9]/', '', $input_phone);

// Convert international format (254...) to local (0...)
if (preg_match('/^254([0-9]{9})$/', $phone, $m)) {
    $phone = '0' . $m[1];
}

// Final validation for normalized local number (10 digits starting with 0)
if (!preg_match('/^0[0-9]{9}$/', $phone)) {
    // Return error, e.g., via redirectWithMessage or Exception
    throw new Exception("Invalid phone number. Use 10 digits (07...) or 12 digits (2547...).");
}

// Format for M-Pesa API (254...)
$formattedForMpesa = '254' . substr($phone, 1);
```

### B) JavaScript (Client-Side)
```javascript
/**
 * Normalizes input: stripping symbols and converting 254 -> 0 format.
 */
function normalisePhone(raw) {
    const digits = raw.replace(/[^0-9]/g, '');
    if (digits.length === 12 && digits.startsWith('254')) {
        return '0' + digits.slice(3);
    }
    return digits;
}

/**
 * Advanced validation with dynamic feedback.
 * @returns {true|string} true if valid, or a specific error message string.
 */
function getPhoneValidationMessage(phoneValue) {
    const raw = phoneValue.trim();
    if (!raw) return "Phone number is required.";
    
    const local = normalisePhone(raw);
    
    if (local.length < 10) return "Number too short. Use 10 or 12 digits.";
    if (local.length > 10) return "Number too long. Ensure it's in 07... or 254... format.";
    if (!local.startsWith('0')) return "Invalid format. Must start with 0 or 254.";
    
    return true; 
}

// Usage Example in real-time listener:
// phoneInput.addEventListener('input', () => {
//    const result = getPhoneValidationMessage(phoneInput.value);
//    if (result === true) { showSubmitBtn(); clearError(); }
//    else { hideSubmitBtn(); setError(result); }
// });
```

## 4. UI Requirements
- **Real-time**: Validate on every keystroke (`input` event) to toggle button visibility instantly.
- **Inline Errors**: Show specific messages below the input (e.g., "Too short", "Invalid prefix") instead of a generic "Invalid".
- **Dynamic Action**: Hide the "Register/Pay" button if the number is currently invalid to prevent blocked submissions.
- **Feedback**: Show toast notifications on `blur` (field exit) or `submit` if input is invalid to catch attention.

---

## 5. HTML Configuration
```html
<div class="input-group">
    <input type="tel" 
           name="phone" 
           id="phone" 
           required 
           pattern="^(\+?254|0)[0-9\s\-]{7,15}$" 
           maxlength="15" 
           inputmode="numeric" 
           autocomplete="tel">
    <label for="phone">Phone Number (07... or 254...)</label>
    <div class="error-message" id="phoneError"></div>
    <small class="phone-hint">Accepted: 07XXXXXXXX , 01XXXXXXXX, 2547XXXXXXXX</small>
</div>
```
