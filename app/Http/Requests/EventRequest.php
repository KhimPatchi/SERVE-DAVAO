<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class EventRequest extends FormRequest
{
    public function authorize()
    {
        return Auth::check();
    }

    public function rules()
    {
        $isUpdate = (bool) $this->route('event');

        $rules = [
            'title'               => 'required|string|max:255',
            'description'         => 'required|string',
            'date'                => 'required|date',
            'time'                => 'required|date_format:H:i',
            'end_time'            => 'required|date_format:H:i',
            'location'            => 'required|string|max:255',
            'latitude'            => 'nullable|numeric|between:-90,90',
            'longitude'           => 'nullable|numeric|between:-180,180',
            'target_radius'       => 'nullable|numeric|min:1|max:100',
            'required_volunteers' => 'required|integer|min:1',
            'event_image'         => 'nullable|image|mimes:jpeg,jpg,png,gif|max:5120',
            'reason'              => $isUpdate
                ? ['required', 'string', 'max:500']
                : ['nullable', 'string', 'max:500'],
        ];

        if (!$isUpdate) {
            $today = Carbon::today(config('app.timezone'))->toDateString();
            $maxKb = (int) config('verification.permit_max_kb', 10240);

            $rules = array_merge($rules, [
                'organization_name'      => ['required', 'string', 'max:255'],
                'permit_number'          => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9\-\/]+$/'],
                'issuing_authority'      => ['required', 'string', 'max:255'],
                'permit_issue_date'      => ['required', 'date', 'before_or_equal:' . $today],
                'permit_expiration_date' => ['required', 'date', 'after_or_equal:permit_issue_date'],
                'permit_document'        => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:' . $maxKb],
                'ocr_text'               => ['nullable', 'string'],
                'qr_payload'             => ['nullable', 'string'],
            ]);
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'time.date_format'                      => 'Please enter a valid start time.',
            'end_time.date_format'                  => 'Please enter a valid end time.',
            'end_time.required'                     => 'End time is required.',
            'reason.required'                       => 'Please provide a reason for updating this event.',
            'reason.max'                            => 'Update reason cannot exceed 500 characters.',
            'permit_number.regex'                   => 'Permit number may only contain letters, numbers, hyphens, and slashes.',
            'permit_issue_date.before_or_equal'     => 'Permit issue date cannot be in the future.',
            'permit_expiration_date.after_or_equal' => 'Permit expiration date must be on or after the issue date.',
            'permit_document.required'              => 'Please upload your Davao City LGU permit document.',
            'permit_document.mimes'                 => 'Permit document must be a PDF, JPG, JPEG, or PNG file.',
            'permit_document.max'                   => 'Permit document must not exceed 10MB.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($this->date && $this->time) {
                $eventDateTime = $this->date . ' ' . $this->time;
                $eventTime = Carbon::parse($eventDateTime);

                if ($eventTime->lte(now())) {
                    $validator->errors()->add('date', 'The event date and time must be in the future.');
                }
            }

            // Ensure end_time is after start time
            if ($this->date && $this->time && $this->end_time) {
                $start = Carbon::parse($this->date . ' ' . $this->time);
                $end   = Carbon::parse($this->date . ' ' . $this->end_time);

                if ($end->lte($start)) {
                    $validator->errors()->add('end_time', 'End time must be after start time.');
                }
            }
        });
    }

    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);

        // Combine date + time into full datetime for the 'date' column
        if (isset($validated['date']) && isset($validated['time'])) {
            $validated['date'] = $validated['date'] . ' ' . $validated['time'];
        }

        // Combine date + end_time into a full datetime for the 'end_time' column
        // Use the raw date (before it was mutated above) from the request
        if (isset($validated['end_time'])) {
            $rawDate = $this->input('date');
            $validated['end_time'] = $rawDate . ' ' . $validated['end_time'];
        }

        return $validated;
    }
}
