<?php

namespace App\Http\Requests\Admin;

use App\Services\Reports\ReportExporter;
use App\Services\Reports\ReportPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Date range (and grouping) of the store dashboard and reports, for the API.
 */
class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group' => ['nullable', Rule::in(ReportPeriod::GROUPS)],
            'format' => ['sometimes', Rule::in(ReportExporter::FORMATS)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $from = $this->date('from');
                $to = $this->date('to') ?? now();

                if ($from !== null && $from->diffInDays($to) > ReportPeriod::MAX_DAYS) {
                    $validator->errors()->add('from', 'Choose a period of at most five years.');
                }
            },
        ];
    }

    public function period(): ReportPeriod
    {
        return ReportPeriod::fromFilters($this->validated());
    }
}
