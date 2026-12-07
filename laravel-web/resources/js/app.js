import Alpine from 'alpinejs';

window.casebookPage = function (config) {
    const old = config.old || {};

    return {
        theme: 'light',
        topMenuOpen: false,
        settingsOpen: false,
        centerMenuOpen: false,
        notificationsOpen: false,
        deleteCaseOpen: false,
        sidebarMenu: null,
        eventMenu: null,
        draftFullscreen: false,
        tab: config.tab || 'Timeline',
        searchSidebar: '',
        searchMain: '',
        newCaseOpen: config.modal === 'new-case',
        shareOpen: Boolean(config.shareOpen),
        modalStep: config.modal === 'new-case' ? (config.modalStep || 1) : 1,
        locations: config.locations || [],
        offices: config.offices || [],
        shareOffices: config.shareOffices || [],
        requiresJoinedOffice: Boolean(config.requiresJoinedOffice),
        joinedOfficeId: Number(config.joinedOfficeId) > 0 ? Number(config.joinedOfficeId) : null,
        caseTypes: config.caseTypes || [],
        state: old.state || '',
        district: old.district || '',
        area: old.area || '',
        stateQuery: old.state || '',
        districtQuery: old.district || '',
        areaQuery: old.area || '',
        courtQuery: '',
        officeQuery: '',
        shareOfficeQuery: '',
        selectedOfficeIds: Array.isArray(old.office_ids) ? old.office_ids.map((id) => Number(id)).filter((id) => id > 0) : [],
        shareOfficeIds: Array.isArray(config.shareOfficeIds) ? config.shareOfficeIds.map((id) => Number(id)).filter((id) => id > 0) : [],
        officeMenu: false,
        shareOfficeMenu: false,
        stateMenu: false,
        districtMenu: false,
        areaMenu: false,
        courtMenu: false,
        courtChoice: '',
        courtOther: '',
        caseNumber: old.case_number || '',
        caseYear: String(old.case_year || new Date().getFullYear()),
        caseTypeId: old.case_type_other ? 'other' : String(old.case_type_id || ''),
        caseTypeOther: old.case_type_other || '',
        courtType: old.court_type || '',
        supremeCourt: old.court_type === 'supreme' && old.court ? old.court : 'Supreme Court of India',
        highCourt: old.court_type === 'high' && old.court ? old.court : 'Tamil Nadu High Court',
        p1Role: old.p1 || 'Petitioner',
        p2Role: old.p2 || 'Respondent',
        petitioners: Array.isArray(old.petitioners) && old.petitioners.length ? old.petitioners : [''],
        respondents: Array.isArray(old.respondents) && old.respondents.length ? old.respondents : [''],
        side1Parties: (Array.isArray(config.side1Parties) && config.side1Parties.length
            ? config.side1Parties
            : [{ name: '', phone: '' }]
        ).map((party) => ({
            name: String(party?.name || ''),
            phone: String(party?.phone || ''),
        })),
        side2Parties: (Array.isArray(config.side2Parties) && config.side2Parties.length
            ? config.side2Parties
            : [{ name: '', phone: '' }]
        ).map((party) => ({
            name: String(party?.name || ''),
            phone: String(party?.phone || ''),
        })),
        counsel: Array.isArray(old.counsel) ? old.counsel.filter((name) => String(name || '').trim() !== '') : [],
        editOpen: config.modal === 'edit-case',
        edit: config.edit || { id: '', title: '', court: '', mode: 'personal' },
        eventOpen: config.modal === 'event',
        docOpen: config.modal === 'document',
        eventForm: config.event || {
            id: '',
            date: config.today,
            title: '',
            description: '',
            isHearing: false,
            fileLabel: 'No file',
        },
        docName: old.doc_name || '',
        docFolder: old.doc_folder || 'Pleadings',
        templateOpen: config.modal === 'template',
        templateTitle: old.template_title || '',
        viewerOpen: false,
        viewer: { name: '', url: '' },
        editingHearing: false,
        activeTemplateId: config.templateId || null,
        eventHaystacks: config.eventHaystacks || [],
        documentHaystacks: config.documentHaystacks || [],
        init() {
            this.applyTheme();
            this.syncCourtChoice();
            if (this.courtType === 'supreme' || this.courtType === 'high') {
                this.applyCourtType();
            }
            if (config.modal === 'event') {
                this.tab = 'Timeline';
            }
            if (config.modal === 'document') {
                this.tab = 'Documents';
            }
        },
        openDocument() {
            this.docName = '';
            this.docFolder = 'Pleadings';
            this.docOpen = true;
        },
        applyTheme() {
            this.theme = 'light';
            localStorage.setItem('casebook-theme', 'light');
            document.documentElement.classList.remove('dark');
        },
        addPartyRow(side) {
            const rows = side === 1 ? this.side1Parties : this.side2Parties;
            rows.push({ name: '', phone: '' });
        },
        removePartyRow(side, index) {
            const rows = side === 1 ? this.side1Parties : this.side2Parties;
            if (rows.length <= 1) {
                rows[0] = { name: '', phone: '' };
                return;
            }
            rows.splice(index, 1);
        },
        matches(haystack) {
            const query = this.searchSidebar.trim().toLowerCase();
            return query === '' || (haystack || '').toLowerCase().includes(query);
        },
        matchesMain(haystack) {
            const query = this.searchMain.trim().toLowerCase();
            return query === '' || (haystack || '').toLowerCase().includes(query);
        },
        hasVisible(list) {
            return (list || []).some((item) => this.matchesMain(item));
        },
        stateDistricts() {
            return (this.locations.find((item) => item.name === this.state) || {}).districts || [];
        },
        districtAreas() {
            return (this.stateDistricts().find((item) => item.name === this.district) || {}).areas || [];
        },
        courtReady() {
            if (this.district === '') {
                return false;
            }
            return this.districtAreas().length === 0 || this.area !== '';
        },
        stateCourts() {
            const district = this.stateDistricts().find((item) => item.name === this.district) || {};
            const base = district.courts || [];
            const areas = district.areas || [];
            if (areas.length === 0) {
                return base;
            }
            const area = areas.find((item) => item.name === this.area);
            if (!area) {
                return [];
            }
            return base.concat(area.courts || []);
        },
        filteredStates() {
            const query = this.stateQuery.trim().toLowerCase();
            return this.locations.filter((item) => query === '' || item.name.toLowerCase().includes(query));
        },
        highDistricts() {
            if (!this.isTamilNadu(this.state)) {
                return [];
            }
            return this.stateDistricts().filter((item) => item.court_type === 'high');
        },
        filteredDistricts() {
            const query = this.districtQuery.trim().toLowerCase();
            return this.stateDistricts().filter((item) => query === '' || item.name.toLowerCase().includes(query));
        },
        filteredAreas() {
            const query = this.areaQuery.trim().toLowerCase();
            return this.districtAreas().filter((item) => query === '' || item.name.toLowerCase().includes(query));
        },
        filteredCourts() {
            const query = this.courtQuery.trim().toLowerCase();
            const selected = (this.courtChoice || '').trim().toLowerCase();
            const searching = query !== '' && query !== selected;
            const names = this.stateCourts().filter((name) => {
                return name.toLowerCase() !== 'other' && (!searching || name.toLowerCase().includes(query));
            });
            names.push('Other');
            return names;
        },
        isTamilNadu(value) {
            return String(value || '').toLowerCase().replace(/[^a-z]/g, '') === 'tamilnadu';
        },
        courtValue() {
            if (this.courtType === 'supreme') {
                return (this.supremeCourt || '').trim();
            }
            if (this.courtType === 'high') {
                return (this.highCourt || '').trim();
            }
            if (this.courtChoice === 'Other') {
                return (this.courtOther || '').trim();
            }
            return this.courtChoice || '';
        },
        caseTypesForCourt() {
            return this.caseTypes.filter((type) => type.court_type === this.courtType);
        },
        fillCaseTypes(select) {
            const current = String(this.caseTypeId || '');
            const types = this.caseTypesForCourt();
            const escape = (value) => String(value).replace(/[&<>"']/g, (char) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            }[char]));
            select.innerHTML = '<option value="">Select case type</option>' + types.map((type) => {
                return `<option value="${escape(type.id)}">${escape(type.label)}</option>`;
            }).join('') + '<option value="other">Other</option>';
            const allowed = current === 'other' || types.some((type) => String(type.id) === current);
            select.value = allowed ? current : '';
            if (!allowed) {
                this.caseTypeId = '';
            }
        },
        syncCaseType() {
            if (this.caseTypeId === 'other') {
                return;
            }
            const allowed = this.caseTypesForCourt().some((type) => String(type.id) === String(this.caseTypeId));
            if (!allowed) {
                this.caseTypeId = '';
            }
        },
        filteredOffices(query = '', list = null) {
            const needle = String(query || '').trim().toLowerCase();
            const source = Array.isArray(list) ? list : (this.offices || []);
            return source.filter((office) => {
                if (needle === '') {
                    return true;
                }
                const hay = [
                    office.label,
                    office.name,
                    office.city,
                    office.address,
                ].filter(Boolean).join(' ').toLowerCase();
                return hay.includes(needle);
            });
        },
        officeLabel(id, list = null) {
            const source = Array.isArray(list) ? list : (this.offices || []);
            const office = source.find((item) => Number(item.id) === Number(id));
            return office ? (office.label || office.name) : String(id);
        },
        shareOfficeLabel(id) {
            return this.officeLabel(id, this.shareOffices);
        },
        filteredShareOffices(query = '') {
            return this.filteredOffices(query, this.shareOffices);
        },
        toggleOfficeId(target, id) {
            const value = Number(id);
            const list = Array.isArray(this[target]) ? this[target] : [];
            if (list.includes(value)) {
                this[target] = list.filter((item) => item !== value);
            } else {
                this[target] = [...list, value];
            }
        },
        step1Ready() {
            if (this.courtType === '') {
                return false;
            }
            if (this.requiresJoinedOffice && !this.joinedOfficeId) {
                return false;
            }
            return true;
        },
        step2Ready() {
            if (this.caseTypeId === '') {
                return false;
            }
            if (this.caseTypeId === 'other' && this.caseTypeOther.trim() === '') {
                return false;
            }
            if (this.courtType === 'high') {
                if (this.state === '' || this.courtValue().trim() === '') {
                    return false;
                }
                return !this.isTamilNadu(this.state) || this.district !== '';
            }
            return this.courtValue().trim() !== '';
        },
        stepReady() {
            return this.step2Ready();
        },
        goToCaseStep(step) {
            if (step === 2 && !this.step1Ready()) {
                return;
            }
            if (step === 3 && !this.step2Ready()) {
                return;
            }

            this.modalStep = step;
            this.$nextTick(() => {
                const body = this.$refs.newCaseBody;
                if (body) {
                    body.scrollTop = 0;
                }
                if (step === 3) {
                    document.getElementById('new-case-number')?.focus({ preventScroll: true });
                }
            });
        },
        applyCourtType() {
            if (this.courtType === 'supreme') {
                this.state = '';
                this.district = '';
                this.area = '';
                this.stateQuery = '';
                this.districtQuery = '';
                this.stateMenu = false;
                this.districtMenu = false;
                this.areaMenu = false;
                this.courtMenu = false;
                this.courtChoice = '';
                this.courtQuery = '';
                this.courtOther = '';
                if ((this.supremeCourt || '').trim() === '') {
                    this.supremeCourt = 'Supreme Court of India';
                }
                this.syncCaseType();
                return;
            }
            if (this.courtType === 'high') {
                this.area = '';
                this.areaQuery = '';
                this.areaMenu = false;
                this.stateMenu = false;
                this.courtMenu = false;
                this.courtChoice = '';
                this.courtQuery = '';
                this.courtOther = '';
                if (!this.isTamilNadu(this.state)) {
                    this.district = '';
                    this.districtQuery = '';
                } else {
                    const highNames = this.highDistricts().map((item) => item.name);
                    if (!highNames.includes(this.district)) {
                        this.district = '';
                        this.districtQuery = '';
                    }
                    if ((this.highCourt || '').trim() === '') {
                        this.highCourt = 'Tamil Nadu High Court';
                    }
                }
            }
            this.syncCaseType();
        },
        chooseState(name) {
            this.state = name;
            this.stateQuery = name;
            this.stateMenu = false;
            this.selectState();
            this.districtQuery = '';
            this.courtQuery = '';
            if (this.courtType === 'high' && this.isTamilNadu(name) && (this.highCourt || '').trim() === '') {
                this.highCourt = 'Tamil Nadu High Court';
            }
        },
        chooseDistrict(name) {
            this.district = name;
            this.districtQuery = name;
            this.districtMenu = false;
            this.selectDistrict();
            this.areaQuery = '';
            this.courtQuery = '';
        },
        chooseArea(name) {
            this.area = name;
            this.areaQuery = name;
            this.areaMenu = false;
            this.selectArea();
            this.courtQuery = '';
        },
        chooseCourt(name) {
            this.courtChoice = name;
            this.courtQuery = name;
            this.courtMenu = false;
            if (name !== 'Other') {
                this.courtOther = '';
            }
        },
        selectState() {
            this.district = '';
            this.area = '';
            this.courtChoice = '';
            this.courtOther = '';
        },
        selectDistrict() {
            this.area = '';
            this.courtChoice = '';
            this.courtOther = '';
        },
        selectArea() {
            this.courtChoice = '';
            this.courtOther = '';
        },
        syncCourtChoice() {
            const saved = (old.court || '').trim();
            const courts = this.stateCourts();
            const listed = courts.some((name) => name.toLowerCase() === saved.toLowerCase());
            if (saved !== '' && !listed) {
                this.courtChoice = 'Other';
                this.courtQuery = 'Other';
                this.courtOther = saved.toLowerCase() === 'other' ? '' : saved;
                return;
            }
            this.courtChoice = saved;
            this.courtQuery = saved;
            this.courtOther = '';
        },
        openNewCase() {
            this.petitioners = [''];
            this.respondents = [''];
            this.state = '';
            this.district = '';
            this.area = '';
            this.stateQuery = '';
            this.districtQuery = '';
            this.areaQuery = '';
            this.courtQuery = '';
            this.stateMenu = false;
            this.districtMenu = false;
            this.areaMenu = false;
            this.courtMenu = false;
            this.courtChoice = '';
            this.courtOther = '';
            this.caseNumber = '';
            this.caseYear = String(new Date().getFullYear());
            this.p1Role = 'Petitioner';
            this.p2Role = 'Respondent';
            this.courtType = '';
            this.supremeCourt = 'Supreme Court of India';
            this.caseTypeId = '';
            this.modalStep = 1;
            this.newCaseOpen = true;
            this.topMenuOpen = false;
        },
        openEdit(caseData) {
            this.edit = {
                id: caseData.id,
                title: caseData.title,
                court: caseData.court,
                mode: caseData.mode || 'personal',
            };
            this.editOpen = true;
            this.sidebarMenu = null;
            this.centerMenuOpen = false;
            this.topMenuOpen = false;
        },
        openEvent(data) {
            this.eventForm = {
                id: data?.id || '',
                date: data?.date || config.today,
                title: data?.title || '',
                description: data?.description || '',
                isHearing: !!data?.isHearing,
                fileLabel: data?.fileName || 'No file',
            };
            this.eventOpen = true;
            this.eventMenu = null;
            this.$nextTick(() => {
                if (this.$refs.eventFile) {
                    this.$refs.eventFile.value = '';
                }
            });
        },
        openViewer(name, url) {
            this.viewer = { name: name || '', url: url || '' };
            this.viewerOpen = true;
        },
        caseUrl(base) {
            return base + (base.includes('?') ? '&' : '?') + 'tab=' + encodeURIComponent(this.tab);
        },
        counselChoices() {
            const names = [...this.petitioners, ...this.respondents]
                .map((name) => String(name || '').trim())
                .filter((name) => name !== '');
            return [...new Set(names)];
        },
        toggleCounsel(name) {
            if (this.counsel.includes(name)) {
                this.counsel = this.counsel.filter((item) => item !== name);
                return;
            }
            this.counsel = [...this.counsel, name];
        },
        selectedCounsel() {
            const choices = this.counselChoices();
            return this.counsel.filter((name) => choices.includes(name));
        },
    };
};

window.Alpine = Alpine;
Alpine.start();

window.casebookShowLoading = function () {
    document.getElementById('casebook-loading')?.classList.add('is-on');
};

window.casebookHideLoading = function () {
    document.getElementById('casebook-loading')?.classList.remove('is-on');
};

window.casebookMarkButton = function (button) {
    if (!button || button.classList.contains('is-loading')) {
        return;
    }

    button.classList.add('is-loading');
    if ('disabled' in button) {
        button.disabled = true;
    }

    if (!button.querySelector('.casebook-btn-label')) {
        const label = document.createElement('span');
        label.className = 'casebook-btn-label';
        while (button.firstChild) {
            label.appendChild(button.firstChild);
        }
        button.appendChild(label);
    }

    if (!button.querySelector('.casebook-btn-spin')) {
        const spin = document.createElement('span');
        spin.className = 'casebook-spinner casebook-btn-spin';
        button.appendChild(spin);
    }
};

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    if (form.dataset.casebookLoading === '1') {
        event.preventDefault();
        return;
    }

    const submitter = event.submitter instanceof HTMLElement
        ? event.submitter
        : form.querySelector('button[type="submit"], input[type="submit"]');

    queueMicrotask(() => {
        if (event.defaultPrevented) {
            return;
        }

        form.dataset.casebookLoading = '1';
        window.casebookMarkButton(submitter);
        window.casebookShowLoading();
    });
}, true);

document.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }
    if (link.target === '_blank' || link.hasAttribute('download')) {
        return;
    }

    const href = link.getAttribute('href') || '';
    if (href === '' || href.startsWith('#') || href.startsWith('javascript:')) {
        return;
    }

    try {
        const url = new URL(link.href, window.location.origin);
        if (url.origin !== window.location.origin) {
            return;
        }
    } catch (error) {
        return;
    }

    window.casebookMarkButton(link);
    window.casebookShowLoading();
}, true);
