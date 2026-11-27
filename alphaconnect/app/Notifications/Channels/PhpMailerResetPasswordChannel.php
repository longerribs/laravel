<?php

namespace App\Notifications\Channels;

use App\Notifications\ResetPasswordNotification;
use App\Services\Mail\PhpMailerService;
use Illuminate\Notifications\Notification;

class PhpMailerResetPasswordChannel
{
    public function __construct(
        private readonly PhpMailerService $mailer,
    ) {}

    public function send(object $notifiable, Notification $notification): bool
    {
        if (! $notification instanceof ResetPasswordNotification) {
            return false;
        }

        $resetUrl = url(route('password.reset', [
            'token' => $notification->token,
            'email' => $notifiable->email,
        ], false));

        return $this->mailer->sendPasswordReset(
            (string) $notifiable->email,
            (string) ($notifiable->name ?: 'ALPHACONNECT Account Owner'),
            $resetUrl,
        );
    }
}
