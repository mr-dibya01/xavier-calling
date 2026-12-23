import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'add_lead_page.dart';
import 'api.dart';
import 'lead_page.dart';
import 'nav.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

class LeadsPage extends StatefulWidget {
  const LeadsPage({super.key, required this.history});
  final bool history;

  @override
  State<LeadsPage> createState() => _LeadsPageState();
}

class _LeadsPageState extends State<LeadsPage> {
  final search = TextEditingController();
  Timer? debounce;
  List<Map<String, dynamic>> leads = [];
  String? error;
  bool loading = true;

  @override
  void initState() {
    super.initState();
    load();
  }

  @override
  void dispose() {
    debounce?.cancel();
    search.dispose();
    super.dispose();
  }

  Future<void> load() async {
    try {
      final path = widget.history ? '/history' : '/leads';
      final q = search.text.trim();
      final data = await Api.I.get('$path${q.isEmpty ? '' : '?q=${Uri.encodeQueryComponent(q)}'}');
      if (!mounted) return;
      setState(() {
        leads = (data['leads'] as List).map((row) => Map<String, dynamic>.from(row as Map)).toList();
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

  void onSearch(String _) {
    setState(() {});
    debounce?.cancel();
    debounce = Timer(const Duration(milliseconds: 300), load);
  }

  void clearSearch() {
    search.clear();
    setState(() {});
    load();
  }

  Future<void> addNewLead() async {
    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute(builder: (_) => const AddLeadPage()),
    );
    if (saved == true) {
      load();
      if (mounted) showAppToast(context, 'Student added.');
    }
  }

  Future<void> open(Map<String, dynamic> lead) async {
    await Navigator.push(context, MaterialPageRoute(builder: (_) => LeadPage(id: lead['id'] as String)));
    load();
  }

  @override
  Widget build(BuildContext context) {
    final filter = widget.history ? 'all' : DeskNav.of(context).leadsFilter;
    final hotCount = leads.where((lead) => lead['hot'] == true).length;
    final newCount = leads.where((lead) => (lead['status'] ?? '').toString().toUpperCase() == 'NEW').length;
    final shown = filter == 'hot'
        ? leads.where((lead) => lead['hot'] == true).toList()
        : filter == 'new'
            ? leads.where((lead) => (lead['status'] ?? '').toString().toUpperCase() == 'NEW').toList()
            : leads;
    final mobile = phoneUI(context);

    return Scaffold(
      backgroundColor: linen,
      appBar: mobile
          ? null
          : AppBar(
              title: Text(widget.history ? 'History' : 'Leads'),
              actions: [
                if (!widget.history)
                  IconButton(
                    onPressed: addNewLead,
                    tooltip: 'Add lead',
                    icon: const Icon(Icons.add),
                  ),
              ],
            ),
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
                        child: Row(
                          children: [
                            Flexible(
                              child: Text(
                                widget.history ? 'Past Files' : 'Students',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: GoogleFonts.fraunces(
                                  color: midnight,
                                  fontSize: 24,
                                  fontWeight: FontWeight.w700,
                                  height: 1.1,
                                ),
                              ),
                            ),
                            const SizedBox(width: 8),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
                              decoration: BoxDecoration(
                                color: linen,
                                borderRadius: BorderRadius.circular(999),
                              ),
                              child: Text(
                                '${leads.length}',
                                style: const TextStyle(color: midnight, fontSize: 11.5, fontWeight: FontWeight.w800),
                              ),
                            ),
                          ],
                        ),
                      ),
                      if (!widget.history)
                        Material(
                          color: midnight,
                          borderRadius: BorderRadius.circular(999),
                          clipBehavior: Clip.antiAlias,
                          child: InkWell(
                            onTap: addNewLead,
                            child: const Padding(
                              padding: EdgeInsets.symmetric(horizontal: 13, vertical: 8),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(Icons.add_rounded, size: 16, color: honey),
                                  SizedBox(width: 4),
                                  Text(
                                    'Walk-in',
                                    style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: search,
                    onChanged: onSearch,
                    style: const TextStyle(color: midnight, fontSize: 13.5, fontWeight: FontWeight.w600),
                    decoration: InputDecoration(
                      filled: true,
                      fillColor: linen,
                      hintText: 'Search student name, phone, city…',
                      hintStyle: const TextStyle(fontSize: 13.5, color: Color(0xFF7B889B)),
                      prefixIcon: const Icon(Icons.search_rounded, size: 20, color: muted),
                      suffixIcon: search.text.trim().isNotEmpty
                          ? IconButton(
                              tooltip: 'Clear search',
                              onPressed: clearSearch,
                              icon: const Icon(Icons.close_rounded, size: 18, color: muted),
                            )
                          : null,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                      border: const OutlineInputBorder(
                        borderRadius: BorderRadius.all(Radius.circular(14)),
                        borderSide: BorderSide.none,
                      ),
                      enabledBorder: const OutlineInputBorder(
                        borderRadius: BorderRadius.all(Radius.circular(14)),
                        borderSide: BorderSide.none,
                      ),
                      focusedBorder: const OutlineInputBorder(
                        borderRadius: BorderRadius.all(Radius.circular(14)),
                        borderSide: BorderSide(color: emerald, width: 1.4),
                      ),
                    ),
                  ),
                  if (!widget.history) ...[
                    const SizedBox(height: 11),
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      child: Row(
                        children: [
                          _Chip(
                            label: 'Open (${leads.length})',
                            icon: Icons.layers_outlined,
                            selected: filter != 'hot' && filter != 'new',
                            onTap: () => DeskNav.of(context).setLeadsFilter('open'),
                          ),
                          const SizedBox(width: 8),
                          _Chip(
                            label: 'Hot ($hotCount)',
                            icon: Icons.local_fire_department_rounded,
                            selected: filter == 'hot',
                            activeColor: danger,
                            onTap: () => DeskNav.of(context).setLeadsFilter('hot'),
                          ),
                          const SizedBox(width: 8),
                          _Chip(
                            label: 'New ($newCount)',
                            icon: Icons.fiber_new_rounded,
                            selected: filter == 'new',
                            activeColor: emerald,
                            onTap: () => DeskNav.of(context).setLeadsFilter('new'),
                          ),
                        ],
                      ),
                    ),
                  ],
                ],
              ),
            )
          else ...[
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
              child: TextField(
                controller: search,
                onChanged: onSearch,
                decoration: const InputDecoration(
                  hintText: 'Search by name or phone',
                  prefixIcon: Icon(Icons.search),
                ),
              ),
            ),
            if (!widget.history)
              SizedBox(
                height: 44,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  children: [
                    _Chip(
                      label: 'Open (${leads.length})',
                      selected: filter == 'open',
                      onTap: () => DeskNav.of(context).setLeadsFilter('open'),
                    ),
                    const SizedBox(width: 8),
                    _Chip(
                      label: 'Hot ($hotCount)',
                      selected: filter == 'hot',
                      onTap: () => DeskNav.of(context).setLeadsFilter('hot'),
                    ),
                    const SizedBox(width: 8),
                    _Chip(
                      label: 'All (${leads.length})',
                      selected: filter == 'all',
                      onTap: () => DeskNav.of(context).setLeadsFilter('all'),
                    ),
                  ],
                ),
              ),
          ],
          if (error != null && leads.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
              child: ErrorBox(text: error!),
            ),
          if (!loading && shown.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 12, 18, 6),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      widget.history
                          ? '${shown.length} archived ${shown.length == 1 ? 'file' : 'files'}'
                          : '${shown.length} of ${leads.length} ${leads.length == 1 ? 'student' : 'students'}',
                      style: const TextStyle(color: muted, fontSize: 12, fontWeight: FontWeight.w600),
                    ),
                  ),
                  if (!widget.history && (filter == 'hot' || filter == 'new'))
                    GestureDetector(
                      onTap: () => DeskNav.of(context).setLeadsFilter('open'),
                      child: const Text(
                        'Show all',
                        style: TextStyle(color: emerald, fontSize: 12, fontWeight: FontWeight.w700),
                      ),
                    ),
                ],
              ),
            ),
          Expanded(
            child: loading
                ? const Center(child: CircularProgressIndicator())
                : error != null && leads.isEmpty
                    ? ConnectionRetryCard(message: error!, onRetry: load)
                    : RefreshIndicator(
                    color: emerald,
                    onRefresh: load,
                    child: shown.isEmpty
                        ? ListView(
                            physics: const AlwaysScrollableScrollPhysics(),
                            children: [
                              EmptyNote(
                                icon: widget.history ? Icons.history_rounded : Icons.people_outline,
                                title: widget.history ? 'History is empty' : 'No matching students',
                                body: widget.history
                                    ? 'Closed and not-interested files will land here.'
                                    : 'Add a walk-in or clear the active filter.',
                              ),
                            ],
                          )
                        : ListView.builder(
                            physics: const AlwaysScrollableScrollPhysics(),
                            padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                            itemCount: shown.length,
                            itemBuilder: (context, index) => LeadRow(
                              lead: shown[index],
                              history: widget.history,
                              onTap: () => open(shown[index]),
                            ),
                          ),
                  ),
          ),
        ],
      ),
    );
  }
}

class _Chip extends StatelessWidget {
  const _Chip({
    required this.label,
    required this.selected,
    required this.onTap,
    this.icon,
    this.activeColor,
  });
  final String label;
  final bool selected;
  final VoidCallback onTap;
  final IconData? icon;
  final Color? activeColor;

  @override
  Widget build(BuildContext context) {
    final mobile = phoneUI(context);
    final fill = mobile
        ? (selected ? midnight : linen)
        : (selected ? blue : const Color(0xFFF7F9FC));
    final fg = mobile ? (selected ? Colors.white : midnight) : (selected ? Colors.white : midnight);
    final border = mobile
        ? (selected ? midnight : hairline)
        : (selected ? blue : const Color(0xFFDCE3ED));
    final icoColor = mobile ? (selected ? honey : (activeColor ?? muted)) : (selected ? Colors.white : (activeColor ?? blue));

    return Material(
      color: fill,
      borderRadius: BorderRadius.circular(999),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(999),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 7),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(999),
            border: Border.all(color: border),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (icon != null) ...[
                Icon(icon, size: 14, color: icoColor),
                const SizedBox(width: 5),
              ],
              Text(
                label,
                style: TextStyle(color: fg, fontWeight: FontWeight.w700, fontSize: 12.5),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
