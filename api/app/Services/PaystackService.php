<?php

namespace App\Services;

use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class PaystackService
{
    protected string $secretKey;
    protected string $baseUrl;
    protected string $callbackUrl;

    public function __construct()
    {
        $this->secretKey = (string) config('paystack.secret_key');
        $this->baseUrl = rtrim((string) config('paystack.payment_url', 'https://api.paystack.co'), '/');
        $this->callbackUrl = (string) config('paystack.callback_url');
    }

    /**
     * Initialize a Paystack transaction for a job.
     *
     * @return array{authorization_url: string, access_code: string, reference: string}
     * @throws ValidationException
     */
    public function initializeTransaction(Job $job, User $customer, string $reference): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->post("{$this->baseUrl}/transaction/initialize", [
                'email' => $customer->email,
                'amount' => $job->total_kobo,
                'reference' => $reference,
                'callback_url' => $this->callbackUrl,
                'metadata' => [
                    'job_id' => $job->id,
                    'job_reference' => $job->reference,
                    'customer_id' => $customer->id,
                ],
            ]);

        if (! $response->successful() || ! ($response->json('status') === true)) {
            $errorMessage = $response->json('message') ?? 'Could not initialize payment with Paystack.';

            throw ValidationException::withMessages([
                'payment' => [$errorMessage],
            ]);
        }

        $data = $response->json('data');

        return [
            'authorization_url' => $data['authorization_url'],
            'access_code' => $data['access_code'],
            'reference' => $data['reference'] ?? $reference,
        ];
    }

    /**
     * Verify HMAC SHA512 signature of incoming webhook.
     */
    public function verifySignature(string $rawPayload, ?string $signature): bool
    {
        if (empty($signature) || empty($this->secretKey)) {
            return false;
        }

        $expected = hash_hmac('sha512', $rawPayload, $this->secretKey);

        return hash_equals($expected, $signature);
    }
}
