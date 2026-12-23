import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';

import 'add_followup_page.dart';
import 'api.dart';
import 'format.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

class LeadPage extends StatefulWidget {
  const LeadPage({super.key, required this.id, this.initialLead});
  final String id;
  final Map<String, dynamic>? initialLead;

  @override
  State<LeadPage> createState() => _LeadPageState();
}

class _LeadPageState extends State<LeadPage> with SingleTickerProviderStateMixin {
  Map<String, dynamic>? lead;
  String? error;
  bool callingPhone = false;
  bool callingAi = false;
  late final TabController tabs;
  final note = TextEditingController();
  bool savingNote = false;

  @override
  void initState() {
    super.initState();
    tabs = TabController(length: 3, vsync: this);
    if (widget.initialLead != null) {
      lead = widget.initialLead;
    } else {
      load();
    }
  }

  @override
  void dispose() {
    tabs.dispose();
    note.dispose();
    super.dispose();
  }

  Future<void> load() async {
    try {
      final data = await Api.I.get('/leads/${widget.id}');
      if (!mounted) return;
      setState(() {
        lead = Map<String, dynamic>.from(data['lead'] as Map);
        error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => error = e.toString());
    }
  }

  Future<void> callPhoneSim() async {
    setState(() => callingPhone = true);
    try {
      await callViaSimWithFeedback(
        context,
        phone: lead?['phone']?.toString() ?? '',
        displayName: lead?['name']?.toString(),
        leadId: widget.id,
      );
    } finally {
      if (mounted) setState(() => callingPhone = false);
    }
  }

  Future<void> callWithAi() async {
    if (callingAi) return;
    final started = await callWithAiWithFeedback(
      context,
      leadId: widget.id,
      displayName: lead?['name']?.toString(),
      onLoadingChanged: (v) {
        if (mounted) setState(() => callingAi = v);
      },
    );
    if (started && mounted) await load();
  }

  Future<void> copyPhone() async {
    final phone = prettyPhone(lead?['phone']?.toString());
    if (phone.isEmpty) return;
    await Clipboard.setData(ClipboardData(text: phone));
    if (mounted) showAppToast(context, 'Phone number copied.');
  }

  Future<void> saveNote() async {
    final body = note.text.trim();
    if (body.isEmpty) return;
    setState(() => savingNote = true);
    try {
      await Api.I.post('/leads/${widget.id}/notes', {'body': body});
      note.clear();
      await load();
      if (mounted) showAppToast(context, 'Note saved.');
    } catch (e) {
      if (!mounted) return;
      showAppToast(context, e.toString(), error: true);
    } finally {
      if (mounted) setState(() => savingNote = false);
    }
  }

  Future<void> addFollowUp() async {
    final current = lead;
    if (current == null) return;
    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => AddFollowUpPage(
          leadId: widget.id,
          name: current['name']?.toString() ?? '',
          status: current['status']?.toString() ?? '',
          phone: current['phone']?.toString() ?? '',
        ),
      ),
    );
    if (saved == true) {
      load();
      if (mounted) showAppToast(context, 'Callback scheduled.');
    }
  }

  Future<void> _completeFollowUp(String followUpId) async {
    try {
      final saved = await completeFollowUp(context, followUpId);
      if (saved && mounted) {
        load();
        showAppToast(context, 'Callback marked done.');
      }
    } catch (e) {
      if (mounted) showAppToast(context, e.toString(), error: true);
    }
  }

  String _academicLine(Map<String, dynamic> data) {
    final level = (data['studyLevel'] ?? '').toString().trim();
    final stream = (data['stream'] ?? '').toString().trim();
    final pct = data['percentage'];
    final parts = <String>[
      if (level.isNotEmpty) level else if (data['appearing'] == true) '12th Appearing',
      if (stream.isNotEmpty) stream,
      if (pct != null && pct.toString().isNotEmpty) '$pct%',
    ];
    return parts.isEmpty ? '—' : parts.join(' · ');
  }

  @override
  Widget build(BuildContext context) {
    if (lead == null && error == null) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (lead == null) {
      return Scaffold(
        backgroundColor: linen,
        appBar: AppBar(title: const Text('Student Profile')),
        body: ConnectionRetryCard(message: error!, onRetry: load),
      );
    }

    final data = lead!;
    final name = (data['name']?.toString() ?? '').trim();
    final course = (data['course']?.toString() ?? '').trim();
    final city = englishCity(data['city']?.toString());
    final phone = prettyPhone(data['phone']?.toString());
    final history = data['history'] == true;
    final isHot = !history && data['hot'] == true;
    final followUps = (data['followUps'] as List? ?? []).map((row) => Map<String, dynamic>.from(row as Map)).toList();
    final calls = (data['calls'] as List? ?? []).map((row) => Map<String, dynamic>.from(row as Map)).toList();
    final notes = (data['notes'] as List? ?? []).map((row) => Map<String, dynamic>.from(row as Map)).toList();
    final mobile = phoneUI(context);

    return Scaffold(
      backgroundColor: linen,
      appBar: AppBar(
        title: Text(mobile ? 'Student Profile' : 'Lead'),
        actions: [
          if (phone.isNotEmpty)
            IconButton(
              tooltip: 'Copy number',
              onPressed: copyPhone,
              icon: const Icon(Icons.copy_rounded, size: 19),
            ),
        ],
      ),
      body: Column(
        children: [
          if (!mobile || MediaQuery.viewInsetsOf(context).bottom == 0)
            Container(
              decoration: const BoxDecoration(
                color: Colors.white,
                border: Border(bottom: BorderSide(color: hairline)),
              ),
              child: ConstrainedBox(
                constraints: BoxConstraints(
                  maxHeight: mobile ? MediaQuery.sizeOf(context).height * .38 : double.infinity,
                ),
                child: SingleChildScrollView(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
                    child: Column(
                      children: [
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.center,
                          children: [
                            Container(
                              padding: const EdgeInsets.all(2.5),
                              decoration: BoxDecoration(
                                shape: BoxShape.circle,
                                gradient: LinearGradient(
                                  colors: isHot ? [danger, const Color(0xFFF97316)] : const [emerald, gold],
                                ),
                              ),
                              child: InitialAvatar(name: name, size: 54, hot: isHot),
                            ),
                            const SizedBox(width: 14),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      Flexible(
                                        child: Text(
                                          name.isEmpty ? 'Name pending' : name,
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                          style: GoogleFonts.fraunces(
                                            fontSize: 22,
                                            fontWeight: FontWeight.w700,
                                            color: midnight,
                                          ),
                                        ),
                                      ),
                                      const SizedBox(width: 8),
                                      StatusBadge(text: badgeText(data, history: history)),
                                    ],
                                  ),
                                  const SizedBox(height: 3),
                                  GestureDetector(
                                    onTap: copyPhone,
                                    child: Text(
                                      [if (phone.isNotEmpty) phone, if (city.isNotEmpty) city].join(' · '),
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(
                                        color: slateText,
                                        fontSize: 13,
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                  ),
                                  if (course.isNotEmpty) ...[
                                    const SizedBox(height: 6),
                                    Wrap(
                                      spacing: 6,
                                      runSpacing: 4,
                                      children: [
                                        _HeaderTag(icon: Icons.school_outlined, text: course, tint: emerald),
                                        _HeaderTag(
                                          icon: Icons.person_outline_rounded,
                                          text: 'Owner: ${ownerLabel(data)}',
                                          tint: midnight,
                                        ),
                                      ],
                                    ),
                                  ],
                                ],
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 14),
                        Row(
                          children: [
                            _ActionTile(
                              icon: Icons.event_available_rounded,
                              label: 'Callback',
                              tint: emerald,
                              highlight: true,
                              onTap: addFollowUp,
                            ),
                            const SizedBox(width: 8),
                            _ActionTile(
                              icon: Icons.edit_note_rounded,
                              label: 'Add Note',
                              tint: midnight,
                              onTap: () => tabs.animateTo(2),
                            ),
                            const SizedBox(width: 8),
                            _ActionTile(
                              icon: Icons.copy_rounded,
                              label: 'Copy No.',
                              tint: bronze,
                              onTap: copyPhone,
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          Container(
            margin: const EdgeInsets.fromLTRB(16, 12, 16, 4),
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(
              color: const Color(0xFFE6ECF3),
              borderRadius: BorderRadius.circular(14),
            ),
            child: TabBar(
              controller: tabs,
              dividerColor: Colors.transparent,
              indicatorSize: TabBarIndicatorSize.tab,
              indicator: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(10),
                boxShadow: const [
                  BoxShadow(color: Color(0x140E1B2E), blurRadius: 8, offset: Offset(0, 2)),
                ],
              ),
              labelColor: midnight,
              unselectedLabelColor: slateText,
              labelStyle: const TextStyle(fontWeight: FontWeight.w800, fontSize: 12.5),
              unselectedLabelStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 12.5),
              tabs: [
                const Tab(height: 36, text: 'Profile'),
                Tab(height: 36, text: 'Activity (${calls.length + followUps.length})'),
                Tab(height: 36, text: 'Notes (${notes.length})'),
              ],
            ),
          ),
          if (error != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: ErrorBox(text: error!),
            ),
          Expanded(
            child: TabBarView(
              controller: tabs,
              children: [
                ListView(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                  children: [
                    const _GroupLabel('ACADEMICS & INTEREST'),
                    const SizedBox(height: 6),
                    _GroupedCard(
                      children: [
                        _Detail(icon: Icons.school_outlined, label: 'Course', value: _text(data['course'])),
                        _Detail(icon: Icons.menu_book_outlined, label: 'Education', value: _academicLine(data)),
                        _Detail(icon: Icons.calendar_today_outlined, label: 'Intake', value: _text(data['intakeYear'])),
                        _Detail(icon: Icons.payments_outlined, label: 'Fee Talk', value: _text(data['budgetComfort'])),
                      ],
                    ),
                    const SizedBox(height: 16),
                    const _GroupLabel('CONTACT & SOURCE'),
                    const SizedBox(height: 6),
                    _GroupedCard(
                      children: [
                        _Detail(icon: Icons.location_on_outlined, label: 'City', value: _text(englishCity(data['city']?.toString()))),
                        _Detail(
                          icon: Icons.family_restroom_outlined,
                          label: 'Parent Contact',
                          value: prettyPhone(data['parentPhone']?.toString()).isEmpty
                              ? _text(data['parentDecision'])
                              : prettyPhone(data['parentPhone']?.toString()),
                        ),
                        _Detail(icon: Icons.schedule_outlined, label: 'Best Time', value: _text(englishBestTime(data['bestTime']?.toString()))),
                        _Detail(icon: Icons.hub_outlined, label: 'Source', value: _text(data['source'])),
                        _Detail(icon: Icons.flag_outlined, label: 'Stage', value: statusLabel(data['status']?.toString())),
                        _Detail(
                          icon: Icons.verified_outlined,
                          label: 'Call Consent',
                          value: data['consent'] == true ? 'Allowed' : 'No consent',
                        ),
                        _Detail(icon: Icons.event_outlined, label: 'Enquiry Date', value: _text(data['createdAt'])),
                      ],
                    ),
                  ],
                ),
                ListView(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                  children: [
                    Row(
                      children: [
                        const Expanded(child: _GroupLabel('CALLBACKS')),
                        TextButton.icon(
                          onPressed: addFollowUp,
                          style: TextButton.styleFrom(
                            foregroundColor: emerald,
                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                            minimumSize: Size.zero,
                            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                          ),
                          icon: const Icon(Icons.add_alarm_rounded, size: 16),
                          label: const Text('Schedule', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 12.5)),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    if (followUps.isEmpty)
                      const EmptyNote(
                        icon: Icons.event_note_outlined,
                        title: 'No callbacks scheduled',
                        body: 'Schedule a reminder when you need to call back.',
                      )
                    else
                      ...followUps.map((item) {
                        final pending = item['status'] == 'PENDING';
                        final word = whenWord(item['dueAt']?.toString());
                        final isOverdue = pending && word == 'Overdue';
                        return Padding(
                          padding: const EdgeInsets.only(bottom: 9),
                          child: Container(
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(18),
                              border: Border.all(
                                color: isOverdue ? const Color(0xFFFECDD3) : hairline,
                              ),
                            ),
                            padding: const EdgeInsets.fromLTRB(14, 12, 12, 12),
                            child: Row(
                              children: [
                                Container(
                                  width: 36,
                                  height: 36,
                                  decoration: BoxDecoration(
                                    color: isOverdue
                                        ? const Color(0xFFFFEEF1)
                                        : pending
                                            ? emeraldSoft
                                            : const Color(0xFFF1F5F9),
                                    shape: BoxShape.circle,
                                  ),
                                  child: Icon(
                                    pending ? Icons.event_available_rounded : Icons.check_circle_rounded,
                                    size: 18,
                                    color: isOverdue ? danger : (pending ? emerald : muted),
                                  ),
                                ),
                                const SizedBox(width: 11),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        item['reason']?.toString() ?? '',
                                        style: const TextStyle(fontWeight: FontWeight.w700, color: midnight),
                                      ),
                                      const SizedBox(height: 3),
                                      Text(
                                        duePretty(item['dueAt']?.toString()),
                                        style: TextStyle(color: isOverdue ? danger : muted, fontSize: 12),
                                      ),
                                    ],
                                  ),
                                ),
                                if (pending) ...[
                                  if (word.isNotEmpty) StatusBadge(text: word),
                                  const SizedBox(width: 4),
                                  TextButton(
                                    onPressed: () => _completeFollowUp(item['id'] as String),
                                    child: const Text('Done'),
                                  ),
                                ],
                              ],
                            ),
                          ),
                        );
                      }),
                    const SizedBox(height: 14),
                    const _GroupLabel('VOICE CALL HISTORY'),
                    const SizedBox(height: 6),
                    if (calls.isEmpty)
                      const EmptyNote(
                        icon: Icons.call_outlined,
                        title: 'No calls recorded yet',
                        body: 'Bridge calls placed to this student appear here.',
                      )
                    else
                      ...calls.map((c) {
                        final inbound = (c['direction'] ?? '').toString().toUpperCase() == 'INBOUND';
                        final status = (c['outcome'] ?? c['status'] ?? '').toString().trim();
                        final when = (c['when'] ?? '').toString();
                        final ok = status.toUpperCase().contains('ANSWER') ||
                            status.toUpperCase().contains('COMPLET') ||
                            status.toUpperCase().contains('CONNECTED');
                        final tint = ok ? emerald : (inbound ? blue : bronze);
                        return Padding(
                          padding: const EdgeInsets.only(bottom: 8),
                          child: Container(
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(16),
                              border: Border.all(color: hairline),
                            ),
                            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                            child: Row(
                              children: [
                                Icon(
                                  inbound ? Icons.call_received_rounded : Icons.call_made_rounded,
                                  size: 18,
                                  color: tint,
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        inbound ? 'Incoming Call' : 'Outgoing Call',
                                        style: const TextStyle(color: midnight, fontWeight: FontWeight.w700, fontSize: 13.5),
                                      ),
                                      if (when.isNotEmpty)
                                        Text(when, style: const TextStyle(color: muted, fontSize: 11.5)),
                                    ],
                                  ),
                                ),
                                if (status.isNotEmpty)
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                    decoration: BoxDecoration(
                                      color: tint.withValues(alpha: 0.12),
                                      borderRadius: BorderRadius.circular(999),
                                    ),
                                    child: Text(
                                      status.replaceAll('_', ' '),
                                      style: TextStyle(color: tint, fontSize: 10, fontWeight: FontWeight.w800),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        );
                      }),
                  ],
                ),
                ListView(
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                  children: [
                    Container(
                      padding: const EdgeInsets.all(14),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(18),
                        border: Border.all(color: hairline),
                      ),
                      child: Column(
                        children: [
                          TextField(
                            controller: note,
                            minLines: 2,
                            maxLines: 4,
                            decoration: const InputDecoration(
                              hintText: 'Write a quick counselling note…',
                              fillColor: Color(0xFFF8FAFC),
                            ),
                          ),
                          const SizedBox(height: 10),
                          Align(
                            alignment: Alignment.centerRight,
                            child: FilledButton(
                              onPressed: savingNote ? null : saveNote,
                              style: FilledButton.styleFrom(
                                backgroundColor: midnight,
                                minimumSize: Size.zero,
                                padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 10),
                              ),
                              child: Text(savingNote ? 'Saving…' : 'Save note'),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 14),
                    if (notes.isEmpty)
                      const EmptyNote(
                        icon: Icons.notes_rounded,
                        title: 'No notes yet',
                        body: 'Notes stay pinned to this student profile.',
                      )
                    else
                      ...notes.map(
                        (item) => Padding(
                          padding: const EdgeInsets.only(bottom: 10),
                          child: Container(
                            padding: const EdgeInsets.all(14),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(18),
                              border: Border.all(color: hairline),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(item['body']?.toString() ?? '', style: const TextStyle(color: midnight, height: 1.4)),
                                const SizedBox(height: 6),
                                Text(
                                  item['when']?.toString() ?? '',
                                  style: const TextStyle(color: muted, fontSize: 11.5, fontWeight: FontWeight.w600),
                                ),
                              ],
                            ),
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
      bottomNavigationBar: Container(
        decoration: const BoxDecoration(
          color: Colors.white,
          border: Border(top: BorderSide(color: hairline)),
        ),
        child: SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
            child: Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: callingAi ? null : callWithAi,
                    style: OutlinedButton.styleFrom(
                      foregroundColor: midnight,
                      backgroundColor: const Color(0xFFF8FAFC),
                      side: const BorderSide(color: midnight, width: 1.3),
                      minimumSize: const Size(0, 50),
                      padding: const EdgeInsets.symmetric(horizontal: 10),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                    ),
                    icon: callingAi
                        ? const SizedBox(
                            width: 16,
                            height: 16,
                            child: CircularProgressIndicator(strokeWidth: 2, color: midnight),
                          )
                        : const Icon(Icons.auto_awesome_rounded, size: 18, color: bronze),
                    label: Text(
                      callingAi ? 'Starting…' : 'Call with AI',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13.5),
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        colors: mobile ? const [midnight, Color(0xFF0A4D41)] : const [callGreen, Color(0xFF15803D)],
                      ),
                      borderRadius: BorderRadius.circular(14),
                      boxShadow: const [
                        BoxShadow(color: Color(0x2B0E1B2E), blurRadius: 12, offset: Offset(0, 5)),
                      ],
                    ),
                    child: FilledButton.icon(
                      onPressed: callingPhone ? null : callPhoneSim,
                      style: FilledButton.styleFrom(
                        backgroundColor: Colors.transparent,
                        shadowColor: Colors.transparent,
                        minimumSize: const Size(0, 50),
                        padding: const EdgeInsets.symmetric(horizontal: 10),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                      ),
                      icon: callingPhone
                          ? const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(strokeWidth: 2, color: honey),
                            )
                          : const Icon(Icons.call_rounded, size: 18, color: honey),
                      label: Text(
                        callingPhone ? 'Dialing…' : 'Phone Call',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 13.5),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  String _text(Object? value) {
    final text = value?.toString() ?? '';
    return text.isEmpty ? '—' : text;
  }
}

class _HeaderTag extends StatelessWidget {
  const _HeaderTag({required this.icon, required this.text, required this.tint});
  final IconData icon;
  final String text;
  final Color tint;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: tint.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 12, color: tint),
          const SizedBox(width: 4),
          Flexible(
            child: Text(
              text,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: tint, fontSize: 11, fontWeight: FontWeight.w700),
            ),
          ),
        ],
      ),
    );
  }
}

class _ActionTile extends StatelessWidget {
  const _ActionTile({
    required this.icon,
    required this.label,
    required this.tint,
    this.onTap,
    this.highlight = false,
  });

  final IconData icon;
  final String label;
  final Color tint;
  final VoidCallback? onTap;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Material(
        color: highlight ? tint.withValues(alpha: 0.1) : linen,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: BorderSide(color: highlight ? tint.withValues(alpha: 0.3) : hairline),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 6),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(icon, size: 19, color: tint),
                const SizedBox(height: 3),
                Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(color: tint, fontSize: 11.5, fontWeight: FontWeight.w800),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _GroupLabel extends StatelessWidget {
  const _GroupLabel(this.text);
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(left: 4),
      child: Text(
        text,
        style: const TextStyle(color: muted, fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 1),
      ),
    );
  }
}

class _GroupedCard extends StatelessWidget {
  const _GroupedCard({required this.children});
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: hairline),
      ),
      child: Column(
        children: [
          for (var i = 0; i < children.length; i++) ...[
            if (i > 0) const Divider(height: 1, color: Color(0xFFF1F5F9)),
            children[i],
          ],
        ],
      ),
    );
  }
}

class _Detail extends StatelessWidget {
  const _Detail({required this.icon, required this.label, required this.value});
  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
      child: Row(
        children: [
          Icon(icon, size: 17, color: emerald),
          const SizedBox(width: 10),
          Expanded(
            child: Text(label, style: const TextStyle(color: muted, fontSize: 13, fontWeight: FontWeight.w600)),
          ),
          Flexible(
            child: Text(
              value,
              textAlign: TextAlign.right,
              style: const TextStyle(fontWeight: FontWeight.w700, color: midnight, fontSize: 13.5),
            ),
          ),
        ],
      ),
    );
  }
}
