import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../app_state.dart';
import '../models.dart';
import '../theme.dart';
import 'case_page.dart';
import 'chrome.dart';
import 'forms.dart';
import 'prices_page.dart';

enum _Screen { list, caseView, templates, calendar, offices, clone }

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
  final officesKey = GlobalKey<_OfficesScreenState>();
  final casePageKey = GlobalKey<CasePageState>();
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
      await widget.state.runBusy(() => action);
    } on Exception catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _loadMoreCases() async {
    final state = widget.state;
    if (!state.hasMoreCases || state.loadingMore || state.busy) {
      return;
    }
    try {
      await state.loadMore();
      if (mounted) {
        setState(() {});
      }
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

  void _leaveCase() => setState(() => screen = _Screen.list);

  void _openMenu() => scaffoldKey.currentState?.openDrawer();

  void _closeMenu() => scaffoldKey.currentState?.closeDrawer();

  void _openOffices() {
    if (widget.state.mode != 'office') {
      setState(() => screen = _Screen.list);
      return;
    }
    setState(() => screen = _Screen.offices);
  }

  void _goToCasesList() => setState(() => screen = _Screen.list);

  void _onSystemBack() {
    if (scaffoldKey.currentState?.isDrawerOpen ?? false) {
      _closeMenu();
      return;
    }

    switch (screen) {
      case _Screen.caseView:
        if (casePageKey.currentState?.handleSystemBack() ?? false) {
          return;
        }
        _leaveCase();
        return;
      case _Screen.templates:
      case _Screen.calendar:
      case _Screen.clone:
        _goToCasesList();
        return;
      case _Screen.offices:
        if (officesKey.currentState?.handleSystemBack() ?? false) {
          return;
        }
        _goToCasesList();
        return;
      case _Screen.list:
        SystemNavigator.pop();
        return;
    }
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

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) {
        if (didPop) {
          return;
        }
        _onSystemBack();
      },
      child: Scaffold(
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
                    onCloneCase: () {
                      _closeMenu();
                      setState(() => screen = _Screen.clone);
                    },
                    onPrices: () {
                      _closeMenu();
                      Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => PricesPage(
                            api: state.api,
                            notifications:
                                state.workspace?.notifications ?? const [],
                            onApproveShare: state.approveShare,
                            onApproveOfficeJoin: state.approveOfficeJoin,
                            onApproveCaseClone: state.approveCaseClone,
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
          showCases:
              state.allows('CASE', 'view') || state.allows('CASE', 'create'),
          showOffices: state.mode == 'office',
          casesActive:
              screen == _Screen.list ||
              screen == _Screen.caseView ||
              screen == _Screen.templates ||
              screen == _Screen.clone,
          officesActive: screen == _Screen.offices,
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
          child: Stack(
            children: [
              workspace == null
                  ? const CasebookLoadingView()
                  : switch (screen) {
                      _Screen.list => _CaseListScreen(
                        state: state,
                        search: search,
                        onMenu: _openMenu,
                        onAccount: _account,
                        onFilter: (filter) => _run(state.setFilter(filter)),
                        onLoadMore: () => _loadMoreCases(),
                        onChanged: _rebuild,
                        onOpenCase: (item) {
                          setState(() => screen = _Screen.caseView);
                          _run(state.load(caseId: item.id));
                        },
                      ),
                      _Screen.caseView => CasePage(
                        key: casePageKey,
                        state: state,
                        onChanged: _rebuild,
                        onMenu: _openMenu,
                        onAccount: _account,
                        onBack: _leaveCase,
                      ),
                      _Screen.templates => _TemplatesScreen(
                        state: state,
                        onMenu: _openMenu,
                        onAccount: _account,
                        onRun: _run,
                      ),
                      _Screen.offices => _OfficesScreen(
                        key: officesKey,
                        state: state,
                        onMenu: _openMenu,
                        onAccount: _account,
                        onOpenCase: (id) {
                          setState(() => screen = _Screen.caseView);
                          _run(state.load(caseId: id));
                        },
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
                      _Screen.clone => _CloneCaseScreen(
                        state: state,
                        onMenu: _openMenu,
                        onAccount: _account,
                      ),
                    },
              if (state.busy && workspace != null)
                const ColoredBox(
                  color: Color(0x8FFFFFFF),
                  child: CasebookLoadingView(),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _CloneCaseScreen extends StatefulWidget {
  const _CloneCaseScreen({
    required this.state,
    required this.onMenu,
    required this.onAccount,
  });

  final AppState state;
  final VoidCallback onMenu;
  final VoidCallback onAccount;

  @override
  State<_CloneCaseScreen> createState() => _CloneCaseScreenState();
}

class _CloneCaseScreenState extends State<_CloneCaseScreen> {
  final uniqueId = TextEditingController();
  String? error;
  String? status;
  bool busy = false;

  @override
  void dispose() {
    uniqueId.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final value = uniqueId.text.trim();
    if (value.isEmpty) {
      setState(() {
        error = 'Enter a case unique id.';
        status = null;
      });
      return;
    }

    setState(() {
      busy = true;
      error = null;
      status = null;
    });
    try {
      await widget.state.requestCloneCase(value);
      if (!mounted) {
        return;
      }
      setState(() {
        status = 'Clone approval request sent.';
        uniqueId.clear();
      });
    } catch (failure) {
      if (!mounted) {
        return;
      }
      setState(() => error = '$failure');
    } finally {
      if (mounted) {
        setState(() => busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        CasebookTopBar(
          title: 'Clone case',
          onMenu: widget.onMenu,
          onAvatar: widget.onAccount,
          avatarLetter: avatarLetter(widget.state),
          notifications: widget.state.workspace?.notifications ?? const [],
          onApproveShare: widget.state.approveShare,
          onApproveOfficeJoin: widget.state.approveOfficeJoin,
          onApproveCaseClone: widget.state.approveCaseClone,
        ),
        Expanded(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
            children: [
              const Text(
                'Enter a case unique id to request approval from the case creator. After approval, the case and documents are copied to your joined office.',
                style: TextStyle(color: casebookMuted, fontSize: 14),
              ),
              const SizedBox(height: 16),
              TextField(
                controller: uniqueId,
                enabled: !busy,
                decoration: casebookField('Case unique id'),
              ),
              if (error != null) ...[
                const SizedBox(height: 10),
                Text(
                  error!,
                  style: const TextStyle(
                    color: Color(0xFFDC2626),
                    fontSize: 13,
                  ),
                ),
              ],
              if (status != null) ...[
                const SizedBox(height: 10),
                Text(
                  status!,
                  style: const TextStyle(
                    color: Color(0xFF047857),
                    fontSize: 13,
                  ),
                ),
              ],
              const SizedBox(height: 16),
              PurpleButton(
                icon: Icons.send_outlined,
                label: busy ? 'Sending…' : 'Send approval',
                onPressed: () {
                  if (!busy) {
                    _submit();
                  }
                },
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _Menu extends StatelessWidget {
  const _Menu({
    required this.state,
    required this.screen,
    required this.onNewCase,
    required this.onTemplates,
    required this.onCloneCase,
    required this.onPrices,
    this.onSwitchMode,
  });

  final AppState state;
  final _Screen screen;
  final VoidCallback onNewCase;
  final VoidCallback onTemplates;
  final VoidCallback onCloneCase;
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
              if (workspace.allows('CASE', 'create'))
                _StatRow(
                  icon: Icons.copy_outlined,
                  label: 'Clone case',
                  selected: screen == _Screen.clone,
                  accent: const Color(0xFF6523EE),
                  onTap: onCloneCase,
                ),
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
    required this.onLoadMore,
    required this.onOpenCase,
    required this.onChanged,
  });

  final AppState state;
  final TextEditingController search;
  final VoidCallback onMenu;
  final VoidCallback onAccount;
  final ValueChanged<String> onFilter;
  final VoidCallback onLoadMore;
  final ValueChanged<CaseSummary> onOpenCase;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    final user = state.user;
    final cases = state.visibleCases;

    return ColoredBox(
      color: Colors.white,
      child: Column(
        children: [
          CasebookTopBar(
            title: 'Cases',
            onMenu: onMenu,
            onAvatar: onAccount,
            avatarLetter: avatarLetter(state),
            notifications: state.workspace?.notifications ?? const [],
            onApproveShare: state.approveShare,
            onApproveOfficeJoin: state.approveOfficeJoin,
            onApproveCaseClone: state.approveCaseClone,
            subtitle: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const SizedBox(height: 6),
                _ModeBadge(office: state.mode == 'office'),
                const SizedBox(height: 4),
                _AccountSubtitle(user: user),
              ],
            ),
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
          Expanded(
            child: _FilterSwipe(
              onSwipe: (direction) =>
                  _moveFilter(state.filter, direction, onFilter),
              child: cases.isEmpty
                  ? const Center(
                      child: Text(
                        'No cases in this list.',
                        style: TextStyle(color: casebookMuted),
                      ),
                    )
                  : _CaseListScroller(
                      cases: cases,
                      hasMore: state.hasMoreCases,
                      loadingMore: state.loadingMore,
                      canLoadMore:
                          state.hasMoreCases &&
                          !state.loadingMore &&
                          !state.busy,
                      onLoadMore: onLoadMore,
                      onOpenCase: onOpenCase,
                      onStar: state.allows('STAR_CASE', 'edit')
                          ? (item) async {
                              await state.toggleStar(item.id);
                              onChanged();
                            }
                          : null,
                      onPin: state.allows('PIN_CASE', 'edit')
                          ? (item) async {
                              await state.togglePin(item.id);
                              onChanged();
                            }
                          : null,
                    ),
            ),
          ),
        ],
      ),
    );
  }
}

class _CaseListScroller extends StatefulWidget {
  const _CaseListScroller({
    required this.cases,
    required this.hasMore,
    required this.loadingMore,
    required this.canLoadMore,
    required this.onLoadMore,
    required this.onOpenCase,
    this.onStar,
    this.onPin,
  });

  final List<CaseSummary> cases;
  final bool hasMore;
  final bool loadingMore;
  final bool canLoadMore;
  final VoidCallback onLoadMore;
  final ValueChanged<CaseSummary> onOpenCase;
  final Future<void> Function(CaseSummary item)? onStar;
  final Future<void> Function(CaseSummary item)? onPin;

  @override
  State<_CaseListScroller> createState() => _CaseListScrollerState();
}

class _CaseListScrollerState extends State<_CaseListScroller> {
  final _controller = ScrollController();

  @override
  void initState() {
    super.initState();
    _controller.addListener(_onScroll);
    WidgetsBinding.instance.addPostFrameCallback((_) => _maybeLoadMore());
  }

  @override
  void didUpdateWidget(covariant _CaseListScroller oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.cases.length != widget.cases.length ||
        oldWidget.hasMore != widget.hasMore ||
        oldWidget.loadingMore != widget.loadingMore) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _maybeLoadMore());
    }
  }

  @override
  void dispose() {
    _controller
      ..removeListener(_onScroll)
      ..dispose();
    super.dispose();
  }

  void _onScroll() => _maybeLoadMore();

  void _maybeLoadMore() {
    if (!widget.canLoadMore || !_controller.hasClients) {
      return;
    }
    final position = _controller.position;
    if (position.extentAfter < 280 || position.maxScrollExtent <= 0) {
      widget.onLoadMore();
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListView.builder(
      controller: _controller,
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
      itemCount: widget.cases.length + (widget.hasMore ? 1 : 0),
      itemBuilder: (context, index) {
        if (index >= widget.cases.length) {
          return const Padding(
            padding: EdgeInsets.symmetric(vertical: 20),
            child: Center(
              child: SizedBox(
                width: 22,
                height: 22,
                child: CircularProgressIndicator(strokeWidth: 2),
              ),
            ),
          );
        }
        final item = widget.cases[index];
        return _CaseTile(
          item: item,
          selected: false,
          onTap: () => widget.onOpenCase(item),
          onStar: widget.onStar == null ? null : () => widget.onStar!(item),
          onPin: widget.onPin == null ? null : () => widget.onPin!(item),
        );
      },
    );
  }
}

class _ModeBadge extends StatelessWidget {
  const _ModeBadge({required this.office});

  final bool office;

  @override
  Widget build(BuildContext context) {
    final color = office ? const Color(0xFF0F766E) : casebookPurple;
    final background = office
        ? const Color(0xFFECFDF5)
        : const Color(0xFFF4F0FC);
    final border = office ? const Color(0xFF5EEAD4) : const Color(0xFFDDD0FB);

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(8),
        border: Border.all(color: border),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            office ? Icons.apartment : Icons.person_outline,
            size: 14,
            color: color,
          ),
          const SizedBox(width: 4),
          Text(
            office ? 'OFFICE MODE' : 'PERSONAL MODE',
            style: TextStyle(
              color: color,
              fontSize: 11,
              fontWeight: FontWeight.w800,
              letterSpacing: 0.4,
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
    final name = user?.name.trim() ?? '';
    final email = user?.email.trim() ?? '';
    final identity = name.isEmpty
        ? email
        : (email.isEmpty ? name : '$name ($email)');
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
    final officeName = user?.joinedOfficeName?.trim() ?? '';
    final office = officeName.isEmpty
        ? null
        : 'Your current office: $officeName';
    if (identity.isEmpty &&
        plan.isEmpty &&
        storage == null &&
        cases == null &&
        office == null) {
      return const SizedBox.shrink();
    }

    return Padding(
      padding: const EdgeInsets.only(top: 2, bottom: 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (identity.isNotEmpty)
            Text(
              identity,
              style: const TextStyle(color: casebookMuted, fontSize: 12),
            ),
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
            Text(
              storage,
              style: const TextStyle(color: casebookMuted, fontSize: 12),
            ),
          if (cases != null)
            Text(
              cases,
              style: const TextStyle(color: casebookMuted, fontSize: 12),
            ),
          if (office != null)
            Text(
              office,
              style: const TextStyle(
                color: casebookText,
                fontSize: 12,
                fontWeight: FontWeight.w600,
              ),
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
                                color:
                                    _CaseListTabs.matches(label, widget.filter)
                                    ? casebookMenu
                                    : casebookMuted,
                                fontSize: 14,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            Text(
                              '${_count(label)}',
                              style: TextStyle(
                                color:
                                    _CaseListTabs.matches(label, widget.filter)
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
    this.onStar,
    this.onPin,
  });

  final CaseSummary item;
  final bool selected;
  final VoidCallback onTap;
  final VoidCallback? onStar;
  final VoidCallback? onPin;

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
                  Icons.balance,
                  size: 22,
                  color: selected ? casebookPurple : casebookBlue,
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.center,
                        children: [
                          if (item.star) ...[
                            const SizedBox(
                              width: 22,
                              height: 22,
                              child: Icon(
                                Icons.star,
                                size: 22,
                                color: Color(0xFFEAB308),
                              ),
                            ),
                            const SizedBox(width: 6),
                          ],
                          if (item.isPinned) ...[
                            SizedBox(
                              width: 22,
                              height: 22,
                              child: Transform.translate(
                                offset: const Offset(0, 1),
                                child: const Icon(
                                  Icons.push_pin,
                                  size: 20,
                                  color: Color(0xFF2563EB),
                                ),
                              ),
                            ),
                            const SizedBox(width: 6),
                          ],
                          Expanded(
                            child: Text.rich(
                              TextSpan(
                                style: const TextStyle(
                                  color: casebookText,
                                  fontSize: 15,
                                  fontWeight: FontWeight.w700,
                                  height: 1.25,
                                ),
                                children: [
                                  if ((item.caseTypeCode ?? '')
                                      .trim()
                                      .isNotEmpty)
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
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                        ],
                      ),
                      if (item.court.trim().isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(top: 4),
                          child: Text(
                            item.court,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: casebookMuted,
                              fontSize: 13,
                            ),
                          ),
                        ),
                      if (item.offices.isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(top: 4),
                          child: Row(
                            children: [
                              const Icon(
                                Icons.apartment,
                                size: 14,
                                color: Color(0xFF0F766E),
                              ),
                              const SizedBox(width: 4),
                              Expanded(
                                child: Text(
                                  item.offices
                                      .map((office) => office.name)
                                      .where((name) => name.trim().isNotEmpty)
                                      .join(' · '),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    color: Color(0xFF0F766E),
                                    fontSize: 12,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 6,
                        runSpacing: 6,
                        children: [
                          _ListChip(
                            label: CaseStatus.label(item.status),
                            background: CaseStatus.background(item.status),
                            foreground: CaseStatus.foreground(item.status),
                          ),
                          if (item.isShared)
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 8,
                                vertical: 3,
                              ),
                              decoration: BoxDecoration(
                                borderRadius: BorderRadius.circular(999),
                                gradient: const LinearGradient(
                                  colors: [
                                    Color(0xFFEEF2FF),
                                    Color(0xFFE0E7FF),
                                  ],
                                ),
                                border: Border.all(color: Color(0xFFA5B4FC)),
                              ),
                              child: const Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(
                                    Icons.ios_share,
                                    size: 11,
                                    color: Color(0xFF3730A3),
                                  ),
                                  SizedBox(width: 4),
                                  Text(
                                    'SHARED CASE',
                                    style: TextStyle(
                                      color: Color(0xFF3730A3),
                                      fontSize: 10,
                                      fontWeight: FontWeight.w800,
                                      letterSpacing: 0.4,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 10),
                _HearingBadge(nextHearing: item.nextHearing),
                if (onStar != null || onPin != null)
                  PopupMenuButton<String>(
                    icon: const Icon(Icons.more_vert, color: casebookMuted),
                    color: Colors.white,
                    onSelected: (value) {
                      if (value == 'star') {
                        onStar?.call();
                      } else if (value == 'pin') {
                        onPin?.call();
                      }
                    },
                    itemBuilder: (_) => [
                      if (onStar != null)
                        PopupMenuItem(
                          value: 'star',
                          child: Row(
                            children: [
                              Icon(
                                item.star ? Icons.star : Icons.star_border,
                                size: 18,
                                color: item.star
                                    ? const Color(0xFFEAB308)
                                    : casebookMuted,
                              ),
                              const SizedBox(width: 8),
                              Text(item.star ? 'Unstar case' : 'Star case'),
                            ],
                          ),
                        ),
                      if (onPin != null)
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
                                    : casebookMuted,
                              ),
                              const SizedBox(width: 8),
                              Text(item.isPinned ? 'Unpin case' : 'Pin case'),
                            ],
                          ),
                        ),
                    ],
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
  return date.year == now.year &&
      date.month == now.month &&
      date.day == now.day;
}

class _HearingBadge extends StatelessWidget {
  const _HearingBadge({required this.nextHearing});

  final String? nextHearing;

  @override
  Widget build(BuildContext context) {
    final today = _hearingIsToday(nextHearing);
    final hasDate = nextHearing != null && nextHearing!.trim().isNotEmpty;
    final color = today
        ? const Color(0xFFB91C1C)
        : hasDate
        ? const Color(0xFF1D4ED8)
        : const Color(0xFF6B7280);
    final background = today
        ? const Color(0xFFFEF2F2)
        : hasDate
        ? const Color(0xFFEFF6FF)
        : const Color(0xFFF9FAFB);
    final border = today
        ? const Color(0xFFFECACA)
        : hasDate
        ? const Color(0xFFBFDBFE)
        : const Color(0xFFE5E7EB);

    return Container(
      constraints: const BoxConstraints(minWidth: 96),
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text(
            'NEXT HEARING',
            style: TextStyle(
              color: color.withValues(alpha: 0.8),
              fontSize: 9,
              fontWeight: FontWeight.w800,
              letterSpacing: 0.4,
            ),
          ),
          const SizedBox(height: 2),
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.calendar_today_outlined, size: 12, color: color),
              const SizedBox(width: 4),
              Text(
                _hearingLabel(nextHearing),
                style: TextStyle(
                  color: color,
                  fontSize: 12,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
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

class _JoinOfficeDialog extends StatefulWidget {
  const _JoinOfficeDialog({required this.email, required this.onSubmit});

  final String email;
  final Future<String> Function(String uniqueId) onSubmit;

  @override
  State<_JoinOfficeDialog> createState() => _JoinOfficeDialogState();
}

class _JoinOfficeDialogState extends State<_JoinOfficeDialog> {
  late final TextEditingController email;
  late final TextEditingController uniqueId;
  var busy = false;
  var error = '';

  @override
  void initState() {
    super.initState();
    email = TextEditingController(text: widget.email);
    uniqueId = TextEditingController();
  }

  @override
  void dispose() {
    email.dispose();
    uniqueId.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (busy) {
      return;
    }
    if (uniqueId.text.trim().isEmpty) {
      setState(() => error = 'Enter an office unique id.');
      return;
    }
    setState(() {
      busy = true;
      error = '';
    });
    try {
      final message = await widget.onSubmit(uniqueId.text);
      if (!mounted) {
        return;
      }
      Navigator.pop(context, message);
    } catch (failure) {
      if (!mounted) {
        return;
      }
      setState(() {
        busy = false;
        error = failure is ApiException ? failure.message : failure.toString();
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      backgroundColor: Colors.white,
      title: const Text('Join office'),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            TextField(
              controller: email,
              readOnly: true,
              decoration: casebookField('Email'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: uniqueId,
              enabled: !busy,
              textCapitalization: TextCapitalization.characters,
              textInputAction: TextInputAction.done,
              onSubmitted: (_) => _submit(),
              decoration: casebookField(
                'Office unique id',
                hint: 'e.g. AB12CD34EF',
              ),
            ),
            if (error.isNotEmpty) ...[
              const SizedBox(height: 10),
              Text(error, style: const TextStyle(color: Color(0xFFDC2626))),
            ],
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: busy ? null : () => Navigator.pop(context),
          child: const Text('Cancel'),
        ),
        TextButton(
          onPressed: busy ? null : _submit,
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
  }
}

class _OfficesScreen extends StatefulWidget {
  const _OfficesScreen({
    super.key,
    required this.state,
    required this.onMenu,
    required this.onAccount,
    required this.onOpenCase,
  });

  final AppState state;
  final VoidCallback onMenu;
  final VoidCallback onAccount;
  final ValueChanged<int> onOpenCase;

  @override
  State<_OfficesScreen> createState() => _OfficesScreenState();
}

class _OfficesScreenState extends State<_OfficesScreen> {
  final name = TextEditingController();
  final city = TextEditingController();
  final address = TextEditingController();
  final search = TextEditingController();
  String officeQuery = '';
  OfficeRecord? selected;
  OfficeDetail? detail;
  bool creating = false;
  bool editing = false;
  bool busy = false;
  bool detailLoading = false;
  String? panel;
  String? error;
  int? promoteUserId;
  String? promoteRole;
  String? selectedOfficeRoleSlug;
  Set<int> selectedOfficePermissionIds = {};
  bool suppressJoinedAutoOpen = false;

  @override
  void initState() {
    super.initState();
    widget.state.addListener(_refresh);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        return;
      }
      _openJoinedOfficeIfNeeded();
    });
  }

  void _openJoinedOfficeIfNeeded() {
    if (suppressJoinedAutoOpen || selected != null || creating || editing) {
      return;
    }
    final joinedId = widget.state.user?.joinedOfficeId;
    if (joinedId == null) {
      return;
    }
    final match = offices.where((office) => office.id == joinedId).firstOrNull;
    if (match != null) {
      _openOffice(match);
    }
  }

  @override
  void dispose() {
    widget.state.removeListener(_refresh);
    name.dispose();
    city.dispose();
    address.dispose();
    search.dispose();
    super.dispose();
  }

  void _refresh() {
    if (!mounted) {
      return;
    }
    setState(() {});
    if (selected == null && !creating && !editing) {
      _openJoinedOfficeIfNeeded();
    }
  }

  List<OfficeRecord> get offices =>
      widget.state.workspace?.offices ?? const <OfficeRecord>[];

  List<OfficeRecord> get filteredOffices {
    final query = officeQuery.trim().toLowerCase();
    if (query.isEmpty) {
      return offices;
    }
    return [
      for (final office in offices)
        if (_officeMatches(office, query)) office,
    ];
  }

  bool _officeMatches(OfficeRecord office, String query) {
    bool has(String? value) => (value ?? '').toLowerCase().contains(query);
    return has(office.name) ||
        has(office.city) ||
        has(office.address) ||
        has(office.officeUniqueId);
  }

  void _setOfficeQuery(String value) {
    setState(() => officeQuery = value);
  }

  void _showCreate() {
    setState(() {
      selected = null;
      detail = null;
      panel = null;
      creating = true;
      editing = false;
      suppressJoinedAutoOpen = true;
      error = null;
      name.clear();
      city.clear();
      address.clear();
    });
  }

  void _showEdit(OfficeRecord office) {
    setState(() {
      selected = office;
      creating = false;
      editing = true;
      error = null;
      name.text = office.name;
      city.text = office.city ?? '';
      address.text = office.address ?? '';
    });
  }

  void _openOffice(OfficeRecord office) {
    setState(() {
      selected = office;
      detail = null;
      creating = false;
      editing = false;
      panel = null;
      error = null;
      selectedOfficeRoleSlug = null;
      selectedOfficePermissionIds = {};
    });
    _loadDetail(office.id);
  }

  Future<void> _loadDetail(int id) async {
    setState(() => detailLoading = true);
    try {
      final loaded = await widget.state.loadOffice(id);
      if (mounted && selected?.id == id) {
        setState(() => detail = loaded);
      }
    } catch (failure) {
      if (mounted && selected?.id == id) {
        setState(() => error = '$failure');
      }
    } finally {
      if (mounted && selected?.id == id) {
        setState(() => detailLoading = false);
      }
    }
  }

  /// Returns true when an inner offices screen was closed.
  bool handleSystemBack() {
    if (_atList) {
      return false;
    }
    _back();
    return true;
  }

  void _back() {
    setState(() {
      error = null;
      if (panel != null) {
        panel = null;
        return;
      }
      if (creating || editing) {
        creating = false;
        editing = false;
        final joinedId = widget.state.user?.joinedOfficeId;
        if (joinedId != null) {
          suppressJoinedAutoOpen = false;
          final match = offices
              .where((office) => office.id == joinedId)
              .firstOrNull;
          if (match != null) {
            selected = match;
            detail = null;
            _loadDetail(match.id);
          }
        }
        return;
      }
      final leavingJoined =
          selected != null && widget.state.user?.joinedOfficeId == selected!.id;
      selected = null;
      detail = null;
      if (leavingJoined) {
        suppressJoinedAutoOpen = true;
      }
    });
  }

  Future<void> _leaveOffice(OfficeRecord office) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        backgroundColor: Colors.white,
        title: const Text('Leave office'),
        content: Text(
          'Leave ${office.name}? You will be removed from this office.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Cancel'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Leave'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) {
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await widget.state.leaveOffice(office.id);
      if (!mounted) {
        return;
      }
      setState(() {
        suppressJoinedAutoOpen = false;
        selected = null;
        detail = null;
        panel = null;
        creating = false;
        editing = false;
      });
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text('You left ${office.name}.')));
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

  Future<void> _deleteOffice(OfficeRecord office) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        backgroundColor: Colors.white,
        title: const Text('Delete office'),
        content: Text('Delete ${office.name} and its cases?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Cancel'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            style: TextButton.styleFrom(
              foregroundColor: const Color(0xFFDC2626),
            ),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) {
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await widget.state.deleteOffice(office.id);
      if (!mounted) {
        return;
      }
      _back();
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text('${office.name} was deleted.')));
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

  Future<void> _save() async {
    final savedId = editing ? selected?.id : null;
    final creatingOffice = !editing;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await widget.state.saveOffice(
        id: savedId,
        name: name.text,
        city: city.text,
        address: address.text,
      );
      if (mounted) {
        setState(() {
          creating = false;
          editing = false;
          suppressJoinedAutoOpen = false;
          if (savedId != null) {
            selected = offices
                .where((office) => office.id == savedId)
                .firstOrNull;
          } else if (creatingOffice) {
            final joinedId = widget.state.user?.joinedOfficeId;
            selected = joinedId == null
                ? null
                : offices.where((office) => office.id == joinedId).firstOrNull;
            detail = null;
            panel = null;
          }
        });
        if (creatingOffice && selected != null) {
          _loadDetail(selected!.id);
        }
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

  Future<void> _openJoinByUniqueId() async {
    final message = await showDialog<String>(
      context: context,
      builder: (dialogContext) => _JoinOfficeDialog(
        email: widget.state.user?.email ?? '',
        onSubmit: (uniqueId) =>
            widget.state.requestJoinOffice(uniqueId, refresh: false),
      ),
    );
    if (!mounted || message == null) {
      return;
    }
    await _afterJoinRequest(message);
  }

  Future<void> _requestJoinForOffice(OfficeRecord office) async {
    final uniqueId = office.officeUniqueId?.trim() ?? '';
    if (uniqueId.isEmpty) {
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Office unique id is not available.')),
      );
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final message = await widget.state.requestJoinOffice(
        uniqueId,
        refresh: false,
      );
      if (!mounted) {
        return;
      }
      await _afterJoinRequest(message);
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

  Future<void> _afterJoinRequest(String message) async {
    try {
      await widget.state.load(caseId: widget.state.workspace?.active?.id);
    } catch (_) {
      // Join already succeeded.
    }
    if (!mounted) {
      return;
    }
    setState(() => suppressJoinedAutoOpen = false);
    _openJoinedOfficeIfNeeded();
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
  }

  bool get _atList => selected == null && !creating;

  String? _place(OfficeRecord office) {
    final parts = [
      if (office.city != null) office.city,
      if (office.address != null) office.address,
    ];
    return parts.isEmpty ? null : parts.join(', ');
  }

  Widget _officeBody(OfficeRecord office) {
    final loaded = detail;
    final caseCount = loaded?.caseCount ?? 0;
    final memberCount = loaded?.memberCount ?? office.members.length;
    final uniqueId = office.officeUniqueId?.trim();
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 12, 20, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (uniqueId != null && uniqueId.isNotEmpty)
            CopyableId(value: uniqueId, fontSize: 14),
          if (_place(office) != null) ...[
            if (uniqueId != null && uniqueId.isNotEmpty)
              const SizedBox(height: 4),
            Text(_place(office)!, style: const TextStyle(color: casebookMuted)),
          ],
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(child: _countBox('Total cases', caseCount)),
              const SizedBox(width: 12),
              Expanded(child: _countBox('Total members', memberCount)),
            ],
          ),
          const Spacer(),
          _sectionLink(
            label: 'Office members',
            icon: Icons.groups_outlined,
            onTap: () => setState(() => panel = 'members'),
          ),
          _sectionLink(
            label: 'Office cases',
            icon: Icons.folder_open_outlined,
            onTap: () => setState(() => panel = 'cases'),
          ),
          _sectionLink(
            label: 'Roles',
            icon: Icons.admin_panel_settings_outlined,
            onTap: () {
              final loaded = detail;
              final role = loaded?.rolePermissionRoles.firstOrNull;
              setState(() {
                panel = 'roles';
                promoteUserId = null;
                promoteRole = null;
                selectedOfficeRoleSlug = role?.slug;
                selectedOfficePermissionIds = {
                  ...(loaded?.rolePermissionMap[role?.slug] ?? const <int>[]),
                };
              });
            },
          ),
          _sectionLink(
            label: 'Joining requests',
            icon: Icons.forward_to_inbox_outlined,
            onTap: () => setState(() => panel = 'requests'),
          ),
          if (error != null) ...[
            const SizedBox(height: 10),
            Text(error!, style: const TextStyle(color: Color(0xFFDC2626))),
          ],
        ],
      ),
    );
  }

  Widget _detailBody() {
    final loaded = detail;
    if (detailLoading && loaded == null) {
      return const CasebookLoadingView();
    }
    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
      children: [
        ..._detailItems(loaded),
        if (error != null)
          Text(error!, style: const TextStyle(color: Color(0xFFDC2626))),
      ],
    );
  }

  List<Widget> _detailItems(OfficeDetail? loaded) {
    if (panel == 'cases') {
      if (loaded == null || loaded.cases.isEmpty) {
        return const [Text('No cases yet.')];
      }
      return [for (final item in loaded.cases) _officeCaseCard(item)];
    }
    if (panel == 'requests') {
      if (loaded == null || loaded.joinRequests.isEmpty) {
        return const [Text('No joining requests yet.')];
      }
      return [
        for (final request in loaded.joinRequests)
          _detailCard(
            title: request.name.trim().isEmpty
                ? request.email
                : '${request.name.trim()} (${request.email})',
            leading: _memberInitial(request.name, request.email, request.photo),
          ),
      ];
    }
    if (panel == 'roles') {
      if (loaded == null) {
        return const [CasebookLoadingView()];
      }
      return loaded.rolePermissionRoles.isEmpty
          ? const [Text('No roles are available for this office.')]
          : [_rolePermissionEditor(loaded)];
    }
    if (loaded == null || loaded.members.isEmpty) {
      return const [Text('No members yet.')];
    }
    return [
      for (final member in loaded.members)
        _detailCard(
          title: member.name.trim().isEmpty
              ? member.email
              : '${member.name.trim()} (${member.email})',
          subtitle: member.role,
          leading: _memberInitial(member.name, member.email, member.photo),
          trailing: loaded.canPromote && member.id != widget.state.user?.id
              ? PopupMenuButton<String>(
                  tooltip: 'Member actions',
                  icon: const Icon(Icons.more_vert, color: casebookMuted),
                  onSelected: (value) {
                    if (value == 'promote') {
                      _promoteMember(loaded, member);
                    }
                  },
                  itemBuilder: (context) => const [
                    PopupMenuItem(value: 'promote', child: Text('Promote')),
                  ],
                )
              : null,
        ),
    ];
  }

  Widget _rolePermissionEditor(OfficeDetail loaded) {
    final roles = loaded.rolePermissionRoles;
    final selectedRole =
        roles.any((role) => role.slug == selectedOfficeRoleSlug)
        ? selectedOfficeRoleSlug
        : roles.first.slug;
    final permissionsByGroup = <String, List<OfficePermissionOption>>{};
    for (final permission in loaded.rolePermissions) {
      permissionsByGroup
          .putIfAbsent(permission.group, () => [])
          .add(permission);
    }
    const actions = ['view', 'create', 'edit', 'delete'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        DropdownButtonFormField<String>(
          initialValue: selectedRole,
          decoration: casebookField('Role'),
          items: [
            for (final role in roles)
              DropdownMenuItem(value: role.slug, child: Text(role.name)),
          ],
          onChanged: !loaded.canManageRolePermissions || busy
              ? null
              : (value) {
                  if (value == null) {
                    return;
                  }
                  setState(() {
                    selectedOfficeRoleSlug = value;
                    selectedOfficePermissionIds = {
                      ...(loaded.rolePermissionMap[value] ?? const <int>[]),
                    };
                  });
                },
        ),
        const SizedBox(height: 12),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minWidth: 520),
            child: DataTable(
              headingRowColor: const WidgetStatePropertyAll(Color(0xFFF9FAFB)),
              headingTextStyle: const TextStyle(
                color: casebookMuted,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
              dataTextStyle: const TextStyle(color: casebookText, fontSize: 14),
              columns: [
                const DataColumn(label: Text('Modules/Pages')),
                for (final action in actions)
                  DataColumn(
                    label: Text(
                      '${action[0].toUpperCase()}${action.substring(1)}',
                    ),
                  ),
              ],
              rows: [
                for (final entry in permissionsByGroup.entries)
                  DataRow(
                    cells: [
                      DataCell(
                        Text(
                          _rolePermissionGroupLabel(entry.key),
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                      ),
                      for (final action in actions)
                        DataCell(() {
                          final permission = entry.value
                              .where((item) => item.action == action)
                              .firstOrNull;
                          if (permission == null) {
                            return const Text('—');
                          }
                          return Tooltip(
                            message:
                                '${_rolePermissionGroupLabel(entry.key)} $action',
                            child: Checkbox(
                              value: selectedOfficePermissionIds.contains(
                                permission.id,
                              ),
                              activeColor: const Color(0xFF059669),
                              onChanged:
                                  !loaded.canManageRolePermissions || busy
                                  ? null
                                  : (enabled) => setState(() {
                                      if (enabled == true) {
                                        selectedOfficePermissionIds.add(
                                          permission.id,
                                        );
                                      } else {
                                        selectedOfficePermissionIds.remove(
                                          permission.id,
                                        );
                                      }
                                    }),
                            ),
                          );
                        }()),
                    ],
                  ),
              ],
            ),
          ),
        ),
        if (loaded.canManageRolePermissions)
          Align(
            alignment: Alignment.centerLeft,
            child: FilledButton.icon(
              onPressed: busy || selectedRole == null
                  ? null
                  : () => _saveOfficeRolePermissions(loaded, selectedRole),
              icon: const Icon(Icons.save_outlined, size: 18),
              label: Text(busy ? 'Saving…' : 'Save permissions'),
            ),
          ),
      ],
    );
  }

  String _rolePermissionGroupLabel(String group) {
    return group
        .replaceAll('_', ' ')
        .split(' ')
        .map(
          (word) => word.isEmpty
              ? word
              : '${word[0].toUpperCase()}${word.substring(1).toLowerCase()}',
        )
        .join(' ');
  }

  Future<void> _saveOfficeRolePermissions(
    OfficeDetail loaded,
    String role,
  ) async {
    final office = selected;
    if (office == null || !loaded.canManageRolePermissions) {
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final next = await widget.state.saveOfficeRolePermissions(
        officeId: office.id,
        role: role,
        permissionIds: selectedOfficePermissionIds.toList(),
      );
      if (!mounted) {
        return;
      }
      setState(() {
        detail = next;
        selectedOfficePermissionIds = {
          ...(next.rolePermissionMap[role] ?? const <int>[]),
        };
      });
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Role permissions saved.')));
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

  Future<void> _promoteMember(OfficeDetail loaded, OfficeMember member) async {
    final roles = loaded.promoteRoles.entries.toList();
    if (roles.isEmpty) {
      setState(() => error = 'No office roles are available.');
      return;
    }

    var selectedRole = member.joinedOfficeRole ?? '';
    if (!loaded.promoteRoles.containsKey(selectedRole)) {
      selectedRole = '';
    }
    final role = await showDialog<String>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('Promote user'),
          content: DropdownButtonFormField<String>(
            initialValue: selectedRole.isEmpty ? null : selectedRole,
            decoration: casebookField('Role'),
            items: [
              for (final entry in roles)
                DropdownMenuItem(value: entry.key, child: Text(entry.value)),
            ],
            onChanged: busy
                ? null
                : (value) => setDialogState(() => selectedRole = value ?? ''),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: selectedRole.isEmpty || busy
                  ? null
                  : () => Navigator.pop(context, selectedRole),
              child: const Text('Promote'),
            ),
          ],
        ),
      ),
    );
    if (!mounted || role == null) {
      return;
    }

    setState(() {
      promoteUserId = member.id;
      promoteRole = role;
    });
    await _promoteUser(loaded);
  }

  Future<void> _promoteUser(OfficeDetail loaded) async {
    final office = selected;
    final userId = promoteUserId;
    final role = promoteRole;
    if (office == null || userId == null || role == null || role.isEmpty) {
      setState(() => error = 'Select a user and role.');
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final next = await widget.state.promoteOfficeUser(
        officeId: office.id,
        userId: userId,
        role: role,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        detail = next;
        promoteUserId = null;
        promoteRole = null;
      });
      ScaffoldMessenger.of(context)
          .showSnackBar(const SnackBar(content: Text('User promoted.')));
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

  Widget _memberInitial(String name, String email, String? photo) {
    final source = name.trim().isNotEmpty ? name.trim() : email.trim();
    final letter = source.isEmpty ? '?' : source[0].toUpperCase();
    final picture = photo?.trim() ?? '';
    if (picture.isNotEmpty) {
      return CircleAvatar(
        radius: 20,
        backgroundColor: const Color(0xFFF4F0FC),
        backgroundImage: NetworkImage(picture),
      );
    }
    return CircleAvatar(
      radius: 20,
      backgroundColor: const Color(0xFFF4F0FC),
      child: Text(
        letter,
        style: const TextStyle(
          color: casebookPurple,
          fontWeight: FontWeight.w700,
          fontSize: 16,
        ),
      ),
    );
  }

  Widget _officeCaseCard(OfficeCaseRow item) {
    final title = item.title.trim().isEmpty ? 'Case' : item.title.trim();
    final code = item.caseTypeCode?.trim() ?? '';
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        child: InkWell(
          onTap: () => widget.onOpenCase(item.id),
          borderRadius: BorderRadius.circular(16),
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: casebookLine),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Icon(Icons.balance, size: 20, color: casebookBlue),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text.rich(
                        TextSpan(
                          style: const TextStyle(
                            color: casebookText,
                            fontSize: 15,
                            fontWeight: FontWeight.w700,
                            height: 1.25,
                          ),
                          children: [
                            if (code.isNotEmpty)
                              TextSpan(
                                text: '$code ',
                                style: const TextStyle(
                                  color: casebookMuted,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            TextSpan(text: title),
                          ],
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      if ((item.court ?? '').trim().isNotEmpty) ...[
                        const SizedBox(height: 4),
                        Text(
                          item.court!,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: casebookMuted,
                            fontSize: 13,
                          ),
                        ),
                      ],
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

  Widget _detailCard({
    required String title,
    String? subtitle,
    String? extra,
    Widget? leading,
    Widget? trailing,
    VoidCallback? onTap,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(16),
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: casebookLine),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (leading != null) ...[leading, const SizedBox(width: 12)],
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        title,
                        style: const TextStyle(fontWeight: FontWeight.w700),
                      ),
                      if (subtitle != null && subtitle.isNotEmpty) ...[
                        const SizedBox(height: 4),
                        Text(
                          subtitle,
                          style: const TextStyle(color: casebookMuted),
                        ),
                      ],
                      if (extra != null && extra.isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Text(extra),
                      ],
                    ],
                  ),
                ),
                if (trailing != null) ...[const SizedBox(width: 8), trailing],
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _sectionLink({
    required String label,
    required IconData icon,
    required VoidCallback onTap,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(16),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: casebookLine),
            ),
            child: Row(
              children: [
                Container(
                  width: 36,
                  height: 36,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: const Color(0xFFF4F0FC),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Icon(icon, size: 20, color: casebookPurple),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    label,
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                ),
                const Icon(Icons.chevron_right, color: casebookMuted),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _officeCard(OfficeRecord item) {
    final place = _place(item);
    final userId = widget.state.user?.id;
    final isJoined = widget.state.user?.joinedOfficeId == item.id;
    final isOwner = userId != null && item.ownerId == userId;
    final canOpen = isJoined || isOwner;
    final canJoin =
        !isJoined &&
        item.officeUniqueId != null &&
        item.officeUniqueId!.trim().isNotEmpty;
    final joinPending = canJoin && item.joinRequested;
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        child: InkWell(
          onTap: busy || !canOpen ? null : () => _openOffice(item),
          borderRadius: BorderRadius.circular(16),
          child: Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: casebookLine),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Icon(Icons.domain, size: 22, color: casebookBlue),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.name,
                        style: const TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      if (isJoined) ...[
                        const SizedBox(height: 4),
                        const Text(
                          'You joined this office',
                          style: TextStyle(
                            color: Color(0xFF0F766E),
                            fontWeight: FontWeight.w700,
                            fontSize: 12,
                          ),
                        ),
                      ] else if (joinPending) ...[
                        const SizedBox(height: 4),
                        const Text(
                          'Join request sent',
                          style: TextStyle(
                            color: Color(0xFFB45309),
                            fontWeight: FontWeight.w700,
                            fontSize: 12,
                          ),
                        ),
                      ],
                      if (item.officeUniqueId != null &&
                          item.officeUniqueId!.trim().isNotEmpty) ...[
                        const SizedBox(height: 4),
                        Text(
                          item.officeUniqueId!,
                          style: const TextStyle(
                            color: casebookMuted,
                            fontWeight: FontWeight.w600,
                            fontSize: 12,
                          ),
                        ),
                      ],
                      if (place != null) ...[
                        const SizedBox(height: 4),
                        Text(
                          place,
                          style: const TextStyle(color: casebookMuted),
                        ),
                      ],
                    ],
                  ),
                ),
                if (isJoined) ...[
                  const SizedBox(width: 10),
                  Container(
                    width: 36,
                    height: 36,
                    decoration: const BoxDecoration(
                      shape: BoxShape.circle,
                      gradient: LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: [Color(0xFF14B8A6), Color(0xFF0F766E)],
                      ),
                      boxShadow: [
                        BoxShadow(
                          color: Color(0x330F766E),
                          blurRadius: 8,
                          offset: Offset(0, 2),
                        ),
                      ],
                    ),
                    child: const Icon(
                      Icons.check_rounded,
                      color: Colors.white,
                      size: 22,
                    ),
                  ),
                ] else if (canJoin) ...[
                  const SizedBox(width: 10),
                  if (joinPending)
                    FilledButton(
                      onPressed: busy
                          ? null
                          : () => _requestJoinForOffice(item),
                      style: FilledButton.styleFrom(
                        backgroundColor: const Color(0xFFD97706),
                        foregroundColor: Colors.white,
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 8,
                        ),
                        minimumSize: Size.zero,
                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      ),
                      child: const Text(
                        'Resend',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13,
                        ),
                      ),
                    )
                  else
                    FilledButton.icon(
                      onPressed: busy
                          ? null
                          : () => _requestJoinForOffice(item),
                      style: FilledButton.styleFrom(
                        backgroundColor: const Color(0xFF0F766E),
                        foregroundColor: Colors.white,
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 8,
                        ),
                        minimumSize: Size.zero,
                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      ),
                      icon: const Icon(Icons.add, size: 16),
                      label: const Text(
                        'Join office',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13,
                        ),
                      ),
                    ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _countBox(String label, int count) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: casebookLine),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: const TextStyle(color: casebookMuted, fontSize: 13),
          ),
          const SizedBox(height: 8),
          Text(
            '$count',
            style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w700),
          ),
        ],
      ),
    );
  }

  String _screenTitle(OfficeRecord? office, bool formOpen) {
    if (formOpen) {
      return editing ? 'Edit office' : 'Create office';
    }
    return switch (panel) {
      'members' => 'Office members',
      'cases' => 'Office cases',
      'roles' => 'Roles',
      'requests' => 'Joining requests',
      _ => office?.name ?? 'Offices',
    };
  }

  @override
  Widget build(BuildContext context) {
    final office = selected;
    final formOpen = creating || editing;
    final onOffice = office != null && !formOpen && panel == null;
    final canLeave =
        onOffice &&
        (widget.state.user?.joinedOfficeId == office.id ||
            detail?.canLeave == true);
    final canEdit = onOffice && (detail?.canEdit ?? false);
    final canDelete = onOffice && (detail?.canDelete ?? false);

    return ColoredBox(
      color: Colors.white,
      child: Column(
        children: [
          CasebookTopBar(
            title: _screenTitle(office, formOpen),
            onMenu: _atList ? widget.onMenu : _back,
            menuIcon: _atList ? Icons.menu : Icons.arrow_back,
            menuLabel: onOffice ? 'Back' : null,
            menuColor: onOffice ? casebookBlue : null,
            menuButtonStyle: false,
            onAvatar: widget.onAccount,
            avatarLetter: avatarLetter(widget.state),
            notifications: widget.state.workspace?.notifications ?? const [],
            onApproveShare: widget.state.approveShare,
            onApproveOfficeJoin: widget.state.approveOfficeJoin,
            onApproveCaseClone: widget.state.approveCaseClone,
            titleTrailing: onOffice
                ? Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (canLeave)
                        Material(
                          color: const Color(0xFF0F766E),
                          borderRadius: BorderRadius.circular(10),
                          child: InkWell(
                            onTap: busy ? null : () => _leaveOffice(office),
                            borderRadius: BorderRadius.circular(10),
                            child: const Padding(
                              padding: EdgeInsets.symmetric(
                                horizontal: 12,
                                vertical: 8,
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(
                                    Icons.arrow_back,
                                    size: 18,
                                    color: Colors.white,
                                  ),
                                  SizedBox(width: 4),
                                  Text(
                                    'Leave office',
                                    style: TextStyle(
                                      color: Colors.white,
                                      fontWeight: FontWeight.w700,
                                      fontSize: 14,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                      if (canEdit || canDelete)
                        PopupMenuButton<String>(
                          icon: const Icon(
                            Icons.more_vert,
                            color: casebookText,
                          ),
                          onSelected: (value) {
                            if (value == 'edit') {
                              _showEdit(office);
                            } else if (value == 'delete') {
                              _deleteOffice(office);
                            }
                          },
                          itemBuilder: (context) => [
                            if (canEdit)
                              const PopupMenuItem(
                                value: 'edit',
                                child: Text('Edit office'),
                              ),
                            if (canDelete)
                              const PopupMenuItem(
                                value: 'delete',
                                child: Text(
                                  'Delete office',
                                  style: TextStyle(color: Color(0xFFDC2626)),
                                ),
                              ),
                          ],
                        ),
                    ],
                  )
                : null,
          ),
          if (_atList)
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  FilledButton.icon(
                    onPressed: busy ? null : _openJoinByUniqueId,
                    style: FilledButton.styleFrom(
                      backgroundColor: const Color(0xFF0F766E),
                      foregroundColor: Colors.white,
                    ),
                    icon: const Icon(Icons.add, size: 18),
                    label: const Text('Join office'),
                  ),
                  const SizedBox(width: 8),
                  FilledButton.icon(
                    onPressed: busy ? null : _showCreate,
                    icon: const Icon(Icons.add, size: 18),
                    label: const Text('Create office'),
                  ),
                ],
              ),
            ),
          Expanded(
            child: formOpen || office == null
                ? ListView(
                    padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
                    children: [
                      if (formOpen) ...[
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
                        const SizedBox(height: 16),
                        Row(
                          children: [
                            TextButton(
                              onPressed: busy ? null : _back,
                              child: const Text('Cancel'),
                            ),
                            const SizedBox(width: 8),
                            Expanded(
                              child: CasebookSubmitButton(
                                label: 'Save',
                                busy: busy,
                                onPressed: _save,
                                expanded: false,
                              ),
                            ),
                          ],
                        ),
                      ] else ...[
                        TextField(
                          controller: search,
                          textInputAction: TextInputAction.search,
                          decoration: casebookField('Search offices').copyWith(
                            prefixIcon: const Icon(
                              Icons.search,
                              color: casebookMuted,
                            ),
                            hintText: 'Search by name, city, or address',
                            labelText: null,
                          ),
                          onChanged: _setOfficeQuery,
                        ),
                        const SizedBox(height: 12),
                        if (offices.isEmpty)
                          const Text('No offices yet.')
                        else if (filteredOffices.isEmpty)
                          const Text('No offices match your search.')
                        else
                          for (final item in filteredOffices) _officeCard(item),
                      ],
                      if (error != null) ...[
                        const SizedBox(height: 10),
                        Text(
                          error!,
                          style: const TextStyle(color: Color(0xFFDC2626)),
                        ),
                      ],
                    ],
                  )
                : panel == null
                ? (detailLoading && detail == null
                      ? const CasebookLoadingView()
                      : _officeBody(office))
                : _detailBody(),
          ),
        ],
      ),
    );
  }
}

class _BottomNav extends StatelessWidget {
  const _BottomNav({
    required this.showCases,
    required this.showOffices,
    required this.casesActive,
    required this.officesActive,
    required this.calendarActive,
    required this.onCases,
    required this.onOffices,
    required this.onCalendar,
  });

  final bool showCases;
  final bool showOffices;
  final bool casesActive;
  final bool officesActive;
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
            if (showCases)
              _NavItem(
                icon: Icons.folder_outlined,
                label: 'Cases',
                active: casesActive,
                onTap: onCases,
              ),
            if (showOffices)
              _NavItem(
                icon: Icons.domain,
                label: 'Offices',
                active: officesActive,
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
    final color = active ? casebookMenu : casebookMuted;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(20),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        decoration: BoxDecoration(
          color: active ? casebookMenuFill : Colors.transparent,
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
            onApproveShare: state.approveShare,
            onApproveOfficeJoin: state.approveOfficeJoin,
            onApproveCaseClone: state.approveCaseClone,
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
        shape: const StadiumBorder(),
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
                    onPressed: busy ? null : () => Navigator.pop(dialogContext),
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
                    child: busy
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(
                              strokeWidth: 2.2,
                              color: casebookPurple,
                            ),
                          )
                        : const Text('Add'),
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
        ? widget.state.visibleCalendarCases
        : widget.state.visibleCases;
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
            onApproveShare: widget.state.approveShare,
            onApproveOfficeJoin: widget.state.approveOfficeJoin,
            onApproveCaseClone: widget.state.approveCaseClone,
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
