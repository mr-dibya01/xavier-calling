import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'format.dart';
import 'lead_page.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

class FollowUpsPage extends StatefulWidget {
  const FollowUpsPage({super.key});

  @override
  State<FollowUpsPage> createState() => _FollowUpsPageState();
}

class _FollowUpsPageState extends State<FollowUpsPage> {
  List<Map<String, dynamic>> items = [];
  String? error;
  bool loading = true;
  String filter = 'all';

  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    try {
      final data = await Api.I.get('/follow-ups');
      if (!mounted) return;
      setState(() {
        items = (data['followUps'] as List).map((row) => Map<String, dynamic>.from(row as Map)).toList();
        error = null;
        loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        error = e.toString();
        loading = false;
      });
    }
  }

  Future<void> done(Map<String, dynamic> item) async {
    try {
      final saved = await completeFollowUp(context, item['id'] as String);
      if (saved) {
        await load();
        if (mounted) showAppToast(context, 'Callback marked done.');
      }
    } catch (e) {
      if (!mounted) return;
      showAppToast(context, e.toString(), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final mobile = phoneUI(context);
    final overdueCount = items.where((item) => whenWord(item['dueAt']?.toString()) == 'Overdue').length;
    final todayCount = items.where((item) => whenWord(item['dueAt']?.toString()) == 'Today').length;
    final upcomingCount = (items.length - overdueCount).clamp(0, items.length);
    final visible = filter == 'overdue'
        ? items.where((item) => whenWord(item['dueAt']?.toString()) == 'Overdue').toList()
        : filter == 'upcoming'
            ? items.where((item) => whenWord(item['dueAt']?.toString()) != 'Overdue').toList()
            : items;

    return Scaffold(
      backgroundColor: linen,
      appBar: mobile ? null : AppBar(title: const Text('Follow-ups')),
      body: Column(
        children: [
          if (mobile)
            Container(
              decoration: const BoxDecoration(
                color: Colors.white,
                border: Border(bottom: BorderSide(color: hairline)),
              ),
              padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Callbacks',
                              style: GoogleFonts.fraunces(
                                color: midnight,
                                fontSize: 24,
                                fontWeight: FontWeight.w700,
                                height: 1.1,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              overdueCount > 0
                                  ? '$overdueCount overdue · $todayCount due today'
                                  : '$todayCount due today · $upcomingCount scheduled',
                              style: TextStyle(
                                color: overdueCount > 0 ? danger : muted,
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
                        decoration: BoxDecoration(
                          color: overdueCount > 0 ? const Color(0xFFFFEEF1) : emeraldSoft,
                          borderRadius: BorderRadius.circular(999),
                        ),
                        child: Text(
                          overdueCount > 0 ? '$overdueCount urgent' : 'On track',
                          style: TextStyle(
                            color: overdueCount > 0 ? danger : emerald,
                            fontSize: 11.5,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      children: [
                        _FilterChip(
                          label: 'All (${items.length})',
                          selected: filter == 'all',
                          onTap: () => setState(() => filter = 'all'),
                        ),
                        const SizedBox(width: 8),
                        _FilterChip(
                          label: 'Overdue ($overdueCount)',
                          selected: filter == 'overdue',
                          urgent: overdueCount > 0,
                          onTap: () => setState(() => filter = 'overdue'),
                        ),
                        const SizedBox(width: 8),
                        _FilterChip(
                          label: 'Upcoming ($upcomingCount)',
                          selected: filter == 'upcoming',
                          onTap: () => setState(() => filter = 'upcoming'),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          Expanded(
            child: loading
                ? const Center(child: CircularProgressIndicator())
                : error != null && items.isEmpty
                    ? ConnectionRetryCard(message: error!, onRetry: load)
                    : RefreshIndicator(
                        color: emerald,
                        onRefresh: load,
                        child: visible.isEmpty
                            ? ListView(
                                physics: const AlwaysScrollableScrollPhysics(),
                                children: [
                                  EmptyNote(
                                    icon: Icons.event_available_rounded,
                                    title: items.isEmpty ? 'All callbacks completed' : 'No callbacks in this view',
                                    body: items.isEmpty ? 'Great work staying on top of your queue.' : 'Switch filter above to see others.',
                                  ),
                                ],
                              )
                            : ListView.builder(
                                physics: const AlwaysScrollableScrollPhysics(),
                                padding: const EdgeInsets.fromLTRB(16, 14, 16, 28),
                                itemCount: visible.length + (error == null ? 0 : 1),
                                itemBuilder: (context, index) {
                                  if (error != null && index == 0) {
                                    return Padding(
                                      padding: const EdgeInsets.only(bottom: 10),
                                      child: ErrorBox(text: error!),
                                    );
                                  }
                                  final item = visible[error == null ? index : index - 1];
                                  final leadId = (item['leadId'] ?? '').toString().trim();
                                  final name = (item['name'] ?? '').toString().trim();
                                  final phone = prettyPhone(item['phone']?.toString());
                                  final course = courseShort(item['course']?.toString());
                                  final reason = (item['reason'] ?? '').toString().trim();
                                  final word = whenWord(item['dueAt']?.toString());
                                  final isOverdue = word == 'Overdue';
                                  final displayName = name.isEmpty ? (phone.isEmpty ? 'Student' : phone) : name;

                                  return Padding(
                                    padding: const EdgeInsets.only(bottom: 11),
                                    child: Container(
                                      decoration: BoxDecoration(
                                        borderRadius: BorderRadius.circular(20),
                                        boxShadow: const [
                                          BoxShadow(color: Color(0x0A0E1B2E), blurRadius: 16, offset: Offset(0, 5)),
                                        ],
                                      ),
                                      child: Material(
                                        color: Colors.white,
                                        shape: RoundedRectangleBorder(
                                          borderRadius: BorderRadius.circular(20),
                                          side: BorderSide(
                                            color: isOverdue ? const Color(0xFFFECDD3) : hairline,
                                          ),
                                        ),
                                        clipBehavior: Clip.antiAlias,
                                        child: InkWell(
                                          onTap: () async {
                                            await Navigator.push(
                                              context,
                                              MaterialPageRoute(builder: (_) => LeadPage(id: item['leadId'] as String)),
                                            );
                                            load();
                                          },
                                          child: mobile
                                              ? Padding(
                                                  padding: const EdgeInsets.fromLTRB(15, 14, 15, 13),
                                                  child: Column(
                                                    crossAxisAlignment: CrossAxisAlignment.start,
                                                    children: [
                                                      Row(
                                                        children: [
                                                          InitialAvatar(name: name, size: 42),
                                                          const SizedBox(width: 11),
                                                          Expanded(
                                                            child: Column(
                                                              crossAxisAlignment: CrossAxisAlignment.start,
                                                              children: [
                                                                Text(
                                                                  displayName,
                                                                  maxLines: 1,
                                                                  overflow: TextOverflow.ellipsis,
                                                                  style: const TextStyle(
                                                                    fontSize: 15.5,
                                                                    fontWeight: FontWeight.w700,
                                                                    color: midnight,
                                                                  ),
                                                                ),
                                                                const SizedBox(height: 2),
                                                                Text(
                                                                  [if (phone.isNotEmpty) phone, if (course.isNotEmpty) course].join(' · '),
                                                                  maxLines: 1,
                                                                  overflow: TextOverflow.ellipsis,
                                                                  style: const TextStyle(
                                                                    color: slateText,
                                                                    fontSize: 12,
                                                                    fontWeight: FontWeight.w500,
                                                                  ),
                                                                ),
                                                              ],
                                                            ),
                                                          ),
                                                          if (word.isNotEmpty) StatusBadge(text: word.toUpperCase()),
                                                        ],
                                                      ),
                                                      if (reason.isNotEmpty) ...[
                                                        const SizedBox(height: 10),
                                                        Container(
                                                          width: double.infinity,
                                                          padding: const EdgeInsets.symmetric(
                                                            horizontal: 12,
                                                            vertical: 9,
                                                          ),
                                                          decoration: BoxDecoration(
                                                            color: const Color(0xFFF8FAFC),
                                                            borderRadius: BorderRadius.circular(12),
                                                            border: Border.all(color: hairline),
                                                          ),
                                                          child: Text(
                                                            reason,
                                                            maxLines: 2,
                                                            overflow: TextOverflow.ellipsis,
                                                            style: const TextStyle(
                                                              fontSize: 12.5,
                                                              color: midnight,
                                                              height: 1.35,
                                                              fontWeight: FontWeight.w500,
                                                            ),
                                                          ),
                                                        ),
                                                      ],
                                                      const SizedBox(height: 11),
                                                      Row(
                                                        children: [
                                                          Icon(
                                                            Icons.schedule_rounded,
                                                            size: 14,
                                                            color: isOverdue ? danger : muted,
                                                          ),
                                                          const SizedBox(width: 5),
                                                          Expanded(
                                                            child: Text(
                                                              duePretty(item['dueAt']?.toString()),
                                                              maxLines: 1,
                                                              overflow: TextOverflow.ellipsis,
                                                              style: TextStyle(
                                                                fontSize: 12,
                                                                fontWeight: FontWeight.w700,
                                                                color: isOverdue ? danger : slateText,
                                                              ),
                                                            ),
                                                          ),
                                                          if (leadId.isNotEmpty) ...[
                                                            QuickAiButton(
                                                              leadId: leadId,
                                                              displayName: displayName,
                                                              compact: true,
                                                            ),
                                                            const SizedBox(width: 6),
                                                            QuickCallButton(
                                                              leadId: leadId,
                                                              phone: item['phone']?.toString() ?? '',
                                                              displayName: displayName,
                                                              compact: true,
                                                            ),
                                                            const SizedBox(width: 6),
                                                          ],
                                                          FilledButton.tonalIcon(
                                                            onPressed: () => done(item),
                                                            style: FilledButton.styleFrom(
                                                              backgroundColor: midnight,
                                                              foregroundColor: Colors.white,
                                                              minimumSize: Size.zero,
                                                              padding: const EdgeInsets.symmetric(
                                                                horizontal: 12,
                                                                vertical: 8,
                                                              ),
                                                              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                                              shape: RoundedRectangleBorder(
                                                                borderRadius: BorderRadius.circular(999),
                                                              ),
                                                            ),
                                                            icon: const Icon(Icons.check_rounded, size: 15, color: honey),
                                                            label: const Text(
                                                              'Done',
                                                              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                                                            ),
                                                          ),
                                                        ],
                                                      ),
                                                    ],
                                                  ),
                                                )
                                              : Padding(
                                                  padding: const EdgeInsets.fromLTRB(12, 12, 8, 12),
                                                  child: Row(
                                                    children: [
                                                      InitialAvatar(name: name),
                                                      const SizedBox(width: 12),
                                                      Expanded(
                                                        child: Column(
                                                          crossAxisAlignment: CrossAxisAlignment.start,
                                                          children: [
                                                            Text(
                                                              name,
                                                              style: const TextStyle(
                                                                fontWeight: FontWeight.w800,
                                                                fontSize: 16,
                                                              ),
                                                            ),
                                                            const SizedBox(height: 2),
                                                            Text(reason, style: const TextStyle(color: muted)),
                                                          ],
                                                        ),
                                                      ),
                                                      Column(
                                                        crossAxisAlignment: CrossAxisAlignment.end,
                                                        children: [
                                                          if (word.isNotEmpty) StatusBadge(text: word),
                                                          const SizedBox(height: 6),
                                                          Text(
                                                            duePretty(item['dueAt']?.toString()),
                                                            style: const TextStyle(color: muted, fontSize: 12),
                                                          ),
                                                          TextButton(onPressed: () => done(item), child: const Text('Done')),
                                                        ],
                                                      ),
                                                    ],
                                                  ),
                                                ),
                                        ),
                                      ),
                                    ),
                                  );
                                },
                              ),
                      ),
          ),
        ],
      ),
    );
  }
}

class _FilterChip extends StatelessWidget {
  const _FilterChip({
    required this.label,
    required this.selected,
    required this.onTap,
    this.urgent = false,
  });
  final String label;
  final bool selected;
  final VoidCallback onTap;
  final bool urgent;

  @override
  Widget build(BuildContext context) {
    final bg = selected ? (urgent ? danger : midnight) : linen;
    final fg = selected ? Colors.white : midnight;
    return Material(
      color: bg,
      borderRadius: BorderRadius.circular(999),
      child: InkWell(
        borderRadius: BorderRadius.circular(999),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 7),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(999),
            border: Border.all(color: selected ? bg : hairline),
          ),
          child: Text(
            label,
            style: TextStyle(color: fg, fontSize: 12.5, fontWeight: FontWeight.w700),
          ),
        ),
      ),
    );
  }
}
