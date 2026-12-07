import 'package:file_picker/file_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../app_state.dart';
import '../models.dart';
import '../theme.dart';
import 'chrome.dart';

const supremeCourtName = 'Supreme Court of India';

Future<CaseDetail?> openNewCase(BuildContext context, AppState state) async {
  await state.refreshUser();
  if (!context.mounted) {
    return null;
  }
  return Navigator.of(context).push<CaseDetail>(
    MaterialPageRoute(builder: (_) => NewCasePage(state: state)),
  );
}

class NewCasePage extends StatefulWidget {
  const NewCasePage({super.key, required this.state, this.caseFile});

  final AppState state;
  final CaseDetail? caseFile;

  @override
  State<NewCasePage> createState() => _NewCasePageState();
}

class _NewCasePageState extends State<NewCasePage> {
  int step = 1;
  String? error;

  @override
  void initState() {
    super.initState();
    if (_needsJoinedOffice && _joinedOfficeId == null) {
      error = 'Please join the office and create cases.';
    }
  }

  bool get _needsJoinedOffice =>
      (widget.caseFile == null
          ? _caseMode(widget.state.mode)
          : caseMode) ==
      'office';

  late String? selectedState = widget.caseFile?.state;
  late String? selectedDistrict = widget.caseFile?.district;
  late String? selectedArea = widget.caseFile?.area;
  late String? selectedCourt = widget.caseFile?.court;
  final courtOther = TextEditingController();
  final caseTypeOther = TextEditingController();
  bool caseTypeIsOther = false;
  late final highCourt = TextEditingController(
    text: widget.caseFile?.courtType == 'high'
        ? (widget.caseFile?.court.isNotEmpty == true
              ? widget.caseFile!.court
              : 'Tamil Nadu High Court')
        : 'Tamil Nadu High Court',
  );
  late final supremeCourt = TextEditingController(
    text: widget.caseFile?.courtType == 'supreme'
        ? (widget.caseFile?.court.isNotEmpty == true
              ? widget.caseFile!.court
              : supremeCourtName)
        : supremeCourtName,
  );
  late final supremeArea = TextEditingController(
    text: widget.caseFile?.courtType == 'supreme'
        ? (widget.caseFile?.area ?? '')
        : '',
  );
  late final number = TextEditingController(
    text: widget.caseFile?.caseNumber ?? '',
  );
  late final year = TextEditingController(
    text: widget.caseFile?.caseYear ?? DateTime.now().year.toString(),
  );
  final hearing = TextEditingController();
  late final phone = TextEditingController(
    text: widget.caseFile?.clientPhone ?? '',
  );
  late String role1 = _knownRole(
    widget.caseFile?.party1Role,
    widget.state.workspace?.party1Roles ?? {},
    'Petitioner',
  );
  late String role2 = _knownRole(
    widget.caseFile?.party2Role,
    widget.state.workspace?.party2Roles ?? {},
    'Respondent',
  );
  late String caseMode = _caseMode(widget.caseFile?.mode ?? widget.state.mode);
  late int? caseTypeId = widget.caseFile?.caseTypeId;
  late String? courtType = widget.caseFile?.courtType;
  late final Set<String> selectedCounsel = {
    for (final name in widget.caseFile?.counsel ?? const <String>[]) name,
  };
  late final petitioners = _partyFields(1);
  late final respondents = _partyFields(2);
  bool busy = false;

  @override
  void dispose() {
    for (final controller in [
      courtOther,
      caseTypeOther,
      highCourt,
      supremeCourt,
      supremeArea,
      number,
      year,
      hearing,
      phone,
      ...petitioners,
      ...respondents,
    ]) {
      controller.dispose();
    }
    super.dispose();
  }

  List<TextEditingController> _partyFields(int side) {
    final names = [
      for (final party in widget.caseFile?.parties ?? const <Party>[])
        if (party.side == side) party.name,
    ];
    if (names.isEmpty) {
      return [TextEditingController()];
    }
    return [for (final name in names) TextEditingController(text: name)];
  }

  String _caseMode(String? value) {
    return value == 'office' ? 'office' : 'personal';
  }

  String _knownRole(String? role, Map<String, String> roles, String fallback) {
    if (role != null && roles.containsKey(role)) {
      return role;
    }
    return roles.keys.firstOrNull ?? fallback;
  }

  String _savedTitle() {
    final built = [
      number.text.trim(),
      year.text.trim(),
    ].where((part) => part.isNotEmpty).join('/');
    if (built.isNotEmpty) {
      return built;
    }
    return widget.caseFile?.title ?? 'Untitled Case';
  }

  int? get _joinedOfficeId => widget.state.user?.joinedOfficeId;

  Future<void> create() async {
    final editing = widget.caseFile;
    final inOfficeMode =
        (editing == null ? _caseMode(widget.state.mode) : caseMode) == 'office';
    if (inOfficeMode && _joinedOfficeId == null) {
      setState(() => error = 'Please join the office and create cases.');
      return;
    }
    if (number.text.trim().isEmpty) {
      setState(() => error = 'Case number is required.');
      return;
    }
    if (!petitioners.any((item) => item.text.trim().isNotEmpty)) {
      setState(() => error = 'A petitioner name is required.');
      return;
    }
    if (!respondents.any((item) => item.text.trim().isNotEmpty)) {
      setState(() => error = 'A respondent name is required.');
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    final payload = {
      'state': courtType == 'supreme' ? '' : (selectedState ?? ''),
      'district': courtType == 'supreme' ? '' : (selectedDistrict ?? ''),
      'area': courtType == 'high'
          ? ''
          : (courtType == 'supreme'
                ? supremeArea.text.trim()
                : (selectedArea ?? '')),
      'court': _submittedCourt(),
      'client_phone': phone.text.trim(),
      if (caseTypeIsOther) 'case_type_other': caseTypeOther.text.trim(),
      if (!caseTypeIsOther && caseTypeId != null) 'case_type_id': caseTypeId,
      'office_id': inOfficeMode && _joinedOfficeId != null
          ? <int>[_joinedOfficeId!]
          : <int>[],
      if (courtType != null) 'court_type': courtType,
      'case_number': number.text,
      'case_year': year.text,
      if (editing == null && hearing.text.trim().isNotEmpty)
        'next_hearing': hearing.text.trim(),
      'party1_role': role1,
      'party2_role': role2,
      'mode': editing == null ? _caseMode(widget.state.mode) : caseMode,
      'counsel': _partyNames().where(selectedCounsel.contains).toList(),
      'petitioners': petitioners.map((item) => item.text).toList(),
      'respondents': respondents.map((item) => item.text).toList(),
    };
    try {
      if (editing == null) {
        final created = await widget.state.createCase(payload);
        if (mounted) {
          Navigator.pop(context, created);
        }
      } else {
        await widget.state.updateCase(editing.id, {
          ...payload,
          'title': _savedTitle(),
        });
        if (mounted) {
          Navigator.pop(context);
        }
      }
    } catch (failure) {
      setState(() => error = failure.toString());
    } finally {
      if (mounted) {
        setState(() => busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final roles1 = widget.state.workspace?.party1Roles ?? {};
    final roles2 = widget.state.workspace?.party2Roles ?? {};
    final places = widget.state.workspace?.locations ?? const <StatePlace>[];
    final types = (widget.state.workspace?.caseTypes ?? const <CaseKind>[])
        .where((type) => courtType != null && type.courtType == courtType)
        .toList();
    final districts = places
        .where((place) => place.name == selectedState)
        .expand((place) => place.districts)
        .toList();
    final highDistricts = districts
        .where((place) => place.courtType == 'high')
        .toList();
    final areas = districts
        .where((place) => place.name == selectedDistrict)
        .expand((place) => place.areas)
        .toList();
    final districtCourts = districts
        .where((place) => place.name == selectedDistrict)
        .expand((place) => place.courts);
    final courts = areas.isEmpty
        ? districtCourts.toList()
        : selectedArea == null
        ? <String>[]
        : [
            ...districtCourts,
            ...areas
                .where((place) => place.name == selectedArea)
                .expand((place) => place.courts),
          ];

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        title: Text(
          widget.caseFile == null
              ? 'Create New Case · Step $step of 3'
              : 'Edit Case · Step $step of 3',
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          if (error != null)
            Text(error!, style: const TextStyle(color: Color(0xFFDC2626))),
          if (step == 1) ...[
            if (_needsJoinedOffice && _joinedOfficeId == null) ...[
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFFEF2F2),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0xFFFECACA)),
                ),
                child: const Text(
                  'Please join the office and create cases.',
                  style: TextStyle(
                    color: Color(0xFFDC2626),
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              const SizedBox(height: 12),
            ],
            const Text(
              'Court type *',
              style: TextStyle(
                color: casebookMuted,
                fontSize: 12,
                fontWeight: FontWeight.w700,
              ),
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                for (final item in const [
                  ('high', 'High court'),
                  ('district', 'District'),
                  ('supreme', 'Supreme court'),
                ])
                  Expanded(
                    child: Padding(
                      padding: EdgeInsets.only(right: item.$1 == 'supreme' ? 0 : 8),
                      child: Material(
                        color: courtType == item.$1
                            ? const Color(0xFFF4F0FC)
                            : Colors.white,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12),
                          side: BorderSide(
                            color: courtType == item.$1
                                ? casebookPurple
                                : casebookLine,
                          ),
                        ),
                        child: InkWell(
                          onTap: () => _chooseCourtType(item.$1),
                          borderRadius: BorderRadius.circular(12),
                          child: Padding(
                            padding: const EdgeInsets.symmetric(
                              vertical: 14,
                              horizontal: 4,
                            ),
                            child: Text(
                              item.$2,
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                color: courtType == item.$1
                                    ? casebookPurple
                                    : casebookText,
                                fontSize: 13,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: busy
                  ? null
                  : () {
                      final needsOffice =
                          (widget.caseFile == null
                              ? _caseMode(widget.state.mode)
                              : caseMode) ==
                          'office';
                      if (needsOffice && _joinedOfficeId == null) {
                        setState(
                          () => error =
                              'Please join the office and create cases.',
                        );
                        return;
                      }
                      if (courtType == null) {
                        setState(() => error = 'Court type is required.');
                        return;
                      }
                      setState(() {
                        error = null;
                        step = 2;
                      });
                    },
              child: const Text('Next'),
            ),
          ] else if (step == 2) ...[
            if (courtType == null)
              TextField(
                enabled: false,
                decoration: casebookField(
                  'Case type',
                  hint: 'Select court type first',
                ),
              )
            else ...[
              DropdownButtonFormField<int>(
                key: ValueKey('$courtType-$caseTypeIsOther'),
                initialValue: caseTypeIsOther
                    ? -1
                    : (types.any((type) => type.id == caseTypeId)
                          ? caseTypeId
                          : null),
                decoration: casebookField('Case type'),
                items: [
                  for (final type in types)
                    DropdownMenuItem(value: type.id, child: Text(type.label)),
                  const DropdownMenuItem(value: -1, child: Text('Other')),
                ],
                onChanged: (value) => setState(() {
                  if (value == -1) {
                    caseTypeIsOther = true;
                    caseTypeId = null;
                  } else {
                    caseTypeIsOther = false;
                    caseTypeId = value;
                  }
                }),
              ),
              if (caseTypeIsOther) ...[
                const SizedBox(height: 12),
                TextField(
                  controller: caseTypeOther,
                  decoration: casebookField(
                    'Other case type',
                    hint: 'Enter the case type',
                  ),
                ),
              ],
            ],
            if (courtType == 'supreme') ...[
              const SizedBox(height: 12),
              TextField(
                controller: supremeCourt,
                decoration: casebookField('Court name *'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: supremeArea,
                decoration: casebookField(
                  'Area',
                  hint: 'Enter area name',
                ),
              ),
            ] else if (courtType == 'high') ...[
              const SizedBox(height: 12),
              SearchChoice(
                label: 'State',
                value: selectedState,
                hint: 'Search state',
                options: [for (final place in places) place.name],
                onChanged: (value) {
                  setState(() {
                    selectedState = value;
                    selectedDistrict = null;
                    selectedArea = null;
                    selectedCourt = null;
                    courtOther.clear();
                    if (_isTamilNadu(value) && highCourt.text.trim().isEmpty) {
                      highCourt.text = 'Tamil Nadu High Court';
                    }
                  });
                },
              ),
              if (_isTamilNadu(selectedState)) ...[
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  key: ValueKey(
                    'high-district-${highDistricts.map((place) => place.name).join('|')}',
                  ),
                  initialValue: highDistricts.any((place) => place.name == selectedDistrict)
                      ? selectedDistrict
                      : null,
                  decoration: casebookField('District'),
                  items: [
                    for (final place in highDistricts)
                      DropdownMenuItem(value: place.name, child: Text(place.name)),
                  ],
                  onChanged: (value) => setState(() {
                    selectedDistrict = value;
                    selectedArea = null;
                    selectedCourt = null;
                    courtOther.clear();
                  }),
                ),
              ],
              const SizedBox(height: 12),
              TextField(
                controller: highCourt,
                decoration: casebookField('Court name *'),
              ),
            ] else if (courtType == 'district') ...[
              const SizedBox(height: 12),
              SearchChoice(
                label: 'State',
                value: selectedState,
                hint: 'Search state',
                options: [for (final place in places) place.name],
                onChanged: (value) {
                  setState(() {
                    selectedState = value;
                    selectedDistrict = null;
                    selectedArea = null;
                    selectedCourt = null;
                    courtOther.clear();
                  });
                },
              ),
              const SizedBox(height: 12),
              SearchChoice(
                label: 'District',
                value: selectedDistrict,
                hint: 'Search district',
                enabled: selectedState != null,
                options: [for (final place in districts) place.name],
                onChanged: (value) {
                  setState(() {
                    selectedDistrict = value;
                    selectedArea = null;
                    selectedCourt = null;
                    courtOther.clear();
                  });
                },
              ),
              const SizedBox(height: 12),
              SearchChoice(
                label: 'Area',
                value: selectedArea,
                hint: areas.isEmpty ? 'No areas for this city' : 'Search area',
                enabled: areas.isNotEmpty,
                options: [for (final place in areas) place.name],
                onChanged: (value) {
                  setState(() {
                    selectedArea = value;
                    selectedCourt = null;
                    courtOther.clear();
                  });
                },
              ),
              const SizedBox(height: 12),
              SearchChoice(
                label: 'Court name *',
                value: selectedCourt,
                hint: 'Enter new court or search court',
                enabled: selectedDistrict != null &&
                    (areas.isEmpty || selectedArea != null),
                options: courts
                    .where((name) => name.toLowerCase() != 'other')
                    .toList(),
                pinned: 'Other',
                onChanged: (value) => setState(() {
                  selectedCourt = value;
                  if (value != 'Other') {
                    courtOther.clear();
                  }
                }),
              ),
              if (selectedCourt == 'Other') ...[
                const SizedBox(height: 12),
                TextField(
                  controller: courtOther,
                  decoration: casebookField(
                    'New court',
                    hint: 'Enter the court name',
                  ),
                ),
              ],
            ],
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed: busy
                        ? null
                        : () => setState(() {
                              error = null;
                              step = 1;
                            }),
                    child: const Text('Back'),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: FilledButton(
                    onPressed: busy
                        ? null
                        : () {
                            final supreme = courtType == 'supreme';
                            final high = courtType == 'high';
                            if ((!caseTypeIsOther && caseTypeId == null) ||
                                (caseTypeIsOther &&
                                    caseTypeOther.text.trim().isEmpty)) {
                              setState(() => error = 'Case type is required.');
                              return;
                            }
                            if (supreme && supremeCourt.text.trim().isEmpty) {
                              setState(() => error = 'Court is required.');
                              return;
                            }
                            if (high &&
                                (selectedState == null ||
                                    highCourt.text.trim().isEmpty)) {
                              setState(
                                () => error = 'State and court are required.',
                              );
                              return;
                            }
                            if (high &&
                                _isTamilNadu(selectedState) &&
                                selectedDistrict == null) {
                              setState(() => error = 'District is required.');
                              return;
                            }
                            if (!supreme &&
                                !high &&
                                (selectedState == null ||
                                    selectedDistrict == null ||
                                    (areas.isNotEmpty && selectedArea == null) ||
                                    _courtName().isEmpty)) {
                              setState(
                                () => error =
                                    areas.isNotEmpty && selectedArea == null
                                    ? 'State, district, area, and court are required.'
                                    : 'State, district, and court are required.',
                              );
                              return;
                            }
                            setState(() {
                              error = null;
                              step = 3;
                            });
                          },
                    child: const Text('Next'),
                  ),
                ),
              ],
            ),
          ] else ...[
            TextButton(
              onPressed: busy
                  ? null
                  : () => setState(() {
                        error = null;
                        step = 2;
                      }),
              child: const Text('Back'),
            ),
            const SizedBox(height: 8),
            if (widget.caseFile != null) ...[
              DropdownButtonFormField<String>(
                initialValue: caseMode,
                decoration: casebookField('Mode'),
                items: const [
                  DropdownMenuItem(value: 'personal', child: Text('Personal')),
                  DropdownMenuItem(value: 'office', child: Text('Office')),
                ],
                onChanged: (value) {
                  if (value != null) {
                    setState(() => caseMode = value);
                  }
                },
              ),
              const SizedBox(height: 12),
            ],
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(
                  child: TextField(
                    controller: number,
                    decoration: casebookField('Case number *'),
                  ),
                ),
                const Padding(
                  padding: EdgeInsets.only(left: 8, right: 8, bottom: 14),
                  child: Text(
                    '/',
                    style: TextStyle(
                      color: casebookMuted,
                      fontSize: 20,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                SizedBox(
                  width: 88,
                  child: TextField(
                    controller: year,
                    keyboardType: TextInputType.number,
                    decoration: casebookField('Year'),
                  ),
                ),
              ],
            ),
            if (widget.caseFile == null) ...[
              const SizedBox(height: 12),
              TextField(
                controller: hearing,
                readOnly: true,
                decoration: casebookField('Next hearing date'),
                onTap: _pickHearing,
              ),
            ],
            const SizedBox(height: 12),
            TextField(
              controller: phone,
              keyboardType: TextInputType.phone,
              decoration: casebookField('Client phone number'),
            ),
            const SizedBox(height: 12),
            _dropdown(
              'Side 1 role',
              roles1,
              role1,
              (value) => setState(() => role1 = value),
            ),
            for (var index = 0; index < petitioners.length; index++)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: TextField(
                  controller: petitioners[index],
                  onChanged: (_) => setState(() {}),
                  decoration: casebookField(
                    index == 0 ? 'Petitioner *' : 'Petitioner ${index + 1}',
                  ),
                ),
              ),
            TextButton(
              onPressed: () =>
                  setState(() => petitioners.add(TextEditingController())),
              child: const Text('Add petitioner'),
            ),
            _dropdown(
              'Side 2 role',
              roles2,
              role2,
              (value) => setState(() => role2 = value),
            ),
            for (var index = 0; index < respondents.length; index++)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: TextField(
                  controller: respondents[index],
                  onChanged: (_) => setState(() {}),
                  decoration: casebookField(
                    index == 0 ? 'Respondent *' : 'Respondent ${index + 1}',
                  ),
                ),
              ),
            TextButton(
              onPressed: () =>
                  setState(() => respondents.add(TextEditingController())),
              child: const Text('Add respondent'),
            ),
            const SizedBox(height: 8),
            const Text(
              'Counsel',
              style: TextStyle(
                color: casebookText,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
            const SizedBox(height: 8),
            if (_partyNames().isEmpty)
              const Text(
                'Enter party names to assign counsel.',
                style: TextStyle(color: casebookMuted, fontSize: 13),
              )
            else
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final name in _partyNames())
                    GestureDetector(
                      onTap: () => setState(() {
                        if (!selectedCounsel.add(name)) {
                          selectedCounsel.remove(name);
                        }
                      }),
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 10,
                          vertical: 6,
                        ),
                        decoration: BoxDecoration(
                          color: selectedCounsel.contains(name)
                              ? casebookBlue
                              : const Color(0xFFF3F4F6),
                          borderRadius: BorderRadius.circular(4),
                          border: Border.all(
                            color: selectedCounsel.contains(name)
                                ? casebookBlue
                                : const Color(0xFFE5E7EB),
                          ),
                        ),
                        child: Text(
                          name,
                          style: TextStyle(
                            color: selectedCounsel.contains(name)
                                ? Colors.white
                                : casebookText,
                            fontSize: 13,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            const SizedBox(height: 16),
            CasebookSubmitButton(
              label: widget.caseFile == null ? 'Create Case' : 'Save Changes',
              busy: busy,
              onPressed: create,
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _pickHearing() async {
    final initial = DateTime.tryParse(hearing.text) ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(2000),
      lastDate: DateTime(2100),
    );
    if (picked == null) {
      return;
    }
    final month = picked.month.toString().padLeft(2, '0');
    final day = picked.day.toString().padLeft(2, '0');
    setState(() => hearing.text = '${picked.year}-$month-$day');
  }

  List<String> _partyNames() {
    final names = <String>[];
    for (final controller in [...petitioners, ...respondents]) {
      final name = controller.text.trim();
      if (name.isNotEmpty && !names.contains(name)) {
        names.add(name);
      }
    }
    return names;
  }

  void _chooseCourtType(String value) {
    setState(() {
      courtType = value;
      final allowed = widget.state.workspace?.caseTypes
          .where((type) => type.courtType == value)
          .map((type) => type.id);
      if (!caseTypeIsOther &&
          caseTypeId != null &&
          (allowed == null || !allowed.contains(caseTypeId))) {
        caseTypeId = null;
      }
      if (value == 'supreme') {
        selectedState = null;
        selectedDistrict = null;
        selectedArea = null;
        selectedCourt = null;
        courtOther.clear();
        if (supremeCourt.text.trim().isEmpty) {
          supremeCourt.text = supremeCourtName;
        }
      } else if (value == 'high') {
        selectedArea = null;
        selectedCourt = null;
        courtOther.clear();
        if (!_isTamilNadu(selectedState)) {
          selectedDistrict = null;
        } else {
          final names = (widget.state.workspace?.locations ?? const <StatePlace>[])
              .where((place) => place.name == selectedState)
              .expand((place) => place.districts)
              .where((place) => place.courtType == 'high')
              .map((place) => place.name);
          if (!names.contains(selectedDistrict)) {
            selectedDistrict = null;
          }
          if (highCourt.text.trim().isEmpty) {
            highCourt.text = 'Tamil Nadu High Court';
          }
        }
      }
    });
  }

  bool _isTamilNadu(String? value) {
    final normalized = (value ?? '').toLowerCase().replaceAll(RegExp(r'[^a-z]'), '');
    return normalized == 'tamilnadu';
  }

  String _courtName() {
    if (selectedCourt == 'Other') {
      return courtOther.text.trim();
    }
    return selectedCourt ?? '';
  }

  String _submittedCourt() {
    if (courtType == 'supreme') {
      final name = supremeCourt.text.trim();
      return name.isEmpty ? supremeCourtName : name;
    }
    if (courtType == 'high') {
      final name = highCourt.text.trim();
      return name.isEmpty ? 'Tamil Nadu High Court' : name;
    }
    return _courtName();
  }

  Widget _dropdown(
    String label,
    Map<String, String> roles,
    String value,
    ValueChanged<String> onChanged,
  ) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DropdownButtonFormField<String>(
        initialValue: value,
        decoration: casebookField(label),
        items: [
          for (final role in roles.keys)
            DropdownMenuItem(value: role, child: Text(role)),
        ],
        onChanged: (next) {
          if (next != null) {
            onChanged(next);
          }
        },
      ),
    );
  }
}

Future<void> editCase(BuildContext context, AppState state, CaseDetail item) {
  return Navigator.of(context).push(
    MaterialPageRoute(
      builder: (_) => NewCasePage(state: state, caseFile: item),
    ),
  );
}

Future<bool> confirmCaseDelete(BuildContext context, String title) async {
  final result = await showDialog<bool>(
    context: context,
    barrierColor: const Color(0x99000000),
    builder: (context) => Dialog(
      backgroundColor: Colors.white,
      insetPadding: const EdgeInsets.symmetric(horizontal: 28),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(24, 28, 24, 20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 56,
              height: 56,
              decoration: const BoxDecoration(
                color: Color(0xFFFEE2E2),
                shape: BoxShape.circle,
              ),
              child: const Icon(Icons.delete_outline, color: Color(0xFFDC2626)),
            ),
            const SizedBox(height: 16),
            const Text(
              'Delete this case?',
              textAlign: TextAlign.center,
              style: TextStyle(
                color: casebookText,
                fontSize: 20,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 10),
            Text(
              title,
              textAlign: TextAlign.center,
              style: const TextStyle(
                color: casebookText,
                fontWeight: FontWeight.w700,
              ),
            ),
            const SizedBox(height: 8),
            const Text(
              'This case will be removed from your lists.',
              textAlign: TextAlign.center,
              style: TextStyle(color: casebookMuted, height: 1.4),
            ),
            const SizedBox(height: 22),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed: () => Navigator.pop(context, false),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: casebookText,
                      side: const BorderSide(color: casebookLine),
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      shape: const StadiumBorder(),
                    ),
                    child: const Text('Cancel'),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: FilledButton(
                    onPressed: () => Navigator.pop(context, true),
                    style: FilledButton.styleFrom(
                      backgroundColor: const Color(0xFFDC2626),
                      foregroundColor: Colors.white,
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      shape: const StadiumBorder(),
                    ),
                    child: const Text('Delete case'),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    ),
  );
  return result ?? false;
}

Future<bool> confirmDelete(BuildContext context, String message) async {
  final result = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      backgroundColor: Colors.white,
      title: const Text('Delete'),
      content: Text(message),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context, false),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(context, true),
          child: const Text('Delete'),
        ),
      ],
    ),
  );
  return result ?? false;
}

Future<void> openEventForm(
  BuildContext context,
  AppState state,
  CaseDetail item, {
  CaseEvent? event,
}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    builder: (_) => _EventForm(state: state, item: item, event: event),
  );
}

class _EventForm extends StatefulWidget {
  const _EventForm({required this.state, required this.item, this.event});

  final AppState state;
  final CaseDetail item;
  final CaseEvent? event;

  @override
  State<_EventForm> createState() => _EventFormState();
}

class _EventFormState extends State<_EventForm> {
  late final title = TextEditingController(text: widget.event?.title ?? '');
  late final notes = TextEditingController(
    text: widget.event?.description ?? '',
  );
  late DateTime date =
      DateTime.tryParse(widget.event?.date ?? '') ?? DateTime.now();
  late bool hearing = widget.event?.isHearing ?? false;
  List<int>? bytes;
  String? filename;
  bool busy = false;

  @override
  void dispose() {
    title.dispose();
    notes.dispose();
    super.dispose();
  }

  Future<void> _pickFile() async {
    final picked = await FilePicker.pickFiles();
    if (picked.isEmpty) {
      return;
    }
    final file = picked.first;
    final data = await file.readAsBytes();
    setState(() {
      bytes = data;
      filename = file.name;
    });
  }

  @override
  Widget build(BuildContext context) {
    final formatted =
        '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';
    return formSheet(
      context: context,
      title: widget.event == null ? 'Add Event' : 'Edit Event',
      busy: busy,
      onSave: () async {
        setState(() => busy = true);
        try {
          await widget.state.saveEvent(
            widget.item.id,
            {
              'event_date': formatted,
              'title': title.text,
              'description': notes.text,
              'is_hearing': hearing ? '1' : '0',
            },
            eventId: widget.event?.id,
            bytes: bytes,
            filename: filename,
          );
          if (context.mounted) {
            Navigator.pop(context);
          }
        } catch (error) {
          if (context.mounted) {
            ScaffoldMessenger.of(context)
                .showSnackBar(SnackBar(content: Text(error.toString())));
          }
        } finally {
          if (mounted) {
            setState(() => busy = false);
          }
        }
      },
      children: [
        formLabel('Date'),
        _TapField(
          text: formatted,
          onTap: () async {
            final picked = await showDatePicker(
              context: context,
              firstDate: DateTime(2000),
              lastDate: DateTime(2100),
              initialDate: date,
            );
            if (picked != null) {
              setState(() => date = picked);
            }
          },
        ),
        formLabel('Subject'),
        TextField(
          controller: title,
          decoration: const InputDecoration(hintText: 'e.g. Counter Filed'),
        ),
        formLabel('Notes'),
        TextField(
          controller: notes,
          minLines: 3,
          maxLines: 5,
          decoration: const InputDecoration(hintText: 'Event details...'),
        ),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          title: const Text('Hearing date'),
          value: hearing,
          onChanged: (value) => setState(() => hearing = value),
        ),
        _UploadButton(
          label:
              filename ?? widget.event?.fileName ?? 'Select Attached Document',
          onPressed: _pickFile,
        ),
        if (widget.event != null && widget.state.allows('EVENT', 'delete'))
          TextButton(
            onPressed: busy
                ? null
                : () async {
                    await widget.state.deleteEvent(
                      widget.item.id,
                      widget.event!.id,
                    );
                    if (context.mounted) {
                      Navigator.pop(context);
                    }
                  },
            child: const Text(
              'Delete event',
              style: TextStyle(color: casebookDanger),
            ),
          ),
      ],
    );
  }
}

Future<void> openDocumentForm(
  BuildContext context,
  AppState state,
  CaseDetail item,
) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    builder: (_) => _DocumentForm(state: state, item: item),
  );
}

class _DocumentForm extends StatefulWidget {
  const _DocumentForm({required this.state, required this.item});

  final AppState state;
  final CaseDetail item;

  @override
  State<_DocumentForm> createState() => _DocumentFormState();
}

class _DocumentFormState extends State<_DocumentForm> {
  final name = TextEditingController();
  late String folder = widget.state.workspace?.folders.first ?? 'Pleadings';
  List<int>? bytes;
  String? filename;
  bool busy = false;

  @override
  void dispose() {
    name.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final folders = widget.state.workspace?.folders ?? ['Pleadings'];
    return formSheet(
      context: context,
      title: 'Add Document',
      busy: busy,
      onSave: () async {
        setState(() => busy = true);
        try {
          await widget.state.saveDocument(
            widget.item.id,
            folder,
            name.text,
            bytes: bytes,
            filename: filename,
          );
          if (context.mounted) {
            Navigator.pop(context);
          }
        } catch (error) {
          if (context.mounted) {
            ScaffoldMessenger.of(context)
                .showSnackBar(SnackBar(content: Text(error.toString())));
          }
        } finally {
          if (mounted) {
            setState(() => busy = false);
          }
        }
      },
      children: [
        _UploadButton(
          label: filename == null
              ? 'Browse Files on Device'
              : 'Selected: $filename',
          onPressed: () async {
            final picked = await FilePicker.pickFiles();
            if (picked.isEmpty) {
              return;
            }
            final file = picked.first;
            final data = await file.readAsBytes();
            setState(() {
              bytes = data;
              filename = file.name;
              if (name.text.isEmpty) {
                name.text = file.name;
              }
            });
          },
        ),
        formLabel('Save As (Document Name)'),
        TextField(
          controller: name,
          decoration: const InputDecoration(hintText: 'e.g. Plaint.pdf'),
        ),
        formLabel('Folder'),
        DropdownButtonFormField<String>(
          initialValue: folder,
          items: [
            for (final item in folders)
              DropdownMenuItem(value: item, child: Text(item)),
          ],
          onChanged: (value) {
            if (value != null) {
              setState(() => folder = value);
            }
          },
        ),
      ],
    );
  }
}

Future<CaseTemplate?> openTemplateForm(
  BuildContext context,
  AppState state,
) async {
  final title = TextEditingController();
  final created = await showDialog<CaseTemplate>(
    context: context,
    builder: (context) => AlertDialog(
      backgroundColor: Colors.white,
      title: const Text('New Template'),
      content: TextField(
        controller: title,
        decoration: casebookField('Template name'),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: () async {
            final template = await state.createTemplate(title.text);
            if (context.mounted) {
              Navigator.pop(context, template);
            }
          },
          child: const Text('Create'),
        ),
      ],
    ),
  );
  title.dispose();
  return created;
}

Future<bool> showSettings(BuildContext context, AppState state) async {
  final signedOut = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      backgroundColor: Colors.white,
      title: const Text('App Settings'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'Signed in',
            style: TextStyle(
              color: casebookMuted,
              fontSize: 12,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 4),
          Text(state.user?.email ?? ''),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context, false),
          child: const Text('Close'),
        ),
        FilledButton(
          onPressed: () async {
            await state.logout();
            if (context.mounted) {
              Navigator.pop(context, true);
            }
          },
          child: const Text('Sign out'),
        ),
      ],
    ),
  );
  return signedOut ?? false;
}

Future<void> openPartyForm(
  BuildContext context,
  AppState state,
  CaseDetail item, {
  required int side,
  Party? party,
}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    builder: (_) =>
        _PartyForm(state: state, item: item, side: side, party: party),
  );
}

class _PartyForm extends StatefulWidget {
  const _PartyForm({
    required this.state,
    required this.item,
    required this.side,
    this.party,
  });

  final AppState state;
  final CaseDetail item;
  final int side;
  final Party? party;

  @override
  State<_PartyForm> createState() => _PartyFormState();
}

class _PartyFormState extends State<_PartyForm> {
  late final name = TextEditingController(text: widget.party?.name ?? '');
  late final phone = TextEditingController(text: widget.party?.phone ?? '');
  late String role =
      (widget.side == 1 ? widget.item.party1Role : widget.item.party2Role) ??
      (widget.side == 1 ? 'Petitioner' : 'Respondent');
  bool busy = false;

  @override
  void dispose() {
    name.dispose();
    phone.dispose();
    super.dispose();
  }

  Future<void> save() async {
    final trimmed = name.text.trim();
    if (trimmed.isEmpty) {
      ScaffoldMessenger.of(context)
          .showSnackBar(const SnackBar(content: Text('Enter the party name.')));
      return;
    }
    setState(() => busy = true);
    try {
      final side1 = <String>[];
      final side2 = <String>[];
      final phone1 = <String>[];
      final phone2 = <String>[];
      var included = false;
      for (final party in widget.item.parties) {
        final bucket = party.side == 1 ? side1 : side2;
        final phones = party.side == 1 ? phone1 : phone2;
        if (widget.party != null && party.id == widget.party!.id) {
          bucket.add(trimmed);
          phones.add(phone.text.trim());
          included = true;
          continue;
        }
        final existing = party.name.trim();
        if (existing.isNotEmpty) {
          bucket.add(existing);
          phones.add(party.phone ?? '');
        }
      }
      if (!included) {
        (widget.side == 1 ? side1 : side2).add(trimmed);
        (widget.side == 1 ? phone1 : phone2).add(phone.text.trim());
      }
      final roles1 = widget.state.workspace?.party1Roles ?? {};
      final roles2 = widget.state.workspace?.party2Roles ?? {};
      await widget.state.syncParties(widget.item.id, {
        'party1_role': _knownRole(
          widget.side == 1 ? role : widget.item.party1Role,
          roles1,
          'Petitioner',
        ),
        'party2_role': _knownRole(
          widget.side == 2 ? role : widget.item.party2Role,
          roles2,
          'Respondent',
        ),
        'side1': side1,
        'side2': side2,
        'side1_phone': phone1,
        'side2_phone': phone2,
      });
      if (mounted) {
        Navigator.pop(context);
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) {
        setState(() => busy = false);
      }
    }
  }

  String _knownRole(String? value, Map<String, String> roles, String fallback) {
    if (value != null && roles.containsKey(value)) {
      return value;
    }
    return roles.keys.firstOrNull ?? fallback;
  }

  @override
  Widget build(BuildContext context) {
    final roles =
        (widget.side == 1
            ? widget.state.workspace?.party1Roles
            : widget.state.workspace?.party2Roles) ??
        {};
    final current = roles.containsKey(role) ? role : roles.keys.firstOrNull;
    return formSheet(
      context: context,
      title: widget.party == null ? 'Add Party' : 'Edit Party',
      busy: busy,
      onSave: save,
      children: [
        formLabel('Party Name'),
        TextField(
          controller: name,
          autofocus: true,
          textInputAction: TextInputAction.next,
          decoration: const InputDecoration(hintText: 'Enter name'),
        ),
        formLabel('Phone number'),
        TextField(
          controller: phone,
          keyboardType: TextInputType.phone,
          textInputAction: TextInputAction.done,
          onSubmitted: (_) => save(),
          decoration: const InputDecoration(hintText: 'Phone number'),
        ),
        formLabel('Role / Designation'),
        DropdownButtonFormField<String>(
          initialValue: current,
          items: [
            for (final entry in roles.keys)
              DropdownMenuItem(value: entry, child: Text(entry)),
          ],
          onChanged: (value) {
            if (value != null) {
              setState(() => role = value);
            }
          },
        ),
      ],
    );
  }
}

Future<void> openTemplateEditor(
  BuildContext context,
  AppState state,
  CaseTemplate template,
) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    builder: (_) => _TemplateEditor(state: state, template: template),
  );
}

class _TemplateEditor extends StatefulWidget {
  const _TemplateEditor({required this.state, required this.template});

  final AppState state;
  final CaseTemplate template;

  @override
  State<_TemplateEditor> createState() => _TemplateEditorState();
}

class _TemplateEditorState extends State<_TemplateEditor> {
  late final content = TextEditingController(text: widget.template.content);
  bool busy = false;

  @override
  void dispose() {
    content.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return formSheet(
      context: context,
      title: widget.template.title,
      busy: busy,
      onSave: () async {
        setState(() => busy = true);
        try {
          await widget.state.saveTemplate(widget.template.id, content.text);
          if (context.mounted) {
            Navigator.pop(context);
          }
        } catch (error) {
          if (context.mounted) {
            ScaffoldMessenger.of(context)
                .showSnackBar(SnackBar(content: Text(error.toString())));
          }
        } finally {
          if (mounted) {
            setState(() => busy = false);
          }
        }
      },
      children: [
        formLabel('Template'),
        TextField(controller: content, minLines: 8, maxLines: 14),
      ],
    );
  }
}

Widget formLabel(String text) {
  return Padding(
    padding: const EdgeInsets.only(top: 15, bottom: 8),
    child: Text(
      text,
      style: const TextStyle(color: casebookMuted, fontSize: 12),
    ),
  );
}

Widget formSheet({
  required BuildContext context,
  required String title,
  required List<Widget> children,
  required VoidCallback? onSave,
  bool busy = false,
}) {
  return Padding(
    padding: EdgeInsets.fromLTRB(
      20,
      12,
      20,
      16 + MediaQuery.viewInsetsOf(context).bottom,
    ),
    child: SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  title,
                  style: const TextStyle(
                    fontSize: 18,
                    fontWeight: FontWeight.w700,
                    color: casebookText,
                  ),
                ),
              ),
              IconButton(
                onPressed: () => Navigator.pop(context),
                icon: const Icon(Icons.close, color: casebookMuted),
              ),
            ],
          ),
          ...children,
          const SizedBox(height: 20),
          CasebookSubmitButton(
            label: 'Save',
            busy: busy,
            onPressed: onSave,
          ),
        ],
      ),
    ),
  );
}

class _TapField extends StatelessWidget {
  const _TapField({required this.text, required this.onTap});

  final String text;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: InputDecorator(
        decoration: const InputDecoration(),
        child: Text(
          text,
          style: const TextStyle(color: casebookText, fontSize: 14),
        ),
      ),
    );
  }
}

class _UploadButton extends StatelessWidget {
  const _UploadButton({required this.label, required this.onPressed});

  final String label;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 15),
      child: SizedBox(
        width: double.infinity,
        child: FilledButton.icon(
          style: FilledButton.styleFrom(
            backgroundColor: const Color(0xFFF3F4F6),
            foregroundColor: casebookText,
          ),
          onPressed: onPressed,
          icon: const Icon(Icons.upload, size: 18),
          label: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis),
        ),
      ),
    );
  }
}

class SearchChoice extends StatelessWidget {
  const SearchChoice({
    super.key,
    required this.label,
    required this.value,
    required this.hint,
    required this.options,
    required this.onChanged,
    this.enabled = true,
    this.pinned,
  });

  final String label;
  final String? value;
  final String hint;
  final List<String> options;
  final ValueChanged<String> onChanged;
  final bool enabled;
  final String? pinned;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: !enabled
          ? null
          : () async {
              final picked = await showModalBottomSheet<String>(
                context: context,
                isScrollControlled: true,
                backgroundColor: Colors.white,
                builder: (context) => _OptionSearch(
                  title: label,
                  options: options,
                  selected: value,
                  pinned: pinned,
                ),
              );
              if (picked != null) {
                onChanged(picked);
              }
            },
      borderRadius: BorderRadius.circular(12),
      child: InputDecorator(
        decoration: casebookField(label)
            .copyWith(enabled: enabled, suffixIcon: const Icon(Icons.search)),
        child: Text(
          (value == null || value!.isEmpty) ? hint : value!,
          style: TextStyle(
            color: value == null || value!.isEmpty
                ? casebookMuted
                : casebookText,
            fontSize: 14,
          ),
        ),
      ),
    );
  }
}

class _OptionSearch extends StatefulWidget {
  const _OptionSearch({
    required this.title,
    required this.options,
    required this.selected,
    this.pinned,
  });

  final String title;
  final List<String> options;
  final String? selected;
  final String? pinned;

  @override
  State<_OptionSearch> createState() => _OptionSearchState();
}

class _OptionSearchState extends State<_OptionSearch> {
  final query = TextEditingController();

  @override
  void dispose() {
    query.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final needle = query.text.trim().toLowerCase();
    final matches = widget.options
        .where(
          (option) =>
              option != widget.pinned &&
              (needle.isEmpty || option.toLowerCase().contains(needle)),
        )
        .toList();
    final pinned = widget.pinned;
    if (pinned != null && pinned.isNotEmpty) {
      matches.add(pinned);
    }
    final height = MediaQuery.sizeOf(context).height * 0.72;

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: SizedBox(
        height: height,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 8),
              child: TextField(
                controller: query,
                autofocus: true,
                decoration: casebookField(widget.title, hint: 'Search'),
                onChanged: (_) => setState(() {}),
              ),
            ),
            Expanded(
              child: matches.isEmpty
                  ? const Center(
                      child: Text(
                        'No matches',
                        style: TextStyle(color: casebookMuted),
                      ),
                    )
                  : ListView.builder(
                      itemCount: matches.length,
                      itemBuilder: (context, index) {
                        final option = matches[index];
                        final chosen = option == widget.selected;
                        return ListTile(
                          title: Text(
                            option,
                            style: TextStyle(
                              color: casebookText,
                              fontWeight: chosen
                                  ? FontWeight.w700
                                  : FontWeight.w500,
                            ),
                          ),
                          trailing: chosen
                              ? const Icon(Icons.check, color: casebookPurple)
                              : null,
                          onTap: () => Navigator.pop(context, option),
                        );
                      },
                    ),
            ),
          ],
        ),
      ),
    );
  }
}
