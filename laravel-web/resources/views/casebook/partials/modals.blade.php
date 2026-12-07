@if ($active && $can['CASE']['delete'])
<div x-show="deleteCaseOpen" x-cloak @click.self="deleteCaseOpen = false" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <form method="POST" action="{{ route('cases.destroy', $active) }}" @click.stop class="w-full max-w-md rounded-3xl bg-white shadow-2xl overflow-hidden">
        @csrf
        @method('DELETE')
        @include('casebook.partials.return-fields')
        <div class="px-7 pt-7 pb-5">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-red-100 text-red-600">
                <x-icon name="trash" class="w-6 h-6" />
            </div>
            <h2 class="text-center text-xl font-bold text-gray-900">Delete this case?</h2>
            <p class="mt-3 text-center text-sm font-semibold text-gray-800">{{ $active->title }}</p>
            <p class="mt-2 text-center text-sm text-gray-500">This case will be removed from your lists.</p>
        </div>
        <div class="grid grid-cols-2 gap-3 bg-gray-50 px-7 py-5">
            <button type="button" @click="deleteCaseOpen = false" class="rounded-xl border border-gray-200 bg-white py-3 text-sm font-semibold text-gray-700">Cancel</button>
            <button type="submit" class="rounded-xl bg-red-600 py-3 text-sm font-semibold text-white">Delete case</button>
        </div>
    </form>
</div>
@endif

<div x-show="settingsOpen" x-cloak class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white dark:bg-[#14151B] border border-gray-200 dark:border-[#262833] rounded-2xl w-full max-w-sm shadow-2xl p-6" @click.stop>
        <div class="flex justify-between items-center mb-6">
            <h2 class="text-xl font-bold">App Settings</h2>
            <button type="button" @click="settingsOpen = false" class="text-gray-500 dark:text-gray-400"><x-icon name="x" class="w-5 h-5" /></button>
        </div>
        <label class="block text-xs font-semibold text-gray-500 mb-2">Signed in</label>
        <p class="text-sm font-medium text-gray-800">{{ auth()->user()->email }}</p>
        <form method="POST" action="{{ route('logout') }}" class="mt-6" onsubmit="if (window.OneSignalDeferred) { window.OneSignalDeferred.push(async function (OneSignal) { await OneSignal.logout(); }); }">
            @csrf
            <button type="submit" class="w-full py-2 rounded-lg font-medium bg-gray-900 text-white">Sign out</button>
        </form>
    </div>
</div>

@if ($can['CASE']['edit'])
<div x-show="editOpen" x-cloak class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <form method="POST" :action="`/cases/${edit.id}`" class="bg-white dark:bg-[#1A1C23] border border-gray-200 dark:border-[#262833] rounded-2xl w-full max-w-md shadow-2xl" @click.stop>
        @csrf
        @method('PUT')
        @include('casebook.partials.return-fields')
        <div class="flex justify-between p-5 border-b border-gray-200 dark:border-[#262833]">
            <h2 class="text-lg font-bold">Edit Case Info</h2>
            <button type="button" @click="editOpen = false" class="text-gray-500 dark:text-gray-400"><x-icon name="x" class="w-5 h-5" /></button>
        </div>
        <div class="p-6 space-y-4">
            @if (session('modal') === 'edit-case' && $errors->any())
                <p class="text-sm text-red-500">{{ $errors->first() }}</p>
            @endif
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Case Title / Number</label>
                <input type="text" name="title" x-model="edit.title" class="{{ $inputClass }}">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Court Name</label>
                <input type="text" name="court" x-model="edit.court" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="edit-case-mode" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Mode</label>
                <select id="edit-case-mode" name="mode" x-model="edit.mode" class="{{ $inputClass }}">
                    @foreach (\App\Enums\CaseMode::cases() as $mode)
                        <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="w-full mt-4 py-3 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-bold" :disabled="!edit.title">Save Changes</button>
        </div>
    </form>
</div>
@endif

<div x-show="viewerOpen" x-cloak class="fixed inset-0 bg-black/80 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white dark:bg-[#1A1C23] border border-gray-200 dark:border-[#262833] rounded-xl w-full max-w-4xl h-[80vh] flex flex-col" @click.stop>
        <div class="flex justify-between items-center p-4 border-b border-gray-200 dark:border-[#262833] gap-3">
            <h3 class="font-bold flex items-center min-w-0"><x-icon name="file-text" class="w-5 h-5 mr-2 text-red-500 shrink-0" /> <span class="truncate" x-text="viewer.name"></span></h3>
            <div class="flex items-center gap-3">
                <a x-show="viewer.url" :href="viewer.url + '?download=1'" class="text-xs font-semibold text-blue-500">Download</a>
                <button type="button" @click="viewerOpen = false" class="text-gray-500 dark:text-gray-400"><x-icon name="x" class="w-5 h-5" /></button>
            </div>
        </div>
        <div class="flex-1 min-h-0">
            <iframe x-show="viewer.url" :src="viewer.url" class="w-full h-full bg-white" title="Document preview"></iframe>
            <div x-show="!viewer.url" class="h-full flex items-center justify-center text-gray-500 dark:text-gray-400 p-6 text-center">
                <p>Document preview for <b x-text="viewer.name"></b> would load here.</p>
            </div>
        </div>
    </div>
</div>

@if ($can['CASE']['create'])
<div x-show="newCaseOpen" x-cloak class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <form method="POST" action="{{ route('cases.store') }}" class="bg-white dark:bg-[#1A1C23] border border-gray-200 dark:border-[#262833] rounded-2xl w-full max-w-lg shadow-2xl flex flex-col max-h-[90vh] overflow-hidden" @click.stop @submit="if (modalStep === 1) { $event.preventDefault(); goToCaseStep(2) }">
        @csrf
        @include('casebook.partials.return-fields')
        <div class="flex items-center justify-between p-5 border-b border-gray-200 dark:border-[#262833]">
            <div>
                <h2 class="text-xl font-bold">Create New Case</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Step <span x-text="modalStep"></span> of 2</p>
            </div>
            <button type="button" @click="newCaseOpen = false" class="text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-[#16181D] p-1.5 rounded-md"><x-icon name="x" class="w-5 h-5" /></button>
        </div>
        <div x-ref="newCaseBody" class="p-6 overflow-y-auto" style="min-height:0;flex:1 1 auto">
            @if (session('modal') === 'new-case' && $errors->any())
                <p class="text-sm text-red-500 mb-4">{{ $errors->first() }}</p>
            @endif
            <div x-show="modalStep === 1" class="space-y-5">
                <input type="hidden" name="state" :value="courtType === 'supreme' ? '' : state">
                <input type="hidden" name="district" :value="courtType === 'supreme' ? '' : district">
                <input type="hidden" name="area" :value="courtType === 'high' ? '' : (courtType === 'supreme' ? areaQuery.trim() : area)">
                <input type="hidden" name="court" :value="courtValue()">
                @if (\App\Enums\CaseMode::current() === \App\Enums\CaseMode::Office)
                    <div class="relative" @click.outside.capture="officeMenu = false">
                        <label for="new-case-office-search" class="block text-xs font-semibold text-gray-500 mb-1">Offices <span class="text-red-500">*</span></label>
                        <template x-for="id in selectedOfficeIds" :key="'new-office-'+id">
                            <input type="hidden" name="office_id[]" :value="id">
                        </template>
                        <div class="flex flex-wrap gap-2 mb-2" x-show="selectedOfficeIds.length > 0">
                            <template x-for="id in selectedOfficeIds" :key="'chip-'+id">
                                <button type="button" @click="toggleOfficeId('selectedOfficeIds', id)" class="inline-flex items-center gap-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold px-2.5 py-1">
                                    <span x-text="officeLabel(id)"></span>
                                    <span aria-hidden="true">×</span>
                                </button>
                            </template>
                        </div>
                        <input id="new-case-office-search" type="text" x-model="officeQuery" @focus="officeMenu = true" @input="officeMenu = true" placeholder="Search offices" autocomplete="off" class="{{ $inputClass }}">
                        <div x-show="officeMenu" x-cloak class="absolute z-30 mt-1 w-full max-h-48 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg">
                            <template x-for="office in filteredOffices(officeQuery)" :key="office.id">
                                <button type="button" @click="toggleOfficeId('selectedOfficeIds', office.id); officeQuery = ''; officeMenu = true" class="flex w-full items-center justify-between gap-2 text-left px-3 py-2 text-sm hover:bg-gray-100">
                                    <span x-text="office.label || office.name"></span>
                                    <span x-show="selectedOfficeIds.includes(Number(office.id))" class="text-xs font-semibold text-blue-600">Selected</span>
                                </button>
                            </template>
                            <p x-show="filteredOffices(officeQuery).length === 0" class="px-3 py-2 text-sm text-gray-500">No matches</p>
                        </div>
                    </div>
                @endif
                <div>
                    <p class="block text-xs font-semibold text-gray-500 mb-2">Court type <span class="text-red-500">*</span></p>
                    <input type="hidden" id="new-case-court-type" name="court_type" x-model="courtType">
                    <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0.75rem">
                        <template x-for="item in [{value:'high', label:'High court'}, {value:'district', label:'District'}, {value:'supreme', label:'Supreme court'}]" :key="item.value">
                            <button type="button" @click="courtType = item.value; applyCourtType()" class="rounded-xl border px-2 py-3 text-sm font-semibold" :style="courtType === item.value ? 'border-color:#6523ee;background:#F4F0FC;color:#6523ee' : 'border-color:#E5E7EB;background:#fff;color:#111827'" x-text="item.label"></button>
                        </template>
                    </div>
                </div>
                <div>
                    <label for="new-case-type" class="block text-xs font-semibold text-gray-500 mb-1">Case type</label>
                    <select id="new-case-type" x-model="caseTypeId" x-init="fillCaseTypes($el); $watch('courtType', () => fillCaseTypes($el))" :disabled="courtType === ''" class="{{ $inputClass }} disabled:opacity-50">
                        <option value="">Select case type</option>
                    </select>
                    <input type="hidden" name="case_type_id" :value="caseTypeId === 'other' ? '' : caseTypeId">
                </div>
                <div x-show="caseTypeId === 'other'" x-cloak>
                    <label for="new-case-type-other" class="block text-xs font-semibold text-gray-500 mb-1">Other case type</label>
                    <input id="new-case-type-other" type="text" name="case_type_other" x-model="caseTypeOther" placeholder="Enter the case type" class="{{ $inputClass }}">
                </div>
                <div x-show="courtType === 'supreme'" x-cloak class="space-y-5">
                    <div>
                        <label for="new-case-supreme-court" class="block text-xs font-semibold text-gray-500 mb-1">Court <span class="text-red-500">*</span></label>
                        <input id="new-case-supreme-court" type="text" x-model="supremeCourt" class="{{ $inputClass }}">
                    </div>
                    <div>
                        <label for="new-case-supreme-area" class="block text-xs font-semibold text-gray-500 mb-1">Area</label>
                        <input id="new-case-supreme-area" type="text" x-model="areaQuery" placeholder="Enter area name" class="{{ $inputClass }}">
                    </div>
                </div>
                <div x-show="courtType !== 'supreme'" class="space-y-5">
                <div class="relative" @click.outside.capture="stateMenu = false" @focusout="if (!$el.contains($event.relatedTarget)) stateMenu = false">
                    <label for="new-case-state" class="block text-xs font-semibold text-gray-500 mb-1">State</label>
                    <input id="new-case-state" type="text" x-model="stateQuery" @focus="stateMenu = true; districtMenu = false; areaMenu = false; courtMenu = false" @input="stateMenu = true; if (stateQuery !== state) { state = ''; selectState(); districtQuery = ''; areaQuery = ''; courtQuery = ''; }" placeholder="Search state" autocomplete="off" class="{{ $inputClass }}">
                    <div x-show="stateMenu" x-cloak class="absolute z-30 mt-1 w-full max-h-48 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg">
                        <template x-for="item in filteredStates()" :key="item.name">
                            <button type="button" @click="chooseState(item.name)" class="block w-full text-left px-3 py-2 text-sm hover:bg-gray-100" x-text="item.name"></button>
                        </template>
                        <p x-show="filteredStates().length === 0" class="px-3 py-2 text-sm text-gray-500">No matches</p>
                    </div>
                </div>
                <div x-show="courtType === 'high' && isTamilNadu(state)" x-cloak>
                    <label for="new-case-high-district" class="block text-xs font-semibold text-gray-500 mb-1">District</label>
                    <select id="new-case-high-district" x-model="district" class="{{ $inputClass }}">
                        <option value="">Select district</option>
                        <template x-for="item in highDistricts()" :key="item.name">
                            <option :value="item.name" x-text="item.name"></option>
                        </template>
                    </select>
                </div>
                <div x-show="courtType !== 'high'" class="relative" @click.outside.capture="districtMenu = false" @focusout="if (!$el.contains($event.relatedTarget)) districtMenu = false">
                    <label for="new-case-district" class="block text-xs font-semibold text-gray-500 mb-1">District</label>
                    <input id="new-case-district" type="text" x-model="districtQuery" @focus="if (state !== '') { districtMenu = true; stateMenu = false; areaMenu = false; courtMenu = false }" @input="districtMenu = true; if (districtQuery !== district) { district = ''; selectDistrict(); areaQuery = ''; courtQuery = ''; }" :disabled="state === ''" placeholder="Search district" autocomplete="off" class="{{ $inputClass }} disabled:opacity-50">
                    <div x-show="districtMenu && state !== ''" x-cloak class="absolute z-30 mt-1 w-full max-h-48 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg">
                        <template x-for="item in filteredDistricts()" :key="item.name">
                            <button type="button" @click="chooseDistrict(item.name)" class="block w-full text-left px-3 py-2 text-sm hover:bg-gray-100" x-text="item.name"></button>
                        </template>
                        <p x-show="filteredDistricts().length === 0" class="px-3 py-2 text-sm text-gray-500">No matches</p>
                    </div>
                </div>
                <div x-show="courtType === 'high'" x-cloak>
                    <label for="new-case-high-court" class="block text-xs font-semibold text-gray-500 mb-1">Court <span class="text-red-500">*</span></label>
                    <input id="new-case-high-court" type="text" x-model="highCourt" class="{{ $inputClass }}">
                </div>
                <div x-show="courtType !== 'high'" class="space-y-5">
                <div class="relative" @click.outside.capture="areaMenu = false" @focusout="if (!$el.contains($event.relatedTarget)) areaMenu = false">
                    <label for="new-case-area" class="block text-xs font-semibold text-gray-500 mb-1">Area</label>
                    <input id="new-case-area" type="text" x-model="areaQuery" @focus="if (district !== '' && districtAreas().length > 0) { areaMenu = true; stateMenu = false; districtMenu = false; courtMenu = false }" @input="areaMenu = true; if (areaQuery !== area) { area = ''; selectArea(); courtQuery = ''; }" :disabled="district === '' || districtAreas().length === 0" placeholder="Search area" autocomplete="off" class="{{ $inputClass }} disabled:opacity-50">
                    <div x-show="areaMenu && districtAreas().length > 0" x-cloak class="absolute z-30 mt-1 w-full max-h-48 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg">
                        <template x-for="item in filteredAreas()" :key="item.name">
                            <button type="button" @click="chooseArea(item.name)" class="block w-full text-left px-3 py-2 text-sm hover:bg-gray-100" x-text="item.name"></button>
                        </template>
                        <p x-show="filteredAreas().length === 0" class="px-3 py-2 text-sm text-gray-500">No matches</p>
                    </div>
                </div>
                <div class="relative" @click.outside.capture="courtMenu = false" @focusout="if (!$el.contains($event.relatedTarget)) courtMenu = false">
                    <label for="new-case-court" class="block text-xs font-semibold text-gray-500 mb-1">Court <span class="text-red-500">*</span></label>
                    <input id="new-case-court" type="text" x-model="courtQuery" @focus="if (courtReady()) { courtMenu = true; stateMenu = false; districtMenu = false; areaMenu = false }" @input="courtMenu = true; if (courtQuery !== courtChoice) { courtChoice = ''; courtOther = ''; }" :disabled="!courtReady()" placeholder="Search court" autocomplete="off" class="{{ $inputClass }} disabled:opacity-50">
                    <div x-show="courtMenu && courtReady()" x-cloak class="absolute z-30 w-full max-h-48 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg" style="left:0;right:0;bottom:100%;margin-bottom:0.25rem">
                        <template x-for="name in filteredCourts()" :key="name">
                            <button type="button" @click="chooseCourt(name); if (name === 'Other') { $nextTick(() => $refs.newCourt?.focus()) }" class="block w-full text-left px-3 py-2 text-sm hover:bg-gray-100" x-text="name"></button>
                        </template>
                    </div>
                    <div x-show="courtChoice === 'Other'" x-cloak>
                        <label for="new-case-court-other" class="block text-xs font-semibold text-gray-500 mt-3 mb-1">New court <span class="text-red-500">*</span></label>
                        <input id="new-case-court-other" type="text" x-ref="newCourt" x-model="courtOther" placeholder="Enter the court name" class="{{ $inputClass }}">
                    </div>
                </div>
                </div>
                </div>
            </div>
            <div x-show="modalStep === 1" class="pt-5">
                <button type="button" @click="goToCaseStep(2)" :disabled="!stepReady()" class="w-full py-3 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-bold disabled:opacity-50">Next Details <x-icon name="chevron-right" class="w-4 h-4 inline" /></button>
            </div>
            <div x-show="modalStep === 2" x-cloak class="space-y-5">
                <div class="flex items-end gap-2">
                    <div class="min-w-0 flex-1">
                        <label for="new-case-number" class="block text-xs font-semibold text-gray-500 mb-1">Case number <span class="text-red-500">*</span></label>
                        <input id="new-case-number" type="text" name="case_number" x-model="caseNumber" placeholder="O.S. 124" class="{{ $inputClass }}">
                    </div>
                    <span class="pb-3 text-lg font-bold text-gray-500">/</span>
                    <div class="shrink-0" style="width: 5rem">
                        <label for="new-case-year" class="block text-xs font-semibold text-gray-500 mb-1">Year</label>
                        <input id="new-case-year" type="text" name="case_year" x-model="caseYear" inputmode="numeric" maxlength="4" class="{{ $inputClass }} text-center" style="width: 5rem">
                    </div>
                </div>
                <div>
                    <label for="new-case-hearing" class="block text-xs font-semibold text-gray-500 mb-1">Next hearing date</label>
                    <input id="new-case-hearing" type="date" name="next_hearing" value="{{ old('next_hearing') }}" class="{{ $inputClass }}">
                </div>
                <div>
                    <label for="new-case-phone" class="block text-xs font-semibold text-gray-500 mb-1">Client phone number</label>
                    <input id="new-case-phone" type="tel" name="client_phone" value="{{ old('client_phone') }}" inputmode="tel" maxlength="20" placeholder="Client phone number" class="{{ $inputClass }}">
                </div>
                <div class="bg-white dark:bg-[#1A1C23] p-4 rounded-xl border border-gray-200 dark:border-[#262833]">
                    <div class="space-y-3">
                        <div class="flex items-center gap-1">
                        <select name="party1_role" x-model="p1Role" class="bg-transparent text-sm font-bold outline-none">
                            @foreach ($party1Roles as $role => $label)
                                <option value="{{ $role }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="text-red-500">*</span>
                        </div>
                        <template x-for="(name, index) in petitioners" :key="'p' + index">
                            <div class="flex items-center gap-2">
                                <input type="text" :name="`petitioners[${index}]`" x-model="petitioners[index]" class="flex-1 bg-gray-50 dark:bg-[#16181D] border border-gray-300 dark:border-[#2A2D39] rounded-md p-2 text-sm outline-none" :placeholder="index === 0 ? `${p1Role} Name` : `Addl ${p1Role} ${index + 1}`">
                                <button type="button" x-show="index === 0" @click="petitioners.push('')" class="p-2 border border-gray-200 dark:border-[#262833] rounded-md hover:bg-gray-100 dark:hover:bg-[#20222B]"><x-icon name="plus" class="w-4 h-4" /></button>
                            </div>
                        </template>
                    </div>
                    <div class="text-center py-4 text-xs font-bold text-gray-500 dark:text-gray-400 italic">VS</div>
                    <div class="space-y-3">
                        <div class="flex items-center gap-1">
                        <select name="party2_role" x-model="p2Role" class="bg-transparent text-sm font-bold outline-none">
                            @foreach ($party2Roles as $role => $label)
                                <option value="{{ $role }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="text-red-500">*</span>
                        </div>
                        <template x-for="(name, index) in respondents" :key="'r' + index">
                            <div class="flex items-center gap-2">
                                <input type="text" :name="`respondents[${index}]`" x-model="respondents[index]" class="flex-1 bg-gray-50 dark:bg-[#16181D] border border-gray-300 dark:border-[#2A2D39] rounded-md p-2 text-sm outline-none" :placeholder="index === 0 ? `${p2Role} Name` : `Addl ${p2Role} ${index + 1}`">
                                <button type="button" x-show="index === 0" @click="respondents.push('')" class="p-2 border border-gray-200 dark:border-[#262833] rounded-md hover:bg-gray-100 dark:hover:bg-[#20222B]"><x-icon name="plus" class="w-4 h-4" /></button>
                            </div>
                        </template>
                    </div>
                </div>
                <div>
                    <p class="text-xs font-semibold text-gray-500 mb-2">Counsel</p>
                    <p x-show="counselChoices().length === 0" class="text-sm text-gray-500">Enter party names to assign counsel.</p>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="name in counselChoices()" :key="name">
                            <button type="button" @click="toggleCounsel(name)" class="rounded border px-2 py-1 text-sm" :class="selectedCounsel().includes(name) ? 'bg-blue-600 text-white border-blue-500' : 'bg-gray-100 text-gray-800 border-gray-200'" x-text="name"></button>
                        </template>
                    </div>
                    <template x-for="name in selectedCounsel()" :key="'counsel-' + name">
                        <input type="hidden" name="counsel[]" :value="name">
                    </template>
                </div>
                <button type="submit" :disabled="caseNumber.trim() === '' || !petitioners.some((name) => name.trim() !== '') || !respondents.some((name) => name.trim() !== '')" class="w-full py-3 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg font-bold disabled:opacity-50">Create Case File</button>
            </div>
        </div>
    </form>
</div>
@endif

@if ($active && ($can['EVENT']['create'] || $can['EVENT']['edit']))
<div x-show="eventOpen" x-cloak class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <form method="POST" enctype="multipart/form-data" class="bg-white dark:bg-[#1A1C23] border border-gray-200 dark:border-[#262833] rounded-2xl w-full max-w-md shadow-2xl" :action="eventForm.id ? `/cases/{{ $active->id }}/events/${eventForm.id}` : @js(route('events.store', $active))" @click.stop>
        @csrf
        <template x-if="eventForm.id">
            <input type="hidden" name="_method" value="PUT">
        </template>
        <input type="hidden" name="event_id" :value="eventForm.id">
        @include('casebook.partials.return-fields')
        <div class="flex justify-between p-5 border-b border-gray-200 dark:border-[#262833]">
            <h2 class="text-lg font-bold" x-text="eventForm.id ? 'Edit Event' : 'Add Timeline Event'"></h2>
            <button type="button" @click="eventOpen = false" class="text-gray-500 dark:text-gray-400"><x-icon name="x" class="w-5 h-5" /></button>
        </div>
        <div class="p-6 space-y-4">
            @if (session('modal') === 'event' && $errors->any())
                <p class="text-sm text-red-500">{{ $errors->first() }}</p>
            @endif
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Date</label>
                <input type="date" name="event_date" x-model="eventForm.date" class="{{ $inputClass }}">
            </div>
            <div class="flex items-center gap-3">
                <input type="checkbox" id="isHearing" name="is_hearing" value="1" x-model="eventForm.isHearing" class="w-4 h-4">
                <label for="isHearing" class="text-sm">This is a Hearing Date</label>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Title</label>
                <input type="text" name="title" placeholder="e.g., Counter Filed" x-model="eventForm.title" class="{{ $inputClass }}">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Notes</label>
                <textarea name="description" rows="2" x-model="eventForm.description" class="{{ $inputClass }} resize-none"></textarea>
            </div>
            <div x-show="!eventForm.isHearing">
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Attach File</label>
                <div class="flex items-center gap-3 bg-gray-50 dark:bg-[#16181D] border border-gray-300 dark:border-[#2A2D39] rounded-lg p-2">
                    <input x-ref="eventFile" type="file" name="file" id="file-up" class="hidden" @change="eventForm.fileLabel = $event.target.files[0]?.name || 'No file'">
                    <label for="file-up" class="bg-[#262833] text-white text-xs font-medium px-3 py-1.5 rounded cursor-pointer">Choose File</label>
                    <span class="text-xs text-gray-500 dark:text-gray-400 truncate flex-1" x-text="eventForm.fileLabel"></span>
                </div>
            </div>
            <button type="submit" :disabled="!eventForm.title" class="w-full mt-4 py-3 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-bold disabled:opacity-50">Save Event</button>
        </div>
    </form>
</div>
@endif

@if ($active && $can['DOCUMENT']['create'])
<div x-show="docOpen" x-cloak class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <form method="POST" action="{{ route('documents.store', $active) }}" enctype="multipart/form-data" class="bg-white dark:bg-[#1A1C23] border border-gray-200 dark:border-[#262833] rounded-2xl w-full max-w-md shadow-2xl" @click.stop>
        @csrf
        @include('casebook.partials.return-fields')
        <div class="flex justify-between p-5 border-b border-gray-200 dark:border-[#262833]">
            <h2 class="text-lg font-bold">Upload Document</h2>
            <button type="button" @click="docOpen = false" class="text-gray-500 dark:text-gray-400"><x-icon name="x" class="w-5 h-5" /></button>
        </div>
        <div class="p-6 space-y-4">
            @if (session('modal') === 'document' && $errors->any())
                <p class="text-sm text-red-500">{{ $errors->first() }}</p>
            @endif
            <div>
                <label for="upload-document-folder" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Folder</label>
                <select id="upload-document-folder" name="folder" x-model="docFolder" class="{{ $inputClass }}">
                    @foreach ($folders as $folder)
                        <option value="{{ $folder }}">{{ $folder }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="upload-document-name" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Document Name</label>
                <input id="upload-document-name" type="text" name="name" x-model="docName" placeholder="e.g., Affidavit.pdf" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="upload-document-file" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">File</label>
                <input id="upload-document-file" type="file" name="file" class="block w-full text-sm text-gray-500">
            </div>
            <button type="submit" class="w-full mt-4 py-3 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-bold">Save Document</button>
        </div>
    </form>
</div>

@endif

<div x-show="templateOpen" x-cloak class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <form method="POST" action="{{ route('templates.store') }}" class="bg-white dark:bg-[#1A1C23] border border-gray-200 dark:border-[#262833] rounded-2xl w-full max-w-sm shadow-2xl" @click.stop>
        @csrf
        @include('casebook.partials.return-fields')
        <div class="flex justify-between p-5 border-b border-gray-200 dark:border-[#262833]">
            <h2 class="text-lg font-bold">New Template</h2>
            <button type="button" @click="templateOpen = false" class="text-gray-500 dark:text-gray-400"><x-icon name="x" class="w-5 h-5" /></button>
        </div>
        <div class="p-6 space-y-4">
            @if (session('modal') === 'template' && $errors->any())
                <p class="text-sm text-red-500">{{ $errors->first() }}</p>
            @endif
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Template Name</label>
                <input type="text" name="title" x-model="templateTitle" placeholder="e.g., Bail Petition" class="{{ $inputClass }}">
            </div>
            <button type="submit" class="w-full py-3 bg-blue-600 hover:bg-blue-500 text-white rounded-lg font-bold">Create Template</button>
        </div>
    </form>
</div>
