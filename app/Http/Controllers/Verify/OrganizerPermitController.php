<?php

namespace App\Http\Controllers\Verify;

use App\Http\Controllers\Controller;
use App\Models\OrganizerPermit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class OrganizerPermitController extends Controller
{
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
}
