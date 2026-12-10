import 'dart:io';

import 'package:material_ui/material_ui.dart';

import '../app_state.dart';
import '../models.dart';
import '../theme.dart';
import 'chrome.dart';
import 'forms.dart';

class CasePage extends StatefulWidget {
  const CasePage({
    super.key,
    required this.state,
    required this.onChanged,
    required this.onMenu,
    required this.onAccount,
    this.onBack,
  });

  final AppState state;
  final VoidCallback onChanged;
  final VoidCallback onMenu;
  final VoidCallback onAccount;
  final VoidCallback? onBack;

  @override
  State<CasePage> createState() => CasePageState();
}

class CasePageState extends State<CasePage> {
  final page = PageController();
  final searchBox = TextEditingController();
  int tab = 0;
  bool searching = false;
  String query = '';

  CaseDetail? get active => widget.state.workspace?.active;

  /// Returns true when an inner case view state was closed (e.g. search).
  bool handleSystemBack() {
    if (!searching) {
      return false;
    }
    setState(() {
      searching = false;
      query = '';
      searchBox.clear();
    });
    return true;
  }

  List<String> get visibleTabs {
    bool allow(String group, String action) =>
        widget.state.allows(group, action);
    return [
      if (allow('TIMELINE', 'view')) 'Case history',
      if (allow('DOCUMENT', 'view')) 'Documents',
      'Parties',
      'Tasks',
      if (allow('CASE', 'delete')) 'Settings',
    ];
  }

  @override
  void dispose() {
    page.dispose();
    searchBox.dispose();
    super.dispose();
  }

  Future<void> _share(CaseDetail item) async {
    final email = TextEditingController();
    final officeId = TextEditingController();
    var shareMode = 'personal';
    var error = '';
    var busy = false;
    try {
      await showDialog<void>(
        context: context,
        builder: (dialogContext) {
          return StatefulBuilder(
            builder: (context, setLocal) {
              return AlertDialog(
                backgroundColor: Colors.white,
                title: const Text('Share case'),
                content: SizedBox(
                  width: 420,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      InputDecorator(
                        decoration: casebookField('Mode'),
                        child: DropdownButtonHideUnderline(
                          child: DropdownButton<String>(
                            value: shareMode,
                            isExpanded: true,
                            items: const [
                              DropdownMenuItem(
                                value: 'personal',
                                child: Text('Personal'),
                              ),
                              DropdownMenuItem(
                                value: 'office',
                                child: Text('Office'),
                              ),
                            ],
                            onChanged: busy
                                ? null
                                : (value) {
                                    if (value == null) {
                                      return;
                                    }
                                    setLocal(() => shareMode = value);
                                  },
                          ),
                        ),
                      ),
                      if (shareMode == 'personal') ...[
                        const SizedBox(height: 12),
                        TextField(
                          controller: email,
                          keyboardType: TextInputType.emailAddress,
                          decoration: casebookField(
                            'Email',
                            hint: 'name@example.com',
                          ),
                        ),
                      ],
                      if (shareMode == 'office') ...[
                        const SizedBox(height: 12),
                        TextField(
                          controller: officeId,
                          keyboardType: TextInputType.text,
                          decoration: casebookField(
                            'Office unique id',
                            hint: 'e.g. AB12CD34EF',
                          ),
                        ),
                      ],
                      if (error.isNotEmpty) ...[
                        const SizedBox(height: 10),
                        Text(
                          error,
                          style: const TextStyle(color: Color(0xFFDC2626)),
                        ),
                      ],
                    ],
                  ),
                ),
                actions: [
                  TextButton(
                    onPressed: busy ? null : () => Navigator.pop(dialogContext),
                    child: const Text('Cancel'),
                  ),
                  TextButton(
                    onPressed: busy
                        ? null
                        : () async {
                            final address = email.text.trim();
                            if (shareMode == 'personal' && address.isEmpty) {
                              setLocal(() => error = 'Enter an email.');
                              return;
                            }
                            if (shareMode == 'office' &&
                                officeId.text.trim().isEmpty) {
                              setLocal(
                                () => error = 'Enter an office unique id.',
                              );
                              return;
                            }
                            setLocal(() {
                              busy = true;
                              error = '';
                            });
                            try {
                              await widget.state.shareCase(
                                item.id,
                                address,
                                mode: shareMode,
                                officeUniqueId: shareMode == 'office'
                                    ? officeId.text.trim()
                                    : '',
                              );
                              if (dialogContext.mounted) {
                                Navigator.pop(dialogContext);
                              }
                              if (mounted) {
                                ScaffoldMessenger.of(this.context).showSnackBar(
                                  SnackBar(
                                    content: Text(
                                      shareMode == 'office'
                                          ? 'Case shared with office.'
                                          : 'Case id sent.',
                                    ),
                                  ),
                                );
                              }
                            } catch (failure) {
                              setLocal(() {
                                busy = false;
                                error = failure.toString();
                              });
                            }
                          },
                    child: busy
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(
                              strokeWidth: 2.2,
                              color: casebookPurple,
                            ),
                          )
                        : const Text('Send'),
                  ),
                ],
              );
            },
          );
        },
      );
    } finally {
      email.dispose();
      officeId.dispose();
    }
  }

  Future<void> _run(Future<void> action) async {
    try {
      await action;
      widget.onChanged();
    } on Exception catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _openFile(String? path, String filename) async {
    if (path == null) {
      return;
    }
    try {
      final file = await widget.state.download(path, filename);
      if (mounted) {
        showSavedFile(context, file);
      }
    } on Exception catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Widget _tabPage(String label, CaseDetail item) {
    switch (label) {
      case 'Case history':
        return _Timeline(
          state: widget.state,
          item: item,
          query: query,
          onOpenFile: _openFile,
          canCreate: widget.state.allows('EVENT', 'create'),
          canEdit: widget.state.allows('EVENT', 'edit'),
          canDelete: widget.state.allows('EVENT', 'delete'),
        );
      case 'Documents':
        return _Documents(
          state: widget.state,
          item: item,
          query: query,
          onRun: _run,
          onOpenFile: _openFile,
          canCreate: widget.state.allows('DOCUMENT', 'create'),
          canDelete: widget.state.allows('DOCUMENT', 'delete'),
        );
      case 'Tasks':
        return _Tasks(
          state: widget.state,
          item: item,
          active: visibleTabs[tab] == 'Tasks',
          canEdit: widget.state.allows('CASE', 'edit'),
          onRun: _run,
        );
      case 'Settings':
        return _Settings(
          item: item,
          onDelete: () async {
            await _run(widget.state.deleteCase(item.id));
            if (mounted && widget.state.workspace?.active?.id != item.id) {
              widget.onBack?.call();
            }
          },
        );
      default:
        return _Parties(
          state: widget.state,
          item: item,
          canEdit: widget.state.allows('CASE', 'edit'),
        );
    }
  }

  Future<void> _setHearing(CaseDetail item) async {
    final initial = DateTime.tryParse(item.nextHearing ?? '') ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      firstDate: DateTime(2000),
      lastDate: DateTime(2100),
      initialDate: initial,
    );
    if (picked == null) {
      return;
    }
    final formatted =
        '${picked.year.toString().padLeft(4, '0')}-${picked.month.toString().padLeft(2, '0')}-${picked.day.toString().padLeft(2, '0')}';
    await _run(widget.state.updateHearing(item.id, formatted));
  }

  void _goTo(int index) {
    setState(() => tab = index);
    page.animateToPage(
      index,
      duration: const Duration(milliseconds: 250),
      curve: Curves.easeOut,
    );
  }

  @override
  Widget build(BuildContext context) {
    final item = active;
    final labels = visibleTabs;
    if (labels.isNotEmpty && tab >= labels.length) {
      tab = 0;
    }
    final current = labels.isEmpty ? '' : labels[tab];

    return ColoredBox(
      color: Colors.white,
      child: Column(
        children: [
          CasebookTopBar(
            title: 'Case Book',
            onMenu: widget.onBack ?? widget.onMenu,
            menuIcon: widget.onBack == null ? Icons.menu : Icons.arrow_back,
            menuLabel: widget.onBack == null ? null : 'Cases',
            onAvatar: widget.onAccount,
            avatarLetter: avatarLetter(widget.state),
            notifications: widget.state.workspace?.notifications ?? const [],
            onApproveShare: widget.state.approveShare,
            onApproveOfficeJoin: widget.state.approveOfficeJoin,
            onApproveCaseClone: widget.state.approveCaseClone,
            searching: searching,
            searchController: searchBox,
            searchHint: current.isEmpty ? 'Search' : 'Search in $current...',
            onStartSearch: item == null
                ? null
                : () => setState(() => searching = true),
            onCloseSearch: () => setState(() {
              searching = false;
              query = '';
              searchBox.clear();
            }),
            onSearchChanged: (value) => setState(() => query = value),
          ),
          if (item == null)
            const Expanded(
              child: Center(
                child: Text(
                  'No cases yet',
                  style: TextStyle(color: casebookMuted),
                ),
              ),
            )
          else ...[
            _CaseHeader(
              item: item,
              onSetHearing: widget.state.allows('CASE', 'edit')
                  ? () => _setHearing(item)
                  : null,
              onStatus: widget.state.allows('CASE', 'edit')
                  ? (value) => _run(widget.state.updateStatus(item.id, value))
                  : null,
              onEdit: widget.state.allows('CASE', 'edit')
                  ? () async {
                      await editCase(context, widget.state, item);
                      widget.onChanged();
                    }
                  : null,
              onToggleStar: widget.state.allows('STAR_CASE', 'edit')
                  ? () => _run(widget.state.toggleStar(item.id))
                  : null,
              onTogglePin: widget.state.allows('PIN_CASE', 'edit')
                  ? () => _run(widget.state.togglePin(item.id))
                  : null,
              onShare: widget.state.allows('CASE', 'edit')
                  ? () => _share(item)
                  : null,
              showPriority:
                  widget.state.allows('PROMOTE_CASE', 'view') ||
                  widget.state.allows('PROMOTE_CASE', 'edit'),
              onPriority: widget.state.allows('PROMOTE_CASE', 'edit')
                  ? (value) => _run(widget.state.updatePriority(item.id, value))
                  : null,
            ),
            _TabBar(labels: labels, index: tab, onTap: _goTo),
            Expanded(
              child: PageView(
                controller: page,
                onPageChanged: (index) => setState(() => tab = index),
                children: [for (final label in labels) _tabPage(label, item)],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _CaseHeader extends StatelessWidget {
  const _CaseHeader({
    required this.item,
    required this.onSetHearing,
    required this.onStatus,
    required this.onEdit,
    required this.onToggleStar,
    required this.onTogglePin,
    required this.onShare,
    required this.showPriority,
    required this.onPriority,
  });

  final CaseDetail item;
  final VoidCallback? onSetHearing;
  final ValueChanged<String>? onStatus;
  final VoidCallback? onEdit;
  final VoidCallback? onToggleStar;
  final VoidCallback? onTogglePin;
  final VoidCallback? onShare;
  final bool showPriority;
  final ValueChanged<String>? onPriority;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 8, 8, 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: const Color(0xFFEDE9FE),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(
                  Icons.folder,
                  color: casebookPurple,
                  size: 22,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text.rich(
                        TextSpan(
                          style: const TextStyle(
                            color: casebookText,
                            fontSize: 18,
                            fontWeight: FontWeight.w700,
                          ),
                          children: [
                            if ((item.caseTypeCode ?? '').trim().isNotEmpty)
                              TextSpan(
                                text: '${item.caseTypeCode} ',
                                style: const TextStyle(
                                  color: casebookMuted,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            TextSpan(text: item.title),
                          ],
                        ),
                      ),
                      if (item.partiesLabel.trim().isNotEmpty ||
                          (item.clientPhone ?? '').trim().isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(top: 4),
                          child: Text(
                            [
                              if (item.partiesLabel.trim().isNotEmpty)
                                item.partiesLabel.trim(),
                              if ((item.clientPhone ?? '').trim().isNotEmpty)
                                item.clientPhone!.trim(),
                            ].join(' · '),
                            style: const TextStyle(
                              color: casebookText,
                              fontSize: 13,
                              fontWeight: FontWeight.w500,
                            ),
                          ),
                        ),
                      if ((item.caseUniqueId ?? '').trim().isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(top: 4),
                          child: CopyableId(value: item.caseUniqueId!),
                        ),
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          children: [
                            Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(
                                  Icons.calendar_today_outlined,
                                  size: 14,
                                  color: _isHearingToday(item.nextHearing)
                                      ? const Color(0xFFEF4444)
                                      : casebookBlue,
                                ),
                                const SizedBox(width: 4),
                                Text(
                                  item.nextHearing == null ||
                                          item.nextHearing!.isEmpty
                                      ? 'Hearing: Not set'
                                      : 'Hearing: ${formatDay(item.nextHearing)}',
                                  style: TextStyle(
                                    color: _isHearingToday(item.nextHearing)
                                        ? const Color(0xFFEF4444)
                                        : casebookBlue,
                                    fontSize: 13,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                              ],
                            ),
                            for (final office in item.offices)
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 10,
                                  vertical: 5,
                                ),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFECFDF5),
                                  borderRadius: BorderRadius.circular(6),
                                  border: Border.all(
                                    color: const Color(0xFF99F6E4),
                                  ),
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    const Icon(
                                      Icons.apartment,
                                      size: 14,
                                      color: Color(0xFF0F766E),
                                    ),
                                    const SizedBox(width: 4),
                                    Text(
                                      office.city == null
                                          ? office.name
                                          : '${office.name} · ${office.city}',
                                      style: const TextStyle(
                                        color: Color(0xFF0F766E),
                                        fontSize: 12,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                          ],
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Text(
                              'Counsel',
                              style: TextStyle(
                                color: casebookMuted,
                                fontSize: 12,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            const SizedBox(height: 6),
                            if (item.counsel.isEmpty)
                              const Text(
                                'None',
                                style: TextStyle(
                                  color: casebookMuted,
                                  fontSize: 13,
                                ),
                              )
                            else
                              Wrap(
                                spacing: 6,
                                runSpacing: 6,
                                children: [
                                  for (final name in item.counsel)
                                    Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 8,
                                        vertical: 4,
                                      ),
                                      decoration: BoxDecoration(
                                        color: const Color(0xFFF3F4F6),
                                        borderRadius: BorderRadius.circular(4),
                                        border: Border.all(
                                          color: const Color(0xFFE5E7EB),
                                        ),
                                      ),
                                      child: Text(
                                        name,
                                        style: const TextStyle(
                                          color: casebookText,
                                          fontSize: 12,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ),
                                ],
                              ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (onSetHearing != null)
                        TextButton(
                          onPressed: onSetHearing,
                          style: TextButton.styleFrom(
                            foregroundColor: casebookPurple,
                            padding: const EdgeInsets.symmetric(horizontal: 4),
                            minimumSize: Size.zero,
                            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                            textStyle: const TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          child: const Text('Set Hearing date'),
                        ),
                      if (onEdit != null ||
                          onToggleStar != null ||
                          onTogglePin != null)
                        PopupMenuButton<String>(
                          color: Colors.white,
                          icon: const Icon(
                            Icons.more_vert,
                            color: casebookMuted,
                          ),
                          onSelected: (value) {
                            if (value == 'edit') {
                              onEdit?.call();
                            } else if (value == 'star') {
                              onToggleStar?.call();
                            } else if (value == 'pin') {
                              onTogglePin?.call();
                            }
                          },
                          itemBuilder: (_) => [
                            if (onToggleStar != null)
                              PopupMenuItem(
                                value: 'star',
                                child: Row(
                                  children: [
                                    Icon(
                                      item.star
                                          ? Icons.star
                                          : Icons.star_border,
                                      size: 18,
                                    ),
                                    const SizedBox(width: 8),
                                    Text(
                                      item.star ? 'Unstar case' : 'Star case',
                                    ),
                                  ],
                                ),
                              ),
                            if (onTogglePin != null)
                              PopupMenuItem(
                                value: 'pin',
                                child: Row(
                                  children: [
                                    Icon(
                                      item.isPinned
                                          ? Icons.push_pin
                                          : Icons.push_pin_outlined,
                                      size: 18,
                                      color: item.isPinned
                                          ? const Color(0xFF2563EB)
                                          : null,
                                    ),
                                    const SizedBox(width: 8),
                                    Text(
                                      item.isPinned ? 'Unpin case' : 'Pin case',
                                    ),
                                  ],
                                ),
                              ),
                            if (onEdit != null)
                              const PopupMenuItem(
                                value: 'edit',
                                child: Text('Edit Case'),
                              ),
                          ],
                        ),
                    ],
                  ),
                ],
              ),
            ],
          ),
          Padding(
            padding: const EdgeInsets.only(top: 12, right: 12),
            child: Wrap(
              spacing: 8,
              runSpacing: 8,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (item.court.trim().isNotEmpty)
                  _Tag(
                    icon: Icons.account_balance,
                    label: item.court,
                    background: const Color(0xFFF3F4F6),
                    foreground: casebookText,
                    expand: true,
                  ),
                if (showPriority && onPriority != null)
                  DropdownButtonHideUnderline(
                    child: DropdownButton<String>(
                      value: item.priority,
                      isDense: true,
                      items: const [
                        DropdownMenuItem(
                          value: 'low',
                          child: Text('Low priority'),
                        ),
                        DropdownMenuItem(
                          value: 'medium',
                          child: Text('Medium priority'),
                        ),
                        DropdownMenuItem(
                          value: 'high',
                          child: Text('High priority'),
                        ),
                      ],
                      onChanged: (value) {
                        if (value != null) {
                          onPriority!(value);
                        }
                      },
                    ),
                  )
                else if (showPriority)
                  PriorityLabel(priority: item.priority),
                if (onStatus != null)
                  PopupMenuButton<String>(
                    onSelected: onStatus,
                    color: Colors.white,
                    padding: EdgeInsets.zero,
                    itemBuilder: (_) => [
                      for (final value in CaseStatus.values)
                        PopupMenuItem(
                          value: value,
                          child: Text(
                            CaseStatus.label(value),
                            style: TextStyle(
                              color: CaseStatus.foreground(value),
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                        ),
                    ],
                    child: _Tag(
                      label: CaseStatus.label(item.status),
                      background: CaseStatus.background(item.status),
                      foreground: CaseStatus.foreground(item.status),
                    ),
                  )
                else
                  _Tag(
                    label: CaseStatus.label(item.status),
                    background: CaseStatus.background(item.status),
                    foreground: CaseStatus.foreground(item.status),
                  ),
              ],
            ),
          ),
          if (onShare != null || onToggleStar != null || item.star)
            Padding(
              padding: const EdgeInsets.only(top: 12, right: 12),
              child: Wrap(
                spacing: 10,
                runSpacing: 10,
                children: [
                  if (onShare != null) _ShareButton(onPressed: onShare!),
                  if (onToggleStar != null || item.star)
                    _StarButton(starred: item.star, onPressed: onToggleStar),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _Tag extends StatelessWidget {
  const _Tag({
    required this.label,
    required this.background,
    required this.foreground,
    this.icon,
    this.expand = false,
  });

  final String label;
  final Color background;
  final Color foreground;
  final IconData? icon;
  final bool expand;

  @override
  Widget build(BuildContext context) {
    final style = TextStyle(
      color: foreground,
      fontSize: 12,
      fontWeight: FontWeight.w600,
      height: 1.3,
    );
    final maxWidth = MediaQuery.sizeOf(context).width - 52;
    return Container(
      constraints: expand ? BoxConstraints(maxWidth: maxWidth) : null,
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text.rich(
        TextSpan(
          children: [
            if (icon != null)
              WidgetSpan(
                alignment: PlaceholderAlignment.middle,
                child: Padding(
                  padding: const EdgeInsets.only(right: 4),
                  child: Icon(icon, size: 12, color: foreground),
                ),
              ),
            TextSpan(text: label, style: style),
          ],
        ),
      ),
    );
  }
}

class _ShareButton extends StatelessWidget {
  const _ShareButton({required this.onPressed});

  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFFEA580C),
      shape: const CircleBorder(),
      child: InkWell(
        onTap: onPressed,
        customBorder: const CircleBorder(),
        child: const SizedBox(
          width: 42,
          height: 42,
          child: Icon(Icons.share, size: 20, color: Colors.white),
        ),
      ),
    );
  }
}

class _StarButton extends StatelessWidget {
  const _StarButton({required this.starred, required this.onPressed});

  final bool starred;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    final color = starred ? const Color(0xFFCA8A04) : const Color(0xFFF59E0B);
    return Material(
      color: starred ? const Color(0xFFFEF3C7) : const Color(0xFFFFFBEB),
      shape: const CircleBorder(),
      child: InkWell(
        onTap: onPressed,
        customBorder: const CircleBorder(),
        child: SizedBox(
          width: 42,
          height: 42,
          child: Icon(
            starred ? Icons.star : Icons.star_border,
            size: 22,
            color: color,
          ),
        ),
      ),
    );
  }
}

class _Settings extends StatefulWidget {
  const _Settings({required this.item, required this.onDelete});

  final CaseDetail item;
  final Future<void> Function() onDelete;

  @override
  State<_Settings> createState() => _SettingsState();
}

class _SettingsState extends State<_Settings> {
  bool confirming = false;
  bool busy = false;

  Future<void> _confirm() async {
    setState(() => busy = true);
    try {
      await widget.onDelete();
    } finally {
      if (mounted) {
        setState(() => busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
      children: [
        const Text(
          'Case settings',
          style: TextStyle(
            color: casebookText,
            fontSize: 16,
            fontWeight: FontWeight.w700,
          ),
        ),
        const SizedBox(height: 6),
        const Text(
          'Remove this case from your lists.',
          style: TextStyle(color: casebookMuted, fontSize: 13),
        ),
        const SizedBox(height: 16),
        if (!confirming)
          OutlinedButton.icon(
            onPressed: () => setState(() => confirming = true),
            style: OutlinedButton.styleFrom(
              foregroundColor: const Color(0xFFDC2626),
              side: const BorderSide(color: Color(0xFFFECACA)),
              padding: const EdgeInsets.symmetric(vertical: 14),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(12),
              ),
            ),
            icon: const Icon(Icons.delete_outline),
            label: const Text(
              'Delete case',
              style: TextStyle(fontWeight: FontWeight.w700),
            ),
          )
        else
          Container(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 16),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(24),
              border: Border.all(color: const Color(0xFFFECACA)),
            ),
            child: Column(
              children: [
                Container(
                  width: 56,
                  height: 56,
                  decoration: const BoxDecoration(
                    color: Color(0xFFFEE2E2),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(
                    Icons.delete_outline,
                    color: Color(0xFFDC2626),
                  ),
                ),
                const SizedBox(height: 14),
                const Text(
                  'Delete this case?',
                  textAlign: TextAlign.center,
                  style: TextStyle(
                    color: casebookText,
                    fontSize: 20,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  widget.item.title,
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    color: casebookText,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 6),
                const Text(
                  'This case will be removed from your lists.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: casebookMuted, height: 1.4),
                ),
                const SizedBox(height: 18),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: busy
                            ? null
                            : () => setState(() => confirming = false),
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
                        onPressed: busy ? null : _confirm,
                        style: FilledButton.styleFrom(
                          backgroundColor: const Color(0xFFDC2626),
                          foregroundColor: Colors.white,
                          padding: const EdgeInsets.symmetric(vertical: 14),
                          shape: const StadiumBorder(),
                        ),
                        child: busy
                            ? const SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2.2,
                                  color: Colors.white,
                                ),
                              )
                            : const Text('Delete case'),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
      ],
    );
  }
}

class _TabBar extends StatelessWidget {
  const _TabBar({
    required this.labels,
    required this.index,
    required this.onTap,
  });

  final List<String> labels;
  final int index;
  final ValueChanged<int> onTap;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(top: 12),
      decoration: const BoxDecoration(
        border: Border(bottom: BorderSide(color: casebookLine)),
      ),
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 8),
        child: Row(
          children: [
            for (var i = 0; i < labels.length; i++)
              InkWell(
                onTap: () => onTap(i),
                child: Container(
                  alignment: Alignment.center,
                  padding: const EdgeInsets.fromLTRB(12, 4, 12, 12),
                  decoration: BoxDecoration(
                    border: Border(
                      bottom: BorderSide(
                        color: i == index ? casebookMenu : Colors.transparent,
                        width: 3,
                      ),
                    ),
                  ),
                  child: Text(
                    labels[i],
                    style: TextStyle(
                      color: i == index ? casebookMenu : casebookMuted,
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _Timeline extends StatefulWidget {
  const _Timeline({
    required this.state,
    required this.item,
    required this.query,
    required this.onOpenFile,
    required this.canCreate,
    required this.canEdit,
    required this.canDelete,
  });

  final AppState state;
  final CaseDetail item;
  final String query;
  final Future<void> Function(String? path, String filename) onOpenFile;
  final bool canCreate;
  final bool canEdit;
  final bool canDelete;

  @override
  State<_Timeline> createState() => _TimelineState();
}

class _TimelineState extends State<_Timeline> {
  @override
  Widget build(BuildContext context) {
    final state = widget.state;
    final item = widget.item;
    final query = widget.query;
    final onOpenFile = widget.onOpenFile;
    final q = query.trim().toLowerCase();
    final events = q.isEmpty
        ? item.events
        : item.events.where((event) {
            return event.title.toLowerCase().contains(q) ||
                event.description.toLowerCase().contains(q) ||
                (event.fileName ?? '').toLowerCase().contains(q);
          }).toList();

    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (widget.canCreate)
            PurpleButton(
              icon: Icons.add,
              label: 'Add Event',
              onPressed: () => openEventForm(context, state, item),
            ),
          if (events.isEmpty)
            const Padding(
              padding: EdgeInsets.only(top: 12),
              child: Text(
                'No events on this case yet.',
                style: TextStyle(color: casebookMuted),
              ),
            )
          else
            Stack(
              children: [
                const Positioned(
                  left: 6,
                  top: 8,
                  bottom: 0,
                  child: ColoredBox(
                    color: casebookLine,
                    child: SizedBox(width: 2),
                  ),
                ),
                Column(
                  children: [
                    for (final event in events)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 24),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Container(
                                  width: 14,
                                  height: 14,
                                  decoration: BoxDecoration(
                                    color: event.isHearing
                                        ? casebookDanger
                                        : casebookBlue,
                                    shape: BoxShape.circle,
                                    border: Border.all(
                                      color: Colors.white,
                                      width: 3,
                                    ),
                                  ),
                                ),
                                const SizedBox(width: 12),
                                Text(
                                  formatDay(event.date),
                                  style: const TextStyle(
                                    color: casebookText,
                                    fontSize: 13,
                                  ),
                                ),
                              ],
                            ),
                            Padding(
                              padding: const EdgeInsets.only(left: 26, top: 8),
                              child: WhiteCard(
                                margin: EdgeInsets.zero,
                                radius: 16,
                                child: Column(
                                  children: [
                                    Row(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Container(
                                          padding: const EdgeInsets.all(10),
                                          decoration: BoxDecoration(
                                            color: event.isHearing
                                                ? const Color(0xFFFEE2E2)
                                                : const Color(0xFFDBEAFE),
                                            borderRadius: BorderRadius.circular(
                                              10,
                                            ),
                                          ),
                                          child: Icon(
                                            event.isHearing
                                                ? Icons.calendar_today
                                                : Icons.description_outlined,
                                            size: 16,
                                            color: event.isHearing
                                                ? casebookDanger
                                                : casebookBlue,
                                          ),
                                        ),
                                        const SizedBox(width: 12),
                                        Expanded(
                                          child: Column(
                                            crossAxisAlignment:
                                                CrossAxisAlignment.start,
                                            children: [
                                              Text(
                                                event.title,
                                                style: const TextStyle(
                                                  color: casebookText,
                                                  fontSize: 15,
                                                  fontWeight: FontWeight.w700,
                                                ),
                                              ),
                                              if (event.description.isNotEmpty)
                                                Padding(
                                                  padding:
                                                      const EdgeInsets.only(
                                                        top: 4,
                                                      ),
                                                  child: Text(
                                                    event.description,
                                                    style: const TextStyle(
                                                      color: casebookMuted,
                                                      fontSize: 13,
                                                    ),
                                                  ),
                                                ),
                                            ],
                                          ),
                                        ),
                                        if (widget.canEdit)
                                          IconButton(
                                            visualDensity:
                                                VisualDensity.compact,
                                            onPressed: () => openEventForm(
                                              context,
                                              state,
                                              item,
                                              event: event,
                                            ),
                                            icon: const Icon(
                                              Icons.edit_outlined,
                                              size: 18,
                                              color: casebookMuted,
                                            ),
                                          ),
                                        if (widget.canDelete)
                                          IconButton(
                                            visualDensity:
                                                VisualDensity.compact,
                                            onPressed: () async {
                                              final confirmed =
                                                  await confirmDelete(
                                                    context,
                                                    'Delete this event from case history?',
                                                  );
                                              if (!confirmed || !mounted) {
                                                return;
                                              }
                                              await state.deleteEvent(
                                                item.id,
                                                event.id,
                                              );
                                            },
                                            icon: const Icon(
                                              Icons.delete_outline,
                                              size: 18,
                                              color: casebookDanger,
                                            ),
                                          ),
                                      ],
                                    ),
                                    if (event.fileName != null)
                                      Container(
                                        margin: const EdgeInsets.only(top: 15),
                                        padding: const EdgeInsets.all(12),
                                        decoration: BoxDecoration(
                                          color: const Color(0xFFF9FAFB),
                                          borderRadius: BorderRadius.circular(
                                            10,
                                          ),
                                        ),
                                        child: Row(
                                          children: [
                                            const Icon(
                                              Icons.insert_drive_file_outlined,
                                              size: 16,
                                              color: casebookMuted,
                                            ),
                                            const SizedBox(width: 10),
                                            Expanded(
                                              child: Text(
                                                event.fileName!,
                                                style: const TextStyle(
                                                  color: casebookText,
                                                  fontSize: 13,
                                                  fontWeight: FontWeight.w600,
                                                ),
                                              ),
                                            ),
                                            if (event.fileUrl != null)
                                              IconButton(
                                                visualDensity:
                                                    VisualDensity.compact,
                                                onPressed: () => onOpenFile(
                                                  event.fileUrl,
                                                  event.fileName ??
                                                      'event-file',
                                                ),
                                                icon: const Icon(
                                                  Icons.visibility_outlined,
                                                  size: 18,
                                                  color: casebookBlue,
                                                ),
                                              ),
                                          ],
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
              ],
            ),
        ],
      ),
    );
  }
}

class _Documents extends StatefulWidget {
  const _Documents({
    required this.state,
    required this.item,
    required this.query,
    required this.onRun,
    required this.onOpenFile,
    required this.canCreate,
    required this.canDelete,
  });

  final AppState state;
  final CaseDetail item;
  final String query;
  final Future<void> Function(Future<void> action) onRun;
  final Future<void> Function(String? path, String filename) onOpenFile;
  final bool canCreate;
  final bool canDelete;

  @override
  State<_Documents> createState() => _DocumentsState();
}

class _DocumentsState extends State<_Documents> {
  @override
  Widget build(BuildContext context) {
    final state = widget.state;
    final item = widget.item;
    final query = widget.query;
    final onRun = widget.onRun;
    final onOpenFile = widget.onOpenFile;
    final q = query.trim().toLowerCase();
    final documents = q.isEmpty
        ? item.documents
        : item.documents
              .where((document) => document.name.toLowerCase().contains(q))
              .toList();

    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (widget.canCreate)
            PurpleButton(
              icon: Icons.upload,
              label: 'Add Document',
              onPressed: () => openDocumentForm(context, state, item),
            ),
          if (documents.isEmpty)
            const Text(
              'No documents uploaded to this case.',
              style: TextStyle(color: casebookMuted),
            )
          else
            for (final document in documents)
              WhiteCard(
                child: Row(
                  children: [
                    const Icon(
                      Icons.description,
                      size: 24,
                      color: casebookDanger,
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            document.name,
                            style: const TextStyle(
                              color: casebookText,
                              fontSize: 15,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            _documentMeta(document),
                            style: const TextStyle(
                              color: casebookMuted,
                              fontSize: 12,
                            ),
                          ),
                        ],
                      ),
                    ),
                    if (document.fileUrl != null)
                      IconButton(
                        onPressed: () =>
                            onOpenFile(document.fileUrl, document.name),
                        icon: const Icon(
                          Icons.visibility_outlined,
                          size: 18,
                          color: casebookBlue,
                        ),
                      ),
                    if (widget.canDelete)
                      IconButton(
                        onPressed: () async {
                          final confirmed = await confirmDelete(
                            context,
                            'Delete this document?',
                          );
                          if (!confirmed || !mounted) {
                            return;
                          }
                          await onRun(
                            state.deleteDocument(item.id, document.id),
                          );
                        },
                        icon: const Icon(
                          Icons.delete_outline,
                          size: 18,
                          color: casebookDanger,
                        ),
                      ),
                  ],
                ),
              ),
        ],
      ),
    );
  }

  String _documentMeta(CaseDocument document) {
    final parts = <String>[
      if (document.folder.isNotEmpty) document.folder,
      if ((document.createdAt ?? '').isNotEmpty) formatDay(document.createdAt),
      if ((document.size ?? '').isNotEmpty) document.size!,
    ];
    return parts.join(' • ');
  }
}

class _Parties extends StatelessWidget {
  const _Parties({
    required this.state,
    required this.item,
    required this.canEdit,
  });

  final AppState state;
  final CaseDetail item;
  final bool canEdit;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
      children: [
        _side(context, 1),
        const SizedBox(height: 25),
        _side(context, 2),
      ],
    );
  }

  Widget _side(BuildContext context, int side) {
    final roles = side == 1
        ? state.workspace?.party1Roles
        : state.workspace?.party2Roles;
    final role = side == 1 ? item.party1Role : item.party2Role;
    final title =
        roles?[role] ?? role ?? (side == 1 ? 'Petitioners' : 'Respondents');
    final people = item.parties
        .where((party) => party.side == side && party.name.trim().isNotEmpty)
        .toList();
    final roleBase = role ?? (side == 1 ? 'Petitioner' : 'Respondent');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionLabel(text: title),
        WhiteCard(
          child: Column(
            children: [
              const Padding(
                padding: EdgeInsets.only(bottom: 8),
                child: Row(
                  children: [
                    SizedBox(
                      width: 96,
                      child: Text(
                        'ROLE',
                        style: TextStyle(
                          color: casebookMuted,
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 0.4,
                        ),
                      ),
                    ),
                    Expanded(
                      flex: 3,
                      child: Text(
                        'PARTY',
                        style: TextStyle(
                          color: casebookMuted,
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 0.4,
                        ),
                      ),
                    ),
                    Expanded(
                      flex: 2,
                      child: Text(
                        'PHONE',
                        style: TextStyle(
                          color: casebookMuted,
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 0.4,
                        ),
                      ),
                    ),
                    SizedBox(width: 36),
                  ],
                ),
              ),
              if (people.isEmpty)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 10),
                  child: Align(
                    alignment: Alignment.centerLeft,
                    child: Text(
                      'No parties yet',
                      style: TextStyle(color: casebookMuted, fontSize: 13),
                    ),
                  ),
                )
              else
                for (var index = 0; index < people.length; index++) ...[
                  if (index > 0)
                    const Divider(height: 1, color: Color(0xFFE5E7EB)),
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 10),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        SizedBox(
                          width: 96,
                          child: Text(
                            '$roleBase${index + 1}',
                            style: const TextStyle(
                              color: casebookText,
                              fontSize: 13,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        Expanded(
                          flex: 3,
                          child: Text(
                            people[index].name,
                            style: const TextStyle(
                              color: casebookText,
                              fontSize: 14,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                        Expanded(
                          flex: 2,
                          child: Text(
                            (people[index].phone ?? '').isEmpty
                                ? '—'
                                : people[index].phone!,
                            style: const TextStyle(
                              color: casebookText,
                              fontSize: 13,
                            ),
                          ),
                        ),
                        SizedBox(
                          width: 36,
                          child: canEdit
                              ? IconButton(
                                  padding: EdgeInsets.zero,
                                  constraints: const BoxConstraints(
                                    minWidth: 32,
                                    minHeight: 32,
                                  ),
                                  onPressed: () => openPartyForm(
                                    context,
                                    state,
                                    item,
                                    side: side,
                                    party: people[index],
                                  ),
                                  icon: const Icon(
                                    Icons.edit_outlined,
                                    size: 18,
                                    color: casebookMuted,
                                  ),
                                )
                              : const SizedBox.shrink(),
                        ),
                      ],
                    ),
                  ),
                ],
            ],
          ),
        ),
        if (canEdit)
          SizedBox(
            width: double.infinity,
            child: TextButton(
              style: TextButton.styleFrom(
                backgroundColor: const Color(0xFFF3F4F6),
                foregroundColor: casebookText,
                padding: const EdgeInsets.symmetric(vertical: 12),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(10),
                ),
              ),
              onPressed: () => openPartyForm(context, state, item, side: side),
              child: const Text(
                '+ Add Party',
                style: TextStyle(fontWeight: FontWeight.w700),
              ),
            ),
          ),
      ],
    );
  }
}

class _Tasks extends StatefulWidget {
  const _Tasks({
    required this.state,
    required this.item,
    required this.active,
    required this.canEdit,
    required this.onRun,
  });

  final AppState state;
  final CaseDetail item;
  final bool active;
  final bool canEdit;
  final Future<void> Function(Future<void> action) onRun;

  @override
  State<_Tasks> createState() => _TasksState();
}

class _TasksState extends State<_Tasks> {
  late final TextEditingController tasks;
  late final FocusNode focus;
  final fieldKey = GlobalKey();
  String? _posted;

  @override
  void initState() {
    super.initState();
    tasks = TextEditingController(text: widget.item.tasks);
    focus = FocusNode()..addListener(_onFocus);
  }

  @override
  void didUpdateWidget(covariant _Tasks oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.item.id != widget.item.id) {
      final value = tasks.text;
      if (value != oldWidget.item.tasks) {
        widget.onRun(widget.state.updateTasks(oldWidget.item.id, value));
      }
      _posted = null;
      tasks.text = widget.item.tasks;
      return;
    }
    if (oldWidget.active && !widget.active) {
      _save();
    }
    if (!focus.hasFocus &&
        tasks.text == oldWidget.item.tasks &&
        tasks.text != widget.item.tasks) {
      tasks.text = widget.item.tasks;
    }
  }

  @override
  void deactivate() {
    _save();
    super.deactivate();
  }

  @override
  void dispose() {
    focus.removeListener(_onFocus);
    focus.dispose();
    tasks.dispose();
    super.dispose();
  }

  void _onFocus() {
    if (!focus.hasFocus) {
      _save();
    }
  }

  void _saveIfOutside(Offset global) {
    final box = fieldKey.currentContext?.findRenderObject() as RenderBox?;
    if (box == null || !box.attached) {
      return;
    }
    final local = box.globalToLocal(global);
    if (box.size.contains(local)) {
      return;
    }
    focus.unfocus();
    _save();
  }

  Future<void> _save() async {
    if (!widget.canEdit) {
      return;
    }
    final value = tasks.text;
    if (value == widget.item.tasks || value == _posted) {
      return;
    }
    _posted = value;
    final caseId = widget.item.id;
    await widget.onRun(widget.state.updateTasks(caseId, value));
    if (mounted && widget.item.id == caseId && widget.item.tasks != value) {
      _posted = null;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Listener(
      behavior: HitTestBehavior.translucent,
      onPointerDown: (event) => _saveIfOutside(event.position),
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
        children: [
          const Text(
            'Quick Notes / Tasks',
            style: TextStyle(color: casebookMuted, fontSize: 12),
          ),
          const SizedBox(height: 8),
          TextField(
            key: fieldKey,
            controller: tasks,
            focusNode: focus,
            readOnly: !widget.canEdit,
            minLines: 8,
            maxLines: 14,
            onTapOutside: (_) {
              focus.unfocus();
              _save();
            },
            decoration: const InputDecoration(
              hintText: 'Write down tasks to complete before the next hearing.',
            ),
          ),
        ],
      ),
    );
  }
}

bool _isHearingToday(String? value) {
  final date = DateTime.tryParse(value ?? '');
  if (date == null) {
    return false;
  }
  final now = DateTime.now();
  return date.year == now.year &&
      date.month == now.month &&
      date.day == now.day;
}

void showSavedFile(BuildContext context, File file) {
  ScaffoldMessenger.of(context)
      .showSnackBar(SnackBar(content: Text('Saved ${file.path}')));
}
