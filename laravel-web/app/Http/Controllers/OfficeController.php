<?php

namespace App\Http\Controllers;

use App\Mail\InviteToOffice;
use App\Models\CourtCase;
use App\Models\Office;
use App\Models\OfficeJoinInvite;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\CasebookData;
use App\Support\RoleAccess;
use App\Support\TeamDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OfficeController extends Controller
{
    public function index(Request $request): JsonResponse|View|RedirectResponse
    {
        $user = $request->user();
        $offices = Office::forUser($user);
        $joinedId = (int) ($user?->joined_office_id ?? 0);

        if ($joinedId > 0) {
            $joinedOffice = $offices->firstWhere('id', $joinedId)
                ?? Office::query()->find($joinedId);

            if ($joinedOffice !== null) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'offices' => [$joinedOffice->brief($user)],
                        'joined_office_id' => $joinedId,
                    ]);
                }

                return redirect()->route('offices.show', $joinedOffice);
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'offices' => $offices->map(fn (Office $office) => $office->brief($user))->values(),
                'joined_office_id' => null,
            ]);
        }

        return view('casebook.offices.index', ['offices' => $offices]);
    }

    public function create(): View
    {
        return view('casebook.offices.form', ['office' => null]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $office = Office::query()->create([
            'owner_id' => Office::accountId($user),
            ...$this->validated($request),
        ]);
        $user->joinOffice($office);

        if ($request->expectsJson()) {
            return response()->json([
                ...$office->brief($user),
                'joined_office_id' => $office->id,
                'joined_office_role' => $user->fresh()->joined_office_role,
            ], 201);
        }

        return redirect()->route('offices.show', $office)->with('status', 'Office saved.');
    }

    public function show(Request $request, Office $office): View|JsonResponse
    {
        $user = $request->user();
        abort_unless($office->visibleTo($user), 403);
        $this->ensureCanAccessOfficePages($user, $office);

        $overview = $this->overview($office);
        if ($request->expectsJson()) {
            return response()->json([
                ...$overview,
                ...$this->rolePermissionApiData($office, $user),
            ]);
        }

        $canManage = $office->belongsToAccount($user);

        return view('casebook.offices.show', [
            'office' => $office,
            'caseCount' => $overview['case_count'],
            'memberCount' => $overview['member_count'],
            'canLeave' => $this->hasJoinedOffice($user, $office),
            'canEdit' => $canManage,
            'canDelete' => (int) $office->owner_id === (int) $user->id,
        ]);
    }

    public function leave(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless((int) $user?->joined_office_id === (int) $office->id, 403);

        if ($office->isListedMember($user)) {
            $office->removeMember((int) $user->id);
            OfficeJoinInvite::query()
                ->where('office_id', $office->id)
                ->where('requester_id', $user->id)
                ->delete();

            $email = strtolower(trim((string) $user->email));
            if ($email !== '') {
                $office->join_requests = collect($office->join_requests ?? [])
                    ->map(fn ($item) => strtolower(trim((string) $item)))
                    ->reject(fn ($item) => $item === $email)
                    ->values()
                    ->all();
                $office->save();
            }
        }

        $user->clearJoinedOffice($office);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'left',
                'joined_office_id' => null,
                'joined_office_role' => null,
            ]);
        }

        return redirect()->route('offices.index')->with('status', 'You left '.$office->name.'.');
    }

    public function members(Request $request, Office $office): View
    {
        $user = $request->user();
        abort_unless($office->visibleTo($user), 403);
        $this->ensureCanAccessOfficePages($user, $office);

        $overview = $this->overview($office);

        return view('casebook.offices.members', [
            'office' => $office,
            'members' => $overview['members'],
            'canPromote' => $overview['can_promote'],
            'promoteRoles' => $overview['promote_roles'],
        ]);
    }

    public function cases(Request $request, Office $office): View
    {
        $user = $request->user();
        abort_unless($office->visibleTo($user), 403);
        $this->ensureCanAccessOfficePages($user, $office);

        return view('casebook.offices.cases', [
            'office' => $office,
            'cases' => $this->overview($office)['cases'],
        ]);
    }

    public function roles(Request $request, Office $office): View
    {
        $user = $request->user();
        abort_unless($office->visibleTo($user), 403);
        $this->ensureCanAccessOfficePages($user, $office);

        $overview = $this->overview($office);

        $rolePermissionData = $this->rolePermissionData($office, $user);
        $selectedRole = $rolePermissionData['permissionRoles']->firstWhere('slug', $request->query('role'))
            ?? $rolePermissionData['permissionRoles']->first();

        return view('casebook.offices.roles', [
            'office' => $office,
            'roles' => $overview['roles'],
            'permissionRoles' => $rolePermissionData['permissionRoles'],
            'permissionGroups' => $rolePermissionData['permissions']->groupBy('group'),
            'selectedRole' => $selectedRole,
            'enabledPermissionIds' => collect($rolePermissionData['rolePermissionMap'][$selectedRole?->slug ?? ''] ?? []),
            'canManageRolePermissions' => $rolePermissionData['canManage'],
        ]);
    }

    public function updateRolePermissions(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        abort_unless((int) $request->user()->id === (int) $office->owner_id, 403);

        $data = $request->validate([
            'role' => [
                'required',
                'string',
                Rule::exists('roles', 'slug')->where('owner_id', $office->owner_id),
            ],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $permissions = Permission::query()
            ->whereIn('id', array_unique($data['permissions'] ?? []))
            ->get(['id', 'group']);

        DB::transaction(function () use ($office, $data, $permissions): void {
            DB::table('role_map')
                ->where('joined_user_id', $office->owner_id)
                ->where('joined_office_role', $data['role'])
                ->delete();

            $rows = $permissions->map(fn (Permission $permission): array => [
                'joined_user_id' => $office->owner_id,
                'joined_office_role' => $data['role'],
                'permission_id' => $permission->id,
                'group' => $permission->group,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            if ($rows !== []) {
                DB::table('role_map')->insert($rows);
            }
        });
        RoleAccess::flush();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'saved',
                ...$this->overview($office),
                ...$this->rolePermissionApiData($office, $request->user()),
            ]);
        }

        return redirect()
            ->route('offices.roles', ['office' => $office->id, 'role' => $data['role']])
            ->with('status', 'Role permissions saved.');
    }

    public function promote(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canPromoteOfficeUsers($user, $office), 403);

        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'role' => ['required', 'string', 'in:'.implode(',', User::OFFICE_ROLES)],
        ]);

        if ((int) $data['user_id'] === (int) $user->id) {
            throw ValidationException::withMessages([
                'user_id' => 'You cannot promote yourself.',
            ]);
        }

        $target = User::query()
            ->whereKey((int) $data['user_id'])
            ->where('joined_office_id', $office->id)
            ->first();

        if ($target === null) {
            throw ValidationException::withMessages([
                'user_id' => 'Select a user who joined this office.',
            ]);
        }

        $target->forceFill([
            'joined_office_role' => strtolower(trim($data['role'])),
        ])->save();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'promoted',
                'user_id' => $target->id,
                'joined_office_role' => $target->joined_office_role,
                'role' => $target->joinedOfficeRoleLabel(),
                ...$this->overview($office),
            ]);
        }

        $redirectRoute = $request->input('redirect_to') === 'members'
            ? 'offices.members'
            : 'offices.roles';

        return redirect()
            ->route($redirectRoute, $office)
            ->with('status', $target->name.' was promoted to '.$target->joinedOfficeRoleLabel().'.');
    }

    public function requests(Request $request, Office $office): View
    {
        $user = $request->user();
        abort_unless($office->visibleTo($user), 403);
        $this->ensureCanAccessOfficePages($user, $office);

        return view('casebook.offices.requests', [
            'office' => $office,
            'requests' => $this->joinRequestRows($office),
        ]);
    }

    public function edit(Request $request, Office $office): View
    {
        abort_unless($office->belongsToAccount($request->user()), 403);

        return view('casebook.offices.form', ['office' => $office]);
    }

    public function update(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        abort_unless($office->belongsToAccount($request->user()), 403);

        $office->update($this->validated($request));

        if ($request->expectsJson()) {
            return response()->json($office->brief());
        }

        if ($this->canAccessOfficePages($request->user(), $office)) {
            return redirect()->route('offices.show', $office)->with('status', 'Office updated.');
        }

        return redirect()->route('offices.index')->with('status', 'Office updated.');
    }

    public function destroy(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        abort_unless((int) $office->owner_id === (int) $request->user()->id, 403);

        $name = $office->name;

        DB::transaction(function () use ($office) {
            CourtCase::query()
                ->withoutGlobalScope('mode')
                ->withoutGlobalScope('owner')
                ->tap(fn ($query) => CourtCase::whereHasOfficeId($query, (int) $office->id))
                ->get()
                ->each(fn (CourtCase $case) => $case->delete());

            $office->delete();
        });

        if ($request->expectsJson()) {
            return response()->json(['status' => 'deleted']);
        }

        return redirect()->route('offices.index')->with('status', $name.' was deleted.');
    }

    public function join(Request $request, Office $office): JsonResponse|RedirectResponse
    {
        abort_unless($office->belongsToAccount($request->user()), 403);

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
        ]);

        if ($validator->fails()) {
            if (! $request->expectsJson()) {
                session()->flash('join_open', true);
            }

            throw new ValidationException($validator);
        }

        $email = strtolower(trim($validator->validated()['email']));
        $invitee = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if ($invitee === null) {
            $validator->errors()->add('email', 'No account uses this email.');
            if (! $request->expectsJson()) {
                session()->flash('join_open', true);
            }

            throw new ValidationException($validator);
        }

        Mail::to($email)->send(new InviteToOffice($office, $email));
        $office->addMember($invitee->id, false);
        $office->addJoinRequest($email);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'Invitation sent.',
            ]);
        }

        return redirect()->route('offices.show', $office)->with('status', 'Invitation sent.');
    }

    public function requestJoin(Request $request): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
            'office_unique_id' => ['required', 'string', 'max:32'],
        ]);

        if ($validator->fails()) {
            if (! $request->expectsJson()) {
                return redirect()->route('offices.index')
                    ->withErrors($validator)
                    ->withInput()
                    ->with('join_office_open', true);
            }

            throw new ValidationException($validator);
        }

        $data = $validator->validated();
        $email = Str::lower(trim($data['email']));
        $user = $request->user();
        if (Str::lower((string) $user->email) !== $email) {
            $validator->errors()->add('email', 'Email must match your signed-in account.');
            if (! $request->expectsJson()) {
                return redirect()->route('offices.index')
                    ->withErrors($validator)
                    ->withInput()
                    ->with('join_office_open', true);
            }

            throw new ValidationException($validator);
        }

        $office = Office::findByUniqueId($data['office_unique_id']);
        if ($office === null) {
            $validator->errors()->add('office_unique_id', 'Office unique id is not available.');
            if (! $request->expectsJson()) {
                return redirect()->route('offices.index')
                    ->withErrors($validator)
                    ->withInput()
                    ->with('join_office_open', true);
            }

            throw new ValidationException($validator);
        }

        if ((int) $office->owner_id === (int) $user->id || $office->belongsToAccount($user) || $office->hasMember($user)) {
            $user->joinOffice($office);
            $message = 'You already belong to this office.';
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => $message,
                    'joined_office_id' => $office->id,
                    'joined_office_role' => $user->fresh()->joined_office_role,
                ]);
            }

            return redirect()->route('offices.index')->with('status', $message);
        }

        $alreadyRequested = $office->memberships()->contains(
            fn (array $row) => (int) $row['user_id'] === (int) $user->id
        );

        $office->addMember((int) $user->id, false);
        OfficeJoinInvite::notifyAdmins($office, $user);

        if ($alreadyRequested) {
            $message = 'Join request already sent.';
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => $message,
                    'notifications' => CasebookData::notifications(),
                ]);
            }

            return redirect()->route('offices.index')->with('status', $message);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'Join request sent.',
                'notifications' => CasebookData::notifications(),
            ]);
        }

        return redirect()->route('offices.index')->with('status', 'Join request sent.');
    }

    public function approveJoin(Request $request, Office $office, User $user): View|JsonResponse|RedirectResponse
    {
        $admin = $request->user();
        $email = Str::lower(trim((string) $request->query('email', $admin->email)));
        if ($request->isMethod('get') && ($email === '' || Str::lower((string) $admin->email) !== $email)) {
            return view('casebook.offices.approve-join', [
                'office' => $office,
                'requester' => $user,
                'email' => $email,
            ]);
        }

        abort_unless($office->isAdmin($admin), 403);

        $membership = $office->memberships()->firstWhere('user_id', (int) $user->id);
        abort_unless($membership !== null, 404);

        if (! ($membership['approved'] ?? false)) {
            OfficeJoinInvite::approveFor($office, $user);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'approved',
                'office_id' => $office->id,
                'notifications' => CasebookData::notifications(),
            ]);
        }

        if ($this->canAccessOfficePages($admin, $office)) {
            return redirect()->route('offices.members', $office)
                ->with('status', $user->name.' was approved for '.$office->name.'.');
        }

        return redirect()->route('offices.index')
            ->with('status', $user->name.' was approved for '.$office->name.'.');
    }

    public function accept(Request $request, Office $office): View|RedirectResponse
    {
        $email = strtolower(trim((string) $request->query('email')));
        $user = $request->user();
        if ($email === '' || strtolower($user->email) !== $email) {
            return view('casebook.offices.accept', [
                'office' => $office,
                'email' => $email,
            ]);
        }

        $office->addMember($user->id, true);
        $user->joinOffice($office);

        return redirect()->route('offices.cases', $office)->with('status', 'You joined '.$office->name.'.');
    }

    private function hasJoinedOffice(?User $user, Office $office): bool
    {
        return $user !== null && (int) $user->joined_office_id === (int) $office->id;
    }

    private function isOfficeOwner(?User $user, Office $office): bool
    {
        return $user !== null && (int) $office->owner_id === (int) $user->id;
    }

    private function canAccessOfficePages(?User $user, Office $office): bool
    {
        return $this->hasJoinedOffice($user, $office) || $this->isOfficeOwner($user, $office);
    }

    private function ensureCanAccessOfficePages(?User $user, Office $office): void
    {
        abort_unless($this->canAccessOfficePages($user, $office), 403);
    }

    /**
     * @return array{case_count: int, member_count: int, members: Collection<int, array{id: int, name: string, email: string, role: string}>, cases: Collection<int, array{id: int, title: ?string, parties_label: ?string, case_number: ?string, case_year: ?string, court: ?string, status: ?string, case_unique_id: ?string}>}
     */
    private function overview(Office $office): array
    {
        $ids = $office->memberIds();
        $people = $ids === []
            ? collect()
            : User::query()->whereIn('id', $ids)->orderBy('name')->get();
        $cases = CourtCase::query()
            ->withoutGlobalScope('mode')
            ->withoutGlobalScope('owner')
            ->with('caseType')
            ->tap(fn ($query) => CourtCase::whereHasOfficeId($query, (int) $office->id))
            ->latest('id')
            ->get();

        $viewer = request()->user();
        $canPromote = $this->canPromoteOfficeUsers($viewer, $office);
        $promoteUsers = $canPromote
            ? User::query()
                ->where('joined_office_id', $office->id)
                ->when($viewer, fn ($query) => $query->where('id', '!=', $viewer->id))
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->joinedOfficeRoleLabel(),
                    'joined_office_role' => $user->joined_office_role,
                ])->values()
            : collect();

        return [
            'case_count' => $cases->count(),
            'member_count' => $people->count(),
            'can_leave' => $viewer ? (int) $viewer->joined_office_id === (int) $office->id : false,
            'can_edit' => $viewer ? $office->belongsToAccount($viewer) : false,
            'can_delete' => $viewer ? (int) $office->owner_id === (int) $viewer->id : false,
            'can_promote' => $canPromote,
            'promote_users' => $promoteUsers,
            'promote_roles' => collect(User::OFFICE_ROLES)
                ->mapWithKeys(fn (string $slug) => [$slug => Role::SLUGS[$slug] ?? ucfirst($slug)])
                ->all(),
            'members' => $people->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'photo' => User::photoUrl($user->photo),
                'mobile' => $user->mobile,
                'role' => $user->joinedOfficeRoleLabel(),
                'joined_office_role' => $user->joined_office_role,
            ])->values(),
            'cases' => $cases->map(fn (CourtCase $case) => [
                'id' => $case->id,
                'title' => $case->title,
                'parties_label' => $case->parties_label,
                'case_number' => $case->case_number,
                'case_year' => $case->case_year,
                'court' => $case->court,
                'status' => $case->status,
                'case_unique_id' => $case->case_unique_id,
                'case_type' => $case->caseType ? [
                    'id' => $case->caseType->id,
                    'code' => $case->caseType->code,
                    'name' => $case->caseType->name,
                    'label' => $case->caseType->label(),
                ] : null,
            ])->values(),
            'roles' => $this->assignedRoles($office, $people),
            'join_requests' => $this->joinRequestRows($office),
        ];
    }

    private function canPromoteOfficeUsers(?User $user, Office $office): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->isOfficeOwner($user, $office)) {
            return true;
        }

        return (int) $user->joined_office_id === (int) $office->id
            && strtolower(trim((string) $user->joined_office_role)) === User::ROLE_ADMIN;
    }

    /**
     * @return list<array{email: string, name: string, photo: ?string}>
     */
    private function joinRequestRows(Office $office): array
    {
        $emails = array_values(array_filter(array_map(
            fn ($email) => strtolower(trim((string) $email)),
            $office->join_requests ?? [],
        )));

        if ($emails === []) {
            return [];
        }

        $people = User::query()
            ->where(function ($query) use ($emails) {
                foreach ($emails as $email) {
                    $query->orWhereRaw('lower(email) = ?', [$email]);
                }
            })
            ->get()
            ->keyBy(fn (User $user) => strtolower($user->email));

        return array_map(function (string $email) use ($people) {
            $user = $people->get($email);

            return [
                'email' => $user?->email ?? $email,
                'name' => trim((string) ($user?->name ?? '')),
                'photo' => User::photoUrl($user?->photo),
            ];
        }, $emails);
    }

    /**
     * @param  Collection<int, User>  $people
     * @return list<array{name: string, people: list<string>, permissions: list<array{area: string, allowed: list<string>}>}>
     */
    private function assignedRoles(Office $office, Collection $people): array
    {
        if ($people->isEmpty()) {
            return [];
        }

        $owner = User::query()->find($office->owner_id);
        if ($owner) {
            TeamDirectory::ensurePermissionSet($owner);
        }

        $roleSlugs = $people
            ->map(fn (User $person): string => $person->joined_office_role ?: User::ROLE_MEMBER)
            ->unique()
            ->values();
        $roles = $owner
            ? Role::query()
                ->where('owner_id', $owner->id)
                ->whereIn('slug', $roleSlugs)
                ->get()
                ->keyBy('slug')
            : collect();
        $grants = $owner === null
            ? collect()
            : DB::table('role_map')
                ->join('permissions', 'permissions.id', '=', 'role_map.permission_id')
                ->where('role_map.joined_user_id', $owner->id)
                ->whereIn('role_map.joined_office_role', $roleSlugs)
                ->get(['role_map.joined_office_role', 'permissions.group', 'permissions.action'])
                ->groupBy('joined_office_role');

        return $people
            ->groupBy(fn (User $person): string => $person->joined_office_role ?: User::ROLE_MEMBER)
            ->map(function (Collection $group, string $slug) use ($roles, $grants) {
                $role = $roles->get($slug);
                $allowed = collect($grants[$slug] ?? [])->groupBy('group');
                $fullAccess = $slug === User::ROLE_SUPERADMIN;

                return [
                    'name' => $role?->name ?? $group->first()->roleName(),
                    'people' => $group->pluck('name')->values()->all(),
                    'permissions' => collect(Permission::GROUPS)->map(function (string $label, string $group) use ($allowed, $fullAccess) {
                        $actions = array_values(array_filter(
                            Permission::ACTIONS[$group] ?? [],
                            fn (string $action): bool => $fullAccess || $allowed->get($group, collect())->contains('action', $action),
                        ));

                        return [
                            'area' => $label,
                            'allowed' => array_map(ucfirst(...), $actions),
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{permissionRoles: Collection, permissions: Collection, rolePermissionMap: array<string, list<int>>, canManage: bool}
     */
    private function rolePermissionData(Office $office, ?User $viewer): array
    {
        $owner = User::query()->find($office->owner_id);
        if ($owner) {
            TeamDirectory::ensurePermissionSet($owner);
        }

        $permissionRoles = Role::query()
            ->where('owner_id', $office->owner_id)
            ->orderBy('id')
            ->get();
        $permissions = Permission::query()
            ->orderBy('group')
            ->orderBy('id')
            ->get();
        $rolePermissionMap = DB::table('role_map')
            ->where('joined_user_id', $office->owner_id)
            ->get(['joined_office_role', 'permission_id'])
            ->groupBy('joined_office_role')
            ->map(fn (Collection $rows): array => $rows->pluck('permission_id')->map(fn ($id): int => (int) $id)->all())
            ->all();

        return [
            'permissionRoles' => $permissionRoles,
            'permissions' => $permissions,
            'rolePermissionMap' => $rolePermissionMap,
            'canManage' => $viewer !== null && (int) $viewer->id === (int) $office->owner_id,
        ];
    }

    /**
     * @return array{role_permission_roles: list<array{id: int, slug: string, name: string}>, role_permissions: list<array{id: int, group: string, action: string}>, role_permission_map: array<string, list<int>>, can_manage_role_permissions: bool}
     */
    private function rolePermissionApiData(Office $office, ?User $viewer): array
    {
        $data = $this->rolePermissionData($office, $viewer);

        return [
            'role_permission_roles' => $data['permissionRoles']->map(fn (Role $role): array => [
                'id' => $role->id,
                'slug' => $role->slug,
                'name' => $role->name,
            ])->values()->all(),
            'role_permissions' => $data['permissions']->map(fn (Permission $permission): array => [
                'id' => $permission->id,
                'group' => $permission->group,
                'action' => $permission->action,
            ])->values()->all(),
            'role_permission_map' => $data['rolePermissionMap'],
            'can_manage_role_permissions' => $data['canManage'],
        ];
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
