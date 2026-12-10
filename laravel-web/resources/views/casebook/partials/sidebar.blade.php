<div class="w-72 h-screen bg-white dark:bg-[#14151B] border-r border-gray-200 dark:border-[#262833] flex flex-col shrink-0 z-20">
    <div class="p-4 flex items-center justify-between relative">
        <div class="flex items-center gap-3">
            <img src="{{ asset('images/casebook-logo.png') }}" alt="" class="w-9 h-9 object-contain">
            <h1 class="font-bold text-lg leading-tight">Case Book</h1>
        </div>
        <button type="button" @click.stop="topMenuOpen = !topMenuOpen; sidebarMenu = null; centerMenuOpen = false; notificationsOpen = false" class="p-1 rounded hover:bg-gray-100 dark:hover:bg-[#20222B]">
            <x-icon name="ellipsis-vertical" class="w-5 h-5" />
        </button>
        <div x-show="topMenuOpen" x-cloak @click.stop class="absolute right-4 top-12 {{ $menuClass }}" style="width:14rem">
            <a href="{{ route('plans.index') }}" class="{{ $menuItemClass }} text-sm">
                <x-icon name="indian-rupee" class="w-4 h-4" /> Prices
            </a>
            <a href="{{ route('team.permissions.index') }}" class="{{ $menuItemClass }} text-sm">
                <x-icon name="list-todo" class="w-4 h-4" /> Roles &amp; Permissions
            </a>
            @if (request()->routeIs('cases.index'))
                <button type="button" @click="settingsOpen = true; topMenuOpen = false" class="{{ $menuItemClass }} text-sm">
                    <x-icon name="settings" class="w-4 h-4" /> Settings
                </button>
            @else
                <a href="{{ route('cases.index', ['settings' => 1]) }}" class="{{ $menuItemClass }} text-sm">
                    <x-icon name="settings" class="w-4 h-4" /> Settings
                </a>
            @endif
            <a href="{{ route('profile.edit') }}" class="{{ $menuItemClass }} text-sm">
                <x-icon name="user" class="w-4 h-4" /> Update profile
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="{{ $menuItemClass }} text-sm">Sign out</button>
            </form>
        </div>
    </div>

    <div class="px-4 pb-3">
        @php
            $usage = \App\Support\Usage::summary(auth()->user());
            $storageLine = $usage['storage_limit_label']
                ? $usage['storage_label'].' of '.$usage['storage_limit_label']
                : $usage['storage_label'];
            $casesLine = $usage['cases_limit'] === null
                ? $usage['cases_count'].' cases'
                : $usage['cases_count'].' of '.$usage['cases_limit'].' cases';
        @endphp
        @php
            $accountName = trim((string) auth()->user()->name);
            $accountEmail = auth()->user()->email;
            $accountLabel = $accountName !== '' ? $accountName.' ('.$accountEmail.')' : $accountEmail;
            $accountLetter = strtoupper(substr($accountName !== '' ? $accountName : $accountEmail, 0, 1));
        @endphp
        <div class="flex items-center gap-3">
            @if ($accountPhoto = \App\Models\User::photoUrl(auth()->user()->photo))
                <img src="{{ $accountPhoto }}" alt="" style="width:2.5rem;height:2.5rem;border-radius:999px;object-fit:cover;flex-shrink:0">
            @else
                <span style="width:2.5rem;height:2.5rem;border-radius:999px;background:#F4F0FC;color:#6523ee;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0">{{ $accountLetter }}</span>
            @endif
            <p class="text-sm font-semibold break-all">{{ $accountLabel }}</p>
        </div>
        <p class="text-sm font-semibold mt-0.5">{{ auth()->user()->plan?->name ?? auth()->user()->plan_name ?? 'Free' }}</p>
        <p class="text-xs text-gray-500 mt-1">{{ $storageLine }}</p>
        <p class="text-xs text-gray-500">{{ $casesLine }}</p>
        @if ($mode = \App\Enums\CaseMode::current())
            <p class="text-sm font-semibold mt-2">{{ $mode->label() }} mode</p>
        @endif
        @php
            $joinedOffice = auth()->user()?->joinedOffice;
        @endphp
        @if ($joinedOffice)
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Your current office: <span class="font-semibold text-gray-800 dark:text-gray-100">{{ $joinedOffice->name }}</span></p>
        @endif
    </div>

    <div class="px-4 pb-4 mt-2">
        @if ($can['CASE']['create'])
            @if (request()->routeIs('cases.index'))
            <button type="button" @click="openNewCase()" class="w-full bg-blue-600 hover:bg-blue-500 text-white rounded-lg py-2.5 flex items-center justify-center gap-2 shadow-sm">
                <x-icon name="plus" class="w-4 h-4" />
                <span class="font-semibold text-sm">New Case</span>
            </button>
            @else
            <a href="{{ route('cases.index', ['new' => 1]) }}" class="w-full bg-blue-600 hover:bg-blue-500 text-white rounded-lg py-2.5 flex items-center justify-center gap-2 shadow-sm">
                <x-icon name="plus" class="w-4 h-4" />
                <span class="font-semibold text-sm">New Case</span>
            </a>
            @endif
        @endif
    </div>

    <nav class="flex-1 overflow-y-auto pb-4">
        <div class="px-3 space-y-0.5 mt-2">
            @php
                $menuOff = 'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-[#20222B] hover:text-gray-800 dark:hover:text-gray-200';
                $menuOn = 'font-bold';
                $menuOnStyle = 'background:#E8EEF9;color:#1E3A5F';
                $menuOnIcon = '#1E3A5F';
                $casesOn = request()->routeIs('cases.index');
                $cloneOn = request()->routeIs('cases.clone', 'cases.clone.store');
                $plansOn = request()->routeIs('plans.index');
                $officesOn = request()->routeIs('offices.*');
                $inOfficeMode = \App\Enums\CaseMode::current() === \App\Enums\CaseMode::Office;
            @endphp
            @if ($can['CASE']['view'] || $can['CASE']['create'])
                @if ($can['CASE']['view'] || $can['CASE']['create'])
                    <a href="{{ route('cases.index', ['filter' => $filter ?? 'All']) }}" class="flex items-center gap-3 px-3 py-2 rounded-md {{ $casesOn ? $menuOn : $menuOff }}" @if ($casesOn) style="{{ $menuOnStyle }}" @endif>
                        <x-icon name="briefcase" class="w-4 h-4" style="color:{{ $casesOn ? $menuOnIcon : '#6523ee' }}" />
                        <span class="text-sm">Cases</span>
                    </a>
                @endif
            @endif
            @if ($can['CASE']['create'])
                <a href="{{ route('cases.clone') }}" class="flex items-center gap-3 px-3 py-2 rounded-md {{ $cloneOn ? $menuOn : $menuOff }}" @if ($cloneOn) style="{{ $menuOnStyle }}" @endif>
                    <x-icon name="copy" class="w-4 h-4" style="color:{{ $cloneOn ? $menuOnIcon : '#6523ee' }}" />
                    <span class="text-sm">Clone case</span>
                </a>
            @endif
            <a href="{{ route('plans.index') }}" class="flex items-center gap-3 px-3 py-2 rounded-md {{ $plansOn ? $menuOn : $menuOff }}" @if ($plansOn) style="{{ $menuOnStyle }}" @endif>
                <x-icon name="indian-rupee" class="w-4 h-4" style="color:{{ $plansOn ? $menuOnIcon : '#CA8A04' }}" />
                <span class="text-sm">Prices</span>
            </a>
            @if ($inOfficeMode)
                <a href="{{ route('offices.index') }}" class="flex items-center gap-3 px-3 py-2 rounded-md {{ $officesOn ? $menuOn : $menuOff }}" @if ($officesOn) style="{{ $menuOnStyle }}" @endif>
                    <x-icon name="building" class="w-4 h-4" style="color:{{ $officesOn ? $menuOnIcon : '#6523ee' }}" />
                    <span class="text-sm">Offices</span>
                </a>
                @if (request()->routeIs('offices.show', 'offices.members', 'offices.cases', 'offices.roles', 'offices.requests') && request()->route('office') instanceof \App\Models\Office)
                    @php
                        $viewingOffice = request()->route('office');
                        $canViewOfficePages = (int) auth()->user()?->joined_office_id === (int) $viewingOffice->id
                            || (int) auth()->user()?->id === (int) $viewingOffice->owner_id;
                    @endphp
                    @if ($canViewOfficePages)
                        <a href="{{ route('offices.members', $viewingOffice) }}" class="flex items-center gap-3 py-2 rounded-md {{ request()->routeIs('offices.members') ? $menuOn : $menuOff }}" style="padding-left:2.25rem;padding-right:0.75rem;{{ request()->routeIs('offices.members') ? $menuOnStyle : '' }}">
                            <x-icon name="users" class="w-4 h-4" style="color:{{ request()->routeIs('offices.members') ? $menuOnIcon : '#6523ee' }}" />
                            <span class="text-sm">Office members</span>
                        </a>
                        <a href="{{ route('offices.cases', $viewingOffice) }}" class="flex items-center gap-3 py-2 rounded-md {{ request()->routeIs('offices.cases') ? $menuOn : $menuOff }}" style="padding-left:2.25rem;padding-right:0.75rem;{{ request()->routeIs('offices.cases') ? $menuOnStyle : '' }}">
                            <x-icon name="briefcase" class="w-4 h-4" style="color:{{ request()->routeIs('offices.cases') ? $menuOnIcon : '#6523ee' }}" />
                            <span class="text-sm">Office cases</span>
                        </a>
                        <a href="{{ route('offices.roles', $viewingOffice) }}" class="flex items-center gap-3 py-2 rounded-md {{ request()->routeIs('offices.roles') ? $menuOn : $menuOff }}" style="padding-left:2.25rem;padding-right:0.75rem;{{ request()->routeIs('offices.roles') ? $menuOnStyle : '' }}">
                            <x-icon name="list-todo" class="w-4 h-4" style="color:{{ request()->routeIs('offices.roles') ? $menuOnIcon : '#6523ee' }}" />
                            <span class="text-sm">Roles</span>
                        </a>
                        <a href="{{ route('offices.requests', $viewingOffice) }}" class="flex items-center gap-3 py-2 rounded-md {{ request()->routeIs('offices.requests') ? $menuOn : $menuOff }}" style="padding-left:2.25rem;padding-right:0.75rem;{{ request()->routeIs('offices.requests') ? $menuOnStyle : '' }}">
                            <x-icon name="mail" class="w-4 h-4" style="color:{{ request()->routeIs('offices.requests') ? $menuOnIcon : '#6523ee' }}" />
                            <span class="text-sm">Joining requests</span>
                        </a>
                    @endif
                @endif
            @endif
        </div>

        @if ($switchMode = \App\Enums\CaseMode::current())
            @php
                $switchTo = $switchMode === \App\Enums\CaseMode::Office ? \App\Enums\CaseMode::Personal : \App\Enums\CaseMode::Office;
            @endphp
            <div class="px-3 mt-4">
                <a href="{{ route('mode.create') }}" class="flex items-center gap-3 px-3 py-3 rounded-lg border" style="background:#F4F0FC;border-color:#DDD0FB">
                    <span class="flex items-center justify-center rounded-lg shrink-0" style="width:2rem;height:2rem;background:#6523ee;color:#fff">
                        <x-icon name="arrow-left-right" class="w-4 h-4" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs text-gray-500">{{ $switchMode->label() }} mode</span>
                        <span class="block text-sm font-semibold" style="color:#6523ee">Switch to {{ $switchTo->label() }}</span>
                    </span>
                    <x-icon name="chevron-right" class="w-4 h-4 shrink-0" style="color:#6523ee" />
                </a>
            </div>
        @endif

    </nav>
</div>
