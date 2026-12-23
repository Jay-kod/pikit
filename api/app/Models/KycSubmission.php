<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KycSubmission extends Model
{
    public const CONSENT_VERSION = 'kyc-v1';

    protected $fillable = [
        'user_id',
        'subject_role',
        'clearance_code',
        'id_type',
        'id_number',
        'id_number_digest',
        'document_path',
        'document_sha256',
        'status',
        'consented_at',
        'consent_version',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    public static function clearanceCodeFor(int $id, string $subjectRole): string
    {
        $prefix = $subjectRole === 'rider' ? 'RID-KYC-' : 'CUS-KYC-';

        return $prefix.str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    public function resolvedSubjectRole(): string
    {
        if ($this->subject_role === 'rider' || $this->user?->isRiderAccount()) {
            return 'rider';
        }

        return 'customer';
    }

    public function resolvedClearanceCode(): string
    {
        $subjectRole = $this->resolvedSubjectRole();
        $expectedPrefix = $subjectRole === 'rider' ? 'RID-KYC-' : 'CUS-KYC-';

        if (is_string($this->clearance_code) && str_starts_with($this->clearance_code, $expectedPrefix)) {
            return $this->clearance_code;
        }

        return self::clearanceCodeFor((int) $this->id, $subjectRole);
    }

    protected function casts(): array
    {
        return [
            'id_number' => 'encrypted',
            'consented_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
