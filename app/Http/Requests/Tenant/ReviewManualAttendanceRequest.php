<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

class ReviewManualAttendanceRequest extends StoreManualAttendanceRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['date'] = ['required', 'date_format:Y-m-d'];
        $rules['clock_in'] = ['nullable', 'date_format:H:i,H:i:s'];
        $rules['clock_out_date'] = ['nullable', 'date_format:Y-m-d'];
        $rules['clock_out'] = ['nullable', 'date_format:H:i,H:i:s'];
        $rules['attendance_id'] = ['nullable', 'integer', 'exists:tenant.attendances,id'];

        return $rules;
    }
}
