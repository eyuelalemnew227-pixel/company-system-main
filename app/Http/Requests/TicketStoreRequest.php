<?php

namespace App\Http\Requests;

use App\Enums\TicketSeverity;
use App\Models\Branch;
use App\Models\TicketSubCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user)
            return false;

        // Allow if user has global create permission
        if ($user->can('ticket.create')) {
            return true;
        }

        // Allow if it's a spare part request for a ticket the user can view (Manager/Assignee)
        $parentTicketId = $this->input('parent_ticket_id');
        if ($parentTicketId) {
            $parentTicket = \App\Models\Ticket::find($parentTicketId);
            if ($parentTicket && $user->can('view', $parentTicket)) {
                return true;
            }
        }

        return false;
    }

    public function rules(): array
    {
        $subCategory = TicketSubCategory::find($this->input('ticket_sub_category_id'));
        $isHiringRequest = $subCategory && TicketSubCategory::isHiringRequestName($subCategory->name);
        $canSubmitHiringForOtherBranches = $isHiringRequest
            && (bool) $this->user()?->can('ticket.hiring.submit-for-other-branches');
        $selectedBranch = $canSubmitHiringForOtherBranches && $this->filled('beneficiary_branch_id')
            ? Branch::query()->find($this->input('beneficiary_branch_id'))
            : null;
        $hiringHeadOfficeSelected = $selectedBranch?->isHeadOffice() ?? false;
        $isPurchaseCategory = in_array((int) $this->input('ticket_main_category_id'), [26, 27], true);

        return [
            'department_id' => ['required', 'exists:departments,id'],
            'ticket_main_category_id' => ['required', 'exists:ticket_main_categories,id'],
            'ticket_sub_category_id' => ['required', 'exists:ticket_sub_categories,id'],
            'ticket_asset_id' => ['nullable', 'exists:ticket_assets,id'],
            'description' => [($isHiringRequest || $isPurchaseCategory) ? 'nullable' : 'required', 'string'],
            'severity' => [($isHiringRequest || request('ticket_main_category_id') == 22) ? 'nullable' : 'required', Rule::in(array_column(TicketSeverity::cases(), 'value'))],
            'preferred_deadline' => [$isHiringRequest ? 'required' : 'nullable', 'date', 'after_or_equal:today'],
            'experience' => $isHiringRequest
                ? ['required', 'string', Rule::in(\App\Models\Ticket::HIRING_EXPERIENCE_OPTIONS)]
                : ['nullable', 'string'],
            'position_id' => $isHiringRequest
                ? ['required', 'exists:positions,id']
                : ['nullable'],
            'products' => ['nullable', 'array'],
            'products.*.product_id' => [
                'required_with:products',
                request('is_spare_part_request') ? 'exists:spare_parts,id' : 'exists:products,id'
            ],
            'products.*.quantity' => ['required_with:products', 'numeric', 'min:0'],
            'products.*.uom' => ['nullable', 'string', 'max:50'],
            'parent_ticket_id' => ['nullable', 'integer', 'exists:tickets,id'],
            'is_spare_part_request' => ['nullable', 'boolean'],
            'beneficiary_branch_id' => [
                (($isHiringRequest && $canSubmitHiringForOtherBranches) || $this->boolean('is_spare_part_request')) ? 'required' : 'nullable',
                'exists:branches,id'
            ],
            'beneficiary_department_id' => [
                $hiringHeadOfficeSelected ? 'required' : 'nullable',
                'exists:departments,id',
            ],
            'fiscal_year_id' => [
                request('ticket_main_category_id') == 26 ? 'required' : 'nullable',
                'exists:fiscal_years,id'
            ],
            'fiscal_month_id' => [
                request('ticket_main_category_id') == 26 ? 'required' : 'nullable',
                'exists:fiscal_months,id'
            ],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'beneficiary_department_id.required' => 'The department field is required when the selected branch is Head Office.',
        ];
    }
}