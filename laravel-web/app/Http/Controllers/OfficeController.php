<?php

namespace App\Http\Controllers;

use App\Models\Office;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OfficeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'offices' => Office::forUser($request->user())->map->brief()->values(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $office = Office::query()->create([
            'owner_id' => Office::accountId($request->user()),
            ...$this->validated($request),
        ]);

        if ($request->expectsJson()) {
            return response()->json($office->brief(), 201);
        }

        return back()->with('offices_open', true)->with('status', 'Office saved.');
    }

    public function update(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        abort_unless($office->belongsToAccount($request->user()), 403);

        $office->update($this->validated($request));

        if ($request->expectsJson()) {
            return response()->json($office->brief());
        }

        return back()->with('offices_open', true)->with('status', 'Office updated.');
    }

    /**
     * @return array{name: string, city: ?string, address: ?string}
     */
    private function validated(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            if (! $request->expectsJson()) {
                session()->flash('offices_open', true);
                session()->flash('office_form', $request->input('office_form', 'create'));
            }

            throw new ValidationException($validator);
        }

        $data = $validator->validated();

        return [
            'name' => trim($data['name']),
            'city' => filled($data['city'] ?? null) ? trim($data['city']) : null,
            'address' => filled($data['address'] ?? null) ? trim($data['address']) : null,
        ];
    }
}
