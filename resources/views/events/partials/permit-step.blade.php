@php
    $isActiveSubmission = isset($latestPermit) && $latestPermit->isActiveSubmission();
    $isResubmission     = isset($latestPermit) && $latestPermit->canResubmit();
    $effectiveStatus    = isset($latestPermit) ? $latestPermit->effectiveStatus() : null;
    $checks             = isset($latestPermit) ? ($latestPermit->ocr_data['checks'] ?? []) : [];
@endphp

<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    <!-- Left Column: Step 1 LGU Permit Panel -->
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-[2.5rem] shadow-sm border border-gray-100 p-8 md:p-10 relative overflow-hidden">
            <div class="absolute top-0 left-0 w-full h-1.5 bg-gradient-to-r from-blue-500 to-indigo-600"></div>

            <div class="flex items-start gap-4 mb-6">
                <div class="w-12 h-12 rounded-2xl bg-blue-50 flex items-center justify-center text-blue-600 text-2xl flex-shrink-0">
                    <i class="bi bi-file-earmark-check"></i>
                </div>
                <div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-100 text-blue-800 mb-1.5">
                        Step 1: Davao City LGU Permit
                    </span>
                    <h2 class="text-2xl font-bold text-gray-900">Davao City LGU Permit Verification</h2>
                    <p class="text-sm text-gray-600 mt-1 leading-relaxed">
                        A valid Davao City LGU permit is required before publishing an event. Once verified, this page will immediately unlock the event creation form.
                    </p>
                </div>
            </div>

            @if($latestPermit)
                @php
                    $badgeConfig = match ($effectiveStatus) {
                        'verified'              => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'Verified'],
                        'pending'               => ['bg-slate-100 text-slate-800 border-slate-200', 'Pending'],
                        'under_review'          => ['bg-blue-100 text-blue-800 border-blue-200', 'Under Review'],
                        'resubmission_required' => ['bg-amber-100 text-amber-800 border-amber-200', 'Resubmission Required'],
                        'expired'               => ['bg-orange-100 text-orange-800 border-orange-200', 'Expired'],
                        'rejected'              => ['bg-red-100 text-red-800 border-red-200', 'Rejected'],
                        default                 => ['bg-gray-100 text-gray-800 border-gray-200', ucfirst((string) $effectiveStatus)],
                    };
                    [$badgeClass, $badgeLabel] = $badgeConfig;
                @endphp

                <div class="mb-6 p-5 rounded-2xl border {{ $isActiveSubmission ? 'bg-blue-50/70 border-blue-200' : 'bg-amber-50/70 border-amber-200' }} space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="space-y-1">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border {{ $badgeClass }}">
                                {{ $badgeLabel }}
                            </span>
                            <p class="text-sm font-bold text-gray-900">
                                Permit #{{ $latestPermit->permit_number }} · {{ $latestPermit->organization_name }}
                            </p>
                            <p class="text-xs text-gray-600">
                                Issued {{ $latestPermit->permit_issue_date?->format('M d, Y') ?? 'N/A' }} · Expires {{ $latestPermit->permit_expiration_date?->format('M d, Y') ?? 'N/A' }}
                            </p>
                        </div>

                        <a href="{{ route('organizer.permit.document', $latestPermit) }}"
                           target="_blank"
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 text-xs font-semibold transition-colors self-start">
                            <i class="bi bi-file-earmark-arrow-down"></i>
                            <span>View Uploaded Document</span>
                        </a>
                    </div>

                    @if($latestPermit->status_reason)
                        <div class="p-3.5 rounded-xl bg-white/80 border border-gray-200 text-sm text-gray-800">
                            <span class="font-bold block text-xs uppercase tracking-wider text-gray-500 mb-1">Verification Remarks</span>
                            <p>{{ $latestPermit->status_reason }}</p>
                        </div>
                    @elseif($isActiveSubmission)
                        <p class="text-sm text-blue-900 font-medium">
                            Your Davao City LGU permit submission is currently {{ $effectiveStatus === 'pending' ? 'pending' : 'under review' }}. Please wait for verification to complete before submitting another permit or creating an event.
                        </p>
                    @endif

                    @if(!empty($checks))
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            @foreach($checks as $key => $check)
                                @php $passed = (bool) ($check['passed'] ?? false); @endphp
                                <div class="p-3 rounded-xl border bg-white {{ $passed ? 'border-emerald-200' : 'border-red-200' }}">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold text-gray-900">{{ ucwords(str_replace('_', ' ', $key)) }}</span>
                                        <span class="text-xs font-bold {{ $passed ? 'text-emerald-700' : 'text-red-700' }}">
                                            {{ $passed ? 'Passed' : 'Failed' }}
                                        </span>
                                    </div>
                                    @if(!empty($check['reason']))
                                        <p class="text-[11px] text-gray-600 mt-1">{{ $check['reason'] }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            @if(!$isActiveSubmission)
                <form action="{{ route('events.permit.store') }}" method="POST" enctype="multipart/form-data" id="permit-form" class="space-y-6">
                    @csrf

                    <input type="hidden" name="ocr_text" id="ocr_text" value="{{ old('ocr_text') }}">
                    <input type="hidden" name="qr_payload" id="qr_payload" value="{{ old('qr_payload') }}">

                    <div>
                        <label for="permit_document" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2.5 pl-1">
                            LGU Permit Document (PDF, JPG, or PNG, max 10MB) <span class="text-red-500">*</span>
                        </label>
                        <div class="border-2 border-dashed border-gray-300 rounded-2xl p-6 text-center hover:border-blue-400 transition-colors bg-gray-50/50">
                            <input
                                type="file"
                                name="permit_document"
                                id="permit_document"
                                accept=".pdf,.jpg,.jpeg,.png"
                                required
                                class="block w-full text-sm text-gray-600 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer"
                            >
                            <p class="text-xs text-gray-500 mt-2">
                                Stored securely on private storage. Only you can access your uploaded permit document.
                            </p>
                        </div>
                        @error('permit_document')
                            <p class="mt-2 text-sm text-red-600 font-medium">{{ $message }}</p>
                        @enderror

                        <div id="scan-status" class="hidden mt-3 px-4 py-3 rounded-xl text-sm font-medium border"></div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="md:col-span-2">
                            <label for="organization_name" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2.5 pl-1">
                                Organization Name <span class="text-red-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="organization_name"
                                name="organization_name"
                                required
                                maxlength="255"
                                value="{{ old('organization_name', $defaultOrganizationName) }}"
                                class="w-full h-14 px-5 text-base font-medium border-gray-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 transition-all"
                                placeholder="Must match your verified organizer organization name"
                            >
                            @error('organization_name')
                                <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="permit_number" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2.5 pl-1">
                                Permit Number <span class="text-red-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="permit_number"
                                name="permit_number"
                                required
                                maxlength="100"
                                value="{{ old('permit_number') }}"
                                class="w-full h-14 px-5 text-base font-medium border-gray-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 transition-all"
                                placeholder="e.g., BP-2026-00123"
                            >
                            @error('permit_number')
                                <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="issuing_authority" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2.5 pl-1">
                                Issuing Authority <span class="text-red-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="issuing_authority"
                                name="issuing_authority"
                                required
                                maxlength="255"
                                value="{{ old('issuing_authority') }}"
                                class="w-full h-14 px-5 text-base font-medium border-gray-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 transition-all"
                                placeholder="e.g., Office of the City Mayor - Davao City"
                            >
                            @error('issuing_authority')
                                <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="permit_issue_date" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2.5 pl-1">
                                Permit Issue Date <span class="text-red-500">*</span>
                            </label>
                            <input
                                type="date"
                                id="permit_issue_date"
                                name="permit_issue_date"
                                required
                                value="{{ old('permit_issue_date') }}"
                                class="w-full h-14 px-5 text-base font-medium border-gray-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 transition-all text-gray-600"
                            >
                            @error('permit_issue_date')
                                <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="permit_expiration_date" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2.5 pl-1">
                                Permit Expiration Date <span class="text-red-500">*</span>
                            </label>
                            <input
                                type="date"
                                id="permit_expiration_date"
                                name="permit_expiration_date"
                                required
                                value="{{ old('permit_expiration_date') }}"
                                class="w-full h-14 px-5 text-base font-medium border-gray-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 transition-all text-gray-600"
                            >
                            @error('permit_expiration_date')
                                <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="pt-4 border-t border-gray-100 flex flex-col-reverse sm:flex-row justify-end gap-3">
                        <a href="{{ route('volunteers.organized-events') }}"
                           class="px-6 h-12 flex items-center justify-center rounded-xl border border-gray-200 text-gray-600 font-semibold hover:bg-gray-50 transition-colors">
                            Back to My Events
                        </a>
                        <button type="submit"
                                class="px-8 h-12 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold shadow-sm hover:shadow-md transition-all">
                            {{ $isResubmission ? 'Submit New Permit' : 'Submit Permit for Verification' }}
                        </button>
                    </div>
                </form>
            @endif
        </div>

        @if(isset($permits) && $permits->count() > 1)
            <div class="bg-white rounded-[2rem] shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100">
                    <h3 class="text-base font-bold text-gray-900">Permit Submission History</h3>
                </div>
                <div class="divide-y divide-gray-100">
                    @foreach($permits as $item)
                        @php $itemStatus = $item->effectiveStatus(); @endphp
                        <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div>
                                <p class="font-semibold text-sm text-gray-900">{{ $item->permit_number }} — {{ $item->organization_name }}</p>
                                <p class="text-xs text-gray-500">
                                    Submitted {{ $item->created_at?->format('M d, Y g:i A') }} · Expires {{ $item->permit_expiration_date?->format('M d, Y') }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-700">
                                    {{ str_replace('_', ' ', ucfirst($itemStatus)) }}
                                </span>
                                <a href="{{ route('organizer.permit.document', $item) }}" target="_blank" class="text-xs font-semibold text-blue-600 hover:underline">
                                    View Document
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <!-- Right Column: Permit Checklist -->
    <div class="lg:col-span-1">
        <div class="bg-blue-50/60 rounded-[2.5rem] p-8 border border-blue-100">
            <div class="w-12 h-12 rounded-2xl bg-blue-100 flex items-center justify-center text-blue-600 text-xl mb-6">
                <i class="bi bi-shield-check"></i>
            </div>
            <h3 class="text-lg font-bold text-gray-900 mb-3">Automatic Permit Checks</h3>
            <ul class="space-y-4">
                <li class="flex gap-3 items-start">
                    <i class="bi bi-check-lg text-blue-600 font-bold mt-1"></i>
                    <span class="text-sm text-gray-600 font-medium">Organization name matches your verified organizer profile.</span>
                </li>
                <li class="flex gap-3 items-start">
                    <i class="bi bi-check-lg text-blue-600 font-bold mt-1"></i>
                    <span class="text-sm text-gray-600 font-medium">Permit number, issuing authority, and validity dates are readable on the uploaded document.</span>
                </li>
                <li class="flex gap-3 items-start">
                    <i class="bi bi-check-lg text-blue-600 font-bold mt-1"></i>
                    <span class="text-sm text-gray-600 font-medium">Official Davao City verification QR code is present and unexpired.</span>
                </li>
            </ul>
        </div>
    </div>
</div>

@if(!$isActiveSubmission)
@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
<script>
(function () {
    const fileInput = document.getElementById('permit_document');
    const ocrInput = document.getElementById('ocr_text');
    const qrInput = document.getElementById('qr_payload');
    const statusBox = document.getElementById('scan-status');

    if (!fileInput || !ocrInput || !qrInput || !statusBox) {
        return;
    }

    if (window.pdfjsLib && window.pdfjsLib.GlobalWorkerOptions) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc =
            'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }

    function setScanStatus(message, tone) {
        statusBox.classList.remove(
            'hidden',
            'bg-blue-50', 'border-blue-200', 'text-blue-800',
            'bg-emerald-50', 'border-emerald-200', 'text-emerald-800',
            'bg-amber-50', 'border-amber-200', 'text-amber-800'
        );

        if (tone === 'success') {
            statusBox.classList.add('bg-emerald-50', 'border-emerald-200', 'text-emerald-800');
        } else if (tone === 'warn') {
            statusBox.classList.add('bg-amber-50', 'border-amber-200', 'text-amber-800');
        } else {
            statusBox.classList.add('bg-blue-50', 'border-blue-200', 'text-blue-800');
        }

        statusBox.textContent = message;
    }

    function fillIfEmpty(id, value) {
        if (!value) return;
        const el = document.getElementById(id);
        if (el && el.value.trim() === '') {
            el.value = value;
        }
    }

    function toIsoDate(raw) {
        const parsed = new Date(raw);
        if (Number.isNaN(parsed.getTime())) return null;
        const y = parsed.getFullYear();
        const m = String(parsed.getMonth() + 1).padStart(2, '0');
        const d = String(parsed.getDate()).padStart(2, '0');
        if (y < 1990 || y > 2100) return null;
        return `${y}-${m}-${d}`;
    }

    function autoFillFromText(text) {
        if (!text) return;

        const permitMatch = text.match(/(?:permit\s*(?:no\.?|number|#)?[:\s]*)([A-Za-z0-9\-\/]{4,40})/i);
        if (permitMatch && permitMatch[1]) {
            fillIfEmpty('permit_number', permitMatch[1].trim());
        }

        if (/office\s+of\s+the\s+city\s+mayor/i.test(text)) {
            fillIfEmpty('issuing_authority', 'Office of the City Mayor - Davao City');
        } else if (/business\s+bureau/i.test(text)) {
            fillIfEmpty('issuing_authority', 'Business Bureau - Davao City');
        } else if (/city\s+government\s+of\s+davao/i.test(text)) {
            fillIfEmpty('issuing_authority', 'City Government of Davao');
        }

        const dateRegex = /\b(\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}\/\d{4}|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)[a-z]*\s+\d{1,2},?\s+\d{4})\b/gi;
        const rawDates = text.match(dateRegex) || [];
        const isoDates = rawDates.map(toIsoDate).filter(Boolean).sort();
        if (isoDates.length >= 1) {
            fillIfEmpty('permit_issue_date', isoDates[0]);
        }
        if (isoDates.length >= 2) {
            fillIfEmpty('permit_expiration_date', isoDates[isoDates.length - 1]);
        }
    }

    function decodeQrFromCanvas(canvas) {
        if (typeof window.jsQR !== 'function') return '';
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        if (!ctx || !canvas.width || !canvas.height) return '';

        const regions = [
            [0, 0, canvas.width, canvas.height],
            [Math.floor(canvas.width * 0.5), 0, Math.ceil(canvas.width * 0.5), Math.ceil(canvas.height * 0.5)],
            [Math.floor(canvas.width * 0.5), Math.floor(canvas.height * 0.5), Math.ceil(canvas.width * 0.5), Math.ceil(canvas.height * 0.5)],
            [0, Math.floor(canvas.height * 0.5), Math.ceil(canvas.width * 0.5), Math.ceil(canvas.height * 0.5)],
            [0, 0, Math.ceil(canvas.width * 0.5), Math.ceil(canvas.height * 0.5)],
        ];

        for (const [x, y, w, h] of regions) {
            if (w <= 0 || h <= 0) continue;
            const imageData = ctx.getImageData(x, y, w, h);
            const result = window.jsQR(imageData.data, w, h, { inversionAttempts: 'attemptBoth' });
            if (result && result.data) {
                return result.data.trim();
            }
        }

        return '';
    }

    async function renderFileToCanvas(file) {
        const canvas = document.createElement('canvas');

        if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
            if (!window.pdfjsLib) {
                throw new Error('PDF reader unavailable');
            }
            const buffer = await file.arrayBuffer();
            const pdf = await window.pdfjsLib.getDocument({ data: buffer }).promise;
            const page = await pdf.getPage(1);
            const viewport = page.getViewport({ scale: 2.0 });
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            await page.render({ canvasContext: ctx, viewport }).promise;
            return canvas;
        }

        const dataUrl = await new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result);
            reader.onerror = () => reject(new Error('Could not read image file'));
            reader.readAsDataURL(file);
        });

        const img = await new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => reject(new Error('Could not decode image'));
            image.src = dataUrl;
        });

        canvas.width = img.naturalWidth || img.width;
        canvas.height = img.naturalHeight || img.height;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(img, 0, 0);
        return canvas;
    }

    fileInput.addEventListener('change', async function () {
        const file = fileInput.files && fileInput.files[0];
        ocrInput.value = '';
        qrInput.value = '';

        if (!file) {
            statusBox.classList.add('hidden');
            return;
        }

        setScanStatus('Scanning document…', 'info');

        try {
            const canvas = await renderFileToCanvas(file);
            const qrValue = decodeQrFromCanvas(canvas);
            if (qrValue) {
                qrInput.value = qrValue;
            }

            let extractedText = '';
            if (window.Tesseract && typeof window.Tesseract.recognize === 'function') {
                const ocrResult = await window.Tesseract.recognize(canvas, 'eng');
                extractedText = (ocrResult && ocrResult.data && ocrResult.data.text) ? ocrResult.data.text.trim() : '';
            }

            if (extractedText) {
                ocrInput.value = extractedText;
                autoFillFromText(extractedText);
            }

            if (extractedText && qrValue) {
                setScanStatus('Document scanned successfully (text and QR code detected). Review the fields below before submitting.', 'success');
            } else if (extractedText || qrValue) {
                setScanStatus('Partial document scan complete. Please review and verify your permit details before submitting.', 'warn');
            } else {
                setScanStatus('Automatic scan could not extract text or QR details. You may still submit the document for review.', 'warn');
            }
        } catch (err) {
            setScanStatus('Automatic document scanning is unavailable right now. You may still fill in the form and submit.', 'warn');
        }
    });
})();
</script>
@endpush
@endif
