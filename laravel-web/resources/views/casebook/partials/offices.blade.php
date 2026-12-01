@php
    $accountOffices = \App\Models\Office::forUser(auth()->user());
    $officeForm = session('office_form');
    $officeInput = 'w-full bg-white dark:bg-[#16181D] border border-gray-300 dark:border-[#262833] rounded-lg p-3 text-sm';
@endphp
<div
    x-data="{ officesOpen: @js((bool) session('offices_open')), officeForm: @js($officeForm) }"
    @click.stop
>
    <button type="button" @click="officesOpen = true; officeForm = null" class="flex items-center gap-3 px-3 py-2 rounded-md w-full text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-[#20222B] hover:text-gray-800 dark:hover:text-gray-200">
        <x-icon name="building" class="w-4 h-4" style="color:#0F766E" />
        <span class="text-sm">Offices</span>
    </button>

    <div x-show="officesOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(0,0,0,.45)" @click.self="officesOpen = false; officeForm = null">
        <div class="bg-white dark:bg-[#14151B] rounded-2xl w-full max-w-lg max-h-[80vh] overflow-y-auto p-6 shadow-xl">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold">Offices</h2>
                <div class="flex items-center gap-1">
                    <button type="button" x-show="officeForm === null || officeForm === ''" @click="officeForm = 'create'" class="flex items-center gap-1 px-2 py-1.5 rounded-md bg-blue-600 hover:bg-blue-500 text-white text-sm font-semibold">
                        <x-icon name="plus" class="w-4 h-4" />
                        Create office
                    </button>
                    <button type="button" @click="officesOpen = false; officeForm = null" class="text-gray-500 p-1.5 rounded-md hover:bg-gray-100 dark:hover:bg-[#20222B]" aria-label="Close">
                        <x-icon name="x" class="w-5 h-5" />
                    </button>
                </div>
            </div>

            <div x-show="officeForm === null || officeForm === ''">
                @if ($accountOffices->isEmpty())
                    <p class="text-sm text-gray-500">No offices yet.</p>
                @else
                    <div class="border border-gray-200 dark:border-[#262833] rounded-xl overflow-hidden">
                        @foreach ($accountOffices as $office)
                            <div class="flex items-center gap-3 px-4 py-3 {{ $loop->last ? '' : 'border-b border-gray-200 dark:border-[#262833]' }}">
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold">{{ $office->name }}</p>
                                    @if (filled($office->city) || filled($office->address))
                                        <p class="text-xs text-gray-500 mt-0.5">{{ collect([$office->city, $office->address])->filter()->implode(', ') }}</p>
                                    @endif
                                </div>
                                <button type="button" @click="officeForm = {{ $office->id }}" class="text-sm font-semibold px-3 py-1.5 rounded-md hover:bg-gray-100 dark:hover:bg-[#20222B]" style="color:#0F766E">Edit</button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <form method="POST" action="{{ route('offices.store') }}" x-show="officeForm === 'create'" x-cloak class="space-y-3">
                @csrf
                <input type="hidden" name="office_form" value="create">
                <div>
                    <label for="office-name" class="block text-xs font-semibold text-gray-500 mb-1">Office name</label>
                    <input id="office-name" name="name" type="text" value="{{ $officeForm === 'create' ? old('name') : '' }}" required class="{{ $officeInput }}">
                </div>
                <div>
                    <label for="office-city" class="block text-xs font-semibold text-gray-500 mb-1">City</label>
                    <input id="office-city" name="city" type="text" value="{{ $officeForm === 'create' ? old('city') : '' }}" class="{{ $officeInput }}">
                </div>
                <div>
                    <label for="office-address" class="block text-xs font-semibold text-gray-500 mb-1">Address</label>
                    <input id="office-address" name="address" type="text" value="{{ $officeForm === 'create' ? old('address') : '' }}" class="{{ $officeInput }}">
                </div>
                @if ($officeForm === 'create' && $errors->any())
                    <p class="text-sm text-red-500">{{ $errors->first() }}</p>
                @endif
                <div class="flex gap-2">
                    <button type="button" @click="officeForm = null" class="flex-1 border border-gray-300 rounded-lg py-2.5 text-sm font-semibold">Cancel</button>
                    <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-500 text-white rounded-lg py-2.5 text-sm font-semibold">Save</button>
                </div>
            </form>

            @foreach ($accountOffices as $office)
                @php $editing = (string) $officeForm === (string) $office->id; @endphp
                <form method="POST" action="{{ route('offices.update', $office) }}" x-show="officeForm == {{ $office->id }}" x-cloak class="space-y-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="office_form" value="{{ $office->id }}">
                    <div>
                        <label for="office-name-{{ $office->id }}" class="block text-xs font-semibold text-gray-500 mb-1">Office name</label>
                        <input id="office-name-{{ $office->id }}" name="name" type="text" value="{{ $editing ? old('name', $office->name) : $office->name }}" required class="{{ $officeInput }}">
                    </div>
                    <div>
                        <label for="office-city-{{ $office->id }}" class="block text-xs font-semibold text-gray-500 mb-1">City</label>
                        <input id="office-city-{{ $office->id }}" name="city" type="text" value="{{ $editing ? old('city', $office->city) : $office->city }}" class="{{ $officeInput }}">
                    </div>
                    <div>
                        <label for="office-address-{{ $office->id }}" class="block text-xs font-semibold text-gray-500 mb-1">Address</label>
                        <input id="office-address-{{ $office->id }}" name="address" type="text" value="{{ $editing ? old('address', $office->address) : $office->address }}" class="{{ $officeInput }}">
                    </div>
                    @if ($editing && $errors->any())
                        <p class="text-sm text-red-500">{{ $errors->first() }}</p>
                    @endif
                    <div class="flex gap-2">
                        <button type="button" @click="officeForm = null" class="flex-1 border border-gray-300 rounded-lg py-2.5 text-sm font-semibold">Cancel</button>
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-500 text-white rounded-lg py-2.5 text-sm font-semibold">Save</button>
                    </div>
                </form>
            @endforeach
        </div>
    </div>
</div>
