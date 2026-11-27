<?php

namespace App\Services\Mail;

use Exception;
use Illuminate\Support\Facades\Log;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

class PhpMailerService
{
    protected string $host;

    protected int $port;

    protected ?string $username;

    protected ?string $password;

    protected string $encryption;

    protected string $fromAddress;

    protected string $fromName;

    public function __construct()
    {
        $this->host = (string) config('mail.mailers.smtp.host', env('MAIL_HOST', '127.0.0.1'));
        $this->port = (int) config('mail.mailers.smtp.port', env('MAIL_PORT', 587));
        $this->username = config('mail.mailers.smtp.username', env('MAIL_USERNAME'));
        $this->password = config('mail.mailers.smtp.password', env('MAIL_PASSWORD'));
        $this->fromAddress = (string) config('mail.from.address', env('MAIL_FROM_ADDRESS', 'noreply@alphaconnect.co.ke'));
        $this->fromName = (string) config('mail.from.name', env('MAIL_FROM_NAME', 'ALPHACONNECT'));
        $this->encryption = $this->port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    }

    /**
     * Send a password reset notification email using PHPMailer.
     */
    public function sendPasswordReset(string $recipientEmail, string $recipientName, string $resetUrl): bool
    {
        $subject = 'Reset Your ALPHACONNECT Password';
        $htmlBody = $this->buildPasswordResetHtml($recipientName, $resetUrl);
        $altBody = "Hello {$recipientName},\n\nYou requested a password reset for your ALPHACONNECT workspace account.\nPlease use the link below to set a new password:\n{$resetUrl}\n\nThis link will expire in 60 minutes.\nIf you did not request this, please ignore this email.";

        // Password reset URLs remain in the email body only, never in application logs.
        if (app()->environment('testing') || (empty($this->username) && in_array($this->host, ['127.0.0.1', 'localhost'], true))) {
            Log::info("[PHPMailer] Local/testing environment detected without external SMTP. Password reset delivery skipped for [{$recipientEmail}].");

            return true;
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $this->host;
            $mail->SMTPAuth = ! empty($this->username);
            if ($mail->SMTPAuth) {
                $mail->Username = $this->username;
                $mail->Password = (string) $this->password;
            }
            $mail->SMTPSecure = $this->encryption;
            $mail->Port = $this->port;
            $mail->Timeout = 10;

            // Sender and Recipient
            $mail->setFrom($this->fromAddress, $this->fromName);
            $mail->addAddress($recipientEmail, $recipientName);

            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $altBody;

            $mail->send();

            Log::info("[PHPMailer] Password reset email successfully dispatched to [{$recipientEmail}].");

            return true;
        } catch (PHPMailerException|Exception $e) {
            Log::error("[PHPMailer] Failed sending password reset to [{$recipientEmail}]: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * Build branded responsive HTML email template for password recovery.
     */
    protected function buildPasswordResetHtml(string $name, string $resetUrl): string
    {
        $year = date('Y');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Your Password — ALPHACONNECT</title>
</head>
<body style="margin: 0; padding: 0; background-color: #050505; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #f5f5f5;">
  <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color: #050505; padding: 40px 15px;">
    <tr>
      <td align="center">
        <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width: 520px; background-color: #101010; border: 1px solid rgba(255, 255, 255, 0.12); border-radius: 16px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.5);">
          <!-- Header -->
          <tr>
            <td align="center" style="padding: 35px 30px 20px 30px; border-bottom: 1px solid rgba(255, 255, 255, 0.08);">
              <div style="display: inline-block; width: 44px; height: 44px; line-height: 44px; border-radius: 12px; background: linear-gradient(135deg, #f59e0b 0%, #0d9488 100%); font-weight: bold; font-size: 20px; color: #ffffff; text-align: center;">⚡</div>
              <h1 style="margin: 12px 0 0 0; font-size: 18px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase; color: #f5f5f5;">ALPHACONNECT</h1>
              <p style="margin: 4px 0 0 0; font-size: 11px; color: #a3a3a3; text-transform: uppercase; letter-spacing: 1px;">Broadband & Provisioning Platform</p>
            </td>
          </tr>
          <!-- Body -->
          <tr>
            <td style="padding: 30px 30px 20px 30px;">
              <h2 style="margin: 0 0 12px 0; font-size: 18px; font-weight: 700; color: #f5f5f5;">Password Reset Request</h2>
              <p style="margin: 0 0 16px 0; font-size: 14px; line-height: 1.6; color: #d4d4d4;">Hello {$name},</p>
              <p style="margin: 0 0 24px 0; font-size: 14px; line-height: 1.6; color: #a3a3a3;">You are receiving this email because we received a password reset request for your ALPHACONNECT workspace administrator account.</p>
              <!-- Action Button -->
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom: 24px;">
                <tr>
                  <td align="center">
                    <a href="{$resetUrl}" style="display: inline-block; padding: 12px 28px; background-color: #f59e0b; color: #000000; font-size: 13px; font-weight: 800; text-decoration: none; border-radius: 10px; text-transform: uppercase; letter-spacing: 0.5px;">Reset Password</a>
                  </td>
                </tr>
              </table>
              <p style="margin: 0 0 12px 0; font-size: 12px; line-height: 1.5; color: #a3a3a3;">This password reset link will expire in <strong>60 minutes</strong>.</p>
              <p style="margin: 0 0 20px 0; font-size: 12px; line-height: 1.5; color: #737373;">If you did not request a password reset, no further action is required and your account remains secure.</p>
              <div style="border-top: 1px solid rgba(255, 255, 255, 0.08); padding-top: 16px;">
                <p style="margin: 0 0 6px 0; font-size: 11px; color: #737373;">If you're having trouble clicking the "Reset Password" button, copy and paste the URL below into your web browser:</p>
                <p style="margin: 0; font-size: 11px; line-height: 1.4; word-break: break-all; color: #f59e0b;">{$resetUrl}</p>
              </div>
            </td>
          </tr>
          <!-- Footer -->
          <tr>
            <td align="center" style="padding: 20px 30px; background-color: #0b0b0b; border-top: 1px solid rgba(255, 255, 255, 0.06);">
              <p style="margin: 0; font-size: 11px; color: #525252; font-family: monospace;">&copy; {$year} ALPHACONNECT. All rights reserved.</p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }
}
