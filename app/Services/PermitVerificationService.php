<?php

namespace App\Services;

use App\Models\OrganizerPermit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PermitVerificationService
{
    private const DISALLOWED_SIGNATURES = [
        '<svg',
        '<html',
        '<!doctype html',
        '<script',
        '<?php',
    ];

    private const DISALLOWED_MIMES = [
        'image/svg+xml',
        'text/html',
        'application/xhtml+xml',
        'text/xml',
        'application/xml',
        'text/javascript',
        'application/javascript',
        'text/x-php',
        'application/x-httpd-php',
    ];

    public function __construct(private NotificationService $notificationService) {}

    /**
     * Validate file safety, store permit on private local disk, run inspection,
     * persist final permit status, and notify the organizer.
     *
     * @param  array<string, mixed>  $permitData
     * @return array{permit: OrganizerPermit, inspection: array{status: string, reason: string, checks: array<string, array<string, mixed>>, ocr_data: array<string, mixed>}}
     */
    public function submit(User $user, array $permitData, UploadedFile $file): array
    {
        $this->assertSafePermitFile($file);

        $detectedMime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream'));
        $extension    = $this->resolveSanitizedExtension($file, $detectedMime);
        $filename     = Str::random(40) . '.' . $extension;
        $directory    = 'organizer_permits/' . $user->id;

        $path = Storage::disk('local')->putFileAs($directory, $file, $filename);
        if (!$path) {
            throw new \RuntimeException('Failed to store permit document. Please try again.');
        }

        $storedMime = strtolower((string) (Storage::disk('local')->mimeType($path) ?: $detectedMime));
        if (in_array($storedMime, self::DISALLOWED_MIMES, true)) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages([
                'permit_document' => 'Unsupported or disguised file type. Please upload a valid PDF, JPG, or PNG document.',
            ]);
        }

        $permit = OrganizerPermit::create([
            'user_id'                => $user->id,
            'organization_name'      => trim((string) $permitData['organization_name']),
            'permit_number'          => trim((string) $permitData['permit_number']),
            'issuing_authority'      => trim((string) $permitData['issuing_authority']),
            'permit_issue_date'      => $permitData['permit_issue_date'],
            'permit_expiration_date' => $permitData['permit_expiration_date'],
            'document_path'          => $path,
            'document_mime'          => $storedMime,
            'status'                 => OrganizerPermit::STATUS_PENDING,
        ]);

        $permit->update([
            'status' => OrganizerPermit::STATUS_UNDER_REVIEW,
        ]);

        $inspection = $this->inspect(
            $permit,
            $permitData['ocr_text'] ?? null,
            $permitData['qr_payload'] ?? null
        );

        $finalStatus = $inspection['status'];
        $permit->update([
            'status'        => $finalStatus,
            'status_reason' => $inspection['reason'],
            'ocr_data'      => $inspection['ocr_data'],
            'verified_at'   => $finalStatus === OrganizerPermit::STATUS_VERIFIED ? now() : null,
            'rejected_at'   => $finalStatus === OrganizerPermit::STATUS_REJECTED ? now() : null,
            'expired_at'    => $finalStatus === OrganizerPermit::STATUS_EXPIRED ? now() : null,
        ]);

        $freshPermit = $permit->fresh();
        $this->notificationService->notifyOrganizerPermitStatus($freshPermit);

        return [
            'permit'     => $freshPermit,
            'inspection' => $inspection,
        ];
    }

    public function extractEventTitle(
        ?string $ocrText,
        ?string $organizationName = null,
        ?string $issuingAuthority = null
    ): ?string {
        $text = trim((string) $ocrText);
        if ($text === '') {
            return null;
        }

        $rawLines = preg_split('/\R+/u', $text) ?: [];
        $lines    = array_values(array_filter(array_map(
            fn (string $line): string => trim((string) preg_replace('/\s+/u', ' ', $line)),
            $rawLines
        ), fn (string $line): bool => $line !== ''));

        if (empty($lines)) {
            return null;
        }

        $labelPattern = '/^(?:event\s*title|title\s+of\s+(?:the\s+)?(?:event|activity)|name\s+of\s+(?:the\s+)?(?:event|activity)|event\s*name|activity\s*title|activity\s*\/\s*event|title)\b\s*[:\-–—]?\s*(.*)$/i';
        $eventColonPattern = '/^event\s*[:\-–—]\s*(.+)$/i';

        foreach ($lines as $idx => $line) {
            $candidate = null;

            if (preg_match($labelPattern, $line, $m)) {
                $inline = trim($m[1] ?? '');
                if ($inline !== '') {
                    $candidate = $inline;
                } elseif (isset($lines[$idx + 1])) {
                    $candidate = $lines[$idx + 1];
                }
            } elseif (preg_match($eventColonPattern, $line, $m)) {
                $candidate = trim($m[1] ?? '');
            }

            if ($candidate !== null) {
                $cleaned = $this->cleanExtractedTitle($candidate);
                if ($cleaned !== null && !$this->isExcludedTitleLine($cleaned, $organizationName, $issuingAuthority)) {
                    return $cleaned;
                }
            }
        }

        // Fallback: pick most plausible 3-12 word title line (preferring lines after permit heading)
        $seenHeading      = false;
        $preferredMatches = [];
        $otherMatches     = [];

        foreach ($lines as $line) {
            if (preg_match('/permit|clearance|authorization/i', $line)) {
                $seenHeading = true;
            }

            $cleaned = $this->cleanExtractedTitle($line);
            if ($cleaned === null || $this->isExcludedTitleLine($cleaned, $organizationName, $issuingAuthority)) {
                continue;
            }

            $wordCount = count(preg_split('/\s+/u', $cleaned) ?: []);
            if ($wordCount < 2 || $wordCount > 12) {
                continue;
            }

            if ($seenHeading && $wordCount >= 3) {
                $preferredMatches[] = $cleaned;
            } elseif ($wordCount >= 3) {
                $otherMatches[] = $cleaned;
            }
        }

        if (!empty($preferredMatches)) {
            return $preferredMatches[0];
        }

        if (!empty($otherMatches)) {
            return $otherMatches[0];
        }

        return null;
    }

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

        $passedCount          = count(array_filter($checks, fn (array $c): bool => (bool) $c['passed']));
        $extractedEventTitle  = $this->extractEventTitle(
            $trimmedOcr,
            $permit->organization_name,
            $permit->issuing_authority
        );

        $ocrData = [
            'raw_ocr_text'          => $trimmedOcr !== '' ? $trimmedOcr : null,
            'qr_payload'            => $trimmedQr !== '' ? $trimmedQr : null,
            'extracted_event_title' => $extractedEventTitle,
            'file_signature_ok'     => $hasValidFileSignature,
            'checks'                => $checks,
            'confidence'            => round($passedCount / count($checks), 2),
            'inspected_at'          => now()->toIso8601String(),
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

    private function cleanExtractedTitle(string $raw): ?string
    {
        $cleaned = preg_replace('/^[•\-\*:\s–—]+/u', '', $raw) ?? $raw;
        $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/[,.;:]+$/u', '', trim($cleaned)) ?? trim($cleaned);
        $cleaned = trim($cleaned);

        if (mb_strlen($cleaned, 'UTF-8') < 4 || mb_strlen($cleaned, 'UTF-8') > 140) {
            return null;
        }

        return $cleaned;
    }

    private function isExcludedTitleLine(
        string $line,
        ?string $organizationName = null,
        ?string $issuingAuthority = null
    ): bool {
        $norm = $this->normalizeText($line);
        if ($norm === '') {
            return true;
        }

        if ($organizationName && $norm === $this->normalizeText($organizationName)) {
            return true;
        }

        if ($issuingAuthority && $norm === $this->normalizeText($issuingAuthority)) {
            return true;
        }

        if (preg_match('/^https?:\/\/|^www\./i', $line)) {
            return true;
        }

        // Pure numbers, pure dates, or bare permit-code-like tokens
        if (preg_match('/^[\d\-\/\.\s,:]+$/', $line) || preg_match('/^[A-Z]{1,6}[\-\/]\d[\w\-\/]*$/i', $line)) {
            return true;
        }

        $boilerplatePatterns = [
            '/^republic of the philippines$/i',
            '/^city government of davao$/i',
            '/^office of the city mayor/i',
            '/^(?:mayor\'?s|business|special|barangay)\s+(?:permit|clearance)/i',
            '/^(?:permit\s*(?:no|number|#)|issued\s+(?:to|on|at)|date\s+issued|issue\s+date|expir(?:es|y|ation)\s*(?:date|on)?|valid\s+(?:until|thru|through|from)|issuing\s+authority|organization|applicant|address|venue|location|official\s+receipt|o\.?r\.?\s*(?:no|number)|amount\s+paid|tel|phone|email|tin)\b/i',
            '/\b(?:street|st\.|avenue|ave\.|road|rd\.|boulevard|blvd\.|barangay|brgy\.|purok|subdivision|subd\.)\b.*\bdavao\s+city\b/i',
            '/^\d{1,5}\s+\S+.*(?:street|st\.|avenue|ave\.|road|rd\.|boulevard|blvd\.|barangay|brgy\.|purok|davao)/i',
            '/^davao\s+city$/i',
            '/^philippines$/i',
        ];

        foreach ($boilerplatePatterns as $pattern) {
            if (preg_match($pattern, $line)) {
                return true;
            }
        }

        return false;
    }

    private function assertSafePermitFile(UploadedFile $file): void
    {
        $clientMime = strtolower((string) $file->getClientMimeType());
        $actualMime = strtolower((string) $file->getMimeType());

        if (in_array($clientMime, self::DISALLOWED_MIMES, true) || in_array($actualMime, self::DISALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'permit_document' => 'SVG, HTML, and script files are not allowed. Please upload a PDF, JPG, or PNG file.',
            ]);
        }

        $realPath = $file->getRealPath();
        if ($realPath && is_readable($realPath)) {
            $head = strtolower((string) file_get_contents($realPath, false, null, 0, 1024));
            foreach (self::DISALLOWED_SIGNATURES as $sig) {
                if (str_contains($head, $sig)) {
                    throw ValidationException::withMessages([
                        'permit_document' => 'Invalid or disguised document content detected. Please upload a genuine PDF, JPG, or PNG file.',
                    ]);
                }
            }
        }
    }

    private function resolveSanitizedExtension(UploadedFile $file, string $mime): string
    {
        $ext = match ($mime) {
            'application/pdf'         => 'pdf',
            'image/png'               => 'png',
            'image/jpeg', 'image/jpg' => 'jpg',
            default                   => strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension())),
        };

        return in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) ? $ext : 'pdf';
    }
}
