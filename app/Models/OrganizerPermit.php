<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizerPermit extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_RESUBMISSION_REQUIRED = 'resubmission_required';

    protected $fillable = [
        'user_id',
        'event_id',
        'organization_name',
        'permit_number',
        'issuing_authority',
        'permit_issue_date',
        'document_path',
        'document_mime',
        'status',
        'status_reason',
        'ocr_data',
        'verified_at',
        'rejected_at',
        'expired_at',
    ];

    protected $casts = [
        'permit_issue_date' => 'date',
        'ocr_data'          => 'array',
        'verified_at'       => 'datetime',
        'rejected_at'       => 'datetime',
        'expired_at'        => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function effectiveStatus(): string
    {
        return (string) $this->status;
    }

    public function isVerified(): bool
    {
        return $this->effectiveStatus() === self::STATUS_VERIFIED;
    }

    public function isExpired(): bool
    {
        return $this->effectiveStatus() === self::STATUS_EXPIRED;
    }

    public function isActiveSubmission(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING,
            self::STATUS_UNDER_REVIEW,
        ], true);
    }

    public function canResubmit(): bool
    {
        return in_array($this->effectiveStatus(), [
            self::STATUS_REJECTED,
            self::STATUS_RESUBMISSION_REQUIRED,
            self::STATUS_EXPIRED,
        ], true);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeUnderReview($query)
    {
        return $query->where('status', self::STATUS_UNDER_REVIEW);
    }

    public function scopeActiveSubmissions($query)
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_UNDER_REVIEW]);
    }

    public function scopeVerified($query)
    {
        return $query->where('status', self::STATUS_VERIFIED);
    }

    public function scopeValidVerified($query)
    {
        return $query->where('status', self::STATUS_VERIFIED);
    }
}
