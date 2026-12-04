<?php

namespace App\Http\Requests;

use App\Models\Club;
use App\Models\MembershipType;
use App\Enums\GenderOptionEnum;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Public (unauthenticated) membership application for the club identified by
 * the route's slug. Every referenced resource must belong to that club, and
 * fields like the membership status or the club cannot be supplied at all.
 */
class PublicMembershipApplicationRequest extends FormRequest
{
    private ?Club $club = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Spam protection: the form renders a hidden "honeypot" field that humans
     * leave empty, while bots tend to fill every field.
     */
    public function isSpam(): bool
    {
        return filled($this->input('honeypot'));
    }

    public function club(): Club
    {
        return $this->club ??= Club::withoutGlobalScopes()
            ->where('slug', $this->route('slug'))
            ->firstOrFail();
    }

    public function membershipType(): ?MembershipType
    {
        $id = $this->input('membership.membershipType.id');

        if (!filled($id)) {
            return null;
        }

        return MembershipType::withoutGlobalScopes()
            ->where('club_id', $this->club()->id)
            ->find($id);
    }

    public function rules(): array
    {
        // Skip validation for spam, so bots get no feedback on their payload.
        if ($this->isSpam()) {
            return [];
        }

        $club = $this->club();
        $membershipType = $this->membershipType();

        $paymentPeriodIds = $club->paymentPeriods()->pluck('payment_periods.id')->all();
        $divisionIds = $membershipType
            ? $membershipType->divisions()->withoutGlobalScopes()->pluck('divisions.id')->all()
            : [];

        $consentRule = $club->has_consented_media_publication_is_required ? 'required' : 'nullable';

        return [
            'membership' => ['required', 'array'],
            'membership.bankIban' => ['required', 'regex:/[A-Z]{2}[0-9]{2}[A-Z0-9]{4}[0-9]{7}([A-Z0-9]?){0,16}/'],
            'membership.bankAccountHolder' => ['required', 'string', 'min:2', 'max:255'],
            'membership.startedAt' => ['required', 'date', 'after:1899-12-31'],
            'membership.notes' => ['nullable', 'string', 'max:1500'],
            'membership.voluntaryContribution' => ['nullable', 'numeric', 'min:0'],
            'membership.membershipType.id' => [
                'required',
                Rule::exists('membership_types', 'id')->where('club_id', $club->id),
            ],
            'membership.paymentPeriod.id' => ['nullable', Rule::in($paymentPeriodIds)],

            'members' => [
                'required',
                'array',
                'min:' . ($membershipType?->minimum_number_of_members ?? 1),
                'max:' . ($membershipType?->maximum_number_of_members ?? 1),
            ],
            'members.*.firstName' => ['required', 'string', 'max:255'],
            'members.*.lastName' => ['required', 'string', 'max:255'],
            'members.*.gender' => ['nullable', Rule::in(GenderOptionEnum::getAllValues())],
            'members.*.address' => ['required', 'string', 'max:255'],
            'members.*.zipCode' => ['required', 'string', 'max:255'],
            'members.*.city' => ['required', 'string', 'max:255'],
            'members.*.country' => ['required', 'string', 'max:255'],
            'members.*.birthday' => ['required', 'date'],
            'members.*.phoneNumber' => ['nullable', 'string', 'max:255'],
            'members.*.email' => ['required', 'email', 'max:255'],
            'members.*.hasConsentedMediaPublication' => [$consentRule, 'boolean'],
            'members.*.divisions' => ['nullable', 'array'],
            'members.*.divisions.*.id' => ['required', Rule::in($divisionIds)],
        ];
    }
}
