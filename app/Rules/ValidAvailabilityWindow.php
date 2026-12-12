<?php

namespace App\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidAvailabilityWindow implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || trim($value) === '') {
            return;
        }

        // Matches "6:00 AM - 5:10 AM", "6:00AM to 5:10AM", en dash, mixed case.
        $pattern = '/(\d{1,2}(?::\d{2})?\s*(?:am|pm))\s*(?:to|-|–)\s*(\d{1,2}(?::\d{2})?\s*(?:am|pm))/i';

        if (!preg_match($pattern, $value, $m)) {
            return; // no complete range -> not this rule's business
        }

        $from = Carbon::parse($m[1])->format('H:i');
        $to   = Carbon::parse($m[2])->format('H:i');

        if ($to <= $from) {
            $fail('The "To" time must be later than the "From" time.');
        }
    }
}
