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
            'add_side' => ['nullable', Rule::in(['1', '2', 1, 2])],
        ]);

        $side1 = array_values($data['side1'] ?? []);
        $side2 = array_values($data['side2'] ?? []);
        $phone1 = array_values($data['side1_phone'] ?? []);
        $phone2 = array_values($data['side2_phone'] ?? []);
        if ($side1 === []) {
            $side1 = [''];
        }
        if ($side2 === []) {
            $side2 = [''];
        }
        if ((string) ($data['add_side'] ?? '') === '1') {
            $side1[] = '';
            $phone1[] = '';
        }
        if ((string) ($data['add_side'] ?? '') === '2') {
            $side2[] = '';
            $phone2[] = '';
        }

        $case->update([
            'party1_role' => $data['party1_role'],
            'party2_role' => $data['party2_role'],
        ]);

        $case->caseParties()->delete();

        foreach ($side1 as $index => $name) {
            $case->caseParties()->create([
                'side' => 1,
                'name' => trim((string) $name),
                'phone' => filled($phone1[$index] ?? null) ? trim((string) $phone1[$index]) : null,
                'sort_order' => $index,
            ]);
        }

        foreach ($side2 as $index => $name) {
            $case->caseParties()->create([
                'side' => 2,
                'name' => trim((string) $name),
                'phone' => filled($phone2[$index] ?? null) ? trim((string) $phone2[$index]) : null,
                'sort_order' => $index,
            ]);
        }

        $case->syncPartiesLabel();

        return response()->json(CasebookData::caseDetail($case));
    }
}
