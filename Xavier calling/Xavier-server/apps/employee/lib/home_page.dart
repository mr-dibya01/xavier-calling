import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'add_lead_page.dart';
import 'api.dart';
import 'format.dart';
import 'lead_page.dart';
import 'login_page.dart';
import 'nav.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

class HomePage extends StatefulWidget {
  const HomePage({super.key, this.initialData});

  final Map<String, dynamic>? initialData;

  @override
  State<HomePage> createState() => _HomePageState();
}

class _HomePageState extends State<HomePage> {
  Map<String, dynamic>? data;
  String? error;

  @override
  void initState() {
    super.initState();
    if (widget.initialData != null) {
      data = widget.initialData;
    } else {
      load();
    }
  }

  Future<void> load() async {
    try {
      final home = await Api.I.get('/home');
      if (!mounted) return;
      setState(() {
        data = home;
        error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => error = e.toString());
    }
  }

  Future<void> signOut() async {
    try {
      await Api.I.post('/logout');
    } catch (_) {}
    Api.I.token = null;
    await Api.I.save();
    if (!mounted) return;
    Navigator.pushAndRemoveUntil(context, MaterialPageRoute(builder: (_) => const LoginPage()), (_) => false);
  }

  Future<void> addLead() async {
    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute(builder: (_) => const AddLeadPage()),
    );
    if (saved == true) {
      await load();
      if (mounted) showAppToast(context, 'Student added.');
    }
  }

  void openLeads(String filter) {
    final nav = DeskNav.of(context);
    nav.setLeadsFilter(filter);
    nav.select(1);
  }

  int _intVal(String key) => data?[key] is num ? (data![key] as num).toInt() : 0;

  List<Map<String, dynamic>> _listVal(String key) {
    final raw = data?[key];
    if (raw is! List) return const [];
    return raw.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
  }

  List<Map<String, dynamic>> _buildCallDeck(
    List<Map<String, dynamic>> nextFollowUps,
    List<Map<String, dynamic>> fresh,
    List<Map<String, dynamic>> recentLeads,
  ) {
    final deck = <Map<String, dynamic>>[];
    final seenLeadIds = <String>{};

    for (final fu in nextFollowUps) {
      final leadId = (fu['leadId'] ?? '').toString().trim();
      if (leadId.isEmpty || !seenLeadIds.add(leadId)) continue;
      deck.add({
        'leadId': leadId,
        'name': (fu['name'] ?? '').toString().trim(),
        'phone': (fu['phone'] ?? '').toString().trim(),
        'city': (fu['city'] ?? '').toString().trim(),
        'course': (fu['course'] ?? '').toString().trim(),
        'reason': (fu['reason'] ?? '').toString().trim(),
        'dueAt': fu['dueAt'],
        'overdue': fu['overdue'] == true,
        'hot': fu['hot'] == true,
        'kind': 'callback',
      });
    }

    for (final lead in [...fresh, ...recentLeads]) {
      final leadId = (lead['id'] ?? '').toString().trim();
      if (leadId.isEmpty || !seenLeadIds.add(leadId)) continue;
      deck.add({
        'leadId': leadId,
        'name': (lead['name'] ?? '').toString().trim(),
        'phone': (lead['phone'] ?? '').toString().trim(),
        'city': (lead['city'] ?? '').toString().trim(),
        'course': (lead['course'] ?? '').toString().trim(),
        'reason': '',
        'dueAt': lead['createdAt'],
        'overdue': false,
        'hot': lead['hot'] == true,
        'kind': (lead['status'] ?? '').toString().toUpperCase() == 'NEW' ? 'fresh' : 'active',
      });
      if (deck.length >= 4) break;
    }

    return deck;
  }

  @override
  Widget build(BuildContext context) {
    if (error != null) {
      return ConnectionRetryCard(message: error!, onRetry: load);
    }
    if (data == null) return const Center(child: CircularProgressIndicator());

    final name = data!['name']?.toString() ?? '';
    final overdue = _intVal('overdue');
    final followUps = _intVal('followUps');
    final hot = _intVal('hot');
    final openCount = _intVal('openLeads');
    final history = _intVal('history');
    final aiCalls = _intVal('aiCalls');

    final fresh = _listVal('fresh');
    final nextFollowUps = _listVal('nextFollowUps');
    final recentLeads = _listVal('recentLeads');
    final freshIds = fresh.map((item) => item['id']).toSet();
    final recentExtra = recentLeads.where((item) => !freshIds.contains(item['id'])).take(3).toList();
    final callDeck = _buildCallDeck(nextFollowUps, fresh, recentLeads);

    final mobile = phoneUI(context);
    final nav = DeskNav.of(context);

    return SafeArea(
      top: !mobile,
      bottom: false,
      child: RefreshIndicator(
        color: emerald,
        onRefresh: load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(16, mobile ? 14 : 16, 16, 28),
          children: [
            if (mobile) ...[
              // Clean editorial greeting + 1-tap Walk-in CTA
              Row(
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Container(
                              width: 7,
                              height: 7,
                              decoration: const BoxDecoration(color: callGreen, shape: BoxShape.circle),
                            ),
                            const SizedBox(width: 6),
                            Flexible(
                              child: Text(
                                '${greeting().replaceAll(',', '').toUpperCase()} · BHUBANESWAR',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  color: bronze,
                                  fontSize: 10,
                                  letterSpacing: 0.9,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 2),
                        Text(
                          name.isEmpty ? 'Counsellor' : name,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: GoogleFonts.fraunces(
                            fontSize: 23,
                            fontWeight: FontWeight.w700,
                            color: midnight,
                            height: 1.15,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 10),
                  Material(
                    color: emeraldSoft,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(999),
                      side: const BorderSide(color: Color(0xFFC3E4D5)),
                    ),
                    clipBehavior: Clip.antiAlias,
                    child: InkWell(
                      onTap: addLead,
                      child: const Padding(
                        padding: EdgeInsets.symmetric(horizontal: 13, vertical: 8),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.person_add_alt_1_rounded, size: 15, color: emerald),
                            SizedBox(width: 5),
                            Text(
                              'Walk-in',
                              style: TextStyle(color: emerald, fontSize: 12, fontWeight: FontWeight.w800),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ],
              ),

              const SizedBox(height: 14),

              // Action-First Calling Spotlight Card (Up Next Queue)
              _CallingSpotlightDeck(
                deck: callDeck,
                openCount: openCount,
                hotCount: hot,
                callCount: aiCalls,
                onAddWalkIn: addLead,
                onOpenLead: (leadId) async {
                  await Navigator.push(
                    context,
                    MaterialPageRoute(builder: (_) => LeadPage(id: leadId)),
                  );
                  load();
                },
              ),

              const SizedBox(height: 12),

              // Slim Horizontal Pulse Bar (1-tap Queue Switchers + Live Call Log)
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Row(
                  children: [
                    _PulsePill(
                      icon: Icons.local_fire_department_rounded,
                      label: '$hot Hot',
                      tint: const Color(0xFFEA580C),
                      highlight: hot > 0,
                      onTap: () => openLeads('hot'),
                    ),
                    const SizedBox(width: 8),
                    _PulsePill(
                      icon: Icons.people_alt_rounded,
                      label: '$openCount Open',
                      tint: blue,
                      onTap: () => openLeads('open'),
                    ),
                    const SizedBox(width: 8),
                    _PulsePill(
                      icon: Icons.event_available_rounded,
                      label: '$followUps Callbacks',
                      tint: overdue > 0 ? danger : emerald,
                      highlight: overdue > 0,
                      onTap: () => nav.select(3),
                    ),
                    const SizedBox(width: 8),
                    _PulsePill(
                      icon: Icons.phone_in_talk_rounded,
                      label: '$aiCalls Calls',
                      tint: emerald,
                      onTap: () => openRecentCallsSheet(context),
                    ),
                    const SizedBox(width: 8),
                    _PulsePill(
                      icon: Icons.archive_outlined,
                      label: '$history History',
                      tint: bronze,
                      onTap: () => nav.select(2),
                    ),
                  ],
                ),
              ),

              if (nextFollowUps.isNotEmpty) ...[
                const SizedBox(height: 20),
                AppSectionHeader(
                  title: 'Due callbacks',
                  count: followUps,
                  actionLabel: 'All',
                  onAction: () => nav.select(3),
                ),
                const SizedBox(height: 10),
                ...nextFollowUps.map(
                  (item) => _FollowUpHomeRow(
                    item: item,
                    onTap: () async {
                      await Navigator.push(
                        context,
                        MaterialPageRoute(builder: (_) => LeadPage(id: item['leadId'].toString())),
                      );
                      load();
                    },
                  ),
                ),
              ],
            ] else ...[
              Row(
                children: [
                  GestureDetector(
                    onTap: signOut,
                    child: InitialAvatar(name: name, size: 46),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          greeting(),
                          style: const TextStyle(color: muted, fontWeight: FontWeight.w600),
                        ),
                        Text(name, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, height: 1.1)),
                      ],
                    ),
                  ),
                  _Bell(overdue: overdue, onTap: () => nav.select(3)),
                ],
              ),
              if (overdue > 0) ...[
                const SizedBox(height: 16),
                Material(
                  color: const Color(0xFFFFF1F2),
                  borderRadius: BorderRadius.circular(16),
                  child: InkWell(
                    onTap: () => nav.select(3),
                    borderRadius: BorderRadius.circular(16),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      child: Row(
                        children: [
                          const Icon(Icons.error_outline, color: danger),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '$overdue follow-up${overdue == 1 ? '' : 's'} overdue',
                                  style: const TextStyle(color: danger, fontWeight: FontWeight.w800),
                                ),
                                const Text('Please complete them today.', style: TextStyle(color: danger)),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ],
              const SizedBox(height: 16),
              GridView.count(
                crossAxisCount: 2,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                mainAxisSpacing: 12,
                crossAxisSpacing: 12,
                childAspectRatio: 1.45,
                children: [
                  _Stat(
                    icon: Icons.local_fire_department_rounded,
                    color: const Color(0xFFEA580C),
                    value: '$hot',
                    label: 'Hot Leads',
                    onTap: () => openLeads('hot'),
                  ),
                  _Stat(
                    icon: Icons.people_alt_rounded,
                    color: blue,
                    value: '$openCount',
                    label: 'Open Leads',
                    onTap: () => openLeads('open'),
                  ),
                  _Stat(
                    icon: Icons.event_note_rounded,
                    color: danger,
                    value: '$followUps',
                    label: 'Follow-ups',
                    onTap: () => nav.select(3),
                  ),
                  _Stat(
                    icon: Icons.history_rounded,
                    color: const Color(0xFF7C3AED),
                    value: '$history',
                    label: 'History',
                    onTap: () => nav.select(2),
                  ),
                ],
              ),
            ],

            const SizedBox(height: 18),
            AppSectionHeader(
              title: mobile ? 'Waiting students' : 'Latest New Students',
              count: fresh.length,
              actionLabel: 'View all',
              onAction: () => openLeads('open'),
            ),
            const SizedBox(height: 10),
            if (fresh.isEmpty)
              const EmptyNote(
                icon: Icons.person_add_alt_1_rounded,
                title: 'No new students waiting',
                body: 'New calls, WhatsApp leads & walk-ins will land here.',
              )
            else
              ...fresh.map(
                (lead) => LeadRow(
                  lead: lead,
                  compact: true,
                  onTap: () async {
                    await Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => LeadPage(id: lead['id'] as String)),
                    );
                    load();
                  },
                ),
              ),

            if (mobile && fresh.length <= 2 && recentExtra.isNotEmpty) ...[
              const SizedBox(height: 16),
              AppSectionHeader(
                title: 'Recent conversations',
                count: openCount,
                actionLabel: 'All leads',
                onAction: () => openLeads('open'),
              ),
              const SizedBox(height: 10),
              ...recentExtra.map(
                (lead) => LeadRow(
                  lead: lead,
                  compact: true,
                  onTap: () async {
                    await Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => LeadPage(id: lead['id'] as String)),
                    );
                    load();
                  },
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _CallingSpotlightDeck extends StatefulWidget {
  const _CallingSpotlightDeck({
    required this.deck,
    required this.openCount,
    required this.hotCount,
    required this.callCount,
    required this.onAddWalkIn,
    required this.onOpenLead,
  });

  final List<Map<String, dynamic>> deck;
  final int openCount;
  final int hotCount;
  final int callCount;
  final VoidCallback onAddWalkIn;
  final ValueChanged<String> onOpenLead;

  @override
  State<_CallingSpotlightDeck> createState() => _CallingSpotlightDeckState();
}

class _CallingSpotlightDeckState extends State<_CallingSpotlightDeck> {
  int _pos = 0;
  bool _callingPhone = false;
  bool _callingAi = false;

  void _step(int delta) {
    if (widget.deck.length <= 1) return;
    setState(() {
      _pos = (_pos + delta) % widget.deck.length;
      if (_pos < 0) _pos += widget.deck.length;
    });
  }

  @override
  Widget build(BuildContext context) {
    if (widget.deck.isEmpty) {
      return Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(24),
          gradient: const LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [midnight, Color(0xFF0A4738)],
          ),
          boxShadow: const [
            BoxShadow(color: Color(0x260E1B2E), blurRadius: 24, offset: Offset(0, 10)),
          ],
        ),
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(
                color: const Color(0x2910B981),
                borderRadius: BorderRadius.circular(999),
                border: Border.all(color: const Color(0x666EE7B7)),
              ),
              child: const Text(
                'ALL CAUGHT UP',
                style: TextStyle(color: Color(0xFFA7F3D0), fontSize: 10, fontWeight: FontWeight.w800, letterSpacing: 1),
              ),
            ),
            const SizedBox(height: 12),
            Text(
              'Queue is clear',
              style: GoogleFonts.fraunces(color: Colors.white, fontSize: 24, fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 4),
            Text(
              '${widget.openCount} active files · ${widget.callCount} calls logged so far.',
              style: const TextStyle(color: Color(0xFFD0DCE8), fontSize: 13),
            ),
            const SizedBox(height: 16),
            FilledButton.icon(
              onPressed: widget.onAddWalkIn,
              style: FilledButton.styleFrom(
                backgroundColor: honey,
                foregroundColor: midnight,
                minimumSize: const Size(0, 44),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
              ),
              icon: const Icon(Icons.person_add_alt_1_rounded, size: 18),
              label: const Text('Add Walk-in Student', style: TextStyle(fontWeight: FontWeight.w800)),
            ),
          ],
        ),
      );
    }

    final safeIndex = _pos.clamp(0, widget.deck.length - 1);
    final item = widget.deck[safeIndex];
    final leadId = item['leadId'].toString();
    final name = (item['name'] ?? '').toString().trim();
    final rawPhone = (item['phone'] ?? '').toString().trim();
    final phone = prettyPhone(rawPhone);
    final course = courseShort(item['course']?.toString());
    final city = englishCity(item['city']?.toString());
    final reason = (item['reason'] ?? '').toString().trim();
    final overdue = item['overdue'] == true;
    final hot = item['hot'] == true;
    final kind = item['kind']?.toString() ?? 'callback';
    final word = whenWord(item['dueAt']?.toString());

    final badgeText = kind == 'callback'
        ? (overdue ? 'OVERDUE CALLBACK' : (word.isEmpty ? 'CALLBACK' : 'CALLBACK · ${word.toUpperCase()}'))
        : (hot ? 'HOT PRIORITY' : 'NEW INQUIRY');

    return GestureDetector(
      onHorizontalDragEnd: (details) {
        final v = details.primaryVelocity ?? 0;
        if (v < -250) _step(1);
        if (v > 250) _step(-1);
      },
      child: Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(24),
          gradient: const LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [Color(0xFF0C1B30), Color(0xFF102A42), Color(0xFF0A4A3A)],
            stops: [0, 0.55, 1],
          ),
          boxShadow: const [
            BoxShadow(color: Color(0x2B0C1B30), blurRadius: 24, offset: Offset(0, 12)),
          ],
        ),
        clipBehavior: Clip.antiAlias,
        child: Stack(
          children: [
            Positioned(
              right: -32,
              top: -36,
              child: Container(
                width: 140,
                height: 140,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: honey.withValues(alpha: 0.08),
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 16, 18, 16),
              child: AnimatedSwitcher(
                duration: const Duration(milliseconds: 220),
                child: Column(
                  key: ValueKey(leadId),
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Flexible(
                          child: FittedBox(
                            fit: BoxFit.scaleDown,
                            alignment: Alignment.centerLeft,
                            child: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                              decoration: BoxDecoration(
                                color: overdue
                                    ? const Color(0x3DF43F5E)
                                    : hot
                                        ? const Color(0x3BF97316)
                                        : honey.withValues(alpha: 0.18),
                                borderRadius: BorderRadius.circular(999),
                                border: Border.all(
                                  color: overdue
                                      ? const Color(0x88FDA4AF)
                                      : hot
                                          ? const Color(0x88FDBA74)
                                          : honey.withValues(alpha: 0.45),
                                ),
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(
                                    overdue ? Icons.bolt_rounded : (hot ? Icons.local_fire_department_rounded : Icons.phone_callback_rounded),
                                    size: 12,
                                    color: overdue ? const Color(0xFFFFE4E6) : honey,
                                  ),
                                  const SizedBox(width: 4),
                                  Text(
                                    badgeText,
                                    style: TextStyle(
                                      color: overdue ? const Color(0xFFFFE4E6) : honey,
                                      fontSize: 9.5,
                                      fontWeight: FontWeight.w800,
                                      letterSpacing: 0.9,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                        if (widget.deck.length > 1) ...[
                          const SizedBox(width: 8),
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              _DeckArrow(icon: Icons.chevron_left_rounded, onTap: () => _step(-1)),
                              Padding(
                                padding: const EdgeInsets.symmetric(horizontal: 6),
                                child: Text(
                                  '${safeIndex + 1}/${widget.deck.length}',
                                  style: const TextStyle(
                                    color: Color(0xFFD0DCE8),
                                    fontSize: 11,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                              ),
                              _DeckArrow(icon: Icons.chevron_right_rounded, onTap: () => _step(1)),
                            ],
                          ),
                        ],
                      ],
                    ),
                    const SizedBox(height: 12),
                    InkWell(
                      borderRadius: BorderRadius.circular(14),
                      onTap: () => widget.onOpenLead(leadId),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  name.isEmpty ? (phone.isEmpty ? 'Student' : phone) : name,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: GoogleFonts.fraunces(
                                    color: Colors.white,
                                    fontSize: 23,
                                    fontWeight: FontWeight.w700,
                                    height: 1.12,
                                  ),
                                ),
                              ),
                              const Icon(Icons.chevron_right_rounded, color: Color(0xFFCBD8E6), size: 20),
                            ],
                          ),
                          const SizedBox(height: 4),
                          Text(
                            [if (course.isNotEmpty) course, if (city.isNotEmpty) city, if (phone.isNotEmpty) phone].join(' · '),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(color: Color(0xFFCBD8E6), fontSize: 12.5, fontWeight: FontWeight.w600),
                          ),
                          if (reason.isNotEmpty) ...[
                            const SizedBox(height: 10),
                            Container(
                              width: double.infinity,
                              padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 8),
                              decoration: BoxDecoration(
                                color: Colors.white.withValues(alpha: 0.1),
                                borderRadius: BorderRadius.circular(12),
                                border: Border.all(color: Colors.white.withValues(alpha: 0.12)),
                              ),
                              child: Row(
                                children: [
                                  const Icon(Icons.notes_rounded, size: 14, color: honey),
                                  const SizedBox(width: 7),
                                  Expanded(
                                    child: Text(
                                      reason,
                                      maxLines: 2,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(color: Color(0xFFF1F5F9), fontSize: 12, height: 1.3),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                    const SizedBox(height: 14),
                    Row(
                      children: [
                        Expanded(
                          child: FilledButton.icon(
                            onPressed: _callingPhone
                                ? null
                                : () async {
                                    setState(() => _callingPhone = true);
                                    try {
                                      await callViaSimWithFeedback(
                                        context,
                                        phone: rawPhone,
                                        displayName: name,
                                        leadId: leadId,
                                      );
                                    } finally {
                                      if (mounted) setState(() => _callingPhone = false);
                                    }
                                  },
                            style: FilledButton.styleFrom(
                              backgroundColor: honey,
                              foregroundColor: midnight,
                              disabledBackgroundColor: honey.withValues(alpha: 0.65),
                              minimumSize: const Size(0, 44),
                              padding: const EdgeInsets.symmetric(horizontal: 10),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(13)),
                            ),
                            icon: _callingPhone
                                ? const SizedBox(
                                    width: 15,
                                    height: 15,
                                    child: CircularProgressIndicator(strokeWidth: 2, color: midnight),
                                  )
                                : const Icon(Icons.call_rounded, size: 17),
                            label: Text(
                              _callingPhone ? 'Calling…' : 'Phone Call',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: _callingAi
                                ? null
                                : () => callWithAiWithFeedback(
                                      context,
                                      leadId: leadId,
                                      displayName: name,
                                      onLoadingChanged: (v) {
                                        if (mounted) setState(() => _callingAi = v);
                                      },
                                    ),
                            style: OutlinedButton.styleFrom(
                              foregroundColor: Colors.white,
                              side: BorderSide(color: honey.withValues(alpha: 0.45)),
                              backgroundColor: Colors.white.withValues(alpha: 0.08),
                              minimumSize: const Size(0, 44),
                              padding: const EdgeInsets.symmetric(horizontal: 10),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(13)),
                            ),
                            icon: _callingAi
                                ? const SizedBox(
                                    width: 14,
                                    height: 14,
                                    child: CircularProgressIndicator(strokeWidth: 2, color: honey),
                                  )
                                : const Icon(Icons.auto_awesome_rounded, size: 16, color: honey),
                            label: Text(
                              _callingAi ? 'Starting…' : 'Call with AI',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _DeckArrow extends StatelessWidget {
  const _DeckArrow({required this.icon, required this.onTap});
  final IconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      customBorder: const CircleBorder(),
      child: Container(
        width: 24,
        height: 24,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.14),
          shape: BoxShape.circle,
        ),
        child: Icon(icon, size: 16, color: Colors.white),
      ),
    );
  }
}

class _PulsePill extends StatelessWidget {
  const _PulsePill({
    required this.icon,
    required this.label,
    required this.tint,
    required this.onTap,
    this.highlight = false,
  });

  final IconData icon;
  final String label;
  final Color tint;
  final VoidCallback onTap;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: highlight ? tint.withValues(alpha: 0.1) : Colors.white,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(999),
        side: BorderSide(color: highlight ? tint.withValues(alpha: 0.35) : hairline),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 15, color: tint),
              const SizedBox(width: 6),
              Text(
                label,
                style: TextStyle(
                  color: highlight ? tint : midnight,
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _FollowUpHomeRow extends StatelessWidget {
  const _FollowUpHomeRow({required this.item, required this.onTap});

  final Map<String, dynamic> item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final leadId = (item['leadId'] ?? '').toString().trim();
    final name = (item['name'] ?? '').toString().trim();
    final reason = (item['reason'] ?? '').toString().trim();
    final dueAt = item['dueAt']?.toString();
    final when = whenWord(dueAt);
    final isOverdue = item['overdue'] == true || when == 'Overdue';
    final display = name.isEmpty ? prettyPhone(item['phone']?.toString()) : name;

    return Padding(
      padding: const EdgeInsets.only(bottom: 9),
      child: Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(18),
          boxShadow: const [
            BoxShadow(color: Color(0x090E1B2E), blurRadius: 14, offset: Offset(0, 4)),
          ],
        ),
        child: Material(
          color: Colors.white,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(18),
            side: BorderSide(color: isOverdue ? const Color(0xFFFECDD3) : hairline),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(13, 12, 11, 12),
              child: Row(
                children: [
                  InitialAvatar(name: name, size: 40, hot: item['hot'] == true),
                  const SizedBox(width: 11),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Flexible(
                              child: Text(
                                display,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, color: midnight),
                              ),
                            ),
                            if (when.isNotEmpty) ...[
                              const SizedBox(width: 6),
                              StatusBadge(text: when.toUpperCase()),
                            ],
                          ],
                        ),
                        if (reason.isNotEmpty) ...[
                          const SizedBox(height: 3),
                          Text(
                            reason,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(color: muted, fontSize: 12),
                          ),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                  if (leadId.isNotEmpty)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        QuickAiButton(leadId: leadId, displayName: display, compact: true),
                        const SizedBox(width: 6),
                        QuickCallButton(
                          leadId: leadId,
                          phone: item['phone']?.toString() ?? '',
                          displayName: display,
                          compact: true,
                        ),
                      ],
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Bell extends StatelessWidget {
  const _Bell({required this.overdue, required this.onTap});
  final int overdue;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return IconButton(
      onPressed: onTap,
      icon: Stack(
        clipBehavior: Clip.none,
        children: [
          const Icon(Icons.notifications_none_rounded, size: 26, color: midnight),
          if (overdue > 0)
            Positioned(
              right: -2,
              top: -2,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 1),
                decoration: BoxDecoration(
                  color: danger,
                  borderRadius: BorderRadius.circular(999),
                  border: Border.all(color: Colors.white, width: 1.5),
                ),
                constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
                child: Text(
                  overdue > 9 ? '9+' : '$overdue',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Colors.white, fontSize: 9, fontWeight: FontWeight.w800),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({
    required this.icon,
    required this.color,
    required this.value,
    required this.label,
    required this.onTap,
  });
  final IconData icon;
  final Color color;
  final String value;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(18),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 34,
                height: 34,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: color.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(icon, color: color, size: 20),
              ),
              const Spacer(),
              Text(value, style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w800, height: 1)),
              const SizedBox(height: 2),
              Text(
                label,
                style: const TextStyle(color: muted, fontWeight: FontWeight.w600),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
