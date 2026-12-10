import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'models.dart';
import 'push.dart';

class AppState extends ChangeNotifier {
  AppState(this.api) {
    CasebookPush.onCaseOpened = (caseId) {
      load(caseId: caseId);
    };
  }

  final ApiClient api;
  UserAccount? user;
  Workspace? workspace;
  String? mode;
  String filter = 'All';
  String search = '';
  int page = 1;
  List<CaseSummary> calendarCases = const [];
  bool busy = false;
  bool loadingMore = false;
  String? error;

  bool get hasMoreCases {
    final current = workspace;
    if (current == null) {
      return false;
    }
    return page < current.lastPage;
  }

  bool allows(String group, String action) {
    return workspace?.allows(group, action) ?? true;
  }

  List<CaseSummary> get visibleCases {
    final query = search.trim().toLowerCase();
    final currentMode = mode == 'office' ? 'office' : 'personal';
    var cases = (workspace?.cases ?? const <CaseSummary>[])
        .where((item) => item.mode == currentMode)
        .toList();
    if (query.isNotEmpty) {
      cases = cases.where((item) => item.haystack.contains(query)).toList();
    }
    cases.sort(_compareByNextHearing);
    return cases;
  }

  List<CaseSummary> get visibleCalendarCases {
    final currentMode = mode == 'office' ? 'office' : 'personal';
    final cases = calendarCases
        .where((item) => item.mode == currentMode)
        .toList()
      ..sort(_compareByNextHearing);
    return cases;
  }

  static int _compareByNextHearing(CaseSummary a, CaseSummary b) {
    if (a.isPinned != b.isPinned) {
      return a.isPinned ? -1 : 1;
    }

    final today = DateTime.now();
    final todayKey = DateTime(today.year, today.month, today.day);

    int rank(String? value) {
      final parsed = DateTime.tryParse(value ?? '');
      if (parsed == null) {
        return 2;
      }
      final day = DateTime(parsed.year, parsed.month, parsed.day);
      if (day.isBefore(todayKey)) {
        return 1;
      }
      return 0;
    }

    final rankCompare = rank(a.nextHearing).compareTo(rank(b.nextHearing));
    if (rankCompare != 0) {
      return rankCompare;
    }

    final aDate = DateTime.tryParse(a.nextHearing ?? '');
    final bDate = DateTime.tryParse(b.nextHearing ?? '');
    if (aDate != null && bDate != null) {
      final byDate = aDate.compareTo(bDate);
      if (byDate != 0) {
        return byDate;
      }
    } else if (aDate != null) {
      return -1;
    } else if (bDate != null) {
      return 1;
    }

    return b.id.compareTo(a.id);
  }

  Future<bool> restore() async {
    final prefs = await SharedPreferences.getInstance();
    final saved = prefs.getString('casebook_token');
    if (saved == null || saved.isEmpty) {
      return false;
    }
    api.token = saved;
    mode = prefs.getString('casebook_mode');
    api.mode = mode;
    try {
      user = UserAccount.fromJson(
        await api.getJson('me') as Map<String, dynamic>,
      );
      await CasebookPush.login(user!.id);
      if (mode == null) {
        return true;
      }
      await load(caseId: CasebookPush.takePendingCase());
      return true;
    } catch (_) {
      await clearSession();
      return false;
    }
  }

  Future<String> login(String email, String password) async {
    final body = await api.postJson('login', {
      'email': email.trim(),
      'password': password,
    }) as Map<String, dynamic>;
    if (body['status'] == 'authenticated') {
      await _storeSession(body);
    }
    return body['status'] as String? ?? '';
  }

  Future<String> register(
    String email,
    String password,
    String passwordConfirmation,
  ) async {
    final body = await api.postJson('register', {
      'email': email.trim(),
      'password': password,
      'password_confirmation': passwordConfirmation,
    }) as Map<String, dynamic>;
    return body['status'] as String? ?? '';
  }

  Future<void> verifyOtp(String email, String otp) async {
    final body = await api.postJson('login/otp', {
      'email': email.trim(),
      'otp': otp.trim(),
    }) as Map<String, dynamic>;
    await _storeSession(body);
  }

  Future<void> chooseMode(String value) async {
    mode = value;
    api.mode = value;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('casebook_mode', value);
    notifyListeners();
    await load(keepSelection: false);
  }

  Future<void> clearMode() async {
    mode = null;
    api.mode = null;
    workspace = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('casebook_mode');
    notifyListeners();
  }

  Future<T> runBusy<T>(Future<T> Function() action) async {
    busy = true;
    error = null;
    notifyListeners();
    try {
      return await action();
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  Future<void> load({
    int? caseId,
    bool keepSelection = true,
    bool append = false,
  }) async {
    final id = caseId ?? (keepSelection ? workspace?.active?.id : null);
    final query = StringBuffer(
      'casebook?filter=${Uri.encodeQueryComponent(filter)}',
    );
    if (id != null) {
      query.write('&case=$id');
    }
    query.write('&page=$page');
    final existing = workspace;
    final body = await api.getJson(query.toString()) as Map<String, dynamic>;
    final next = Workspace.fromJson(body);
    if (append && existing != null) {
      final seen = {for (final item in existing.cases) item.id};
      workspace = next.withCases([
        ...existing.cases,
        for (final item in next.cases)
          if (!seen.contains(item.id)) item,
      ]);
    } else if (caseId != null &&
        existing != null &&
        existing.cases.isNotEmpty &&
        existing.page > 1) {
      // Keep rows already loaded by infinite scroll while refreshing case detail.
      final active = next.active;
      workspace = next.copyWith(
        cases: [
          for (final item in existing.cases)
            if (active != null && item.id == active.id) active else item,
        ],
        page: existing.page,
        lastPage: existing.lastPage,
        total: existing.total,
        active: active,
      );
    } else {
      workspace = next;
    }
    final usage = body['usage'];
    if (user != null && usage is Map) {
      user = user!.withUsage(Map<String, dynamic>.from(usage));
    }
    filter = workspace!.filter;
    page = workspace!.page;
    notifyListeners();
  }

  Future<void> loadMore() async {
    if (loadingMore || !hasMoreCases) {
      return;
    }
    loadingMore = true;
    error = null;
    notifyListeners();
    final previous = page;
    try {
      page = previous + 1;
      await load(keepSelection: false, append: true);
    } catch (error) {
      page = previous;
      this.error = error.toString();
      rethrow;
    } finally {
      loadingMore = false;
      notifyListeners();
    }
  }

  Future<void> loadCalendar() async {
    final body =
        await api.getJson('casebook?filter=All&per_page=0')
            as Map<String, dynamic>;
    calendarCases = Workspace.fromJson(body).cases;
    notifyListeners();
  }

  void setSearch(String value) {
    search = value;
    notifyListeners();
  }

  Future<void> setFilter(String value) async {
    filter = value;
    page = 1;
    notifyListeners();
    await load(keepSelection: false);
  }

  Future<void> setPage(int value) async {
    page = value < 1 ? 1 : value;
    notifyListeners();
    await load(keepSelection: false, append: false);
  }

  Future<void> _refreshUser() async {
    try {
      user = UserAccount.fromJson(
        await api.getJson('me') as Map<String, dynamic>,
      );
      notifyListeners();
    } catch (_) {
      // Best-effort refresh of profile fields like joined_office_id.
    }
  }

  Future<void> refreshUser() => _refreshUser();

  Future<void> saveOffice({
    int? id,
    required String name,
    required String city,
    required String address,
  }) async {
    final payload = {
      'name': name.trim(),
      'city': city.trim(),
      'address': address.trim(),
    };
    if (id == null) {
      await api.postJson('offices', payload);
    } else {
      await api.putJson('offices/$id', payload);
    }
    await _refreshUser();
    await load(caseId: workspace?.active?.id);
  }

  Future<String> joinOffice(int id, String email) async {
    final result = await api.postJson('offices/$id/join', {'email': email.trim()});
    await load(caseId: workspace?.active?.id);
    if (result is Map && result['status'] is String) {
      return result['status'] as String;
    }
    return 'Invitation sent.';
  }

  Future<void> leaveOffice(int id) async {
    await api.postJson('offices/$id/leave', {});
    await _refreshUser();
    await load(caseId: workspace?.active?.id);
  }

  Future<OfficeDetail> promoteOfficeUser({
    required int officeId,
    required int userId,
    required String role,
  }) async {
    final body = await api.postJson('offices/$officeId/promote', {
      'user_id': userId,
      'role': role,
    });
    await _refreshUser();
    if (body is Map<String, dynamic>) {
      return OfficeDetail.fromJson(body);
    }
    return loadOffice(officeId);
  }

  Future<OfficeDetail> saveOfficeRolePermissions({
    required int officeId,
    required String role,
    required List<int> permissionIds,
  }) async {
    await api.putJson('offices/$officeId/roles/permissions', {
      'role': role,
      'permissions': permissionIds,
    });
    return loadOffice(officeId);
  }

  Future<void> deleteOffice(int id) async {
    await api.deleteJson('offices/$id');
    await _refreshUser();
    await load(caseId: workspace?.active?.id);
  }

  Future<OfficeDetail> loadOffice(int id) async {
    return OfficeDetail.fromJson(
      await api.getJson('offices/$id') as Map<String, dynamic>,
    );
  }

  Future<CaseDetail> createCase(Map<String, dynamic> payload) async {
    final created = CaseDetail.fromJson(
      await api.postJson('cases', payload) as Map<String, dynamic>,
    );
    final createdMode = created.mode == 'office' ? 'office' : 'personal';
    if (mode != createdMode) {
      mode = createdMode;
      api.mode = createdMode;
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('casebook_mode', createdMode);
    }
    filter = 'All';
    page = 1;
    await load(caseId: created.id, keepSelection: false);
    return created;
  }

  Future<void> updateCase(int id, Map<String, dynamic> payload) async {
    final body = await api.putJson('cases/$id', payload);
    final current = workspace;
    if (body is Map<String, dynamic> && current != null) {
      try {
        workspace = current.withActive(CaseDetail.fromJson(body));
        notifyListeners();
      } catch (_) {
        // The saved case is loaded again below.
      }
    }
    await load(caseId: id);
  }

  Future<void> deleteCase(int id) async {
    await api.deleteJson('cases/$id');
    workspace = null;
    await load();
  }

  Future<void> togglePin(int id) async {
    await api.postJson('cases/$id/pin', {});
    page = 1;
    await load(keepSelection: false);
  }

  Future<void> toggleStar(int id) async {
    await api.postJson('cases/$id/star', {});
    page = 1;
    await load(keepSelection: false);
  }

  Future<void> updatePriority(int id, String priority) async {
    await api.putJson('cases/$id/priority', {'priority': priority});
    await load(caseId: id);
  }

  Future<void> updateStatus(int id, String status) async {
    await api.putJson('cases/$id/status', {'status': status});
    await load(caseId: id);
  }

  Future<bool> updateMode(int id, String mode) async {
    await api.putJson('cases/$id/mode', {'mode': mode});
    final stays = (this.mode ?? 'personal') == mode;
    await load(caseId: stays ? id : null, keepSelection: false);
    return stays;
  }

  Future<void> updateHearing(int id, String? date) async {
    await api.putJson('cases/$id/hearing', {'next_hearing': date});
    await load(caseId: id);
  }

  Future<void> updatePeople(int id, List<int> userIds) async {
    await api.putJson('cases/$id/people', {'user_ids': userIds});
    await load(caseId: id);
  }

  Future<void> shareCase(
    int caseId,
    String email, {
    String mode = 'personal',
    String officeUniqueId = '',
  }) async {
    final shareMode = mode == 'office' ? 'office' : 'personal';
    await api.postJson('cases/$caseId/share', {
      if (shareMode == 'personal') 'email': email.trim(),
      'mode': shareMode,
      'office_id': shareMode == 'office' && officeUniqueId.trim().isNotEmpty
          ? officeUniqueId.trim()
          : null,
    });
    await load(caseId: caseId);
  }

  Future<String> requestJoinOffice(
    String officeUniqueId, {
    bool refresh = true,
  }) async {
    final email = (user?.email ?? '').trim();
    if (email.isEmpty) {
      throw ApiException('Sign in again, then retry the join request.');
    }
    final uniqueId = officeUniqueId.trim().toUpperCase().replaceAll(
      RegExp(r'[^A-Z0-9]'),
      '',
    );
    if (uniqueId.isEmpty) {
      throw ApiException('Enter a valid office unique id.');
    }
    final result = await api.postJson('offices/join-request', {
      'email': email,
      'office_unique_id': uniqueId,
    });
    await _refreshUser();
    if (refresh) {
      try {
        await load(caseId: workspace?.active?.id);
      } catch (_) {
        // Join already succeeded; list refresh is best-effort.
      }
    }
    if (result is Map && result['status'] is String) {
      return result['status'] as String;
    }
    return 'Join request sent.';
  }

  Future<void> approveOfficeJoin(int officeId, int requesterId) async {
    final body = await api.postJson(
      'offices/$officeId/approve-join/$requesterId',
      {},
    );
    await _refreshUser();
    final current = workspace;
    if (body is Map<String, dynamic> && current != null) {
      final rows = (body['notifications'] as List? ?? [])
          .whereType<Map>()
          .map((item) => AppNotification.fromJson(Map<String, dynamic>.from(item)))
          .toList();
      workspace = current.withNotifications(rows);
      notifyListeners();
      return;
    }
    await load(caseId: workspace?.active?.id);
  }

  Future<void> approveShare(int caseId) async {
    final body = await api.postJson('cases/$caseId/approve-share', {});
    final current = workspace;
    if (body is Map<String, dynamic> && current != null) {
      final rows = (body['notifications'] as List? ?? [])
          .whereType<Map>()
          .map((item) => AppNotification.fromJson(Map<String, dynamic>.from(item)))
          .toList();
      workspace = current.withNotifications(rows);
      notifyListeners();
      return;
    }
    await load();
  }

  Future<void> requestCloneCase(String caseUniqueId) async {
    await api.postJson('cases/clone', {
      'case_unique_id': caseUniqueId.trim(),
    });
  }

  Future<void> approveCaseClone(int inviteId) async {
    final body =
        await api.postJson('cases/clone-invites/$inviteId/approve', {});
    final current = workspace;
    if (body is Map<String, dynamic> && current != null) {
      final rows = (body['notifications'] as List? ?? [])
          .whereType<Map>()
          .map((item) => AppNotification.fromJson(Map<String, dynamic>.from(item)))
          .toList();
      workspace = current.withNotifications(rows);
      notifyListeners();
      return;
    }
    await load();
  }

  Future<void> assignPerson(int caseId, String email, String role) async {
    await api.postJson('cases/$caseId/assignees', {
      'email': email,
      'role': role,
    });
    await loadCalendar();
  }

  Future<void> updateTasks(int id, String tasks) async {
    await api.putJson('cases/$id/tasks', {'tasks': tasks});
    await load(caseId: id);
  }

  Future<void> syncParties(int id, Map<String, dynamic> payload) async {
    final body = await api.putJson('cases/$id/parties', payload);
    final current = workspace;
    if (body is Map<String, dynamic> && current != null) {
      try {
        workspace = current.withActive(CaseDetail.fromJson(body));
        notifyListeners();
      } catch (_) {
        // The saved case is loaded again below.
      }
    }
    await load(caseId: id);
  }

  Future<void> saveEvent(
    int caseId,
    Map<String, String> fields, {
    int? eventId,
    List<int>? bytes,
    String? filename,
  }) async {
    final path = eventId == null
        ? 'cases/$caseId/events'
        : 'cases/$caseId/events/$eventId';
    final method = eventId == null ? 'POST' : 'PUT';
    await api.upload(method, path, fields, bytes: bytes, filename: filename);
    await load(caseId: caseId);
  }

  Future<void> deleteEvent(int caseId, int eventId) async {
    await api.deleteJson('cases/$caseId/events/$eventId');
    await load(caseId: caseId);
  }

  Future<void> saveDocument(
    int caseId,
    String folder,
    String name, {
    List<int>? bytes,
    String? filename,
  }) async {
    await api.upload(
      'POST',
      'cases/$caseId/documents',
      {'folder': folder, 'name': name},
      bytes: bytes,
      filename: filename,
    );
    await load(caseId: caseId);
  }

  Future<void> deleteDocument(int caseId, int documentId) async {
    await api.deleteJson('cases/$caseId/documents/$documentId');
    await load(caseId: caseId);
  }

  Future<CaseTemplate> createTemplate(String title) async {
    final created = CaseTemplate.fromJson(
      await api.postJson('templates', {'title': title}) as Map<String, dynamic>,
    );
    await load();
    return created;
  }

  Future<void> saveTemplate(int id, String content) async {
    await api.putJson('templates/$id', {'content': content});
    await load();
  }

  Future<File> download(String path, String filename) async {
    final bytes = await api.download(path);
    final file = File('${Directory.systemTemp.path}/$filename');
    await file.writeAsBytes(bytes, flush: true);
    return file;
  }

  Future<void> logout() async {
    try {
      await api.postJson('logout', {});
    } catch (_) {}
    await clearSession();
  }

  Future<void> _storeSession(Map<String, dynamic> body) async {
    api.token = body['token'] as String?;
    user = UserAccount.fromJson(body['user'] as Map<String, dynamic>);
    mode = null;
    api.mode = null;
    workspace = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('casebook_token', api.token ?? '');
    await prefs.remove('casebook_mode');
    await CasebookPush.login(user!.id);
    notifyListeners();
  }

  Future<void> clearSession() async {
    api.token = null;
    api.mode = null;
    user = null;
    workspace = null;
    mode = null;
    await CasebookPush.logout();
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('casebook_token');
    await prefs.remove('casebook_mode');
    notifyListeners();
  }
}
