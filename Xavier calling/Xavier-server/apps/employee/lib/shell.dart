import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'followups_page.dart';
import 'format.dart';
import 'home_page.dart';
import 'lead_page.dart';
import 'leads_page.dart';
import 'nav.dart';
import 'notify.dart';
import 'profile_page.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

class Shell extends StatefulWidget {
  const Shell({super.key, this.initialHome});

  final Map<String, dynamic>? initialHome;

  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  int index = 0;
  String leadsFilter = 'open';
  Map<String, dynamic>? homeSummary;
  bool dismissedPrompt = false;
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    homeSummary = widget.initialHome;
    if (widget.initialHome == null) {
      _refreshSummary(seedAlerts: true);
      _pollTimer = Timer.periodic(const Duration(seconds: 60), (_) => _refreshSummary(seedAlerts: false));
      WidgetsBinding.instance.addPostFrameCallback((_) async {
        await NotificationService.I.requestPermission();
      });
    }
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    super.dispose();
  }

  Future<void> _refreshSummary({bool seedAlerts = false}) async {
    try {
      final home = await Api.I.get('/home');
      if (!mounted) return;
      setState(() => homeSummary = home);
      await NotificationService.I.checkAlertsFromHome(home, seedOnly: seedAlerts);
    } catch (_) {}
  }

  Future<void> _enableNotifications() async {
    final ok = await NotificationService.I.requestPermission(interactive: true);
    if (!mounted) return;
    if (ok) {
      setState(() => dismissedPrompt = true);
      await NotificationService.I.sendTestAlert();
      if (mounted) showAppToast(context, 'Mobile alerts enabled.');
    } else {
      showAppToast(context, 'Allow notifications from browser or phone settings.', error: true);
    }
  }

  int _intVal(String key) => homeSummary?[key] is num ? (homeSummary![key] as num).toInt() : 0;

  List<Map<String, dynamic>> _listVal(String key) {
    final raw = homeSummary?[key];
    if (raw is! List) return const [];
    return raw.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
  }

  void _openNotificationsSheet() {
    final nextFollowUps = _listVal('nextFollowUps');
    final fresh = _listVal('fresh');
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      builder: (sheetCtx) {
        return SafeArea(
          top: false,
          child: ConstrainedBox(
            constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.78),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const SizedBox(height: 10),
                Container(
                  width: 38,
                  height: 4,
                  decoration: BoxDecoration(color: const Color(0xFFD5DCE6), borderRadius: BorderRadius.circular(4)),
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(20, 14, 14, 10),
                  child: Row(
                    children: [
                      Flexible(
                        child: Text(
                          'Notifications',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: GoogleFonts.fraunces(fontSize: 21, fontWeight: FontWeight.w700, color: midnight),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: emeraldSoft,
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Text(
                          '${nextFollowUps.length + fresh.length}',
                          style: const TextStyle(color: emerald, fontSize: 11, fontWeight: FontWeight.w800),
                        ),
                      ),
                      const Spacer(),
                      IconButton(
                        onPressed: () => Navigator.pop(sheetCtx),
                        icon: const Icon(Icons.close_rounded, color: muted),
                      ),
                    ],
                  ),
                ),
                ValueListenableBuilder<bool>(
                  valueListenable: NotificationService.I.permissionGranted,
                  builder: (_, granted, _) => Container(
                    margin: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: granted ? emeraldSoft : const Color(0xFFFFF7ED),
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(
                        color: granted ? const Color(0xFFCBE2D9) : const Color(0xFFFED7AA),
                      ),
                    ),
                    child: Row(
                      children: [
                        Icon(
                          granted ? Icons.notifications_active_rounded : Icons.notifications_off_outlined,
                          size: 20,
                          color: granted ? emerald : const Color(0xFFC2410C),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                granted ? 'Lock-Screen Alerts Active' : 'Enable Mobile Alerts',
                                style: TextStyle(
                                  color: granted ? emerald : const Color(0xFF9A3412),
                                  fontWeight: FontWeight.w800,
                                  fontSize: 12.5,
                                ),
                              ),
                              Text(
                                granted
                                    ? 'New leads & overdue callbacks pop up automatically.'
                                    : 'Tap Enable to receive alerts even when screen locks.',
                                style: const TextStyle(color: slateText, fontSize: 11.5),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 8),
                        FilledButton(
                          onPressed: () async {
                            if (granted) {
                              await NotificationService.I.sendTestAlert();
                            } else {
                              await _enableNotifications();
                            }
                          },
                          style: FilledButton.styleFrom(
                            backgroundColor: granted ? emerald : midnight,
                            minimumSize: Size.zero,
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                          ),
                          child: Text(
                            granted ? 'Test' : 'Enable',
                            style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                Flexible(
                  child: (nextFollowUps.isEmpty && fresh.isEmpty)
                      ? const Padding(
                          padding: EdgeInsets.fromLTRB(24, 16, 24, 32),
                          child: EmptyNote(
                            icon: Icons.notifications_none_rounded,
                            title: 'All caught up',
                            body: 'New student leads and overdue callbacks will show up here.',
                          ),
                        )
                      : ListView(
                          shrinkWrap: true,
                          padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
                          children: [
                            for (final fu in nextFollowUps)
                              _SheetAlertTile(
                                icon: fu['overdue'] == true ? Icons.warning_amber_rounded : Icons.event_note_rounded,
                                tint: fu['overdue'] == true ? danger : emerald,
                                title: (fu['name'] ?? '').toString().trim().isEmpty
                                    ? prettyPhone(fu['phone']?.toString())
                                    : fu['name'].toString(),
                                subtitle: (fu['reason'] ?? '').toString(),
                                tag: fu['overdue'] == true ? 'OVERDUE' : 'CALLBACK',
                                onTap: () {
                                  Navigator.pop(sheetCtx);
                                  Navigator.push(
                                    context,
                                    MaterialPageRoute(builder: (_) => LeadPage(id: fu['leadId'].toString())),
                                  );
                                },
                              ),
                            for (final lead in fresh)
                              _SheetAlertTile(
                                icon: Icons.person_add_alt_1_rounded,
                                tint: blue,
                                title: (lead['name'] ?? '').toString().trim().isEmpty
                                    ? prettyPhone(lead['phone']?.toString())
                                    : 'New student: ${lead['name']}',
                                subtitle: courseShort(lead['course']?.toString()),
                                tag: 'NEW',
                                onTap: () {
                                  Navigator.pop(sheetCtx);
                                  Navigator.push(
                                    context,
                                    MaterialPageRoute(builder: (_) => LeadPage(id: lead['id'].toString())),
                                  );
                                },
                              ),
                          ],
                        ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  Future<void> _openProfilePage() async {
    await Navigator.push<void>(
      context,
      MaterialPageRoute(
        builder: (_) => ProfilePage(
          initialSummary: homeSummary,
          skipInitialFetch: widget.initialHome != null,
        ),
      ),
    );
    if (widget.initialHome == null && mounted) {
      _refreshSummary(seedAlerts: false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final pages = [
      HomePage(initialData: widget.initialHome),
      const LeadsPage(history: false),
      const LeadsPage(history: true),
      const FollowUpsPage(),
    ];
    final cachedName = (Api.I.userName ?? '').trim();
    final rawName = (homeSummary?['name'] ?? '').toString().trim();
    final name = rawName.isEmpty ? cachedName : rawName;
    final alertCount = _intVal('overdue') + _listVal('fresh').length;

    return ColoredBox(
      color: const Color(0xFFE7EEF8),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 480),
          child: SizedBox(
            height: MediaQuery.sizeOf(context).height,
            child: DeskNav(
              index: index,
              leadsFilter: leadsFilter,
              select: (value) => setState(() => index = value),
              setLeadsFilter: (value) => setState(() => leadsFilter = value),
              child: Scaffold(
                backgroundColor: linen,
                body: Column(
                  children: [
                    _FixedTopNavbar(
                      name: name,
                      alertCount: alertCount,
                      onLogoTap: () => setState(() => index = 0),
                      onBellTap: _openNotificationsSheet,
                      onProfileTap: _openProfilePage,
                    ),
                    ValueListenableBuilder<bool>(
                      valueListenable: NotificationService.I.permissionGranted,
                      builder: (_, granted, _) {
                        if (granted || dismissedPrompt || widget.initialHome != null) {
                          return const SizedBox.shrink();
                        }
                        return Container(
                          width: double.infinity,
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
                          decoration: const BoxDecoration(
                            color: emeraldSoft,
                            border: Border(bottom: BorderSide(color: Color(0xFFCBE2D9))),
                          ),
                          child: Row(
                            children: [
                              const Icon(Icons.notifications_active_outlined, size: 16, color: emerald),
                              const SizedBox(width: 8),
                              const Expanded(
                                child: Text(
                                  'Enable notifications for new leads & callback alerts',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(color: emerald, fontSize: 11.5, fontWeight: FontWeight.w700),
                                ),
                              ),
                              const SizedBox(width: 6),
                              TextButton(
                                onPressed: _enableNotifications,
                                style: TextButton.styleFrom(
                                  backgroundColor: emerald,
                                  foregroundColor: Colors.white,
                                  minimumSize: Size.zero,
                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
                                ),
                                child: const Text('Allow', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
                              ),
                              const SizedBox(width: 2),
                              InkWell(
                                onTap: () => setState(() => dismissedPrompt = true),
                                child: const Padding(
                                  padding: EdgeInsets.all(4),
                                  child: Icon(Icons.close_rounded, size: 15, color: emerald),
                                ),
                              ),
                            ],
                          ),
                        );
                      },
                    ),
                    Expanded(child: pages[index]),
                  ],
                ),
                bottomNavigationBar: DeskBar(index: index, onSelect: (value) => setState(() => index = value)),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _FixedTopNavbar extends StatelessWidget {
  const _FixedTopNavbar({
    required this.name,
    required this.alertCount,
    required this.onLogoTap,
    required this.onBellTap,
    required this.onProfileTap,
  });

  final String name;
  final int alertCount;
  final VoidCallback onLogoTap;
  final VoidCallback onBellTap;
  final VoidCallback onProfileTap;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        border: Border(bottom: BorderSide(color: hairline)),
      ),
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 14, 10),
          child: Row(
            children: [
              Expanded(
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: InkWell(
                    borderRadius: BorderRadius.circular(10),
                    onTap: onLogoTap,
                    child: Image.asset(
                      'assets/xchm_logo.png',
                      height: 36,
                      fit: BoxFit.contain,
                      filterQuality: FilterQuality.high,
                      semanticLabel: 'Xavier College of Hotel Management',
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Tooltip(
                message: 'Notifications',
                child: InkWell(
                  onTap: onBellTap,
                  customBorder: const CircleBorder(),
                  child: Container(
                    width: 40,
                    height: 40,
                    alignment: Alignment.center,
                    decoration: const BoxDecoration(
                      color: linen,
                      shape: BoxShape.circle,
                    ),
                    child: Stack(
                      clipBehavior: Clip.none,
                      children: [
                        const Icon(Icons.notifications_none_rounded, size: 22, color: midnight),
                        if (alertCount > 0)
                          Positioned(
                            right: -4,
                            top: -4,
                            child: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 1),
                              decoration: BoxDecoration(
                                color: danger,
                                borderRadius: BorderRadius.circular(999),
                                border: Border.all(color: Colors.white, width: 1.5),
                              ),
                              constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
                              child: Text(
                                alertCount > 9 ? '9+' : '$alertCount',
                                textAlign: TextAlign.center,
                                style: const TextStyle(color: Colors.white, fontSize: 9, fontWeight: FontWeight.w800),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Tooltip(
                message: 'Profile',
                child: InkWell(
                  onTap: onProfileTap,
                  customBorder: const CircleBorder(),
                  child: Stack(
                    clipBehavior: Clip.none,
                    children: [
                      Container(
                        padding: const EdgeInsets.all(1.8),
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          border: Border.all(color: gold.withValues(alpha: 0.65), width: 1.4),
                        ),
                        child: ValueListenableBuilder<String?>(
                          valueListenable: Api.I.avatarNotifier,
                          builder: (_, liveAvatar, _) => ValueListenableBuilder<String?>(
                            valueListenable: Api.I.nameNotifier,
                            builder: (_, liveName, _) {
                              final effectiveName = (liveName?.trim().isNotEmpty ?? false)
                                  ? liveName!.trim()
                                  : (name.isEmpty ? 'Xavier Staff' : name);
                              return InitialAvatar(
                                name: effectiveName,
                                size: 34,
                                avatarUrl: liveAvatar,
                              );
                            },
                          ),
                        ),
                      ),
                      Positioned(
                        right: 0,
                        bottom: 0,
                        child: Container(
                          width: 10,
                          height: 10,
                          decoration: BoxDecoration(
                            color: callGreen,
                            shape: BoxShape.circle,
                            border: Border.all(color: Colors.white, width: 1.6),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _SheetAlertTile extends StatelessWidget {
  const _SheetAlertTile({
    required this.icon,
    required this.tint,
    required this.title,
    required this.subtitle,
    required this.tag,
    required this.onTap,
  });

  final IconData icon;
  final Color tint;
  final String title;
  final String subtitle;
  final String tag;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Material(
        color: const Color(0xFFF8FAFC),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: hairline),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Row(
              children: [
                Container(
                  width: 38,
                  height: 38,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: tint.withValues(alpha: 0.12),
                    shape: BoxShape.circle,
                  ),
                  child: Icon(icon, size: 18, color: tint),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        title,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(color: midnight, fontWeight: FontWeight.w700, fontSize: 13.5),
                      ),
                      if (subtitle.isNotEmpty)
                        Text(
                          subtitle,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: muted, fontSize: 12),
                        ),
                    ],
                  ),
                ),
                const SizedBox(width: 6),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                  decoration: BoxDecoration(color: tint.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(999)),
                  child: Text(tag, style: TextStyle(color: tint, fontSize: 9.5, fontWeight: FontWeight.w800)),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class DeskBar extends StatelessWidget {
  const DeskBar({super.key, required this.index, required this.onSelect});
  final int index;
  final ValueChanged<int> onSelect;

  @override
  Widget build(BuildContext context) {
    const items = [
      (Icons.home_outlined, Icons.home_rounded, 'Home'),
      (Icons.people_outline_rounded, Icons.people_rounded, 'Leads'),
      (Icons.history_rounded, Icons.history_rounded, 'History'),
      (Icons.event_note_outlined, Icons.event_note_rounded, 'Follow-up'),
    ];
    return DecoratedBox(
      decoration: const BoxDecoration(
        color: Colors.white,
        border: Border(top: BorderSide(color: hairline)),
        boxShadow: [
          BoxShadow(color: Color(0x0D0E1B2E), blurRadius: 16, offset: Offset(0, -4)),
        ],
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 62,
          child: Row(
            children: [
              for (var i = 0; i < items.length; i++)
                Expanded(
                  child: InkWell(
                    onTap: () => onSelect(i),
                    child: Center(
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            AnimatedContainer(
                              duration: const Duration(milliseconds: 220),
                              curve: Curves.easeOutCubic,
                              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 5),
                              decoration: BoxDecoration(
                                color: index == i ? midnight : Colors.transparent,
                                borderRadius: BorderRadius.circular(999),
                              ),
                              child: Icon(
                                index == i ? items[i].$2 : items[i].$1,
                                size: 20,
                                color: index == i ? honey : muted,
                              ),
                            ),
                            const SizedBox(height: 3),
                            Text(
                              items[i].$3,
                              maxLines: 1,
                              style: TextStyle(
                                fontSize: 10.5,
                                fontWeight: index == i ? FontWeight.w800 : FontWeight.w600,
                                color: index == i ? midnight : muted,
                                letterSpacing: 0.1,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
