<?php

use App\Models\User;
use App\Notifications\NewDeviceSignIn;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;

// Account emails in InvoLeaf's own words, with one sign-off (#99)

it('words the password reset email for InvoLeaf', function () {
    $user = User::factory()->create();
    $mail = (new QueuedResetPassword('token-123'))->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Reset your InvoLeaf password')
        ->and($mail->actionText)->toBe('Choose a new password')
        ->and($mail->actionUrl)->toContain('token-123')
        ->and($html)->toContain('The link works for 60 minutes')
        ->and($html)->toContain('The InvoLeaf team')
        ->and($html)->not->toContain('Hello!')
        ->and($html)->not->toContain('Regards')
        ->and($html)->not->toContain('You are receiving this email');
});

it('words the verify email message for InvoLeaf', function () {
    $user = User::factory()->unverified()->create();
    $mail = (new QueuedVerifyEmail)->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Confirm your email address')
        ->and($mail->actionText)->toBe('Confirm email address')
        ->and($html)->toContain('The InvoLeaf team')
        ->and($html)->toContain('Button not working? Paste this link into your browser')
        ->and($html)->not->toContain('Verify Email Address')
        ->and($html)->not->toContain('Regards');
});

it('signs every notification as the InvoLeaf team', function () {
    $user = User::factory()->create();
    $html = (string) (new NewDeviceSignIn('Mozilla/5.0 (Macintosh) Safari', '203.0.113.9', 'password'))->toMail($user)->render();

    expect($html)->toContain('The InvoLeaf team')->not->toContain('Regards');
});
