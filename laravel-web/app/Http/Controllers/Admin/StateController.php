<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\State;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class StateController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        if (mb_strlen($search) > 255) {
            $search = mb_substr($search, 0, 255);
        }

        $states = State::query()
            ->withCount(['districts', 'courts'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where('name', 'like', $like);
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('admin.states.index', [
            'states' => $states,
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:states,name'],
        ]);

        State::query()->create($data);

        return back()->with('status', 'State added.');
    }

    public function update(Request $request, State $state): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', 'unique:states,name,'.$state->id],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('editing_state_id', $state->id);
        }

        $state->update($validator->validated());

        return back()->with('status', 'State updated.');
    }

    public function destroy(State $state): RedirectResponse
    {
        if ($state->districts()->exists() || $state->courts()->exists()) {
            return back()->withErrors([
                'state' => 'This state cannot be deleted while districts or courts are assigned to it.',
            ]);
        }

        $state->delete();

        return back()->with('status', 'State deleted.');
    }
}
