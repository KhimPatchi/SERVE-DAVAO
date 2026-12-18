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

it('1. allows grandfathered organizer (permit_exempt = true) to see event form and store events without a permit', function () {
    EventFacade::fake([UserNotificationCreated::class]);

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => true]);

    expect($organizer->hasPermitExemption())->toBeTrue();
    expect($organizer->canCreateEvents())->toBeTrue();

    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('name="title"', false)
        ->assertDontSee('Step 1: Davao City LGU Permit');

    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect();

    expect(Event::where('organizer_id', $organizer->id)->count())->toBe(1);
});

it('2. renders inline permit panel on events.create and rejects direct POST events.store when ID-verified organizer lacks a valid permit', function () {
    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);

    expect($organizer->isVerifiedOrganizer())->toBeTrue();
    expect($organizer->canCreateEvents())->toBeFalse();

    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Step 1: Davao City LGU Permit')
        ->assertSee(route('events.permit.store'), false)
        ->assertSee('name="permit_document"', false)
        ->assertSee('name="ocr_text"', false)
        ->assertSee('name="qr_payload"', false)
        ->assertSee('id="scan-status"', false)
        ->assertSee('tesseract.js', false)
        ->assertSee('pdf.min.js', false)
        ->assertSee('jsqr', false)
        ->assertDontSee('name="title"', false);

    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('error');

    expect(Event::count())->toBe(0);
});

it('3. redirects ID-unverified user to organizer.verification.create on event creation and permit submission routes', function () {
    $volunteer = User::factory()->create();

    $this->actingAs($volunteer)
        ->get(route('events.create'))
        ->assertRedirect(route('organizer.verification.create'));

    $this->actingAs($volunteer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect(route('organizer.verification.create'));

    $this->actingAs($volunteer)
        ->post(route('events.permit.store'), [])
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
        ->from(route('events.create'))
        ->post(route('events.permit.store'), [])
        ->assertRedirect(route('events.create'))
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
        ->from(route('events.create'))
        ->post(route('events.permit.store'), [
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
        ->from(route('events.create'))
        ->post(route('events.permit.store'), [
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
        ->from(route('events.create'))
        ->post(route('events.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf'),
        ])
        ->assertSessionHasErrors('permit_document');

    // Valid JPG stored on private local disk (never public) and redirects to events.create
    $file = UploadedFile::fake()->image('permit.jpg', 600, 800);
    $this->actingAs($organizer)
        ->post(route('events.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => $file,
            'ocr_text'               => permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', Carbon::parse($issue, $tz), Carbon::parse($expiry, $tz)),
            'qr_payload'             => 'https://permits.davaocity.gov.ph/verify/BP-2026-00421',
        ])
        ->assertRedirect(route('events.create'));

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

it('6. prevents duplicate submissions while pending/under_review and allows inline resubmission on events.create keeping history', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser();
    $tz        = config('app.timezone');
    $issue     = Carbon::today($tz)->subDays(5)->toDateString();
    $expiry    = Carbon::today($tz)->addMonths(6)->toDateString();

    // Active pending submission hides both upload form and event form on events.create and blocks duplicate POST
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
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Pending')
        ->assertSee('BP-2026-0001')
        ->assertDontSee('name="permit_document"', false)
        ->assertDontSee('name="title"', false);

    $this->actingAs($organizer)
        ->post(route('events.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-0002',
            'issuing_authority'      => 'City Mayor',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => UploadedFile::fake()->image('p2.jpg'),
        ])
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('info');

    expect(OrganizerPermit::where('user_id', $organizer->id)->count())->toBe(1);

    // under_review also blocks duplicate submission and hides upload/event forms
    $pending->update(['status' => OrganizerPermit::STATUS_UNDER_REVIEW]);
    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Under Review')
        ->assertDontSee('name="permit_document"', false)
        ->assertDontSee('name="title"', false);

    // resubmission_required shows status, reason, and Submit New Permit form inline on events.create
    $pending->update([
        'status'        => OrganizerPermit::STATUS_RESUBMISSION_REQUIRED,
        'status_reason' => 'QR code was unreadable on your previous upload.',
    ]);

    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Resubmission Required')
        ->assertSee('QR code was unreadable on your previous upload.')
        ->assertSee('Submit New Permit')
        ->assertSee(route('organizer.permit.document', $pending), false)
        ->assertSee('name="permit_document"', false)
        ->assertDontSee('name="title"', false);

    $this->actingAs($organizer)
        ->post(route('events.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => $issue,
            'permit_expiration_date' => $expiry,
            'permit_document'        => UploadedFile::fake()->image('p3.jpg'),
            'ocr_text'               => permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', Carbon::parse($issue, $tz), Carbon::parse($expiry, $tz)),
            'qr_payload'             => 'https://davaocity.gov.ph/verify/BP-2026-00421',
        ])
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('success');

    expect(OrganizerPermit::where('user_id', $organizer->id)->count())->toBe(2);
    expect($pending->fresh()->status)->toBe(OrganizerPermit::STATUS_RESUBMISSION_REQUIRED);
    expect($organizer->fresh()->latestPermit->status)->toBe(OrganizerPermit::STATUS_VERIFIED);

    // Now events.create shows the normal event creation form
    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('name="title"', false)
        ->assertDontSee('Step 1: Davao City LGU Permit');
});

it('7. lazily expires a verified permit past expiration date, renders expired permit panel on events.create, blocks events.store, and keeps existing events editable', function () {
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

    // Visiting events.create lazily expires the permit and shows Expired + Submit New Permit inline
    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Expired')
        ->assertSee('Submit New Permit')
        ->assertDontSee('name="title"', false);

    // Direct POST events.store blocked
    $this->actingAs($organizer)
        ->post(route('events.store'), permitValidEventPayload())
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('error');

    expect($permit->fresh()->status)->toBe(OrganizerPermit::STATUS_EXPIRED);
    expect($permit->fresh()->expired_at)->not->toBeNull();
    expect(Event::where('organizer_id', $organizer->id)->count())->toBe(1);

    // Deduplicated expired notification points to events.create
    $expiredNotif = UserNotification::where('user_id', $organizer->id)->where('type', 'permit_expired')->first();
    expect($expiredNotif)->not->toBeNull();
    expect($expiredNotif->url)->toBe(route('events.create'));
    expect(UserNotification::where('user_id', $organizer->id)->where('type', 'permit_expired')->count())->toBe(1);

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

it('8. transitions events.create to normal event form after permit verification and sends notification linking to events.create', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = permitMakeIdVerifiedUser(['permit_exempt' => false]);
    $volunteer = User::factory()->create();
    $tz        = config('app.timezone');

    $this->actingAs($organizer)
        ->post(route('events.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => Carbon::today($tz)->subDays(5)->toDateString(),
            'permit_expiration_date' => Carbon::today($tz)->addMonths(6)->toDateString(),
            'permit_document'        => UploadedFile::fake()->image('permit.png'),
            'ocr_text'               => permitValidOcrText('Davao Care Foundation', 'BP-2026-00421', 'Office of the City Mayor - Davao City', Carbon::today($tz)->subDays(5), Carbon::today($tz)->addMonths(6)),
            'qr_payload'             => 'https://davaocity.gov.ph/verify/BP-2026-00421',
        ])
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('success');

    $notif = UserNotification::where('user_id', $organizer->id)->where('type', 'permit_verified')->first();
    expect($notif)->not->toBeNull();
    expect($notif->title)->toBe('Permit Verified');
    expect($notif->url)->toBe(route('events.create'));

    expect($organizer->fresh()->canCreateEvents())->toBeTrue();

    // Verified permit organizer sees the normal event form, not the permit panel
    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('name="title"', false)
        ->assertSee(route('events.store'), false)
        ->assertDontSee('Step 1: Davao City LGU Permit');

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

it('10. removes standalone permit links from sidebar and always points Create Event CTAs to events.create', function () {
    $organizerNoPermit = permitMakeIdVerifiedUser(['permit_exempt' => false]);

    // Dashboard sidebar has no LGU Permit link; quick actions point to events.create without Submit LGU Permit
    $this->actingAs($organizerNoPermit)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Event')
        ->assertSee('Organize Events')
        ->assertDontSee('LGU Permit')
        ->assertDontSee('Submit LGU Permit')
        ->assertDontSee('/organizer/permit"');

    // Organized Events page always shows Create Event -> events.create (top bar + empty state)
    $this->actingAs($organizerNoPermit)
        ->get(route('volunteers.organized-events'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Event')
        ->assertDontSee('Submit LGU Permit')
        ->assertDontSee('LGU Permit');

    // Events Index page always shows Create Event -> events.create
    $this->actingAs($organizerNoPermit)
        ->get(route('events.index'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Event')
        ->assertDontSee('Submit LGU Permit');

    // Verification Status page always shows Create Your First Event -> events.create
    $this->actingAs($organizerNoPermit)
        ->get(route('organizer.verification.status'))
        ->assertOk()
        ->assertSee(route('events.create'), false)
        ->assertSee('Create Your First Event')
        ->assertDontSee('Submit LGU Permit');

    // Grandfathered organizer also sees Create Event and gets the event form on events.create
    $grandfathered = permitMakeIdVerifiedUser(['permit_exempt' => true]);

    $this->actingAs($grandfathered)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('name="title"', false)
        ->assertDontSee('Step 1: Davao City LGU Permit');
});

it('11. marks unreadable, non-permit, or corrupt documents as rejected inline on events.create with notification while allowing resubmission', function () {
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

    // Unreadable / non-permit document uploaded via HTTP -> redirects events.create + permit_rejected notification
    $this->actingAs($organizer)
        ->post(route('events.permit.store'), [
            'organization_name'      => 'Davao Care Foundation',
            'permit_number'          => 'BP-2026-00421',
            'issuing_authority'      => 'Office of the City Mayor - Davao City',
            'permit_issue_date'      => $issue->toDateString(),
            'permit_expiration_date' => $expiry->toDateString(),
            'permit_document'        => UploadedFile::fake()->image('blank-unreadable.png', 200, 200),
            'ocr_text'               => '',
            'qr_payload'             => '',
        ])
        ->assertRedirect(route('events.create'))
        ->assertSessionHas('error');

    $storedPermit = $organizer->fresh()->latestPermit;
    expect($storedPermit->status)->toBe(OrganizerPermit::STATUS_REJECTED);
    expect($storedPermit->rejected_at)->not->toBeNull();
    expect($storedPermit->canResubmit())->toBeTrue();

    $notif = UserNotification::where('user_id', $organizer->id)->where('type', 'permit_rejected')->first();
    expect($notif)->not->toBeNull();
    expect($notif->title)->toBe('Permit Rejected');
    expect($notif->url)->toBe(route('events.create'));

    // Organizer sees Rejected status and Submit New Permit form inline on events.create
    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertSee('Rejected')
        ->assertSee('Submit New Permit')
        ->assertSee('name="permit_document"', false)
        ->assertDontSee('name="title"', false);
});
