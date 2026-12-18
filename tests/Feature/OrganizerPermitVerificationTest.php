<?php

use App\Events\UserNotificationCreated;
use App\Models\Event;
use App\Models\OrganizerPermit;
use App\Models\OrganizerVerification;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\PermitVerificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event as EventFacade;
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

function permitValidEventPayload(): array
{
    $date = Carbon::now(config('app.timezone'))->addDays(5);

    return [
        'title'               => 'Davao Riverbank Cleanup',
        'description'         => 'Cleaning up plastics and debris along Davao River.',
        'date'                => $date->format('Y-m-d'),
        'time'                => '09:00',
        'end_time'            => '12:00',
        'location'            => 'Bankerohan, Davao City',
        'required_volunteers' => 15,
    ];
}

function permitValidOcrText(
    string $orgName = 'Davao Care Foundation',
    string $permitNumber = 'BP-2026-00421',
    string $authority = 'Office of the City Mayor - Davao City',
    ?Carbon $issueDate = null,
    ?Carbon $expiryDate = null
): string {
    $tz     = config('app.timezone');
    $issue  = ($issueDate ?? Carbon::today($tz)->subDays(10))->format('Y-m-d');
    $expiry = ($expiryDate ?? Carbon::today($tz)->addDays(180))->format('Y-m-d');

    return "REPUBLIC OF THE PHILIPPINES\n{$authority}\nMAYOR'S PERMIT\nPermit No: {$permitNumber}\nIssued to: {$orgName}\nDate Issued: {$issue}\nValid Until: {$expiry}";
}

it('1. allows grandfathered organizer (permit_exempt = true) to access events.create and store without a permit', function () {
    EventFacade::fake([UserNotificationCreated::class]);

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => true]);

    expect($organizer->hasPermitExemption())->toBeTrue();
    expect($organizer->canCreateEvents())->toBeTrue();

    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk();

    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect();

    expect(Event::where('organizer_id', $organizer->id)->count())->toBe(1);
});

it('2. blocks new ID-verified organizer without valid permit from events.create and direct POST events.store', function () {
    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);

    expect($organizer->isVerifiedOrganizer())->toBeTrue();
    expect($organizer->canCreateEvents())->toBeFalse();

    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertRedirect(route('organizer.permit.create'))
        ->assertSessionHas('error');

    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect(route('organizer.permit.create'))
        ->assertSessionHas('error');

    expect(Event::count())->toBe(0);
});

it('3. redirects ID-unverified user to organizer.verification.create on event creation and permit routes', function () {
    $volunteer = User::factory()->create();

    $this->actingAs($volunteer)
        ->get(route('events.create'))
        ->assertRedirect(route('organizer.verification.create'));

    $this->actingAs($volunteer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect(route('organizer.verification.create'));

    $this->actingAs($volunteer)
        ->get(route('organizer.permit.create'))
        ->assertRedirect(route('organizer.verification.create'));

    $this->actingAs($volunteer)
        ->post(route('organizer.permit.store'), [])
        ->assertRedirect(route('organizer.verification.create'));

    $this->actingAs($volunteer)
        ->get(route('organizer.permit.status'))
        ->assertRedirect(route('organizer.verification.create'));
});

it('4. validates permit upload fields, rejects invalid/disguised/oversized files, and stores valid document on private local disk', function () {
    Storage::fake('local');
    Storage::fake('public');

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $tz        = config('app.timezone');
    $issue     = Carbon::today($tz)->subDays(5)->toDateString();
    $expiry    = Carbon::today($tz)->addMonths(6)->toDateString();

    // Missing required fields
    $this->actingAs($organizer)
        ->from(route('organizer.permit.create'))
        ->post(route('organizer.permit.store'), [])
        ->assertSessionHasErrors([
            'organization_name',
            'permit_number',
            'issuing_authority',
            'permit_issue_date',
            'permit_expiration_date',
            'permit_document',
        ]);

    // Wrong mime (.txt) & bad permit_number characters
    $this->actingAs($organizer)
        ->from(route('organizer.permit.create'))
        ->post(route('organizer.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'INVALID PERMIT $$$',
            'issuing_authority'      => 'Office of the City Mayor',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => UploadedFile::fake()->create('permit.txt', 10, 'text/plain'),
        ])
        ->assertSessionHasErrors(['permit_number', 'permit_document']);

    // Disguised SVG uploaded as .png
    $disguisedSvg = UploadedFile::fake()->createWithContent(
        'permit.png',
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
    );

    $this->actingAs($organizer)
        ->from(route('organizer.permit.create'))
        ->post(route('organizer.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => $disguisedSvg,
        ])
        ->assertSessionHasErrors('permit_document');

    // Oversized (>10MB)
    $this->actingAs($organizer)
        ->from(route('organizer.permit.create'))
        ->post(route('organizer.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf'),
        ])
        ->assertSessionHasErrors('permit_document');

    // Valid JPG stored on private local disk (never public)
    $file = UploadedFile::fake()->image('permit.jpg', 600, 800);
    $this->actingAs($organizer)
        ->post(route('organizer.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => $file,
            'ocr_text'               => permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', Carbon::parse($issue, $tz), Carbon::parse($expiry, $tz)),
            'qr_payload'             => 'https://permits.davaocity.gov.ph/verify/BP-2026-00421',
        ])
        ->assertRedirect(route('organizer.permit.status'));

    $permit = OrganizerPermit::first();
    expect($permit)->not->toBeNull();
    Storage::disk('local')->assertExists($permit->document_path);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

it('5. evaluates all automatic permit verification checks accurately', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser(['organization_name' => 'Davao Care Foundation']);
    $service   = app(PermitVerificationService::class);
    $tz        = config('app.timezone');
    $issue     = Carbon::today($tz)->subDays(10);
    $expiry    = Carbon::today($tz)->addDays(120);

    $makePermit = function (array $overrides = []) use ($organizer, $issue, $expiry): OrganizerPermit {
        return OrganizerPermit::create(array_merge([
            'user_id'                => $organizer->id,
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => $issue->toDateString(),
            'permit_expiration_date' => $expiry->toDateString(),
            'document_path'          => 'organizer_permits/' . $organizer->id . '/sample.jpg',
            'document_mime'          => 'image/jpeg',
            'status'                 => OrganizerPermit::STATUS_PENDING,
        ], $overrides));
    };

    // 5a. All checks pass -> verified
    $pValid = $makePermit();
    $resValid = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue, $expiry),
        'https://davaocity.gov.ph/permits/verify?no=BP-2026-00421'
    );
    expect($resValid['status'])->toBe(OrganizerPermit::STATUS_VERIFIED);
    foreach ($resValid['checks'] as $check) {
        expect($check['passed'])->toBeTrue();
    }

    // 5b. OCR-only pass (QR missing) -> resubmission_required (never verified)
    $resNoQr = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue, $expiry),
        ''
    );
    expect($resNoQr['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resNoQr['checks']['qr_present_and_official']['passed'])->toBeFalse();

    // 5c. Unallowed QR host (spoofed lookalike) -> resubmission_required
    $resBadQrHost = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue, $expiry),
        'https://evil-davaocity.gov.ph/verify'
    );
    expect($resBadQrHost['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resBadQrHost['checks']['qr_present_and_official']['passed'])->toBeFalse();

    // 5d. Fixable partial OCR missing authority or dates -> resubmission_required; fabricated dates also fail date_valid
    $resMissingAuthorityAndDates = $service->inspect(
        $pValid,
        "MAYOR'S PERMIT\nPermit No: BP-2026-00421\nIssued to: Davao Care Foundation\n",
        'https://davaocity.gov.ph/verify'
    );
    expect($resMissingAuthorityAndDates['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resMissingAuthorityAndDates['checks']['required_fields_present']['passed'])->toBeFalse();
    expect($resMissingAuthorityAndDates['checks']['required_fields_present']['signals']['has_issuing_authority'])->toBeFalse();
    expect($resMissingAuthorityAndDates['checks']['required_fields_present']['signals']['has_issue_date'])->toBeFalse();
    expect($resMissingAuthorityAndDates['checks']['required_fields_present']['signals']['has_expiration_date'])->toBeFalse();
    expect($resMissingAuthorityAndDates['checks']['date_valid']['passed'])->toBeFalse();

    // 5d-2. Missing only issuing authority (dates present) -> required_fields_present must still fail
    $resMissingAuthorityOnly = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Some Unrelated Office', $issue, $expiry),
        'https://davaocity.gov.ph/verify'
    );
    expect($resMissingAuthorityOnly['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resMissingAuthorityOnly['checks']['required_fields_present']['passed'])->toBeFalse();

    // 5e. Organization name mismatch -> resubmission_required
    $pOrgMismatch = $makePermit(['organization_name' => 'Different Org Name']);
    $resOrgMismatch = $service->inspect(
        $pOrgMismatch,
        permitValidOcrText('Different Org Name', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue, $expiry),
        'https://davaocity.gov.ph/verify'
    );
    expect($resOrgMismatch['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resOrgMismatch['checks']['organization_name_matches']['passed'])->toBeFalse();

    // 5f. Permit number unreadable in OCR -> resubmission_required
    $resPermitUnreadable = $service->inspect(
        $pValid,
        permitValidOcrText('Davao Care Foundation', 'OTHER-99999', 'Office of the City Mayor - Davao City', $issue, $expiry),
        'https://davaocity.gov.ph/verify'
    );
    expect($resPermitUnreadable['status'])->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($resPermitUnreadable['checks']['permit_number_readable']['passed'])->toBeFalse();

    // 5g. Past expiration dates -> expired
    $pastIssue  = Carbon::today($tz)->subMonths(14);
    $pastExpiry = Carbon::today($tz)->subDays(2);
    $pExpired   = $makePermit([
        'permit_issue_date'      => $pastIssue->toDateString(),
        'permit_expiration_date' => $pastExpiry->toDateString(),
    ]);
    $resExpired = $service->inspect(
        $pExpired,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $pastIssue, $pastExpiry),
        'https://permits.davaocity.gov.ph/verify/BP-2026-00421'
    );
    expect($resExpired['status'])->toBe(OrganizerPermit::STATUS_EXPIRED);
    expect($resExpired['checks']['date_valid']['passed'])->toBeFalse();
    expect($resExpired['checks']['date_valid']['is_past_expiration'])->toBeTrue();
});

it('6. prevents duplicate submissions while pending/under_review and allows resubmission after rejection/resubmission_required/expired keeping history', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser();
    $tz        = config('app.timezone');
    $issue     = Carbon::today($tz)->subDays(5)->toDateString();
    $expiry    = Carbon::today($tz)->addMonths(6)->toDateString();

    // Active pending submission blocks create & store
    $pending = OrganizerPermit::create([
        'user_id'                => $organizer->id,
        'organization_name'      => 'Davao Care Foundation',
        'permit_number'          => 'BP-2026-0001',
        'issuing_authority'      => 'City Mayor',
        'permit_issue_date'      => $issue,
        'permit_expiration_date' => $expiry,
        'document_path'          => 'organizer_permits/' . $organizer->id . '/p1.jpg',
        'document_mime'          => 'image/jpeg',
        'status'                 => OrganizerPermit::STATUS_PENDING,
    ]);

    $this->actingAs($organizer)
        ->get(route('organizer.permit.create'))
        ->assertRedirect(route('organizer.permit.status'));

    $this->actingAs($organizer)
        ->post(route('organizer.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-0002',
            'issuing_authority'      => 'City Mayor',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => UploadedFile::fake()->image('p2.jpg'),
        ])
        ->assertRedirect(route('organizer.permit.status'));

    expect(OrganizerPermit::where('user_id', $organizer->id)->count())->toBe(1);

    // under_review also blocks duplicate submission
    $pending->update(['status' => OrganizerPermit::STATUS_UNDER_REVIEW]);
    $this->actingAs($organizer)
        ->get(route('organizer.permit.create'))
        ->assertRedirect(route('organizer.permit.status'));

    // resubmission_required allows new submission and keeps history
    $pending->update(['status' => OrganizerPermit::STATUS_RESUBMISSION_REQUIRED]);

    $this->actingAs($organizer)
        ->get(route('organizer.permit.create'))
        ->assertOk();

    $this->actingAs($organizer)
        ->post(route('organizer.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => UploadedFile::fake()->image('p3.jpg'),
            'ocr_text'               => permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', Carbon::parse($issue, $tz), Carbon::parse($expiry, $tz)),
            'qr_payload'             => 'https://davaocity.gov.ph/verify/BP-2026-00421',
        ])
        ->assertRedirect(route('organizer.permit.status'));

    expect(OrganizerPermit::where('user_id', $organizer->id)->count())->toBe(2);
    expect($pending->fresh()->status)->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($organizer->fresh()->latestPermit->status)->toBe(OrganizerPermit::STATUS_VERIFIED);
});

it('7. lazily expires a verified permit past expiration date, blocks new event creation, and keeps existing events editable', function () {
    EventFacade::fake([UserNotificationCreated::class]);

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $tz        = config('app.timezone');

    $permit = OrganizerPermit::create([
        'user_id'                => $organizer->id,
        'organization_name'      => 'Davao Care Foundation',
        'permit_number'          => 'BP-2025-999',
        'issuing_authority'      => 'Office of the City Mayor - Davao City',
        'permit_issue_date'      => Carbon::today($tz)->subMonths(12)->toDateString(),
        'permit_expiration_date' => Carbon::today($tz)->subDay()->toDateString(),
        'document_path'          => 'organizer_permits/' . $organizer->id . '/old.jpg',
        'document_mime'          => 'image/jpeg',
        'status'                 => OrganizerPermit::STATUS_VERIFIED,
        'verified_at'            => now()->subMonths(6),
    ]);

    $existingEvent = Event::create([
        'title'               => 'Existing Cleanup Event',
        'description'         => 'Created before permit expired.',
        'date'                => Carbon::now($tz)->addDays(4)->setTime(9, 0),
        'end_time'            => Carbon::now($tz)->addDays(4)->setTime(12, 0),
        'location'            => 'Times Beach',
        'required_volunteers' => 10,
        'current_volunteers'  => 0,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ]);

    expect($organizer->canCreateEvents())->toBeFalse();

    // New event creation blocked; triggers lazy expiry + expired notification
    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertRedirect(route('organizer.permit.create'));

    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect(route('organizer.permit.create'));

    expect($permit->fresh()->status)->toBe(OrganizerPermit::STATUS_EXPIRED);
    expect($permit->fresh()->expired_at)->not->toBeNull();
    expect(Event::where('organizer_id', $organizer->id)->count())->toBe(1);

    // Deduplicated expired notification sent once
    expect(UserNotification::where('user_id', $organizer->id)->where('type', 'permit_expired')->count())->toBe(1);

    // Status view shows Expired and Submit New Permit
    $this->actingAs($organizer)
        ->get(route('organizer.permit.status'))
        ->assertOk()
        ->assertSee('Expired')
        ->assertSee('Submit New Permit');

    // Editing existing event still allowed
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
            'reason'              => 'Clarified title while renewing permit',
        ])
        ->assertRedirect(route('events.show', $existingEvent));

    expect($existingEvent->fresh()->title)->toBe('Updated Existing Cleanup Event');
});

it('8. allows organizer with verified valid permit to create and store events and sends verified notification', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $volunteer = User::factory()->create();
    $tz        = config('app.timezone');

    $this->actingAs($organizer)
        ->post(route('organizer.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => Carbon::today($tz)->subDays(5)->toDateString(),
            'permit_expiration_date' => Carbon::today($tz)->addMonths(6)->toDateString(),
            'permit_document'        => UploadedFile::fake()->image('permit.png'),
            'ocr_text'               => permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', Carbon::today($tz)->subDays(5), Carbon::today($tz)->addMonths(6)),
            'qr_payload'             => 'https://davaocity.gov.ph/verify/BP-2026-00421',
        ])
        ->assertRedirect(route('organizer.permit.status'))
        ->assertSessionHas('success');

    $notif = UserNotification::where('user_id', $organizer->id)->where('type', 'permit_verified')->first();
    expect($notif)->not->toBeNull();
    expect($notif->title)->toBe('Permit Verified');
    expect($notif->url)->toBe(route('organizer.permit.status'));

    expect($organizer->fresh()->canCreateEvents())->toBeTrue();

    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk();

    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect();

    expect(Event::where('organizer_id', $organizer->id)->count())->toBe(1);
    expect(UserNotification::where('user_id', $volunteer->id)->where('type', 'new_event')->count())->toBe(1);
});

it('9. restricts permit document downloads to the owning organizer', function () {
    Storage::fake('local');

    $owner     = permitMakeIdVerifiedUser();
    $otherUser = permitMakeIdVerifiedUser();
    $tz        = config('app.timezone');

    $file = UploadedFile::fake()->image('permit-owner.jpg');
    $path = Storage::disk('local')->putFileAs('organizer_permits/' . $owner->id, $file, 'owner-doc.jpg');

    $permit = OrganizerPermit::create([
        'user_id'                => $owner->id,
        'organization_name'      => 'Davao Care Foundation',
        'permit_number'          => 'BP-2026-777',
        'issuing_authority'      => 'City Mayor',
        'permit_issue_date'      => Carbon::today($tz)->subDays(2)->toDateString(),
        'permit_expiration_date' => Carbon::today($tz)->addMonths(3)->toDateString(),
        'document_path'          => $path,
        'document_mime'          => 'image/jpeg',
        'status'                 => OrganizerPermit::STATUS_VERIFIED,
    ]);

    $this->actingAs($owner)
        ->get(route('organizer.permit.document', $permit))
        ->assertOk();

    $this->actingAs($otherUser)
        ->get(route('organizer.permit.document', $permit))
        ->assertForbidden();
});

it('10. renders permit form inputs and scanner hooks and switches create buttons based on canCreateEvents', function () {
    $organizerNoPermit = permitMakeIdVerifiedUser(['permit_exempt' => false]);

    $this->actingAs($organizerNoPermit)
        ->get(route('organizer.permit.create'))
        ->assertOk()
        ->assertSee('name="organization_name"', false)
        ->assertSee('name="permit_number"', false)
        ->assertSee('name="issuing_authority"', false)
        ->assertSee('name="permit_issue_date"', false)
        ->assertSee('name="permit_expiration_date"', false)
        ->assertSee('name="permit_document"', false)
        ->assertSee('name="ocr_text"', false)
        ->assertSee('name="qr_payload"', false)
        ->assertSee('id="scan-status"', false)
        ->assertSee('tesseract.js', false)
        ->assertSee('pdf.min.js', false)
        ->assertSee('jsqr', false);

    // Without valid permit: shows Submit LGU Permit instead of Create Event
    $this->actingAs($organizerNoPermit)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Submit LGU Permit')
        ->assertDontSee(route('events.create'), false);

    $this->actingAs($organizerNoPermit)
        ->get(route('events.index'))
        ->assertOk()
        ->assertSee('Submit LGU Permit')
        ->assertDontSee(route('events.create'), false);

    $this->actingAs($organizerNoPermit)
        ->get(route('volunteers.organized-events'))
        ->assertOk()
        ->assertSee('Submit LGU Permit')
        ->assertDontSee(route('events.create'), false);

    $this->actingAs($organizerNoPermit)
        ->get(route('organizer.verification.status'))
        ->assertOk()
        ->assertSee('Submit LGU Permit')
        ->assertDontSee(route('events.create'), false);

    // With permit exemption (or valid permit): shows Create Event
    $grandfathered = permitMakeIdVerifiedUser(['permit_exempt' => true]);

    $this->actingAs($grandfathered)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Event');

    $this->actingAs($grandfathered)
        ->get(route('volunteers.organized-events'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Event');
});

it('11. marks unreadable, non-permit, or corrupt documents as rejected with notification while allowing resubmission', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $service   = app(PermitVerificationService::class);
    $tz        = config('app.timezone');
    $issue     = Carbon::today($tz)->subDays(5);
    $expiry    = Carbon::today($tz)->addMonths(6);

    $dummyPermit = OrganizerPermit::create([
        'user_id'                => $organizer->id,
        'organization_name'      => 'Davao Care Foundation',
        'permit_number'          => 'BP-2026-00421',
        'issuing_authority'      => 'Office of the City Mayor - Davao City',
        'permit_issue_date'      => $issue->toDateString(),
        'permit_expiration_date' => $expiry->toDateString(),
        'document_path'          => 'organizer_permits/' . $organizer->id . '/missing.jpg',
        'document_mime'          => 'image/jpeg',
        'status'                 => OrganizerPermit::STATUS_PENDING,
    ]);

    // Unreadable / empty OCR -> rejected
    $resUnreadable = $service->inspect($dummyPermit, 'blurry text', 'https://davaocity.gov.ph/verify');
    expect($resUnreadable['status'])->toBe(OrganizerPermit::STATUS_REJECTED);
    expect($resUnreadable['reason'])->toContain('rejected');

    // Non-permit text -> rejected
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
        'user_id'                => $organizer->id,
        'organization_name'      => 'Davao Care Foundation',
        'permit_number'          => 'BP-2026-00421',
        'issuing_authority'      => 'Office of the City Mayor - Davao City',
        'permit_issue_date'      => $issue->toDateString(),
        'permit_expiration_date' => $expiry->toDateString(),
        'document_path'          => 'organizer_permits/' . $organizer->id . '/corrupt.pdf',
        'document_mime'          => 'application/pdf',
        'status'                 => OrganizerPermit::STATUS_PENDING,
    ]);
    $resCorrupt = $service->inspect(
        $corruptPermit,
        permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', $issue, $expiry),
        'https://davaocity.gov.ph/verify/BP-2026-00421'
    );
    expect($resCorrupt['status'])->toBe(OrganizerPermit::STATUS_REJECTED);
    expect($resCorrupt['ocr_data']['file_signature_ok'])->toBeFalse();
    $corruptPermit->delete();

    // Unreadable / non-permit document uploaded via HTTP (valid PNG image, no readable OCR text) -> rejected + permit_rejected notification
    $this->actingAs($organizer)
        ->post(route('organizer.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => $issue->toDateString(),
            'permit_expiration_date' => $expiry->toDateString(),
            'permit_document'        => UploadedFile::fake()->image('blank-unreadable.png', 200, 200),
            'ocr_text'               => '',
            'qr_payload'             => '',
        ])
        ->assertRedirect(route('organizer.permit.status'))
        ->assertSessionHas('error');

    $storedPermit = $organizer->fresh()->latestPermit;
    expect($storedPermit->status)->toBe(OrganizerPermit::STATUS_REJECTED);
    expect($storedPermit->rejected_at)->not->toBeNull();
    expect($storedPermit->canResubmit())->toBeTrue();

    $notif = UserNotification::where('user_id', $organizer->id)->where('type', 'permit_rejected')->first();
    expect($notif)->not->toBeNull();
    expect($notif->title)->toBe('Permit Rejected');

    // Organizer can still resubmit after rejection
    $this->actingAs($organizer)
        ->get(route('organizer.permit.create'))
        ->assertOk();
});
