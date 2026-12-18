<?php

namespace App\Http\Controllers\Verify;

use App\Http\Controllers\Controller;
use App\Models\OrganizerPermit;
use App\Services\NotificationService;
use App\Services\PermitVerificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrganizerPermitController extends Controller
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

    public function __construct(
        private PermitVerificationService $permitService,
        private NotificationService $notificationService
    ) {}

    public function create()
    {
        $user = Auth::user();

        if (!$user->isVerifiedOrganizer()) {
            return redirect()->route('organizer.verification.create')
                ->with('error', 'Please complete your identity verification first before submitting an LGU permit.');
        }

        $this->permitService->expireStalePermitsForUser($user);

        if ($user->hasPermitExemption() || $user->hasValidVerifiedPermit()) {
            return redirect()->route('organizer.permit.status')
                ->with('info', 'Your account is already authorized to create events.');
        }

        if ($user->hasPendingPermit()) {
            return redirect()->route('organizer.permit.status')
                ->with('info', 'Your Davao City LGU permit submission is currently under review.');
        }

        $approvedVerification = $user->organizerVerification()
            ->where('status', 'approved')
            ->latest('id')
            ->first();

        $latestPermit = $user->organizerPermits()->latest('id')->first();

        return view('organizer.permit', [
            'approvedVerification'    => $approvedVerification,
            'defaultOrganizationName' => $approvedVerification?->organization_name ?? '',
            'latestPermit'            => $latestPermit,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();

        if (!$user->isVerifiedOrganizer()) {
            return redirect()->route('organizer.verification.create')
                ->with('error', 'Please complete your identity verification first before submitting an LGU permit.');
        }

        $this->permitService->expireStalePermitsForUser($user);

        if ($user->hasPermitExemption() || $user->hasValidVerifiedPermit()) {
            return redirect()->route('organizer.permit.status')
                ->with('info', 'Your account is already authorized to create events.');
        }

        if ($user->hasPendingPermit()) {
            return redirect()->route('organizer.permit.status')
                ->with('info', 'You already have a permit submission pending review.');
        }

        $today = Carbon::today(config('app.timezone'))->toDateString();
        $maxKb = (int) config('verification.permit_max_kb', 10240);

        $validated = $request->validate([
            'organization_name'      => ['required', 'string', 'max:255'],
            'permit_number'          => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9\-\/]+$/'],
            'issuing_authority'      => ['required', 'string', 'max:255'],
            'permit_issue_date'      => ['required', 'date', 'before_or_equal:' . $today],
            'permit_expiration_date' => ['required', 'date', 'after_or_equal:permit_issue_date'],
            'permit_document'        => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:' . $maxKb],
            'ocr_text'               => ['nullable', 'string'],
            'qr_payload'             => ['nullable', 'string'],
        ], [
            'permit_number.regex'                  => 'Permit number may only contain letters, numbers, hyphens, and slashes.',
            'permit_issue_date.before_or_equal'    => 'Permit issue date cannot be in the future.',
            'permit_expiration_date.after_or_equal'=> 'Permit expiration date must be on or after the issue date.',
            'permit_document.mimes'                => 'Permit document must be a PDF, JPG, JPEG, or PNG file.',
            'permit_document.max'                  => 'Permit document must not exceed 10MB.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('permit_document');
        $this->assertSafePermitFile($file);

        $detectedMime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream'));
        $extension    = $this->resolveSanitizedExtension($file, $detectedMime);
        $filename     = Str::random(40) . '.' . $extension;
        $directory    = 'organizer_permits/' . $user->id;

        $path = Storage::disk('local')->putFileAs($directory, $file, $filename);
        if (!$path) {
            return back()->with('error', 'Failed to store permit document. Please try again.')->withInput();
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
            'organization_name'      => trim($validated['organization_name']),
            'permit_number'          => trim($validated['permit_number']),
            'issuing_authority'      => trim($validated['issuing_authority']),
            'permit_issue_date'      => $validated['permit_issue_date'],
            'permit_expiration_date' => $validated['permit_expiration_date'],
            'document_path'          => $path,
            'document_mime'          => $storedMime,
            'status'                 => OrganizerPermit::STATUS_PENDING,
        ]);

        $permit->update([
            'status' => OrganizerPermit::STATUS_UNDER_REVIEW,
        ]);

        $inspection = $this->permitService->inspect(
            $permit,
            $validated['ocr_text'] ?? null,
            $validated['qr_payload'] ?? null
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

        $this->notificationService->notifyOrganizerPermitStatus($permit->fresh());

        $flashType = $finalStatus === OrganizerPermit::STATUS_VERIFIED ? 'success' : 'error';

        return redirect()->route('organizer.permit.status')
            ->with($flashType, $inspection['reason']);
    }

    public function status()
    {
        $user = Auth::user();

        if (!$user->isVerifiedOrganizer()) {
            return redirect()->route('organizer.verification.create')
                ->with('error', 'Please complete your identity verification first.');
        }

        $this->permitService->expireStalePermitsForUser($user);

        $permits      = $user->organizerPermits()->latest('id')->get();
        $latestPermit = $permits->first();
        $isExempt     = $user->hasPermitExemption();

        return view('organizer.permit-status', [
            'latestPermit' => $latestPermit,
            'permits'      => $permits,
            'isExempt'     => $isExempt,
        ]);
    }

    public function document(OrganizerPermit $permit)
    {
        if ($permit->user_id !== Auth::id()) {
            abort(403, 'Unauthorized access to permit document.');
        }

        if (!Auth::user()->isVerifiedOrganizer()) {
            return redirect()->route('organizer.verification.create');
        }

        if (!Storage::disk('local')->exists($permit->document_path)) {
            abort(404, 'Permit document not found.');
        }

        $contents = Storage::disk('local')->get($permit->document_path);
        $filename = basename($permit->document_path);

        return response($contents, 200, [
            'Content-Type'        => $permit->document_mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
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
            'application/pdf'               => 'pdf',
            'image/png'                     => 'png',
            'image/jpeg', 'image/jpg'       => 'jpg',
            default                         => strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension())),
        };

        return in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) ? $ext : 'pdf';
    }
}
