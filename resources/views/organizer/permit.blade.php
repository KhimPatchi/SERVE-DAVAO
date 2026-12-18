@extends ('layouts.sidebar.sidebar')

@section ('title', 'Davao City LGU Permit Verification - ServeDavao')

@section ('content')
<div class="min-h-screen bg-gray-50/60 p-6">
    <div class="max-w-4xl mx-auto">
        <!-- Header -->
        <div class="mb-8">
            <nav class="mb-4 flex items-center space-x-2 text-sm text-gray-500">
                <a href="{{ route('dashboard') }}" class="transition-colors hover:text-gray-700">
                    <i class="bi bi-grid mr-1"></i>Dashboard
                </a>
                <i class="bi bi-chevron-right text-xs"></i>
                <a href="{{ route('organizer.permit.status') }}" class="transition-colors hover:text-gray-700">LGU Permit</a>
                <i class="bi bi-chevron-right text-xs"></i>
                <span class="text-gray-800 font-medium">Submit Permit</span>
            </nav>

            <div class="flex items-center gap-4">
                <div class="rounded-2xl bg-blue-600 p-3 shadow-md">
                    <i class="bi bi-file-earmark-check text-2xl text-white"></i>
                </div>
                <div>
                    <h1 class="text-3xl font-bold text-gray-900 tracking-tight">Davao City LGU Permit Verification</h1>
                    <p class="mt-1 text-gray-600">Submit your official Davao City LGU permit to unlock event creation</p>
                </div>
            </div>
        </div>

        @if(session('error'))
            <div class="mb-6 bg-red-50 border border-red-200 text-red-700 px-5 py-4 rounded-2xl flex items-center gap-3 shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill text-xl"></i>
                <span class="font-medium">{{ session('error') }}</span>
            </div>
        @endif

        @if(session('info'))
            <div class="mb-6 bg-blue-50 border border-blue-200 text-blue-700 px-5 py-4 rounded-2xl flex items-center gap-3 shadow-sm" role="alert">
                <i class="bi bi-info-circle-fill text-xl"></i>
                <span class="font-medium">{{ session('info') }}</span>
            </div>
        @endif

        @if(isset($latestPermit) && $latestPermit->canResubmit())
            <div class="mb-6 bg-amber-50 border border-amber-200 text-amber-900 px-5 py-4 rounded-2xl shadow-sm">
                <div class="flex items-start gap-3">
                    <i class="bi bi-arrow-repeat text-xl text-amber-600 mt-0.5"></i>
                    <div>
                        <p class="font-bold">Resubmission Required (Previous status: {{ str_replace('_', ' ', ucfirst($latestPermit->effectiveStatus())) }})</p>
                        @if($latestPermit->status_reason)
                            <p class="text-sm text-amber-800 mt-1">{{ $latestPermit->status_reason }}</p>
                        @endif
                        <p class="text-xs text-amber-700 mt-1">Your previous submission is kept in your permit history.</p>
                    </div>
                </div>
            </div>
        @endif

        <div class="mb-6 bg-blue-50/70 border border-blue-100 text-blue-900 px-5 py-4 rounded-2xl text-sm">
            <div class="flex items-start gap-3">
                <i class="bi bi-shield-check text-lg text-blue-600 mt-0.5"></i>
                <div class="space-y-1">
                    <p class="font-semibold">Automatic Document Check</p>
                    <p class="text-blue-800">
                        Your uploaded permit is checked automatically for readable text, matching organization name, permit number, validity dates, and an official Davao City verification QR code. Expired permits block new event creation while keeping your existing events accessible.
                    </p>
                </div>
            </div>
        </div>

        <!-- Form Card -->
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden ring-1 ring-gray-100">
            <div class="h-2 bg-blue-600"></div>

            <form action="{{ route('organizer.permit.store') }}" method="POST" enctype="multipart/form-data" id="permit-form" class="p-8 space-y-6">
                @csrf

                <input type="hidden" name="ocr_text" id="ocr_text" value="{{ old('ocr_text') }}">
                <input type="hidden" name="qr_payload" id="qr_payload" value="{{ old('qr_payload') }}">

                <!-- Document Upload + Scanner Status -->
                <div>
                    <label for="permit_document" class="block text-sm font-semibold text-gray-700 mb-2">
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
                        <label for="organization_name" class="block text-sm font-semibold text-gray-700 mb-2">
                            Organization Name <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="organization_name"
                            name="organization_name"
                            required
                            maxlength="255"
                            value="{{ old('organization_name', $defaultOrganizationName) }}"
                            class="w-full px-4 py-3.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all"
                            placeholder="Must match your verified organizer organization name"
                        >
                        @error('organization_name')
                            <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="permit_number" class="block text-sm font-semibold text-gray-700 mb-2">
                            Permit Number <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="permit_number"
                            name="permit_number"
                            required
                            maxlength="100"
                            value="{{ old('permit_number') }}"
                            class="w-full px-4 py-3.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all"
                            placeholder="e.g., BP-2026-00123"
                        >
                        @error('permit_number')
                            <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="issuing_authority" class="block text-sm font-semibold text-gray-700 mb-2">
                            Issuing Authority <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="issuing_authority"
                            name="issuing_authority"
                            required
                            maxlength="255"
                            value="{{ old('issuing_authority') }}"
                            class="w-full px-4 py-3.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all"
                            placeholder="e.g., City Mayor's Office - Davao City"
                        >
                        @error('issuing_authority')
                            <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="permit_issue_date" class="block text-sm font-semibold text-gray-700 mb-2">
                            Permit Issue Date <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="date"
                            id="permit_issue_date"
                            name="permit_issue_date"
                            required
                            value="{{ old('permit_issue_date') }}"
                            class="w-full px-4 py-3.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all"
                        >
                        @error('permit_issue_date')
                            <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="permit_expiration_date" class="block text-sm font-semibold text-gray-700 mb-2">
                            Permit Expiration Date <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="date"
                            id="permit_expiration_date"
                            name="permit_expiration_date"
                            required
                            value="{{ old('permit_expiration_date') }}"
                            class="w-full px-4 py-3.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all"
                        >
                        @error('permit_expiration_date')
                            <p class="mt-1.5 text-sm text-red-600 font-medium">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="pt-4 border-t border-gray-100 flex flex-col-reverse sm:flex-row justify-end gap-3">
                    <a href="{{ route('organizer.permit.status') }}"
                       class="px-6 py-3 rounded-xl border border-gray-200 text-gray-700 font-semibold text-center hover:bg-gray-50 transition-colors">
                        View Permit Status
                    </a>
                    <button type="submit"
                            class="px-8 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold shadow-md hover:shadow-lg transition-all">
                        Submit Permit for Verification
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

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
