<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BroadcastAnnouncement extends Model
{
    use HasFactory;

    protected $fillable = [
        'created_by',
        'type',
        'audience',
        'title',
        'body',
        'highlights',
        'app_version',
        'download_url',
        'show_banner',
        'is_active',
        'send_email',
        'recipients_count',
        'push_dispatched_count',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'highlights' => 'array',
            'show_banner' => 'boolean',
            'is_active' => 'boolean',
            'send_email' => 'boolean',
            'recipients_count' => 'integer',
            'push_dispatched_count' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
