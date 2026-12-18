<?php

use App\Events\UserNotificationCreated;
use App\Models\Event;
use App\Models\OrganizerPermit;
use App\Models\OrganizerVerification;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\EventService;
use App\Services\PermitVerificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function permitMakeIdVerifiedUser(array $verificationAttrs = [], array $userAttrs = []): User
{
    $user = User::factory()->create($userAttrs);

    OrganizerVerification::create(array_merge([
        'user_id'                      => $user->id,
        'applicant_name'               => $user->name,
        'organization_name'            => 'Davao Care Foundation',
        'organization_type'            => 'non_profit',
        'identification_number'        => 'ORG-' . $user->id,
        'identification_document_path' => 'verifications/doc.jpg',
        'phone'                        => '09171234567',
        'address'                      => 'Davao City',
        'status'                       => 'approved',
        'permit_exempt'                => false,
        'approved_at'                  => now(),
    ], $verificationAttrs));

    return $user;
}

function permitValidOcrText(
    string $orgName = 'Davao Care Foundation',
    string $permitNumber = 'BP-2026-00421',
    string $authority = 'Office of the City Mayor - Davao City',
    ?Carbon $issueDate = null,
    ?string $eventTitle = 'Davao Riverbank Cleanup'
): string {
    $tz        = config('app.timezone');
    $issue     = ($issueDate ?? Carbon::today($tz)->subDays(10))->format('Y-m-d');
    $titleLine = $eventTitle ? "Event Title: {$eventTitle}\n" : '';

    return "REPUBLIC OF THE PHILIPPINES\n{$authority}\nMAYOR'S PERMIT\nPermit No: {$permitNumber}\nIssued to: {$orgName}\n{$titleLine}Date Issued: {$issue}";
}

function permitValidEventOnlyPayload(array $overrides = []): array
{
    $date = Carbon::now(config('app.timezone'))->addDays(5);

    return array_merge([
        'title'               => 'Davao Riverbank Cleanup',
        'description'         => 'Cleaning up plastics and debris along Davao River.',
        'date'                => $date->format('Y-m-d'),
        'time'                => '09:00',
        'end_time'            => '12:00',
        'location'            => 'Bankerohan, Davao City',
        'required_volunteers' => 15,
    ], $overrides);
}

function permitValidEventPayload(array $overrides = []): array
{
    $tz    = config('app.timezone');
    $issue = Carbon::today($tz)->subDays(10);

    $orgName      = $overrides['organization_name'] ?? 'Davao Care Foundation';
    $permitNumber = $overrides['permit_number'] ?? 'BP-2026-00421';
    $authority    = $overrides['issuing_authority'] ?? 'Office of the City Mayor - Davao City';
    $eventTitle   = $overrides['title'] ?? 'Davao Riverbank Cleanup';

    return array_merge(permitValidEventOnlyPayload(), [
        'organization_name' => $orgName,
        'permit_number'     => $permitNumber,
        'issuing_authority' => $authority,
        'permit_issue_date' => $issue->toDateString(),
        'permit_document'   => UploadedFile::fake()->image('permit.png', 600, 800),
        'ocr_text'          => permitValidOcrText($orgName, $permitNumber, $authority, $issue, $eventTitle),
        'qr_payload'        => 'https://permits.davaocity.gov.ph/verify/' . $permitNumber,
    ], $overrides);
}

it('1. always renders combined event fields and LGU permit upload section on events.create regardless of permit_exempt or older verified permit', function () {
    $tz = config('app.timezone');

    $assertCombinedForm = function (User $organizer): void {
        $this->actingAs($organizer)
            ->get(route('events.create'))
            ->assertOk()
            ->assertSee(route('events.store'), false)
            ->assertSee('Step 1: Davao City LGU Permit')
            ->assertSee('name="permit_document"', false)
            ->assertSee('name="organization_name"', false)
            ->assertSee('name="permit_number"', false)
            ->assertSee('name="issuing_authority"', false)
            ->assertSee('name="permit_issue_date"', false)
            ->assertDontSee('name="permit_expiration_date"', false)
            ->assertDontSee('Permit Expiration Date')
            ->assertSee('name="ocr_text"', false)
            ->assertSee('name="qr_payload"', false)
            ->assertSee('id="scan-status"', false)
            ->assertSee('id="extracted-title-panel"', false)
            ->assertSee('id="extracted-title-text"', false)
            ->assertSee('id="apply-extracted-title-btn"', false)
            ->assertSee('tesseract.js', false)
            ->assertSee('pdf.min.js', false)
            ->assertSee('jsqr', false)
            ->assertSee('name="title"', false)
            ->assertSee('name="description"', false)
            ->assertSee('name="location"', false);
    };

    // Case A: Organizer with no permit
    $noPermitOrganizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $assertCombinedForm($noPermitOrganizer);

    // Case B: Grandfathered organizer with permit_exempt = true
    $grandfathered = permitMakeIdVerifiedUser(['permit_exempt' => true]);
    $assertCombinedForm($grandfathered);

    // Case C: Organizer with an older valid verified permit
    $olderPermitOrganizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    OrganizerPermit::create([
        'user_id'           => $olderPermitOrganizer->id,
        'organization_name' => 'Davao Care Foundation',
        'permit_number'     => 'BP-2026-PREV',
        'issuing_authority' => 'Office of the City Mayor - Davao City',
        'permit_issue_date' => Carbon::today($tz)->subDays(20)->toDateString(),
        'document_path'     => 'organizer_permits/' . $olderPermitOrganizer->id . '/prev.jpg',
        'document_mime'     => 'image/jpeg',
        'status'            => OrganizerPermit::STATUS_VERIFIED,
        'verified_at'       => now()->subDays(10),
    ]);
    $assertCombinedForm($olderPermitOrganizer);
});

it('2. requires permit fields and file on POST events.store even for grandfathered or older-permit organizers and validates inputs cleanly', function () {
    Storage::fake('local');
    Storage::fake('public');

    $tz    = config('app.timezone');
    $issue = Carbon::today($tz)->subDays(5)->toDateString();

    $grandfathered = permitMakeIdVerifiedUser(['permit_exempt' => true]);

    $this->actingAs($grandfathered)
        ->from(route('events.create'))
        ->post(route('events.store'), permitValidEventOnlyPayload())
        ->assertRedirect(route('events.create'))
        ->assertSessionHasErrors([
            'organization_name',
            'permit_number',
            'issuing_authority',
            'permit_issue_date',
            'permit_document',
        ]);

    expect(Event::count())->toBe(0);
    expect(OrganizerPermit::count())->toBe(0);

    // Older verified permit also cannot bypass fresh permit requirement
    $olderPermitOrganizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    OrganizerPermit::create([
        'user_id'           => $olderPermitOrganizer->id,
        'organization_name' => 'Davao Care Foundation',
        'permit_number'     => 'BP-2026-OLD',
        'issuing_authority' => 'Office of the City Mayor - Davao City',
        'permit_issue_date' => $issue,
        'document_path'     => 'organizer_permits/' . $olderPermitOrganizer->id . '/old.jpg',
        'document_mime'     => 'image/jpeg',
        'status'            => OrganizerPermit::STATUS_VERIFIED,
        'verified_at'       => now()->subDays(5),
    ]);

    $this->actingAs($olderPermitOrganizer)
        ->from(route('events.create'))
        ->post(route('events.store'), permitValidEventOnlyPayload())
        ->assertRedirect(route('events.create'))
        ->assertSessionHasErrors([
            'organization_name',
            'permit_number',
            'issuing_authority',
            'permit_issue_date',
            'permit_document',
        ]);

    expect(Event::count())->toBe(0);
    expect(OrganizerPermit::count())->toBe(1);

    // Wrong mime (.txt) & bad permit_number characters
    $this->actingAs($grandfathered)
        ->from(route('events.create'))
        ->post(route('events.store'), array_merge(permitValidEventOnlyPayload(), [
            'organization_name' => 'Davao Care Foundation',
            'permit_number'     => 'INVALID PERMIT $$$',
            'issuing_authority' => 'Office of the City Mayor',
            'permit_issue_date' => $issue,
            'permit_document'   => UploadedFile::fake()->create('permit.txt', 10, 'text/plain'),
        ]))
        ->assertSessionHasErrors(['permit_number', 'permit_document']);

    // Disguised SVG uploaded as .png
    $disguisedSvg = UploadedFile::fake()->createWithContent(
        'permit.png',
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
    );

    $this->actingAs($grandfathered)
        ->from(route('events.create'))
        ->post(route('events.store'), array_merge(permitValidEventOnlyPayload(), [
            'organization_name' => 'Davao Care Foundation',
            'permit_number'     => 'BP-2026-00421',
            'issuing_authority' => 'Office of the City Mayor',
            'permit_issue_date' => $issue,
            'permit_document'   => $disguisedSvg,
        ]))
        ->assertSessionHasErrors('permit_document');

    // Oversized (>10MB)
    $this->actingAs($grandfathered)
        ->from(route('events.create'))
        ->post(route('events.store'), array_merge(permitValidEventOnlyPayload(), [
            'organization_name' => 'Davao Care Foundation',
            'permit_number'     => 'BP-2026-00421',
            'issuing_authority' => 'Office of the City Mayor',
            'permit_issue_date' => $issue,
            'permit_document'   => UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf'),
        ]))
        ->assertSessionHasErrors('permit_document');

    expect(Event::count())->toBe(0);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

it('3. redirects ID-unverified user to organizer.verification.create on GET events.create and POST events.store and removes standalone permit routes', function () {
    $volunteer = User::factory()->create();

    $this->actingAs($volunteer)
        ->get(route('events.create'))
        ->assertRedirect(route('organizer.verification.create'));

    $this->actingAs($volunteer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect(route('organizer.verification.create'));

    expect(Route::has('events.permit.store'))->toBeFalse();
    expect(Route::has('organizer.permit.create'))->toBeFalse();
    expect(Route::has('organizer.permit.status'))->toBeFalse();
    expect(Route::has('organizer.permit.document'))->toBeTrue();
});

it('4. blocks event creation when newly submitted permit fails verification even for permit_exempt or older-permit organizers', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $tz = config('app.timezone');

    // Grandfathered organizer submits valid event fields + permit missing QR (resubmission_required)
    $grandfathered = permitMakeIdVerifiedUser(['permit_exempt' => true]);

    $this->actingAs($grandfathered)
        ->post(route('events.store'), permitValidEventPayload([
            'qr_payload' => '',
        ]))
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('error')
        ->assertSessionHasInput('title', 'Davao Riverbank Cleanup');

    expect(Event::count())->toBe(0);

    $failedPermit = OrganizerPermit::where('user_id', $grandfathered->id)->first();
    expect($failedPermit)->not->toBeNull();
    expect($failedPermit->status)->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($failedPermit->event_id)->toBeNull();

    // Older verified permit organizer submits a fresh permit missing organization match -> no event created, saved as resubmission_required with event_id null
    $olderOrganizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    OrganizerPermit::create([
        'user_id'           => $olderOrganizer->id,
        'organization_name' => 'Davao Care Foundation',
        'permit_number'     => 'BP-2026-PREV',
        'issuing_authority' => 'Office of the City Mayor - Davao City',
        'permit_issue_date' => Carbon::today($tz)->subDays(20)->toDateString(),
        'document_path'     => 'organizer_permits/' . $olderOrganizer->id . '/prev.jpg',
        'document_mime'     => 'image/jpeg',
        'status'            => OrganizerPermit::STATUS_VERIFIED,
        'verified_at'       => now()->subDays(10),
    ]);

    $pastIssue = Carbon::today($tz)->subMonths(12);

    $this->actingAs($olderOrganizer)
        ->post(route('events.store'), permitValidEventPayload([
            'permit_number'     => 'BP-2025-MISMATCH',
            'organization_name' => 'Wrong Organization Name',
            'permit_issue_date' => $pastIssue->toDateString(),
            'ocr_text'          => permitValidOcrText('Wrong Organization Name', 'BP-2025-MISMATCH', 'Office of the City Mayor - Davao City', $pastIssue),
            'qr_payload'        => 'https://davaocity.gov.ph/verify/BP-2025-MISMATCH',
        ]))
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('error');

    expect(Event::count())->toBe(0);
    $failedAttempt = $olderOrganizer->fresh()->latestPermit;
    expect($failedAttempt->permit_number)->toBe('BP-2025-MISMATCH');
    expect($failedAttempt->status)->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($failedAttempt->event_id)->toBeNull();

    // Status + remarks shown inline on events.create
    $this->actingAs($grandfathered)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Resubmission Required')
        ->assertSee('Official QR verification code could not be read')
        ->assertSee(route('organizer.permit.document', $failedPermit), false);
});

it('5. evaluates all automatic permit verification checks and extracts event title for audit storage without bypassing checks', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser(['organization_name' => 'Davao Care Foundation']);
    $service   = app(PermitVerificationService::class);
    $tz        = config('app.timezone');
    $issue     = Carbon::today($tz)->subDays(10);

    $makePermit = function (array $overrides = []) use ($organizer, $issue): OrganizerPermit {
        return OrganizerPermit::create(array_merge([
            'user_id'           => $organizer->id,
            'organization_name' => 'Davao Care Foundation',
            'permit_number'     => 'BP-2026-00421',
            'issuing_authority' => 'Office of the City Mayor - Davao City',
            'permit_issue_date' => $issue->toDateString(),
            'document_path'     => 'organizer_permits/' . $organizer->id . '/sample.jpg',
            'document_mime'     => 'image/jpeg',
            'status'            => OrganizerPermit::STATUS_PENDING,
        ], $overrides));
    };

    // 5a. All checks pass -> verified + extracted_event_title stored; no expiration check or signal
    $pValid = $makePermit();
    $resValid = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue, 'Coastal Cleanup Drive 2026'),
        'https://davaocity.gov.ph/permits/verify?no=BP-2026-00421'
    );
    expect($resValid['status'])->toBe(OrganizerPermit::STATUS_VERIFIED);
    expect($resValid['ocr_data']['extracted_event_title'])->toBe('Coastal Cleanup Drive 2026');
    expect($resValid['checks']['required_fields_present']['signals'])->not->toHaveKey('has_expiration_date');
    expect($resValid['checks']['date_valid'])->toHaveKeys(['passed', 'reason', 'date_evidenced', 'issue_date']);
    expect($resValid['checks']['date_valid'])->not->toHaveKey('expiration_date');
    expect($resValid['checks']['date_valid'])->not->toHaveKey('is_past_expiration');
    foreach ($resValid['checks'] as $check) {
        expect($check['passed'])->toBeTrue();
    }

    // 5b. Title extracted but QR missing -> still NOT verified (resubmission_required)
    $resNoQr = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue, 'Coastal Cleanup Drive 2026'),
        ''
    );
    expect($resNoQr['ocr_data']['extracted_event_title'])->toBe('Coastal Cleanup Drive 2026');
    expect($resNoQr['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resNoQr['checks']['qr_present_and_official']['passed'])->toBeFalse();

    // 5c. Unallowed QR host (spoofed lookalike) -> resubmission_required
    $resBadQrHost = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue),
        'https://evil-davaocity.gov.ph/verify'
    );
    expect($resBadQrHost['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resBadQrHost['checks']['qr_present_and_official']['passed'])->toBeFalse();

    // 5d. Fixable partial OCR missing authority or issue date -> resubmission_required; fabricated dates also fail date_valid
    $resMissingAuthorityAndDates = $service->inspect(
        $pValid,
        "MAYOR'S PERMIT\nPermit No: BP-2026-00421\nIssued to: Davao Care Foundation\nEvent Title: River Cleanup\n",
        'https://davaocity.gov.ph/verify'
    );
    expect($resMissingAuthorityAndDates['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resMissingAuthorityAndDates['checks']['required_fields_present']['passed'])->toBeFalse();
    expect($resMissingAuthorityAndDates['checks']['date_valid']['passed'])->toBeFalse();

    // 5d-2. Missing only issuing authority (issue date present) -> required_fields_present must still fail
    $resMissingAuthorityOnly = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Some Unrelated Office', $issue),
        'https://davaocity.gov.ph/verify'
    );
    expect($resMissingAuthorityOnly['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resMissingAuthorityOnly['checks']['required_fields_present']['passed'])->toBeFalse();

    // 5e. Organization name mismatch -> resubmission_required
    $pOrgMismatch = $makePermit(['organization_name' => 'Different Org Name']);
    $resOrgMismatch = $service->inspect(
        $pOrgMismatch,
        permitValidOcrText('Different Org Name', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue),
        'https://davaocity.gov.ph/verify'
    );
    expect($resOrgMismatch['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resOrgMismatch['checks']['organization_name_matches']['passed'])->toBeFalse();

    // 5f. Permit number unreadable in OCR -> resubmission_required
    $resPermitUnreadable = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'OTHER-99999', 'Office of the City Mayor - Davao City', $issue),
        'https://davaocity.gov.ph/verify'
    );
    expect($resPermitUnreadable['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resPermitUnreadable['checks']['permit_number_readable']['passed'])->toBeFalse();

    // 5g. Older issue date with no expiration date passes; future issue date fails date_valid without generating expired status
    $olderIssue = Carbon::today($tz)->subMonths(14);
    $pOlder     = $makePermit(['permit_issue_date' => $olderIssue->toDateString()]);
    $resOlder   = $service->inspect(
        $pOlder,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $olderIssue),
        'https://permits.davaocity.gov.ph/verify/BP-2026-00421'
    );
    expect($resOlder['status'])->toBe(OrganizerPermit::STATUS_VERIFIED);
    expect($resOlder['checks']['date_valid']['passed'])->toBeTrue();

    $futureIssue = Carbon::today($tz)->addDays(5);
    $pFuture     = $makePermit(['permit_issue_date' => $futureIssue->toDateString()]);
    $resFuture   = $service->inspect(
        $pFuture,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $futureIssue),
        'https://permits.davaocity.gov.ph/verify/BP-2026-00421'
    );
    expect($resFuture['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resFuture['checks']['date_valid']['passed'])->toBeFalse();

    // 5h. Heuristic handles multi-line labels and unlabeled permits skipping boilerplate/addresses
    $nextLineOcr = "MAYOR'S PERMIT\nActivity Title:\n  Matina Mangrove Planting Day\nPermit No: BP-2026-00421";
    expect($service->extractEventTitle($nextLineOcr, 'Davao Care Foundation', 'Office of the City Mayor - Davao City'))
        ->toBe('Matina Mangrove Planting Day');

    $unlabeledOcr = "REPUBLIC OF THE PHILIPPINES\nOFFICE OF THE CITY MAYOR\nMAYOR'S PERMIT\n123 San Pedro Street, Davao City\nBarangay Health Medical Mission\nDavao Care Foundation\nDate Issued: 2026-12-01";
    expect($service->extractEventTitle($unlabeledOcr, 'Davao Care Foundation', 'Office of the City Mayor'))
        ->toBe('Barangay Health Medical Mission');
});

it('6. creates event, associates verified permit event_id, stores private file, sends notifications, and preserves history on retry', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');
    Storage::fake('public');

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $volunteer = User::factory()->create();

    // Attempt 1: Missing QR fails -> permit saved in history with event_id = null, no event created
    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload(['qr_payload' => '']))
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('error');

    expect(Event::count())->toBe(0);
    $firstPermit = OrganizerPermit::where('user_id', $organizer->id)->first();
    expect($firstPermit)->not->toBeNull();
    expect($firstPermit->status)->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($firstPermit->event_id)->toBeNull();

    // Attempt 2: Valid combined submission creates Event and links new permit to event_id while keeping old history
    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload([
            'permit_number' => 'BP-2026-00999',
        ]))
        ->assertRedirect();

    $event = Event::where('organizer_id', $organizer->id)->first();
    expect($event)->not->toBeNull();
    expect($event->title)->toBe('Davao Riverbank Cleanup');

    expect(OrganizerPermit::where('user_id', $organizer->id)->count())->toBe(2);
    expect($firstPermit->fresh()->event_id)->toBeNull();

    $verifiedPermit = $organizer->fresh()->latestPermit;
    expect($verifiedPermit->status)->toBe(OrganizerPermit::STATUS_VERIFIED);
    expect($verifiedPermit->event_id)->toBe($event->id);
    expect($verifiedPermit->event->id)->toBe($event->id);
    expect($event->permits()->count())->toBe(1);
    expect($event->permits()->first()->id)->toBe($verifiedPermit->id);
    expect($verifiedPermit->ocr_data['extracted_event_title'])->toBe('Davao Riverbank Cleanup');

    Storage::disk('local')->assertExists($verifiedPermit->document_path);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();

    $permitNotif = UserNotification::where('user_id', $organizer->id)->where('type', 'permit_verified')->first();
    expect($permitNotif)->not->toBeNull();
    expect($permitNotif->url)->toBe(route('events.create'));
    expect($permitNotif->message)->not->toContain('expires');
    expect($permitNotif->data)->not->toHaveKey('expiration_date');

    expect(UserNotification::where('user_id', $volunteer->id)->where('type', 'new_event')->count())->toBe(1);
});

it('7. keeps older permits without expiration active, displays legacy expired records harmlessly, and allows editing existing events', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $tz        = config('app.timezone');

    $olderVerifiedPermit = OrganizerPermit::create([
        'user_id'           => $organizer->id,
        'organization_name' => 'Davao Care Foundation',
        'permit_number'     => 'BP-2025-VER',
        'issuing_authority' => 'Office of the City Mayor - Davao City',
        'permit_issue_date' => Carbon::today($tz)->subMonths(12)->toDateString(),
        'document_path'     => 'organizer_permits/' . $organizer->id . '/old-ver.jpg',
        'document_mime'     => 'image/jpeg',
        'status'            => OrganizerPermit::STATUS_VERIFIED,
        'verified_at'       => now()->subMonths(6),
    ]);

    $legacyExpiredPermit = OrganizerPermit::create([
        'user_id'                => $organizer->id,
        'organization_name'      => 'Davao Care Foundation',
        'permit_number'          => 'BP-2025-999',
        'issuing_authority'      => 'Office of the City Mayor - Davao City',
        'permit_issue_date'      => Carbon::today($tz)->subMonths(12)->toDateString(),
        'permit_expiration_date' => Carbon::today($tz)->subDay()->toDateString(),
        'document_path'          => 'organizer_permits/' . $organizer->id . '/old.jpg',
        'document_mime'          => 'image/jpeg',
        'status'                 => OrganizerPermit::STATUS_EXPIRED,
        'expired_at'             => now()->subDay(),
    ]);

    expect($legacyExpiredPermit->effectiveStatus())->toBe(OrganizerPermit::STATUS_EXPIRED);
    expect($olderVerifiedPermit->fresh()->effectiveStatus())->toBe(OrganizerPermit::STATUS_VERIFIED);

    $existingEvent = Event::create([
        'title'               => 'Existing Cleanup Event',
        'description'         => 'Created previously.',
        'date'                => Carbon::now($tz)->addDays(4)->setTime(9, 0),
        'end_time'            => Carbon::now($tz)->addDays(4)->setTime(12, 0),
        'location'            => 'Times Beach',
        'required_volunteers' => 10,
        'current_volunteers'  => 0,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ]);

    // Visiting events.create shows legacy expired badge harmlessly without running lazy expiry or emitting permit_expired
    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Expired')
        ->assertDontSee('Expires')
        ->assertSee('name="permit_document"', false)
        ->assertSee('name="title"', false);

    expect($olderVerifiedPermit->fresh()->status)->toBe(OrganizerPermit::STATUS_VERIFIED);
    expect(UserNotification::where('user_id', $organizer->id)->where('type', 'permit_expired')->count())->toBe(0);

    // Submitting a permit with no expiration date (even with older issue date) creates event cleanly
    $oldIssue = Carbon::today($tz)->subMonths(18);
    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload([
            'permit_number'     => 'BP-2024-NOEXP',
            'permit_issue_date' => $oldIssue->toDateString(),
            'ocr_text'          => permitValidOcrText('Davao Care Foundation', 'BP-2024-NOEXP', 'Office of the City Mayor - Davao City', $oldIssue),
            'qr_payload'        => 'https://davaocity.gov.ph/verify/BP-2024-NOEXP',
        ]))
        ->assertRedirect();

    expect(Event::where('title', 'Davao Riverbank Cleanup')->exists())->toBeTrue();

    // Editing existing event remains allowed without re-uploading a permit
    $this->actingAs($organizer)
        ->get(route('events.edit', $existingEvent))
        ->assertOk();

    $this->actingAs($organizer)
        ->put(route('events.update', $existingEvent), [
            'title'               => 'Updated Existing Cleanup Event',
            'description'         => $existingEvent->description,
            'date'                => $existingEvent->date->copy()->setTimezone($tz)->format('Y-m-d'),
            'time'                => $existingEvent->date->copy()->setTimezone($tz)->format('H:i'),
            'end_time'            => $existingEvent->end_time->copy()->setTimezone($tz)->format('H:i'),
            'location'            => $existingEvent->location,
            'required_volunteers' => $existingEvent->required_volunteers,
            'reason'              => 'Clarified title while updating event',
        ])
        ->assertRedirect(route('events.show', $existingEvent));

    expect($existingEvent->fresh()->title)->toBe('Updated Existing Cleanup Event');
});

it('8. rolls back event and event_id association if event creation throws while preserving permit record', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);

    $mockEventService = Mockery::mock(EventService::class);
    $mockEventService->shouldReceive('createEvent')
        ->once()
        ->andThrow(new \RuntimeException('Simulated storage error'));
    $this->app->instance(EventService::class, $mockEventService);

    $this->actingAs($organizer)
        ->from(route('events.create'))
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('error');

    expect(Event::count())->toBe(0);

    $permit = OrganizerPermit::where('user_id', $organizer->id)->first();
    expect($permit)->not->toBeNull();
    expect($permit->status)->toBe(OrganizerPermit::STATUS_VERIFIED);
    expect($permit->event_id)->toBeNull();
    Storage::disk('local')->assertExists($permit->document_path);
});

it('9. restricts permit document downloads to the owning organizer', function () {
    Storage::fake('local');

    $owner     = permitMakeIdVerifiedUser();
    $otherUser = permitMakeIdVerifiedUser();
    $tz        = config('app.timezone');

    $file = UploadedFile::fake()->image('permit-owner.jpg');
    $path = Storage::disk('local')->putFileAs('organizer_permits/' . $owner->id, $file, 'owner-doc.jpg');

    $permit = OrganizerPermit::create([
        'user_id'           => $owner->id,
        'organization_name' => 'Davao Care Foundation',
        'permit_number'     => 'BP-2026-777',
        'issuing_authority' => 'City Mayor',
        'permit_issue_date' => Carbon::today($tz)->subDays(2)->toDateString(),
        'document_path'     => $path,
        'document_mime'     => 'image/jpeg',
        'status'            => OrganizerPermit::STATUS_VERIFIED,
    ]);

    $this->actingAs($owner)
        ->get(route('organizer.permit.document', $permit))
        ->assertOk();

    $this->actingAs($otherUser)
        ->get(route('organizer.permit.document', $permit))
        ->assertForbidden();
});

it('10. removes standalone permit links from sidebar and always points Create Event CTAs to events.create', function () {
    $organizerNoPermit = permitMakeIdVerifiedUser(['permit_exempt' => false]);

    $this->actingAs($organizerNoPermit)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Event')
        ->assertSee('Organize Events')
        ->assertDontSee('LGU Permit')
        ->assertDontSee('Submit LGU Permit')
        ->assertDontSee('/organizer/permit"');

    $this->actingAs($organizerNoPermit)
        ->get(route('volunteers.organized-events'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Event')
        ->assertDontSee('Submit LGU Permit')
        ->assertDontSee('LGU Permit');

    $this->actingAs($organizerNoPermit)
        ->get(route('events.index'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Event')
        ->assertDontSee('Submit LGU Permit');

    $this->actingAs($organizerNoPermit)
        ->get(route('organizer.verification.status'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Your First Event')
        ->assertDontSee('Submit LGU Permit');
});

it('11. marks unreadable, non-permit, or corrupt documents as rejected with notification and keeps event_id null', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $service   = app(PermitVerificationService::class);
    $tz        = config('app.timezone');
    $issue     = Carbon::today($tz)->subDays(5);

    $dummyPermit = OrganizerPermit::create([
        'user_id'           => $organizer->id,
        'organization_name' => 'Davao Care Foundation',
        'permit_number'     => 'BP-2026-00421',
        'issuing_authority' => 'Office of the City Mayor - Davao City',
        'permit_issue_date' => $issue->toDateString(),
        'document_path'     => 'organizer_permits/' . $organizer->id . '/missing.jpg',
        'document_mime'     => 'image/jpeg',
        'status'            => OrganizerPermit::STATUS_PENDING,
    ]);

    $resUnreadable = $service->inspect($dummyPermit, 'blurry text', 'https://davaocity.gov.ph/verify');
    expect($resUnreadable['status'])->toBe(OrganizerPermit::STATUS_REJECTED);
    expect($resUnreadable['reason'])->toContain('rejected');

    $resNonPermit = $service->inspect(
        $dummyPermit,
        'Supermarket Grocery Receipt Total Amount PHP 450.00 Thank you for shopping with us.',
        'https://davaocity.gov.ph/verify'
    );
    expect($resNonPermit['status'])->toBe(OrganizerPermit::STATUS_REJECTED);
    $dummyPermit->delete();

    // Corrupt PDF stored on local disk (fails %PDF- signature check) -> rejected
    Storage::disk('local')->put('organizer_permits/' . $organizer->id . '/corrupt.pdf', 'not actually a pdf binary stream');
    $corruptPermit = OrganizerPermit::create([
        'user_id'           => $organizer->id,
        'organization_name' => 'Davao Care Foundation',
        'permit_number'     => 'BP-2026-00421',
        'issuing_authority' => 'Office of the City Mayor - Davao City',
        'permit_issue_date' => $issue->toDateString(),
        'document_path'     => 'organizer_permits/' . $organizer->id . '/corrupt.pdf',
        'document_mime'     => 'application/pdf',
        'status'            => OrganizerPermit::STATUS_PENDING,
    ]);
    $resCorrupt = $service->inspect(
        $corruptPermit,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue),
        'https://davaocity.gov.ph/verify/BP-2026-00421'
    );
    expect($resCorrupt['status'])->toBe(OrganizerPermit::STATUS_REJECTED);
    expect($resCorrupt['ocr_data']['file_signature_ok'])->toBeFalse();
    $corruptPermit->delete();

    // Unreadable document uploaded via POST events.store -> no Event created, permit rejected, notification sent
    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload([
            'ocr_text'   => '',
            'qr_payload' => '',
        ]))
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('error');

    expect(Event::count())->toBe(0);

    $storedPermit = $organizer->fresh()->latestPermit;
    expect($storedPermit->status)->toBe(OrganizerPermit::STATUS_REJECTED);
    expect($storedPermit->rejected_at)->not->toBeNull();
    expect($storedPermit->event_id)->toBeNull();

    $notif = UserNotification::where('user_id', $organizer->id)->where('type', 'permit_rejected')->first();
    expect($notif)->not->toBeNull();
    expect($notif->title)->toBe('Permit Rejected');
    expect($notif->url)->toBe(route('events.create'));

    // Rejected badge and combined form still visible on events.create
    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Rejected')
        ->assertSee('name="permit_document"', false)
        ->assertSee('name="title"', false);
});
