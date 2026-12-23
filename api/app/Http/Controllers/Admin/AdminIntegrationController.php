<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\SendBrevoTestEmailRequest;
use App\Models\Setting;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\IntegrationHealthService;
use App\Services\BrevoEmailService;
use App\Services\IntegrationCredentialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminIntegrationController
{
    public function __invoke(
        Request $request,
        string $provider,
        IntegrationHealthService $integrations,
    ): JsonResponse {
        return response()->json([
            'provider' => $provider,
            ...$integrations->test($provider),
        ]);
    }

    public function sendTestEmail(
        SendBrevoTestEmailRequest $request,
        BrevoEmailService $brevoEmail,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $recipientEmail = strtolower(trim((string) $request->validated('recipient_email')));
        $admin = $request->user();
        $result = $brevoEmail->sendTestEmail($recipientEmail, $admin?->name);

        $subject = Setting::query()
            ->where('key', IntegrationCredentialService::BREVO_API_KEY)
            ->first() ?? $admin;

        if ($subject !== null) {
            $auditLogger->record(
                $admin,
                'brevo.test_email_sent',
                $subject,
                null,
                [
                    'success' => $result['success'],
                    'http_status' => $result['http_status'] ?? null,
                ],
            );
        }

        return response()->json([
            'provider' => 'brevo-email',
            ...$result,
        ]);
    }
}
