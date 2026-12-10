class UserAccount {
  UserAccount({
    required this.id,
    required this.name,
    required this.email,
    this.photo,
    this.mobile,
    this.joinedOfficeId,
    this.joinedOfficeName,
    this.planName,
    this.storageLabel,
    this.storageLimitLabel,
    this.casesCount,
    this.casesLimit,
  });

  final int id;
  final String name;
  final String email;
  final String? photo;
  final String? mobile;
  final int? joinedOfficeId;
  final String? joinedOfficeName;
  final String? planName;
  final String? storageLabel;
  final String? storageLimitLabel;
  final int? casesCount;
  final int? casesLimit;

  factory UserAccount.fromJson(Map<String, dynamic> json) {
    final usage = json['usage'];
    final map = usage is Map ? Map<String, dynamic>.from(usage) : null;
    final officeName = (json['joined_office_name'] as String?)?.trim();

    return UserAccount(
      id: json['id'] as int,
      name: json['name'] as String? ?? '',
      email: json['email'] as String? ?? '',
      photo: json['photo'] as String?,
      mobile: json['mobile'] as String?,
      joinedOfficeId: (json['joined_office_id'] as num?)?.toInt(),
      joinedOfficeName: officeName == null || officeName.isEmpty ? null : officeName,
      planName: json['plan_name'] as String?,
      storageLabel: map?['storage_label'] as String?,
      storageLimitLabel: map?['storage_limit_label'] as String?,
      casesCount: (map?['cases_count'] as num?)?.toInt(),
      casesLimit: (map?['cases_limit'] as num?)?.toInt(),
    );
  }

  UserAccount withUsage(Map<String, dynamic> usage) {
    return UserAccount(
      id: id,
      name: name,
      email: email,
      photo: photo,
      mobile: mobile,
      joinedOfficeId: joinedOfficeId,
      joinedOfficeName: joinedOfficeName,
      planName: planName,
      storageLabel: usage['storage_label'] as String?,
      storageLimitLabel: usage['storage_limit_label'] as String?,
      casesCount: (usage['cases_count'] as num?)?.toInt(),
      casesLimit: (usage['cases_limit'] as num?)?.toInt(),
    );
  }
}

class CaseSummary {
  CaseSummary({
    required this.id,
    required this.title,
    required this.partiesLabel,
    required this.court,
    required this.isPinned,
    this.star = false,
    this.nextHearing,
    this.state,
    this.district,
    this.area,
    this.caseNumber,
    this.caseYear,
    this.party1Role,
    this.party2Role,
    this.status,
    this.priority = 'medium',
    this.type,
    this.userId,
    this.mode = 'personal',
    this.counsel = const [],
    this.courtType,
    this.clientPhone,
    this.caseUniqueId,
    this.caseTypeId,
    this.caseTypeLabel,
    this.caseTypeCode,
    this.isShared = false,
    this.officeIds = const [],
    this.offices = const [],
    this.assignedPeople = const [],
  });

  final int id;
  final String title;
  final String partiesLabel;
  final String court;
  final bool isPinned;
  final bool star;
  final String? nextHearing;
  final String? state;
  final String? district;
  final String? area;
  final String? caseNumber;
  final String? caseYear;
  final String? party1Role;
  final String? party2Role;
  final String? status;
  final String priority;
  final String? type;
  final int? userId;
  final String mode;
  final List<String> counsel;
  final String? courtType;
  final String? clientPhone;
  final String? caseUniqueId;
  final int? caseTypeId;
  final String? caseTypeLabel;
  final String? caseTypeCode;
  final bool isShared;
  final List<int> officeIds;
  final List<OfficeRecord> offices;
  final List<CasePerson> assignedPeople;

  static List<int> parseOfficeIds(dynamic value) {
    if (value is List) {
      return [
        for (final item in value)
          if (item is num) item.toInt() else if (item is String) ...parseOfficeIds(item),
      ];
    }
    if (value is num) {
      return [value.toInt()];
    }
    if (value is String && value.trim().isNotEmpty) {
      return [
        for (final part in value.split(','))
          if (int.tryParse(part.trim()) != null) int.parse(part.trim()),
      ];
    }
    return const [];
  }

  factory CaseSummary.fromJson(Map<String, dynamic> json) {
    final officeIds = json.containsKey('office_ids')
        ? parseOfficeIds(json['office_ids'])
        : parseOfficeIds(json['office_id']);
    final offices = [
      for (final item in json['offices'] as List? ?? const [])
        if (item is Map)
          OfficeRecord.fromJson(Map<String, dynamic>.from(item)),
    ];
    return CaseSummary(
      id: json['id'] as int,
      title: json['title'] as String? ?? 'Untitled Case',
      partiesLabel: json['parties_label'] as String? ?? '',
      court: json['court'] as String? ?? '',
      isPinned: json['is_pinned'] == true ||
          json['is_pinned'] == 1 ||
          json['is_pinned'] == '1',
      star: json['star'] == true || json['star'] == 1 || json['star'] == '1',
      nextHearing: json['next_hearing'] as String?,
      state: json['state'] as String?,
      district: json['district'] as String?,
      area: json['area'] as String?,
      caseNumber: json['case_number'] as String?,
      caseYear: json['case_year'] as String?,
      party1Role: json['party1_role'] as String?,
      party2Role: json['party2_role'] as String?,
      status: json['status'] as String?,
      priority: json['priority'] as String? ?? 'medium',
      type: json['type'] as String?,
      userId: json['user_id'] as int?,
      mode: json['mode'] as String? ?? 'personal',
      counsel: [
        for (final name in json['counsel'] as List? ?? const [])
          if (name is String && name.trim().isNotEmpty) name,
      ],
      courtType: json['court_type'] as String?,
      clientPhone: json['client_phone'] as String?,
      caseUniqueId: json['case_unique_id'] as String?,
      caseTypeId: (json['case_type'] as Map?)?['id'] as int?,
      caseTypeLabel: (json['case_type'] as Map?)?['label'] as String?,
      caseTypeCode: (json['case_type'] as Map?)?['code'] as String?,
      isShared: json['is_shared'] == true ||
          json['is_shared'] == 1 ||
          json['is_shared'] == '1',
      officeIds: officeIds,
      offices: offices,
      assignedPeople: [
        for (final item in json['assignees'] as List? ?? const [])
          if (item is Map)
            CasePerson.fromJson(Map<String, dynamic>.from(item)),
      ],
    );
  }

  String get haystack =>
      '$title $partiesLabel $court ${caseUniqueId ?? ''}'.toLowerCase();
}

class Party {
  Party({
    required this.id,
    required this.side,
    required this.name,
    this.phone,
  });

  final int id;
  final int side;
  final String name;
  final String? phone;

  factory Party.fromJson(Map<String, dynamic> json) {
    final phone = (json['phone'] as String?)?.trim();
    return Party(
      id: (json['id'] as num).toInt(),
      side: (json['side'] as num).toInt(),
      name: json['name'] as String? ?? '',
      phone: phone == null || phone.isEmpty ? null : phone,
    );
  }
}

class CaseEvent {
  CaseEvent({
    required this.id,
    required this.date,
    required this.title,
    required this.description,
    required this.isHearing,
    this.fileName,
    this.fileSize,
    this.fileUrl,
  });

  final int id;
  final String date;
  final String title;
  final String description;
  final bool isHearing;
  final String? fileName;
  final String? fileSize;
  final String? fileUrl;

  factory CaseEvent.fromJson(Map<String, dynamic> json) {
    return CaseEvent(
      id: json['id'] as int,
      date: json['event_date'] as String? ?? '',
      title: json['title'] as String? ?? '',
      description: json['description'] as String? ?? '',
      isHearing: json['is_hearing'] == true,
      fileName: json['file_name'] as String?,
      fileSize: json['file_size'] as String?,
      fileUrl: json['file_url'] as String?,
    );
  }
}

class CaseDocument {
  CaseDocument({
    required this.id,
    required this.name,
    required this.folder,
    this.size,
    this.fileUrl,
    this.createdAt,
  });

  final int id;
  final String name;
  final String folder;
  final String? size;
  final String? fileUrl;
  final String? createdAt;

  factory CaseDocument.fromJson(Map<String, dynamic> json) {
    return CaseDocument(
      id: json['id'] as int,
      name: json['name'] as String? ?? '',
      folder: json['folder'] as String? ?? '',
      size: json['size'] as String?,
      fileUrl: json['file_url'] as String?,
      createdAt: json['created_at'] as String?,
    );
  }
}

class CaseDetail extends CaseSummary {
  CaseDetail({
    required super.id,
    required super.title,
    required super.partiesLabel,
    required super.court,
    required super.isPinned,
    super.star,
    super.nextHearing,
    super.state,
    super.district,
    super.area,
    super.caseNumber,
    super.caseYear,
    super.party1Role,
    super.party2Role,
    super.status,
    super.priority,
    super.type,
    super.userId,
    super.mode,
    super.counsel,
    super.courtType,
    super.clientPhone,
    super.caseUniqueId,
    super.caseTypeId,
    super.caseTypeLabel,
    super.caseTypeCode,
    super.isShared,
    super.officeIds,
    super.offices,
    required this.tasks,
    required this.parties,
    required this.events,
    required this.documents,
    this.assignees = const [],
    this.team,
  });

  final String tasks;
  final List<Party> parties;
  final List<CaseEvent> events;
  final List<CaseDocument> documents;
  final List<CasePerson> assignees;
  final List<CasePerson>? team;

  factory CaseDetail.fromJson(Map<String, dynamic> json) {
    final summary = CaseSummary.fromJson(json);
    return CaseDetail(
      id: summary.id,
      title: summary.title,
      partiesLabel: summary.partiesLabel,
      court: summary.court,
      isPinned: summary.isPinned,
      star: summary.star,
      nextHearing: summary.nextHearing,
      state: summary.state,
      district: summary.district,
      area: summary.area,
      caseNumber: summary.caseNumber,
      caseYear: summary.caseYear,
      party1Role: summary.party1Role,
      party2Role: summary.party2Role,
      status: summary.status,
      priority: summary.priority,
      type: summary.type,
      userId: summary.userId,
      mode: summary.mode,
      counsel: summary.counsel,
      courtType: summary.courtType,
      clientPhone: summary.clientPhone,
      caseUniqueId: summary.caseUniqueId,
      caseTypeId: summary.caseTypeId,
      caseTypeLabel: summary.caseTypeLabel,
      caseTypeCode: summary.caseTypeCode,
      isShared: summary.isShared,
      officeIds: summary.officeIds,
      offices: summary.offices,
      tasks: json['tasks'] as String? ?? '',
      parties: (json['parties'] as List? ?? [])
          .map((item) => Party.fromJson(item as Map<String, dynamic>))
          .toList(),
      events: (json['events'] as List? ?? [])
          .map((item) => CaseEvent.fromJson(item as Map<String, dynamic>))
          .toList(),
      documents: (json['documents'] as List? ?? [])
          .map((item) => CaseDocument.fromJson(item as Map<String, dynamic>))
          .toList(),
      assignees: [
        for (final item in json['assignees'] as List? ?? const [])
          CasePerson.fromJson(item as Map<String, dynamic>),
      ],
      team: json['team'] == null
          ? null
          : [
              for (final item in json['team'] as List)
                CasePerson.fromJson(item as Map<String, dynamic>),
            ],
    );
  }
}

class CasePerson {
  const CasePerson({
    required this.id,
    required this.email,
    required this.roleName,
  });

  final int id;
  final String email;
  final String roleName;

  factory CasePerson.fromJson(Map<String, dynamic> json) {
    return CasePerson(
      id: json['id'] as int,
      email: json['email'] as String? ?? '',
      roleName: json['role_name'] as String? ?? '',
    );
  }
}

class CaseTemplate {
  CaseTemplate({
    required this.id,
    required this.title,
    required this.content,
    required this.exportUrl,
  });

  final int id;
  final String title;
  final String content;
  final String exportUrl;

  factory CaseTemplate.fromJson(Map<String, dynamic> json) {
    return CaseTemplate(
      id: json['id'] as int,
      title: json['title'] as String? ?? '',
      content: json['content'] as String? ?? '',
      exportUrl: json['export_url'] as String? ?? '',
    );
  }
}

class AreaPlace {
  AreaPlace({required this.name, required this.courts});

  final String name;
  final List<String> courts;

  factory AreaPlace.fromJson(Map<String, dynamic> json) {
    return AreaPlace(
      name: json['name'] as String? ?? '',
      courts: (json['courts'] as List? ?? [])
          .map((item) => item.toString())
          .toList(),
    );
  }
}

class CourtPlace {
  CourtPlace({
    required this.name,
    required this.courts,
    this.areas = const [],
    this.courtType,
  });

  final String name;
  final List<String> courts;
  final List<AreaPlace> areas;
  final String? courtType;

  factory CourtPlace.fromJson(Map<String, dynamic> json) {
    return CourtPlace(
      name: json['name'] as String? ?? '',
      courts: (json['courts'] as List? ?? [])
          .map((item) => item.toString())
          .toList(),
      areas: (json['areas'] as List? ?? [])
          .map((item) => AreaPlace.fromJson(item as Map<String, dynamic>))
          .toList(),
      courtType: json['court_type'] as String?,
    );
  }
}

class StatePlace {
  StatePlace({required this.name, required this.districts});

  final String name;
  final List<CourtPlace> districts;

  factory StatePlace.fromJson(Map<String, dynamic> json) {
    return StatePlace(
      name: json['name'] as String? ?? '',
      districts: (json['districts'] as List? ?? [])
          .map((item) => CourtPlace.fromJson(item as Map<String, dynamic>))
          .toList(),
    );
  }
}

class AppNotification {
  AppNotification({
    required this.id,
    required this.title,
    required this.date,
    this.type = 'hearing_reminder',
    this.caseId,
    this.officeId,
    this.requesterId,
    this.inviteId,
    this.action,
  });

  final int id;
  final String title;
  final String date;
  final String type;
  final int? caseId;
  final int? officeId;
  final int? requesterId;
  final int? inviteId;
  final String? action;

  bool get canApproveShare => action == 'approve_share' && caseId != null;

  bool get canApproveOfficeJoin =>
      action == 'approve_office_join' && officeId != null && requesterId != null;

  bool get canApproveCaseClone =>
      action == 'approve_case_clone' && inviteId != null;

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    return AppNotification(
      id: (json['id'] as num).toInt(),
      title: json['title'] as String? ?? '',
      date: json['date'] as String? ?? '',
      type: json['type'] as String? ?? 'hearing_reminder',
      caseId: (json['case_id'] as num?)?.toInt(),
      officeId: (json['office_id'] as num?)?.toInt(),
      requesterId: (json['requester_id'] as num?)?.toInt(),
      inviteId: (json['invite_id'] as num?)?.toInt(),
      action: json['action'] as String?,
    );
  }
}

class CaseKind {
  const CaseKind({
    required this.id,
    required this.code,
    required this.name,
    required this.category,
    this.courtType,
  });

  final int id;
  final String code;
  final String name;
  final String category;
  final String? courtType;

  String get label => '$code - $name';

  factory CaseKind.fromJson(Map<String, dynamic> json) {
    return CaseKind(
      id: json['id'] as int,
      code: json['code'] as String? ?? '',
      name: json['name'] as String? ?? '',
      category: json['category'] as String? ?? '',
      courtType: json['court_type'] as String?,
    );
  }
}

class OfficeRecord {
  const OfficeRecord({
    required this.id,
    required this.name,
    this.ownerId,
    this.officeUniqueId,
    this.city,
    this.address,
    this.members = const [],
    this.joinRequested = false,
  });

  final int id;
  final String name;
  final int? ownerId;
  final String? officeUniqueId;
  final String? city;
  final String? address;
  final List<int> members;
  final bool joinRequested;

  factory OfficeRecord.fromJson(Map<String, dynamic> json) {
    final city = (json['city'] as String?)?.trim();
    final address = (json['address'] as String?)?.trim();
    final uniqueId = (json['office_unique_id'] as String?)?.trim();
    return OfficeRecord(
      id: (json['id'] as num).toInt(),
      name: json['name'] as String? ?? '',
      ownerId: (json['owner_id'] as num?)?.toInt(),
      officeUniqueId: uniqueId == null || uniqueId.isEmpty ? null : uniqueId,
      city: city == null || city.isEmpty ? null : city,
      address: address == null || address.isEmpty ? null : address,
      members: [
        for (final id in json['members'] as List? ?? const [])
          if (id is num) id.toInt(),
      ],
      joinRequested: json['join_requested'] == true ||
          json['join_requested'] == 1 ||
          json['join_requested'] == '1',
    );
  }
}

class OfficeMember {
  const OfficeMember({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    this.joinedOfficeRole,
    this.photo,
  });

  final int id;
  final String name;
  final String email;
  final String role;
  final String? joinedOfficeRole;
  final String? photo;

  factory OfficeMember.fromJson(Map<String, dynamic> json) {
    final joinedRole = (json['joined_office_role'] as String?)?.trim();
    return OfficeMember(
      id: (json['id'] as num).toInt(),
      name: json['name'] as String? ?? '',
      email: json['email'] as String? ?? '',
      role: json['role'] as String? ?? '',
      joinedOfficeRole:
          joinedRole == null || joinedRole.isEmpty ? null : joinedRole,
      photo: json['photo'] as String?,
    );
  }
}

class OfficeCaseRow {
  const OfficeCaseRow({
    required this.id,
    required this.title,
    this.partiesLabel,
    this.caseNumber,
    this.caseYear,
    this.court,
    this.status,
    this.caseTypeCode,
  });

  final int id;
  final String title;
  final String? partiesLabel;
  final String? caseNumber;
  final String? caseYear;
  final String? court;
  final String? status;
  final String? caseTypeCode;

  factory OfficeCaseRow.fromJson(Map<String, dynamic> json) {
    String? text(String key) {
      final value = (json[key] as String?)?.trim();
      return value == null || value.isEmpty ? null : value;
    }

    final caseType = json['case_type'];
    final code = caseType is Map
        ? (caseType['code'] as String?)?.trim()
        : null;

    return OfficeCaseRow(
      id: (json['id'] as num).toInt(),
      title: json['title'] as String? ?? '',
      partiesLabel: text('parties_label'),
      caseNumber: text('case_number'),
      caseYear: text('case_year'),
      court: text('court'),
      status: text('status'),
      caseTypeCode: code == null || code.isEmpty ? null : code,
    );
  }
}

class OfficePermission {
  const OfficePermission({required this.area, required this.allowed});

  final String area;
  final List<String> allowed;

  factory OfficePermission.fromJson(Map<String, dynamic> json) {
    return OfficePermission(
      area: json['area'] as String? ?? '',
      allowed: [
        for (final item in json['allowed'] as List? ?? const []) item.toString(),
      ],
    );
  }
}

class OfficeRole {
  const OfficeRole({
    required this.name,
    required this.people,
    required this.permissions,
  });

  final String name;
  final List<String> people;
  final List<OfficePermission> permissions;

  factory OfficeRole.fromJson(Map<String, dynamic> json) {
    return OfficeRole(
      name: json['name'] as String? ?? '',
      people: [
        for (final item in json['people'] as List? ?? const []) item.toString(),
      ],
      permissions: [
        for (final item in json['permissions'] as List? ?? const [])
          if (item is Map)
            OfficePermission.fromJson(Map<String, dynamic>.from(item)),
      ],
    );
  }
}

class OfficeRoleOption {
  const OfficeRoleOption({
    required this.id,
    required this.slug,
    required this.name,
  });

  final int id;
  final String slug;
  final String name;

  factory OfficeRoleOption.fromJson(Map<String, dynamic> json) {
    return OfficeRoleOption(
      id: (json['id'] as num).toInt(),
      slug: json['slug'] as String? ?? '',
      name: json['name'] as String? ?? '',
    );
  }
}

class OfficePermissionOption {
  const OfficePermissionOption({
    required this.id,
    required this.group,
    required this.action,
  });

  final int id;
  final String group;
  final String action;

  factory OfficePermissionOption.fromJson(Map<String, dynamic> json) {
    return OfficePermissionOption(
      id: (json['id'] as num).toInt(),
      group: json['group'] as String? ?? '',
      action: json['action'] as String? ?? '',
    );
  }
}

class OfficeDetail {
  const OfficeDetail({
    required this.caseCount,
    required this.memberCount,
    required this.members,
    required this.cases,
    this.roles = const [],
    this.joinRequests = const [],
    this.promoteUsers = const [],
    this.promoteRoles = const {},
    this.rolePermissionRoles = const [],
    this.rolePermissions = const [],
    this.rolePermissionMap = const {},
    this.canLeave = false,
    this.canEdit = false,
    this.canDelete = false,
    this.canPromote = false,
    this.canManageRolePermissions = false,
  });

  final int caseCount;
  final int memberCount;
  final List<OfficeMember> members;
  final List<OfficeCaseRow> cases;
  final List<OfficeRole> roles;
  final List<OfficeJoinRequest> joinRequests;
  final List<OfficeMember> promoteUsers;
  final Map<String, String> promoteRoles;
  final List<OfficeRoleOption> rolePermissionRoles;
  final List<OfficePermissionOption> rolePermissions;
  final Map<String, List<int>> rolePermissionMap;
  final bool canLeave;
  final bool canEdit;
  final bool canDelete;
  final bool canPromote;
  final bool canManageRolePermissions;

  factory OfficeDetail.fromJson(Map<String, dynamic> json) {
    final promoteRolesRaw = json['promote_roles'];
    final rolePermissionMapRaw = json['role_permission_map'];
    return OfficeDetail(
      caseCount: (json['case_count'] as num?)?.toInt() ?? 0,
      memberCount: (json['member_count'] as num?)?.toInt() ?? 0,
      canLeave: json['can_leave'] == true ||
          json['can_leave'] == 1 ||
          json['can_leave'] == '1',
      canEdit: json['can_edit'] == true ||
          json['can_edit'] == 1 ||
          json['can_edit'] == '1',
      canDelete: json['can_delete'] == true ||
          json['can_delete'] == 1 ||
          json['can_delete'] == '1',
      canPromote: json['can_promote'] == true ||
          json['can_promote'] == 1 ||
          json['can_promote'] == '1',
        canManageRolePermissions: json['can_manage_role_permissions'] == true ||
          json['can_manage_role_permissions'] == 1 ||
          json['can_manage_role_permissions'] == '1',
      members: [
        for (final item in json['members'] as List? ?? const [])
          if (item is Map) OfficeMember.fromJson(Map<String, dynamic>.from(item)),
      ],
      cases: [
        for (final item in json['cases'] as List? ?? const [])
          if (item is Map) OfficeCaseRow.fromJson(Map<String, dynamic>.from(item)),
      ],
      roles: [
        for (final item in json['roles'] as List? ?? const [])
          if (item is Map) OfficeRole.fromJson(Map<String, dynamic>.from(item)),
      ],
      joinRequests: [
        for (final item in json['join_requests'] as List? ?? const [])
          OfficeJoinRequest.fromJson(item),
      ],
      promoteUsers: [
        for (final item in json['promote_users'] as List? ?? const [])
          if (item is Map) OfficeMember.fromJson(Map<String, dynamic>.from(item)),
      ],
      promoteRoles: promoteRolesRaw is Map
          ? promoteRolesRaw.map(
              (key, value) => MapEntry(key.toString(), value.toString()),
            )
          : const {},
      rolePermissionRoles: [
        for (final item in json['role_permission_roles'] as List? ?? const [])
          if (item is Map)
            OfficeRoleOption.fromJson(Map<String, dynamic>.from(item)),
      ],
      rolePermissions: [
        for (final item in json['role_permissions'] as List? ?? const [])
          if (item is Map)
            OfficePermissionOption.fromJson(Map<String, dynamic>.from(item)),
      ],
      rolePermissionMap: {
        if (rolePermissionMapRaw is Map)
          for (final entry in rolePermissionMapRaw.entries)
            entry.key.toString(): [
              if (entry.value is List)
                for (final id in entry.value)
                  if (id is num) id.toInt(),
            ],
      },
    );
  }
}

class OfficeJoinRequest {
  const OfficeJoinRequest({
    required this.email,
    this.name = '',
    this.photo,
  });

  final String email;
  final String name;
  final String? photo;

  factory OfficeJoinRequest.fromJson(Object? json) {
    if (json is Map) {
      final map = Map<String, dynamic>.from(json);
      return OfficeJoinRequest(
        email: map['email'] as String? ?? '',
        name: map['name'] as String? ?? '',
        photo: map['photo'] as String?,
      );
    }

    return OfficeJoinRequest(email: json?.toString() ?? '');
  }
}

class Workspace {
  Workspace({
    required this.filter,
    required this.today,
    required this.counts,
    required this.filters,
    required this.tabs,
    required this.party1Roles,
    required this.party2Roles,
    required this.folders,
    required this.cases,
    required this.templates,
    this.locations = const [],
    this.caseTypes = const [],
    this.offices = const [],
    this.shareOffices = const [],
    this.notifications = const [],
    this.permissions,
    this.active,
    this.page = 1,
    this.lastPage = 1,
    this.total = 0,
  });

  final String filter;
  final String today;
  final Map<String, int> counts;
  final List<String> filters;
  final List<String> tabs;
  final Map<String, String> party1Roles;
  final Map<String, String> party2Roles;
  final List<String> folders;
  final List<StatePlace> locations;
  final List<CaseKind> caseTypes;
  final List<OfficeRecord> offices;
  final List<OfficeRecord> shareOffices;
  final List<CaseSummary> cases;
  final List<CaseTemplate> templates;
  final List<AppNotification> notifications;
  final Map<String, Map<String, bool>>? permissions;
  final CaseDetail? active;
  final int page;
  final int lastPage;
  final int total;

  bool allows(String group, String action) {
    final grants = permissions;
    if (grants == null) {
      return true;
    }
    return grants[group]?[action] ?? false;
  }

  factory Workspace.fromJson(Map<String, dynamic> json) {
    return Workspace(
      filter: json['filter'] as String? ?? 'All',
      today: json['today'] as String? ?? '',
      counts: (json['counts'] as Map? ?? {}).map(
        (key, value) => MapEntry(key.toString(), (value as num).toInt()),
      ),
      filters: (json['filters'] as List? ?? [])
          .map((item) => item.toString())
          .toList(),
      tabs: (json['tabs'] as List? ?? [])
          .map((item) => item.toString())
          .toList(),
      party1Roles: (json['party1_roles'] as Map? ?? {}).map(
        (key, value) => MapEntry(key.toString(), value.toString()),
      ),
      party2Roles: (json['party2_roles'] as Map? ?? {}).map(
        (key, value) => MapEntry(key.toString(), value.toString()),
      ),
      folders: (json['folders'] as List? ?? [])
          .map((item) => item.toString())
          .toList(),
      locations: (json['locations'] as List? ?? [])
          .map((item) => StatePlace.fromJson(item as Map<String, dynamic>))
          .toList(),
      caseTypes: (json['case_types'] as List? ?? [])
          .map((item) => CaseKind.fromJson(item as Map<String, dynamic>))
          .toList(),
      offices: (json['offices'] as List? ?? [])
          .map((item) => OfficeRecord.fromJson(item as Map<String, dynamic>))
          .toList(),
      shareOffices: (json['share_offices'] as List? ?? json['offices'] as List? ?? [])
          .map((item) => OfficeRecord.fromJson(item as Map<String, dynamic>))
          .toList(),
      cases: (json['cases'] as List? ?? [])
          .map((item) => CaseSummary.fromJson(item as Map<String, dynamic>))
          .toList(),
      templates: (json['templates'] as List? ?? [])
          .map((item) => CaseTemplate.fromJson(item as Map<String, dynamic>))
          .toList(),
      notifications: (json['notifications'] as List? ?? [])
          .map((item) => AppNotification.fromJson(item as Map<String, dynamic>))
          .toList(),
      permissions: json.containsKey('permissions')
          ? _readPermissions(json['permissions'])
          : null,
      active: json['case'] == null
          ? null
          : CaseDetail.fromJson(json['case'] as Map<String, dynamic>),
      page: (json['page'] as num?)?.toInt() ?? 1,
      lastPage: (json['last_page'] as num?)?.toInt() ?? 1,
      total: (json['total'] as num?)?.toInt() ?? 0,
    );
  }

  Workspace withActive(CaseDetail detail) {
    return copyWith(
      cases: [
        for (final item in cases)
          if (item.id == detail.id) detail else item,
      ],
      active: detail,
    );
  }

  Workspace withNotifications(List<AppNotification> items) {
    return copyWith(notifications: items);
  }

  Workspace withCases(
    List<CaseSummary> items, {
    int? page,
    int? lastPage,
    int? total,
  }) {
    return copyWith(
      cases: items,
      page: page,
      lastPage: lastPage,
      total: total,
    );
  }

  Workspace copyWith({
    String? filter,
    String? today,
    Map<String, int>? counts,
    List<String>? filters,
    List<String>? tabs,
    Map<String, String>? party1Roles,
    Map<String, String>? party2Roles,
    List<String>? folders,
    List<StatePlace>? locations,
    List<CaseKind>? caseTypes,
    List<OfficeRecord>? offices,
    List<OfficeRecord>? shareOffices,
    List<CaseSummary>? cases,
    List<CaseTemplate>? templates,
    List<AppNotification>? notifications,
    Map<String, Map<String, bool>>? permissions,
    CaseDetail? active,
    int? page,
    int? lastPage,
    int? total,
  }) {
    return Workspace(
      filter: filter ?? this.filter,
      today: today ?? this.today,
      counts: counts ?? this.counts,
      filters: filters ?? this.filters,
      tabs: tabs ?? this.tabs,
      party1Roles: party1Roles ?? this.party1Roles,
      party2Roles: party2Roles ?? this.party2Roles,
      folders: folders ?? this.folders,
      locations: locations ?? this.locations,
      caseTypes: caseTypes ?? this.caseTypes,
      offices: offices ?? this.offices,
      shareOffices: shareOffices ?? this.shareOffices,
      cases: cases ?? this.cases,
      templates: templates ?? this.templates,
      notifications: notifications ?? this.notifications,
      permissions: permissions ?? this.permissions,
      active: active ?? this.active,
      page: page ?? this.page,
      lastPage: lastPage ?? this.lastPage,
      total: total ?? this.total,
    );
  }
}

Map<String, Map<String, bool>> _readPermissions(Object? raw) {
  final grants = <String, Map<String, bool>>{};
  if (raw is Map) {
    raw.forEach((group, actions) {
      final parsed = <String, bool>{};
      if (actions is Map) {
        actions.forEach((action, value) {
          parsed[action.toString()] = value == true;
        });
      }
      grants[group.toString()] = parsed;
    });
  }
  return grants;
}
