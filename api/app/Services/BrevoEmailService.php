<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BrevoEmailService
{
    private const API_BASE_URL = 'https://api.brevo.com/v3';

    public function __construct(
        private readonly IntegrationCredentialService $credentials,
    ) {}

    public function sendVerificationEmail(User $user, MailMessage $message): void
    {
        if (! $this->credentials->brevoEmailConfigured()) {
            throw new RuntimeException('Brevo email settings are incomplete.');
        }

        $lines = [...$message->introLines, ...$message->outroLines];
        $html = '<!doctype html><html><body>';
        foreach ($message->introLines as $line) {
            $html .= '<p>'.$this->escape((string) $line).'</p>';
        }
        if ($message->actionText && $message->actionUrl) {
            $html .= '<p><a href="'.$this->escape($message->actionUrl).'">'.$this->escape($message->actionText).'</a></p>';
            $lines[] = $message->actionText.': '.$message->actionUrl;
        }
        foreach ($message->outroLines as $line) {
            $html .= '<p>'.$this->escape((string) $line).'</p>';
        }
        $html .= '</body></html>';

        try {
            $response = $this->request(true)
                ->post(self::API_BASE_URL.'/smtp/email', [
                    'sender' => [
                        'name' => $this->credentials->brevoSenderName(),
                        'email' => $this->credentials->brevoSenderEmail(),
                    ],
                    'to' => [[
                        'email' => $user->getEmailForVerification(),
                        'name' => $user->name,
                    ]],
                    'subject' => $message->subject,
                    'htmlContent' => $html,
                    'textContent' => implode("\n\n", array_map('strval', $lines)),
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Brevo could not be reached to send the verification email.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Brevo rejected the verification email request (HTTP '.$response->status().').');
        }
    }

    public function sendOtpVerificationEmail(User $user, string $code, int $expiresMinutes = 10): void
    {
        $recipientEmail = (string) $user->getEmailForVerification();
        $safeCode = $this->escape($code);
        $safeName = $this->escape((string) $user->name);

        $html = '<!doctype html><html><body style="font-family:Inter,system-ui,-apple-system,sans-serif;background:#f4f7f5;color:#16231c;padding:24px;">'
            .'<div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #dce5df;border-radius:14px;padding:28px;">'
            .'<p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#087c50;">Pikit Account Security</p>'
            .'<h1 style="margin:0 0 12px;font-size:20px;">Verify your email address</h1>'
            .'<p style="margin:0 0 18px;font-size:14px;line-height:1.55;color:#35473d;">Hi '.$safeName.', enter this 6-digit verification code in Pikit to finish verifying your email address.</p>'
            .'<div style="margin:0 0 18px;background:#f4f7f5;border:1px solid #dce5df;border-radius:12px;padding:18px;text-align:center;">'
            .'<span style="font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:32px;font-weight:800;letter-spacing:0.32em;color:#087c50;">'.$safeCode.'</span>'
            .'</div>'
            .'<p style="margin:0;font-size:13px;line-height:1.5;color:#586b60;">This code expires in '.$expiresMinutes.' minutes. If you did not request this verification, you can safely ignore this email.</p>'
            .'</div></body></html>';

        $text = implode("\n\n", [
            "Hi {$user->name},",
            'Enter this 6-digit verification code in Pikit to verify your email address:',
            $code,
            "This code expires in {$expiresMinutes} minutes. If you did not request this verification, you can ignore this email.",
        ]);

        $this->postTransactionalEmail(
            recipientEmail: $recipientEmail,
            recipientName: (string) $user->name,
            subject: 'Your Pikit verification code',
            htmlContent: $html,
            textContent: $text,
            errorContext: 'verification code email',
        );
    }

    public function sendWelcomeEmail(User $user, bool $isRider = false): void
    {
        $recipientEmail = (string) $user->email;
        $safeName = $this->escape((string) $user->name);
        $roleLine = $isRider
            ? 'Your Pikit rider account has been created. Sign in with your email and password, complete your quick email verification code, and wait for admin approval before going online.'
            : 'Your Pikit account has been created. Sign in with your email and password, enter your 6-digit verification code, and start booking fast depot-to-door deliveries.';

        $html = '<!doctype html><html><body style="font-family:Inter,system-ui,-apple-system,sans-serif;background:#f4f7f5;color:#16231c;padding:24px;">'
            .'<div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #dce5df;border-radius:14px;padding:28px;">'
            .'<p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#087c50;">Welcome to Pikit</p>'
            .'<h1 style="margin:0 0 12px;font-size:20px;">Welcome aboard, '.$safeName.'</h1>'
            .'<p style="margin:0 0 14px;font-size:14px;line-height:1.55;color:#35473d;">'.$this->escape($roleLine).'</p>'
            .'<p style="margin:0;font-size:13px;line-height:1.5;color:#586b60;">Thank you for choosing Pikit.</p>'
            .'</div></body></html>';

        $text = implode("\n\n", [
            "Welcome to Pikit, {$user->name}!",
            $roleLine,
            'Thank you for choosing Pikit.',
        ]);

        $this->postTransactionalEmail(
            recipientEmail: $recipientEmail,
            recipientName: (string) $user->name,
            subject: 'Welcome to Pikit',
            htmlContent: $html,
            textContent: $text,
            errorContext: 'welcome email',
        );
    }

    /**
     * @param  array<int, string>  $highlights
     */
    public function sendBroadcastEmail(
        User $user,
        string $title,
        string $body,
        array $highlights = [],
        ?string $appVersion = null,
        ?string $downloadUrl = null,
    ): void {
        $recipientEmail = (string) $user->email;
        $safeName = $this->escape((string) $user->name);
        $safeTitle = $this->escape($title);
        $safeBody = $this->escape($body);
        $kicker = $appVersion ? 'Pikit App Update · v'.$this->escape($appVersion) : 'Pikit Announcement';

        $highlightsHtml = '';
        if ($highlights !== []) {
            $items = implode('', array_map(
                fn (string $item): string => '<li style="margin:0 0 6px;">'.$this->escape($item).'</li>',
                $highlights,
            ));
            $highlightsHtml = '<div style="margin:16px 0;background:#f8fbf9;border:1px solid #dce5df;border-radius:10px;padding:14px 18px;">'
                .'<p style="margin:0 0 8px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:#087c50;">What\'s changed</p>'
                .'<ul style="margin:0;padding-left:18px;font-size:13.5px;line-height:1.5;color:#16231c;">'.$items.'</ul>'
                .'</div>';
        }

        $ctaHtml = '';
        if ($downloadUrl !== null && $downloadUrl !== '') {
            $safeUrl = $this->escape($downloadUrl);
            $ctaLabel = $appVersion ? 'Download Pikit v'.$this->escape($appVersion) : 'Download update';
            $ctaHtml = '<p style="margin:18px 0 0;"><a href="'.$safeUrl.'" style="display:inline-block;background:#087c50;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;">'.$ctaLabel.'</a></p>';
        }

        $html = '<!doctype html><html><body style="font-family:Inter,system-ui,-apple-system,sans-serif;background:#f4f7f5;color:#16231c;padding:24px;">'
            .'<div style="max-width:540px;margin:0 auto;background:#ffffff;border:1px solid #dce5df;border-radius:14px;padding:28px;">'
            .'<p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#087c50;">'.$kicker.'</p>'
            .'<h1 style="margin:0 0 12px;font-size:20px;">'.$safeTitle.'</h1>'
            .'<p style="margin:0 0 12px;font-size:14px;line-height:1.55;color:#35473d;">Hi '.$safeName.',</p>'
            .'<p style="margin:0;font-size:14px;line-height:1.6;color:#35473d;">'.$safeBody.'</p>'
            .$highlightsHtml
            .$ctaHtml
            .'</div></body></html>';

        $textLines = ["Hi {$user->name},", $title, $body];
        if ($highlights !== []) {
            $textLines[] = "What's changed:\n".implode("\n", array_map(fn (string $item): string => '- '.$item, $highlights));
        }
        if ($downloadUrl !== null && $downloadUrl !== '') {
            $textLines[] = 'Download update: '.$downloadUrl;
        }

        $this->postTransactionalEmail(
            recipientEmail: $recipientEmail,
            recipientName: (string) $user->name,
            subject: $appVersion ? "{$title} (v{$appVersion})" : $title,
            htmlContent: $html,
            textContent: implode("\n\n", $textLines),
            errorContext: 'broadcast notification email',
        );
    }

    private function postTransactionalEmail(
        string $recipientEmail,
        string $recipientName,
        string $subject,
        string $htmlContent,
        string $textContent,
        string $errorContext,
    ): void {
        if (! $this->credentials->brevoEmailConfigured()) {
            throw new RuntimeException('Brevo email settings are incomplete.');
        }

        try {
            $response = $this->request(true)
                ->post(self::API_BASE_URL.'/smtp/email', [
                    'sender' => [
                        'name' => $this->credentials->brevoSenderName(),
                        'email' => $this->credentials->brevoSenderEmail(),
                    ],
                    'to' => [[
                        'email' => $recipientEmail,
                        'name' => $recipientName !== '' ? $recipientName : $recipientEmail,
                    ]],
                    'subject' => $subject,
                    'htmlContent' => $htmlContent,
                    'textContent' => $textContent,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Brevo could not be reached to send the '.$errorContext.'.', previous: $exception);
        }

        if (! $response->successful()) {
            $failure = $this->formatBrevoFailure($errorContext, $response);
            throw new RuntimeException($failure['message'].' '.$failure['hint']);
        }
    }

    /**
     * @return array{success: bool, message: string, hint?: string, http_status?: int, account_email?: ?string}
     */
    public function testConnection(): array
    {
        if (! $this->credentials->brevoEmailConfigured()) {
            return [
                'success' => false,
                'message' => 'Save the Brevo API key and verified sender details before testing.',
            ];
        }

        if ($keyError = $this->storedKeyTypeError()) {
            return $keyError;
        }

        try {
            $response = $this->request()->get(self::API_BASE_URL.'/account');
        } catch (ConnectionException) {
            return [
                'success' => false,
                'message' => 'Could not reach Brevo. Check server network connectivity.',
            ];
        }

        if (! $response->successful()) {
            return $this->formatBrevoFailure('connection check', $response);
        }

        return [
            'success' => true,
            'message' => 'Brevo API key is valid. No email was sent by this test.',
            'account_email' => is_string($response->json('email')) ? $response->json('email') : null,
        ];
    }

    /**
     * @return array{
     *     success: bool,
     *     message: string,
     *     hint?: string,
     *     http_status?: int,
     *     message_id?: ?string,
     *     recipient_email?: string,
     *     tested_at: string
     * }
     */
    public function sendTestEmail(string $recipientEmail, ?string $recipientName = null): array
    {
        $testedAt = now()->toIso8601String();

        if (! $this->credentials->brevoEmailConfigured()) {
            return [
                'success' => false,
                'message' => 'Save the Brevo API key and verified sender details before sending a test email.',
                'tested_at' => $testedAt,
            ];
        }

        if ($keyError = $this->storedKeyTypeError()) {
            return [
                ...$keyError,
                'tested_at' => $testedAt,
            ];
        }

        $senderName = (string) $this->credentials->brevoSenderName();
        $senderEmail = (string) $this->credentials->brevoSenderEmail();
        $timestampUtc = now()->utc()->toIso8601String();

        $html = '<!doctype html><html><body style="font-family:Inter,system-ui,-apple-system,sans-serif;background:#f4f7f5;color:#16231c;padding:24px;">'
            .'<div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #dce5df;border-radius:12px;padding:24px;">'
            .'<p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#087c50;">Pikit Email API</p>'
            .'<h1 style="margin:0 0 12px;font-size:20px;">Brevo delivery test succeeded</h1>'
            .'<p style="margin:0 0 16px;font-size:14px;line-height:1.55;color:#35473d;">This test message confirms that Pikit can send transactional emails through Brevo using your configured sender details.</p>'
            .'<div style="background:#f8fbf9;border:1px solid #dce5df;border-radius:8px;padding:12px 14px;font-size:13px;line-height:1.6;">'
            .'<div><strong>Sender:</strong> '.$this->escape($senderName).' &lt;'.$this->escape($senderEmail).'&gt;</div>'
            .'<div><strong>Recipient:</strong> '.$this->escape($recipientEmail).'</div>'
            .'<div><strong>Sent at (UTC):</strong> '.$this->escape($timestampUtc).'</div>'
            .'</div></div></body></html>';

        $text = implode("\n\n", [
            'Pikit Email API — Brevo delivery test succeeded.',
            'This test message confirms that Pikit can send transactional emails through Brevo using your configured sender details.',
            sprintf('Sender: %s <%s>', $senderName, $senderEmail),
            sprintf('Recipient: %s', $recipientEmail),
            sprintf('Sent at (UTC): %s', $timestampUtc),
        ]);

        try {
            $response = $this->request(true)
                ->post(self::API_BASE_URL.'/smtp/email', [
                    'sender' => [
                        'name' => $senderName,
                        'email' => $senderEmail,
                    ],
                    'to' => [[
                        'email' => $recipientEmail,
                        'name' => $recipientName ?: $recipientEmail,
                    ]],
                    'subject' => 'Pikit Brevo test email',
                    'htmlContent' => $html,
                    'textContent' => $text,
                ]);
        } catch (ConnectionException) {
            return [
                'success' => false,
                'message' => 'Could not reach Brevo. Check server network connectivity.',
                'tested_at' => $testedAt,
            ];
        }

        if (! $response->successful()) {
            return [
                ...$this->formatBrevoFailure('test email delivery', $response),
                'tested_at' => $testedAt,
            ];
        }

        return [
            'success' => true,
            'message' => 'Test email accepted by Brevo for delivery.',
            'message_id' => is_string($response->json('messageId')) ? $response->json('messageId') : null,
            'recipient_email' => $recipientEmail,
            'tested_at' => $testedAt,
        ];
    }

    /**
     * @return ?array{success: false, message: string, hint: string}
     */
    private function storedKeyTypeError(): ?array
    {
        $apiKey = trim((string) $this->credentials->brevoApiKey());

        if (str_starts_with($apiKey, 'xsmtpsib-')) {
            return [
                'success' => false,
                'message' => 'Saved key is a Brevo SMTP key (xsmtpsib-...), not a v3 API key.',
                'hint' => 'Replace it with a Brevo v3 API key (starts with xkeysib-) from Brevo → SMTP & API → API Keys.',
            ];
        }

        return null;
    }

    /**
     * @return array{success: false, http_status: int, message: string, hint: string}
     */
    private function formatBrevoFailure(string $context, Response $response): array
    {
        $status = $response->status();
        $rawMessage = $this->sanitizeProviderMessage($response->json('message'));
        $normalized = strtolower($rawMessage ?? '');

        if ($status === 401) {
            if ($normalized !== '' && (
                str_contains($normalized, 'unrecognised ip')
                || str_contains($normalized, 'unrecognized ip')
                || str_contains($normalized, 'authorised_ips')
                || str_contains($normalized, 'authorized ip')
            )) {
                $ip = $this->extractIpAddress($rawMessage ?? '');

                return [
                    'success' => false,
                    'http_status' => 401,
                    'message' => 'Brevo rejected the '.$context.' (HTTP 401): this server IP'.($ip ? ' ('.$ip.')' : '').' is not authorized in Brevo.',
                    'hint' => 'Open Brevo → Security → Authorized IPs and add '.($ip ?: 'your server outbound IP').', or disable unknown-IP blocking if your host uses dynamic outbound IPs.',
                ];
            }

            return [
                'success' => false,
                'http_status' => 401,
                'message' => 'Brevo rejected the '.$context.' (HTTP 401): API key was not accepted.',
                'hint' => 'Make sure you saved an active Brevo v3 API key (starts with xkeysib-, not an SMTP key xsmtpsib-) from Brevo → SMTP & API → API Keys, and check Brevo → Security → Authorized IPs.',
            ];
        }

        if ($status === 400) {
            return [
                'success' => false,
                'http_status' => 400,
                'message' => 'Brevo rejected the '.$context.' (HTTP 400)'.($rawMessage ? ': '.$rawMessage : '.'),
                'hint' => 'Confirm that the sender address is verified in Brevo → Senders, Domains & Dedicated IPs and that the recipient email is valid.',
            ];
        }

        $hint = match (true) {
            $status === 402 => 'Check your Brevo plan status or remaining email quota.',
            $status === 403 => 'Check that the API key has permission for this action and that your Brevo account is active.',
            $status === 429 => 'Brevo rate limit reached. Wait a moment before trying again.',
            $status >= 500 => 'Brevo reported a temporary server error. Try again shortly.',
            default => 'Check your Brevo account settings and try again.',
        };

        return [
            'success' => false,
            'http_status' => $status,
            'message' => 'Brevo rejected the '.$context.' (HTTP '.$status.')'.($rawMessage ? ': '.$rawMessage : '.'),
            'hint' => $hint,
        ];
    }

    private function sanitizeProviderMessage(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $cleaned = trim(preg_replace('/\s+/', ' ', $value) ?? '');
        if ($cleaned === '') {
            return null;
        }

        $apiKey = trim((string) $this->credentials->brevoApiKey());
        if ($apiKey !== '') {
            $cleaned = str_replace($apiKey, '[REDACTED]', $cleaned);
        }

        if (strlen($cleaned) > 180) {
            $cleaned = rtrim(substr($cleaned, 0, 177)).'...';
        }

        return $cleaned;
    }

    private function extractIpAddress(string $message): ?string
    {
        if (preg_match('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $message, $ipv4) === 1) {
            return $ipv4[0];
        }

        if (preg_match('/\b(?:[0-9a-fA-F]{0,4}:){2,7}[0-9a-fA-F]{0,4}\b/', $message, $ipv6) === 1) {
            return $ipv6[0];
        }

        return null;
    }

    private function request(bool $asJson = false): PendingRequest
    {
        $pending = Http::acceptJson()
            ->withHeaders(['api-key' => trim((string) $this->credentials->brevoApiKey())])
            ->connectTimeout(5)
            ->timeout(10);

        return $asJson ? $pending->asJson() : $pending;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
