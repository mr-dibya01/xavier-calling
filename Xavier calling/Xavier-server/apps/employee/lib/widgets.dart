import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'format.dart';
import 'lead_page.dart';
import 'theme.dart';
import 'toast.dart';

const _phoneChannel = MethodChannel('com.xavier.employee_app/phone');

String _cleanDialNumber(String raw) {
  final cleaned = raw.replaceAll(RegExp(r'[^0-9+]'), '');
  final digits = cleaned.replaceAll('+', '');
  if (digits.length < 7) return '';
  if (digits.length == 10 && !cleaned.startsWith('+')) return '+91$digits';
  return cleaned.startsWith('+') ? cleaned : '+$digits';
}

Future<bool> callViaSimWithFeedback(
  BuildContext context, {
  required String phone,
  String? displayName,
  String? leadId,
}) async {
  HapticFeedback.lightImpact();
  final cleanName = (displayName ?? '').trim();
  final dialable = _cleanDialNumber(phone);
  if (dialable.isEmpty) {
    if (context.mounted) showAppToast(context, 'Valid student phone number is missing.', error: true);
    return false;
  }

  if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
    try {
      final mode = await _phoneChannel.invokeMethod<String>('placeSimCall', {'phone': dialable});
      if (!context.mounted) return true;
      final label = cleanName.isEmpty ? dialable : cleanName;
      showAppToast(
        context,
        mode == 'dialer' ? 'Opening SIM dialer for $label…' : 'Calling $label via SIM…',
      );
      return true;
    } on PlatformException catch (e) {
      if (!context.mounted) return false;
      showAppToast(context, e.message ?? 'Could not place SIM call.', error: true);
      return false;
    } on MissingPluginException {
      if (!context.mounted) return false;
      showAppToast(context, 'SIM calling is not available on this device.', error: true);
      return false;
    }
  }

  if (leadId != null && leadId.isNotEmpty) {
    try {
      await Api.I.post('/leads/$leadId/dial');
      if (!context.mounted) return true;
      showAppToast(context, cleanName.isEmpty ? 'Phone call started.' : 'Calling $cleanName…');
      return true;
    } catch (e) {
      if (!context.mounted) return false;
      showAppToast(context, e.toString(), error: true);
      return false;
    }
  }

  if (context.mounted) showAppToast(context, 'Direct SIM calling works on the Android mobile app.');
  return false;
}

Future<bool> callWithAiWithFeedback(
  BuildContext context, {
  required String leadId,
  String? displayName,
  bool confirm = true,
  ValueChanged<bool>? onLoadingChanged,
}) async {
  if (leadId.isEmpty) return false;
  final cleanName = (displayName ?? '').trim();
  final targetLabel = cleanName.isEmpty ? 'this student' : cleanName;

  if (confirm) {
    final approved = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
        icon: const CircleAvatar(
          radius: 26,
          backgroundColor: Color(0xFFF4EAD5),
          child: Icon(Icons.auto_awesome_rounded, color: midnight, size: 26),
        ),
        title: const Text('Start Call with AI?', textAlign: TextAlign.center),
        content: Text(
          'AI counsellor will place an automated voice call to $targetLabel right now.',
          textAlign: TextAlign.center,
        ),
        actionsAlignment: MainAxisAlignment.spaceBetween,
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton.icon(
            onPressed: () => Navigator.pop(ctx, true),
            style: FilledButton.styleFrom(backgroundColor: midnight, foregroundColor: Colors.white),
            icon: const Icon(Icons.auto_awesome_rounded, size: 17, color: honey),
            label: const Text('Start AI Call'),
          ),
        ],
      ),
    );
    if (approved != true || !context.mounted) return false;
  }

  onLoadingChanged?.call(true);
  HapticFeedback.lightImpact();
  try {
    final res = await Api.I.post('/leads/$leadId/ai-call');
    if (!context.mounted) return true;
    showAppToast(context, (res['message'] ?? 'AI call started to $targetLabel.').toString());
    return true;
  } catch (e) {
    if (!context.mounted) return false;
    showAppToast(context, e.toString(), error: true);
    return false;
  } finally {
    onLoadingChanged?.call(false);
  }
}

void openRecentCallsSheet(BuildContext context) {
  showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    builder: (_) => const _RecentCallsSheet(),
  );
}

Future<bool> showEditServerHostDialog(BuildContext context) async {
  final ctrl = TextEditingController(text: Api.I.host);
  final saved = await showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      title: const Text('Desk Server URL'),
      content: TextField(
        controller: ctrl,
        keyboardType: TextInputType.url,
        decoration: const InputDecoration(hintText: 'http://192.168.29.110:8010'),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
        FilledButton(
          onPressed: () async {
            await Api.I.setHost(ctrl.text);
            if (ctx.mounted) Navigator.pop(ctx, true);
          },
          child: const Text('Save'),
        ),
      ],
    ),
  );
  ctrl.dispose();
  if (saved == true && context.mounted) {
    showAppToast(context, 'Server set to ${Api.I.host}');
    return true;
  }
  return false;
}

class _RecentCallsSheet extends StatefulWidget {
  const _RecentCallsSheet();

  @override
  State<_RecentCallsSheet> createState() => _RecentCallsSheetState();
}

class _RecentCallsSheetState extends State<_RecentCallsSheet> {
  List<Map<String, dynamic>> calls = const [];
  bool loading = true;
  String? error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final data = await Api.I.get('/calls');
      final raw = data['calls'] as List? ?? const [];
      if (!mounted) return;
      setState(() {
        calls = raw.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
        loading = false;
        error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        error = e.toString();
        loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      top: false,
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.76),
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
              padding: const EdgeInsets.fromLTRB(20, 14, 12, 10),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Call Activity',
                          style: GoogleFonts.fraunces(fontSize: 21, fontWeight: FontWeight.w700, color: midnight),
                        ),
                        const Text(
                          'Recent voice bridge & student calls',
                          style: TextStyle(color: muted, fontSize: 12, fontWeight: FontWeight.w500),
                        ),
                      ],
                    ),
                  ),
                  IconButton(
                    onPressed: () => Navigator.pop(context),
                    icon: const Icon(Icons.close_rounded, color: muted),
                  ),
                ],
              ),
            ),
            const Divider(height: 1, color: hairline),
            Flexible(
              child: loading
                  ? const Padding(
                      padding: EdgeInsets.all(40),
                      child: Center(child: CircularProgressIndicator()),
                    )
                  : error != null
                      ? Padding(
                          padding: const EdgeInsets.all(20),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              ErrorBox(text: error!),
                              const SizedBox(height: 12),
                              FilledButton(onPressed: _load, child: const Text('Retry')),
                            ],
                          ),
                        )
                      : calls.isEmpty
                          ? const Padding(
                              padding: EdgeInsets.fromLTRB(24, 24, 24, 36),
                              child: EmptyNote(
                                icon: Icons.call_end_outlined,
                                title: 'No call logs yet',
                                body: 'Calls dialed from the desk will show up here.',
                              ),
                            )
                          : ListView.separated(
                              shrinkWrap: true,
                              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                              itemCount: calls.length,
                              separatorBuilder: (_, _) => const SizedBox(height: 8),
                              itemBuilder: (_, idx) {
                                final item = calls[idx];
                                final name = (item['name'] ?? '').toString().trim();
                                final phone = prettyPhone(item['phone']?.toString());
                                final leadId = (item['leadId'] ?? '').toString();
                                final status = (item['outcome'] ?? item['status'] ?? '').toString().trim();
                                final inbound = (item['direction'] ?? '').toString().toUpperCase() == 'INBOUND';
                                final when = (item['when'] ?? '').toString();
                                final answered = status.toUpperCase().contains('ANSWER') ||
                                    status.toUpperCase().contains('COMPLET') ||
                                    status.toUpperCase().contains('CONNECTED');
                                final tint = answered ? emerald : (inbound ? blue : bronze);
                                return Material(
                                  color: const Color(0xFFF8FAFC),
                                  borderRadius: BorderRadius.circular(16),
                                  child: InkWell(
                                    borderRadius: BorderRadius.circular(16),
                                    onTap: leadId.isEmpty
                                        ? null
                                        : () {
                                            Navigator.pop(context);
                                            Navigator.push(
                                              context,
                                              MaterialPageRoute(builder: (_) => LeadPage(id: leadId)),
                                            );
                                          },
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
                                            child: Icon(
                                              inbound ? Icons.call_received_rounded : Icons.call_made_rounded,
                                              size: 18,
                                              color: tint,
                                            ),
                                          ),
                                          const SizedBox(width: 12),
                                          Expanded(
                                            child: Column(
                                              crossAxisAlignment: CrossAxisAlignment.start,
                                              children: [
                                                Text(
                                                  name.isEmpty ? (phone.isEmpty ? 'Unknown Student' : phone) : name,
                                                  maxLines: 1,
                                                  overflow: TextOverflow.ellipsis,
                                                  style: const TextStyle(
                                                    color: midnight,
                                                    fontWeight: FontWeight.w700,
                                                    fontSize: 14,
                                                  ),
                                                ),
                                                const SizedBox(height: 2),
                                                Text(
                                                  [if (phone.isNotEmpty) phone, if (when.isNotEmpty) when].join(' · '),
                                                  maxLines: 1,
                                                  overflow: TextOverflow.ellipsis,
                                                  style: const TextStyle(color: muted, fontSize: 11.5, fontWeight: FontWeight.w500),
                                                ),
                                              ],
                                            ),
                                          ),
                                          if (status.isNotEmpty) ...[
                                            const SizedBox(width: 8),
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
                                        ],
                                      ),
                                    ),
                                  ),
                                );
                              },
                            ),
            ),
          ],
        ),
      ),
    );
  }
}

class XavierMark extends StatelessWidget {
  const XavierMark({super.key, this.size = 64});
  final double size;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: size,
      child: Image.asset(
        'assets/xchm_logo.png',
        fit: BoxFit.contain,
        filterQuality: FilterQuality.high,
        semanticLabel: 'Xavier College of Hotel Management',
      ),
    );
  }
}

class InitialAvatar extends StatelessWidget {
  const InitialAvatar({super.key, required this.name, this.size = 44, this.hot = false, this.avatarUrl});
  final String name;
  final double size;
  final bool hot;
  final String? avatarUrl;

  static const _palettes = [
    (Color(0xFFE7F5EE), Color(0xFF0A6234)),
    (Color(0xFFEDF2FF), Color(0xFF1E40AF)),
    (Color(0xFFFEF4E2), Color(0xFF906422)),
    (Color(0xFFF3EDFF), Color(0xFF6D28D9)),
    (Color(0xFFE8F6FA), Color(0xFF0E7490)),
  ];

  @override
  Widget build(BuildContext context) {
    final mobile = phoneUI(context);
    final idx = name.trim().isEmpty ? 2 : name.trim().hashCode.abs() % _palettes.length;
    final resolvedPhoto = Api.I.resolveUrl(avatarUrl);
    if (mobile) {
      final (bg, fg) = hot ? (const Color(0xFFFFEDF0), danger) : _palettes[idx];
      final fallback = Text(
        initials(name),
        style: TextStyle(color: fg, fontSize: size * 0.34, fontWeight: FontWeight.w800, letterSpacing: -0.2),
      );
      return Stack(
        clipBehavior: Clip.none,
        children: [
          Container(
            width: size,
            height: size,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [bg, Color.lerp(bg, Colors.white, 0.35)!],
              ),
              border: Border.all(
                color: hot ? danger.withValues(alpha: 0.35) : fg.withValues(alpha: 0.16),
                width: 1.2,
              ),
            ),
            child: resolvedPhoto == null
                ? fallback
                : ClipOval(
                    child: Image.network(
                      resolvedPhoto,
                      width: size,
                      height: size,
                      fit: BoxFit.cover,
                      filterQuality: FilterQuality.medium,
                      errorBuilder: (_, _, _) => Center(child: fallback),
                    ),
                  ),
          ),
          if (hot)
            Positioned(
              right: -2,
              bottom: -2,
              child: Container(
                width: size * 0.38,
                height: size * 0.38,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: const Color(0xFFF97316),
                  shape: BoxShape.circle,
                  border: Border.all(color: Colors.white, width: 1.6),
                ),
                child: Icon(Icons.local_fire_department_rounded, size: size * 0.22, color: Colors.white),
              ),
            ),
        ],
      );
    }
    const backgrounds = [
      Color(0xFFDBEAFE),
      Color(0xFFFCE7F3),
      Color(0xFFDCFCE7),
      Color(0xFFFFEDD5),
      Color(0xFFEDE9FE),
    ];
    const foregrounds = [
      Color(0xFF1D4ED8),
      Color(0xFFBE185D),
      Color(0xFF15803D),
      Color(0xFFC2410C),
      Color(0xFF6D28D9),
    ];
    final index = name.hashCode.abs() % backgrounds.length;
    final desktopFallback = Text(
      initials(name),
      style: TextStyle(color: foregrounds[index], fontWeight: FontWeight.w800, fontSize: size * 0.34),
    );
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: backgrounds[index], shape: BoxShape.circle),
      child: resolvedPhoto == null
          ? desktopFallback
          : ClipOval(
              child: Image.network(
                resolvedPhoto,
                width: size,
                height: size,
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => Center(child: desktopFallback),
              ),
            ),
    );
  }
}

class StatusBadge extends StatelessWidget {
  const StatusBadge({super.key, required this.text});
  final String text;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = _colors(text);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: fg.withValues(alpha: 0.16)),
      ),
      child: Text(
        text,
        style: TextStyle(color: fg, fontSize: 10.5, fontWeight: FontWeight.w800, letterSpacing: 0.2),
      ),
    );
  }

  (Color, Color) _colors(String text) {
    final value = text.toUpperCase();
    if (value == 'HOT') return (const Color(0xFFFFEEF1), danger);
    if (value.contains('NOT INTERESTED')) return (const Color(0xFFFFF3E8), const Color(0xFFC2410C));
    if (value == 'CLOSED') return (const Color(0xFFF1F5F9), muted);
    if (value == 'OVERDUE') return (const Color(0xFFFFEEF1), danger);
    if (value == 'TODAY') return (const Color(0xFFFFF7E6), const Color(0xFFB45309));
    if (value == 'TOMORROW') return (const Color(0xFFEAF2FF), blue);
    if (value == 'NEW') return (emeraldSoft, emerald);
    return (const Color(0xFFEAF2FF), blue);
  }
}

class QuickCallButton extends StatefulWidget {
  const QuickCallButton({
    super.key,
    required this.leadId,
    required this.phone,
    required this.displayName,
    this.compact = false,
  });

  final String leadId;
  final String phone;
  final String displayName;
  final bool compact;

  @override
  State<QuickCallButton> createState() => _QuickCallButtonState();
}

class _QuickCallButtonState extends State<QuickCallButton> {
  bool calling = false;

  Future<void> _tap() async {
    if (calling) return;
    setState(() => calling = true);
    try {
      await callViaSimWithFeedback(
        context,
        phone: widget.phone,
        displayName: widget.displayName,
        leadId: widget.leadId,
      );
    } finally {
      if (mounted) setState(() => calling = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final sz = widget.compact ? 34.0 : 38.0;
    return Tooltip(
      message: 'Phone call via SIM',
      child: Material(
        color: emeraldSoft,
        shape: const CircleBorder(side: BorderSide(color: Color(0xFFC3E4D5))),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: _tap,
          child: SizedBox(
            width: sz,
            height: sz,
            child: Center(
              child: calling
                  ? const SizedBox(
                      width: 14,
                      height: 14,
                      child: CircularProgressIndicator(strokeWidth: 2, color: emerald),
                    )
                  : Icon(Icons.call_rounded, size: widget.compact ? 16 : 18, color: emerald),
            ),
          ),
        ),
      ),
    );
  }
}

class QuickAiButton extends StatefulWidget {
  const QuickAiButton({
    super.key,
    required this.leadId,
    required this.displayName,
    this.compact = false,
  });

  final String leadId;
  final String displayName;
  final bool compact;

  @override
  State<QuickAiButton> createState() => _QuickAiButtonState();
}

class _QuickAiButtonState extends State<QuickAiButton> {
  bool busy = false;

  Future<void> _tap() async {
    if (busy || widget.leadId.isEmpty) return;
    await callWithAiWithFeedback(
      context,
      leadId: widget.leadId,
      displayName: widget.displayName,
      onLoadingChanged: (v) {
        if (mounted) setState(() => busy = v);
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final sz = widget.compact ? 34.0 : 38.0;
    return Tooltip(
      message: 'Call with AI',
      child: Material(
        color: const Color(0xFFF3F6FA),
        shape: const CircleBorder(side: BorderSide(color: Color(0xFFD5DEE9))),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: _tap,
          child: SizedBox(
            width: sz,
            height: sz,
            child: Center(
              child: busy
                  ? const SizedBox(
                      width: 14,
                      height: 14,
                      child: CircularProgressIndicator(strokeWidth: 2, color: midnight),
                    )
                  : Icon(Icons.auto_awesome_rounded, size: widget.compact ? 15 : 17, color: midnight),
            ),
          ),
        ),
      ),
    );
  }
}

class LeadRow extends StatelessWidget {
  const LeadRow({
    super.key,
    required this.lead,
    this.onTap,
    this.history = false,
    this.compact = false,
  });

  final Map<String, dynamic> lead;
  final VoidCallback? onTap;
  final bool history;
  final bool compact;

  String _sourceLabel(String raw) {
    final v = raw.trim().toLowerCase();
    if (v.isEmpty) return '';
    if (v.contains('whatsapp')) return 'WhatsApp';
    if (v.contains('call') || v.contains('movoice') || v.contains('phone')) return 'Call';
    if (v.contains('walk')) return 'Walk-in';
    if (v.contains('meta') || v.contains('fb') || v.contains('facebook')) return 'Meta Ads';
    if (v.contains('insta')) return 'Instagram';
    if (v.contains('google')) return 'Google';
    return raw.trim();
  }

  @override
  Widget build(BuildContext context) {
    final leadId = (lead['id']?.toString() ?? '').trim();
    final name = (lead['name']?.toString() ?? '').trim();
    final course = (lead['course']?.toString() ?? '').trim();
    final city = englishCity(lead['city']?.toString());
    final source = _sourceLabel((lead['source']?.toString() ?? ''));
    final badge = badgeText(lead, history: history);
    final when = compact ? freshWhen(lead['createdAt']?.toString()) : shortDate(lead['createdAt']?.toString());
    final isHot = !history && lead['hot'] == true;
    final displayTitle = name.isEmpty ? 'Name pending' : name;
    final phone = prettyPhone(lead['phone']?.toString());

    if (phoneUI(context)) {
      return Padding(
        padding: const EdgeInsets.only(bottom: 10),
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
              side: BorderSide(
                color: isHot ? const Color(0xFFFECDD3) : hairline,
              ),
              borderRadius: BorderRadius.circular(20),
            ),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: onTap,
              child: Padding(
                padding: EdgeInsets.fromLTRB(14, compact ? 12 : 14, 12, compact ? 12 : 14),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    InitialAvatar(name: name, size: compact ? 42 : 46, hot: isHot),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  displayTitle,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontSize: 15.5,
                                    fontWeight: FontWeight.w700,
                                    letterSpacing: -0.2,
                                    color: midnight,
                                  ),
                                ),
                              ),
                              const SizedBox(width: 6),
                              StatusBadge(text: badge),
                            ],
                          ),
                          if (phone.isNotEmpty || city.isNotEmpty) ...[
                            const SizedBox(height: 3),
                            Text(
                              [if (phone.isNotEmpty) phone, if (city.isNotEmpty) city].join(' · '),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w500,
                                color: slateText,
                              ),
                            ),
                          ],
                          if (course.isNotEmpty || source.isNotEmpty || when.isNotEmpty) ...[
                            const SizedBox(height: 7),
                            Wrap(
                              spacing: 6,
                              runSpacing: 4,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                if (course.isNotEmpty)
                                  _MiniChip(
                                    label: courseShort(course),
                                    bg: const Color(0xFFF1F5F9),
                                    fg: midnight,
                                  ),
                                if (source.isNotEmpty)
                                  _MiniChip(
                                    label: source,
                                    bg: const Color(0xFFF8FAFC),
                                    fg: muted,
                                  ),
                                if (when.isNotEmpty)
                                  Text(
                                    when,
                                    style: const TextStyle(
                                      fontSize: 11,
                                      fontWeight: FontWeight.w600,
                                      color: muted,
                                    ),
                                  ),
                              ],
                            ),
                          ],
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    if (!history && leadId.isNotEmpty)
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          QuickAiButton(
                            leadId: leadId,
                            displayName: displayTitle,
                            compact: compact,
                          ),
                          const SizedBox(width: 6),
                          QuickCallButton(
                            leadId: leadId,
                            phone: lead['phone']?.toString() ?? '',
                            displayName: displayTitle,
                            compact: compact,
                          ),
                        ],
                      )
                    else
                      const Icon(Icons.chevron_right_rounded, color: Color(0xFF94A3B8), size: 20),
                  ],
                ),
              ),
            ),
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(18),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 12),
            child: Row(
              children: [
                InitialAvatar(name: name),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(name, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
                      const SizedBox(height: 2),
                      Text(
                        compact ? courseShort(course) : phone,
                        style: const TextStyle(color: muted, fontSize: 13),
                      ),
                      if (!compact && course.isNotEmpty)
                        Text(course, style: const TextStyle(color: muted, fontSize: 12)),
                    ],
                  ),
                ),
                const SizedBox(width: 8),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    StatusBadge(text: badge),
                    if (when.isNotEmpty) ...[
                      const SizedBox(height: 6),
                      Text(when, style: const TextStyle(color: muted, fontSize: 12)),
                    ],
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

class _MiniChip extends StatelessWidget {
  const _MiniChip({required this.label, required this.bg, required this.fg});
  final String label;
  final Color bg;
  final Color fg;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(7),
      ),
      child: Text(
        label,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w700, color: fg),
      ),
    );
  }
}

class AppSectionHeader extends StatelessWidget {
  const AppSectionHeader({
    super.key,
    required this.title,
    this.count,
    this.actionLabel,
    this.onAction,
  });

  final String title;
  final int? count;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Flexible(
          child: Text(
            title,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              fontSize: 16.5,
              fontWeight: FontWeight.w800,
              letterSpacing: -0.3,
              color: midnight,
            ),
          ),
        ),
        if (count != null) ...[
          const SizedBox(width: 7),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
            decoration: BoxDecoration(
              color: const Color(0xFFE6ECF3),
              borderRadius: BorderRadius.circular(999),
            ),
            child: Text(
              '$count',
              style: const TextStyle(color: midnight, fontSize: 11, fontWeight: FontWeight.w800),
            ),
          ),
        ],
        const Spacer(),
        if (actionLabel != null && onAction != null)
          TextButton(
            onPressed: onAction,
            style: TextButton.styleFrom(
              foregroundColor: emerald,
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
              minimumSize: Size.zero,
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
            ),
            child: Text('$actionLabel ›', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
          ),
      ],
    );
  }
}

class EmptyNote extends StatelessWidget {
  const EmptyNote({super.key, required this.icon, required this.title, required this.body});
  final IconData icon;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(24, 42, 24, 24),
      child: Column(
        children: [
          Container(
            width: 56,
            height: 56,
            decoration: const BoxDecoration(
              color: Color(0xFFE8EEF5),
              shape: BoxShape.circle,
            ),
            child: Icon(icon, size: 28, color: muted),
          ),
          const SizedBox(height: 14),
          Text(
            title,
            textAlign: TextAlign.center,
            style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: midnight),
          ),
          const SizedBox(height: 6),
          Text(
            body,
            textAlign: TextAlign.center,
            style: const TextStyle(color: muted, fontSize: 13),
          ),
        ],
      ),
    );
  }
}

class ErrorBox extends StatelessWidget {
  const ErrorBox({super.key, required this.text});
  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(color: const Color(0xFFFFF1F2), borderRadius: BorderRadius.circular(12)),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.error_outline, color: danger, size: 18),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              text,
              style: const TextStyle(color: danger, fontWeight: FontWeight.w600),
            ),
          ),
        ],
      ),
    );
  }
}

class ConnectionRetryCard extends StatelessWidget {
  const ConnectionRetryCard({
    super.key,
    required this.message,
    required this.onRetry,
  });

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Container(
          constraints: const BoxConstraints(maxWidth: 380),
          padding: const EdgeInsets.all(22),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(24),
            border: Border.all(color: hairline),
            boxShadow: const [
              BoxShadow(color: Color(0x0D0E1B2E), blurRadius: 20, offset: Offset(0, 8)),
            ],
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 56,
                height: 56,
                decoration: const BoxDecoration(
                  color: Color(0xFFFFF3E8),
                  shape: BoxShape.circle,
                ),
                child: const Icon(Icons.cloud_off_rounded, size: 28, color: Color(0xFFC2410C)),
              ),
              const SizedBox(height: 14),
              const Text(
                'Connection interrupted',
                textAlign: TextAlign.center,
                style: TextStyle(color: midnight, fontSize: 17, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 6),
              Text(
                message,
                textAlign: TextAlign.center,
                style: const TextStyle(color: muted, fontSize: 13, height: 1.4),
              ),
              const SizedBox(height: 10),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                decoration: BoxDecoration(
                  color: linen,
                  borderRadius: BorderRadius.circular(999),
                  border: Border.all(color: hairline),
                ),
                child: Text(
                  Api.I.host,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(color: slateText, fontSize: 11, fontWeight: FontWeight.w600),
                ),
              ),
              const SizedBox(height: 18),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () async {
                        final saved = await showEditServerHostDialog(context);
                        if (saved) onRetry();
                      },
                      style: OutlinedButton.styleFrom(
                        foregroundColor: midnight,
                        side: const BorderSide(color: hairline),
                        minimumSize: const Size(0, 44),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(13)),
                      ),
                      icon: const Icon(Icons.dns_outlined, size: 16),
                      label: const Text('Server URL', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5)),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: FilledButton.icon(
                      onPressed: onRetry,
                      style: FilledButton.styleFrom(
                        backgroundColor: midnight,
                        foregroundColor: Colors.white,
                        minimumSize: const Size(0, 44),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(13)),
                      ),
                      icon: const Icon(Icons.refresh_rounded, size: 16, color: honey),
                      label: const Text('Try again', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13)),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

Future<bool> confirmDone(BuildContext context) async {
  final ok = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
      icon: const CircleAvatar(
        radius: 28,
        backgroundColor: Color(0xFFDCFCE7),
        child: Icon(Icons.check_rounded, color: callGreen, size: 32),
      ),
      title: const Text('Mark as Done?', textAlign: TextAlign.center),
      content: const Text('This callback will be marked as completed.', textAlign: TextAlign.center),
      actionsAlignment: MainAxisAlignment.spaceBetween,
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
        FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Mark Done')),
      ],
    ),
  );
  return ok == true;
}

Future<bool> completeFollowUp(BuildContext context, String id) async {
  if (!await confirmDone(context)) return false;
  await Api.I.post('/follow-ups/$id/done');
  return true;
}
