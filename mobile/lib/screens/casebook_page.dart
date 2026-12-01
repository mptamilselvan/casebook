import 'package:material_ui/material_ui.dart';

import '../app_state.dart';
import '../models.dart';
import '../theme.dart';
import 'case_page.dart';
import 'chrome.dart';
import 'forms.dart';
import 'prices_page.dart';

enum _Screen { list, caseView, templates, calendar }

class CasebookPage extends StatefulWidget {
  const CasebookPage({
    super.key,
    required this.state,
    required this.onSignedOut,
    this.onSwitchMode,
  });

  final AppState state;
  final VoidCallback onSignedOut;
  final Future<void> Function()? onSwitchMode;

  @override
  State<CasebookPage> createState() => _CasebookPageState();
}

class _CasebookPageState extends State<CasebookPage> {
  final search = TextEditingController();
  final scaffoldKey = GlobalKey<ScaffoldState>();
  _Screen screen = _Screen.list;

  @override
  void initState() {
    super.initState();
    widget.state.addListener(_rebuild);
    if (widget.state.workspace == null) {
      widget.state.load();
    }
  }

  @override
  void dispose() {
    search.dispose();
    widget.state.removeListener(_rebuild);
    super.dispose();
  }

  void _rebuild() {
    if (mounted) {
      setState(() {});
    }
  }

  Future<void> _run(Future<void> action) async {
    try {
      await action;
    } on Exception catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _account() async {
    final signedOut = await showSettings(context, widget.state);
    if (signedOut) {
      widget.onSignedOut();
    }
  }

  void _openMenu() => scaffoldKey.currentState?.openDrawer();

  void _closeMenu() => scaffoldKey.currentState?.closeDrawer();

  Future<void> _openOffices() {
    return showDialog<void>(
      context: context,
      builder: (_) => _OfficesDialog(state: widget.state),
    );
  }

  Future<void> _openCreatedCase() async {
    final created = await openNewCase(context, widget.state);
    if (!mounted || created == null) {
      return;
    }
    setState(() => screen = _Screen.caseView);
  }

  @override
  Widget build(BuildContext context) {
    final state = widget.state;
    final workspace = state.workspace;

    return Scaffold(
      key: scaffoldKey,
      backgroundColor: Colors.white,
      drawerEdgeDragWidth: 12,
      drawer: Drawer(
        width: MediaQuery.sizeOf(context).width * 0.82,
        backgroundColor: Colors.white,
        child: SafeArea(
          child: workspace == null
              ? const SizedBox.shrink()
              : _Menu(
                  state: state,
                  screen: screen,
                  onNewCase: () {
                    _closeMenu();
                    _openCreatedCase();
                  },
                  onTemplates: () {
                    _closeMenu();
                    setState(() => screen = _Screen.templates);
                  },
                  onPrices: () {
                    _closeMenu();
                    Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => PricesPage(
                          api: state.api,
                          onUser: (user) {
                            state.user = user;
                            state.notifyListeners();
                          },
                        ),
                      ),
                    );
                  },
                  onSwitchMode: widget.onSwitchMode == null
                      ? null
                      : () {
                          _closeMenu();
                          widget.onSwitchMode!();
                        },
                ),
        ),
      ),
      bottomNavigationBar: _BottomNav(
        casesActive: screen != _Screen.calendar,
        calendarActive: screen == _Screen.calendar,
        onCases: () => setState(() => screen = _Screen.list),
        onOffices: _openOffices,
        onCalendar: () {
          setState(() => screen = _Screen.calendar);
          _run(state.loadCalendar());
        },
      ),
      body: SafeArea(
        bottom: false,
        child: workspace == null
            ? const Center(child: CircularProgressIndicator())
            : switch (screen) {
                _Screen.list => _CaseListScreen(
                  state: state,
                  search: search,
                  onMenu: _openMenu,
                  onAccount: _account,
                  onFilter: (filter) => _run(state.setFilter(filter)),
                  onPage: (page) => _run(state.setPage(page)),
                  onOpenCase: (item) {
                    setState(() => screen = _Screen.caseView);
                    _run(state.load(caseId: item.id));
                  },
                ),
                _Screen.caseView => CasePage(
                  key: ValueKey(workspace.active?.id ?? 0),
                  state: state,
                  onChanged: _rebuild,
                  onMenu: _openMenu,
                  onAccount: _account,
                  onBack: () => setState(() => screen = _Screen.list),
                ),
                _Screen.templates => _TemplatesScreen(
                  state: state,
                  onMenu: _openMenu,
                  onAccount: _account,
                  onRun: _run,
                ),
                _Screen.calendar => _CalendarScreen(
                  state: state,
                  onMenu: _openMenu,
                  onAccount: _account,
                  onOpen: (item) {
                    setState(() => screen = _Screen.caseView);
                    _run(state.load(caseId: item.id));
                  },
                ),
              },
      ),
    );
  }
}

class _Menu extends StatelessWidget {
  const _Menu({
    required this.state,
    required this.screen,
    required this.onNewCase,
    required this.onTemplates,
    required this.onPrices,
    this.onSwitchMode,
  });

  final AppState state;
  final _Screen screen;
  final VoidCallback onNewCase;
  final VoidCallback onTemplates;
  final VoidCallback onPrices;
  final VoidCallback? onSwitchMode;

  @override
  Widget build(BuildContext context) {
    final workspace = state.workspace!;

    final inOffice = state.mode == 'office';

    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 8, 20, 16),
      children: [
          Row(
            children: [
              const Expanded(
                child: Text(
                  'Menu',
                  style: TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.w700,
                    color: casebookText,
                  ),
                ),
              ),
              IconButton(
                onPressed: () => Navigator.pop(context),
                icon: const Icon(Icons.close, color: casebookText),
              ),
            ],
          ),
          const SizedBox(height: 8),
          if (workspace.allows('CASE', 'create'))
            PurpleButton(
              icon: Icons.add,
              label: 'New Case',
              onPressed: onNewCase,
            ),
          Container(
            width: double.infinity,
            margin: const EdgeInsets.only(bottom: 16),
            padding: const EdgeInsets.fromLTRB(15, 15, 15, 4),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: casebookLine),
            ),
            child: Column(
              children: [
                _StatRow(
                  icon: Icons.layers_outlined,
                  label: 'Saved Templates',
                  selected: screen == _Screen.templates,
                  accent: const Color(0xFFD97706),
                  onTap: onTemplates,
                ),
                _StatRow(
                  icon: Icons.currency_rupee,
                  label: 'Prices',
                  selected: false,
                  accent: const Color(0xFFCA8A04),
                  onTap: onPrices,
                ),
              ],
            ),
          ),
          if (onSwitchMode != null)
            Material(
              color: const Color(0xFFEFF6FF),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(12),
                side: const BorderSide(color: Color(0xFFBFDBFE)),
              ),
              child: InkWell(
                onTap: onSwitchMode,
                borderRadius: BorderRadius.circular(12),
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Row(
                    children: [
                      Container(
                        width: 36,
                        height: 36,
                        decoration: BoxDecoration(
                          color: casebookBlue,
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: const Icon(
                          Icons.swap_horiz,
                          color: Colors.white,
                          size: 20,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              inOffice ? 'Office mode' : 'Personal mode',
                              style: const TextStyle(
                                color: casebookMuted,
                                fontSize: 12,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              inOffice
                                  ? 'Switch to Personal'
                                  : 'Switch to Office',
                              style: const TextStyle(
                                color: casebookBlue,
                                fontSize: 14,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ],
                        ),
                      ),
                      const Icon(Icons.chevron_right, color: casebookBlue),
                    ],
                  ),
                ),
              ),
            ),
        ],
    );
  }
}

class _CaseListScreen extends StatelessWidget {
  const _CaseListScreen({
    required this.state,
    required this.search,
    required this.onMenu,
    required this.onAccount,
    required this.onFilter,
    required this.onPage,
    required this.onOpenCase,
  });

  final AppState state;
  final TextEditingController search;
  final VoidCallback onMenu;
  final VoidCallback onAccount;
  final ValueChanged<String> onFilter;
  final ValueChanged<int> onPage;
  final ValueChanged<CaseSummary> onOpenCase;

  @override
  Widget build(BuildContext context) {
    final user = state.user;
    final cases = state.visibleCases;

    return ColoredBox(
      color: Colors.white,
      child: Column(
        children: [
          CasebookTopBar(
            title: state.mode == 'office' ? 'Office cases' : 'Personal cases',
            onMenu: onMenu,
            onAvatar: onAccount,
            avatarLetter: avatarLetter(state),
            notifications: state.workspace?.notifications ?? const [],
            subtitle: _AccountSubtitle(user: user),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 0),
            child: _CaseListTabs(
              filter: state.filter,
              counts: state.workspace?.counts ?? const {},
              onFilter: onFilter,
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: TextField(
              controller: search,
              decoration: casebookField('Search cases').copyWith(
                prefixIcon: const Icon(Icons.search, color: casebookMuted),
                hintText: 'Search cases...',
                labelText: null,
              ),
              onChanged: state.setSearch,
            ),
          ),
          const SizedBox(height: 12),
          if ((state.workspace?.lastPage ?? 1) > 1)
            _PageBar(
              page: state.workspace?.page ?? state.page,
              lastPage: state.workspace?.lastPage ?? 1,
              onPage: onPage,
            ),
          Expanded(
            child: _FilterSwipe(
              onSwipe: (direction) => _moveFilter(state.filter, direction, onFilter),
              child: cases.isEmpty
                  ? const Center(
                      child: Text(
                        'No cases in this list.',
                        style: TextStyle(color: casebookMuted),
                      ),
                    )
                  : ListView(
                      padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                      children: [
                        for (final item in cases)
                          _CaseTile(
                            item: item,
                            selected: false,
                            onTap: () => onOpenCase(item),
                          ),
                      ],
                    ),
            ),
          ),
        ],
      ),
    );
  }
}

class _AccountSubtitle extends StatelessWidget {
  const _AccountSubtitle({required this.user});

  final UserAccount? user;

  @override
  Widget build(BuildContext context) {
    final email = user?.email.trim() ?? '';
    final plan = user?.planName?.trim() ?? '';
    final used = user?.storageLabel?.trim() ?? '';
    final limit = user?.storageLimitLabel?.trim() ?? '';
    final storage = used.isEmpty
        ? null
        : (limit.isEmpty ? used : '$used of $limit');
    final count = user?.casesCount;
    final cases = count == null
        ? null
        : (user?.casesLimit == null
              ? '$count cases'
              : '$count of ${user?.casesLimit} cases');
    if (email.isEmpty && plan.isEmpty && storage == null && cases == null) {
      return const SizedBox.shrink();
    }

    return Padding(
      padding: const EdgeInsets.only(top: 2, bottom: 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (email.isNotEmpty)
            Text(email, style: const TextStyle(color: casebookMuted, fontSize: 12)),
          if (plan.isNotEmpty)
            Text(
              plan,
              style: const TextStyle(
                color: casebookText,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
          if (storage != null)
            Text(storage, style: const TextStyle(color: casebookMuted, fontSize: 12)),
          if (cases != null)
            Text(cases, style: const TextStyle(color: casebookMuted, fontSize: 12)),
        ],
      ),
    );
  }
}

class _PageBar extends StatelessWidget {
  const _PageBar({
    required this.page,
    required this.lastPage,
    required this.onPage,
  });

  final int page;
  final int lastPage;
  final ValueChanged<int> onPage;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(8, 0, 8, 8),
      child: Row(
        children: [
          TextButton(
            onPressed: page > 1 ? () => onPage(page - 1) : null,
            child: const Text('Previous'),
          ),
          Expanded(
            child: Text(
              '$page of $lastPage',
              textAlign: TextAlign.center,
              style: const TextStyle(
                color: casebookMuted,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          TextButton(
            onPressed: page < lastPage ? () => onPage(page + 1) : null,
            child: const Text('Next'),
          ),
        ],
      ),
    );
  }
}

void _moveFilter(String filter, int direction, ValueChanged<String> onFilter) {
  final index = _CaseListTabs.labels.indexWhere(
    (label) => _CaseListTabs.matches(label, filter),
  );
  final next = (index < 0 ? 0 : index) + direction;
  if (next < 0 || next >= _CaseListTabs.labels.length) {
    return;
  }
  onFilter(_CaseListTabs.labels[next]);
}

class _FilterSwipe extends StatefulWidget {
  const _FilterSwipe({required this.onSwipe, required this.child});

  final ValueChanged<int> onSwipe;
  final Widget child;

  @override
  State<_FilterSwipe> createState() => _FilterSwipeState();
}

class _FilterSwipeState extends State<_FilterSwipe> {
  Offset? _start;

  @override
  Widget build(BuildContext context) {
    return Listener(
      behavior: HitTestBehavior.translucent,
      onPointerDown: (event) => _start = event.position,
      onPointerCancel: (_) => _start = null,
      onPointerUp: (event) {
        final start = _start;
        _start = null;
        if (start == null) {
          return;
        }
        final delta = event.position - start;
        if (delta.dx.abs() < 48 || delta.dx.abs() < delta.dy.abs()) {
          return;
        }
        widget.onSwipe(delta.dx < 0 ? 1 : -1);
      },
      child: widget.child,
    );
  }
}

class _CaseListTabs extends StatefulWidget {
  const _CaseListTabs({
    required this.filter,
    required this.counts,
    required this.onFilter,
  });

  final String filter;
  final Map<String, int> counts;
  final ValueChanged<String> onFilter;

  static const labels = [
    'All',
    'Today',
    'Tomorrow',
    'Upcoming',
    'Starred',
    'Unscheduled',
    'District court',
    'High court',
    'Supreme court',
  ];

  static bool matches(String label, String filter) {
    return switch (label) {
      'All' => filter == 'All' || filter == 'All Cases',
      'Today' => filter == 'Today' || filter == "Today's Hearings",
      _ => filter == label,
    };
  }

  @override
  State<_CaseListTabs> createState() => _CaseListTabsState();
}

class _CaseListTabsState extends State<_CaseListTabs> {
  final _controller = ScrollController();
  double _tabWidth = 0;
  double? _originX;
  double? _originY;
  double _originOffset = 0;
  bool _dragging = false;
  Duration? _lastTime;
  double? _lastX;
  double _velocity = 0;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  void didUpdateWidget(covariant _CaseListTabs oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.filter != widget.filter) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _revealSelected());
    }
  }

  int _count(String label) {
    final counts = widget.counts;
    return switch (label) {
      'All' => counts['All'] ?? counts['All Cases'] ?? 0,
      'Today' => counts['Today'] ?? counts["Today's Hearings"] ?? 0,
      _ => counts[label] ?? 0,
    };
  }

  void _revealSelected() {
    if (!_controller.hasClients || _tabWidth <= 0) {
      return;
    }
    final index = _CaseListTabs.labels.indexWhere(
      (label) => _CaseListTabs.matches(label, widget.filter),
    );
    if (index < 0) {
      return;
    }
    final position = _controller.position;
    final start = index * _tabWidth;
    final end = start + _tabWidth;
    var target = position.pixels;
    if (start < position.pixels) {
      target = start;
    } else if (end > position.pixels + position.viewportDimension) {
      target = end - position.viewportDimension;
    }
    _controller.animateTo(
      target.clamp(0, position.maxScrollExtent),
      duration: const Duration(milliseconds: 220),
      curve: Curves.easeOut,
    );
  }

  void _onDown(PointerDownEvent event) {
    _originX = event.position.dx;
    _originY = event.position.dy;
    _originOffset = _controller.hasClients ? _controller.offset : 0;
    _dragging = false;
    _velocity = 0;
    _lastTime = event.timeStamp;
    _lastX = event.position.dx;
  }

  void _onMove(PointerMoveEvent event) {
    final origin = _originX;
    if (origin == null || !_controller.hasClients) {
      return;
    }
    final now = event.timeStamp;
    final previousTime = _lastTime;
    final previousX = _lastX;
    if (previousTime != null && previousX != null) {
      final seconds = (now - previousTime).inMicroseconds / 1000000;
      if (seconds > 0) {
        _velocity = (event.position.dx - previousX) / seconds;
      }
    }
    _lastTime = now;
    _lastX = event.position.dx;
    final dx = event.position.dx - origin;
    final dy = event.position.dy - (_originY ?? event.position.dy);
    if (!_dragging && (dx.abs() < 18 || dx.abs() < dy.abs())) {
      return;
    }
    _dragging = true;
    final max = _controller.position.maxScrollExtent;
    _controller.jumpTo((_originOffset - dx).clamp(0.0, max));
  }

  void _onUp(PointerUpEvent event) {
    if (_dragging && _controller.hasClients) {
      final max = _controller.position.maxScrollExtent;
      final target = (_controller.offset - _velocity * 0.12).clamp(0.0, max);
      _controller.animateTo(
        target,
        duration: const Duration(milliseconds: 260),
        curve: Curves.easeOut,
      );
    }
    _originX = null;
    _originY = null;
    _dragging = false;
  }

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 52,
      width: double.infinity,
      child: LayoutBuilder(
        builder: (context, constraints) {
          final tabWidth = constraints.maxWidth / 3;
          _tabWidth = tabWidth;
          return Listener(
            behavior: HitTestBehavior.opaque,
            onPointerDown: _onDown,
            onPointerMove: _onMove,
            onPointerUp: _onUp,
            onPointerCancel: (_) {
              _originX = null;
              _originY = null;
              _dragging = false;
            },
            child: SingleChildScrollView(
              controller: _controller,
              scrollDirection: Axis.horizontal,
              physics: const NeverScrollableScrollPhysics(),
              child: Row(
                children: [
                  for (final label in _CaseListTabs.labels)
                    SizedBox(
                      width: tabWidth,
                      child: InkWell(
                      onTap: () => widget.onFilter(label),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.end,
                        children: [
                          Text(
                            label,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              color: _CaseListTabs.matches(label, widget.filter)
                                  ? casebookMenu
                                  : casebookMuted,
                              fontSize: 14,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          Text(
                            '${_count(label)}',
                            style: TextStyle(
                              color: _CaseListTabs.matches(label, widget.filter)
                                  ? casebookMenu
                                  : casebookMuted,
                              fontSize: 11,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const SizedBox(height: 6),
                          Container(
                            height: 2,
                            width: 36,
                            color: _CaseListTabs.matches(label, widget.filter)
                                ? casebookMenu
                                : Colors.transparent,
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

class _StatRow extends StatelessWidget {
  const _StatRow({
    required this.icon,
    required this.label,
    required this.selected,
    required this.onTap,
    this.accent,
  });

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback onTap;
  final Color? accent;

  @override
  Widget build(BuildContext context) {
    final color = selected ? casebookMenu : (accent ?? casebookMuted);
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Row(
          children: [
            Icon(icon, size: 16, color: color),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                label,
                style: TextStyle(
                  color: selected ? color : casebookText,
                  fontSize: 14,
                  fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _CaseTile extends StatelessWidget {
  const _CaseTile({
    required this.item,
    required this.selected,
    required this.onTap,
  });

  final CaseSummary item;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: selected ? const Color(0xFFF5F3FF) : Colors.white,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(12),
          side: BorderSide(color: selected ? casebookPurple : casebookLine),
        ),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(12),
          child: Padding(
            padding: const EdgeInsets.all(15),
            child: Row(
              children: [
                Icon(
                  Icons.folder,
                  size: 20,
                  color: selected ? casebookPurple : casebookBlue,
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              item.title,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                color: casebookText,
                                fontSize: 15,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                          if (item.isPinned) ...[
                            const SizedBox(width: 6),
                            const Icon(
                              Icons.star,
                              size: 18,
                              color: Color(0xFFEAB308),
                            ),
                          ],
                        ],
                      ),
                      if (item.partiesLabel.isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(top: 4),
                          child: Text(
                            item.partiesLabel,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: casebookMuted,
                              fontSize: 12,
                            ),
                          ),
                        ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 6,
                        runSpacing: 6,
                        children: [
                          _ListChip(
                            label: PriorityColors.label(item.priority),
                            background: PriorityColors.background(item.priority),
                            foreground: PriorityColors.foreground(item.priority),
                          ),
                          _ListChip(
                            label: CaseStatus.label(item.status),
                            background: CaseStatus.background(item.status),
                            foreground: CaseStatus.foreground(item.status),
                          ),
                          _ListChip(
                            label: _hearingLabel(item.nextHearing),
                            background: _hearingIsToday(item.nextHearing)
                                ? const Color(0xFFFEE2E2)
                                : const Color(0xFFF3F4F6),
                            foreground: _hearingIsToday(item.nextHearing)
                                ? const Color(0xFFB91C1C)
                                : const Color(0xFF4B5563),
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
      ),
    );
  }
}

String _hearingLabel(String? value) {
  if (value == null || value.isEmpty) {
    return 'No hearing';
  }
  if (_hearingIsToday(value)) {
    return 'Today';
  }
  return formatDay(value);
}

bool _hearingIsToday(String? value) {
  final date = DateTime.tryParse(value ?? '');
  if (date == null) {
    return false;
  }
  final now = DateTime.now();
  return date.year == now.year && date.month == now.month && date.day == now.day;
}

class _ListChip extends StatelessWidget {
  const _ListChip({
    required this.label,
    required this.background,
    required this.foreground,
  });

  final String label;
  final Color background;
  final Color foreground;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(4),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: foreground,
          fontSize: 10,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }
}

class _OfficesDialog extends StatefulWidget {
  const _OfficesDialog({required this.state});

  final AppState state;

  @override
  State<_OfficesDialog> createState() => _OfficesDialogState();
}

class _OfficesDialogState extends State<_OfficesDialog> {
  final name = TextEditingController();
  final city = TextEditingController();
  final address = TextEditingController();
  OfficeRecord? editing;
  bool creating = false;
  bool busy = false;
  String? error;

  @override
  void initState() {
    super.initState();
    widget.state.addListener(_refresh);
  }

  @override
  void dispose() {
    widget.state.removeListener(_refresh);
    name.dispose();
    city.dispose();
    address.dispose();
    super.dispose();
  }

  void _refresh() {
    if (mounted) {
      setState(() {});
    }
  }

  List<OfficeRecord> get offices =>
      widget.state.workspace?.offices ?? const <OfficeRecord>[];

  void _showCreate() {
    setState(() {
      creating = true;
      editing = null;
      error = null;
      name.clear();
      city.clear();
      address.clear();
    });
  }

  void _showEdit(OfficeRecord office) {
    setState(() {
      creating = false;
      editing = office;
      error = null;
      name.text = office.name;
      city.text = office.city ?? '';
      address.text = office.address ?? '';
    });
  }

  void _showList() {
    setState(() {
      creating = false;
      editing = null;
      error = null;
    });
  }

  Future<void> _save() async {
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await widget.state.saveOffice(
        id: editing?.id,
        name: name.text,
        city: city.text,
        address: address.text,
      );
      if (mounted) {
        _showList();
      }
    } catch (failure) {
      if (mounted) {
        setState(() => error = '$failure');
      }
    } finally {
      if (mounted) {
        setState(() => busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final formOpen = creating || editing != null;
    return AlertDialog(
      backgroundColor: Colors.white,
      title: Row(
        children: [
          Expanded(
            child: Text(
              formOpen
                  ? (editing == null ? 'Create office' : 'Edit office')
                  : 'Offices',
            ),
          ),
          if (!formOpen)
            TextButton.icon(
              onPressed: busy ? null : _showCreate,
              style: TextButton.styleFrom(
                visualDensity: VisualDensity.compact,
                foregroundColor: Colors.white,
                backgroundColor: casebookBlue,
                padding: const EdgeInsets.symmetric(horizontal: 8),
              ),
              icon: const Icon(Icons.add, size: 18),
              label: const Text('Create office'),
            ),
        ],
      ),
      content: SizedBox(
        width: 360,
        child: formOpen
            ? Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  TextField(
                    controller: name,
                    decoration: casebookField('Office name'),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: city,
                    decoration: casebookField('City'),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: address,
                    decoration: casebookField('Address'),
                  ),
                  if (error != null) ...[
                    const SizedBox(height: 10),
                    Text(error!, style: const TextStyle(color: Color(0xFFDC2626))),
                  ],
                ],
              )
            : Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (offices.isEmpty)
                    const Text('No offices yet.')
                  else
                    ConstrainedBox(
                      constraints: const BoxConstraints(maxHeight: 280),
                      child: ListView(
                        shrinkWrap: true,
                        children: [
                          for (final office in offices)
                            ListTile(
                              contentPadding: EdgeInsets.zero,
                              title: Text(office.name),
                              subtitle: office.city == null && office.address == null
                                  ? null
                                  : Text(
                                      [
                                        if (office.city != null) office.city,
                                        if (office.address != null) office.address,
                                      ].join(', '),
                                    ),
                              trailing: TextButton(
                                onPressed: busy ? null : () => _showEdit(office),
                                child: const Text('Edit'),
                              ),
                            ),
                        ],
                      ),
                    ),
                ],
              ),
      ),
      actions: formOpen
          ? [
              TextButton(
                onPressed: busy ? null : _showList,
                child: const Text('Cancel'),
              ),
              TextButton(
                onPressed: busy ? null : _save,
                child: const Text('Save'),
              ),
            ]
          : [
              TextButton(
                onPressed: () => Navigator.pop(context),
                child: const Text('Close'),
              ),
            ],
    );
  }
}

class _BottomNav extends StatelessWidget {
  const _BottomNav({
    required this.casesActive,
    required this.calendarActive,
    required this.onCases,
    required this.onOffices,
    required this.onCalendar,
  });

  final bool casesActive;
  final bool calendarActive;
  final VoidCallback onCases;
  final VoidCallback onOffices;
  final VoidCallback onCalendar;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        border: Border(top: BorderSide(color: casebookLine)),
      ),
      padding: const EdgeInsets.fromLTRB(8, 8, 8, 8),
      child: SafeArea(
        top: false,
        child: Row(
          mainAxisAlignment: MainAxisAlignment.spaceAround,
          children: [
            _NavItem(
              icon: Icons.folder_outlined,
              label: 'Cases',
              active: casesActive,
              onTap: onCases,
            ),
            _NavItem(
              icon: Icons.domain,
              label: 'Offices',
              active: false,
              onTap: onOffices,
            ),
            _NavItem(
              icon: Icons.calendar_today_outlined,
              label: 'Calendar',
              active: calendarActive,
              onTap: onCalendar,
            ),
          ],
        ),
      ),
    );
  }
}

class _NavItem extends StatelessWidget {
  const _NavItem({
    required this.icon,
    required this.label,
    required this.active,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = active ? Colors.white : casebookMuted;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(20),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        decoration: BoxDecoration(
          color: active ? casebookMenu : Colors.transparent,
          borderRadius: BorderRadius.circular(20),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 20, color: color),
            const SizedBox(height: 4),
            Text(
              label,
              style: TextStyle(
                color: color,
                fontSize: 12,
                fontWeight: FontWeight.w600,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _TemplatesScreen extends StatelessWidget {
  const _TemplatesScreen({
    required this.state,
    required this.onMenu,
    required this.onAccount,
    required this.onRun,
  });

  final AppState state;
  final VoidCallback onMenu;
  final VoidCallback onAccount;
  final Future<void> Function(Future<void> action) onRun;

  @override
  Widget build(BuildContext context) {
    final templates = state.workspace?.templates ?? [];

    return ColoredBox(
      color: Colors.white,
      child: Column(
        children: [
          CasebookTopBar(
            title: 'Templates Library',
            onMenu: onMenu,
            onAvatar: onAccount,
            avatarLetter: avatarLetter(state),
            notifications: state.workspace?.notifications ?? const [],
          ),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
              children: [
                PurpleButton(
                  icon: Icons.add,
                  label: 'New Template',
                  onPressed: () =>
                      onRun(openTemplateForm(context, state).then((_) {})),
                ),
                Row(
                  children: [
                    const Icon(
                      Icons.folder,
                      size: 20,
                      color: Color(0xFFD97706),
                    ),
                    const SizedBox(width: 10),
                    const Expanded(
                      child: Text(
                        'Templates',
                        style: TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w700,
                          color: casebookText,
                        ),
                      ),
                    ),
                    IconButton(
                      onPressed: () =>
                          onRun(openTemplateForm(context, state).then((_) {})),
                      icon: const Icon(
                        Icons.add_circle_outline,
                        color: casebookBlue,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                if (templates.isEmpty)
                  const Text(
                    'No saved templates yet.',
                    style: TextStyle(color: casebookMuted),
                  )
                else
                  for (final template in templates)
                    WhiteCard(
                      child: Row(
                        children: [
                          Expanded(
                            child: Text(
                              template.title,
                              style: const TextStyle(
                                color: casebookText,
                                fontSize: 15,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                          _MiniButton(
                            label: 'Edit',
                            onTap: () =>
                                openTemplateEditor(context, state, template),
                          ),
                          const SizedBox(width: 8),
                          _MiniButton(
                            label: 'View',
                            onTap: () async {
                              final file = await state.download(
                                template.exportUrl,
                                '${template.title}.doc',
                              );
                              if (context.mounted) {
                                showSavedFile(context, file);
                              }
                            },
                          ),
                        ],
                      ),
                    ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _MiniButton extends StatelessWidget {
  const _MiniButton({required this.label, required this.onTap});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return TextButton(
      style: TextButton.styleFrom(
        backgroundColor: const Color(0xFFF3F4F6),
        foregroundColor: casebookText,
        minimumSize: Size.zero,
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(6)),
      ),
      onPressed: onTap,
      child: Text(
        label,
        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
      ),
    );
  }
}

class _CalendarScreen extends StatefulWidget {
  const _CalendarScreen({
    required this.state,
    required this.onMenu,
    required this.onAccount,
    required this.onOpen,
  });

  final AppState state;
  final VoidCallback onMenu;
  final VoidCallback onAccount;
  final ValueChanged<CaseSummary> onOpen;

  @override
  State<_CalendarScreen> createState() => _CalendarScreenState();
}

class _CalendarScreenState extends State<_CalendarScreen> {
  late DateTime month = DateTime(DateTime.now().year, DateTime.now().month);
  String? selected;
  bool assignment = false;

  static const _assignRoles = {
    'admin': 'Admin',
    'co-admin': 'Co-admin',
    'elder': 'Elder',
    'member': 'Member',
  };

  Future<void> _assign(CaseSummary item) async {
    final email = TextEditingController();
    var role = 'member';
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
                title: const Text('Assign'),
                content: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    TextField(
                      controller: email,
                      keyboardType: TextInputType.emailAddress,
                      decoration: casebookField('Email'),
                    ),
                    const SizedBox(height: 12),
                    DropdownButtonFormField<String>(
                      initialValue: role,
                      decoration: casebookField('Role'),
                      items: [
                        for (final entry in _assignRoles.entries)
                          DropdownMenuItem(
                            value: entry.key,
                            child: Text(entry.value),
                          ),
                      ],
                      onChanged: busy
                          ? null
                          : (value) {
                              if (value != null) {
                                setLocal(() => role = value);
                              }
                            },
                    ),
                    if (error.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      Text(
                        error,
                        style: const TextStyle(color: Color(0xFFDC2626)),
                      ),
                    ],
                  ],
                ),
                actions: [
                  TextButton(
                    onPressed: busy
                        ? null
                        : () => Navigator.pop(dialogContext),
                    child: const Text('Cancel'),
                  ),
                  TextButton(
                    onPressed: busy
                        ? null
                        : () async {
                            final address = email.text.trim();
                            if (address.isEmpty) {
                              setLocal(() => error = 'Enter an email.');
                              return;
                            }
                            setLocal(() {
                              busy = true;
                              error = '';
                            });
                            try {
                              await widget.state.assignPerson(
                                item.id,
                                address,
                                role,
                              );
                              if (dialogContext.mounted) {
                                Navigator.pop(dialogContext);
                              }
                            } catch (failure) {
                              setLocal(() {
                                busy = false;
                                error = failure.toString();
                              });
                            }
                          },
                    child: const Text('Add'),
                  ),
                ],
              );
            },
          );
        },
      );
    } finally {
      email.dispose();
    }
  }

  @override
  Widget build(BuildContext context) {
    final cases = widget.state.calendarCases.isNotEmpty
        ? widget.state.calendarCases
        : (widget.state.workspace?.cases ?? []);
    final firstWeekday = DateTime(month.year, month.month).weekday % 7;
    final days = DateTime(month.year, month.month + 1, 0).day;
    final cells = <int?>[
      for (var i = 0; i < firstWeekday; i++) null,
      for (var day = 1; day <= days; day++) day,
    ];
    const months = [
      'January',
      'February',
      'March',
      'April',
      'May',
      'June',
      'July',
      'August',
      'September',
      'October',
      'November',
      'December',
    ];
    final selectedCases = selected == null
        ? <CaseSummary>[]
        : cases.where((item) => item.nextHearing == selected).toList();

    return ColoredBox(
      color: Colors.white,
      child: Column(
        children: [
          CasebookTopBar(
            title: 'Calendar',
            onMenu: widget.onMenu,
            onAvatar: widget.onAccount,
            avatarLetter: avatarLetter(widget.state),
            notifications: widget.state.workspace?.notifications ?? const [],
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 4, 20, 0),
            child: Row(
              children: [
                for (final entry in const [
                  (false, 'Calendar'),
                  (true, 'Case Assignment'),
                ])
                  Expanded(
                    child: InkWell(
                      onTap: () => setState(() => assignment = entry.$1),
                      child: Column(
                        children: [
                          Text(
                            entry.$2,
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              color: assignment == entry.$1
                                  ? casebookMenu
                                  : casebookMuted,
                              fontSize: 14,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const SizedBox(height: 8),
                          Container(
                            height: 2,
                            color: assignment == entry.$1
                                ? casebookMenu
                                : Colors.transparent,
                          ),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
          ),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    IconButton(
                      onPressed: () => setState(
                        () => month = DateTime(month.year, month.month - 1),
                      ),
                      icon: const Icon(
                        Icons.chevron_left,
                        color: casebookPurple,
                      ),
                    ),
                    Text(
                      '${months[month.month - 1]} ${month.year}',
                      style: const TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.w700,
                        color: casebookText,
                      ),
                    ),
                    IconButton(
                      onPressed: () => setState(
                        () => month = DateTime(month.year, month.month + 1),
                      ),
                      icon: const Icon(
                        Icons.chevron_right,
                        color: casebookPurple,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    for (final label in ['S', 'M', 'T', 'W', 'T', 'F', 'S'])
                      Expanded(
                        child: Center(
                          child: Text(
                            label,
                            style: const TextStyle(
                              color: casebookMuted,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 8),
                GridView.count(
                  crossAxisCount: 7,
                  childAspectRatio: 0.62,
                  mainAxisSpacing: 6,
                  crossAxisSpacing: 6,
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  children: [
                    for (final day in cells)
                      if (day == null)
                        const SizedBox.shrink()
                      else
                        _DayCell(
                          day: day,
                          count: cases
                              .where((item) => item.nextHearing == _date(day))
                              .length,
                          selected: selected == _date(day),
                          onTap: () => setState(() => selected = _date(day)),
                        ),
                  ],
                ),
                if (selected != null) ...[
                  const SizedBox(height: 16),
                  Text(
                    formatDay(selected),
                    style: const TextStyle(
                      fontWeight: FontWeight.w700,
                      color: casebookText,
                    ),
                  ),
                  const SizedBox(height: 10),
                  if (selectedCases.isEmpty)
                    const Text(
                      'No hearings on this day.',
                      style: TextStyle(color: casebookMuted),
                    )
                  else
                    for (final item in selectedCases)
                      WhiteCard(
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Expanded(
                              child: InkWell(
                                onTap: () => widget.onOpen(item),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      item.title,
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w700,
                                        color: casebookText,
                                      ),
                                    ),
                                    if (item.partiesLabel.isNotEmpty)
                                      Padding(
                                        padding: const EdgeInsets.only(top: 4),
                                        child: Text(
                                          item.partiesLabel,
                                          style: const TextStyle(
                                            color: casebookMuted,
                                            fontSize: 12,
                                          ),
                                        ),
                                      ),
                                    Padding(
                                      padding: const EdgeInsets.only(top: 4),
                                      child: Text(
                                        item.court,
                                        style: const TextStyle(
                                          color: casebookMuted,
                                          fontSize: 12,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                            if (assignment) ...[
                              const SizedBox(width: 8),
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.end,
                                children: [
                                  for (final person in item.assignedPeople)
                                    Padding(
                                      padding: const EdgeInsets.only(bottom: 4),
                                      child: Text(
                                        person.email,
                                        textAlign: TextAlign.right,
                                        style: const TextStyle(
                                          color: casebookText,
                                          fontSize: 12,
                                          fontWeight: FontWeight.w600,
                                        ),
                                      ),
                                    ),
                                  if (widget.state.user?.id == item.userId)
                                    TextButton(
                                      onPressed: () => _assign(item),
                                      style: TextButton.styleFrom(
                                        foregroundColor: casebookMenu,
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 8,
                                        ),
                                        minimumSize: Size.zero,
                                        tapTargetSize:
                                            MaterialTapTargetSize.shrinkWrap,
                                      ),
                                      child: const Text(
                                        'Assign',
                                        style: TextStyle(
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ),
                                ],
                              ),
                            ],
                          ],
                        ),
                      ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }

  String _date(int day) =>
      '${month.year.toString().padLeft(4, '0')}-${month.month.toString().padLeft(2, '0')}-${day.toString().padLeft(2, '0')}';
}

class _DayCell extends StatelessWidget {
  const _DayCell({
    required this.day,
    required this.count,
    required this.selected,
    required this.onTap,
  });

  final int day;
  final int count;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final hasCases = count > 0;
    final foreground = hasCases || selected ? Colors.white : casebookText;

    return Material(
      color: hasCases
          ? const Color(0xFF006400)
          : selected
          ? casebookPurple
          : const Color(0xFFF7F5FB),
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Text(
              '$day',
              style: TextStyle(
                color: foreground,
                fontSize: 16,
                fontWeight: FontWeight.w700,
              ),
            ),
            if (hasCases) ...[
              const SizedBox(height: 4),
              Text(
                '$count',
                style: const TextStyle(
                  color: Colors.white,
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
