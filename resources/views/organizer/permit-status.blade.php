@extends ('layouts.sidebar.sidebar')

@section ('title', 'LGU Permit Status - ServeDavao')

@section ('content')
<div class="min-h-screen bg-gray-50/60 p-6">
    <div class="max-w-4xl mx-auto space-y-6">
        <!-- Header -->
        <div class="mb-6">
            <nav class="mb-4 flex items-center space-x-2 text-sm text-gray-500">
                <a href="{{ route('dashboard') }}" class="transition-colors hover:text-gray-700">
                    <i class="bi bi-grid mr-1"></i>Dashboard
                </a>
                <i class="bi bi-chevron-right text-xs"></i>
                <span class="text-gray-800 font-medium">LGU Permit Status</span>
            </nav>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-600 p-3 shadow-lg">
                        <i class="bi bi-file-earmark-check text-2xl text-white"></i>
                    </div>
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900 tracking-tight">Davao City LGU Permit</h1>
                        <p class="mt-1 text-gray-600">Track your permit verification and event creation eligibility</p>
                    </div>
                </div>

                @if(Auth::user()->canCreateEvents())
                    <a href="{{ route('events.create') }}"
                       class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm transition-all">
                        <i class="bi bi-plus-circle"></i>
                        <span>Create Event</span>
                    </a>
                @endif
            </div>
        </div>

        @if(session('success'))
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-5 py-4 rounded-2xl flex items-center gap-3 shadow-sm" role="alert">
                <i class="bi bi-check-circle-fill text-xl text-emerald-600"></i>
                <span class="font-medium">{{ session('success') }}</span>
            </div>
        @endif

        @if(session('error'))
            <div class="bg-red-50 border border-red-200 text-red-800 px-5 py-4 rounded-2xl flex items-center gap-3 shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill text-xl text-red-600"></i>
                <span class="font-medium">{{ session('error') }}</span>
            </div>
        @endif

        @if(session('info'))
            <div class="bg-blue-50 border border-blue-200 text-blue-800 px-5 py-4 rounded-2xl flex items-center gap-3 shadow-sm" role="alert">
                <i class="bi bi-info-circle-fill text-xl text-blue-600"></i>
                <span class="font-medium">{{ session('info') }}</span>
            </div>
        @endif

        @if($isExempt)
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden ring-1 ring-gray-100">
                <div class="h-2 bg-emerald-600"></div>
                <div class="p-8">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center flex-shrink-0">
                            <i class="bi bi-patch-check-fill text-2xl"></i>
                        </div>
                        <div class="space-y-3">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">
                                Permit Exempt (Grandfathered Organizer)
                            </span>
                            <h2 class="text-xl font-bold text-gray-900">Your account is authorized to create events</h2>
                            <p class="text-gray-600 text-sm leading-relaxed">
                                Your organizer verification was approved prior to the LGU permit requirement, so your account is exempt and can continue creating events immediately.
                            </p>
                            <div class="pt-2">
                                <a href="{{ route('events.create') }}"
                                   class="inline-flex items-center gap-2 px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm transition-all">
                                    <i class="bi bi-plus-circle"></i>
                                    <span>Create Event</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @elseif(!$latestPermit)
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden ring-1 ring-gray-100 p-10 text-center">
                <div class="w-16 h-16 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-4">
                    <i class="bi bi-file-earmark-arrow-up text-3xl"></i>
                </div>
                <h2 class="text-2xl font-bold text-gray-900 mb-2">No LGU Permit Submitted Yet</h2>
                <p class="text-gray-600 max-w-md mx-auto mb-6">
                    Submit your valid Davao City LGU permit so our automated system can verify it before you create events.
                </p>
                <a href="{{ route('organizer.permit.create') }}"
                   class="inline-flex items-center gap-2 px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-md transition-all">
                    <i class="bi bi-upload"></i>
                    <span>Submit LGU Permit</span>
                </a>
            </div>
        @else
            @php
                $effectiveStatus = $latestPermit->effectiveStatus();
                $badgeConfig = match ($effectiveStatus) {
                    'verified'              => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'bg-emerald-600', 'Verified'],
                    'pending'               => ['bg-slate-100 text-slate-800 border-slate-200', 'bg-slate-500', 'Pending'],
                    'under_review'          => ['bg-blue-100 text-blue-800 border-blue-200', 'bg-blue-600', 'Under Review'],
                    'resubmission_required' => ['bg-amber-100 text-amber-800 border-amber-200', 'bg-amber-500', 'Resubmission Required'],
                    'expired'               => ['bg-orange-100 text-orange-800 border-orange-200', 'bg-orange-500', 'Expired'],
                    'rejected'              => ['bg-red-100 text-red-800 border-red-200', 'bg-red-600', 'Rejected'],
                    default                 => ['bg-gray-100 text-gray-800 border-gray-200', 'bg-gray-500', ucfirst($effectiveStatus)],
                };
                [$badgeClass, $barClass, $badgeLabel] = $badgeConfig;
                $checks = $latestPermit->ocr_data['checks'] ?? [];
            @endphp

            <!-- Latest Permit Card -->
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden ring-1 ring-gray-100">
                <div class="h-2 {{ $barClass }}"></div>
                <div class="p-8 space-y-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-gray-100 pb-6">
                        <div>
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border {{ $badgeClass }}">
                                {{ $badgeLabel }}
                            </span>
                            <h2 class="text-2xl font-bold text-gray-900 mt-2">{{ $latestPermit->organization_name }}</h2>
                            <p class="text-sm text-gray-500 mt-0.5">Permit #{{ $latestPermit->permit_number }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <a href="{{ route('organizer.permit.document', $latestPermit) }}"
                               target="_blank"
                               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 text-sm font-semibold transition-colors">
                                <i class="bi bi-file-earmark-arrow-down"></i>
                                <span>View Uploaded Document</span>
                            </a>

                            @if($latestPermit->isVerified())
                                <a href="{{ route('events.create') }}"
                                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold shadow-sm transition-all">
                                    <i class="bi bi-plus-circle"></i>
                                    <span>Create Event</span>
                                </a>
                            @elseif($latestPermit->canResubmit())
                                <a href="{{ route('organizer.permit.create') }}"
                                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold shadow-sm transition-all">
                                    <i class="bi bi-arrow-repeat"></i>
                                    <span>Submit New Permit</span>
                                </a>
                            @endif
                        </div>
                    </div>

                    @if($latestPermit->status_reason)
                        <div class="p-4 rounded-xl border {{ $effectiveStatus === 'verified' ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-amber-50 border-amber-200 text-amber-900' }}">
                            <p class="text-xs font-bold uppercase tracking-wider mb-1">Verification Remarks</p>
                            <p class="text-sm leading-relaxed">{{ $latestPermit->status_reason }}</p>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                        <div class="p-4 rounded-xl bg-gray-50 border border-gray-100">
                            <span class="block text-xs font-bold uppercase text-gray-400">Issuing Authority</span>
                            <span class="font-semibold text-gray-900 mt-1 block">{{ $latestPermit->issuing_authority }}</span>
                        </div>
                        <div class="p-4 rounded-xl bg-gray-50 border border-gray-100">
                            <span class="block text-xs font-bold uppercase text-gray-400">Issue Date</span>
                            <span class="font-semibold text-gray-900 mt-1 block">{{ $latestPermit->permit_issue_date?->format('M d, Y') ?? 'N/A' }}</span>
                        </div>
                        <div class="p-4 rounded-xl bg-gray-50 border border-gray-100">
                            <span class="block text-xs font-bold uppercase text-gray-400">Expiration Date</span>
                            <span class="font-semibold text-gray-900 mt-1 block">{{ $latestPermit->permit_expiration_date?->format('M d, Y') ?? 'N/A' }}</span>
                        </div>
                    </div>

                    @if(!empty($checks))
                        <div>
                            <h3 class="text-sm font-bold text-gray-700 uppercase tracking-wider mb-3">Automatic Inspection Checks</h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @foreach($checks as $key => $check)
                                    @php $passed = (bool) ($check['passed'] ?? false); @endphp
                                    <div class="p-3.5 rounded-xl border {{ $passed ? 'bg-emerald-50/50 border-emerald-200' : 'bg-red-50/50 border-red-200' }}">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-sm font-semibold text-gray-900">{{ ucwords(str_replace('_', ' ', $key)) }}</span>
                                            <span class="text-xs font-bold {{ $passed ? 'text-emerald-700' : 'text-red-700' }}">
                                                {{ $passed ? 'Passed' : 'Failed' }}
                                            </span>
                                        </div>
                                        @if(!empty($check['reason']))
                                            <p class="text-xs text-gray-600 mt-1">{{ $check['reason'] }}</p>
                                        @endif
                                        @if($key === 'qr_present_and_official' && !empty($check['host']))
                                            <p class="text-xs text-gray-500 mt-1">QR host: {{ $check['host'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Submission History -->
            @if($permits->count() > 1)
                <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100">
                        <h3 class="text-lg font-bold text-gray-900">Submission History</h3>
                    </div>
                    <div class="divide-y divide-gray-100">
                        @foreach($permits as $item)
                            @php $itemStatus = $item->effectiveStatus(); @endphp
                            <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-gray-900">{{ $item->permit_number }} — {{ $item->organization_name }}</p>
                                    <p class="text-xs text-gray-500">
                                        Submitted {{ $item->created_at?->format('M d, Y g:i A') }} · Expires {{ $item->permit_expiration_date?->format('M d, Y') }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-700">
                                        {{ str_replace('_', ' ', ucfirst($itemStatus)) }}
                                    </span>
                                    <a href="{{ route('organizer.permit.document', $item) }}" target="_blank" class="text-xs font-semibold text-blue-600 hover:underline">
                                        Document
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
