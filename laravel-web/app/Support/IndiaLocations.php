<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Court;
use App\Models\District;
use App\Models\State;

class IndiaLocations
{
    /**
     * States, their districts, and the courts that belong to each district.
     * High courts are listed with every district in that state.
     *
     * @return list<array{name: string, districts: list<array{name: string, court_type: ?string, courts: list<string>, areas: list<array{name: string, courts: list<string>}>}>}>
     */
    public static function tree(): array
    {
        return State::query()
            ->with([
                'districts' => fn ($query) => $query->orderBy('name'),
                'districts.courts' => fn ($query) => $query->orderBy('name'),
                'districts.areas' => fn ($query) => $query->orderBy('name'),
                'districts.areas.courts' => fn ($query) => $query->orderBy('name'),
                'courts' => fn ($query) => $query->orderBy('name'),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (State $state) {
                $highCourts = $state->courts
                    ->whereNull('district_id')
                    ->pluck('name');

                return [
                    'name' => $state->name,
                    'districts' => $state->districts->map(function (District $district) use ($highCourts) {
                        return [
                            'name' => $district->name,
                            'court_type' => $district->court_type,
                            'courts' => $highCourts
                                ->merge($district->courts->whereNull('area_id')->pluck('name'))
                                ->unique()
                                ->values()
                                ->all(),
                            'areas' => $district->areas->map(fn (Area $area) => [
                                'name' => $area->name,
                                'courts' => $area->courts->pluck('name')->values()->all(),
                            ])->values()->all(),
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    public static function rememberCourt(string $stateName, string $districtName, string $courtName, ?string $areaName = null): void
    {
        $courtName = trim($courtName);
        if ($courtName === '') {
            return;
        }

        $state = State::query()->where('name', $stateName)->first();
        $district = $state?->districts()->where('name', $districtName)->first();
        if ($state === null || $district === null) {
            return;
        }

        $area = filled($areaName)
            ? $district->areas()->where('name', $areaName)->first()
            : null;

        $known = Court::query()
            ->where('state_id', $state->id)
            ->where(function ($query) use ($district) {
                $query->whereNull('district_id')->orWhere('district_id', $district->id);
            })
            ->pluck('name');

        $needle = mb_strtolower($courtName);
        if ($known->contains(fn (string $name) => mb_strtolower($name) === $needle)) {
            return;
        }

        Court::query()->create([
            'state_id' => $state->id,
            'district_id' => $district->id,
            'area_id' => $area?->id,
            'name' => $courtName,
        ]);
    }
}
