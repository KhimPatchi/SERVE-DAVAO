<?php

namespace App\Services;

use App\Models\OrganizerPermit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

class PermitVerificationService
{
    public function __construct(private NotificationService $notificationService) {}

    public function normalizeText(?string $text): string
    {
        $lower = mb_strtolower((string) $text, 'UTF-8');
        $noPunct = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower) ?? '';

        return trim((string) preg_replace('/\s+/u', ' ', $noPunct));
    }

    /**
     * Automatically inspect an organizer permit submission against OCR text, QR payload,
     * approved organizer profile, and date validity rules.
     *
     * @return array{status: string, reason: string, checks: array<string, array<string, mixed>>, ocr_data: array<string, mixed>}
     */
    public function inspect(OrganizerPermit $permit, ?string $ocrText, ?string $qrPayload): array
    {
        $trimmedOcr = trim((string) $ocrText);
        $normOcr    = $this->normalizeText($trimmedOcr);

        $normPermit    = $this->normalizeText($permit->permit_number);
        $normOrg       = $this->normalizeText($permit->organization_name);
        $normAuthority = $this->normalizeText($permit->issuing_authority);

        $hasMinLength    = mb_strlen($trimmedOcr, 'UTF-8') >= 20 && $normOcr !== '';
        $hasPermitNumber = $hasMinLength && $normPermit !== '' && str_contains($normOcr, $normPermit);
        $hasOrgName      = $hasMinLength && $normOrg !== '' && str_contains($normOcr, $normOrg);
        $hasAuthority    = $hasMinLength && $normAuthority !== '' && str_contains($normOcr, $normAuthority);
        $hasIssueDate    = $hasMinLength && $this->hasDateSignal($normOcr, $permit->permit_issue_date);
        $hasExpiryDate   = $hasMinLength && $this->hasDateSignal($normOcr, $permit->permit_expiration_date);

        $hasValidFileSignature = $this->hasValidStoredFileSignature($permit);
        $hasAnyPermitSignal    = $hasOrgName
            || $hasPermitNumber
            || $hasAuthority
            || $hasIssueDate
            || $hasExpiryDate
            || ($hasMinLength && str_contains($normOcr, 'permit'));

        $requiredFieldsPassed = $hasMinLength
            && $hasOrgName
            && $hasPermitNumber
            && $hasAuthority
            && $hasIssueDate
            && $hasExpiryDate;

        $missingRequiredReasons = [];
        if (!$hasMinLength) {
            $missingRequiredReasons[] = 'Document text could not be read clearly from the uploaded file.';
        } else {
            if (!$hasOrgName) {
                $missingRequiredReasons[] = 'Organization name was not found in the document text.';
            }
            if (!$hasPermitNumber) {
                $missingRequiredReasons[] = 'Permit number was not found in the document text.';
            }
            if (!$hasAuthority) {
                $missingRequiredReasons[] = 'Issuing authority was not found in the document text.';
            }
            if (!$hasIssueDate) {
                $missingRequiredReasons[] = 'Permit issue date was not found in the document text.';
            }
            if (!$hasExpiryDate) {
                $missingRequiredReasons[] = 'Permit expiration date was not found in the document text.';
            }
        }

        // Check 2: organization name matches approved OrganizerVerification AND appears in OCR
        $approvedVerification = $permit->user()
            ->first()?->organizerVerification()
            ->where('status', 'approved')
            ->latest('id')
            ->first();

        $verifiedOrgName = $approvedVerification?->organization_name;
        $normVerifiedOrg = $this->normalizeText($verifiedOrgName);
        $matchesProfile  = $approvedVerification !== null && $normOrg !== '' && $normOrg === $normVerifiedOrg;
        $orgCheckPassed  = $matchesProfile && $hasOrgName;

        $orgReason = null;
        if (!$matchesProfile) {
            $orgReason = 'Submitted organization name does not match your verified organizer organization name.';
        } elseif (!$hasOrgName) {
            $orgReason = 'Submitted organization name could not be confirmed in the permit text.';
        }

        // Check 3: permit number readable in OCR
        $permitCheckPassed = $hasPermitNumber;
        $permitReason      = $permitCheckPassed
            ? null
            : 'Entered permit number could not be matched in the scanned document text.';

        // Check 4: date validity in app timezone AND evidenced in OCR text
        $tz     = config('app.timezone');
        $today  = Carbon::today($tz);
        $issue  = $permit->permit_issue_date?->copy()->startOfDay();
        $expiry = $permit->permit_expiration_date?->copy()->startOfDay();

        $issueValid       = $issue !== null && $issue->lte($today);
        $rangeValid       = $issue !== null && $expiry !== null && $expiry->gte($issue);
        $datesEvidenced   = $hasIssueDate && $hasExpiryDate;
        $notExpired       = $expiry !== null && $expiry->gte($today);
        $isPastExpiration = $issueValid && $rangeValid && $datesEvidenced && !$notExpired;
        $dateCheckPassed  = $issueValid && $rangeValid && $datesEvidenced && $notExpired;

        $dateReason = null;
        if (!$issueValid) {
            $dateReason = 'Permit issue date cannot be in the future.';
        } elseif (!$rangeValid) {
            $dateReason = 'Permit expiration date must be on or after the issue date.';
        } elseif (!$datesEvidenced) {
            $dateReason = 'Entered issue and expiration dates could not both be verified in the scanned document text.';
        } elseif (!$notExpired) {
            $dateReason = 'Permit expiration date is already in the past.';
        }

        // Check 5: QR payload present, https URL, and allowlisted host
        $trimmedQr      = trim((string) $qrPayload);
        $parsedUrl      = $trimmedQr !== '' ? parse_url($trimmedQr) : false;
        $qrScheme       = is_array($parsedUrl) ? strtolower((string) ($parsedUrl['scheme'] ?? '')) : '';
        $qrHost         = is_array($parsedUrl) ? strtolower((string) ($parsedUrl['host'] ?? '')) : '';
        $allowedHosts   = config('verification.permit_verification_hosts', ['davaocity.gov.ph']);
        $matchedHost    = $this->matchAllowedHost($qrHost, $allowedHosts);
        $qrCheckPassed  = $trimmedQr !== '' && $qrScheme === 'https' && $qrHost !== '' && $matchedHost !== null;

        $qrReason = null;
        if ($trimmedQr === '') {
            $qrReason = 'Official QR verification code could not be read from the document.';
        } elseif ($qrScheme !== 'https' || $qrHost === '') {
            $qrReason = 'QR code payload is not a valid HTTPS verification URL.';
        } elseif ($matchedHost === null) {
            $qrReason = "QR code destination host ({$qrHost}) is not an allowlisted Davao City verification domain.";
        }

        $checks = [
            'required_fields_present' => [
                'passed'  => $requiredFieldsPassed,
                'reason'  => $requiredFieldsPassed ? null : implode(' ', $missingRequiredReasons),
                'signals' => [
                    'has_min_length'        => $hasMinLength,
                    'has_organization_name' => $hasOrgName,
                    'has_permit_number'     => $hasPermitNumber,
                    'has_issuing_authority' => $hasAuthority,
                    'has_issue_date'        => $hasIssueDate,
                    'has_expiration_date'   => $hasExpiryDate,
                ],
            ],
            'organization_name_matches' => [
                'passed'                => $orgCheckPassed,
                'reason'                => $orgReason,
                'entered'               => $permit->organization_name,
                'verified_organization' => $verifiedOrgName,
                'matches_profile'       => $matchesProfile,
                'found_in_ocr'          => $hasOrgName,
            ],
            'permit_number_readable' => [
                'passed' => $permitCheckPassed,
                'reason' => $permitReason,
            ],
            'date_valid' => [
                'passed'             => $dateCheckPassed,
                'reason'             => $dateReason,
                'is_past_expiration' => $isPastExpiration,
                'dates_evidenced'    => $datesEvidenced,
                'issue_date'         => $issue?->toDateString(),
                'expiration_date'    => $expiry?->toDateString(),
            ],
            'qr_present_and_official' => [
                'passed'             => $qrCheckPassed,
                'reason'             => $qrReason,
                'payload'            => $trimmedQr !== '' ? $trimmedQr : null,
                'host'               => $qrHost !== '' ? $qrHost : null,
                'allowed_host_match' => $matchedHost,
            ],
        ];

        $allPassed = $hasValidFileSignature
            && $requiredFieldsPassed
            && $orgCheckPassed
            && $permitCheckPassed
            && $dateCheckPassed
            && $qrCheckPassed;

        $onlyPastExpiryFailed = $hasValidFileSignature
            && $requiredFieldsPassed
            && $orgCheckPassed
            && $permitCheckPassed
            && $qrCheckPassed
            && !$dateCheckPassed
            && $isPastExpiration;

        if ($allPassed) {
            $status = OrganizerPermit::STATUS_VERIFIED;
            $reason = 'Your Davao City LGU permit passed all automatic verification checks.';
        } elseif ($onlyPastExpiryFailed) {
            $status = OrganizerPermit::STATUS_EXPIRED;
            $reason = 'The submitted permit has already expired as of ' . ($expiry?->format('M d, Y') ?? 'today') . '. Please submit a renewed Davao City LGU permit.';
        } elseif (!$hasValidFileSignature || !$hasMinLength || !$hasAnyPermitSignal) {
            $status = OrganizerPermit::STATUS_REJECTED;
            if (!$hasValidFileSignature) {
                $reason = 'Permit rejected: the uploaded file is empty, corrupt, or does not match a valid PDF, JPG, or PNG document.';
            } elseif (!$hasMinLength) {
                $reason = 'Permit rejected: no readable text could be extracted from the document. Please upload a valid, legible Davao City LGU permit.';
            } else {
                $reason = 'Permit rejected: the uploaded document does not appear to be a Davao City LGU permit.';
            }
        } else {
            $status = OrganizerPermit::STATUS_RESUBMISSION_REQUIRED;
            $failureReasons = array_values(array_unique(array_filter(array_map(
                fn (array $check): ?string => !$check['passed'] ? ($check['reason'] ?? null) : null,
                $checks
            ))));
            $reason = implode(' ', $failureReasons) ?: 'Permit verification could not be completed. Please submit a clearer document.';
        }

        $passedCount = count(array_filter($checks, fn (array $c): bool => (bool) $c['passed']));

        $ocrData = [
            'raw_ocr_text'        => $trimmedOcr !== '' ? $trimmedOcr : null,
            'qr_payload'          => $trimmedQr !== '' ? $trimmedQr : null,
            'file_signature_ok'   => $hasValidFileSignature,
            'checks'              => $checks,
            'confidence'          => round($passedCount / count($checks), 2),
            'inspected_at'        => now()->toIso8601String(),
        ];

        return [
            'status'   => $status,
            'reason'   => $reason,
            'checks'   => $checks,
            'ocr_data' => $ocrData,
        ];
    }

    private function hasValidStoredFileSignature(OrganizerPermit $permit): bool
    {
        $path = (string) $permit->document_path;
        if ($path === '' || !Storage::disk('local')->exists($path)) {
            return true;
        }

        $contents = (string) Storage::disk('local')->get($path);
        if (strlen($contents) < 8) {
            return false;
        }

        $head = substr($contents, 0, 16);
        $mime = strtolower((string) $permit->document_mime);

        return match ($mime) {
            'application/pdf'         => str_starts_with($head, '%PDF-'),
            'image/png'               => str_starts_with($head, "\x89PNG\r\n\x1a\n"),
            'image/jpeg', 'image/jpg' => str_starts_with($head, "\xFF\xD8\xFF"),
            default                   => false,
        };
    }

    /**
     * Lazily expire any verified permits for this user whose expiration date is before today.
     */
    public function expireStalePermitsForUser(User $user): int
    {
        $today = Carbon::today(config('app.timezone'))->toDateString();

        $stalePermits = $user->organizerPermits()
            ->where('status', OrganizerPermit::STATUS_VERIFIED)
            ->whereDate('permit_expiration_date', '<', $today)
            ->get();

        foreach ($stalePermits as $permit) {
            $permit->update([
                'status'        => OrganizerPermit::STATUS_EXPIRED,
                'expired_at'    => now(),
                'status_reason' => 'Your Davao City LGU permit expired on ' . ($permit->permit_expiration_date?->format('M d, Y') ?? 'a past date') . '. Please submit a renewed permit to continue creating new events.',
            ]);

            $this->notificationService->notifyOrganizerPermitStatus($permit->fresh());
        }

        return $stalePermits->count();
    }

    private function hasDateSignal(string $normOcr, ?Carbon $date): bool
    {
        if (!$date || $normOcr === '') {
            return false;
        }

        $formats = [
            'Y-m-d',
            'm/d/Y',
            'n/j/Y',
            'd/m/Y',
            'M j, Y',
            'M d, Y',
            'F j, Y',
            'F d, Y',
            'j M Y',
            'd M Y',
            'j F Y',
            'd F Y',
        ];

        foreach ($formats as $format) {
            $candidate = $this->normalizeText($date->format($format));
            if ($candidate !== '' && str_contains($normOcr, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $allowedHosts
     */
    private function matchAllowedHost(string $host, array $allowedHosts): ?string
    {
        if ($host === '') {
            return null;
        }

        foreach ($allowedHosts as $allowed) {
            $allowed = strtolower(trim($allowed));
            if ($allowed === '') {
                continue;
            }

            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return $allowed;
            }
        }

        return null;
    }
}
