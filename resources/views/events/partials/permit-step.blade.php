@php
    $effectiveStatus = isset($latestPermit) ? $latestPermit->effectiveStatus() : null;
    $checks          = isset($latestPermit) ? ($latestPermit->ocr_data['checks'] ?? []) : [];
@endphp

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
            <h2 class="text-xl font-bold text-gray-900">Davao City LGU Permit</h2>
            <p class="text-sm text-gray-600 mt-1 leading-relaxed">
                Upload a valid Davao City LGU permit for this event. Our scanner will extract the event title and verify your permit details automatically when you submit.
            </p>
        </div>
    </div>

    @if(isset($latestPermit) && $latestPermit)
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

        <div class="mb-6 p-5 rounded-2xl border {{ $effectiveStatus === 'verified' ? 'bg-emerald-50/60 border-emerald-200' : 'bg-amber-50/70 border-amber-200' }} space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="space-y-1">
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border {{ $badgeClass }}">
                        {{ $badgeLabel }}
                    </span>
                    <p class="text-sm font-bold text-gray-900">
                        Latest Submission: Permit #{{ $latestPermit->permit_number }} · {{ $latestPermit->organization_name }}
                    </p>
                    <p class="text-xs text-gray-600">
                        Issued {{ $latestPermit->permit_issue_date?->format('M d, Y') ?? 'N/A' }}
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

    <input type="hidden" name="ocr_text" id="ocr_text" value="{{ old('ocr_text') }}">
    <input type="hidden" name="qr_payload" id="qr_payload" value="{{ old('qr_payload') }}">

    <div class="space-y-6">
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
                    value="{{ old('organization_name', $defaultOrganizationName ?? '') }}"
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

            <div class="md:col-span-2">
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
        </div>
    </div>

    @if(isset($permits) && $permits->count() > 1)
        <div class="mt-6 pt-6 border-t border-gray-100">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Permit Submission History</h3>
            <div class="divide-y divide-gray-100 rounded-2xl border border-gray-100 overflow-hidden">
                @foreach($permits as $item)
                    @php $itemStatus = $item->effectiveStatus(); @endphp
                    <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 bg-gray-50/40">
                        <div>
                            <p class="font-semibold text-xs text-gray-900">{{ $item->permit_number }} — {{ $item->organization_name }}</p>
                            <p class="text-[11px] text-gray-500">
                                Submitted {{ $item->created_at?->format('M d, Y g:i A') }}
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-gray-100 text-gray-700">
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
    const titleInput = document.getElementById('title');
    const titlePanel = document.getElementById('extracted-title-panel');
    const titleText = document.getElementById('extracted-title-text');
    const applyTitleBtn = document.getElementById('apply-extracted-title-btn');
    const titleWarning = document.getElementById('extracted-title-warning');
    const submitBtn = document.getElementById('submit-event-btn');
    const createForm = document.getElementById('create-event-form');

    if (!fileInput || !ocrInput || !qrInput || !statusBox) {
        return;
    }

    if (createForm && submitBtn) {
        createForm.addEventListener('submit', function (e) {
            if (submitBtn.dataset.scanning === '1') {
                e.preventDefault();
            }
        });
    }

    if (window.pdfjsLib && window.pdfjsLib.GlobalWorkerOptions) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc =
            'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }

    let lastAutoExtractedTitle = '';
    let lastAutoFilledAuthority = '';
    let lastAutoFilledIssueDate = '';
    let scanRequestId = 0;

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
            if (id === 'issuing_authority') lastAutoFilledAuthority = value;
            if (id === 'permit_issue_date') lastAutoFilledIssueDate = value;
        }
    }

    function resetAutoFilledFields() {
        const authorityEl = document.getElementById('issuing_authority');
        if (authorityEl && lastAutoFilledAuthority !== '' && authorityEl.value === lastAutoFilledAuthority) {
            authorityEl.value = '';
        }

        const issueDateEl = document.getElementById('permit_issue_date');
        if (issueDateEl && lastAutoFilledIssueDate !== '' && issueDateEl.value === lastAutoFilledIssueDate) {
            issueDateEl.value = '';
        }

        const titleEl = document.getElementById('title');
        if (titleEl && lastAutoExtractedTitle !== '' && titleEl.value.trim() === lastAutoExtractedTitle) {
            titleEl.value = '';
        }

        lastAutoFilledAuthority = '';
        lastAutoFilledIssueDate = '';
        lastAutoExtractedTitle = '';
    }

    function normalizeForCompare(str) {
        return (str || '')
            .toLowerCase()
            .replace(/[^\p{L}\p{N}\s]+/gu, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function cleanExtractedTitle(raw) {
        const cleaned = (raw || '')
            .replace(/^[•\-\*:\s–—]+/u, '')
            .replace(/\s+/g, ' ')
            .replace(/[,.;:]+$/u, '')
            .trim();
        if (cleaned.length < 4 || cleaned.length > 140) {
            return null;
        }
        return cleaned;
    }

    function isExcludedTitleLine(line) {
        const norm = normalizeForCompare(line);
        if (!norm) return true;

        const orgVal = document.getElementById('organization_name')?.value || '';
        const authVal = document.getElementById('issuing_authority')?.value || '';
        const permitVal = document.getElementById('permit_number')?.value || '';
        if (orgVal && norm === normalizeForCompare(orgVal)) return true;
        if (authVal && norm === normalizeForCompare(authVal)) return true;
        if (permitVal && norm === normalizeForCompare(permitVal)) return true;

        if (/^https?:\/\/|^www\./i.test(line)) return true;
        if (/^[\d\-\/\.\s,:]+$/.test(line) || /^[A-Z]{1,6}[\-\/]\d[\w\-\/]*$/i.test(line)) return true;

        const boilerplate = [
            /^republic of the philippines$/i,
            /^city government of davao$/i,
            /^office of the city mayor/i,
            /^(?:mayor'?s|business|special|barangay)\s+(?:permit|clearance)/i,
            /^(?:permit\s*(?:no|number|#)|issued\s+(?:to|on|at)|date\s+issued|issue\s+date|expir(?:es|y|ation)\s*(?:date|on)?|valid\s+(?:until|thru|through|from)|issuing\s+authority|organization|applicant|address|venue|location|official\s+receipt|o\.?r\.?\s*(?:no|number)|amount\s+paid|tel|phone|email|tin)\b/i,
            /\b(?:street|st\.|avenue|ave\.|road|rd\.|boulevard|blvd\.|barangay|brgy\.|purok|subdivision|subd\.)\b.*\bdavao\s+city\b/i,
            /^\d{1,5}\s+\S+.*(?:street|st\.|avenue|ave\.|road|rd\.|boulevard|blvd\.|barangay|brgy\.|purok|davao)/i,
            /^davao\s+city$/i,
            /^philippines$/i,
        ];

        return boilerplate.some((rx) => rx.test(line));
    }

    function scoreFallbackLine(line, lineMeta, seenHeading) {
        const words = line.split(/\s+/);
        const wordCount = words.length;
        if (wordCount < 2 || wordCount > 12) return -1;
        if (!seenHeading && wordCount < 3) return -1;

        let score = seenHeading ? 30 : 10;
        if (wordCount >= 3 && wordCount <= 8) score += 20;

        // Prefer title-case / alphabetic words over mostly digits
        const titleCaseWords = words.filter((w) => /^[A-Z][a-zA-Z0-9'\-]*$/.test(w)).length;
        score += Math.round((titleCaseWords / wordCount) * 15);

        if (lineMeta) {
            const conf = Number(lineMeta.confidence || 0);
            if (conf >= 70) score += 10;
            if (lineMeta.bbox && typeof lineMeta.bbox.y1 === 'number' && typeof lineMeta.bbox.y0 === 'number') {
                const height = lineMeta.bbox.y1 - lineMeta.bbox.y0;
                if (height > 18) score += 10;
            }
        }

        return score;
    }

    function extractEventTitleFromText(text, ocrLines) {
        if (!text) return null;

        const lines = text
            .split(/\r?\n/)
            .map((line) => line.replace(/\s+/g, ' ').trim())
            .filter(Boolean);

        if (!lines.length) return null;

        const metaByNorm = new Map();
        if (Array.isArray(ocrLines)) {
            for (const item of ocrLines) {
                const rawLine = (item && item.text) ? item.text.replace(/\s+/g, ' ').trim() : '';
                if (!rawLine) continue;
                metaByNorm.set(normalizeForCompare(rawLine), item);
            }
        }

        const labelPattern = /^(?:event\s*title|title\s+of\s+(?:the\s+)?(?:event|activity)|name\s+of\s+(?:the\s+)?(?:event|activity)|event\s*name|activity\s*title|activity\s*\/\s*event|title)\b\s*[:\-–—]?\s*(.*)$/i;
        const eventColonPattern = /^event\s*[:\-–—]\s*(.+)$/i;

        for (let i = 0; i < lines.length; i++) {
            let candidate = null;
            const labelMatch = lines[i].match(labelPattern);
            if (labelMatch) {
                const inline = (labelMatch[1] || '').trim();
                if (inline) {
                    candidate = inline;
                } else if (i + 1 < lines.length) {
                    candidate = lines[i + 1];
                }
            } else {
                const colonMatch = lines[i].match(eventColonPattern);
                if (colonMatch) {
                    candidate = (colonMatch[1] || '').trim();
                }
            }

            if (candidate !== null) {
                const cleaned = cleanExtractedTitle(candidate);
                if (cleaned && !isExcludedTitleLine(cleaned)) {
                    return cleaned;
                }
            }
        }

        let seenHeading = false;
        let bestCandidate = null;
        let bestScore = -1;

        for (const line of lines) {
            if (/permit|clearance|authorization/i.test(line)) {
                seenHeading = true;
            }
            const cleaned = cleanExtractedTitle(line);
            if (!cleaned || isExcludedTitleLine(cleaned)) continue;

            const score = scoreFallbackLine(cleaned, metaByNorm.get(normalizeForCompare(cleaned)), seenHeading);
            if (score > bestScore) {
                bestScore = score;
                bestCandidate = cleaned;
            }
        }

        return bestCandidate;
    }

    function applyExtractedTitleReview(extractedTitle) {
        if (!titleInput || !titlePanel || !titleText || !applyTitleBtn || !titleWarning) {
            return;
        }

        if (!extractedTitle) {
            titlePanel.classList.add('hidden');
            applyTitleBtn.classList.add('hidden');
            titleWarning.classList.remove('hidden');
            return;
        }

        titleWarning.classList.add('hidden');
        titleText.textContent = extractedTitle;
        titlePanel.classList.remove('hidden');

        const currentTitle = titleInput.value.trim();
        if (currentTitle === '' || currentTitle === lastAutoExtractedTitle) {
            titleInput.value = extractedTitle;
            lastAutoExtractedTitle = extractedTitle;
            applyTitleBtn.classList.add('hidden');
        } else if (normalizeForCompare(currentTitle) === normalizeForCompare(extractedTitle)) {
            lastAutoExtractedTitle = extractedTitle;
            applyTitleBtn.classList.add('hidden');
        } else {
            applyTitleBtn.classList.remove('hidden');
        }
    }

    if (applyTitleBtn && titleInput && titleText) {
        applyTitleBtn.addEventListener('click', function () {
            const candidate = titleText.textContent.trim();
            if (!candidate) return;
            titleInput.value = candidate;
            lastAutoExtractedTitle = candidate;
            applyTitleBtn.classList.add('hidden');
        });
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
        const requestId = ++scanRequestId;
        const file = fileInput.files && fileInput.files[0];

        resetAutoFilledFields();
        ocrInput.value = '';
        qrInput.value = '';

        if (titlePanel) titlePanel.classList.add('hidden');
        if (applyTitleBtn) applyTitleBtn.classList.add('hidden');
        if (titleWarning) titleWarning.classList.add('hidden');

        if (!file) {
            statusBox.classList.add('hidden');
            if (submitBtn) {
                submitBtn.disabled = false;
                if (submitBtn.dataset.originalText) {
                    submitBtn.textContent = submitBtn.dataset.originalText;
                    delete submitBtn.dataset.originalText;
                }
                delete submitBtn.dataset.scanning;
            }
            return;
        }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.dataset.scanning = '1';
            if (!submitBtn.dataset.originalText) {
                submitBtn.dataset.originalText = submitBtn.textContent;
            }
            submitBtn.textContent = 'Scanning Permit...';
        }

        setScanStatus('Scanning document…', 'info');

        try {
            const canvas = await renderFileToCanvas(file);
            if (requestId !== scanRequestId) return;

            const qrValue = decodeQrFromCanvas(canvas);
            if (qrValue) {
                qrInput.value = qrValue;
            }

            let extractedText = '';
            let ocrLines = [];
            if (window.Tesseract && typeof window.Tesseract.recognize === 'function') {
                const ocrResult = await window.Tesseract.recognize(canvas, 'eng');
                if (requestId !== scanRequestId) return;
                extractedText = (ocrResult && ocrResult.data && ocrResult.data.text) ? ocrResult.data.text.trim() : '';
                ocrLines = (ocrResult && ocrResult.data && Array.isArray(ocrResult.data.lines)) ? ocrResult.data.lines : [];
            }

            if (requestId !== scanRequestId) return;

            if (extractedText) {
                ocrInput.value = extractedText;
                autoFillFromText(extractedText);
                const extractedTitle = extractEventTitleFromText(extractedText, ocrLines);
                applyExtractedTitleReview(extractedTitle);
            } else {
                applyExtractedTitleReview(null);
            }

            if (extractedText && qrValue) {
                setScanStatus('Document scanned successfully (text and QR code detected). Review the permit details and event title below before submitting.', 'success');
            } else if (extractedText || qrValue) {
                setScanStatus('Partial document scan complete. Please review and verify your permit details and event title before submitting.', 'warn');
            } else {
                setScanStatus('Automatic scan could not extract text or QR details. You may still complete the fields and submit.', 'warn');
            }
        } catch (err) {
            if (requestId !== scanRequestId) return;
            setScanStatus('Automatic document scanning is unavailable right now. You may still fill in the form and submit.', 'warn');
        } finally {
            if (requestId === scanRequestId && submitBtn) {
                submitBtn.disabled = false;
                if (submitBtn.dataset.originalText) {
                    submitBtn.textContent = submitBtn.dataset.originalText;
                    delete submitBtn.dataset.originalText;
                }
                delete submitBtn.dataset.scanning;
            }
        }
    });
})();
</script>
@endpush
