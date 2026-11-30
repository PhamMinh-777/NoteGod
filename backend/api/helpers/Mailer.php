<?php
require_once __DIR__ . '/GmailApi.php';

class Mailer {
    public static function send(string $toEmail, string $subject, string $htmlBody, string $textBody = ''): bool {
        try {
            return GmailApi::send($toEmail, $subject, $htmlBody, $textBody ?: strip_tags($htmlBody));
        } catch (\Throwable $e) {
            error_log(json_encode(['event' => 'mail.delivery_failed', 'stage' => 'compose', 'reason' => 'unexpected_error']));
            return false;
        }
    }

    /**
     * Send account activation link email
     */
    public static function sendActivationEmail(string $toEmail, string $displayName, string $token): bool {
        $base = getenv('APP_BASE_URL') ?: (getenv('RENDER_EXTERNAL_URL') ?: 'http://localhost:8080');
        $link = htmlspecialchars(rtrim($base, '/') . '/auth/verify.php?token=' . urlencode($token), ENT_QUOTES, 'UTF-8');
        $displayName = htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8');

        $subject = "Activate your NoteGod account";
        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                <h2 style='color: #4f46e5;'>Welcome to NoteGod, {$displayName}!</h2>
                <p>Thank you for signing up. Please click the button below to verify your email address and activate your account:</p>
                <div style='margin: 25px 0;'>
                    <a href='{$link}' style='background-color: #4f46e5; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Activate Account</a>
                </div>
                <p style='color: #64748b; font-size: 13px;'>If the button doesn't work, copy and paste this link into your browser:<br><a href='{$link}'>{$link}</a></p>
            </div>
        ";
        return self::send($toEmail, $subject, $html);
    }

    public static function sendPasswordChangeOtp(string $email, string $otp): bool {
        return self::send($email, 'Confirm your FinalNote password change',
            "<p>Use <strong>{$otp}</strong> to confirm your password change in FinalNote.</p>"
            . '<p>This code expires in 5 minutes. If you did not request this change, do not share the code.</p>');
    }

    public static function sendPasswordChangedNotice(string $email): bool {
        $time = gmdate('Y-m-d H:i:s') . ' UTC';
        return self::send($email, 'Your FinalNote password was changed',
            "<p>Your FinalNote account password was successfully updated on <strong>{$time}</strong>.</p>"
            . '<p>If you did not perform this change, please reset your password immediately.</p>');
    }

    public static function sendResetOtp(string $toEmail, string $displayName, string $otp): bool {
        $displayName = htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8');
        $subject = "Your NoteGod Password Reset Code: {$otp}";
        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                <h2 style='color: #4f46e5;'>Password Reset Request</h2>
                <p>Hello {$displayName},</p>
                <p>We received a request to reset your NoteGod password. Use the verification code below:</p>
                <div style='background-color: #f1f5f9; padding: 16px; border-radius: 8px; text-align: center; margin: 20px 0;'>
                    <span style='font-size: 32px; font-weight: bold; letter-spacing: 6px; color: #1e293b;'>{$otp}</span>
                </div>
                <p style='color: #64748b; font-size: 13px;'>This OTP code will expire in 15 minutes. If you did not request this, please ignore this email.</p>
            </div>
        ";
        return self::send($toEmail, $subject, $html);
    }
}
