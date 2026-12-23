# Troubleshoot Onboarding

Most onboarding problems are caused by a field that needs correction, a business name or email that is already in use, or a provisioning step that needs another attempt.

Use this guide before creating another workspace. A duplicate workspace will not contain the data from the first one.

## The Form Will Not Submit

Check the error summary at the top of the form and the message under each field.

| Message or symptom | What to do |
|---|---|
| Business name is required | Enter the name customers should see. Do not use only symbols. |
| Email is already registered | Sign in with that email instead of registering again. Use **Forgot password?** if needed. |
| Business name is already taken | Adjust the business name slightly so the workspace address is unique, or sign in to the existing workspace. |
| Phone number is rejected | Use a Kenyan mobile format such as `0712345678`, `0112345678`, or `+254712345678`. Remove spaces if the form still rejects it. |
| Password is rejected | Use at least 8 characters with an uppercase letter, a number, and a special character. |
| Passwords do not match | Re-enter both password fields carefully. |

If the page reports that an account already exists, do not change the email just to get past the message. The existing account may already own your workspace.

## The Provisioning Screen Is Taking a Long Time

Provisioning usually finishes quickly, but it depends on the server and the number of setup steps.

1. Keep the window open.
2. Do not refresh repeatedly or submit the registration form again.
3. Watch the stage list for a stage marked **Active...**.
4. Wait for the page to move to the dashboard or show an error.

If the page appears frozen for several minutes, note the last completed stage and the time. Then check whether you can open the workspace in another tab. If you still cannot get in, contact support rather than starting a second registration.

## A Provisioning Stage Failed

The page changes to **Provisioning Paused** and shows a reason.

1. Read the message. It often names the part that failed, such as routing, workspace setup, SMS allowance, trial licence, or AI credits.
2. Select **Retry Provisioning** once.
3. Wait for the stage list to run again.
4. If it fails again, you may retry, up to five attempts in total.
5. If all attempts fail, contact support with the details listed at the end of this guide.

Do not close the page immediately after selecting retry. The retry needs the current session to finish the setup.

## I Was Sent Back to the Form

Selecting **Return to Form** after a failure lets you review your details. Check that the business name, phone number, and email are correct. Then submit again only if you have not already created an account with that email.

If the form now says the email is in use, the account was created even though provisioning failed. Sign in with that email and use the retry option on the dashboard instead of registering again.

## I Cannot Open My Workspace Address

- Confirm that you are using the address shown during registration.
- Check for spelling mistakes in the workspace name.
- Try the main sign-in page and sign in with your business email.
- If the workspace address opens a “not found” page, the subdomain may not have finished routing.
- If the address opens another ISP’s workspace, sign out and use your own workspace address.

Workspace addresses and sign-in sessions are tied to the workspace. Clearing an old session by signing out can resolve confusing redirects.

## I Am Signed In but Cannot Reach the Dashboard

Possible causes:

- email verification is still pending;
- provisioning is not complete;
- the trial or licence has expired;
- the workspace is waiting for a retry.

Check for a verification message or a provisioning banner. If the page says the licence expired, open **Platform Billing** if it is available and review the pending invoice. If every area is blocked, contact the workspace owner or support.

## I Did Not Receive the Welcome SMS

The 10-unit welcome credit is added to the SMS wallet, but delivery depends on the phone number and SMS provider.

- Confirm the business phone number saved during registration.
- Open **SMS Outbox** and check the wallet balance.
- Open **Settings → Communications & SMS** (owner/admin access) and confirm the sender ID and gateway settings.
- Check that the number can receive normal SMS.

Do not send repeated test messages until you confirm the wallet balance and provider setup.

## I Do Not See the ELARA AI Credits

1. Confirm you are using the correct workspace. If you belong to more than one, switch to the one you want first.
2. Open the ELARA AI panel from the dashboard. The usage bar shows the monthly allowance, for example **"Free Plan • 20 questions left."**
3. If the panel shows an allowance error or no credits, provisioning may not have completed the AI stage. Retry provisioning or contact support.

Only an active workspace owner or admin can request changes to the monthly allowance or spending limit.

## I Need to Start Over

Starting over should be a last resort. Before creating another workspace:

1. Try signing in with the original email.
2. Try the password-reset flow.
3. Try the provisioning retry from the dashboard.
4. Ask support to check the workspace status.

A new workspace starts with a new trial, no subscribers, and no history. It does not recover data from the old workspace.

## What to Send Support

Provide:

- business name and workspace address;
- owner name and sign-in email;
- phone number used during registration;
- date and time of the attempt, including time zone;
- the exact error message;
- the last provisioning stage that completed;
- whether you have already retried and how many times;
- a screenshot with passwords and payment details hidden.

Never send your password, SMS API key, router password, or full payment credentials.

## Related Guides

- [Create Your ISP Workspace](creating-your-isp-workspace.md)
- [Sign In and Manage Your Account](signing-in-and-managing-your-account.md)
- [Understand Your Workspace and Trial](understanding-your-workspace-and-trial.md)
- [Reset Your Password](resetting-your-password.md)
