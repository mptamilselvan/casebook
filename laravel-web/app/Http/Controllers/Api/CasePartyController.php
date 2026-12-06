<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CourtCase;
use App\Support\Casebook;
use App\Support\CasebookData;
use App\Support\RoleAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CasePartyController extends Controller
{
    public function sync(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'party1_role' => ['required', Rule::in(array_keys(Casebook::PARTY_1))],
            'party2_role' => ['required', Rule::in(array_keys(Casebook::PARTY_2))],
            'side1' => ['nullable', 'array'],
            'side1.*' => ['nullable', 'string', 'max:255'],
            'side1_phone' => ['nullable', 'array'],
            'side1_phone.*' => ['nullable', 'string', 'max:20'],
            'side2' => ['nullable', 'array'],
            'side2.*' => ['nullable', 'string', 'max:255'],
            'side2_phone' => ['nullable', 'array'],
            'side2_phone.*' => ['nullable', 'string', 'max:20'],
        ]);

        $side1 = $this->filledPartyRows($data['side1'] ?? [], $data['side1_phone'] ?? []);
        $side2 = $this->filledPartyRows($data['side2'] ?? [], $data['side2_phone'] ?? []);

        $case->update([
            'party1_role' => $data['party1_role'],
            'party2_role' => $data['party2_role'],
        ]);

        $case->caseParties()->delete();

        foreach ($side1 as $index => $party) {
            $case->caseParties()->create([
                'side' => 1,
                'name' => $party['name'],
                'phone' => $party['phone'],
                'sort_order' => $index,
            ]);
        }

        foreach ($side2 as $index => $party) {
            $case->caseParties()->create([
                'side' => 2,
                'name' => $party['name'],
                'phone' => $party['phone'],
                'sort_order' => $index,
            ]);
        }

        $case->syncPartiesLabel();

        return response()->json(CasebookData::caseDetail($case->fresh()));
    }

    /**
     * @param  list<mixed>  $names
     * @param  list<mixed>  $phones
     * @return list<array{name: string, phone: ?string}>
     */
    private function filledPartyRows(array $names, array $phones): array
    {
        $names = array_values($names);
        $phones = array_values($phones);
        $rows = [];

        foreach ($names as $index => $name) {
            $trimmed = trim((string) $name);
            if ($trimmed === '') {
                continue;
            }

            $phone = filled($phones[$index] ?? null) ? trim((string) $phones[$index]) : null;
            $rows[] = [
                'name' => $trimmed,
                'phone' => $phone !== '' ? $phone : null,
            ];
        }

        return $rows;
    }
}
