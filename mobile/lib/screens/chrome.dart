import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../app_state.dart';
import '../models.dart';
import '../theme.dart';

String avatarLetter(AppState state) {
  final name = state.user?.name.trim() ?? '';
  final email = state.user?.email.trim() ?? '';
  final source = name.isNotEmpty ? name : (email.isNotEmpty ? email : 'A');
  return source[0].toUpperCase();
}

String formatDay(String? value) {
  if (value == null || value.isEmpty) {
    return '';
  }
  final date = DateTime.tryParse(value);
  if (date == null) {
    return value;
  }
  const months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
  ];
  return '${date.day} ${months[date.month - 1]} ${date.year}';
}

class CasebookTopBar extends StatelessWidget {
  const CasebookTopBar({
    super.key,
    required this.title,
    required this.onMenu,
    this.onAvatar,
    this.avatarLetter = 'A',
    this.searching = false,
    this.searchController,
    this.searchHint = 'Search',
    this.onStartSearch,
    this.onCloseSearch,
    this.onSearchChanged,
    this.notifications = const [],
    this.onApproveShare,
    this.onApproveOfficeJoin,
    this.onApproveCaseClone,
    this.subtitle,
    this.menuIcon = Icons.menu,
    this.menuLabel,
    this.menuColor,
    this.menuButtonStyle = false,
    this.actions = const [],
    this.titleTrailing,
  });

  final String title;
  final VoidCallback onMenu;
  final IconData menuIcon;
  final String? menuLabel;
  final Color? menuColor;
  final bool menuButtonStyle;
  final List<Widget> actions;
  final Widget? titleTrailing;
  final VoidCallback? onAvatar;
  final String avatarLetter;
  final bool searching;
  final TextEditingController? searchController;
  final String searchHint;
  final VoidCallback? onStartSearch;
  final VoidCallback? onCloseSearch;
  final ValueChanged<String>? onSearchChanged;
  final List<AppNotification> notifications;
  final Future<void> Function(int caseId)? onApproveShare;
  final Future<void> Function(int officeId, int requesterId)? onApproveOfficeJoin;
  final Future<void> Function(int inviteId)? onApproveCaseClone;
  final Widget? subtitle;

  Widget _searchField() {
    return Container(
      height: 45,
      margin: const EdgeInsets.only(left: 4),
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: const Color(0xFFF3F4F6),
        borderRadius: BorderRadius.circular(10),
      ),
      child: Row(
        children: [
          const Icon(Icons.search, size: 18, color: casebookMuted),
          const SizedBox(width: 8),
          Expanded(
            child: TextField(
              controller: searchController,
              autofocus: true,
              decoration: InputDecoration(
                hintText: searchHint,
                border: InputBorder.none,
                enabledBorder: InputBorder.none,
                focusedBorder: InputBorder.none,
                filled: false,
                contentPadding: EdgeInsets.zero,
                isDense: true,
              ),
              onChanged: onSearchChanged,
            ),
          ),
          IconButton(
            onPressed: onCloseSearch,
            padding: EdgeInsets.zero,
            constraints: const BoxConstraints(minWidth: 32, minHeight: 32),
            icon: const Icon(Icons.close, size: 20, color: casebookText),
          ),
        ],
      ),
    );
  }

  Widget _avatar() {
    return GestureDetector(
      onTap: onAvatar,
      child: CircleAvatar(
        radius: 16,
        backgroundColor: casebookPurple,
        child: Text(
          avatarLetter,
          style: const TextStyle(
            color: Colors.white,
            fontWeight: FontWeight.w700,
            fontSize: 14,
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    if (menuLabel != null) {
      return Material(
        color: Colors.white,
        child: Padding(
        padding: const EdgeInsets.fromLTRB(8, 4, 8, 4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                if (menuButtonStyle)
                  Material(
                    color: menuColor ?? casebookBlue,
                    borderRadius: BorderRadius.circular(10),
                    child: InkWell(
                      onTap: onMenu,
                      borderRadius: BorderRadius.circular(10),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 8,
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(menuIcon, size: 18, color: Colors.white),
                            const SizedBox(width: 4),
                            Text(
                              menuLabel!,
                              style: const TextStyle(
                                color: Colors.white,
                                fontWeight: FontWeight.w700,
                                fontSize: 14,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  )
                else
                  TextButton(
                    onPressed: onMenu,
                    style: TextButton.styleFrom(
                      foregroundColor: menuColor ?? casebookBlue,
                      padding: const EdgeInsets.symmetric(horizontal: 4),
                      minimumSize: Size.zero,
                      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(
                          menuIcon,
                          size: 22,
                          color: menuColor ?? casebookBlue,
                        ),
                        const SizedBox(width: 2),
                        Text(
                          menuLabel!,
                          style: TextStyle(
                            color: menuColor ?? casebookBlue,
                            fontWeight: FontWeight.w700,
                            fontSize: 14,
                          ),
                        ),
                      ],
                    ),
                  ),
                if (searching && searchController != null)
                  Expanded(child: _searchField())
                else
                  const Spacer(),
                if (!searching && onStartSearch != null)
                  IconButton(
                    onPressed: onStartSearch,
                    icon: const Icon(
                      Icons.search,
                      size: 22,
                      color: casebookText,
                    ),
                  ),
                CasebookNotificationButton(
                  items: notifications,
                  onApproveShare: onApproveShare,
                  onApproveOfficeJoin: onApproveOfficeJoin,
                  onApproveCaseClone: onApproveCaseClone,
                ),
                if (onAvatar != null) _avatar(),
                ...actions,
              ],
            ),
            if (!searching)
              Padding(
                padding: const EdgeInsets.only(left: 4, top: 4, right: 4),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.center,
                      children: [
                        Expanded(
                          child: Text(
                            title,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: casebookText,
                              fontSize: 20,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        if (titleTrailing != null) ...[
                          const SizedBox(width: 8),
                          titleTrailing!,
                        ],
                      ],
                    ),
                    ?subtitle,
                  ],
                ),
              ),
          ],
        ),
        ),
      );
    }

    return Material(
      color: Colors.white,
      child: Padding(
      padding: const EdgeInsets.fromLTRB(4, 4, 12, 4),
      child: Row(
        crossAxisAlignment: subtitle == null
            ? CrossAxisAlignment.center
            : CrossAxisAlignment.start,
        children: [
          if (menuLabel != null)
            TextButton(
              onPressed: onMenu,
              style: TextButton.styleFrom(
                foregroundColor: casebookBlue,
                padding: const EdgeInsets.symmetric(horizontal: 8),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(menuIcon, size: 22, color: casebookBlue),
                  const SizedBox(width: 2),
                  Text(
                    menuLabel!,
                    style: const TextStyle(
                      color: casebookBlue,
                      fontWeight: FontWeight.w700,
                      fontSize: 14,
                    ),
                  ),
                ],
              ),
            )
          else
            IconButton(
              onPressed: onMenu,
              icon: Icon(menuIcon, size: 26, color: casebookText),
            ),
          if (searching && searchController != null)
            Expanded(
              child: Container(
                height: 45,
                margin: const EdgeInsets.only(left: 4),
                padding: const EdgeInsets.symmetric(horizontal: 12),
                decoration: BoxDecoration(
                  color: const Color(0xFFF3F4F6),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.search, size: 18, color: casebookMuted),
                    const SizedBox(width: 8),
                    Expanded(
                      child: TextField(
                        controller: searchController,
                        autofocus: true,
                        decoration: InputDecoration(
                          hintText: searchHint,
                          border: InputBorder.none,
                          enabledBorder: InputBorder.none,
                          focusedBorder: InputBorder.none,
                          filled: false,
                          contentPadding: EdgeInsets.zero,
                          isDense: true,
                        ),
                        onChanged: onSearchChanged,
                      ),
                    ),
                    IconButton(
                      onPressed: onCloseSearch,
                      padding: EdgeInsets.zero,
                      constraints: const BoxConstraints(
                        minWidth: 32,
                        minHeight: 32,
                      ),
                      icon: const Icon(
                        Icons.close,
                        size: 20,
                        color: casebookText,
                      ),
                    ),
                  ],
                ),
              ),
            )
          else ...[
            Expanded(
              child: Padding(
                padding: EdgeInsets.only(top: subtitle == null ? 0 : 10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: const TextStyle(
                        color: casebookText,
                        fontSize: 20,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    ?subtitle,
                  ],
                ),
              ),
            ),
            if (onStartSearch != null)
              IconButton(
                onPressed: onStartSearch,
                icon: const Icon(Icons.search, size: 22, color: casebookText),
              ),
          ],
          CasebookNotificationButton(
            items: notifications,
            onApproveShare: onApproveShare,
            onApproveOfficeJoin: onApproveOfficeJoin,
            onApproveCaseClone: onApproveCaseClone,
          ),
          if (onAvatar != null)
            Padding(
              padding: EdgeInsets.only(top: subtitle == null ? 0 : 8),
              child: GestureDetector(
                onTap: onAvatar,
                child: CircleAvatar(
                  radius: 16,
                  backgroundColor: casebookPurple,
                  child: Text(
                    avatarLetter,
                    style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                      fontSize: 14,
                    ),
                  ),
                ),
              ),
            ),
          ...actions,
        ],
      ),
      ),
    );
  }
}

class CasebookNotificationButton extends StatelessWidget {
  const CasebookNotificationButton({
    super.key,
    required this.items,
    this.onApproveShare,
    this.onApproveOfficeJoin,
    this.onApproveCaseClone,
  });

  final List<AppNotification> items;
  final Future<void> Function(int caseId)? onApproveShare;
  final Future<void> Function(int officeId, int requesterId)? onApproveOfficeJoin;
  final Future<void> Function(int inviteId)? onApproveCaseClone;

  @override
  Widget build(BuildContext context) {
    final count = items.length;

    return IconButton(
      tooltip: 'Notifications',
      onPressed: () {
        showModalBottomSheet<void>(
          context: context,
          backgroundColor: Colors.white,
          shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.vertical(top: Radius.circular(16)),
          ),
          builder: (context) => _NotificationSheet(
            items: items,
            onApproveShare: onApproveShare,
            onApproveOfficeJoin: onApproveOfficeJoin,
            onApproveCaseClone: onApproveCaseClone,
          ),
        );
      },
      icon: Stack(
        clipBehavior: Clip.none,
        children: [
          const Icon(Icons.notifications_none, size: 22, color: casebookText),
          if (count > 0)
            Positioned(
              right: -6,
              top: -4,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 4),
                constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
                decoration: BoxDecoration(
                  color: const Color(0xFFEF4444),
                  borderRadius: BorderRadius.circular(8),
                ),
                alignment: Alignment.center,
                child: Text(
                  count > 99 ? '99+' : '$count',
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 10,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _NotificationSheet extends StatefulWidget {
  const _NotificationSheet({
    required this.items,
    this.onApproveShare,
    this.onApproveOfficeJoin,
    this.onApproveCaseClone,
  });

  final List<AppNotification> items;
  final Future<void> Function(int caseId)? onApproveShare;
  final Future<void> Function(int officeId, int requesterId)? onApproveOfficeJoin;
  final Future<void> Function(int inviteId)? onApproveCaseClone;

  @override
  State<_NotificationSheet> createState() => _NotificationSheetState();
}

class _NotificationSheetState extends State<_NotificationSheet> {
  late List<AppNotification> items = List.of(widget.items);
  String? approvingKey;

  Future<void> _approve(AppNotification item) async {
    if (approvingKey != null) {
      return;
    }
    if (item.canApproveShare) {
      final caseId = item.caseId;
      final onApprove = widget.onApproveShare;
      if (caseId == null || onApprove == null) {
        return;
      }
      setState(() => approvingKey = 'case-$caseId');
      try {
        await onApprove(caseId);
        if (!mounted) {
          return;
        }
        setState(() {
          items = items
              .where((row) => !(row.canApproveShare && row.caseId == caseId))
              .toList();
          approvingKey = null;
        });
      } catch (_) {
        if (mounted) {
          setState(() => approvingKey = null);
        }
        rethrow;
      }
      return;
    }

    if (item.canApproveOfficeJoin) {
      final officeId = item.officeId;
      final requesterId = item.requesterId;
      final onApprove = widget.onApproveOfficeJoin;
      if (officeId == null || requesterId == null || onApprove == null) {
        return;
      }
      setState(() => approvingKey = 'office-$officeId-$requesterId');
      try {
        await onApprove(officeId, requesterId);
        if (!mounted) {
          return;
        }
        setState(() {
          items = items
              .where(
                (row) => !(row.canApproveOfficeJoin &&
                    row.officeId == officeId &&
                    row.requesterId == requesterId),
              )
              .toList();
          approvingKey = null;
        });
      } catch (_) {
        if (mounted) {
          setState(() => approvingKey = null);
        }
        rethrow;
      }
      return;
    }

    if (item.canApproveCaseClone) {
      final inviteId = item.inviteId;
      final onApprove = widget.onApproveCaseClone;
      if (inviteId == null || onApprove == null) {
        return;
      }
      setState(() => approvingKey = 'clone-$inviteId');
      try {
        await onApprove(inviteId);
        if (!mounted) {
          return;
        }
        setState(() {
          items = items
              .where(
                (row) =>
                    !(row.canApproveCaseClone && row.inviteId == inviteId),
              )
              .toList();
          approvingKey = null;
        });
      } catch (_) {
        if (mounted) {
          setState(() => approvingKey = null);
        }
        rethrow;
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Padding(
            padding: EdgeInsets.fromLTRB(20, 16, 20, 8),
            child: Text(
              'Notifications',
              style: TextStyle(
                color: casebookText,
                fontSize: 18,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          if (items.isEmpty)
            const Padding(
              padding: EdgeInsets.fromLTRB(20, 8, 20, 24),
              child: Text(
                'No notifications',
                style: TextStyle(color: casebookMuted),
              ),
            )
          else
            Flexible(
              child: ListView.separated(
                shrinkWrap: true,
                itemCount: items.length,
                separatorBuilder: (context, index) =>
                    const Divider(height: 1, color: casebookLine),
                itemBuilder: (context, index) {
                  final item = items[index];
                  final key = item.canApproveShare
                      ? 'case-${item.caseId}'
                      : item.canApproveOfficeJoin
                          ? 'office-${item.officeId}-${item.requesterId}'
                          : item.canApproveCaseClone
                              ? 'clone-${item.inviteId}'
                              : null;
                  final approving = key != null && approvingKey == key;
                  final canApprove = item.canApproveShare ||
                      item.canApproveOfficeJoin ||
                      item.canApproveCaseClone;
                  return ListTile(
                    title: Text(
                      item.title,
                      style: const TextStyle(
                        color: casebookText,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    subtitle: Text(
                      item.date,
                      style: const TextStyle(color: casebookMuted),
                    ),
                    trailing: canApprove
                        ? TextButton(
                            onPressed: approving ? null : () => _approve(item),
                            child: Text(approving ? '…' : 'Approve'),
                          )
                        : null,
                  );
                },
              ),
            ),
        ],
      ),
    );
  }
}

class PriorityColors {
  static Color background(String priority) {
    switch (priority) {
      case 'high':
        return const Color(0xFFFEE2E2);
      case 'low':
        return const Color(0xFFD1FAE5);
      default:
        return const Color(0xFFFEF3C7);
    }
  }

  static Color foreground(String priority) {
    switch (priority) {
      case 'high':
        return const Color(0xFFB91C1C);
      case 'low':
        return const Color(0xFF047857);
      default:
        return const Color(0xFFB45309);
    }
  }

  static String label(String priority) {
    switch (priority) {
      case 'high':
        return 'High';
      case 'low':
        return 'Low';
      default:
        return 'Medium';
    }
  }
}

class CaseStatus {
  static const values = [
    'pending',
    'ongoing',
    'stayed',
    'disposed',
    'dismissed',
    'withdrawn',
    'settled',
  ];

  static String normalize(String? status) {
    switch (status?.trim().toLowerCase()) {
      case 'active':
      case 'ongoing':
        return 'ongoing';
      case 'stayed':
      case 'disposed':
      case 'dismissed':
      case 'withdrawn':
      case 'settled':
      case 'pending':
        return status!.trim().toLowerCase();
      default:
        return 'pending';
    }
  }

  static String label(String? status) {
    switch (normalize(status)) {
      case 'ongoing':
        return 'Ongoing';
      case 'stayed':
        return 'Stayed';
      case 'disposed':
        return 'Disposed';
      case 'dismissed':
        return 'Dismissed';
      case 'withdrawn':
        return 'Withdrawn';
      case 'settled':
        return 'Settled';
      default:
        return 'Pending';
    }
  }

  static Color background(String? status) {
    switch (normalize(status)) {
      case 'ongoing':
        return const Color(0xFFDBEAFE);
      case 'stayed':
      case 'withdrawn':
        return const Color(0xFFF3F4F6);
      case 'disposed':
      case 'settled':
        return const Color(0xFFD1FAE5);
      case 'dismissed':
        return const Color(0xFFFEE2E2);
      default:
        return const Color(0xFFFEF3C7);
    }
  }

  static Color foreground(String? status) {
    switch (normalize(status)) {
      case 'ongoing':
        return const Color(0xFF1D4ED8);
      case 'stayed':
      case 'withdrawn':
        return const Color(0xFF4B5563);
      case 'disposed':
      case 'settled':
        return const Color(0xFF047857);
      case 'dismissed':
        return const Color(0xFFB91C1C);
      default:
        return const Color(0xFFB45309);
    }
  }
}

class PriorityLabel extends StatelessWidget {
  const PriorityLabel({super.key, required this.priority});

  final String priority;

  @override
  Widget build(BuildContext context) {
    return Text(
      PriorityColors.label(priority),
      style: TextStyle(
        color: PriorityColors.foreground(priority),
        backgroundColor: PriorityColors.background(priority),
        fontSize: 11,
        fontWeight: FontWeight.w800,
      ),
    );
  }
}

class CasebookSpinner extends StatelessWidget {
  const CasebookSpinner({super.key, this.size = 28});

  final double size;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: size,
      height: size,
      child: CircularProgressIndicator(
        strokeWidth: size >= 28 ? 3 : 2.2,
        color: casebookPurple,
        backgroundColor: const Color(0xFFEDE7FF),
      ),
    );
  }
}

class CasebookLoadingView extends StatelessWidget {
  const CasebookLoadingView({super.key, this.message = 'Loading'});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            padding: const EdgeInsets.all(22),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: casebookLine),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.06),
                  blurRadius: 24,
                  offset: const Offset(0, 8),
                ),
              ],
            ),
            child: const CasebookSpinner(size: 32),
          ),
          const SizedBox(height: 14),
          Text(
            message,
            style: const TextStyle(
              color: casebookMuted,
              fontSize: 13,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

class CasebookSubmitButton extends StatelessWidget {
  const CasebookSubmitButton({
    super.key,
    required this.label,
    required this.busy,
    required this.onPressed,
    this.expanded = true,
  });

  final String label;
  final bool busy;
  final VoidCallback? onPressed;
  final bool expanded;

  @override
  Widget build(BuildContext context) {
    final child = FilledButton(
      onPressed: busy ? null : onPressed,
      child: busy
          ? const SizedBox(
              width: 18,
              height: 18,
              child: CircularProgressIndicator(
                strokeWidth: 2.2,
                color: Colors.white,
              ),
            )
          : Text(label),
    );
    if (!expanded) {
      return child;
    }
    return SizedBox(width: double.infinity, child: child);
  }
}

class PurpleButton extends StatelessWidget {
  const PurpleButton({
    super.key,
    required this.icon,
    required this.label,
    required this.onPressed,
  });

  final IconData icon;
  final String label;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 20),
      child: FilledButton.icon(
        onPressed: onPressed,
        icon: Icon(icon, size: 16),
        label: Text(label),
      ),
    );
  }
}

class WhiteCard extends StatelessWidget {
  const WhiteCard({
    super.key,
    required this.child,
    this.margin = const EdgeInsets.only(bottom: 10),
    this.padding = const EdgeInsets.all(16),
    this.radius = 12,
  });

  final Widget child;
  final EdgeInsets margin;
  final EdgeInsets padding;
  final double radius;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: margin,
      padding: padding,
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(radius),
        border: Border.all(color: casebookLine),
      ),
      child: child,
    );
  }
}

class SectionLabel extends StatelessWidget {
  const SectionLabel({super.key, required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Text(
        text.toUpperCase(),
        style: const TextStyle(
          color: casebookPurple,
          fontSize: 14,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }
}

class CopyableId extends StatelessWidget {
  const CopyableId({super.key, required this.value, this.fontSize = 13});

  final String value;
  final double fontSize;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Flexible(
          child: Text(
            value,
            style: TextStyle(
              color: casebookMuted,
              fontSize: fontSize,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
        IconButton(
          onPressed: () async {
            await Clipboard.setData(ClipboardData(text: value));
            if (!context.mounted) {
              return;
            }
            ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(content: Text('Copied')),
            );
          },
          tooltip: 'Copy',
          visualDensity: VisualDensity.compact,
          padding: EdgeInsets.zero,
          constraints: const BoxConstraints(minWidth: 32, minHeight: 32),
          icon: const Icon(Icons.copy, size: 16, color: casebookMuted),
        ),
      ],
    );
  }
}
